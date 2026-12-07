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

	public static function ensure_dirs(): void {
		foreach ( array( self::root(), self::runs_dir(), self::staging_dir() ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$index = trailingslashit( $dir ) . 'index.php';
			if ( ! file_exists( $index ) ) {
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}
		}

		$htaccess = trailingslashit( self::root() ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents(
				$htaccess,
				"Options -Indexes\n<FilesMatch \"\\.(md|json)$\">\n  Require all denied\n</FilesMatch>\n"
			);
		}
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
