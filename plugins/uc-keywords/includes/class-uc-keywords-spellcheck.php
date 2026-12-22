<?php
/**
 * Site-wide spellcheck using the system Hunspell binary.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Spellcheck {

	const OPTION        = 'uc_keywords_spell_job';
	const IGNORE_OPTION = 'uc_keywords_spell_ignore';
	const POSTS_PER_STEP = 8;

	/**
	 * Absolute path to the Hunspell binary, or empty if missing.
	 */
	public function hunspell_bin(): string {
		foreach ( array( '/usr/bin/hunspell', '/usr/local/bin/hunspell' ) as $bin ) {
			if ( is_executable( $bin ) ) {
				return $bin;
			}
		}
		return '';
	}

	/**
	 * Dictionary path without extension, for hunspell -d.
	 */
	public function dictionary_base(): string {
		return UC_KEYWORDS_PATH . 'dictionaries/en_US';
	}

	public function dictionary_ready(): bool {
		$base = $this->dictionary_base();
		return is_readable( $base . '.aff' ) && is_readable( $base . '.dic' );
	}

	public function tool_ready(): bool {
		return '' !== $this->hunspell_bin() && $this->dictionary_ready() && function_exists( 'proc_open' );
	}

	/**
	 * @return string[]
	 */
	public function ignore_words(): array {
		$raw   = (string) get_option( self::IGNORE_OPTION, '' );
		$words = preg_split( '/[\s,]+/', strtolower( $raw ) );
		$out   = array();
		if ( is_array( $words ) ) {
			foreach ( $words as $word ) {
				$word = trim( $word, "'\"" );
				if ( '' !== $word ) {
					$out[ $word ] = true;
				}
			}
		}
		$site = strtolower( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
		foreach ( preg_split( "/[^a-z']+/", $site ) as $word ) {
			if ( is_string( $word ) && strlen( $word ) > 1 ) {
				$out[ $word ] = true;
			}
		}
		return array_keys( $out );
	}

	public function ignore_text(): string {
		return (string) get_option( self::IGNORE_OPTION, '' );
	}

	public function save_ignore( string $text ): void {
		update_option( self::IGNORE_OPTION, sanitize_textarea_field( $text ), false );
	}

	/**
	 * Published posts, pages, and menu labels.
	 *
	 * @return array<int, array{id:int,type:string,title:string,url:string,edit:string}>
	 */
	public function site_items(): array {
		$ids = get_posts(
			array(
				'post_type'              => array( 'post', 'page', 'nav_menu_item' ),
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$items = array();
		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$type  = (string) get_post_type( $id );
			$title = wp_strip_all_tags( get_the_title( $id ) );
			$url   = '';
			$edit  = '';
			if ( 'nav_menu_item' === $type ) {
				$object_id = (int) get_post_meta( $id, '_menu_item_object_id', true );
				$url       = $object_id ? (string) get_permalink( $object_id ) : '';
				$edit      = admin_url( 'nav-menus.php' );
				if ( '' === $title ) {
					$title = __( 'Menu item', 'uc-keywords' );
				}
			} else {
			$url  = (string) get_permalink( $id );
			$edit = admin_url( 'post.php?post=' . $id . '&action=edit' );
			}
			$items[] = array(
				'id'    => $id,
				'type'  => $type,
				'title' => $title,
				'url'   => $url,
				'edit'  => $edit,
			);
		}
		return $items;
	}

	public function item_text( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$content = preg_replace( '/<!--.*?-->/s', ' ', (string) $post->post_content );
		$parts   = array(
			wp_strip_all_tags( get_the_title( $post ) ),
			wp_strip_all_tags( strip_shortcodes( (string) $post->post_excerpt ) ),
			wp_strip_all_tags( strip_shortcodes( (string) $content ) ),
		);
		$text = html_entity_decode( implode( ' ', $parts ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\u{2018}", "\u{2019}", "\u{02BC}", '`', '\\/' ), array( "'", "'", "'", "'", '/' ), $text );
		$text = preg_replace( '#https?://[^\s"]+#i', ' ', $text );
		$text = preg_replace( '/\bwww\.[^\s"]+/i', ' ', $text );
		$text = preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', ' ', $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * @return string[]
	 */
	public function words_from_text( string $text ): array {
		preg_match_all( "/\\p{L}[\\p{L}']*/u", $text, $matches );
		$out = array();
		foreach ( $matches[0] ?? array() as $raw ) {
			$raw = trim( (string) $raw, "'" );
			if ( '' === $raw ) {
				continue;
			}
			foreach ( $this->split_camel( $raw ) as $part ) {
				$out[] = $part;
			}
		}
		return $out;
	}

	/**
	 * @return string[]
	 */
	private function split_camel( string $word ): array {
		$split = preg_split( '/(?<=\\p{Ll})(?=\\p{Lu})/u', $word );
		if ( ! is_array( $split ) || ! $split ) {
			return array( $word );
		}
		return $split;
	}

	/**
	 * @return array|WP_Error
	 */
	public function start( string $ignore_text = '' ) {
		if ( ! $this->tool_ready() ) {
			return new WP_Error( 'uc_keywords_spell_tool', $this->tool_error_message() );
		}

		$this->save_ignore( $ignore_text );
		UC_Keywords_Storage::ensure_dirs();

		$items = $this->site_items();
		if ( ! $items ) {
			return new WP_Error( 'uc_keywords_spell_empty', __( 'No published posts, pages, or menu items to check.', 'uc-keywords' ) );
		}

		$this->cancel();

		$stamp   = gmdate( 'Ymd-His' );
		$staging = trailingslashit( UC_Keywords_Storage::staging_dir() ) . 'spell-' . $stamp;
		wp_mkdir_p( $staging );
		file_put_contents( trailingslashit( $staging ) . 'words.json', wp_json_encode( new stdClass() ) );

		$job = array(
			'stamp'   => $stamp,
			'items'   => $items,
			'index'   => 0,
			'staging' => $staging,
			'ignore'  => $this->ignore_words(),
		);
		update_option( self::OPTION, $job, false );

		return array(
			'message' => __( 'Checking published content…', 'uc-keywords' ),
			'percent' => 2,
		);
	}

	/**
	 * @return array|WP_Error
	 */
	public function step() {
		$job = get_option( self::OPTION );
		if ( ! is_array( $job ) ) {
			return new WP_Error( 'uc_keywords_spell_none', __( 'No active spellcheck.', 'uc-keywords' ) );
		}

		$items = is_array( $job['items'] ?? null ) ? $job['items'] : array();
		$total = max( count( $items ), 1 );
		$index = (int) ( $job['index'] ?? 0 );

		if ( $index >= count( $items ) ) {
			return $this->finalize( $job );
		}

		$path  = trailingslashit( (string) $job['staging'] ) . 'words.json';
		$words = array();
		if ( is_readable( $path ) ) {
			$decoded = json_decode( (string) file_get_contents( $path ), true );
			if ( is_array( $decoded ) ) {
				$words = $decoded;
			}
		}

		$ignore = array_fill_keys( is_array( $job['ignore'] ?? null ) ? $job['ignore'] : array(), true );
		$done   = 0;
		while ( $index < count( $items ) && $done < self::POSTS_PER_STEP ) {
			$item = $items[ $index ];
			$id   = (int) ( $item['id'] ?? 0 );
			$text = $this->item_text( $id );
			foreach ( $this->words_from_text( $text ) as $raw ) {
				$key = strtolower( $raw );
				if ( strlen( $key ) < 2 || isset( $ignore[ $key ] ) ) {
					continue;
				}
				if ( ! isset( $words[ $key ] ) ) {
					$words[ $key ] = array(
						'display' => $raw,
						'forms'   => array(),
						'count'   => 0,
						'pages'   => array(),
					);
				}
				$words[ $key ]['forms'][ $raw ] = true;
				if ( preg_match( '/\\p{Lu}/u', $raw ) && ! preg_match( '/\\p{Lu}/u', (string) $words[ $key ]['display'] ) ) {
					$words[ $key ]['display'] = $raw;
				}
				++$words[ $key ]['count'];
				$page_key = (string) $id;
				if ( ! isset( $words[ $key ]['pages'][ $page_key ] ) ) {
					$words[ $key ]['pages'][ $page_key ] = array(
						'title' => (string) ( $item['title'] ?? '' ),
						'url'   => (string) ( $item['url'] ?? '' ),
						'edit'  => (string) ( $item['edit'] ?? '' ),
						'type'  => (string) ( $item['type'] ?? '' ),
					);
				}
			}
			++$index;
			++$done;
		}

		file_put_contents( $path, wp_json_encode( $words ) );
		$job['index'] = $index;
		update_option( self::OPTION, $job, false );

		return array(
			'done'    => false,
			'percent' => min( 90, 5 + (int) floor( ( $index / $total ) * 80 ) ),
			'message' => sprintf(
				/* translators: 1: current, 2: total */
				__( 'Read %1$d / %2$d items…', 'uc-keywords' ),
				$index,
				count( $items )
			),
		);
	}

	public function cancel(): void {
		$job = get_option( self::OPTION );
		if ( is_array( $job ) && ! empty( $job['staging'] ) && is_dir( $job['staging'] ) ) {
			UC_Keywords_Storage::rrmdir( $job['staging'] );
		}
		delete_option( self::OPTION );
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

	public function tool_error_message(): string {
		if ( '' === $this->hunspell_bin() ) {
			return __( 'Hunspell is not installed on this server.', 'uc-keywords' );
		}
		if ( ! $this->dictionary_ready() ) {
			return __( 'The English Hunspell dictionary is missing from the plugin.', 'uc-keywords' );
		}
		if ( ! function_exists( 'proc_open' ) ) {
			return __( 'PHP cannot start Hunspell on this server.', 'uc-keywords' );
		}
		return __( 'Spellcheck is unavailable.', 'uc-keywords' );
	}

	/**
	 * @param array $job Job.
	 * @return array|WP_Error
	 */
	private function finalize( array $job ) {
		$path  = trailingslashit( (string) $job['staging'] ) . 'words.json';
		$words = array();
		if ( is_readable( $path ) ) {
			$decoded = json_decode( (string) file_get_contents( $path ), true );
			if ( is_array( $decoded ) ) {
				$words = $decoded;
			}
		}

		$forms = array();
		foreach ( $words as $info ) {
			foreach ( array_keys( is_array( $info['forms'] ?? null ) ? $info['forms'] : array() ) as $form ) {
				$forms[] = (string) $form;
			}
			if ( empty( $info['forms'] ) && ! empty( $info['display'] ) ) {
				$forms[] = (string) $info['display'];
			}
		}

		$checked = $this->hunspell_misspellings( $forms );
		if ( is_wp_error( $checked ) ) {
			$this->cancel();
			return $checked;
		}

		$rows = array();
		foreach ( $words as $key => $info ) {
			$form_list = array_keys( is_array( $info['forms'] ?? null ) ? $info['forms'] : array() );
			if ( ! $form_list && ! empty( $info['display'] ) ) {
				$form_list = array( (string) $info['display'] );
			}
			$bad = array();
			foreach ( $form_list as $form ) {
				if ( isset( $checked[ $form ] ) ) {
					$bad[] = (string) $form;
				}
			}
			if ( ! $bad || count( $bad ) < count( $form_list ) ) {
				continue;
			}
			$display     = (string) ( $info['display'] ?? $key );
			$suggestions = $checked[ $display ] ?? $checked[ $bad[0] ] ?? array();
			$pages       = array_values( $info['pages'] );
			$rows[]      = array(
				'word'        => $display,
				'key'         => $key,
				'count'       => (int) $info['count'],
				'suggestions' => $suggestions,
				'pages'       => $pages,
				'page_count'  => count( $pages ),
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['count'] === $b['count'] ) {
					return strcasecmp( $a['word'], $b['word'] );
				}
				return $b['count'] <=> $a['count'];
			}
		);

		$results = array(
			'created'     => gmdate( 'c' ),
			'tool'        => 'hunspell',
			'dictionary'  => 'en_US',
			'items'       => count( $job['items'] ?? array() ),
			'unique'      => count( $words ),
			'misspelled'  => count( $rows ),
			'rows'        => $rows,
		);

		UC_Keywords_Storage::ensure_dirs();
		$path    = $this->results_path();
		$written = file_put_contents( $path, wp_json_encode( $results ) );
		if ( false === $written ) {
			return new WP_Error( 'uc_keywords_spell_write', __( 'Could not save spellcheck results.', 'uc-keywords' ) );
		}
		chmod( $path, 0664 );

		if ( ! empty( $job['staging'] ) && is_dir( $job['staging'] ) ) {
			UC_Keywords_Storage::rrmdir( $job['staging'] );
		}
		delete_option( self::OPTION );

		return array(
			'done'    => true,
			'percent' => 100,
			'message' => sprintf(
				/* translators: %d: misspelled word count */
				__( 'Spellcheck complete. %d unknown words.', 'uc-keywords' ),
				count( $rows )
			),
		);
	}

	private function results_path(): string {
		return trailingslashit( UC_Keywords_Storage::spellcheck_dir() ) . 'latest.json';
	}

	/**
	 * @param string[] $words Lowercased unique words.
	 * @return array<string, string[]>|WP_Error Word => suggestions.
	 */
	private function hunspell_misspellings( array $words ) {
		$words = array_values( array_unique( array_filter( $words ) ) );
		if ( ! $words ) {
			return array();
		}

		$list = $this->run_hunspell( array( '-l' ), implode( "\n", $words ) . "\n" );
		if ( is_wp_error( $list ) ) {
			return $list;
		}

		$misspelled = array();
		foreach ( preg_split( '/\R/', trim( $list ) ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$misspelled[ $line ] = array();
			}
		}
		if ( ! $misspelled ) {
			return array();
		}

		$report = $this->run_hunspell( array( '-a' ), implode( "\n", array_keys( $misspelled ) ) . "\n" );
		if ( is_wp_error( $report ) ) {
			return $misspelled;
		}

		foreach ( preg_split( '/\R/', $report ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || str_starts_with( $line, '@' ) || '*' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^[&?] (\S+) \d+ \d+: (.+)$/', $line, $m ) ) {
				continue;
			}
			$key = $m[1];
			if ( ! isset( $misspelled[ $key ] ) ) {
				$lower = strtolower( $key );
				if ( isset( $misspelled[ $lower ] ) ) {
					$key = $lower;
				} else {
					continue;
				}
			}
			$sugs = array();
			foreach ( explode( ',', $m[2] ) as $sug ) {
				$sug = trim( $sug );
				if ( '' !== $sug ) {
					$sugs[] = $sug;
				}
				if ( count( $sugs ) >= 5 ) {
					break;
				}
			}
			$misspelled[ $key ] = $sugs;
		}

		return $misspelled;
	}

	/**
	 * @param string[] $args Extra hunspell args.
	 * @return string|WP_Error
	 */
	private function run_hunspell( array $args, string $stdin ) {
		$bin = $this->hunspell_bin();
		if ( '' === $bin ) {
			return new WP_Error( 'uc_keywords_spell_tool', $this->tool_error_message() );
		}

		$cmd = array_merge( array( $bin, '-d', $this->dictionary_base() ), $args );
		$spec = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$proc = proc_open( $cmd, $spec, $pipes, UC_KEYWORDS_PATH . 'dictionaries', $this->hunspell_env() );
		if ( ! is_resource( $proc ) ) {
			return new WP_Error( 'uc_keywords_spell_tool', __( 'Could not start Hunspell.', 'uc-keywords' ) );
		}

		fwrite( $pipes[0], $stdin );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $proc );

		if ( ( 0 !== $code && '' === trim( (string) $stdout ) ) || str_contains( (string) $stderr, 'error while loading shared libraries' ) || str_contains( (string) $stderr, 'GLIBCXX_' ) ) {
			return new WP_Error(
				'uc_keywords_spell_tool',
				$stderr ? trim( $stderr ) : __( 'Hunspell failed.', 'uc-keywords' )
			);
		}

		return (string) $stdout;
	}

	/**
	 * Apache under LAMPP prepends /opt/lampp/lib, which breaks the system Hunspell binary.
	 *
	 * @return array<string, string>
	 */
	private function hunspell_env(): array {
		$env = array();
		foreach ( array_merge( $_SERVER, $_ENV ) as $key => $value ) {
			if ( ! is_string( $key ) || ! is_string( $value ) ) {
				continue;
			}
			if ( in_array( $key, array( 'LD_LIBRARY_PATH', 'LD_PRELOAD' ), true ) ) {
				continue;
			}
			$env[ $key ] = $value;
		}
		$current = getenv();
		if ( is_array( $current ) ) {
			foreach ( $current as $key => $value ) {
				if ( ! is_string( $key ) || ! is_string( $value ) ) {
					continue;
				}
				if ( in_array( $key, array( 'LD_LIBRARY_PATH', 'LD_PRELOAD' ), true ) ) {
					continue;
				}
				$env[ $key ] = $value;
			}
		}
		if ( empty( $env['PATH'] ) ) {
			$env['PATH'] = '/usr/bin:/bin';
		}
		return $env;
	}
}
