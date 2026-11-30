<?php
/**
 * Jargon File lookup (PHP).
 *
 * @package UC_Words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Words_Define {

	const DEFAULT_INDEX = 'http://www.catb.org/jargon/oldversions/';
	const FALLBACK_URL  = 'http://www.catb.org/jargon/oldversions/jarg447.txt';

	/**
	 * Look up a term.
	 *
	 * @param string $term Term.
	 * @param array  $args Optional fetch/cache flags.
	 * @return string|WP_Error
	 */
	public function lookup( $term, $args = array() ) {
		$term = trim( wp_strip_all_tags( (string) $term ) );
		if ( '' === $term ) {
			return new WP_Error( 'uc_words_empty', __( 'No term given.', 'uc-words' ) );
		}

		$args = wp_parse_args(
			$args,
			array(
				'fetch' => false,
				'cache' => false,
			)
		);

		$path = $this->resolve_file( (bool) $args['fetch'], (bool) $args['cache'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$entry = $this->find_entry( $path, $term );
		if ( null === $entry ) {
			return new WP_Error(
				'uc_words_missing',
				sprintf(
					/* translators: %s: search term */
					__( 'No entry for "%s".', 'uc-words' ),
					$term
				)
			);
		}

		return $entry;
	}

	/**
	 * Resolve jargon.txt path.
	 *
	 * @param bool $fetch Force download.
	 * @param bool $cache Cache after download.
	 * @return string|WP_Error Absolute path.
	 */
	private function resolve_file( $fetch, $cache ) {
		$settings = get_option( 'uc_words_settings', array() );
		$local    = isset( $settings['jargon_file'] ) ? (string) $settings['jargon_file'] : '';

		if ( ! $fetch && $local && is_readable( $local ) ) {
			return $local;
		}

		$upload = $this->upload_jargon_path();
		if ( ! $fetch && is_readable( $upload ) ) {
			return $upload;
		}

		$url = $this->discover_url();
		if ( is_wp_error( $url ) ) {
			$url = self::FALLBACK_URL;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 120,
				'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'uc_words_fetch', __( 'Could not download Jargon File.', 'uc-words' ) );
		}

		$body = wp_remote_retrieve_body( $response );
		// Upstream Latin-1 → UTF-8.
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$body = mb_convert_encoding( $body, 'UTF-8', 'ISO-8859-1' );
		}

		if ( $cache ) {
			$dir = dirname( $upload );
			if ( ! wp_mkdir_p( $dir ) ) {
				return new WP_Error( 'uc_words_cache', __( 'Could not create cache directory.', 'uc-words' ) );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $upload, $body ) ) {
				return new WP_Error( 'uc_words_cache', __( 'Could not write jargon cache.', 'uc-words' ) );
			}
			return $upload;
		}

		$tmp = wp_tempnam( 'uc-words-jargon' );
		if ( ! $tmp ) {
			return new WP_Error( 'uc_words_tmp', __( 'Could not create temp file.', 'uc-words' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $tmp, $body );
		return $tmp;
	}

	/**
	 * Discover highest jargNNN.txt from index.
	 *
	 * @return string|WP_Error
	 */
	private function discover_url() {
		$index = trailingslashit( self::DEFAULT_INDEX );
		$response = wp_remote_get(
			$index,
			array(
				'timeout'    => 25,
				'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$html = wp_remote_retrieve_body( $response );
		if ( ! preg_match_all( '/jarg([0-9]+)\.txt/i', $html, $matches ) ) {
			return new WP_Error( 'uc_words_index', __( 'Index discovery failed.', 'uc-words' ) );
		}

		$best_file = '';
		$best_key  = array( -1, -1, -1 );
		foreach ( array_unique( $matches[1] ) as $ver ) {
			$key = $this->version_sort_key( $ver );
			if ( $key > $best_key ) {
				$best_key  = $key;
				$best_file = 'jarg' . $ver . '.txt';
			}
		}
		if ( ! $best_file ) {
			return new WP_Error( 'uc_words_index', __( 'Index discovery failed.', 'uc-words' ) );
		}
		return $index . $best_file;
	}

	/**
	 * @param string $n Digit suffix.
	 * @return array{0:int,1:int,2:int}
	 */
	private function version_sort_key( $n ) {
		if ( preg_match( '/^29([0-9]{2})$/', $n, $m ) ) {
			return array( 2, 9, (int) $m[1] );
		}
		if ( preg_match( '/^([0-9])([0-9])([0-9])$/', $n, $m ) ) {
			return array( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		return array( 0, 0, 0 );
	}

	/**
	 * Cached jargon path under uploads.
	 *
	 * @return string
	 */
	private function upload_jargon_path() {
		$upload = wp_upload_dir();
		return trailingslashit( $upload['basedir'] ) . 'uc-words/jargon.txt';
	}

	/**
	 * Exact match on :term: heads.
	 *
	 * @param string $path File path.
	 * @param string $term Term.
	 * @return string|null
	 */
	private function find_entry( $path, $term ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return null;
		}

		$want      = strtolower( $term );
		$lines     = preg_split( "/\r\n|\n|\r/", $contents );
		$printing  = false;
		$out       = array();

		foreach ( $lines as $line ) {
			if ( preg_match( '/^:([^:]+):/', $line, $m ) ) {
				if ( $printing ) {
					break;
				}
				if ( strtolower( $m[1] ) === $want ) {
					$printing = true;
					$out[]    = $line;
				}
				continue;
			}
			if ( $printing ) {
				$out[] = $line;
			}
		}

		return $printing ? implode( "\n", $out ) : null;
	}
}
