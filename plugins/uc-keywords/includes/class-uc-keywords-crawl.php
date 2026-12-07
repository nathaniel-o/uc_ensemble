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
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'user-agent'  => self::UA . UC_KEYWORDS_VERSION,
				'redirection' => 5,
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
		return $this->analyzer->html_to_text( $body );
	}

	/**
	 * @return string[]
	 */
	public function discover_urls( string $seed, int $max_pages ): array {
		$max_pages = max( 1, min( 200, $max_pages ) );
		$pages     = $this->urls_from_sitemaps( $seed, $max_pages );
		if ( empty( $pages ) ) {
			$pages = $this->urls_from_crawl( $seed, $max_pages );
		}
		$seed_norm = $this->normalize_url( $seed );
		if ( $seed_norm && ! in_array( $seed_norm, $pages, true ) ) {
			array_unshift( $pages, $seed_norm );
		}
		return array_slice( $pages, 0, $max_pages );
	}

	/**
	 * @return string[]
	 */
	private function urls_from_sitemaps( string $seed, int $max_pages ): array {
		$parts = wp_parse_url( $seed );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return array();
		}
		$origin     = $parts['scheme'] . '://' . $parts['host'] . '/';
		$candidates = array(
			$origin . 'sitemap.xml',
			$origin . 'sitemap_index.xml',
			$origin . 'wp-sitemap.xml',
		);

		$robots = wp_remote_get(
			$origin . 'robots.txt',
			array(
				'timeout'    => 15,
				'user-agent' => self::UA . UC_KEYWORDS_VERSION,
			)
		);
		if ( ! is_wp_error( $robots ) ) {
			foreach ( explode( "\n", wp_remote_retrieve_body( $robots ) ) as $line ) {
				if ( stripos( $line, 'sitemap:' ) === 0 ) {
					$loc = trim( substr( $line, 8 ) );
					if ( $loc ) {
						array_unshift( $candidates, $loc );
					}
				}
			}
		}

		$found = array();
		$seen  = array();
		$host  = strtolower( $parts['host'] );
		foreach ( array_unique( $candidates ) as $sm ) {
			foreach ( $this->parse_sitemap( $sm, $max_pages ) as $url ) {
				$norm = $this->normalize_url( $url );
				if ( ! $norm || isset( $seen[ $norm ] ) ) {
					continue;
				}
				$uh = wp_parse_url( $norm, PHP_URL_HOST );
				if ( ! $this->same_host( (string) $uh, $host ) ) {
					continue;
				}
				$seen[ $norm ] = true;
				$found[]       = $norm;
				if ( count( $found ) >= $max_pages ) {
					return $found;
				}
			}
		}
		return $found;
	}

	/**
	 * @return string[]
	 */
	private function parse_sitemap( string $sitemap_url, int $budget ): array {
		$queue     = array( $sitemap_url );
		$seen_maps = array();
		$found     = array();

		while ( $queue && count( $found ) < $budget ) {
			$current = array_shift( $queue );
			if ( isset( $seen_maps[ $current ] ) ) {
				continue;
			}
			$seen_maps[ $current ] = true;

			$response = wp_remote_get(
				$current,
				array(
					'timeout'    => 30,
					'user-agent' => self::UA . UC_KEYWORDS_VERSION,
				)
			);
			if ( is_wp_error( $response ) ) {
				continue;
			}
			$xml = wp_remote_retrieve_body( $response );
			if ( '' === $xml ) {
				continue;
			}

			libxml_use_internal_errors( true );
			$doc = simplexml_load_string( $xml );
			if ( false === $doc ) {
				continue;
			}

			$doc->registerXPathNamespace( 'sm', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
			$name = strtolower( $doc->getName() );

			if ( 'sitemapindex' === $name ) {
				foreach ( $doc->xpath( '//sm:loc|//loc' ) as $loc ) {
					$queue[] = (string) $loc;
				}
				continue;
			}

			foreach ( $doc->xpath( '//sm:loc|//loc' ) as $loc ) {
				$found[] = (string) $loc;
				if ( count( $found ) >= $budget ) {
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * @return string[]
	 */
	private function urls_from_crawl( string $seed, int $max_pages ): array {
		$seed_norm = $this->normalize_url( $seed );
		if ( ! $seed_norm ) {
			return array();
		}
		$host    = strtolower( (string) wp_parse_url( $seed_norm, PHP_URL_HOST ) );
		$seen    = array();
		$ordered = array();
		$queue   = array( array( $seed_norm, 0 ) );
		$max_depth = 5;

		while ( $queue && count( $ordered ) < $max_pages ) {
			list( $url, $depth ) = array_shift( $queue );
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;

			$response = wp_remote_get(
				$url,
				array(
					'timeout'    => 30,
					'user-agent' => self::UA . UC_KEYWORDS_VERSION,
				)
			);
			usleep( self::CRAWL_DELAY_USEC );
			if ( is_wp_error( $response ) ) {
				continue;
			}
			$ctype = (string) wp_remote_retrieve_header( $response, 'content-type' );
			if ( $ctype && false === stripos( $ctype, 'html' ) && false === stripos( $ctype, 'text/' ) ) {
				continue;
			}
			$html      = wp_remote_retrieve_body( $response );
			$ordered[] = $url;
			if ( $depth >= $max_depth ) {
				continue;
			}
			foreach ( $this->extract_links( $url, $html, $host ) as $link ) {
				if ( ! isset( $seen[ $link ] ) ) {
					$queue[] = array( $link, $depth + 1 );
				}
			}
		}
		return $ordered;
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
