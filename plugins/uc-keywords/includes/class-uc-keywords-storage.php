<?php
/**
 * Storage under uploads/uc-keywords/.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Storage {

	const DIR_NAME = 'uc-keywords';

	public static function root(): string {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . self::DIR_NAME;
	}

	public static function runs_dir(): string {
		return trailingslashit( self::root() ) . 'runs';
	}

	public static function staging_dir(): string {
		return trailingslashit( self::root() ) . 'staging';
	}

	public static function canvases_dir(): string {
		return trailingslashit( self::root() ) . 'canvases';
	}

	public static function spellcheck_dir(): string {
		return trailingslashit( self::root() ) . 'spellcheck';
	}

	public static function volume_dir(): string {
		return trailingslashit( self::root() ) . 'volume';
	}

	/**
	 * One directory per WordPress user. The canvas file is not web-readable.
	 */
	public static function user_canvas_dir( int $user_id ): string {
		return trailingslashit( self::canvases_dir() ) . (string) absint( $user_id );
	}

	public static function ensure_dirs(): void {
		foreach ( array( self::root(), self::runs_dir(), self::staging_dir(), self::canvases_dir(), self::spellcheck_dir(), self::volume_dir() ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$index = trailingslashit( $dir ) . 'index.php';
			if ( ! file_exists( $index ) ) {
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}
		}

		$htaccess = trailingslashit( self::root() ) . '.htaccess';
		$rules    = "Options -Indexes\n<FilesMatch \"\\.(md|json|canvas)$\">\n  Require all denied\n</FilesMatch>\n";
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, $rules );
		} else {
			$current = (string) file_get_contents( $htaccess );
			if ( ! str_contains( $current, 'canvas' ) && str_contains( $current, '(md|json)' ) ) {
				file_put_contents( $htaccess, str_replace( '(md|json)', '(md|json|canvas)', $current ) );
			}
		}
	}

	/**
	 * This user's canvases, newest first.
	 *
	 * @return array<int, array{name:string,path:string,size:int,mtime:int}>
	 */
	public static function user_canvases( int $user_id ): array {
		self::ensure_dirs();
		$dir = self::user_canvas_dir( $user_id );
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$files = glob( trailingslashit( $dir ) . '*.canvas' );
		if ( ! is_array( $files ) || ! $files ) {
			return array();
		}
		usort(
			$files,
			static function ( $a, $b ) {
				return filemtime( $b ) <=> filemtime( $a );
			}
		);
		$out = array();
		foreach ( $files as $path ) {
			$out[] = array(
				'name'  => basename( $path ),
				'path'  => $path,
				'size'  => (int) filesize( $path ),
				'mtime' => (int) filemtime( $path ),
			);
		}
		return $out;
	}

	/**
	 * One stored canvas. Empty $basename is the newest. A name that is not
	 * in this user's folder returns null.
	 *
	 * @return array{name:string,path:string,size:int,mtime:int}|null
	 */
	public static function user_canvas( int $user_id, string $basename = '' ): ?array {
		$all = self::user_canvases( $user_id );
		if ( ! $all ) {
			return null;
		}
		if ( '' === $basename ) {
			return $all[0];
		}
		$basename = basename( $basename );
		foreach ( $all as $item ) {
			if ( $item['name'] === $basename ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Store another canvas for this user. Older files stay. A name that is
	 * already used gets a timestamp so the new upload is kept too.
	 *
	 * @return string|WP_Error Stored filename.
	 */
	public static function save_user_canvas( int $user_id, string $filename, string $contents ) {
		$filename = sanitize_file_name( $filename );
		if ( ! preg_match( '/\.canvas$/i', $filename ) ) {
			return new WP_Error( 'uc_keywords_canvas_name', __( 'Choose a .canvas file.', 'uc-keywords' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9._-]+\.canvas$/', $filename ) ) {
			return new WP_Error( 'uc_keywords_canvas_name', __( 'Canvas filename is not allowed.', 'uc-keywords' ) );
		}

		self::ensure_dirs();
		$dir = self::user_canvas_dir( $user_id );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		$filename = self::unique_canvas_name( $dir, $filename );
		$written  = file_put_contents( trailingslashit( $dir ) . $filename, $contents );
		if ( false === $written ) {
			return new WP_Error( 'uc_keywords_canvas_write', __( 'Could not store the canvas.', 'uc-keywords' ) );
		}
		return $filename;
	}

	/**
	 * Delete one canvas that belongs to this user.
	 *
	 * @return true|WP_Error
	 */
	public static function delete_user_canvas( int $user_id, string $basename ) {
		$canvas = self::user_canvas( $user_id, $basename );
		if ( ! $canvas ) {
			return new WP_Error( 'uc_keywords_canvas_missing', __( 'Canvas not found.', 'uc-keywords' ) );
		}

		$dir  = realpath( self::user_canvas_dir( $user_id ) );
		$path = realpath( $canvas['path'] );
		if ( ! $dir || ! $path || ! str_starts_with( $path, $dir . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			return new WP_Error( 'uc_keywords_canvas_missing', __( 'Canvas not found.', 'uc-keywords' ) );
		}
		if ( ! unlink( $path ) ) {
			return new WP_Error( 'uc_keywords_canvas_delete', __( 'Could not delete the canvas.', 'uc-keywords' ) );
		}
		return true;
	}

	/**
	 * Keep the original name, or append a UTC stamp when that name is taken.
	 */
	private static function unique_canvas_name( string $dir, string $filename ): string {
		if ( ! is_file( trailingslashit( $dir ) . $filename ) ) {
			return $filename;
		}
		$stem = (string) preg_replace( '/\.canvas$/i', '', $filename );
		$try  = $stem . '-' . gmdate( 'Ymd-His' ) . '.canvas';
		$n    = 2;
		while ( is_file( trailingslashit( $dir ) . $try ) ) {
			$try = $stem . '-' . gmdate( 'Ymd-His' ) . '-' . $n . '.canvas';
			++$n;
		}
		return $try;
	}

	public static function is_compare( string $basename ): bool {
		return str_ends_with( $basename, '-compare.md' );
	}

	/**
	 * @return array<string, array{name:string,title:string,path:string,manifest_path:?string,size:int,mtime:int,manifest:array}>
	 */
	public static function runs_by_name(): array {
		$by_name = array();
		foreach ( self::list_runs() as $run ) {
			$by_name[ $run['name'] ] = $run;
		}
		return $by_name;
	}

	/**
	 * @return array<int, array{name:string,title:string,path:string,manifest_path:?string,size:int,mtime:int,manifest:array}>
	 */
	public static function list_keyword_runs(): array {
		return array_values(
			array_filter(
				self::list_runs(),
				static function ( $run ) {
					return ! self::is_compare( $run['name'] );
				}
			)
		);
	}

	/**
	 * Keyword-run filenames stored on a compare manifest, with a title fallback
	 * for older reports that only saved "A vs B" labels.
	 *
	 * @param array<string, mixed> $compare_run Compare list_runs row.
	 * @return string[]
	 */
	public static function compare_source_files( array $compare_run ): array {
		$manifest = is_array( $compare_run['manifest'] ?? null ) ? $compare_run['manifest'] : array();
		$files    = array();
		if ( ! empty( $manifest['runs'] ) && is_array( $manifest['runs'] ) ) {
			foreach ( $manifest['runs'] as $file ) {
				$file = basename( (string) $file );
				if ( $file && ! self::is_compare( $file ) ) {
					$files[] = $file;
				}
			}
			return array_values( array_unique( $files ) );
		}

		$source = isset( $manifest['source'] ) ? (string) $manifest['source'] : '';
		$labels = array_filter( array_map( 'trim', explode( ' vs ', $source ) ) );
		if ( ! $labels ) {
			return array();
		}
		$by_title = array();
		foreach ( self::list_keyword_runs() as $run ) {
			$by_title[ $run['title'] ] = $run['name'];
		}
		foreach ( $labels as $label ) {
			if ( isset( $by_title[ $label ] ) ) {
				$files[] = $by_title[ $label ];
			}
		}
		return array_values( array_unique( $files ) );
	}

	/**
	 * @return array<int, array{name:string,title:string,path:string,manifest_path:?string,size:int,mtime:int,manifest:array}>
	 */
	public static function list_runs(): array {
		self::ensure_dirs();
		$dir   = self::runs_dir();
		$files = glob( trailingslashit( $dir ) . 'uc-keywords-*.md' );
		$out   = array();
		if ( ! is_array( $files ) ) {
			return $out;
		}
		foreach ( $files as $file ) {
			$base     = basename( $file, '.md' );
			$manifest = trailingslashit( $dir ) . $base . '.json';
			$data     = array();
			if ( is_readable( $manifest ) ) {
				$decoded = json_decode( (string) file_get_contents( $manifest ), true );
				if ( is_array( $decoded ) ) {
					$data = $decoded;
				}
			}
			$name  = basename( $file );
			$title = isset( $data['title'] ) && '' !== trim( (string) $data['title'] )
				? (string) $data['title']
				: $name;
			$out[] = array(
				'name'          => $name,
				'title'         => $title,
				'path'          => $file,
				'manifest_path' => is_readable( $manifest ) ? $manifest : null,
				'size'          => (int) filesize( $file ),
				'mtime'         => (int) filemtime( $file ),
				'manifest'      => $data,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['mtime'] <=> $a['mtime'];
			}
		);
		return $out;
	}

	/**
	 * Resolve a run basename safely inside runs/.
	 */
	public static function run_path( string $basename ): string|false {
		$basename = basename( $basename );
		if ( ! preg_match( '/^uc-keywords-[0-9]{8}-[0-9]{6}(-compare)?\.md$/', $basename ) ) {
			return false;
		}
		$path = trailingslashit( self::runs_dir() ) . $basename;
		return is_readable( $path ) ? $path : false;
	}

	/**
	 * Display title for a run (manifest title, else filename).
	 */
	public static function run_title( string $basename ): string {
		$path = self::run_path( $basename );
		if ( ! $path ) {
			return $basename;
		}
		$json = preg_replace( '/\.md$/', '.json', $path );
		if ( $json && is_readable( $json ) ) {
			$data = json_decode( (string) file_get_contents( $json ), true );
			if ( is_array( $data ) && ! empty( $data['title'] ) ) {
				return (string) $data['title'];
			}
		}
		return $basename;
	}

	/**
	 * Set a human title on the run manifest (filename stays stamp-based).
	 *
	 * @return true|WP_Error
	 */
	public static function rename_run( string $basename, string $title ) {
		$path = self::run_path( $basename );
		if ( ! $path ) {
			return new WP_Error( 'uc_keywords_missing', __( 'Run not found.', 'uc-keywords' ) );
		}
		$title = trim( wp_strip_all_tags( $title ) );
		if ( '' === $title ) {
			return new WP_Error( 'uc_keywords_title', __( 'Title cannot be empty.', 'uc-keywords' ) );
		}
		if ( strlen( $title ) > 120 ) {
			$title = substr( $title, 0, 120 );
		}

		$json = preg_replace( '/\.md$/', '.json', $path );
		$data = array();
		if ( $json && is_readable( $json ) ) {
			$decoded = json_decode( (string) file_get_contents( $json ), true );
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			}
		}
		$data['title']  = $title;
		$data['file']   = $basename;
		$data['plugin'] = $data['plugin'] ?? 'uc-keywords';
		file_put_contents( $json, wp_json_encode( $data, JSON_PRETTY_PRINT ) );
		return true;
	}

	public static function format_bytes( int $bytes ): string {
		$units = array( 'B', 'KB', 'MB', 'GB' );
		$i     = 0;
		$n     = (float) $bytes;
		while ( $n >= 1024 && $i < count( $units ) - 1 ) {
			$n /= 1024;
			++$i;
		}
		return sprintf( '%.1f %s', $n, $units[ $i ] );
	}

	public static function rrmdir( string $dir ): bool {
		if ( ! is_dir( $dir ) ) {
			return false;
		}
		$items = scandir( $dir );
		if ( false === $items ) {
			return false;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $path ) ) {
				self::rrmdir( $path );
			} else {
				unlink( $path );
			}
		}
		return rmdir( $dir );
	}
}
