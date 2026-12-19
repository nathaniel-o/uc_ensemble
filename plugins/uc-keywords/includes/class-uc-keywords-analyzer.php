<?php
/**
 * Tokenize, n-grams, metrics, Markdown writer.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Analyzer {

	/** @var string[] */
	private $stopwords = array(
		'a','about','above','after','again','against','all','am','an','and','any','are','as','at',
		'be','because','been','before','being','below','between','both','but','by','can','did','do',
		'does','doing','don','down','during','each','few','for','from','further','had','has','have',
		'having','he','her','here','hers','herself','him','himself','his','how','i','if','in','into',
		'is','it','its','itself','just','me','more','most','my','myself','no','nor','not','now','of',
		'off','on','once','only','or','other','our','ours','ourselves','out','over','own','s','same',
		'she','should','so','some','such','t','than','that','the','their','theirs','them','themselves',
		'then','there','these','they','this','those','through','to','too','under','until','up','very',
		'was','we','were','what','when','where','which','while','who','whom','why','will','with','you',
		'your','yours','yourself','yourselves',
	);

	public function is_stopword( string $word ): bool {
		static $map = null;
		if ( null === $map ) {
			$map = array_fill_keys( $this->stopwords, true );
		}
		return isset( $map[ $word ] );
	}

	/**
	 * @return string[]
	 */
	public function tokenize( string $text ): array {
		preg_match_all( "/[A-Za-z0-9']+/", strtolower( $text ), $matches );
		return $matches[0] ?? array();
	}

	/**
	 * @param string[] $tokens Tokens.
	 * @return string[]
	 */
	public function ngrams( array $tokens, int $n ): array {
		if ( $n < 1 || count( $tokens ) < $n ) {
			return array();
		}
		$out = array();
		$limit = count( $tokens ) - $n + 1;
		for ( $i = 0; $i < $limit; $i++ ) {
			$out[] = implode( ' ', array_slice( $tokens, $i, $n ) );
		}
		return $out;
	}

	public function is_significant_phrase( string $phrase, bool $keep_stops ): bool {
		$parts = preg_split( '/\s+/', trim( $phrase ) );
		if ( ! $parts || '' === $parts[0] ) {
			return false;
		}
		$stops = array_fill_keys( $this->stopwords, true );
		if ( $keep_stops ) {
			foreach ( $parts as $p ) {
				if ( strlen( $p ) <= 1 ) {
					return false;
				}
			}
			return true;
		}
		if ( 1 === count( $parts ) ) {
			$word = $parts[0];
			return strlen( $word ) > 1 && ! isset( $stops[ $word ] );
		}
		foreach ( $parts as $p ) {
			if ( strlen( $p ) > 1 && ! isset( $stops[ $p ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string[] $page_texts Page bodies.
	 * @return array{counts: array<string,int>, metrics: array<string,float|int>}
	 */
	public function analyze( array $page_texts, bool $keep_stops = false, int $top = 100, int $ngram_max = 3 ): array {
		$merged = implode( "\n", $page_texts );
		$counts = $this->keyword_counts( $merged, $keep_stops, $top, $ngram_max );
		$metrics = $this->compute_metrics( $page_texts, $counts, $keep_stops );
		return array(
			'counts'  => $counts,
			'metrics' => $metrics,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public function keyword_counts( string $text, bool $keep_stops, int $top, int $ngram_max ): array {
		$tokens = $this->tokenize( $text );
		$counts = array();
		$max_n  = max( 1, min( 6, $ngram_max ) );
		for ( $n = 1; $n <= $max_n; $n++ ) {
			foreach ( $this->ngrams( $tokens, $n ) as $phrase ) {
				if ( ! $this->is_significant_phrase( $phrase, $keep_stops ) ) {
					continue;
				}
				if ( ! isset( $counts[ $phrase ] ) ) {
					$counts[ $phrase ] = 0;
				}
				++$counts[ $phrase ];
			}
		}
		arsort( $counts, SORT_NUMERIC );
		if ( $top > 0 ) {
			$counts = array_slice( $counts, 0, $top, true );
		}
		return $counts;
	}

	/**
	 * Merge incremental page counts into an accumulator.
	 *
	 * @param array<string,int> $acc Accumulator.
	 * @param array<string,int> $add Page counts (untruncated).
	 * @return array<string,int>
	 */
	public function merge_counts( array $acc, array $add ): array {
		foreach ( $add as $key => $n ) {
			if ( ! isset( $acc[ $key ] ) ) {
				$acc[ $key ] = 0;
			}
			$acc[ $key ] += (int) $n;
		}
		return $acc;
	}

	/**
	 * @param string[]          $page_texts Texts.
	 * @param array<string,int> $counts     Final keyword rows.
	 * @return array{total_words:int,significant_words:int,unique_keywords:int,pages:int,avg_significant_per_page:float}
	 */
	public function compute_metrics( array $page_texts, array $counts, bool $keep_stops ): array {
		$total       = 0;
		$significant = 0;
		$stops       = array_fill_keys( $this->stopwords, true );
		foreach ( $page_texts as $text ) {
			$tokens = $this->tokenize( $text );
			$total += count( $tokens );
			foreach ( $tokens as $t ) {
				if ( strlen( $t ) <= 1 ) {
					continue;
				}
				if ( $keep_stops || ! isset( $stops[ $t ] ) ) {
					++$significant;
				}
			}
		}
		$pages = max( count( $page_texts ), 1 );
		return array(
			'total_words'               => $total,
			'significant_words'         => $significant,
			'unique_keywords'           => count( $counts ),
			'pages'                     => count( $page_texts ),
			'avg_significant_per_page'  => round( $significant / $pages, 2 ),
		);
	}

	/**
	 * @param array<string,int> $counts         Counts.
	 * @param array             $metrics        Metrics.
	 * @param array<string,int> $backlink_pages Page URL => inbound count from other crawled pages.
	 */
	public function to_markdown( array $counts, array $metrics, string $source, array $backlink_pages = array() ): string {
		$lines = array(
			'# Keywords: ' . $source,
			'',
			'## Metrics',
			'',
			'- **Source:** ' . $source,
			'- **Pages:** ' . (int) ( $metrics['pages'] ?? 0 ),
			'- **Total words:** ' . (int) ( $metrics['total_words'] ?? 0 ),
			'- **Significant words:** ' . (int) ( $metrics['significant_words'] ?? 0 ),
			'- **Unique keywords:** ' . (int) ( $metrics['unique_keywords'] ?? 0 ),
			'- **Avg significant words / page:** ' . ( $metrics['avg_significant_per_page'] ?? 0 ),
		);
		if ( isset( $metrics['backlinks'] ) ) {
			$lines[] = '- **Backlinks:** ' . (int) $metrics['backlinks'];
			$lines[] = '- **Pages with inbound links:** ' . (int) ( $metrics['pages_linked'] ?? 0 );
			$lines[] = '- **Orphan pages:** ' . (int) ( $metrics['orphan_pages'] ?? 0 );
			$lines[] = '- **Avg backlinks / page:** ' . ( $metrics['avg_backlinks_per_page'] ?? 0 );
			$lines[] = '- **Internal links found:** ' . (int) ( $metrics['internal_links'] ?? 0 );
			$lines[] = '- **External links found:** ' . (int) ( $metrics['external_links'] ?? 0 );
		}
		$lines[] = '';
		if ( $backlink_pages ) {
			$lines[] = '## Backlinks';
			$lines[] = '';
			$lines[] = 'Inbound links from other pages fetched in this run.';
			$lines[] = '';
			$lines[] = '| Page | Inbound |';
			$lines[] = '| --- | ---: |';
			foreach ( $backlink_pages as $page => $n ) {
				$escaped = str_replace( '|', '\\|', (string) $page );
				$lines[] = '| ' . $escaped . ' | ' . (int) $n . ' |';
			}
			$lines[] = '';
		}
		$lines = array_merge(
			$lines,
			array(
				'## Keywords',
				'',
				'| Keyword | Count |',
				'| --- | ---: |',
			)
		);
		foreach ( $counts as $word => $n ) {
			$escaped = str_replace( '|', '\\|', (string) $word );
			$lines[] = '| ' . $escaped . ' | ' . (int) $n . ' |';
		}
		$lines[] = '';
		return implode( "\n", $lines );
	}

	public function html_to_text( string $html ): string {
		$html  = preg_replace( '#<(script|style|noscript|template|svg|nav|footer|form)\b[^>]*>.*?</\1>#is', ' ', $html );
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
}
