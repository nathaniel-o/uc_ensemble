<?php
/**
 * Compare two keyword Markdown tables.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Compare {

	/**
	 * @return array<string,int>|WP_Error
	 */
	public function parse_table( string $markdown ) {
		$counts   = array();
		$in_table = false;
		foreach ( preg_split( '/\R/', $markdown ) as $line ) {
			$stripped = trim( $line );
			if ( str_starts_with( $stripped, '|' ) && str_contains( $stripped, 'Keyword' ) && str_contains( $stripped, 'Count' ) ) {
				$in_table = true;
				continue;
			}
			if ( $in_table && preg_match( '/^\|\s*---/', $stripped ) ) {
				continue;
			}
			if ( $in_table ) {
				if ( ! str_starts_with( $stripped, '|' ) ) {
					// Allow HTML wrappers between tables in side-by-side reports.
					if ( str_starts_with( $stripped, '<' ) ) {
						$in_table = false;
						continue;
					}
					break;
				}
				if ( ! preg_match( '/^\|\s*(.*?)\s*\|\s*(\d+)\s*\|$/', $stripped, $m ) ) {
					continue;
				}
				$keyword = str_replace( '\\|', '|', trim( $m[1] ) );
				if ( '' === $keyword || 'keyword' === strtolower( $keyword ) || '*(none)*' === $keyword ) {
					continue;
				}
				$counts[ $keyword ] = (int) $m[2];
			}
		}
		if ( empty( $counts ) ) {
			return new WP_Error( 'uc_keywords_table', __( 'No keyword table found in Markdown.', 'uc-keywords' ) );
		}
		return $counts;
	}

	/**
	 * @param array<string,int> $counts Counts.
	 * @return string Markdown table body rows.
	 */
	private function table_rows( array $counts, array $keys ): string {
		if ( empty( $keys ) ) {
			return "| *(none)* |  |\n";
		}
		$lines = '';
		foreach ( $keys as $key ) {
			$lines .= '| ' . str_replace( '|', '\\|', $key ) . ' | ' . $counts[ $key ] . " |\n";
		}
		return $lines;
	}

	/**
	 * @param array<string,int> $a Counts A.
	 * @param array<string,int> $b Counts B.
	 */
	public function report( array $a, array $b, string $label_a, string $label_b ): string {
		$set_a  = array_keys( $a );
		$set_b  = array_keys( $b );
		$only_a = array_values( array_diff( $set_a, $set_b ) );
		$only_b = array_values( array_diff( $set_b, $set_a ) );
		$shared = array_values( array_intersect( $set_a, $set_b ) );

		usort(
			$only_a,
			static function ( $x, $y ) use ( $a ) {
				return ( $a[ $y ] <=> $a[ $x ] ) ?: strcmp( $x, $y );
			}
		);
		usort(
			$only_b,
			static function ( $x, $y ) use ( $b ) {
				return ( $b[ $y ] <=> $b[ $x ] ) ?: strcmp( $x, $y );
			}
		);
		usort(
			$shared,
			static function ( $x, $y ) use ( $a, $b ) {
				$sumx = $a[ $x ] + $b[ $x ];
				$sumy = $a[ $y ] + $b[ $y ];
				return ( $sumy <=> $sumx ) ?: strcmp( $x, $y );
			}
		);

		$lines   = array();
		$lines[] = '# Keyword compare: ' . $label_a . ' vs ' . $label_b;
		$lines[] = '';
		$lines[] = '## Summary';
		$lines[] = '';
		$lines[] = '- **File A:** ' . $label_a;
		$lines[] = '- **File B:** ' . $label_b;
		$lines[] = '- **Keywords in A:** ' . count( $a );
		$lines[] = '- **Keywords in B:** ' . count( $b );
		$lines[] = '- **Unique to A:** ' . count( $only_a );
		$lines[] = '- **Unique to B:** ' . count( $only_b );
		$lines[] = '- **Shared:** ' . count( $shared );
		$lines[] = '';
		$lines[] = '<div class="uc-keywords-compare-cols">';
		$lines[] = '<div class="uc-keywords-compare-col">';
		$lines[] = '';
		$lines[] = '## Unique to A';
		$lines[] = '';
		$lines[] = '| Keyword | Count A |';
		$lines[] = '| --- | ---: |';
		$lines[] = rtrim( $this->table_rows( $a, $only_a ) );
		$lines[] = '';
		$lines[] = '</div>';
		$lines[] = '<div class="uc-keywords-compare-col">';
		$lines[] = '';
		$lines[] = '## Unique to B';
		$lines[] = '';
		$lines[] = '| Keyword | Count B |';
		$lines[] = '| --- | ---: |';
		$lines[] = rtrim( $this->table_rows( $b, $only_b ) );
		$lines[] = '';
		$lines[] = '</div>';
		$lines[] = '</div>';
		$lines[] = '';
		$lines[] = '## Shared';
		$lines[] = '';
		$lines[] = '| Keyword | Count A | Count B |';
		$lines[] = '| --- | ---: | ---: |';
		if ( empty( $shared ) ) {
			$lines[] = '| *(none)* |  |  |';
		} else {
			foreach ( $shared as $key ) {
				$esc     = str_replace( '|', '\\|', $key );
				$lines[] = '| ' . $esc . ' | ' . $a[ $key ] . ' | ' . $b[ $key ] . ' |';
			}
		}
		$lines[] = '';
		return implode( "\n", $lines );
	}
}
