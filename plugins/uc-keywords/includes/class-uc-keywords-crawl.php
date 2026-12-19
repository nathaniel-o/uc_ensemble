<?php
/**
 * Sitemap / link crawl helpers.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Crawl {

	const CRAWL_DELAY_USEC = 500000;
	const UA               = 'uc-keywords-wp/';

	private UC_Keywords_Analyzer $analyzer;

	public function __construct( ?UC_Keywords_Analyzer $analyzer = null ) {
		$this->analyzer = $analyzer ?? new UC_Keywords_Analyzer();
	}

	public function is_url( string $value ): bool {
		return (bool) preg_match( '#^https?://#i', $value );
	}

	/**
	 * @return string|WP_Error
	 */
	public function text_from_url( string $url ) {
		$page = $this->page_from_url( $url );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		return $page['text'];
	}

	/**
	 * Fetch one URL and keep the HTML so a run can count inbound links.
	 *
	 * @return array{html:string,text:string}|WP_Error
	 */
	public function page_from_url( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 12,
				'user-agent'  => self::UA . UC_KEYWORDS_VERSION,
				'redirection' => 3,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'uc_keywords_http',
				sprintf(
					/* translators: %d: HTTP status */
					__( 'HTTP %d fetching URL.', 'uc-keywords' ),
					$code
				)
			);
		}
		$body = wp_remote_retrieve_body( $response );
		return array(
			'html' => $body,
			'text' => $this->analyzer->html_to_text( $body ),
		);
	}

	/**
	 * Unique normalized http(s) targets linked from this page.
	 *
	 * Internal links share the seed host. Nav and footer hrefs count, because
	 * they are real inbound links on the crawled site.
	 *
	 * @return array{internal: string[], external: string[]}
	 */
	public function links_from_html( string $page_url, string $html, string $seed_host ): array {
		$internal = array();
		$external = array();
		if ( ! preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', $html, $matches ) ) {
			return array(
				'internal' => array(),
				'external' => array(),
			);
		}
		foreach ( $matches[1] as $href ) {
			$href = trim( html_entity_decode( $href ) );
			if ( '' === $href || preg_match( '#^(mailto:|tel:|javascript:)#i', $href ) ) {
				continue;
			}
			$absolute = $this->absolutize( $page_url, $href );
			$norm     = $this->normalize_url( $absolute );
			if ( ! $norm ) {
				continue;
			}
			$host = (string) wp_parse_url( $norm, PHP_URL_HOST );
			if ( $this->same_host( $host, $seed_host ) ) {
				$internal[ $norm ] = true;
			} else {
				$external[ $norm ] = true;
			}
		}
		return array(
			'internal' => array_keys( $internal ),
			'external' => array_keys( $external ),
		);
	}

	/**
	 * Inbound counts among pages this run actually fetched.
	 *
	 * A backlink is one other crawled page that links to the target. Self-links
	 * and links to URLs outside the fetched set do not add to a page's inbound
	 * count. Internal and external href totals still include those other targets.
	 *
	 * @param array<string, array{internal?: string[], external?: string[]}> $pages Page URL => links.
	 * @return array{backlinks:int,pages_linked:int,orphan_pages:int,avg_backlinks_per_page:float,internal_links:int,external_links:int,by_page:array<string,int>}
	 */
	public function inbound_metrics( array $pages ): array {
		$by_page = array();
		foreach ( array_keys( $pages ) as $url ) {
			$by_page[ (string) $url ] = 0;
		}

		$internal_links = 0;
		$external_links = 0;
		foreach ( $pages as $from => $links ) {
			$internal = is_array( $links['internal'] ?? null ) ? $links['internal'] : array();
			$external = is_array( $links['external'] ?? null ) ? $links['external'] : array();
			$internal_links += count( $internal );
			$external_links += count( $external );
			$seen            = array();
			foreach ( $internal as $target ) {
				$target = (string) $target;
				if ( $target === (string) $from || isset( $seen[ $target ] ) || ! isset( $by_page[ $target ] ) ) {
					continue;
				}
				$seen[ $target ] = true;
				++$by_page[ $target ];
			}
		}

		$backlinks    = array_sum( $by_page );
		$pages_linked = 0;
		foreach ( $by_page as $n ) {
			if ( $n > 0 ) {
				++$pages_linked;
			}
		}
		$page_count = count( $by_page );
		arsort( $by_page, SORT_NUMERIC );

		return array(
			'backlinks'               => (int) $backlinks,
			'pages_linked'            => $pages_linked,
			'orphan_pages'            => max( 0, $page_count - $pages_linked ),
			'avg_backlinks_per_page'  => $page_count ? round( $backlinks / $page_count, 2 ) : 0.0,
			'internal_links'          => $internal_links,
			'external_links'          => $external_links,
			'by_page'                 => $by_page,
		);
	}

	/**
	 * @return string[]
	 */
	public function discover_urls( string $seed, int $max_pages ): array {
		$state = $this->initial_discover_state( $seed, $max_pages );
		$guard = 0;
		while ( empty( $state['done'] ) && $guard < 500 ) {
			$state = $this->discover_step( $state );
			++$guard;
		}
		return $state['found'];
	}

	/**
	 * State for one-request-at-a-time discovery. The runner stores this on the job
	 * so the browser is not left waiting on the whole crawl.
	 *
	 * @return array<string, mixed>
	 */
	public function initial_discover_state( string $seed, int $max_pages ): array {
		$norm  = $this->normalize_url( $seed );
		$parts = wp_parse_url( $norm ? $norm : $seed );
		$origin = ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) ? $parts['scheme'] . '://' . $parts['host'] . '/' : '';
		$home   = wp_parse_url( home_url( '/' ) );
		if ( $origin && ! empty( $home['host'] ) && $this->same_host( (string) $home['host'], (string) $parts['host'] ) ) {
			$origin = home_url( '/' );
		}
		return array(
			'seed'          => $norm ? $norm : '',
			'origin'        => $origin,
			'host'          => strtolower( (string) ( $parts['host'] ?? '' ) ),
			'max_pages'     => max( 1, min( 200, $max_pages ) ),
			'stage'         => 'robots',
			'sitemap_queue' => array(),
			'sitemap_seen'  => array(),
			'found'         => array(),
			'found_seen'    => array(),
			'crawl_queue'   => array(),
			'crawl_seen'    => array(),
			'message'       => __( 'Looking for pages…', 'uc-keywords' ),
			'done'          => false,
		);
	}

	/**
	 * One HTTP request (or the decision that discovery is finished).
	 *
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	public function discover_step( array $state ): array {
		if ( ! empty( $state['done'] ) ) {
			return $state;
		}
		$stage = (string) ( $state['stage'] ?? 'robots' );
		if ( 'robots' === $stage ) {
			return $this->discover_robots( $state );
		}
		if ( 'sitemaps' === $stage ) {
			return $this->discover_one_sitemap( $state );
		}
		if ( 'crawl' === $stage ) {
			return $this->discover_one_page( $state );
		}
		return $this->finish_discover( $state );
	}

	/**
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	private function discover_robots( array $state ): array {
		$origin = (string) ( $state['origin'] ?? '' );
		$queue  = array();
		if ( '' !== $origin ) {
			$response = wp_remote_get(
				$origin . 'robots.txt',
				array(
					'timeout'    => 10,
					'user-agent' => self::UA . UC_KEYWORDS_VERSION,
				)
			);
			if ( ! is_wp_error( $response ) ) {
				foreach ( explode( "\n", wp_remote_retrieve_body( $response ) ) as $line ) {
					if ( stripos( $line, 'sitemap:' ) === 0 ) {
						$loc = trim( substr( $line, 8 ) );
						if ( $loc ) {
							$queue[] = $loc;
						}
					}
				}
			}
			$queue[] = $origin . 'sitemap.xml';
			$queue[] = $origin . 'sitemap_index.xml';
			$queue[] = $origin . 'wp-sitemap.xml';
		}
		$state['sitemap_queue'] = array_values( array_unique( $queue ) );
		$state['stage']         = 'sitemaps';
		$state['message']       = __( 'Checking sitemaps…', 'uc-keywords' );
		return $state;
	}

	/**
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	private function discover_one_sitemap( array $state ): array {
		$queue = is_array( $state['sitemap_queue'] ?? null ) ? $state['sitemap_queue'] : array();
		$seen  = is_array( $state['sitemap_seen'] ?? null ) ? $state['sitemap_seen'] : array();
		while ( $queue && isset( $seen[ $queue[0] ] ) ) {
			array_shift( $queue );
		}
		if ( ! $queue ) {
			$state['sitemap_queue'] = array();
			if ( count( $state['found'] ) > 0 ) {
				return $this->finish_discover( $state );
			}
			$seed = (string) ( $state['seed'] ?? '' );
			$state['stage']       = $seed ? 'crawl' : 'done';
			$state['crawl_queue'] = $seed ? array( array( $seed, 0 ) ) : array();
			$state['message']     = __( 'No sitemap pages yet. Following links…', 'uc-keywords' );
			if ( ! $seed ) {
				return $this->finish_discover( $state );
			}
			return $state;
		}

		$current = (string) array_shift( $queue );
		$seen[ $current ]         = true;
		$state['sitemap_queue']   = $queue;
		$state['sitemap_seen']    = $seen;

		$response = wp_remote_get(
			$current,
			array(
				'timeout'     => 15,
				'user-agent'  => self::UA . UC_KEYWORDS_VERSION,
				'redirection' => 3,
			)
		);
		if ( ! is_wp_error( $response ) ) {
			list( $child_maps, $pages ) = $this->parse_sitemap_document( wp_remote_retrieve_body( $response ) );
			foreach ( $child_maps as $map ) {
				if ( ! isset( $seen[ $map ] ) ) {
					$state['sitemap_queue'][] = $map;
				}
			}
			foreach ( $pages as $page ) {
				$this->remember_found( $state, $page );
				if ( count( $state['found'] ) >= (int) $state['max_pages'] ) {
					return $this->finish_discover( $state );
				}
			}
		}

		$state['message'] = sprintf(
			/* translators: 1: pages found, 2: page cap */
			__( 'Sitemaps: %1$d / %2$d pages…', 'uc-keywords' ),
			count( $state['found'] ),
			(int) $state['max_pages']
		);
		return $state;
	}

	/**
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	private function discover_one_page( array $state ): array {
		$queue = is_array( $state['crawl_queue'] ?? null ) ? $state['crawl_queue'] : array();
		$seen  = is_array( $state['crawl_seen'] ?? null ) ? $state['crawl_seen'] : array();
		$item  = null;
		while ( $queue ) {
			$next = array_shift( $queue );
			$url  = (string) ( $next[0] ?? '' );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			$item = $next;
			break;
		}
		$state['crawl_queue'] = $queue;
		if ( ! $item ) {
			return $this->finish_discover( $state );
		}

		$url                  = (string) $item[0];
		$depth                = (int) ( $item[1] ?? 0 );
		$seen[ $url ]         = true;
		$state['crawl_seen']  = $seen;
		usleep( self::CRAWL_DELAY_USEC );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'user-agent'  => self::UA . UC_KEYWORDS_VERSION,
				'redirection' => 3,
			)
		);
		if ( ! is_wp_error( $response ) ) {
			$ctype = (string) wp_remote_retrieve_header( $response, 'content-type' );
			$html  = ( $ctype && false === stripos( $ctype, 'html' ) && false === stripos( $ctype, 'text/' ) )
				? ''
				: wp_remote_retrieve_body( $response );
			if ( '' !== $html ) {
				$this->remember_found( $state, $url );
				if ( $depth < 5 ) {
					foreach ( $this->extract_links( $url, $html, (string) $state['host'] ) as $link ) {
						if ( ! isset( $seen[ $link ] ) ) {
							$state['crawl_queue'][] = array( $link, $depth + 1 );
						}
					}
				}
			}
		}

		if ( count( $state['found'] ) >= (int) $state['max_pages'] ) {
			return $this->finish_discover( $state );
		}
		$state['message'] = sprintf(
			/* translators: 1: pages found, 2: page cap */
			__( 'Following links: %1$d / %2$d pages…', 'uc-keywords' ),
			count( $state['found'] ),
			(int) $state['max_pages']
		);
		return $state;
	}

	/**
	 * @param array<string, mixed> $state State.
	 */
	private function remember_found( array &$state, string $url ): void {
		$norm = $this->normalize_url( $url );
		if ( ! $norm || ! empty( $state['found_seen'][ $norm ] ) ) {
			return;
		}
		$host = (string) wp_parse_url( $norm, PHP_URL_HOST );
		if ( ! $this->same_host( $host, (string) ( $state['host'] ?? '' ) ) ) {
			return;
		}
		$state['found_seen'][ $norm ] = true;
		$state['found'][]             = $norm;
	}

	/**
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	private function finish_discover( array $state ): array {
		$seed = (string) ( $state['seed'] ?? '' );
		if ( $seed && empty( $state['found_seen'][ $seed ] ) ) {
			array_unshift( $state['found'], $seed );
			$state['found_seen'][ $seed ] = true;
		}
		$state['found']   = array_slice( $state['found'], 0, (int) $state['max_pages'] );
		$state['done']    = true;
		$state['stage']   = 'done';
		$state['message'] = sprintf(
			/* translators: %d: URL count */
			__( 'Discovered %d URL(s). Fetching…', 'uc-keywords' ),
			count( $state['found'] )
		);
		unset( $state['sitemap_queue'], $state['sitemap_seen'], $state['crawl_queue'], $state['crawl_seen'], $state['found_seen'] );
		return $state;
	}

	/**
	 * @return array{0: string[], 1: string[]}
	 */
	private function parse_sitemap_document( string $xml ): array {
		$sitemaps = array();
		$pages    = array();
		if ( '' === trim( $xml ) ) {
			return array( $sitemaps, $pages );
		}
		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( $xml );
		if ( false === $doc ) {
			return array( $sitemaps, $pages );
		}
		$doc->registerXPathNamespace( 'sm', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$locs = $doc->xpath( '//sm:loc|//loc' );
		if ( ! is_array( $locs ) ) {
			return array( $sitemaps, $pages );
		}
		$is_index = ( 'sitemapindex' === strtolower( $doc->getName() ) );
		foreach ( $locs as $loc ) {
			$value = trim( (string) $loc );
			if ( '' === $value ) {
				continue;
			}
			if ( $is_index ) {
				$sitemaps[] = $value;
			} else {
				$pages[] = $value;
			}
		}
		return array( $sitemaps, $pages );
	}

	/**
	 * @return string[]
	 */
	private function extract_links( string $page_url, string $html, string $seed_host ): array {
		$links = array();
		if ( ! preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', $html, $matches ) ) {
			return $links;
		}
		foreach ( $matches[1] as $href ) {
			$href = trim( html_entity_decode( $href ) );
			if ( '' === $href || preg_match( '#^(mailto:|tel:|javascript:)#i', $href ) ) {
				continue;
			}
			$absolute = $this->absolutize( $page_url, $href );
			$norm     = $this->normalize_url( $absolute );
			if ( ! $norm ) {
				continue;
			}
			$h = wp_parse_url( $norm, PHP_URL_HOST );
			if ( ! $this->same_host( (string) $h, $seed_host ) ) {
				continue;
			}
			$links[] = $norm;
		}
		return $links;
	}

	private function absolutize( string $base, string $href ): string {
		if ( preg_match( '#^https?://#i', $href ) ) {
			return $href;
		}
		$parts  = wp_parse_url( $base );
		$scheme = $parts['scheme'] ?? 'https';
		$host   = $parts['host'] ?? '';
		if ( str_starts_with( $href, '//' ) ) {
			return $scheme . ':' . $href;
		}
		if ( str_starts_with( $href, '/' ) ) {
			return $scheme . '://' . $host . $href;
		}
		$path = $parts['path'] ?? '/';
		$dir  = preg_replace( '#/[^/]*$#', '/', $path );
		return $scheme . '://' . $host . $dir . $href;
	}

	/**
	 * @return string|null
	 */
	public function normalize_url( string $url ) {
		$url   = strtok( $url, '#' );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		$path = $parts['path'] ?? '/';
		if ( '/' !== $path && str_ends_with( $path, '/' ) ) {
			$path = rtrim( $path, '/' );
		}
		$lower    = strtolower( $path );
		$skip_suf = array( '.jpg','.jpeg','.png','.gif','.webp','.svg','.ico','.css','.js','.mjs','.map','.pdf','.zip','.gz','.mp3','.mp4','.woff','.woff2','.ttf','.xml','.json' );
		foreach ( $skip_suf as $suf ) {
			if ( str_ends_with( $lower, $suf ) ) {
				return null;
			}
		}
		foreach ( array( '/wp-admin', '/wp-json', '/feed', '/trackback', '/xmlrpc.php' ) as $part ) {
			if ( false !== strpos( $lower, $part ) ) {
				return null;
			}
		}
		return strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] ) . $path;
	}

	private function same_host( string $a, string $b ): bool {
		$a = preg_replace( '/^www\./i', '', $a );
		$b = preg_replace( '/^www\./i', '', $b );
		return strtolower( $a ) === strtolower( $b );
	}
}
