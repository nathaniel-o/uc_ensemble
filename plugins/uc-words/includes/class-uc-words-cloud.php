<?php
/**
 * Word counts / site crawl (PHP fallback).
 *
 * @package UC_Words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Words_Cloud {

	const CRAWL_DELAY_USEC = 500000;
	const DEFAULT_MAX_DEPTH = 5;

	/**
	 * wordcloud.STOPWORDS — keep PHP fallback aligned with Python counts.
	 *
	 * @var string[]
	 */
	private $stopwords = array(
		'a', 'about', 'above', 'after', 'again', 'against', 'all', 'also', 'am', 'an', 'and', 'any',
		'are', "aren't", 'as', 'at', 'be', 'because', 'been', 'before', 'being', 'below', 'between',
		'both', 'but', 'by', 'can', "can't", 'cannot', 'com', 'could', "couldn't", 'did', "didn't",
		'do', 'does', "doesn't", 'doing', "don't", 'down', 'during', 'each', 'else', 'ever', 'few',
		'for', 'from', 'further', 'get', 'had', "hadn't", 'has', "hasn't", 'have', "haven't", 'having',
		'he', "he'd", "he'll", "he's", 'hence', 'her', 'here', "here's", 'hers', 'herself', 'him',
		'himself', 'his', 'how', "how's", 'however', 'http', 'i', "i'd", "i'll", "i'm", "i've", 'if',
		'in', 'into', 'is', "isn't", 'it', "it's", 'its', 'itself', 'just', 'k', "let's", 'like', 'me',
		'more', 'most', "mustn't", 'my', 'myself', 'no', 'nor', 'not', 'of', 'off', 'on', 'once',
		'only', 'or', 'other', 'otherwise', 'ought', 'our', 'ours', 'ourselves', 'out', 'over', 'own',
		'r', 'same', 'shall', "shan't", 'she', "she'd", "she'll", "she's", 'should', "shouldn't",
		'since', 'so', 'some', 'such', 'than', 'that', "that's", 'the', 'their', 'theirs', 'them',
		'themselves', 'then', 'there', "there's", 'therefore', 'these', 'they', "they'd", "they'll",
		"they're", "they've", 'this', 'those', 'through', 'to', 'too', 'under', 'until', 'up', 'very',
		'was', "wasn't", 'we', "we'd", "we'll", "we're", "we've", 'were', "weren't", 'what', "what's",
		'when', "when's", 'where', "where's", 'which', 'while', 'who', "who's", 'whom', 'why', "why's",
		'with', "won't", 'would', "wouldn't", 'www', 'you', "you'd", "you'll", "you're", "you've",
		'your', 'yours', 'yourself', 'yourselves',
	);

	/**
	 * Build word counts from a file path or URL.
	 *
	 * @param string $source File path or URL.
	 * @param array  $args   site, max_pages, top, keep_stops.
	 * @return array|WP_Error { counts: array<string,int>, pages: int, source: string }
	 */
	public function analyze( $source, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'site'       => false,
				'max_pages'  => UC_WORDS_DEFAULT_MAX_PAGES,
				'top'        => 100,
				'keep_stops' => false,
			)
		);

		$source = trim( (string) $source );
		if ( '' === $source ) {
			return new WP_Error( 'uc_words_empty', __( 'No source given.', 'uc-words' ) );
		}

		if ( $this->is_url( $source ) ) {
			if ( ! empty( $args['site'] ) ) {
				$text = $this->load_site_text( $source, (int) $args['max_pages'] );
			} else {
				$text = $this->text_from_url( $source );
			}
		} elseif ( is_readable( $source ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$text = file_get_contents( $source );
		} else {
			return new WP_Error( 'uc_words_source', __( 'Source is not a readable file or URL.', 'uc-words' ) );
		}

		if ( is_wp_error( $text ) ) {
			return $text;
		}
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return new WP_Error( 'uc_words_empty_text', __( 'No words found in input.', 'uc-words' ) );
		}

		$counts = $this->word_counts( $text, (bool) $args['keep_stops'], (int) $args['top'] );
		if ( empty( $counts ) ) {
			return new WP_Error( 'uc_words_empty_text', __( 'No words found in input.', 'uc-words' ) );
		}

		return array(
			'counts' => $counts,
			'source' => $source,
			'engine' => 'php',
		);
	}

	/**
	 * @param string $value Value.
	 * @return bool
	 */
	public function is_url( $value ) {
		return (bool) preg_match( '#^https?://#i', $value );
	}

	/**
	 * @param string $text       Text.
	 * @param bool   $keep_stops Keep stopwords.
	 * @param int    $top        Top N (0 = all).
	 * @return array<string,int>
	 */
	public function word_counts( $text, $keep_stops, $top ) {
		preg_match_all( "/[A-Za-z0-9']+/", strtolower( $text ), $matches );
		$tokens = $matches[0];
		$counts = array();

		foreach ( $tokens as $word ) {
			if ( ! isset( $counts[ $word ] ) ) {
				$counts[ $word ] = 0;
			}
			++$counts[ $word ];
		}

		// Match uc_words.core.text.word_counts: drop stops + len<=1 only when filtering stops.
		if ( ! $keep_stops ) {
			$stops = array_fill_keys( $this->stopwords, true );
			foreach ( array_keys( $counts ) as $word ) {
				if ( isset( $stops[ $word ] ) || strlen( $word ) <= 1 ) {
					unset( $counts[ $word ] );
				}
			}
		}

		arsort( $counts, SORT_NUMERIC );
		if ( $top > 0 ) {
			$counts = array_slice( $counts, 0, $top, true );
		}
		return $counts;
	}

	/**
	 * @param string $url URL.
	 * @return string|WP_Error
	 */
	private function text_from_url( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 30,
				'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
				'redirection'=> 5,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'uc_words_http', sprintf( /* translators: %d: HTTP status */ __( 'HTTP %d fetching URL.', 'uc-words' ), $code ) );
		}
		$body = wp_remote_retrieve_body( $response );
		return $this->html_to_text( $body );
	}

	/**
	 * @param string $html HTML.
	 * @return string
	 */
	private function html_to_text( $html ) {
		$html = preg_replace( '#<(script|style|noscript|template|svg|nav|footer|form)\b[^>]*>.*?</\1>#is', ' ', $html );
		$title = '';
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$title = wp_strip_all_tags( $m[1] );
		}
		$body = $html;
		foreach ( array( 'article', 'main', 'body' ) as $tag ) {
			if ( preg_match( '#<' . $tag . '\b[^>]*>(.*)</' . $tag . '>#is', $html, $m ) ) {
				$body = $m[1];
				break;
			}
		}
		$text = wp_strip_all_tags( $body );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( $title . ' ' . $text );
	}

	/**
	 * Crawl same-host pages (sitemap first, then shallow link crawl).
	 *
	 * @param string $seed      Seed URL.
	 * @param int    $max_pages Max pages.
	 * @return string|WP_Error
	 */
	private function load_site_text( $seed, $max_pages ) {
		$max_pages = max( 1, min( UC_WORDS_DEFAULT_MAX_PAGES, (int) $max_pages ) );
		$urls      = $this->discover_urls( $seed, $max_pages );
		if ( empty( $urls ) ) {
			return new WP_Error( 'uc_words_crawl', __( 'No pages found for site crawl.', 'uc-words' ) );
		}

		$chunks = array();
		foreach ( $urls as $i => $url ) {
			$text = $this->text_from_url( $url );
			if ( ! is_wp_error( $text ) && '' !== trim( $text ) ) {
				$chunks[] = $text;
			}
			if ( $i + 1 < count( $urls ) ) {
				usleep( self::CRAWL_DELAY_USEC );
			}
		}
		if ( empty( $chunks ) ) {
			return new WP_Error( 'uc_words_crawl', __( 'Could not fetch any pages.', 'uc-words' ) );
		}
		return implode( "\n", $chunks );
	}

	/**
	 * @param string $seed      Seed.
	 * @param int    $max_pages Cap.
	 * @return string[]
	 */
	private function discover_urls( $seed, $max_pages ) {
		$pages = $this->urls_from_sitemaps( $seed, $max_pages );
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
	 * @param string $seed      Seed.
	 * @param int    $max_pages Cap.
	 * @return string[]
	 */
	private function urls_from_sitemaps( $seed, $max_pages ) {
		$parts = wp_parse_url( $seed );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return array();
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . '/';
		$candidates = array(
			$origin . 'sitemap.xml',
			$origin . 'sitemap_index.xml',
			$origin . 'wp-sitemap.xml',
		);

		$robots = wp_remote_get(
			$origin . 'robots.txt',
			array(
				'timeout'    => 15,
				'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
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
	 * @param string $sitemap_url Sitemap URL.
	 * @param int    $budget      Budget.
	 * @return string[]
	 */
	private function parse_sitemap( $sitemap_url, $budget ) {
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
					'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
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
	 * @param string $seed      Seed.
	 * @param int    $max_pages Cap.
	 * @return string[]
	 */
	private function urls_from_crawl( $seed, $max_pages ) {
		$seed_norm = $this->normalize_url( $seed );
		if ( ! $seed_norm ) {
			return array();
		}
		$host  = strtolower( (string) wp_parse_url( $seed_norm, PHP_URL_HOST ) );
		$seen  = array();
		$ordered = array();
		$queue = array( array( $seed_norm, 0 ) );
		$max_depth = self::DEFAULT_MAX_DEPTH;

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
					'user-agent' => 'uc-words-wp/' . UC_WORDS_VERSION,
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
			$html = wp_remote_retrieve_body( $response );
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
	 * @param string $page_url  Page.
	 * @param string $html      HTML.
	 * @param string $seed_host Host.
	 * @return string[]
	 */
	private function extract_links( $page_url, $html, $seed_host ) {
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

	/**
	 * @param string $base Base URL.
	 * @param string $href Href.
	 * @return string
	 */
	private function absolutize( $base, $href ) {
		if ( preg_match( '#^https?://#i', $href ) ) {
			return $href;
		}
		$parts = wp_parse_url( $base );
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
	 * @param string $url URL.
	 * @return string|null
	 */
	private function normalize_url( $url ) {
		$url = strtok( $url, '#' );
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
		$lower = strtolower( $path );
		// Match uc_words.core.crawl.SKIP_SUFFIXES.
		$skip_suf = array(
			'.jpg', '.jpeg', '.png', '.gif', '.webp', '.svg', '.ico', '.css', '.js', '.mjs', '.map',
			'.pdf', '.zip', '.gz', '.tgz', '.mp3', '.mp4', '.webm', '.woff', '.woff2', '.ttf', '.eot',
			'.xml', '.json',
		);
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

	/**
	 * @param string $a Host a.
	 * @param string $b Host b.
	 * @return bool
	 */
	private function same_host( $a, $b ) {
		$a = preg_replace( '/^www\./i', '', $a );
		$b = preg_replace( '/^www\./i', '', $b );
		return strtolower( $a ) === strtolower( $b );
	}
}
