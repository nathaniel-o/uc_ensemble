<?php
/**
 * Build a JSON Canvas snapshot from keyword runs.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Canvas {

	const COLS        = 8;
	const PAD         = 28;
	const GROUP_GAP   = 96;
	const KW_W        = 200;
	const KW_H        = 76;
	const KW_GAP      = 12;
	const SUMMARY_GAP = 20;
	const LABEL_SPACE = 12;

	/**
	 * @param array<int, array{name:string,title:string,path:string,manifest:array}> $runs Keyword runs.
	 * @param array{sets: array, analysis: array}|null                               $compare Compare payload.
	 * @return array{nodes: array<int, array<string, mixed>>, edges: array}|WP_Error
	 */
	public function from_runs( array $runs, ?array $compare = null ) {
		if ( ! $runs ) {
			return new WP_Error( 'uc_keywords_canvas_runs', __( 'Choose at least one keyword run.', 'uc-keywords' ) );
		}

		$parser = new UC_Keywords_Compare();
		$sets   = is_array( $compare['sets'] ?? null ) ? $compare['sets'] : array();
		$analysis = is_array( $compare['analysis'] ?? null ) ? $compare['analysis'] : array();
		$use_compare = $compare && $sets && $analysis;

		$site_built = array();
		foreach ( $runs as $index => $run ) {
			$name = isset( $run['name'] ) ? (string) $run['name'] : '';
			if ( '' === $name || UC_Keywords_Storage::is_compare( $name ) ) {
				return new WP_Error( 'uc_keywords_canvas_runs', __( 'Canvas groups are built from keyword runs.', 'uc-keywords' ) );
			}
			$counts = $parser->counts_from_run( $run );
			if ( is_wp_error( $counts ) ) {
				return $counts;
			}
			if ( $use_compare ) {
				$counts = $this->unique_counts( $counts, $analysis['unique'][ $index ] ?? array() );
			}
			$site_built[] = $this->run_nodes( $run, $counts, 0, 0, $index, $use_compare );
		}

		$overlap_built = array();
		if ( $use_compare ) {
			$overlaps = is_array( $analysis['overlaps'] ?? null )
				? $analysis['overlaps']
				: $parser->overlap_groups( $sets, is_array( $analysis['shared'] ?? null ) ? $analysis['shared'] : array() );
			foreach ( $overlaps as $overlap ) {
				if ( empty( $overlap['keywords'] ) ) {
					continue;
				}
				$overlap_built[] = $this->overlap_nodes( $sets, $overlap );
			}
		}

		$placed = $this->place_groups( $site_built, $overlap_built );
		$groups = array();
		$cards  = array();
		foreach ( $placed['built'] as $built ) {
			$groups[] = $built['group'];
			foreach ( $built['cards'] as $card ) {
				$cards[] = $card;
			}
		}

		return array(
			'nodes' => array_merge( $groups, $cards ),
			'edges' => $placed['edges'],
		);
	}

	/**
	 * @param array{nodes: array, edges?: array} $canvas Canvas data.
	 */
	public function encode( array $canvas ): string {
		return (string) wp_json_encode(
			$canvas,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Filename for a generated snapshot.
	 *
	 * @param array<int, array{title?:string,name?:string}> $runs Runs.
	 */
	public function filename( array $runs ): string {
		$parts = array();
		foreach ( $runs as $run ) {
			$title = isset( $run['title'] ) ? (string) $run['title'] : (string) ( $run['name'] ?? 'run' );
			$slug  = sanitize_title( $title );
			if ( '' !== $slug ) {
				$parts[] = $slug;
			}
			if ( count( $parts ) >= 3 ) {
				break;
			}
		}
		$stem = $parts ? implode( '-', $parts ) : 'keyword-runs';
		if ( count( $runs ) > 3 ) {
			$stem .= '-and-more';
		}
		$stem = substr( $stem, 0, 80 );
		return $stem . '.canvas';
	}

	/**
	 * @param array<string,int> $counts  Full run counts.
	 * @param string[]          $unique  Keywords unique to this run.
	 * @return array<string,int>
	 */
	private function unique_counts( array $counts, array $unique ): array {
		$out = array();
		foreach ( $unique as $keyword ) {
			if ( isset( $counts[ $keyword ] ) ) {
				$out[ $keyword ] = (int) $counts[ $keyword ];
			}
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $site_built    Site groups.
	 * @param array<int, array<string, mixed>> $overlap_built Overlap groups.
	 * @return array{built: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>}
	 */
	private function place_groups( array $site_built, array $overlap_built ): array {
		$gap     = self::GROUP_GAP;
		$placed  = array();
		$edges   = array();
		$site_ids = array();

		if ( 2 === count( $site_built ) ) {
			$x    = 0;
			$left = $this->move_group( $site_built[0], $x, 0 );
			$placed[]    = $left;
			$site_ids[0] = $left['group']['id'];
			$x           = $left['group']['x'] + $left['group']['width'] + $gap;
			$overlap_placed = array();
			foreach ( $overlap_built as $built ) {
				$moved            = $this->move_group( $built, $x, 0 );
				$placed[]         = $moved;
				$overlap_placed[] = $moved;
				$x                = $moved['group']['x'] + $moved['group']['width'] + $gap;
			}
			$right = $this->move_group( $site_built[1], $x, 0 );
			$placed[]    = $right;
			$site_ids[1] = $right['group']['id'];
			foreach ( $overlap_placed as $moved ) {
				foreach ( $moved['members'] as $member ) {
					if ( isset( $site_ids[ $member ] ) ) {
						$edges[] = $this->group_edge( $moved['group']['id'], $site_ids[ $member ], $moved['group']['label'] );
					}
				}
			}
			return array(
				'built' => $placed,
				'edges' => $edges,
			);
		}

		$x          = 0;
		$max_bottom = 0;
		foreach ( $site_built as $i => $built ) {
			$moved = $this->move_group( $built, $x, 0 );
			$placed[] = $moved;
			$site_ids[ $i ] = $moved['group']['id'];
			$x = $moved['group']['x'] + $moved['group']['width'] + $gap;
			$max_bottom = max( $max_bottom, $moved['group']['y'] + $moved['group']['height'] );
		}

		$x = 0;
		$y = $site_built ? $max_bottom + $gap : 0;
		$row_h = 0;
		$col = 0;
		$cols = max( 1, count( $site_built ) );
		foreach ( $overlap_built as $built ) {
			if ( $col >= $cols ) {
				$x = 0;
				$y += $row_h + $gap;
				$row_h = 0;
				$col = 0;
			}
			$moved = $this->move_group( $built, $x, $y );
			$placed[] = $moved;
			foreach ( $built['members'] as $member ) {
				if ( isset( $site_ids[ $member ] ) ) {
					$edges[] = $this->group_edge( $moved['group']['id'], $site_ids[ $member ], $moved['group']['label'] );
				}
			}
			$x += $moved['group']['width'] + $gap;
			$row_h = max( $row_h, $moved['group']['height'] );
			++$col;
		}

		return array(
			'built' => $placed,
			'edges' => $edges,
		);
	}

	/**
	 * Shift a built group and its cards to a new origin.
	 *
	 * @param array<string, mixed> $built Built group.
	 * @return array<string, mixed>
	 */
	private function move_group( array $built, int $x, int $y ): array {
		$dx = $x - (int) $built['group']['x'];
		$dy = $y - (int) $built['group']['y'];
		$built['group']['x'] = $x;
		$built['group']['y'] = $y;
		foreach ( $built['cards'] as $i => $card ) {
			$built['cards'][ $i ]['x'] = (int) $card['x'] + $dx;
			$built['cards'][ $i ]['y'] = (int) $card['y'] + $dy;
		}
		$built['bottom'] = $y + (int) $built['group']['height'];
		return $built;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function group_edge( string $from, string $to, string $label ): array {
		return array(
			'id'       => $this->node_id( 'edge-' . $from . '-' . $to ),
			'fromNode' => $from,
			'toNode'   => $to,
			'toEnd'    => 'arrow',
			'label'    => $label,
		);
	}

	/**
	 * @param array<int, array{file:string,label:string,counts:array<string,int>}> $sets    Compare sets.
	 * @param array{members:int[],label:string,keywords:array<string,array<int,int>>} $overlap Overlap bucket.
	 * @return array<string, mixed>
	 */
	private function overlap_nodes( array $sets, array $overlap ): array {
		$label   = (string) $overlap['label'];
		$members = $overlap['members'];
		$summary = '# ' . $label . "\n\n**Keywords:** " . count( $overlap['keywords'] );
		$card_h  = max( self::KW_H, 44 + ( count( $members ) * 18 ) );
		$items   = array();
		foreach ( $overlap['keywords'] as $keyword => $counts ) {
			$lines = array( '`' . str_replace( '`', "'", (string) $keyword ) . '`' );
			foreach ( $members as $i ) {
				if ( isset( $counts[ $i ] ) ) {
					$lines[] = '**' . $sets[ $i ]['label'] . ':** ' . (int) $counts[ $i ];
				}
			}
			$items[] = array(
				'key'  => (string) $keyword,
				'text' => implode( "\n\n", $lines ),
			);
		}

		$built = $this->group_nodes(
			'overlap-' . implode( '-', $members ) . '-' . $label,
			$label,
			$summary,
			$items,
			0,
			0,
			'6',
			$card_h
		);
		$built['members'] = $members;
		return $built;
	}

	/**
	 * @param array<string, mixed> $run    Run row.
	 * @param array<string,int>    $counts Keywords shown in this group.
	 * @return array<string, mixed>
	 */
	private function run_nodes( array $run, array $counts, int $origin_x, int $origin_y, int $index, bool $unique_only ): array {
		$title   = isset( $run['title'] ) ? (string) $run['title'] : (string) ( $run['name'] ?? 'Run' );
		$metrics = is_array( $run['manifest']['metrics'] ?? null ) ? $run['manifest']['metrics'] : array();
		$source  = isset( $run['manifest']['source'] ) ? (string) $run['manifest']['source'] : '';
		$summary = $this->summary_markdown( $title, $source, $metrics, count( $counts ), $unique_only );
		$stamp   = isset( $run['name'] ) ? (string) $run['name'] : (string) $index;
		$color   = (string) ( ( $index % 6 ) + 1 );

		$items = array();
		foreach ( $counts as $keyword => $count ) {
			$items[] = array(
				'key'  => (string) $keyword,
				'text' => '`' . str_replace( '`', "'", (string) $keyword ) . "`\n\n**" . (int) $count . '**',
			);
		}

		return $this->group_nodes( $stamp, $title, $summary, $items, $origin_x, $origin_y, $color, self::KW_H );
	}

	/**
	 * @param array<int, array{key:string,text:string}> $items Keyword cards.
	 * @return array<string, mixed>
	 */
	private function group_nodes( string $stamp, string $label, string $summary, array $items, int $origin_x, int $origin_y, string $color, int $card_h ): array {
		$inner_w   = ( self::COLS * self::KW_W ) + ( ( self::COLS - 1 ) * self::KW_GAP );
		$summary_h = $this->summary_height( $summary );
		$rows      = $items ? (int) ceil( count( $items ) / self::COLS ) : 0;
		$grid_h    = $rows ? ( $rows * $card_h ) + ( ( $rows - 1 ) * self::KW_GAP ) : 0;
		$group_w   = $inner_w + ( 2 * self::PAD );
		$group_h   = self::LABEL_SPACE + self::PAD + $summary_h + ( $grid_h ? self::SUMMARY_GAP + $grid_h : 0 ) + self::PAD;

		$group = array(
			'id'     => $this->node_id( $stamp . '-group' ),
			'type'   => 'group',
			'x'      => $origin_x,
			'y'      => $origin_y,
			'width'  => $group_w,
			'height' => $group_h,
			'label'  => $label,
			'color'  => $color,
		);

		$cards = array(
			array(
				'id'     => $this->node_id( $stamp . '-summary' ),
				'type'   => 'text',
				'x'      => $origin_x + self::PAD,
				'y'      => $origin_y + self::LABEL_SPACE + self::PAD,
				'width'  => $inner_w,
				'height' => $summary_h,
				'text'   => $summary,
				'color'  => $color,
			),
		);

		foreach ( $items as $i => $item ) {
			$col = $i % self::COLS;
			$row = (int) floor( $i / self::COLS );
			$cards[] = array(
				'id'     => $this->node_id( $stamp . '-kw-' . $i . '-' . $item['key'] ),
				'type'   => 'text',
				'x'      => $origin_x + self::PAD + ( $col * ( self::KW_W + self::KW_GAP ) ),
				'y'      => $origin_y + self::LABEL_SPACE + self::PAD + $summary_h + self::SUMMARY_GAP + ( $row * ( $card_h + self::KW_GAP ) ),
				'width'  => self::KW_W,
				'height' => $card_h,
				'text'   => $item['text'],
			);
		}

		return array(
			'group'  => $group,
			'cards'  => $cards,
			'bottom' => $origin_y + $group_h,
		);
	}

	/**
	 * @param array<string, mixed> $metrics Metrics.
	 */
	private function summary_markdown( string $title, string $source, array $metrics, int $keyword_count, bool $unique_only ): string {
		$lines = array( '# ' . $title, '' );
		if ( '' !== $source ) {
			$lines[] = '**Source:** ' . $source;
		}
		$map = array(
			'pages'                    => 'Pages',
			'total_words'              => 'Total words',
			'significant_words'        => 'Significant words',
			'unique_keywords'          => 'Unique keywords',
			'avg_significant_per_page' => 'Avg significant words / page',
			'backlinks'                => 'Backlinks',
			'pages_linked'             => 'Pages with inbound links',
			'orphan_pages'             => 'Orphan pages',
			'avg_backlinks_per_page'   => 'Avg backlinks / page',
			'internal_links'           => 'Internal links found',
			'external_links'           => 'External links found',
		);
		foreach ( $map as $key => $label ) {
			if ( ! isset( $metrics[ $key ] ) ) {
				continue;
			}
			$lines[] = '**' . $label . ':** ' . $metrics[ $key ];
		}
		if ( $unique_only ) {
			$lines[] = '**Unique to this run:** ' . $keyword_count;
		} elseif ( ! isset( $metrics['unique_keywords'] ) ) {
			$lines[] = '**Unique keywords:** ' . $keyword_count;
		}
		return implode( "\n", $lines );
	}

	private function summary_height( string $markdown ): int {
		$lines = substr_count( $markdown, "\n" ) + 1;
		return max( 160, 36 + ( $lines * 22 ) );
	}

	private function node_id( string $seed ): string {
		return substr( md5( $seed ), 0, 16 );
	}
}
