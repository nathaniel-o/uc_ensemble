<?php
/**
 * Chunked keyword run jobs (AJAX steps).
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Runner {

	const OPTION = 'uc_keywords_run_job';
	const PAGES_PER_STEP = 1;

	private UC_Keywords_Analyzer $analyzer;
	private UC_Keywords_Crawl $crawl;

	public function __construct() {
		$this->analyzer = new UC_Keywords_Analyzer();
		$this->crawl    = new UC_Keywords_Crawl( $this->analyzer );
	}

	/**
	 * @param array $args source, site, max_pages, top, ngram_max, keep_stops, paste_text.
	 * @return array|WP_Error
	 */
	public function start( array $args ) {
		UC_Keywords_Storage::ensure_dirs();

		$args = wp_parse_args(
			$args,
			array(
				'source'     => '',
				'site'       => false,
				'max_pages'  => 50,
				'top'        => 100,
				'ngram_max'  => 3,
				'keep_stops' => false,
				'paste_text' => '',
			)
		);

		$stamp = gmdate( 'Ymd-His' );
		$job   = array(
			'stamp'              => $stamp,
			'source'             => (string) $args['source'],
			'site'               => ! empty( $args['site'] ),
			'max_pages'          => max( 1, min( 200, (int) $args['max_pages'] ) ),
			'top'                => max( 0, (int) $args['top'] ),
			'ngram_max'          => max( 1, min( 6, (int) $args['ngram_max'] ) ),
			'keep_stops'         => ! empty( $args['keep_stops'] ),
			'urls'               => array(),
			'index'              => 0,
			'total_words'        => 0,
			'significant_words'  => 0,
			'pages_ok'           => 0,
			'staging'            => trailingslashit( UC_Keywords_Storage::staging_dir() ) . 'run-' . $stamp,
			'phase'              => 'fetch',
			'host'               => '',
		);

		$host = wp_parse_url( (string) $args['source'], PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			$job['host'] = strtolower( $host );
		}

		if ( ! empty( $args['paste_text'] ) ) {
			$job['source'] = $job['source'] ?: 'pasted-text';
			$job['urls']   = array( '__paste__' );
			$this->cancel();
			wp_mkdir_p( $job['staging'] );
			file_put_contents( trailingslashit( $job['staging'] ) . 'paste.txt', (string) $args['paste_text'] );
			update_option( self::OPTION, $job, false );
			return array(
				'message' => __( 'Started paste-text run…', 'uc-keywords' ),
				'percent' => 1,
			);
		}

		$source = trim( (string) $args['source'] );
		if ( '' === $source ) {
			return new WP_Error( 'uc_keywords_empty', __( 'No source given.', 'uc-keywords' ) );
		}

		if ( ! $this->crawl->is_url( $source ) ) {
			return new WP_Error( 'uc_keywords_source', __( 'Source must be an http(s) URL (or use paste text).', 'uc-keywords' ) );
		}

		if ( $job['site'] ) {
			$job['phase']   = 'discover';
			$job['discover'] = $this->crawl->initial_discover_state( $source, $job['max_pages'] );
		} else {
			$job['urls'] = array( $source );
		}

		$this->cancel();
		wp_mkdir_p( $job['staging'] );
		file_put_contents(
			trailingslashit( $job['staging'] ) . 'counts.json',
			wp_json_encode( new stdClass() )
		);
		update_option( self::OPTION, $job, false );

		if ( 'discover' === $job['phase'] ) {
			return array(
				'message' => __( 'Looking for pages…', 'uc-keywords' ),
				'percent' => 2,
			);
		}

		return array(
			'message' => __( 'Fetching…', 'uc-keywords' ),
			'percent' => 5,
		);
	}

	/**
	 * @return array|WP_Error
	 */
	public function step() {
		$job = get_option( self::OPTION );
		if ( ! is_array( $job ) ) {
			return new WP_Error( 'uc_keywords_none', __( 'No active keyword run.', 'uc-keywords' ) );
		}

		if ( 'discover' === ( $job['phase'] ?? '' ) ) {
			$state = $this->crawl->discover_step( is_array( $job['discover'] ?? null ) ? $job['discover'] : array() );
			if ( empty( $state['done'] ) ) {
				$job['discover'] = $state;
				update_option( self::OPTION, $job, false );
				$found = count( $state['found'] ?? array() );
				$cap   = max( 1, (int) ( $state['max_pages'] ?? $job['max_pages'] ?? 1 ) );
				return array(
					'done'    => false,
					'percent' => min( 8, 2 + (int) floor( ( $found / $cap ) * 6 ) ),
					'message' => (string) ( $state['message'] ?? __( 'Looking for pages…', 'uc-keywords' ) ),
				);
			}

			$urls = is_array( $state['found'] ?? null ) ? $state['found'] : array();
			if ( ! $urls ) {
				$this->cancel();
				return new WP_Error( 'uc_keywords_crawl', __( 'No pages found for site crawl.', 'uc-keywords' ) );
			}
			$job['urls']  = $urls;
			$job['phase'] = 'fetch';
			unset( $job['discover'] );
			update_option( self::OPTION, $job, false );
			return array(
				'done'    => false,
				'percent' => 8,
				'message' => (string) ( $state['message'] ?? '' ),
			);
		}

		$urls  = $job['urls'] ?? array();
		$total = max( count( $urls ), 1 );
		$index = (int) ( $job['index'] ?? 0 );

		if ( $index >= count( $urls ) ) {
			return $this->finalize( $job );
		}

		$counts_path = trailingslashit( $job['staging'] ) . 'counts.json';
		$acc         = array();
		if ( is_readable( $counts_path ) ) {
			$decoded = json_decode( (string) file_get_contents( $counts_path ), true );
			if ( is_array( $decoded ) ) {
				$acc = $decoded;
			}
		}

		$links_path = trailingslashit( $job['staging'] ) . 'links.json';
		$link_pages = array();
		if ( is_readable( $links_path ) ) {
			$decoded_links = json_decode( (string) file_get_contents( $links_path ), true );
			if ( is_array( $decoded_links ) ) {
				$link_pages = $decoded_links;
			}
		}
		$host = (string) ( $job['host'] ?? '' );

		$processed = 0;
		while ( $index < count( $urls ) && $processed < self::PAGES_PER_STEP ) {
			$url  = $urls[ $index ];
			$text = '';
			$html = '';
			if ( '__paste__' === $url ) {
				$text = (string) file_get_contents( trailingslashit( $job['staging'] ) . 'paste.txt' );
			} else {
				$result = $this->crawl->page_from_url( $url );
				if ( ! is_wp_error( $result ) ) {
					$text = (string) ( $result['text'] ?? '' );
					$html = (string) ( $result['html'] ?? '' );
				}
			}

			if ( '' !== trim( $text ) ) {
				$page_counts = $this->analyzer->keyword_counts(
					$text,
					(bool) $job['keep_stops'],
					0,
					(int) $job['ngram_max']
				);
				$acc = $this->analyzer->merge_counts( $acc, $page_counts );

				$tokens = $this->analyzer->tokenize( $text );
				$job['total_words'] = (int) $job['total_words'] + count( $tokens );
				foreach ( $tokens as $t ) {
					if ( strlen( $t ) <= 1 ) {
						continue;
					}
					if ( ! empty( $job['keep_stops'] ) || ! $this->analyzer->is_stopword( $t ) ) {
						$job['significant_words'] = (int) $job['significant_words'] + 1;
					}
				}
				$job['pages_ok'] = (int) $job['pages_ok'] + 1;
				file_put_contents(
					trailingslashit( $job['staging'] ) . 'page-' . $job['pages_ok'] . '.txt',
					$text
				);

				if ( '__paste__' !== $url && '' !== $html ) {
					$page_url = $this->crawl->normalize_url( (string) $url );
					if ( ! $page_url ) {
						$page_url = (string) $url;
					}
					if ( '' === $host ) {
						$parsed_host = wp_parse_url( $page_url, PHP_URL_HOST );
						$host        = is_string( $parsed_host ) ? strtolower( $parsed_host ) : '';
						$job['host'] = $host;
					}
					$link_pages[ $page_url ] = $this->crawl->links_from_html( $page_url, $html, $host );
				}
			}

			++$index;
			++$processed;
		}

		file_put_contents( $counts_path, wp_json_encode( $acc ) );
		file_put_contents( $links_path, wp_json_encode( $link_pages ) );
		$job['index'] = $index;
		update_option( self::OPTION, $job, false );

		$percent = 5 + (int) floor( ( $index / $total ) * 85 );
		return array(
			'done'    => false,
			'percent' => min( 95, $percent ),
			'message' => sprintf(
				/* translators: 1: current, 2: total */
				__( 'Processed %1$d / %2$d…', 'uc-keywords' ),
				$index,
				count( $urls )
			),
		);
	}

	/**
	 * @param array $job Job.
	 * @return array|WP_Error
	 */
	private function finalize( array $job ) {
		UC_Keywords_Storage::ensure_dirs();
		$counts_path = trailingslashit( $job['staging'] ) . 'counts.json';
		$counts      = array();
		if ( is_readable( $counts_path ) ) {
			$decoded = json_decode( (string) file_get_contents( $counts_path ), true );
			if ( is_array( $decoded ) ) {
				$counts = $decoded;
			}
		}
		if ( empty( $counts ) ) {
			$this->cancel();
			return new WP_Error( 'uc_keywords_empty_text', __( 'No words found in input.', 'uc-keywords' ) );
		}

		arsort( $counts, SORT_NUMERIC );
		$top = (int) $job['top'];
		if ( $top > 0 ) {
			$counts = array_slice( $counts, 0, $top, true );
		}

		$pages = max( (int) $job['pages_ok'], 1 );
		$metrics = array(
			'total_words'              => (int) $job['total_words'],
			'significant_words'        => (int) $job['significant_words'],
			'unique_keywords'          => count( $counts ),
			'pages'                    => (int) $job['pages_ok'],
			'avg_significant_per_page' => round( ( (int) $job['significant_words'] ) / $pages, 2 ),
		);

		$backlink_pages = array();
		$links_path     = trailingslashit( $job['staging'] ) . 'links.json';
		if ( is_readable( $links_path ) ) {
			$decoded_links = json_decode( (string) file_get_contents( $links_path ), true );
			if ( is_array( $decoded_links ) && $decoded_links ) {
				$inbound         = $this->crawl->inbound_metrics( $decoded_links );
				$backlink_pages  = $inbound['by_page'];
				$metrics['backlinks']              = (int) $inbound['backlinks'];
				$metrics['pages_linked']           = (int) $inbound['pages_linked'];
				$metrics['orphan_pages']           = (int) $inbound['orphan_pages'];
				$metrics['avg_backlinks_per_page'] = (float) $inbound['avg_backlinks_per_page'];
				$metrics['internal_links']         = (int) $inbound['internal_links'];
				$metrics['external_links']         = (int) $inbound['external_links'];
			}
		}

		$md      = $this->analyzer->to_markdown( $counts, $metrics, (string) $job['source'], $backlink_pages );
		$stamp   = (string) $job['stamp'];
		$md_name = 'uc-keywords-' . $stamp . '.md';
		$md_path = trailingslashit( UC_Keywords_Storage::runs_dir() ) . $md_name;
		file_put_contents( $md_path, $md );

		$source = (string) $job['source'];
		$host   = wp_parse_url( $source, PHP_URL_HOST );
		$title  = $host ? preg_replace( '/^www\./i', '', (string) $host ) : $source;
		if ( '' === $title ) {
			$title = $md_name;
		}

		$manifest = array(
			'plugin'     => 'uc-keywords',
			'version'    => UC_KEYWORDS_VERSION,
			'source'     => $source,
			'title'      => $title,
			'site'       => ! empty( $job['site'] ),
			'stamp'      => $stamp,
			'file'       => $md_name,
			'metrics'    => $metrics,
			'top'        => $top,
			'ngram_max'  => (int) $job['ngram_max'],
			'keep_stops' => ! empty( $job['keep_stops'] ),
			'created'    => gmdate( 'c' ),
		);
		file_put_contents(
			trailingslashit( UC_Keywords_Storage::runs_dir() ) . 'uc-keywords-' . $stamp . '.json',
			wp_json_encode( $manifest, JSON_PRETTY_PRINT )
		);

		if ( ! empty( $job['staging'] ) && is_dir( $job['staging'] ) ) {
			UC_Keywords_Storage::rrmdir( $job['staging'] );
		}
		delete_option( self::OPTION );

		return array(
			'done'     => true,
			'percent'  => 100,
			'message'  => sprintf(
				/* translators: %s: filename */
				__( 'Saved %s', 'uc-keywords' ),
				$md_name
			),
			'filename' => $md_name,
			'metrics'  => $metrics,
		);
	}

	public function cancel(): void {
		$job = get_option( self::OPTION );
		if ( is_array( $job ) && ! empty( $job['staging'] ) && is_dir( $job['staging'] ) ) {
			UC_Keywords_Storage::rrmdir( $job['staging'] );
		}
		delete_option( self::OPTION );
	}

}
