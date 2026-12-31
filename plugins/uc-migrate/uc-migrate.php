<?php
/**
 * Plugin Name:       UC Site Migrate
 * Plugin URI:        https://untouchedcocktails.com
 * Description:       Study plugin: export/import WordPress database + wp-content as a .zip, with chunked upload and serialized-safe URL rewrite.
<<<<<<< Updated upstream
 * Version:           0.2.1
=======
 * Version:           0.2.0
>>>>>>> Stashed changes
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Nathaniel
 * License:           GPL-2.0-or-later
 * Text Domain:       uc-migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

<<<<<<< Updated upstream
define( 'UC_MIGRATE_VERSION', '0.2.1' );
=======
define( 'UC_MIGRATE_VERSION', '0.2.0' );
>>>>>>> Stashed changes
define( 'UC_MIGRATE_PATH', plugin_dir_path( __FILE__ ) );
define( 'UC_MIGRATE_URL', plugin_dir_url( __FILE__ ) );
define( 'UC_MIGRATE_BASENAME', plugin_basename( __FILE__ ) );
define( 'UC_MIGRATE_CHUNK_SIZE', 4 * 1024 * 1024 );

require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-storage.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-url-replace.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-zip-stream.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-export.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-import.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-chunk-upload.php';
require_once UC_MIGRATE_PATH . 'includes/class-uc-migrate-admin.php';

/**
 * Bootstrap admin UI and AJAX handlers.
 */
function uc_migrate_init() {
	UC_Migrate_Storage::ensure_dirs();

	$export = new UC_Migrate_Export();
	$export->hooks();

	if ( is_admin() ) {
		$admin = new UC_Migrate_Admin();
		$admin->hooks();
	}

	$chunks = new UC_Migrate_Chunk_Upload();
	$chunks->hooks();
}
add_action( 'plugins_loaded', 'uc_migrate_init' );

/**
 * Activation: create storage dirs.
 */
function uc_migrate_activate() {
	UC_Migrate_Storage::ensure_dirs();
}
register_activation_hook( __FILE__, 'uc_migrate_activate' );
