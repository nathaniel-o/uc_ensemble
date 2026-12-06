<?php
/**
 * Storage paths under uploads/uc-migrate/.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Storage {

	const DIR_NAME = 'uc-migrate';

	/**
	 * Absolute path to uploads/uc-migrate/.
	 */
	public static function root(): string {
		$upload = wp_upload_dir( null, false );
		$base   = trailingslashit( $upload['basedir'] ) . self::DIR_NAME;
		return $base;
	}

	/**
	 * URL to uploads/uc-migrate/.
	 */
	public static function root_url(): string {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['baseurl'] ) . self::DIR_NAME;
	}

	public static function exports_dir(): string {
		return trailingslashit( self::root() ) . 'exports';
	}

	public static function staging_dir(): string {
		return trailingslashit( self::root() ) . 'staging';
	}

	public static function chunks_dir(): string {
		return trailingslashit( self::root() ) . 'chunks';
	}

	/**
	 * Create storage directories and protect with index.php / .htaccess.
	 */
	public static function ensure_dirs(): void {
		$dirs = array(
			self::root(),
			self::exports_dir(),
			self::staging_dir(),
			self::chunks_dir(),
		);

		foreach ( $dirs as $dir ) {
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
				"Options -Indexes\n<FilesMatch \"\\.(sql|zip|json)$\">\n  Require all denied\n</FilesMatch>\n"
			);
		}
	}

	/**
	 * Recursively delete a directory.
	 */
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

	/**
	 * List .zip files available for path-based import.
	 *
	 * @return array<int, array{name:string,path:string,size:int,mtime:int}>
	 */
	public static function list_zips(): array {
		$dir  = self::exports_dir();
		$out  = array();
		$files = glob( trailingslashit( $dir ) . '*.zip' );
		if ( ! is_array( $files ) ) {
			return $out;
		}
		foreach ( $files as $file ) {
			$out[] = array(
				'name'  => basename( $file ),
				'path'  => $file,
				'size'  => (int) filesize( $file ),
				'mtime' => (int) filemtime( $file ),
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
	 * Format bytes for display.
	 */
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
}
