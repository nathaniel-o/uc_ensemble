<?php
/**
 * Plugin Name:       UC Words
 * Plugin URI:        https://untouchedcocktails.com
 * Description:       Admin-only word tools: site word clouds/counts and Jargon File lookups. Built for Untouched Cocktails SEO tooling.
 * Version:           0.1.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Nathaniel
 * License:           GPL-2.0-or-later
 * Text Domain:       uc-words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UC_WORDS_VERSION', '0.1.1' );
define( 'UC_WORDS_PATH', plugin_dir_path( __FILE__ ) );
define( 'UC_WORDS_URL', plugin_dir_url( __FILE__ ) );
define( 'UC_WORDS_BASENAME', plugin_basename( __FILE__ ) );
/** Match uc_words.core.crawl.DEFAULT_MAX_PAGES */
define( 'UC_WORDS_DEFAULT_MAX_PAGES', 200 );

require_once UC_WORDS_PATH . 'includes/class-uc-words-define.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-cloud.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-runner.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-admin.php';

/**
 * Bootstrap.
 */
function uc_words_init() {
	uc_words_maybe_upgrade();
	if ( is_admin() ) {
		$admin = new UC_Words_Admin();
		$admin->hooks();
	}
}
add_action( 'plugins_loaded', 'uc_words_init' );

/**
 * Bring stored settings in line with current package defaults.
 */
function uc_words_maybe_upgrade() {
	$installed = get_option( 'uc_words_version', '0.1.0' );
	if ( version_compare( (string) $installed, UC_WORDS_VERSION, '>=' ) ) {
		return;
	}

	$settings = get_option( 'uc_words_settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	// 0.1.0 shipped max_pages=50; Python DEFAULT_MAX_PAGES is 200.
	if ( ! isset( $settings['max_pages'] ) || (int) $settings['max_pages'] === 50 ) {
		$settings['max_pages'] = UC_WORDS_DEFAULT_MAX_PAGES;
	}
	update_option( 'uc_words_settings', $settings );
	update_option( 'uc_words_version', UC_WORDS_VERSION );
}

/**
 * Default options on activate.
 */
function uc_words_activate() {
	$defaults = array(
		'python_bin'      => 'python3',
		'uc_words_script' => '/home/nathaniel/Desktop/the_Study/uc-words.py',
		'jargon_file'     => '/home/nathaniel/Desktop/the_Study/jargon.txt',
		'prefer_python'   => 1,
		'max_pages'       => UC_WORDS_DEFAULT_MAX_PAGES,
	);
	$existing = get_option( 'uc_words_settings', array() );
	update_option( 'uc_words_settings', wp_parse_args( $existing, $defaults ) );
}
register_activation_hook( __FILE__, 'uc_words_activate' );
