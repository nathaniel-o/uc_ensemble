<?php
/**
 * Import a UC Migrate .zip into the current WordPress install.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Import {

	/** @var array{0:callable,1:callable}|null */
	private ?array $url_pin = null;

	/**
	 * Import from an absolute path to a .zip archive.
	 *
	 * @param array{old_urls?:string[],new_url?:string,swap_files?:bool} $args Options.
	 * @return array{ok:bool,error?:string,steps?:array}
	 */
	public function run( string $zip_path, array $args = array() ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array(
				'ok'    => false,
				'error' => 'PHP ZipArchive extension is required.',
			);
		}
		if ( ! is_readable( $zip_path ) || ! str_ends_with( strtolower( $zip_path ), '.zip' ) ) {
			return array(
				'ok'    => false,
				'error' => 'Zip file not found or not readable.',
			);
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$this->hold_maintenance();
		$self = $this;
		register_shutdown_function(
			static function () use ( $self ) {
				$self->release_maintenance();
			}
		);
		$this->block_loopback_cron();

		UC_Migrate_Storage::ensure_dirs();

		$keep_login = is_user_logged_in() ? (string) wp_get_current_user()->user_login : '';

		$steps    = array();
		$stamp    = gmdate( 'Ymd-His' );
		$work_dir = trailingslashit( UC_Migrate_Storage::staging_dir() ) . 'import-' . $stamp;
		wp_mkdir_p( $work_dir );

		$extracted = $this->extract_zip( $zip_path, $work_dir );
		if ( ! $extracted['ok'] ) {
			UC_Migrate_Storage::rrmdir( $work_dir );
			return $extracted;
		}
		$steps[] = 'Extracted archive';

		$manifest = $this->read_manifest( $work_dir );
		$sql_file = trailingslashit( $work_dir ) . 'database.sql';
		if ( ! is_readable( $sql_file ) ) {
			UC_Migrate_Storage::rrmdir( $work_dir );
			return array(
				'ok'    => false,
				'error' => 'database.sql missing from archive.',
			);
		}

		$sql_result = $this->import_sql( $sql_file );
		if ( ! $sql_result['ok'] ) {
			UC_Migrate_Storage::rrmdir( $work_dir );
			return $sql_result;
		}
		$steps[] = sprintf(
			'Imported SQL (%d statements%s)',
			$sql_result['statements'],
			! empty( $sql_result['replaced'] )
				? sprintf( ', %d duplicate rows replaced from the archive', $sql_result['replaced'] )
				: ''
		);

		// The SQL dump just replaced every option, including home and siteurl.
		// Write the New URL from the import form before the long file restore,
		// or any request that arrives while files are copying follows the archive.
		$install_url = self::install_url();
		$new_url     = isset( $args['new_url'] ) ? untrailingslashit( (string) $args['new_url'] ) : '';
		if ( '' === $new_url ) {
			$new_url = $install_url;
		}
		$new_url = self::keep_request_port( $new_url );

		wp_cache_flush();
		$pin = new UC_Migrate_Url_Replace();
		$pin->force_home_and_siteurl( $new_url );
		register_shutdown_function(
			static function () use ( $new_url ) {
				$again = new UC_Migrate_Url_Replace();
				$again->force_home_and_siteurl( $new_url );
			}
		);
		$old = isset( $args['old_urls'] ) && is_array( $args['old_urls'] ) ? $args['old_urls'] : array();
		if ( is_array( $manifest ) ) {
			foreach ( array( 'source_url', 'siteurl', 'request_url' ) as $key ) {
				if ( ! empty( $manifest[ $key ] ) ) {
					$old[] = untrailingslashit( (string) $manifest[ $key ] );
				}
			}
		}
		$old = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $u ) {
							return untrailingslashit( trim( (string) $u ) );
						},
						$old
					)
				)
			)
		);

		// Also try common www / scheme variants of the first old URL.
		$expanded = $old;
		foreach ( $old as $u ) {
			$expanded = array_merge( $expanded, $this->url_variants( $u ) );
		}
		$expanded = array_values( array_unique( array_filter( $expanded ) ) );

		$replacer = new UC_Migrate_Url_Replace();
		$stats = $replacer->replace_in_database( $expanded, $new_url );
		// Content replacement must not leave home/siteurl on the archive address
		// while wp-content is copied.
		$replacer->force_home_and_siteurl( $new_url );
		$steps[] = sprintf(
			'URL replace: %d replacements across %d tables (%d rows)',
			$stats['replacements'],
			$stats['tables'],
			$stats['rows']
		);

		$swap_files = ! isset( $args['swap_files'] ) || ! empty( $args['swap_files'] );
		if ( $swap_files ) {
			$content_src = trailingslashit( $work_dir ) . 'wp-content';
			if ( is_dir( $content_src ) ) {
				$swapped = $this->swap_wp_content( $content_src, WP_CONTENT_DIR );
				if ( ! $swapped['ok'] ) {
					UC_Migrate_Storage::rrmdir( $work_dir );
					return $swapped;
				}
				$steps[] = sprintf( 'Restored %d files under wp-content', $swapped['file_count'] );
				$file_stats = $replacer->replace_in_files( $expanded, $new_url, WP_CONTENT_DIR );
				$steps[]    = sprintf(
					'File URL replace: %d replacements in %d files',
					$file_stats['replacements'],
					$file_stats['files']
				);
			} else {
				$steps[] = 'No wp-content/ folder in archive (DB-only restore)';
			}
		}

		// Flush permalinks only after home and siteurl are the New URL.
		// home_url() can still return the archive address here (a plugin filter,
		// or the options cache filled while the dump was loading), and that is
		// what WordPress writes into RewriteBase. Pin this request to the New
		// URL, flush, then write those two lines from the New URL itself.
		wp_cache_flush();
		$replacer->force_home_and_siteurl( $new_url );
		$this->pin_request_urls( $new_url );
		delete_option( 'rewrite_rules' );
		flush_rewrite_rules( true );
		$htaccess = self::align_htaccess( $new_url );
		$this->unpin_request_urls();
		$replacer->force_home_and_siteurl( $new_url );
		delete_option( 'uc_migrate_export_job' );
		UC_Migrate_Compat::ensure_mu_plugin();
		$steps[] = 'Installed Page Optimize compatibility for this site URL';
		// The dump replaced session tokens, so the browser's cookie is no longer
		// valid. Sign the same account back in after the flush, before the redirect.
		$this->resume_admin_session( $keep_login );
		$steps[] = ! empty( $htaccess['ok'] )
			? 'Flushed rewrite rules for ' . $htaccess['root']
			: 'Rewrite rules flushed; .htaccess was not updated: ' . ( $htaccess['error'] ?? '' );
		$steps[] = 'Set home and siteurl to ' . $new_url;

		UC_Migrate_Storage::rrmdir( $work_dir );

		return array(
			'ok'       => true,
			'steps'    => $steps,
			'manifest' => $manifest,
			'replace'  => $stats,
		);
	}

	/**
	 * @return array{ok:bool,error?:string}
	 */
	private function extract_zip( string $zip_path, string $dest ): array {
		$size = filesize( $zip_path );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return array(
				'ok'    => false,
				'error' => 'Could not open zip archive.',
			);
		}

		// An empty download still opens: numFiles is 0, extract does nothing,
		// and the next check used to report a missing database.sql.
		if ( 0 === (int) $zip->numFiles ) {
			$zip->close();
			$bytes = false === $size ? 0 : (int) $size;
			return array(
				'ok'    => false,
				'error' => sprintf(
					'Archive is empty (%d bytes). The download did not save the zip.',
					$bytes
				),
			);
		}

		$has_sql = false;
		$sample  = array();
		// Guard against zip-slip.
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( false === $name ) {
				continue;
			}
			$norm = str_replace( '\\', '/', $name );
			if ( str_starts_with( $norm, '/' ) || str_contains( $norm, '../' ) ) {
				$zip->close();
				return array(
					'ok'    => false,
					'error' => 'Unsafe path in archive: ' . $name,
				);
			}
			if ( 'database.sql' === $norm || str_ends_with( $norm, '/database.sql' ) ) {
				$has_sql = true;
			} elseif ( count( $sample ) < 3 && ! str_ends_with( $norm, '/' ) ) {
				$sample[] = $norm;
			}
		}

		if ( ! $has_sql ) {
			$zip->close();
			$hint = empty( $sample ) ? '' : ' First entries: ' . implode( ', ', $sample ) . '.';
			return array(
				'ok'    => false,
				'error' => 'database.sql missing from archive.' . $hint,
			);
		}

		if ( ! $zip->extractTo( $dest ) ) {
			$zip->close();
			return array(
				'ok'    => false,
				'error' => 'Zip extraction failed.',
			);
		}
		$zip->close();
		return array( 'ok' => true );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function read_manifest( string $work_dir ): ?array {
		$path = trailingslashit( $work_dir ) . 'manifest.json';
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$data = json_decode( (string) file_get_contents( $path ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Execute SQL dump file against current $wpdb connection.
	 *
	 * @return array{ok:bool,statements?:int,error?:string}
	 */
	public function import_sql( string $sql_path ): array {
		global $wpdb;

		$sql = file_get_contents( $sql_path );
		if ( false === $sql || '' === $sql ) {
			return array(
				'ok'    => false,
				'error' => 'Empty SQL dump.',
			);
		}

		// Older exports passed values through wpdb::_real_escape(), which
		// replaces every % with a one-request placeholder like {64 hex chars}.
		// That token is only undone inside the export request, so it was
		// written into the dump. Put the percent signs back before replay.
		$restored = preg_replace( '/\{[a-f0-9]{64}\}/', '%', $sql );
		if ( is_string( $restored ) ) {
			$sql = $restored;
		}

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$statements = $this->split_sql( $sql );
		$count      = 0;
		$replaced   = 0;
		foreach ( $statements as $statement ) {
			$statement = trim( $statement );
			if ( '' === $statement || str_starts_with( $statement, '--' ) ) {
				continue;
			}
			if ( 0 === $count % 200 ) {
				$this->hold_maintenance();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( $statement );
			if ( false === $result ) {
				$errno = ( isset( $wpdb->dbh ) && $wpdb->dbh instanceof mysqli ) ? mysqli_errno( $wpdb->dbh ) : 0;
				// A request already in flight can insert the same option_name
				// while this table is reloading. REPLACE keeps the archive row.
				if ( 1062 === $errno && preg_match( '/^INSERT\s+INTO\b/i', $statement ) ) {
					$retry = preg_replace( '/^INSERT\s+INTO\b/i', 'REPLACE INTO', $statement, 1 );
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
					$retry_result = is_string( $retry ) ? $wpdb->query( $retry ) : false;
					if ( false !== $retry_result ) {
						++$count;
						++$replaced;
						continue;
					}
				}
				$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				return array(
					'ok'    => false,
					'error' => 'SQL error: ' . $wpdb->last_error . ' near: ' . substr( $statement, 0, 120 ),
				);
			}
			++$count;
		}

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'ok'         => true,
			'statements' => $count,
			'replaced'   => $replaced,
		);
	}

	/**
	 * Naive SQL splitter that respects single-quoted strings.
	 *
	 * @return string[]
	 */
	private function split_sql( string $sql ): array {
		$statements = array();
		$buffer     = '';
		$in_string  = false;
		$escape     = false;
		$len        = strlen( $sql );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $sql[ $i ];

			if ( $in_string ) {
				$buffer .= $ch;
				if ( $escape ) {
					$escape = false;
					continue;
				}
				if ( '\\' === $ch ) {
					$escape = true;
					continue;
				}
				if ( "'" === $ch ) {
					$in_string = false;
				}
				continue;
			}

			if ( "'" === $ch ) {
				$in_string = true;
				$buffer   .= $ch;
				continue;
			}

			if ( ';' === $ch ) {
				$statements[] = $buffer;
				$buffer       = '';
				continue;
			}

			$buffer .= $ch;
		}

		if ( '' !== trim( $buffer ) ) {
			$statements[] = $buffer;
		}

		return $statements;
	}

	/**
	 * Overlay archive wp-content onto the live wp-content (keep dest uc-migrate storage).
	 *
	 * @return array{ok:bool,file_count?:int,error?:string}
	 */
	private function swap_wp_content( string $src, string $dst ): array {
		$count = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);
		} catch ( Exception $e ) {
			return array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		}

		$src_len = strlen( rtrim( $src, '/\\' ) );

		foreach ( $iterator as $item ) {
			/** @var SplFileInfo $item */
			$full = $item->getPathname();
			$rel  = ltrim( substr( $full, $src_len ), '/\\' );

			if ( $this->skip_restore_path( $rel ) ) {
				continue;
			}

			$target = trailingslashit( $dst ) . $rel;

			if ( $item->isDir() ) {
				if ( ! is_dir( $target ) ) {
					wp_mkdir_p( $target );
				}
				continue;
			}

			$parent = dirname( $target );
			if ( ! is_dir( $parent ) ) {
				wp_mkdir_p( $parent );
			}
			if ( 0 === $count % 100 ) {
				$this->hold_maintenance();
			}
			if ( ! $this->restore_file( $full, $target ) ) {
				return array(
					'ok'    => false,
					'error' => 'Failed to restore file: ' . $rel,
				);
			}
			++$count;
		}

		return array(
			'ok'         => true,
			'file_count' => $count,
		);
	}

	/**
	 * The archive replaces user sessions. Issue a new auth cookie for the
	 * person who started the import so the redirect back to wp-admin stays logged in.
	 */
	private function resume_admin_session( string $login ): void {
		$user = '' !== $login ? get_user_by( 'login', $login ) : false;
		if ( ! $user instanceof WP_User ) {
			$admins = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			$user   = ( isset( $admins[0] ) && $admins[0] instanceof WP_User ) ? $admins[0] : false;
		}
		if ( ! $user instanceof WP_User ) {
			return;
		}

		wp_set_current_user( $user->ID );
		$secure     = is_ssl();
		$expiration = time() + 2 * DAY_IN_SECONDS;
		$manager    = WP_Session_Tokens::get_instance( $user->ID );
		$token      = $manager->create( $expiration );
		wp_set_auth_cookie( $user->ID, true, $secure, $token );

		$path = wp_parse_url( self::install_url(), PHP_URL_PATH );
		$path = trailingslashit( is_string( $path ) && '' !== $path ? $path : '/' );
		if ( $path === COOKIEPATH || $path === SITECOOKIEPATH ) {
			return;
		}

		$scheme    = $secure ? 'secure_auth' : 'auth';
		$auth_name = $secure ? SECURE_AUTH_COOKIE : AUTH_COOKIE;
		$auth      = wp_generate_auth_cookie( $user->ID, $expiration, $scheme, $token );
		$logged_in = wp_generate_auth_cookie( $user->ID, $expiration, 'logged_in', $token );
		setcookie( $auth_name, $auth, $expiration, $path, COOKIE_DOMAIN, $secure, true );
		setcookie( $auth_name, $auth, $expiration, $path . 'wp-admin', COOKIE_DOMAIN, $secure, true );
		setcookie( LOGGED_IN_COOKIE, $logged_in, $expiration, $path, COOKIE_DOMAIN, $secure, true );
	}

	/**
	 * URL of this install as the browser requested it.
	 *
	 * home_url() follows the options table, which still has the source site's
	 * address when that database was copied and not yet rewritten.
	 */
	public static function install_url(): string {
		$scheme = is_ssl() ? 'https' : 'http';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'localhost';
		$host   = (string) preg_replace( '/[^A-Za-z0-9.:_-]/', '', $host );
		if ( '' === $host ) {
			$host = 'localhost';
		}

		// The directory of this copy. siteurl and SCRIPT_NAME can both still
		// say /uc.co/ after the archive's options have been loaded.
		$path = '';
		$doc  = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( (string) wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : false;
		$abs  = realpath( ABSPATH );
		if ( $doc && $abs && str_starts_with( $abs, $doc ) ) {
			$path = substr( $abs, strlen( $doc ) );
			$path = str_replace( '\\', '/', $path );
		} else {
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) wp_unslash( $_SERVER['SCRIPT_NAME'] ) : '';
			$admin  = strpos( $script, '/wp-admin/' );
			$path   = false !== $admin ? substr( $script, 0, $admin ) : $script;
		}

		return untrailingslashit( $scheme . '://' . $host . untrailingslashit( $path ) );
	}

	/**
	 * Apache here listens on 8080. A New URL typed without that port would
	 * rewrite the site onto localhost:80, which does not answer.
	 */
	public static function keep_request_port( string $url ): string {
		$url  = untrailingslashit( $url );
		$host = isset( $_SERVER['HTTP_HOST'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$host = (string) preg_replace( '/[^A-Za-z0-9.:_-]/', '', $host );
		if ( '' === $url || '' === $host || ! str_contains( $host, ':' ) ) {
			return $url;
		}

		$req_name = strtolower( (string) preg_replace( '/:\d+$/', '', $host ) );
		$url_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$url_port = wp_parse_url( $url, PHP_URL_PORT );
		if ( '' === $url_host || null !== $url_port ) {
			return $url;
		}
		if ( ! in_array( $url_host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $url;
		}
		if ( ! in_array( $req_name, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $url;
		}

		$scheme = (string) wp_parse_url( $url, PHP_URL_SCHEME );
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$port   = (string) preg_replace( '/^.*:/', '', $host );
		if ( '' === $scheme || '' === $port ) {
			return $url;
		}

		return untrailingslashit( $scheme . '://' . $url_host . ':' . $port . $path );
	}

	/**
	 * Point RewriteBase and the front-controller rule at $url's path.
	 *
	 * flush_rewrite_rules() builds those lines from home_url(). Calling this
	 * with the New URL afterwards corrects the file when that read was stale.
	 *
	 * @return array{ok:bool,root?:string,error?:string}
	 */
	public static function align_htaccess( string $url ): array {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$root = '/' . trim( is_string( $path ) ? $path : '', '/' );
		if ( '/' !== $root ) {
			$root .= '/';
		}

		$file = ABSPATH . '.htaccess';
		if ( ! is_readable( $file ) || ! is_writable( $file ) ) {
			return array(
				'ok'    => false,
				'error' => '.htaccess is not writable by the PHP user',
			);
		}

		$contents = file_get_contents( $file );
		if ( ! is_string( $contents ) ) {
			return array(
				'ok'    => false,
				'error' => 'Could not read .htaccess',
			);
		}

		$base_count = 0;
		$rule_count = 0;
		$next       = preg_replace( '/^RewriteBase\s+\S+/m', 'RewriteBase ' . $root, $contents, 1, $base_count );
		if ( is_string( $next ) ) {
			$next = preg_replace(
				'/^RewriteRule\s+\.\s+\S*index\.php\s+\[L\]/m',
				'RewriteRule . ' . $root . 'index.php [L]',
				$next,
				1,
				$rule_count
			);
		}
		if ( ! is_string( $next ) || ( 0 === $base_count && 0 === $rule_count ) ) {
			return array(
				'ok'    => false,
				'error' => '.htaccess has no WordPress rewrite block',
			);
		}
		if ( false === file_put_contents( $file, $next ) ) {
			return array(
				'ok'    => false,
				'error' => 'Could not write .htaccess',
			);
		}

		return array(
			'ok'   => true,
			'root' => $root,
		);
	}

	/**
	 * Keep other HTTP entry points out of WordPress while tables are reloading.
	 * The timestamp is refreshed during long imports; WordPress ignores a
	 * .maintenance file older than ten minutes.
	 */
	private function hold_maintenance(): void {
		$file = ABSPATH . '.maintenance';
		if ( is_file( $file ) ) {
			$body = file_get_contents( $file );
			if ( ! is_string( $body ) || ! str_contains( $body, 'uc-migrate' ) ) {
				return;
			}
		}
		$stamp = time();
		file_put_contents( $file, "<?php \$upgrading = {$stamp}; /* uc-migrate */\n" );
	}

	private function release_maintenance(): void {
		$file = ABSPATH . '.maintenance';
		if ( ! is_file( $file ) ) {
			return;
		}
		$body = file_get_contents( $file );
		if ( is_string( $body ) && str_contains( $body, 'uc-migrate' ) ) {
			unlink( $file );
		}
	}

	/**
	 * This request would otherwise spawn wp-cron, which inserts options while
	 * the dump is replaying those same rows.
	 */
	private function block_loopback_cron(): void {
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) {
				unset( $args );
				if ( is_string( $url ) && str_contains( $url, 'wp-cron.php' ) ) {
					return array(
						'headers'  => array(),
						'body'     => '',
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'cookies'  => array(),
						'filename' => null,
					);
				}
				return $pre;
			},
			10,
			3
		);
	}

	/**
	 * Force home_url() and site_url() to the New URL for the permalink flush.
	 */
	private function pin_request_urls( string $url ): void {
		$url     = untrailingslashit( $url );
		$option  = static function () use ( $url ) {
			return $url;
		};
		$built   = static function ( $computed, $path = '' ) use ( $url ) {
			unset( $computed );
			$path = is_string( $path ) ? $path : '';
			if ( '' === $path ) {
				return $url;
			}
			return trailingslashit( $url ) . ltrim( $path, '/' );
		};
		$this->url_pin = array( $option, $built );
		foreach ( array( 'pre_option_home', 'pre_option_siteurl', 'option_home', 'option_siteurl' ) as $hook ) {
			add_filter( $hook, $option, PHP_INT_MAX );
		}
		add_filter( 'home_url', $built, PHP_INT_MAX, 2 );
		add_filter( 'site_url', $built, PHP_INT_MAX, 2 );
	}

	private function unpin_request_urls(): void {
		if ( ! is_array( $this->url_pin ) ) {
			return;
		}
		list( $option, $built ) = $this->url_pin;
		foreach ( array( 'pre_option_home', 'pre_option_siteurl', 'option_home', 'option_siteurl' ) as $hook ) {
			remove_filter( $hook, $option, PHP_INT_MAX );
		}
		remove_filter( 'home_url', $built, PHP_INT_MAX );
		remove_filter( 'site_url', $built, PHP_INT_MAX );
		$this->url_pin = null;
	}

	private function skip_restore_path( string $rel ): bool {
		if ( str_starts_with( $rel, 'uploads/uc-migrate' ) || str_starts_with( $rel, 'plugins/uc-migrate' ) ) {
			return true;
		}
		if ( 'mu-plugins/uc-migrate-compat.php' === $rel ) {
			return true;
		}
		// Production drop-ins. object-cache.php from the live site requires
		// the Memcached extension and takes this PHP down on the next request.
		if ( in_array( $rel, array( 'object-cache.php', 'advanced-cache.php', 'db.php' ), true ) ) {
			return true;
		}
		return '.git' === $rel || str_starts_with( $rel, '.git/' ) || str_contains( $rel, '/.git/' );
	}

	/**
	 * copy() cannot replace a file the PHP user does not own. When the
	 * directory is writable, remove that file and copy a new one into its place.
	 */
	private function restore_file( string $source, string $target ): bool {
		if ( @copy( $source, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return true;
		}
		$parent = dirname( $target );
		if ( is_file( $target ) && is_writable( $parent ) ) {
			@unlink( $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( @copy( $source, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return true;
			}
		}
		return false;
	}

	private function url_variants( string $url ): array {
		$url  = untrailingslashit( $url );
		$out  = array( $url );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$path = $path ? untrailingslashit( $path ) : '';
		$port = wp_parse_url( $url, PHP_URL_PORT );

		if ( ! $host ) {
			return $out;
		}

		$hosts = array( $host );
		if ( str_starts_with( $host, 'www.' ) ) {
			$hosts[] = substr( $host, 4 );
		} else {
			$hosts[] = 'www.' . $host;
		}

		$local = in_array( strtolower( $host ), array( 'localhost', '127.0.0.1' ), true );
		if ( 'localhost' === strtolower( $host ) ) {
			$hosts[] = '127.0.0.1';
		} elseif ( '127.0.0.1' === $host ) {
			$hosts[] = 'localhost';
		}

		// Keep :8080. Dropping it made scheme variants miss the URLs this
		// install actually stores, including a uc.co export bound for live.
		$ports = array( $port ? (int) $port : 0 );
		if ( $local && $port ) {
			$ports[] = 0;
		}

		foreach ( array_unique( $hosts ) as $h ) {
			foreach ( array_unique( $ports ) as $p ) {
				$authority = $h . ( $p ? ':' . $p : '' );
				$out[]     = 'https://' . $authority . $path;
				$out[]     = 'http://' . $authority . $path;
				$out[]     = '//' . $authority . $path;
			}
		}

		return array_values( array_unique( $out ) );
	}
}
