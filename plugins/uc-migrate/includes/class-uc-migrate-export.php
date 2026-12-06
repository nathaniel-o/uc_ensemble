<?php
/**
 * Export database + wp-content into a .zip archive.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Export {

	const BATCH_ROWS = 200;

	/** @var string[] */
	private $exclude_dir_names = array(
		'node_modules',
		'.git',
		'.svn',
		'.cache',
		'cache',
		'uc-migrate',
		'ai1wm-backups',
		'all-in-one-wp-migration',
	);

	/**
	 * Build a full site archive under uploads/uc-migrate/exports/.
	 *
	 * @param array{exclude_aio?:bool} $args Options.
	 * @return array{ok:bool,path?:string,url?:string,error?:string,manifest?:array}
	 */
	public function run( array $args = array() ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array(
				'ok'    => false,
				'error' => 'PHP ZipArchive extension is required.',
			);
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		UC_Migrate_Storage::ensure_dirs();

		$stamp    = gmdate( 'Ymd-His' );
		$work_dir = trailingslashit( UC_Migrate_Storage::staging_dir() ) . 'export-' . $stamp;
		wp_mkdir_p( $work_dir );

		$sql_path = trailingslashit( $work_dir ) . 'database.sql';
		$dump     = $this->dump_database( $sql_path );
		if ( ! $dump['ok'] ) {
			UC_Migrate_Storage::rrmdir( $work_dir );
			return $dump;
		}

		$content_dir = trailingslashit( $work_dir ) . 'wp-content';
		wp_mkdir_p( $content_dir );

		$exclude_aio = ! empty( $args['exclude_aio'] );
		$copied      = $this->copy_wp_content( WP_CONTENT_DIR, $content_dir, $exclude_aio );
		if ( ! $copied['ok'] ) {
			UC_Migrate_Storage::rrmdir( $work_dir );
			return $copied;
		}

		$manifest = array(
			'plugin'       => 'uc-migrate',
			'version'      => UC_MIGRATE_VERSION,
			'created_at'   => gmdate( 'c' ),
			'source_url'   => home_url( '/' ),
			'siteurl'      => site_url( '/' ),
			'table_prefix' => $GLOBALS['wpdb']->prefix,
			'wp_version'   => get_bloginfo( 'version' ),
			'php_version'  => PHP_VERSION,
			'includes'     => array(
				'database.sql',
				'wp-content/',
			),
			'file_count'   => $copied['file_count'],
			'sql_bytes'    => (int) filesize( $sql_path ),
		);

		$manifest_path = trailingslashit( $work_dir ) . 'manifest.json';
		file_put_contents(
			$manifest_path,
			wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);

		$zip_name = 'uc-migrate-' . $stamp . '.zip';
		$zip_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $zip_name;

		$zipped = $this->zip_directory( $work_dir, $zip_path );
		UC_Migrate_Storage::rrmdir( $work_dir );

		if ( ! $zipped['ok'] ) {
			return $zipped;
		}

		return array(
			'ok'       => true,
			'path'     => $zip_path,
			'url'      => trailingslashit( UC_Migrate_Storage::root_url() ) . 'exports/' . $zip_name,
			'manifest' => $manifest,
		);
	}

	/**
	 * Dump all tables with the current prefix into an SQL file.
	 *
	 * @return array{ok:bool,error?:string,tables?:int}
	 */
	public function dump_database( string $sql_path ): array {
		global $wpdb;

		$fh = fopen( $sql_path, 'wb' );
		if ( ! $fh ) {
			return array(
				'ok'    => false,
				'error' => 'Could not open SQL dump for writing.',
			);
		}

		$prefix = $wpdb->prefix;
		$like   = $wpdb->esc_like( $prefix ) . '%';
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		if ( ! is_array( $tables ) || empty( $tables ) ) {
			fclose( $fh );
			return array(
				'ok'    => false,
				'error' => 'No tables found for prefix ' . $prefix,
			);
		}

		fwrite( $fh, "-- UC Site Migrate SQL dump\n" );
		fwrite( $fh, '-- Generated: ' . gmdate( 'c' ) . "\n" );
		fwrite( $fh, '-- Prefix: ' . $prefix . "\n" );
		fwrite( $fh, "SET NAMES utf8mb4;\n" );
		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=0;\n\n" );

		foreach ( $tables as $table ) {
			$table = (string) $table;
			$this->dump_table( $fh, $table );
		}

		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=1;\n" );
		fclose( $fh );

		return array(
			'ok'     => true,
			'tables' => count( $tables ),
		);
	}

	/**
	 * @param resource $fh File handle.
	 */
	private function dump_table( $fh, string $table ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
		if ( ! is_array( $create ) || empty( $create[1] ) ) {
			return;
		}

		fwrite( $fh, "DROP TABLE IF EXISTS `{$table}`;\n" );
		fwrite( $fh, $create[1] . ";\n\n" );

		$offset = 0;
		while ( true ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` LIMIT %d OFFSET %d",
					self::BATCH_ROWS,
					$offset
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				$cols = array();
				$vals = array();
				foreach ( $row as $col => $val ) {
					$cols[] = '`' . str_replace( '`', '``', (string) $col ) . '`';
					if ( null === $val ) {
						$vals[] = 'NULL';
					} else {
						$vals[] = "'" . $this->sql_escape( (string) $val ) . "'";
					}
				}
				fwrite(
					$fh,
					'INSERT INTO `' . $table . '` (' . implode( ',', $cols ) . ') VALUES (' . implode( ',', $vals ) . ");\n"
				);
			}

			$offset += count( $rows );
			if ( count( $rows ) < self::BATCH_ROWS ) {
				break;
			}
		}

		fwrite( $fh, "\n" );
	}

	private function sql_escape( string $value ): string {
		global $wpdb;
		if ( method_exists( $wpdb, '_real_escape' ) ) {
			return $wpdb->_real_escape( $value );
		}
		return addslashes( $value );
	}

	/**
	 * Copy wp-content tree with excludes.
	 *
	 * @return array{ok:bool,file_count?:int,error?:string}
	 */
	private function copy_wp_content( string $src, string $dst, bool $exclude_aio ): array {
		$count   = 0;
		$src     = rtrim( $src, '/\\' );
		$src_len = strlen( $src );

		try {
			$dir = new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS );
			$filter = new RecursiveCallbackFilterIterator(
				$dir,
				function ( $current ) use ( $src_len, $exclude_aio ) {
					/** @var SplFileInfo $current */
					$full = $current->getPathname();
					$rel  = ltrim( substr( $full, $src_len ), '/\\' );
					return ! $this->should_exclude( $rel, $exclude_aio );
				}
			);
			$iterator = new RecursiveIteratorIterator( $filter, RecursiveIteratorIterator::SELF_FIRST );
		} catch ( Exception $e ) {
			return array(
				'ok'    => false,
				'error' => 'Could not read wp-content: ' . $e->getMessage(),
			);
		}

		foreach ( $iterator as $item ) {
			/** @var SplFileInfo $item */
			$full   = $item->getPathname();
			$rel    = ltrim( substr( $full, $src_len ), '/\\' );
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
					'error' => 'Failed to copy: ' . $rel,
				);
			}
			++$count;
		}

		return array(
			'ok'         => true,
			'file_count' => $count,
		);
	}

	private function should_exclude( string $rel, bool $exclude_aio ): bool {
		$parts = preg_split( '#[\\\\/]#', $rel );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		foreach ( $parts as $part ) {
			if ( in_array( $part, $this->exclude_dir_names, true ) ) {
				return true;
			}
		}
		if ( $exclude_aio ) {
			$lower = strtolower( $rel );
			if ( str_contains( $lower, 'all-in-one-wp-migration' ) ) {
				return true;
			}
		}
		// Skip our own storage even if nested oddly.
		if ( str_starts_with( $rel, 'uploads/uc-migrate' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Zip a directory's contents (not the directory name itself as sole root — files at zip root).
	 *
	 * @return array{ok:bool,error?:string}
	 */
	private function zip_directory( string $source_dir, string $zip_path ): array {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return array(
				'ok'    => false,
				'error' => 'Could not create zip archive.',
			);
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		$src_len    = strlen( $source_dir );

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $source_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
		} catch ( Exception $e ) {
			$zip->close();
			return array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		}

		foreach ( $iterator as $file ) {
			/** @var SplFileInfo $file */
			if ( ! $file->isFile() ) {
				continue;
			}
			$full    = $file->getPathname();
			$rel     = ltrim( substr( $full, $src_len ), '/\\' );
			$zip_rel = str_replace( '\\', '/', $rel );
			$zip->addFile( $full, $zip_rel );
		}

		$zip->close();

		if ( ! file_exists( $zip_path ) || filesize( $zip_path ) < 1 ) {
			return array(
				'ok'    => false,
				'error' => 'Zip archive was empty or missing after write.',
			);
		}

		return array( 'ok' => true );
	}
}
