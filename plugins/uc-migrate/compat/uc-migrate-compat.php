<?php
/**
 * Plugin Name: UC Migrate compatibility
 * Description: Lets Page Optimize serve concatenated CSS and JS for any site URL, including subdirectory installs.
 *
 * Must-use loader. Page Optimize only intercepts REQUEST_URI values that start
 * with /_static/. A site at /uc.com/_static/ never reaches that check, so this
 * file serves those requests and keeps the original concat query string.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'uc_migrate_compat_maybe_serve_page_optimize' ) ) {
	/**
	 * Serve Page Optimize concat bundles for root and subdirectory installs.
	 */
	function uc_migrate_compat_maybe_serve_page_optimize(): void {
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! defined( 'WP_CONTENT_DIR' ) ) {
			return;
		}

		$request_uri = (string) $_SERVER['REQUEST_URI'];
		$static_at   = strpos( $request_uri, '/_static/' );
		if ( false === $static_at ) {
			return;
		}

		$service = WP_CONTENT_DIR . '/plugins/page-optimize/service.php';
		if ( ! is_readable( $service ) ) {
			return;
		}

		// Keep the query exactly as requested. parse_url() is not used here:
		// concat URLs are /_static/??payload, and a later canonical redirect
		// would turn ?? into ? and break the bundle.
		$_SERVER['REQUEST_URI'] = substr( $request_uri, $static_at );
		uc_migrate_compat_prefix_static_paths();

		if ( ! defined( 'PAGE_OPTIMIZE_CACHE_DIR' ) ) {
			define( 'PAGE_OPTIMIZE_CACHE_DIR', WP_CONTENT_DIR . '/cache/page_optimize' );
		}
		if ( ! defined( 'PAGE_OPTIMIZE_ABSPATH' ) ) {
			define( 'PAGE_OPTIMIZE_ABSPATH', ABSPATH );
		}
		if ( ! defined( 'PAGE_OPTIMIZE_CSS_MINIFY' ) ) {
			define( 'PAGE_OPTIMIZE_CSS_MINIFY', false );
		}
		if ( ! function_exists( 'page_optimize_get_text_domain' ) ) {
			/**
			 * Text domain used by Page Optimize service errors.
			 */
			function page_optimize_get_text_domain() {
				return 'page-optimize';
			}
		}
		if ( ! function_exists( 'page_optimize_starts_with' ) ) {
			/**
			 * Prefix check used by Page Optimize path mapping.
			 *
			 * @param string $prefix Prefix.
			 * @param string $str    Candidate.
			 */
			function page_optimize_starts_with( $prefix, $str ) {
				$prefix_length = strlen( $prefix );
				if ( strlen( $str ) < $prefix_length ) {
					return false;
				}
				return substr( $str, 0, $prefix_length ) === $prefix;
			}
		}

		// service.php assigns $page_optimize_types at file scope. Requiring it
		// from this function would hide that array from the concat builder.
		global $page_optimize_types;
		require $service;
		exit;
	}
}

if ( ! function_exists( 'uc_migrate_compat_site_path' ) ) {
	/**
	 * Subdirectory of this install, such as /uc.com, or an empty string at domain root.
	 */
	function uc_migrate_compat_site_path(): string {
		$doc = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( (string) $_SERVER['DOCUMENT_ROOT'] ) : false;
		$abs = realpath( ABSPATH );
		if ( $doc && $abs && str_starts_with( $abs, $doc ) ) {
			$path = str_replace( '\\', '/', substr( $abs, strlen( $doc ) ) );
			$path = '/' . trim( $path, '/' );
			return '/' === $path ? '' : $path;
		}
		return '';
	}
}

if ( ! function_exists( 'uc_migrate_compat_prefix_static_paths' ) ) {
	/**
	 * Core Page Optimize bundles mix /wp-admin paths with /uc.com/wp-content paths.
	 * Path mapping only accepts URIs under the site subdirectory, so prefix the rest.
	 */
	function uc_migrate_compat_prefix_static_paths(): void {
		$site_path = uc_migrate_compat_site_path();
		if ( '' === $site_path || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$signature_file = WP_CONTENT_DIR . '/plugins/page-optimize/cache-signature.php';
		if ( is_readable( $signature_file ) ) {
			require_once $signature_file;
		}

		$query = parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY );
		if ( ! is_string( $query ) || ! str_contains( $query, '?' ) ) {
			return;
		}

		$payload = substr( $query, strpos( $query, '?' ) + 1 );
		$gzip    = str_starts_with( $payload, '-' );
		if ( $gzip ) {
			$decoded = @gzuncompress( base64_decode( substr( $payload, 1 ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_string( $decoded ) || '' === $decoded ) {
				return;
			}
			$path_str = $decoded;
		} else {
			$path_str = rawurldecode( $payload );
		}

		$signed   = false;
		$body     = $path_str;
		$version  = '';
		if ( function_exists( 'page_optimize_verify_path_str' ) && page_optimize_verify_path_str( $path_str ) ) {
			$signed  = true;
			$body    = substr( $path_str, 0, -21 );
		}
		$ver_at = strpos( $body, '?' );
		if ( false !== $ver_at ) {
			$version = substr( $body, $ver_at );
			$body    = substr( $body, 0, $ver_at );
		}

		$changed = false;
		$paths   = array();
		foreach ( explode( ',', $body ) as $uri ) {
			$uri = (string) $uri;
			if ( '' === $uri ) {
				continue;
			}
			if ( ! str_starts_with( $uri, $site_path . '/' ) && is_file( ABSPATH . ltrim( $uri, '/' ) ) ) {
				$uri     = $site_path . $uri;
				$changed = true;
			}
			$paths[] = $uri;
		}
		if ( ! $changed ) {
			return;
		}

		$next = implode( ',', $paths ) . $version;
		if ( $signed && function_exists( 'page_optimize_sign_path_str' ) ) {
			$next = page_optimize_sign_path_str( $next );
		}

		if ( $gzip ) {
			$packed = base64_encode( gzcompress( $next ) );
			$next_payload = '-' . $packed;
		} else {
			$next_payload = $next;
		}

		$_SERVER['REQUEST_URI'] = '/_static/??' . $next_payload;
	}
}

uc_migrate_compat_maybe_serve_page_optimize();
