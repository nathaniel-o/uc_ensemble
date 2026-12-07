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

		$targets = array(
			$wpdb->options     => array( 'option_value' ),
			$wpdb->posts       => array( 'post_content', 'post_excerpt', 'guid', 'post_title' ),
			$wpdb->postmeta    => array( 'meta_value' ),
			$wpdb->comments    => array( 'comment_content', 'comment_author_url' ),
			$wpdb->commentmeta => array( 'meta_value' ),
			$wpdb->termmeta    => array( 'meta_value' ),
			$wpdb->terms       => array( 'name', 'slug' ),
			$wpdb->usermeta    => array( 'meta_value' ),
		);

		if ( ! empty( $wpdb->term_taxonomy ) ) {
			$targets[ $wpdb->term_taxonomy ] = array( 'description' );
		}

		foreach ( $targets as $table => $columns ) {
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			$pk = $this->primary_key( $table );
			if ( ! $pk ) {
				continue;
			}

			$changed_in_table = false;
			$col_list         = array_merge( array( $pk ), $columns );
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
					$wpdb->update( $table, $updates, array( $pk => $row[ $pk ] ) );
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
		$protect = "\x00UCMKEEP\x00";
		if ( '' !== $replace && str_contains( $data, $replace ) ) {
			$data = str_replace( $replace, $protect, $data );
		}

		usort(
			$searches,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$tokens = array();
		$i      = 0;
		foreach ( $searches as $search ) {
			if ( '' === $search || $search === $replace || ! str_contains( $data, $search ) ) {
				continue;
			}
			$token = "\x00UCM" . $i . "\x00";
			$count = 0;
			$data  = str_replace( $search, $token, $data, $count );
			$this->replacements += $count;
			$tokens[ $token ]    = $replace;
			++$i;
		}

		if ( $tokens ) {
			$data = str_replace( array_keys( $tokens ), array_values( $tokens ), $data );
		}
		if ( str_contains( $data, $protect ) ) {
			$data = str_replace( $protect, $replace, $data );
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

	private function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return $found === $table;
	}

	private function primary_key( string $table ): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
		if ( ! is_array( $row ) || empty( $row['Column_name'] ) ) {
			return null;
		}
		return $row['Column_name'];
	}

	private function quote_ident( string $ident ): string {
		return '`' . str_replace( '`', '``', $ident ) . '`';
	}
}
