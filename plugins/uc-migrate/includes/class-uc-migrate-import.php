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

		UC_Migrate_Storage::ensure_dirs();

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
		$steps[] = sprintf( 'Imported SQL (%d statements)', $sql_result['statements'] );

		$new_url = isset( $args['new_url'] ) ? untrailingslashit( (string) $args['new_url'] ) : untrailingslashit( home_url() );
		$old     = isset( $args['old_urls'] ) && is_array( $args['old_urls'] ) ? $args['old_urls'] : array();
		if ( empty( $old ) && is_array( $manifest ) ) {
			foreach ( array( 'source_url', 'siteurl' ) as $key ) {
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
		$stats    = $replacer->replace_in_database( $expanded, $new_url );
		$steps[]  = sprintf(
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
			} else {
				$steps[] = 'No wp-content/ folder in archive (DB-only restore)';
			}
		}

		// Clear object cache / rewrite rules after structural changes.
		wp_cache_flush();
		delete_option( 'rewrite_rules' );
		flush_rewrite_rules( true );
		$steps[] = 'Flushed rewrite rules';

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
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return array(
				'ok'    => false,
				'error' => 'Could not open zip archive.',
			);
		}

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

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$statements = $this->split_sql( $sql );
		$count      = 0;
		foreach ( $statements as $statement ) {
			$statement = trim( $statement );
			if ( '' === $statement || str_starts_with( $statement, '--' ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( $statement );
			if ( false === $result ) {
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

			if ( str_starts_with( $rel, 'uploads/uc-migrate' ) ) {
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
			if ( ! @copy( $full, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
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
	 * @return string[]
	 */
	private function url_variants( string $url ): array {
		$url  = untrailingslashit( $url );
		$out  = array( $url );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$path = $path ? untrailingslashit( $path ) : '';

		if ( ! $host ) {
			return $out;
		}

		$hosts = array( $host );
		if ( str_starts_with( $host, 'www.' ) ) {
			$hosts[] = substr( $host, 4 );
		} else {
			$hosts[] = 'www.' . $host;
		}

		foreach ( $hosts as $h ) {
			$out[] = 'https://' . $h . $path;
			$out[] = 'http://' . $h . $path;
		}

		return array_values( array_unique( $out ) );
	}
}
