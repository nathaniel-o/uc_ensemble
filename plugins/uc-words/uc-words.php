<?php
/**
 * Plugin Name:       UC Words
 * Plugin URI:        https://untouchedcocktails.com
 * Description:       Admin-only word tools: site word clouds/counts and Jargon File lookups. Built for Untouched Cocktails SEO tooling.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Nathaniel
 * License:           GPL-2.0-or-later
 * Text Domain:       uc-words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UC_WORDS_VERSION', '0.1.0' );
define( 'UC_WORDS_PATH', plugin_dir_path( __FILE__ ) );
define( 'UC_WORDS_URL', plugin_dir_url( __FILE__ ) );
define( 'UC_WORDS_BASENAME', plugin_basename( __FILE__ ) );

require_once UC_WORDS_PATH . 'includes/class-uc-words-define.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-cloud.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-runner.php';
require_once UC_WORDS_PATH . 'includes/class-uc-words-admin.php';

/**
 * Bootstrap.
 */
function uc_words_init() {
	if ( is_admin() ) {
		$admin = new UC_Words_Admin();
		$admin->hooks();
	}
}
add_action( 'plugins_loaded', 'uc_words_init' );

/**
 * Default options on activate.
 */
function uc_words_activate() {
	$defaults = array(
		'python_bin'     => 'python3',
		'uc_words_script'=> '/home/nathaniel/Desktop/the_Study/uc-words.py',
		'jargon_file'    => '/home/nathaniel/Desktop/the_Study/jargon.txt',
		'prefer_python'  => 1,
		'max_pages'      => 50,
	);
	$existing = get_option( 'uc_words_settings', array() );
	update_option( 'uc_words_settings', wp_parse_args( $existing, $defaults ) );
}
register_activation_hook( __FILE__, 'uc_words_activate' );
