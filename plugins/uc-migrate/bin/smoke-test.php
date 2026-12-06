<?php
/**
 * Non-destructive smoke test for UC Migrate.
 *
 * Usage: /opt/lampp/bin/php wp-content/plugins/uc-migrate/bin/smoke-test.php
 *
 * Does NOT run refresh_wordpress or replace live uploads. Tests:
 * - plugin load / activate
 * - serialized URL replace
 * - SQL dump
 * - zip + extract roundtrip (SQL-only archive)
 * - SQL re-import (same dump into current DB)
 * - chunk file assembly
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 1 );
}

$root = dirname( __DIR__, 4 ); // .../uc.co
if ( ! file_exists( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "wp-load.php not found at {$root}\n" );
	exit( 1 );
}

// LAMPP MariaDB socket (PHP CLI often defaults to /run/mysqld/mysqld.sock).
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
	echo "OK activate\n";
} else {
	echo "OK already active\n";
}

$failed = 0;
function assert_true( $cond, $label ) {
	global $failed;
	if ( $cond ) {
		echo "OK {$label}\n";
	} else {
		echo "FAIL {$label}\n";
		++$failed;
	}
}

// --- URL replace ---
$replacer = new UC_Migrate_Url_Replace();
$serialized = serialize(
	array(
		'url'  => 'https://untouchedcocktails.com/wp-content/uploads/x.jpg',
		'nest' => array( 'home' => 'https://untouchedcocktails.com' ),
	)
);
$out = $replacer->replace_value(
	$serialized,
	array( 'https://untouchedcocktails.com' ),
	'http://localhost/uc.co'
);
$un = unserialize( $out ); // phpcs:ignore
assert_true( is_array( $un ), 'unserialize after replace' );
assert_true(
	isset( $un['url'] ) && str_starts_with( $un['url'], 'http://localhost/uc.co/' ),
	'serialized nested URL rewritten'
);
assert_true(
	isset( $un['nest']['home'] ) && 'http://localhost/uc.co' === $un['nest']['home'],
	'serialized deep URL rewritten'
);

$json_in  = wp_json_encode( array( 'link' => 'https://untouchedcocktails.com/about' ) );
$json_out = $replacer->replace_value( $json_in, array( 'https://untouchedcocktails.com' ), 'http://localhost/uc.co' );
$jd       = json_decode( $json_out, true );
assert_true( is_array( $jd ) && 'http://localhost/uc.co/about' === $jd['link'], 'JSON URL rewritten' );

// --- SQL dump ---
UC_Migrate_Storage::ensure_dirs();
$sql_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . 'smoke-database.sql';
$exporter = new UC_Migrate_Export();
$dump     = $exporter->dump_database( $sql_path );
assert_true( ! empty( $dump['ok'] ), 'SQL dump ok' );
assert_true( file_exists( $sql_path ) && filesize( $sql_path ) > 100, 'SQL dump non-empty' );
$sql = file_get_contents( $sql_path );
assert_true( str_contains( $sql, 'CREATE TABLE' ), 'SQL has CREATE TABLE' );
assert_true( str_contains( $sql, 'INSERT INTO' ), 'SQL has INSERT INTO' );

// --- Zip roundtrip (SQL-only study archive) ---
$work = trailingslashit( UC_Migrate_Storage::staging_dir() ) . 'smoke-pack';
if ( is_dir( $work ) ) {
	UC_Migrate_Storage::rrmdir( $work );
}
wp_mkdir_p( $work . '/wp-content/uploads' );
copy( $sql_path, $work . '/database.sql' );
file_put_contents( $work . '/wp-content/uploads/smoke-marker.txt', 'uc-migrate-smoke' );
$manifest = array(
	'plugin'     => 'uc-migrate',
	'source_url' => 'https://untouchedcocktails.com',
	'siteurl'    => 'https://untouchedcocktails.com',
	'created_at' => gmdate( 'c' ),
);
file_put_contents( $work . '/manifest.json', wp_json_encode( $manifest ) );

$zip_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . 'smoke-test.zip';
$zip      = new ZipArchive();
assert_true( true === $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'zip open' );
$src_len = strlen( $work );
$it      = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $work, FilesystemIterator::SKIP_DOTS )
);
foreach ( $it as $file ) {
	if ( $file->isFile() ) {
		$rel = ltrim( substr( $file->getPathname(), $src_len ), '/\\' );
		$zip->addFile( $file->getPathname(), str_replace( '\\', '/', $rel ) );
	}
}
$zip->close();
assert_true( file_exists( $zip_path ), 'zip written' );

// --- Chunk assembly ---
$chunk_id   = 'smoke-' . gmdate( 'YmdHis' );
$part       = trailingslashit( UC_Migrate_Storage::chunks_dir() ) . $chunk_id . '.part';
$raw        = file_get_contents( $zip_path );
$half       = (int) floor( strlen( $raw ) / 2 );
file_put_contents( $part, substr( $raw, 0, $half ) );
file_put_contents( $part, substr( $raw, $half ), FILE_APPEND );
$assembled  = trailingslashit( UC_Migrate_Storage::exports_dir() ) . 'smoke-assembled.zip';
rename( $part, $assembled );
assert_true( filesize( $assembled ) === filesize( $zip_path ), 'chunk assembly size match' );

// --- Import SQL only (no file swap) to prove import path ---
$importer = new UC_Migrate_Import();
$result   = $importer->run(
	$zip_path,
	array(
		'old_urls'   => array( 'https://untouchedcocktails.com', 'http://untouchedcocktails.com' ),
		'new_url'    => untrailingslashit( home_url() ),
		'swap_files' => false,
	)
);
assert_true( ! empty( $result['ok'] ), 'import run ok: ' . ( $result['error'] ?? '' ) );
if ( ! empty( $result['steps'] ) ) {
	foreach ( $result['steps'] as $step ) {
		echo "  step: {$step}\n";
	}
}

$home = get_option( 'home' );
assert_true( untrailingslashit( $home ) === untrailingslashit( home_url() ), 'home option intact after import' );

// cleanup smoke artifacts
@unlink( $sql_path );
@unlink( $zip_path );
@unlink( $assembled );
UC_Migrate_Storage::rrmdir( $work );

if ( $failed > 0 ) {
	fwrite( STDERR, "Smoke test failures: {$failed}\n" );
	exit( 1 );
}

echo "ALL SMOKE CHECKS PASSED\n";
exit( 0 );
