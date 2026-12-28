<?php
/**
 * Plugin Name:       UC Keywords
 * Plugin URI:        https://untouchedcocktails.com
 * Description:       In-browser keyword runs: n-gram tables, metrics, compare, and a migrate-style run catalogue. No Python.
 * Version:           0.1.6
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Nathaniel
 * License:           GPL-2.0-or-later
 * Text Domain:       uc-keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UC_KEYWORDS_VERSION', '0.1.6' );
define( 'UC_KEYWORDS_PATH', plugin_dir_path( __FILE__ ) );
define( 'UC_KEYWORDS_URL', plugin_dir_url( __FILE__ ) );
define( 'UC_KEYWORDS_BASENAME', plugin_basename( __FILE__ ) );
define( 'UC_KEYWORDS_GA_URL', 'https://analytics.google.com/analytics/web/#/a410864682p557587376/reports/reportinghub?params=_u..nav%3Dmaui%26_u.comparisonOption%3Ddisabled%26_u.date00%3D20260123%26_u.date01%3D20261220:~:text=pages%20and%20screens-,Active%20users,First%20user%20source%20/%20medium,-This%20card%20uses' );

require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-storage.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-analyzer.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-crawl.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-compare.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-canvas.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-runner.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-spellcheck.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-volume.php';
require_once UC_KEYWORDS_PATH . 'includes/class-uc-keywords-admin.php';

/**
 * Bootstrap.
 */
function uc_keywords_init() {
	if ( is_admin() ) {
		$admin = new UC_Keywords_Admin();
		$admin->hooks();
	}
}
add_action( 'plugins_loaded', 'uc_keywords_init' );

/**
 * Defaults on activate.
 */
function uc_keywords_activate() {
	$defaults = array(
		'max_pages' => 50,
	);
	$existing = get_option( 'uc_keywords_settings', array() );
	update_option( 'uc_keywords_settings', wp_parse_args( $existing, $defaults ) );
	UC_Keywords_Storage::ensure_dirs();
}
register_activation_hook( __FILE__, 'uc_keywords_activate' );
