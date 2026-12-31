<?php
/**
 * Serialized-safe find/replace for WordPress DB values.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Url_Replace {

	/** @var int */
	private $replacements = 0;

	/**
	 * How many string replacements were applied in the last run.
	 */
	public function get_count(): int {
		return $this->replacements;
	}

	/**
	 * Replace $search with $replace across common WP tables.
	 *
	 * @param string[] $searches Old URLs / paths.
	 * @param string   $replace  New URL.
	 * @return array{tables:int,rows:int,replacements:int}
	 */
	public function replace_in_database( array $searches, string $replace ): array {
		global $wpdb;

		$this->replacements = 0;
		$searches           = array_values(
			array_filter(
				array_map( 'strval', $searches ),
				static function ( $s ) {
					return '' !== $s;
				}
			)
		);

		$replace = untrailingslashit( $replace );
		if ( '' === $replace ) {
			return array(
				'tables'       => 0,
				'rows'         => 0,
				'replacements' => 0,
			);
		}

		// Drop searches that are the destination. A shorter old URL such as
		// http://localhost/uc.co is a prefix of http://localhost/uc.com, so it
		// still has to be replaced, but never by scanning the destination text.
		$searches = array_values(
			array_filter(
				$searches,
				static function ( $s ) use ( $replace ) {
					return $s !== $replace;
				}
			)
		);

		if ( empty( $searches ) ) {
			$this->force_home_and_siteurl( $replace );
			return array(
				'tables'       => 0,
				'rows'         => 0,
				'replacements' => 0,
			);
		}

		// Longer first so https://example.com beats http://example.com when both present.
		usort(
			$searches,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$tables_touched = 0;
		$rows_touched   = 0;

		foreach ( $this->url_tables() as $table ) {
			$columns = $this->text_columns( $table );
			$pk      = $this->primary_keys( $table );
			if ( empty( $columns ) || empty( $pk ) ) {
				continue;
			}

			$changed_in_table = false;
			$col_list         = array_values( array_unique( array_merge( $pk, $columns ) ) );
			$col_sql          = implode( ', ', array_map( array( $this, 'quote_ident' ), $col_list ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers only.
			$rows = $wpdb->get_results( "SELECT {$col_sql} FROM `{$table}`", ARRAY_A );
			if ( ! is_array( $rows ) ) {
				continue;
			}

			foreach ( $rows as $row ) {
				$updates = array();
				foreach ( $columns as $col ) {
					if ( ! isset( $row[ $col ] ) || null === $row[ $col ] ) {
						continue;
					}
					$original = $row[ $col ];
					if ( ! is_string( $original ) || '' === $original ) {
						continue;
					}
					$before = $this->replacements;
					$new    = $this->replace_value( $original, $searches, $replace );
					if ( $new !== $original ) {
						$updates[ $col ] = $new;
						$rows_touched   += ( $this->replacements > $before ) ? 1 : 0;
					}
				}
				if ( ! empty( $updates ) ) {
					$where = array();
					foreach ( $pk as $key_col ) {
						$where[ $key_col ] = $row[ $key_col ];
					}
					$wpdb->update( $table, $updates, $where );
					$changed_in_table = true;
				}
			}

			if ( $changed_in_table ) {
				++$tables_touched;
			}
		}

		// update_option() no-ops when the value cached at the start of the
		// request already equals the destination, which leaves the imported
		// source URL in the database.
		$this->force_home_and_siteurl( $replace );

		return array(
			'tables'       => $tables_touched,
			'rows'         => $rows_touched,
			'replacements' => $this->replacements,
		);
	}

	/**
	 * Replace URLs in text files under wp-content after the archive is restored.
	 *
	 * @param string[] $searches Old URLs.
	 * @return array{files:int,replacements:int}
	 */
	public function replace_in_files( array $searches, string $replace, string $root ): array {
		$replace = untrailingslashit( $replace );
		$files   = 0;
		$before  = $this->replacements;
		if ( '' === $replace || ! is_dir( $root ) ) {
			return array(
				'files'        => 0,
				'replacements' => 0,
			);
		}

		$skip_dirs = array( '.git', 'node_modules', 'uc-migrate', 'cache', 'upgrade', 'ai1wm-backups' );
		$exts      = array( 'php', 'js', 'css', 'html', 'htm', 'json', 'txt', 'svg', 'xml', 'md', 'scss', 'map' );

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $item ) {
			/** @var SplFileInfo $item */
			if ( ! $item->isFile() || ! $item->isReadable() || ! $item->isWritable() ) {
				continue;
			}
			$path = $item->getPathname();
			$rel  = ltrim( str_replace( '\\', '/', substr( $path, strlen( rtrim( $root, '/\\' ) ) ) ), '/' );
			foreach ( $skip_dirs as $skip ) {
				if ( $rel === $skip || str_starts_with( $rel, $skip . '/' ) || str_contains( $rel, '/' . $skip . '/' ) ) {
					continue 2;
				}
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $exts, true ) ) {
				continue;
			}
			if ( $item->getSize() > 8 * 1024 * 1024 ) {
				continue;
			}
			$original = file_get_contents( $path );
			if ( ! is_string( $original ) || '' === $original ) {
				continue;
			}
			$new = $this->str_replace_all( $original, $searches, $replace );
			if ( $new !== $original && false !== file_put_contents( $path, $new ) ) {
				++$files;
			}
		}

		return array(
			'files'        => $files,
			'replacements' => $this->replacements - $before,
		);
	}

	/**
	 * Replace inside one DB cell value (plain, serialized, or JSON).
	 *
	 * @param string[] $searches Searches.
	 */
	public function replace_value( string $data, array $searches, string $replace ): string {
		if ( $this->is_serialized( $data ) ) {
			$un = @unserialize( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			if ( false === $un && 'b:0;' !== $data ) {
				return $this->str_replace_all( $data, $searches, $replace );
			}
			$un = $this->replace_recursive( $un, $searches, $replace );
			return serialize( $un ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}

		$trimmed = ltrim( $data );
		if ( ( str_starts_with( $trimmed, '{' ) || str_starts_with( $trimmed, '[' ) ) ) {
			$json = json_decode( $data, true );
			if ( JSON_ERROR_NONE === json_last_error() && ( is_array( $json ) || is_object( $json ) ) ) {
				$json = $this->replace_recursive( $json, $searches, $replace );
				$out  = wp_json_encode( $json );
				return false === $out ? $this->str_replace_all( $data, $searches, $replace ) : $out;
			}
		}

		return $this->str_replace_all( $data, $searches, $replace );
	}

	/**
	 * @param mixed    $data     Data.
	 * @param string[] $searches Searches.
	 * @return mixed
	 */
	private function replace_recursive( $data, array $searches, string $replace ) {
		if ( is_string( $data ) ) {
			return $this->str_replace_all( $data, $searches, $replace );
		}
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				$data[ $k ] = $this->replace_recursive( $v, $searches, $replace );
			}
			return $data;
		}
		if ( is_object( $data ) ) {
			foreach ( get_object_vars( $data ) as $k => $v ) {
				$data->$k = $this->replace_recursive( $v, $searches, $replace );
			}
			return $data;
		}
		return $data;
	}

	/**
	 * Write home and siteurl directly.
	 *
	 * The alloptions cache is filled before the SQL import. update_option()
	 * then treats the destination URL as unchanged and skips the write.
	 */
	public function force_home_and_siteurl( string $url ): void {
		global $wpdb;

		$url = untrailingslashit( $url );
		if ( '' === $url ) {
			return;
		}

		wp_cache_flush();
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s",
					$url,
					$name
				)
			);
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_flush();
	}

	private function str_replace_all( string $data, array $searches, string $replace ): string {
		// Hold the destination aside first. http://localhost/uc.co is a prefix
		// of http://localhost/uc.com, so a second pass would turn it into uc.comm.
		$protect         = "\x00UCMKEEP\x00";
		$protect_escaped = "\x00UCMKEEPESC\x00";
		$escaped_replace = str_replace( '/', '\\/', $replace );
		if ( '' !== $replace && str_contains( $data, $replace ) ) {
			$data = str_replace( $replace, $protect, $data );
		}
		if ( $escaped_replace !== $replace && str_contains( $data, $escaped_replace ) ) {
			$data = str_replace( $escaped_replace, $protect_escaped, $data );
		}

		usort(
			$searches,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$pairs = array();
		foreach ( $searches as $search ) {
			if ( '' === $search || $search === $replace ) {
				continue;
			}
			$pairs[] = array( $search, $replace );
			$escaped_search  = str_replace( '/', '\\/', $search );
			$escaped_replace = str_replace( '/', '\\/', $replace );
			if ( $escaped_search !== $search ) {
				$pairs[] = array( $escaped_search, $escaped_replace );
			}
		}

		usort(
			$pairs,
			static function ( $a, $b ) {
				return strlen( $b[0] ) <=> strlen( $a[0] );
			}
		);

		$tokens = array();
		$i      = 0;
		foreach ( $pairs as $pair ) {
			$search      = $pair[0];
			$replacement = $pair[1];
			if ( ! str_contains( $data, $search ) ) {
				continue;
			}
			$token = "\x00UCM" . $i . "\x00";
			$count = 0;
			$data  = str_replace( $search, $token, $data, $count );
			$this->replacements += $count;
			$tokens[ $token ]    = $replacement;
			++$i;
		}

		if ( $tokens ) {
			$data = str_replace( array_keys( $tokens ), array_values( $tokens ), $data );
		}
		if ( str_contains( $data, $protect ) ) {
			$data = str_replace( $protect, $replace, $data );
		}
		if ( str_contains( $data, $protect_escaped ) ) {
			$data = str_replace( $protect_escaped, $escaped_replace, $data );
		}
		return $data;
	}

	private function is_serialized( string $data ): bool {
		$data = trim( $data );
		if ( 'N;' === $data ) {
			return true;
		}
		if ( strlen( $data ) < 4 || ':' !== $data[1] ) {
			return false;
		}
		$last = substr( $data, -1 );
		if ( ';' !== $last && '}' !== $last ) {
			return false;
		}
		$token = $data[0];
		return in_array( $token, array( 'a', 'O', 's', 'b', 'i', 'd', 'C', 'R', 'r' ), true );
	}

	/**
	 * Every base table in this database, including plugin tables such as AIOSEO.
	 *
	 * @return string[]
	 */
	private function url_tables(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$tables = $wpdb->get_col( 'SHOW FULL TABLES WHERE Table_type = "BASE TABLE"' );
		if ( ! is_array( $tables ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'strval', $tables ) ) );
	}

	/**
	 * String columns that can store a URL.
	 *
	 * @return string[]
	 */
	private function text_columns( string $table ): array {
		global $wpdb;

		$quoted = $this->quote_ident( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier only.
		$cols = $wpdb->get_results( "SHOW COLUMNS FROM {$quoted}", ARRAY_A );
		if ( ! is_array( $cols ) ) {
			return array();
		}

		$out = array();
		foreach ( $cols as $col ) {
			$name = isset( $col['Field'] ) ? (string) $col['Field'] : '';
			$type = isset( $col['Type'] ) ? strtolower( (string) $col['Type'] ) : '';
			if ( '' === $name || '' === $type ) {
				continue;
			}
			if ( in_array( $name, array( 'user_pass', 'user_activation_key' ), true ) ) {
				continue;
			}
			if ( str_ends_with( $name, '_hash' ) || 'url_hash' === $name ) {
				continue;
			}
			if ( preg_match( '/^(char|varchar|tinytext|text|mediumtext|longtext|json)\b/', $type ) ) {
				$out[] = $name;
			}
		}

		return $out;
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return $found === $table;
	}

	/**
	 * @return string[]
	 */
	private function primary_keys( string $table ): array {
		global $wpdb;

		$quoted = $this->quote_ident( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier only.
		$rows = $wpdb->get_results( "SHOW KEYS FROM {$quoted} WHERE Key_name = 'PRIMARY'", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) ( $a['Seq_in_index'] ?? 0 ) <=> (int) ( $b['Seq_in_index'] ?? 0 );
			}
		);

		$keys = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['Column_name'] ) ) {
				$keys[] = (string) $row['Column_name'];
			}
		}

		return $keys;
	}

	private function quote_ident( string $ident ): string {
		return '`' . str_replace( '`', '``', $ident ) . '`';
	}
}
