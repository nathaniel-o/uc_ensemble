<?php
/**
 * Runtime workarounds so imported production plugins keep working on any URL.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Compat {

	const MU_PLUGIN = 'uc-migrate-compat.php';

	/**
	 * Register front-end and admin fixes that do not belong in the importer.
	 */
	public static function hooks(): void {
		add_filter( 'style_loader_tag', array( __CLASS__, 'undouble_site_path_in_tag' ), 0, 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'undouble_site_path_in_tag' ), 0, 1 );
		add_filter( 'page_optimize_style_loader_tag', array( __CLASS__, 'undouble_site_path_in_tag' ), 0, 1 );
	}

	/**
	 * Copy the must-use loader that serves Page Optimize /_static/ requests.
	 *
	 * @return bool True when the loader is present.
	 */
	public static function ensure_mu_plugin(): bool {
		if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
			return false;
		}

		$source = UC_MIGRATE_PATH . 'compat/' . self::MU_PLUGIN;
		$target = trailingslashit( WPMU_PLUGIN_DIR ) . self::MU_PLUGIN;
		if ( ! is_readable( $source ) ) {
			return false;
		}

		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return false;
		}

		$current = is_readable( $target ) ? (string) file_get_contents( $target ) : '';
		$next    = (string) file_get_contents( $source );
		if ( $current === $next ) {
			return true;
		}

		return false !== file_put_contents( $target, $next );
	}

	/**
	 * Page Optimize builds single-file URLs as site_url() + the request path.
	 * On a subdirectory install that path already contains the site folder, so
	 * the href becomes /uc.com/uc.com/wp-content/... .
	 *
	 * @param string $tag Script or style tag.
	 */
	public static function undouble_site_path_in_tag( $tag ): string {
		$tag = (string) $tag;
		if ( '' === $tag ) {
			return $tag;
		}

		foreach ( array( site_url(), home_url() ) as $base ) {
			$base = untrailingslashit( (string) $base );
			$path = wp_parse_url( $base, PHP_URL_PATH );
			if ( ! is_string( $path ) || '' === $path || '/' === $path ) {
				continue;
			}
			$doubled = $base . untrailingslashit( $path );
			if ( str_contains( $tag, $doubled ) ) {
				$tag = str_replace( $doubled, $base, $tag );
			}
		}

		return $tag;
	}
}
