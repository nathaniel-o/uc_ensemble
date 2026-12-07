<?php
/**
 * CLI export — no gateway timeout. Prefer this for huge media libraries.
 *
 * Usage:
 *   /opt/lampp/bin/php wp-content/plugins/uc-migrate/bin/export-cli.php
 *   /opt/lampp/bin/php wp-content/plugins/uc-migrate/bin/export-cli.php --include-aio
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 1 );
}

$root = dirname( __DIR__, 4 );
if ( ! file_exists( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "wp-load.php not found at {$root}\n" );
	exit( 1 );
}

$lampp_sock = '/var/lib/lampp/var/mysql.sock';
if ( is_readable( $lampp_sock ) ) {
	ini_set( 'mysqli.default_socket', $lampp_sock );
	ini_set( 'pdo_mysql.default_socket', $lampp_sock );
	putenv( 'MYSQL_UNIX_PORT=' . $lampp_sock );
}

define( 'WP_USE_THEMES', false );
require $root . '/wp-load.php';

require_once ABSPATH . 'wp-admin/includes/plugin.php';
$plugin = 'uc-migrate/uc-migrate.php';
if ( ! is_plugin_active( $plugin ) ) {
	$r = activate_plugin( $plugin, '', false, true );
	if ( is_wp_error( $r ) ) {
		fwrite( STDERR, 'Activate failed: ' . $r->get_error_message() . "\n" );
		exit( 1 );
	}
}

$exclude_aio = ! in_array( '--include-aio', $argv, true );
$exporter    = new UC_Migrate_Export();

echo "Starting stepped export (exclude_aio=" . ( $exclude_aio ? 'yes' : 'no' ) . ")…\n";

$start = $exporter->run( array( 'exclude_aio' => $exclude_aio ) );
if ( empty( $start['ok'] ) ) {
	fwrite( STDERR, ( $start['error'] ?? 'Export failed' ) . "\n" );
	exit( 1 );
}

echo "OK " . ( $start['path'] ?? '' ) . "\n";
if ( ! empty( $start['manifest']['file_count'] ) ) {
	echo 'Files: ' . $start['manifest']['file_count'] . "\n";
}
exit( 0 );
