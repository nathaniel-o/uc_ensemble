<?php
/**
 * Prefer Python uc-words CLI; fall back to PHP implementations.
 *
 * @package UC_Words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Words_Runner {

	/** @var UC_Words_Cloud */
	private $cloud;

	/** @var UC_Words_Define */
	private $define;

	public function __construct() {
		$this->cloud  = new UC_Words_Cloud();
		$this->define = new UC_Words_Define();
	}

	/**
	 * @return array Settings.
	 */
	public function settings() {
		return wp_parse_args(
			get_option( 'uc_words_settings', array() ),
			array(
				'python_bin'      => 'python3',
				'uc_words_script' => '',
				'jargon_file'     => '',
				'prefer_python'   => 1,
				'max_pages'       => UC_WORDS_DEFAULT_MAX_PAGES,
			)
		);
	}

	/**
	 * Whether the Python CLI looks runnable.
	 *
	 * @return bool
	 */
	public function python_available() {
		$s = $this->settings();
		if ( empty( $s['prefer_python'] ) || empty( $s['uc_words_script'] ) ) {
			return false;
		}
		if ( ! is_readable( $s['uc_words_script'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Run cloud analysis.
	 *
	 * @param array $args source, site, max_pages, top, keep_stops, make_image, equal_size, width, height.
	 * @return array|WP_Error
	 */
	public function run_cloud( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'source'     => '',
				'site'       => false,
				'max_pages'  => UC_WORDS_DEFAULT_MAX_PAGES,
				'top'        => 100,
				'keep_stops' => false,
				'make_image' => false,
				'equal_size' => false,
				'width'      => 800,
				'height'     => 400,
			)
		);

		if ( $this->python_available() ) {
			$result = $this->python_cloud( $args );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			// Fall through to PHP on failure (unless image was required-only — still try counts).
		}

		$php = $this->cloud->analyze(
			$args['source'],
			array(
				'site'       => (bool) $args['site'],
				'max_pages'  => (int) $args['max_pages'],
				'top'        => (int) $args['top'],
				'keep_stops' => (bool) $args['keep_stops'],
			)
		);
		if ( is_wp_error( $php ) ) {
			return $php;
		}
		$php['image_url'] = '';
		$php['note']      = $this->python_available()
			? __( 'Python cloud failed; used PHP counts (no PNG).', 'uc-words' )
			: __( 'PHP engine (configure Python in Settings for PNG clouds).', 'uc-words' );
		return $php;
	}

	/**
	 * Run define lookup (PHP is authoritative; jargon path from settings).
	 *
	 * @param string $term Term.
	 * @param array  $args fetch, cache.
	 * @return string|WP_Error
	 */
	public function run_define( $term, $args = array() ) {
		return $this->define->lookup( $term, $args );
	}

	/**
	 * Invoke Python uc-words cloud.
	 *
	 * @param array $args Args.
	 * @return array|WP_Error
	 */
	private function python_cloud( $args ) {
		if ( ! function_exists( 'proc_open' ) || ! function_exists( 'escapeshellarg' ) ) {
			return new WP_Error( 'uc_words_proc', __( 'proc_open unavailable.', 'uc-words' ) );
		}

		$s      = $this->settings();
		$python = $s['python_bin'] ? $s['python_bin'] : 'python3';
		$script = $s['uc_words_script'];
		$out_dir = $this->output_dir();
		if ( is_wp_error( $out_dir ) ) {
			return $out_dir;
		}

		$stamp   = gmdate( 'Ymd-His' );
		$png     = trailingslashit( $out_dir['path'] ) . 'cloud-' . $stamp . '.png';
		$cmd     = array(
			$python,
			$script,
			'cloud',
			$args['source'],
			'--top',
			(string) (int) $args['top'],
			'--max-pages',
			(string) (int) $args['max_pages'],
		);

		if ( ! empty( $args['keep_stops'] ) ) {
			$cmd[] = '--keep-stops';
		}
		if ( ! empty( $args['site'] ) ) {
			$cmd[] = '--site';
		}
		if ( ! empty( $args['make_image'] ) ) {
			$cmd[] = '-o';
			$cmd[] = $png;
			$cmd[] = '--width';
			$cmd[] = (string) max( 1, (int) $args['width'] );
			$cmd[] = '--height';
			$cmd[] = (string) max( 1, (int) $args['height'] );
			if ( ! empty( $args['equal_size'] ) ) {
				$cmd[] = '--equal-size';
			}
		} else {
			$cmd[] = '--counts-only';
		}

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$cwd = dirname( $script );
		$proc = proc_open( $cmd, $descriptors, $pipes, $cwd, null );
		if ( ! is_resource( $proc ) ) {
			return new WP_Error( 'uc_words_proc', __( 'Could not start Python uc-words.', 'uc-words' ) );
		}

		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $proc );

		if ( 0 !== (int) $code ) {
			return new WP_Error(
				'uc_words_python',
				sprintf(
					/* translators: 1: exit code 2: stderr */
					__( 'Python exited %1$d: %2$s', 'uc-words' ),
					$code,
					$stderr ? $stderr : $stdout
				)
			);
		}

		$counts = $this->parse_counts_output( (string) $stdout );
		if ( empty( $counts ) ) {
			return new WP_Error( 'uc_words_parse', __( 'Python returned no word counts.', 'uc-words' ) );
		}

		$image_url = '';
		if ( ! empty( $args['make_image'] ) && file_exists( $png ) ) {
			$image_url = trailingslashit( $out_dir['url'] ) . basename( $png );
		}

		return array(
			'counts'    => $counts,
			'source'    => $args['source'],
			'engine'    => 'python',
			'image_url' => $image_url,
			'note'      => $stderr ? trim( $stderr ) : '',
		);
	}

	/**
	 * Parse "N  word" lines from uc-words cloud stdout.
	 *
	 * @param string $stdout Output.
	 * @return array<string,int>
	 */
	private function parse_counts_output( $stdout ) {
		$counts = array();
		foreach ( preg_split( "/\r\n|\n|\r/", $stdout ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^(\d+)\s+(\S+)$/', $line, $m ) ) {
				$counts[ $m[2] ] = (int) $m[1];
			}
		}
		return $counts;
	}

	/**
	 * Uploads subdir for generated assets.
	 *
	 * @return array{path:string,url:string}|WP_Error
	 */
	private function output_dir() {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'uc_words_upload', $upload['error'] );
		}
		$path = trailingslashit( $upload['basedir'] ) . 'uc-words';
		$url  = trailingslashit( $upload['baseurl'] ) . 'uc-words';
		if ( ! wp_mkdir_p( $path ) ) {
			return new WP_Error( 'uc_words_upload', __( 'Could not create uploads/uc-words.', 'uc-words' ) );
		}
		return array(
			'path' => $path,
			'url'  => $url,
		);
	}
}
