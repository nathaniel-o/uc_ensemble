<?php
/**
 * Approximate prior-month search volume for up to five terms.
 *
 * Keyword Planner-style monthly averages come from a public volume API.
 * Google Trends supplies the month-to-month shape used to scale those
 * averages onto the previous calendar month.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Volume {

	const MAX_TERMS     = 5;
	const COUNTRY       = 'us';
	const GEO           = 'US';
	const CACHE_TTL     = 1209600; // 14 days.
	const BROWSER_UA    = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36';
	const VOLUME_API    = 'https://api.seodata.dev/v1/keyword';
	const TRENDS_WARM   = 'https://trends.google.com/trends/explore?hl=en-US';
	const TRENDS_EXPLORE = 'https://trends.google.com/trends/api/explore';
	const TRENDS_SERIES = 'https://trends.google.com/trends/api/widgetdata/multiline';

	/**
	 * Previous calendar month and the 12-month window that ends with it.
	 *
	 * @return array{month:string,label:string,start:string,end:string,range:string}
	 */
	public function period(): array {
		$tz    = wp_timezone();
		$now   = new DateTimeImmutable( 'now', $tz );
		$end   = $now->modify( 'first day of this month' )->modify( '-1 day' );
		$start = $end->modify( 'first day of this month' )->modify( '-11 months' );

		return array(
			'month' => $end->format( 'Y-m' ),
			'label' => $end->format( 'F Y' ),
			'start' => $start->format( 'Y-m-d' ),
			'end'   => $end->format( 'Y-m-d' ),
			'range' => $start->format( 'Y-m-d' ) . ' ' . $end->format( 'Y-m-d' ),
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function latest_results(): ?array {
		$path = $this->results_path();
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$decoded = json_decode( (string) file_get_contents( $path ), true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * @param string $raw One term per line.
	 * @return array<string, mixed>|WP_Error
	 */
	public function lookup_text( string $raw ) {
		$terms = $this->parse_terms( $raw );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return $this->lookup( $terms );
	}

	/**
	 * @param string[] $terms Terms.
	 * @return array<string, mixed>|WP_Error
	 */
	public function lookup( array $terms ) {
		$period = $this->period();
		$rows   = array();
		$fresh  = array();

		foreach ( $terms as $term ) {
			$cached = $this->cached_volume( $term, $period['month'] );
			if ( is_array( $cached ) ) {
				$rows[ $term ] = $cached;
				continue;
			}
			$fresh[] = $term;
		}

		foreach ( $fresh as $i => $term ) {
			if ( $i > 0 ) {
				usleep( 250000 );
			}
			$got = $this->fetch_average_volume( $term );
			if ( is_wp_error( $got ) ) {
				return $got;
			}
			$rows[ $term ] = $got;
			$this->store_volume( $term, $period['month'], $got );
		}

		$series = $this->trends_series( $terms, $period );
		$scaled = ! is_wp_error( $series );

		$out_rows = array();
		foreach ( $terms as $term ) {
			$base = $rows[ $term ];
			$row  = array(
				'term'         => $term,
				'avg_volume'   => (int) ( $base['avg_volume'] ?? 0 ),
				'cpc'          => isset( $base['cpc'] ) ? (float) $base['cpc'] : null,
				'competition'  => isset( $base['competition'] ) ? (float) $base['competition'] : null,
				'prior_volume' => null,
				'month_index'  => null,
				'year_index'   => null,
				'scaled'       => false,
				'note'         => '',
			);

			if ( $row['avg_volume'] < 1 ) {
				$row['note'] = __( 'No published volume for this term.', 'uc-keywords' );
				$out_rows[]  = $row;
				continue;
			}

			if ( $scaled ) {
				$indexes = $this->month_indexes( $series, $term, $period );
				if ( $indexes && $indexes['year'] > 0 && $indexes['month'] > 0 ) {
					$ratio                 = $indexes['month'] / $indexes['year'];
					$row['prior_volume']   = $this->round_volume( (int) round( $row['avg_volume'] * $ratio ) );
					$row['month_index']    = round( $indexes['month'], 1 );
					$row['year_index']     = round( $indexes['year'], 1 );
					$row['scaled']         = true;
				} else {
					$row['prior_volume'] = $row['avg_volume'];
					$row['note']         = __( 'Trends had too little data to reshape this month, so the figure is the 12-month average.', 'uc-keywords' );
				}
			} else {
				$row['prior_volume'] = $row['avg_volume'];
				$row['note']         = __( 'Google Trends was unavailable, so the figure is the 12-month average.', 'uc-keywords' );
			}

			$out_rows[] = $row;
		}

		$results = array(
			'created' => gmdate( 'c' ),
			'country' => self::COUNTRY,
			'period'  => $period,
			'rows'    => $out_rows,
			'trends'  => $scaled,
		);
		$this->save_results( $results );
		return $results;
	}

	/**
	 * @return string[]|WP_Error
	 */
	public function parse_terms( string $raw ) {
		$lines = preg_split( '/\R/', $raw );
		$terms = array();
		$seen  = array();
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$term = strtolower( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $line ) ) ) );
				if ( '' === $term ) {
					continue;
				}
				if ( strlen( $term ) > 80 ) {
					return new WP_Error( 'uc_keywords_volume_term', __( 'Each term must be 80 characters or fewer.', 'uc-keywords' ) );
				}
				$words = preg_split( '/\s+/', $term );
				if ( is_array( $words ) && count( $words ) > 10 ) {
					return new WP_Error( 'uc_keywords_volume_term', __( 'Each term must be 10 words or fewer.', 'uc-keywords' ) );
				}
				if ( isset( $seen[ $term ] ) ) {
					continue;
				}
				$seen[ $term ] = true;
				$terms[]       = $term;
			}
		}
		if ( ! $terms ) {
			return new WP_Error( 'uc_keywords_volume_terms', __( 'Enter at least one search term.', 'uc-keywords' ) );
		}
		if ( count( $terms ) > self::MAX_TERMS ) {
			return new WP_Error( 'uc_keywords_volume_terms', __( 'Look up at most five terms at a time.', 'uc-keywords' ) );
		}
		return $terms;
	}

	/**
	 * @return array{avg_volume:int,cpc:?float,competition:?float}|WP_Error
	 */
	private function fetch_average_volume( string $term ) {
		$url      = add_query_arg(
			array(
				'q'       => $term,
				'country' => self::COUNTRY,
			),
			self::VOLUME_API
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'uc-keywords-wp/' . UC_KEYWORDS_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'uc_keywords_volume_http',
				sprintf(
					/* translators: %s: search term */
					__( 'Could not look up volume for “%s”.', 'uc-keywords' ),
					$term
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( 429 === $code ) {
			return new WP_Error( 'uc_keywords_volume_limit', __( 'The volume source reached its daily lookup limit. Try again tomorrow, or reuse terms already checked.', 'uc-keywords' ) );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'uc_keywords_volume_http', __( 'The volume source returned an unreadable response.', 'uc-keywords' ) );
		}
		if ( $code < 200 || ( $code >= 300 && 404 !== $code ) ) {
			return new WP_Error( 'uc_keywords_volume_http', __( 'The volume source refused the lookup.', 'uc-keywords' ) );
		}

		return array(
			'avg_volume'  => isset( $data['volume'] ) ? max( 0, (int) $data['volume'] ) : 0,
			'cpc'         => isset( $data['cpc'] ) ? (float) $data['cpc'] : null,
			'competition' => isset( $data['competition'] ) ? (float) $data['competition'] : null,
		);
	}

	/**
	 * @param string[]                             $terms  Terms.
	 * @param array{range:string,month:string}     $period Period.
	 * @return array{terms:string[],points:array<int,array{time:int,value:float[]}>}|WP_Error
	 */
	private function trends_series( array $terms, array $period ) {
		$cache_key = strtolower( implode( ',', $terms ) ) . '|' . self::GEO . '|' . $period['range'];
		$cached    = $this->cached_trends( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$cookies = $this->trends_cookies();
		$compare = array();
		foreach ( $terms as $term ) {
			$compare[] = array(
				'keyword' => $term,
				'geo'     => self::GEO,
				'time'    => $period['range'],
			);
		}

		$explore = $this->trends_get(
			self::TRENDS_EXPLORE,
			array(
				'hl'  => 'en-US',
				'tz'  => (string) $this->trends_tz(),
				'req' => wp_json_encode(
					array(
						'comparisonItem' => $compare,
						'category'       => 0,
						'property'       => '',
					)
				),
			),
			$cookies
		);
		if ( is_wp_error( $explore ) ) {
			return $explore;
		}

		$payload = json_decode( $this->strip_xssi( $explore ), true );
		if ( ! is_array( $payload ) || empty( $payload['widgets'] ) || ! is_array( $payload['widgets'] ) ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends returned no interest data.', 'uc-keywords' ) );
		}

		$widget = null;
		foreach ( $payload['widgets'] as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && str_starts_with( (string) $item['id'], 'TIMESERIES' ) ) {
				$widget = $item;
				break;
			}
		}
		if ( ! is_array( $widget ) || empty( $widget['token'] ) || empty( $widget['request'] ) ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends returned no interest data.', 'uc-keywords' ) );
		}

		$request = $widget['request'];
		$req     = wp_json_encode( $request );
		if ( is_string( $req ) ) {
			$req = str_replace( '"geo":[]', '"geo":{}', $req );
		}

		$multi = $this->trends_get(
			self::TRENDS_SERIES,
			array(
				'hl'    => 'en-US',
				'tz'    => (string) $this->trends_tz(),
				'req'   => is_string( $req ) ? $req : '',
				'token' => (string) $widget['token'],
			),
			$cookies
		);
		if ( is_wp_error( $multi ) ) {
			return $multi;
		}

		$series_payload = json_decode( $this->strip_xssi( $multi ), true );
		$timeline       = $series_payload['default']['timelineData'] ?? null;
		if ( ! is_array( $timeline ) || ! $timeline ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends returned no interest data.', 'uc-keywords' ) );
		}

		$points = array();
		foreach ( $timeline as $point ) {
			if ( ! is_array( $point ) || empty( $point['time'] ) || ! isset( $point['value'] ) || ! is_array( $point['value'] ) ) {
				continue;
			}
			$values = array();
			foreach ( $point['value'] as $value ) {
				$values[] = (float) $value;
			}
			$points[] = array(
				'time'  => (int) $point['time'],
				'value' => $values,
			);
		}
		if ( ! $points ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends returned no interest data.', 'uc-keywords' ) );
		}

		$series = array(
			'terms'  => $terms,
			'points' => $points,
		);
		$this->store_trends( $cache_key, $series );
		return $series;
	}

	/**
	 * @return array<int, WP_Http_Cookie>|array
	 */
	private function trends_cookies(): array {
		$warm = wp_remote_get(
			self::TRENDS_WARM,
			array(
				'timeout'    => 15,
				'user-agent' => self::BROWSER_UA,
				'headers'    => array(
					'Accept-Language' => 'en-US,en;q=0.9',
				),
			)
		);
		if ( is_wp_error( $warm ) ) {
			return array();
		}
		$cookies = wp_remote_retrieve_cookies( $warm );
		return is_array( $cookies ) ? $cookies : array();
	}

	/**
	 * @param array<string, string> $query   Query args.
	 * @param array                 $cookies Cookies.
	 * @return string|WP_Error
	 */
	private function trends_get( string $url, array $query, array $cookies ) {
		$full     = $url . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		$response = wp_remote_get(
			$full,
			array(
				'timeout'    => 20,
				'user-agent' => self::BROWSER_UA,
				'cookies'    => $cookies,
				'headers'    => array(
					'Accept'          => 'application/json, text/plain, */*',
					'Accept-Language' => 'en-US,en;q=0.9',
					'Referer'         => 'https://trends.google.com/trends/explore',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Could not reach Google Trends.', 'uc-keywords' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends asked this server to wait before another lookup.', 'uc-keywords' ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'uc_keywords_trends', __( 'Google Trends refused the lookup.', 'uc-keywords' ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	private function trends_tz(): int {
		return (int) round( (float) get_option( 'gmt_offset' ) * -60 );
	}

	private function strip_xssi( string $body ): string {
		$body = ltrim( $body );
		if ( str_starts_with( $body, ")]}'" ) ) {
			$body = substr( $body, 4 );
			$body = ltrim( $body, ",\n\r" );
		}
		return $body;
	}

	/**
	 * Day-weighted Trends averages for the prior month and the 12-month window.
	 *
	 * @param array{terms:string[],points:array<int,array{time:int,value:float[]}>} $series Series.
	 * @param array{month:string,start:string,end:string}                           $period Period.
	 * @return array{month:float,year:float}|null
	 */
	private function month_indexes( array $series, string $term, array $period ): ?array {
		$index = array_search( $term, $series['terms'], true );
		if ( false === $index ) {
			return null;
		}

		$utc         = new DateTimeZone( 'UTC' );
		$month_start = $period['month'] . '-01';
		$month_end   = $period['end'];
		$window_from = $period['start'];
		$window_to   = $period['end'];

		$month_sum = 0.0;
		$month_n   = 0;
		$year_sum  = 0.0;
		$year_n    = 0;

		foreach ( $series['points'] as $point ) {
			if ( ! isset( $point['value'][ $index ] ) ) {
				continue;
			}
			$value = (float) $point['value'][ $index ];
			$week  = ( new DateTimeImmutable( '@' . (int) $point['time'] ) )->setTimezone( $utc );
			for ( $d = 0; $d < 7; $d++ ) {
				$day = $week->modify( '+' . $d . ' days' )->format( 'Y-m-d' );
				if ( $day < $window_from || $day > $window_to ) {
					continue;
				}
				$year_sum += $value;
				$year_n++;
				if ( $day >= $month_start && $day <= $month_end ) {
					$month_sum += $value;
					$month_n++;
				}
			}
		}

		if ( $month_n < 1 || $year_n < 1 ) {
			return null;
		}

		return array(
			'month' => $month_sum / $month_n,
			'year'  => $year_sum / $year_n,
		);
	}

	private function round_volume( int $volume ): int {
		if ( $volume >= 100000 ) {
			return (int) ( round( $volume / 1000 ) * 1000 );
		}
		if ( $volume >= 10000 ) {
			return (int) ( round( $volume / 100 ) * 100 );
		}
		if ( $volume >= 1000 ) {
			return (int) ( round( $volume / 10 ) * 10 );
		}
		return max( 0, $volume );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function cached_volume( string $term, string $month ): ?array {
		$cache = $this->read_cache();
		$key   = $term . '|' . self::COUNTRY . '|' . $month;
		if ( empty( $cache['volume'][ $key ] ) || ! is_array( $cache['volume'][ $key ] ) ) {
			return null;
		}
		$row = $cache['volume'][ $key ];
		if ( empty( $row['stored'] ) || ( time() - (int) $row['stored'] ) > self::CACHE_TTL ) {
			return null;
		}
		return $row;
	}

	/**
	 * @param array{avg_volume:int,cpc:?float,competition:?float} $row Row.
	 */
	private function store_volume( string $term, string $month, array $row ): void {
		$cache = $this->read_cache();
		$key   = $term . '|' . self::COUNTRY . '|' . $month;
		$row['stored']           = time();
		$cache['volume'][ $key ] = $row;
		$this->write_cache( $cache );
	}

	/**
	 * @return array{terms:string[],points:array}|null
	 */
	private function cached_trends( string $key ): ?array {
		$cache = $this->read_cache();
		if ( empty( $cache['trends'][ $key ] ) || ! is_array( $cache['trends'][ $key ] ) ) {
			return null;
		}
		$row = $cache['trends'][ $key ];
		if ( empty( $row['stored'] ) || ( time() - (int) $row['stored'] ) > self::CACHE_TTL ) {
			return null;
		}
		if ( empty( $row['series'] ) || ! is_array( $row['series'] ) ) {
			return null;
		}
		return $row['series'];
	}

	/**
	 * @param array{terms:string[],points:array} $series Series.
	 */
	private function store_trends( string $key, array $series ): void {
		$cache                   = $this->read_cache();
		$cache['trends'][ $key ] = array(
			'stored' => time(),
			'series' => $series,
		);
		$this->write_cache( $cache );
	}

	/**
	 * @return array{volume:array<string,mixed>,trends:array<string,mixed>}
	 */
	private function read_cache(): array {
		$path = $this->cache_path();
		$empty = array(
			'volume' => array(),
			'trends' => array(),
		);
		if ( ! is_readable( $path ) ) {
			return $empty;
		}
		$decoded = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $decoded ) ) {
			return $empty;
		}
		return array(
			'volume' => isset( $decoded['volume'] ) && is_array( $decoded['volume'] ) ? $decoded['volume'] : array(),
			'trends' => isset( $decoded['trends'] ) && is_array( $decoded['trends'] ) ? $decoded['trends'] : array(),
		);
	}

	/**
	 * @param array{volume:array<string,mixed>,trends:array<string,mixed>} $cache Cache.
	 */
	private function write_cache( array $cache ): void {
		UC_Keywords_Storage::ensure_dirs();
		$path = $this->cache_path();
		file_put_contents( $path, wp_json_encode( $cache ) );
		if ( is_file( $path ) ) {
			chmod( $path, 0664 );
		}
	}

	/**
	 * @param array<string, mixed> $results Results.
	 */
	private function save_results( array $results ): void {
		UC_Keywords_Storage::ensure_dirs();
		$path = $this->results_path();
		file_put_contents( $path, wp_json_encode( $results ) );
		if ( is_file( $path ) ) {
			chmod( $path, 0664 );
		}
	}

	private function results_path(): string {
		return trailingslashit( UC_Keywords_Storage::volume_dir() ) . 'latest.json';
	}

	private function cache_path(): string {
		return trailingslashit( UC_Keywords_Storage::volume_dir() ) . 'cache.json';
	}
}
