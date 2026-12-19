<?php
/**
 * Compare keyword Markdown tables from two to five runs.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Compare {

	const MIN_RUNS = 2;
	const MAX_RUNS = 5;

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
	 * @param array<string, mixed> $run list_runs row.
	 * @return array<string,int>|WP_Error
	 */
	public function counts_from_run( array $run ) {
		$path = isset( $run['path'] ) ? (string) $run['path'] : '';
		if ( '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'uc_keywords_missing', __( 'Run not found.', 'uc-keywords' ) );
		}
		return $this->parse_table( (string) file_get_contents( $path ) );
	}

	/**
	 * Load 2–5 keyword runs into compare sets.
	 *
	 * @param array<int, array<string, mixed>> $runs Keyword run rows.
	 * @return array<int, array{file:string,label:string,counts:array<string,int>}>|WP_Error
	 */
	public function sets_from_runs( array $runs ) {
		$n = count( $runs );
		if ( $n < self::MIN_RUNS || $n > self::MAX_RUNS ) {
			return new WP_Error(
				'uc_keywords_compare_count',
				sprintf(
					/* translators: 1: minimum runs, 2: maximum runs */
					__( 'Choose %1$d to %2$d keyword runs.', 'uc-keywords' ),
					self::MIN_RUNS,
					self::MAX_RUNS
				)
			);
		}

		$sets  = array();
		$seen  = array();
		foreach ( $runs as $run ) {
			$name = isset( $run['name'] ) ? (string) $run['name'] : '';
			if ( '' === $name || UC_Keywords_Storage::is_compare( $name ) || isset( $seen[ $name ] ) ) {
				return new WP_Error( 'uc_keywords_compare_count', __( 'Compare uses distinct keyword runs.', 'uc-keywords' ) );
			}
			$counts = $this->counts_from_run( $run );
			if ( is_wp_error( $counts ) ) {
				return $counts;
			}
			$seen[ $name ] = true;
			$sets[]        = array(
				'file'   => $name,
				'label'  => isset( $run['title'] ) ? (string) $run['title'] : $name,
				'counts' => $counts,
			);
		}
		return $sets;
	}

	/**
	 * @param array<int, array{file:string,label:string,counts:array<string,int>}> $sets Compare sets.
	 * @return array{unique: array<int, string[]>, shared: array<string, array<int,int>>, overlaps: array<int, array{members:int[],label:string,keywords:array<string,array<int,int>>}>, metrics: array<string,int>}
	 */
	public function analyze( array $sets ): array {
		$presence = array();
		foreach ( $sets as $i => $set ) {
			foreach ( $set['counts'] as $keyword => $count ) {
				if ( ! isset( $presence[ $keyword ] ) ) {
					$presence[ $keyword ] = array();
				}
				$presence[ $keyword ][ $i ] = (int) $count;
			}
		}

		$unique = array();
		foreach ( $sets as $i => $set ) {
			$unique[ $i ] = array();
		}
		$shared = array();
		foreach ( $presence as $keyword => $counts ) {
			if ( count( $counts ) >= 2 ) {
				$shared[ $keyword ] = $counts;
				continue;
			}
			$only               = (int) array_key_first( $counts );
			$unique[ $only ][] = $keyword;
		}

		foreach ( $unique as $i => $keys ) {
			usort(
				$keys,
				function ( $x, $y ) use ( $sets, $i ) {
					$cx = $sets[ $i ]['counts'][ $x ] ?? 0;
					$cy = $sets[ $i ]['counts'][ $y ] ?? 0;
					return ( $cy <=> $cx ) ?: strcmp( $x, $y );
				}
			);
			$unique[ $i ] = $keys;
		}

		uksort(
			$shared,
			static function ( $x, $y ) use ( $shared ) {
				$nx = count( $shared[ $x ] );
				$ny = count( $shared[ $y ] );
				if ( $nx !== $ny ) {
					return $ny <=> $nx;
				}
				return ( array_sum( $shared[ $y ] ) <=> array_sum( $shared[ $x ] ) ) ?: strcmp( $x, $y );
			}
		);

		$metrics = array(
			'runs'   => count( $sets ),
			'shared' => count( $shared ),
		);
		foreach ( $sets as $i => $set ) {
			$metrics[ 'keywords_' . $i ] = count( $set['counts'] );
			$metrics[ 'unique_' . $i ]   = count( $unique[ $i ] );
		}

		return array(
			'unique'   => $unique,
			'shared'   => $shared,
			'overlaps' => $this->overlap_groups( $sets, $shared ),
			'metrics'  => $metrics,
		);
	}

	/**
	 * Partition shared keywords by the exact set of runs they appear in.
	 *
	 * @param array<int, array{file:string,label:string,counts:array<string,int>}> $sets   Compare sets.
	 * @param array<string, array<int,int>>                                       $shared Shared keyword counts.
	 * @return array<int, array{members:int[],label:string,keywords:array<string,array<int,int>>}>
	 */
	public function overlap_groups( array $sets, array $shared ): array {
		$buckets = array();
		foreach ( $shared as $keyword => $counts ) {
			$members = array_map( 'intval', array_keys( $counts ) );
			sort( $members, SORT_NUMERIC );
			$key = implode( '-', $members );
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'members'  => $members,
					'label'    => $this->overlap_label( $sets, $members ),
					'keywords' => array(),
				);
			}
			$buckets[ $key ]['keywords'][ $keyword ] = $counts;
		}

		foreach ( $buckets as $key => $bucket ) {
			uksort(
				$buckets[ $key ]['keywords'],
				static function ( $x, $y ) use ( $bucket ) {
					$sx = array_sum( $bucket['keywords'][ $x ] );
					$sy = array_sum( $bucket['keywords'][ $y ] );
					return ( $sy <=> $sx ) ?: strcmp( $x, $y );
				}
			);
		}

		$groups = array_values( $buckets );
		usort(
			$groups,
			static function ( $a, $b ) {
				$na = count( $a['members'] );
				$nb = count( $b['members'] );
				if ( $na !== $nb ) {
					return $nb <=> $na;
				}
				return strcmp( $a['label'], $b['label'] );
			}
		);
		return $groups;
	}

	/**
	 * @param array<int, array{label:string}> $sets    Compare sets.
	 * @param int[]                           $members Run indexes.
	 */
	public function overlap_label( array $sets, array $members ): string {
		$names = array();
		foreach ( $members as $i ) {
			$names[] = (string) ( $sets[ $i ]['label'] ?? ( 'Run ' . ( $i + 1 ) ) );
		}
		if ( count( $names ) <= 1 ) {
			return $names[0] ?? '';
		}
		if ( 2 === count( $names ) ) {
			return 'Shared by ' . $names[0] . ' and ' . $names[1];
		}
		$last = array_pop( $names );
		return 'Shared by ' . implode( ', ', $names ) . ', and ' . $last;
	}

	/**
	 * @param array<int, array{file:string,label:string,counts:array<string,int>}> $sets Compare sets.
	 */
	public function report( array $sets ): string {
		$analysis = $this->analyze( $sets );
		$labels   = array_map(
			static function ( $set ) {
				return $set['label'];
			},
			$sets
		);

		$lines   = array();
		$lines[] = '# Keyword compare: ' . implode( ' vs ', $labels );
		$lines[] = '';
		$lines[] = '## Summary';
		$lines[] = '';
		$lines[] = '- **Runs:** ' . count( $sets );
		foreach ( $sets as $i => $set ) {
			$lines[] = '- **' . $set['label'] . ':** ' . count( $set['counts'] ) . ' keywords, ' . count( $analysis['unique'][ $i ] ) . ' unique';
		}
		$lines[] = '- **Shared (in 2+ runs):** ' . count( $analysis['shared'] );
		$lines[] = '';
		$lines[] = '<div class="uc-keywords-compare-cols">';
		foreach ( $sets as $i => $set ) {
			$lines[] = '<div class="uc-keywords-compare-col">';
			$lines[] = '';
			$lines[] = '## Unique to ' . $set['label'];
			$lines[] = '';
			$lines[] = '| Keyword | Count |';
			$lines[] = '| --- | ---: |';
			$lines[] = rtrim( $this->unique_rows( $set['counts'], $analysis['unique'][ $i ] ) );
			$lines[] = '';
			$lines[] = '</div>';
		}
		$lines[] = '</div>';
		$lines[] = '';
		$lines[] = '## Shared';
		$lines[] = '';
		$header = '| Keyword |';
		$rule   = '| --- |';
		foreach ( $labels as $label ) {
			$header .= ' ' . str_replace( '|', '\\|', $label ) . ' |';
			$rule   .= ' ---: |';
		}
		$lines[] = $header;
		$lines[] = $rule;
		if ( empty( $analysis['shared'] ) ) {
			$empty = '| *(none)* |';
			foreach ( $labels as $label ) {
				$empty .= '  |';
			}
			$lines[] = $empty;
		} else {
			foreach ( $analysis['shared'] as $keyword => $counts ) {
				$row = '| ' . str_replace( '|', '\\|', $keyword ) . ' |';
				foreach ( $sets as $i => $set ) {
					$row .= ' ' . ( isset( $counts[ $i ] ) ? (string) (int) $counts[ $i ] : '' ) . ' |';
				}
				$lines[] = $row;
			}
		}
		$lines[] = '';
		return implode( "\n", $lines );
	}

	/**
	 * Write a compare report for 2–5 keyword runs.
	 *
	 * @param array<int, array<string, mixed>> $runs Keyword run rows.
	 * @return array{name:string,title:string,path:string,manifest:array}|WP_Error
	 */
	public function save_runs( array $runs ) {
		$sets = $this->sets_from_runs( $runs );
		if ( is_wp_error( $sets ) ) {
			return $sets;
		}

		$analysis = $this->analyze( $sets );
		$labels   = array_map(
			static function ( $set ) {
				return $set['label'];
			},
			$sets
		);
		$files    = array_map(
			static function ( $set ) {
				return $set['file'];
			},
			$sets
		);
		$stamp    = gmdate( 'Ymd-His' );
		$name     = 'uc-keywords-' . $stamp . '-compare.md';
		$title    = 'Compare: ' . implode( ' vs ', $labels );
		$manifest = array(
			'plugin'  => 'uc-keywords',
			'type'    => 'compare',
			'file'    => $name,
			'title'   => $title,
			'source'  => implode( ' vs ', $labels ),
			'runs'    => $files,
			'created' => gmdate( 'c' ),
			'metrics' => $analysis['metrics'],
		);

		UC_Keywords_Storage::ensure_dirs();
		$dir = trailingslashit( UC_Keywords_Storage::runs_dir() );
		file_put_contents( $dir . $name, $this->report( $sets ) );
		file_put_contents( $dir . 'uc-keywords-' . $stamp . '-compare.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT ) );

		return array(
			'name'     => $name,
			'title'    => $title,
			'path'     => $dir . $name,
			'manifest' => $manifest,
			'sets'     => $sets,
			'analysis' => $analysis,
		);
	}

	/**
	 * @param array<string,int> $counts Counts.
	 * @param string[]          $keys   Keywords.
	 */
	private function unique_rows( array $counts, array $keys ): string {
		if ( empty( $keys ) ) {
			return "| *(none)* |  |\n";
		}
		$lines = '';
		foreach ( $keys as $key ) {
			$lines .= '| ' . str_replace( '|', '\\|', $key ) . ' | ' . (int) $counts[ $key ] . " |\n";
		}
		return $lines;
	}
}
