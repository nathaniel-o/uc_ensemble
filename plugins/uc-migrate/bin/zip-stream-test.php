<?php
/**
 * Pack and extract a STORE zip the way export ticks do.
 *
 * Usage: php wp-content/plugins/uc-migrate/bin/zip-stream-test.php
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/class-uc-migrate-zip-stream.php';

$failed = 0;

/**
 * @param mixed $cond Condition.
 */
function check( $cond, string $label ): void {
	global $failed;
	if ( $cond ) {
		echo "OK {$label}\n";
		return;
	}
	echo "FAIL {$label}\n";
	++$failed;
}

$whole = hexdec( hash( 'crc32b', '123456789' ) );
$split = UC_Migrate_Zip_Stream::crc32_combine(
	hexdec( hash( 'crc32b', '12345' ) ),
	hexdec( hash( 'crc32b', '6789' ) ),
	4
);
check( $split === $whole, 'crc32_combine matches crc32b' );
check( 0xCBF43926 === $whole, 'crc32b known vector' );

$prefix = hexdec( hash( 'crc32b', 'aaa' ) );
$suffix = hexdec( hash( 'crc32b', 'bbb' ) );
check(
	UC_Migrate_Zip_Stream::crc32_combine( $prefix, $suffix, 3 ) === hexdec( hash( 'crc32b', 'aaabbb' ) ),
	'crc32_combine binary lengths'
);
check(
	UC_Migrate_Zip_Stream::crc32_combine( $whole, 0, 0 ) === $whole,
	'crc32_combine zero length is identity'
);

$dir = sys_get_temp_dir() . '/ucm-zip-stream-' . getmypid();
mkdir( $dir, 0777, true );
$src_dir = $dir . '/src';
mkdir( $src_dir );

$payload = random_bytes( 250000 );
// Data-descriptor signature sits in the payload. Readers must use the central directory.
$payload .= pack( 'V', 0x08074b50 );
$payload .= random_bytes( 100000 );
file_put_contents( $src_dir . '/blob.bin', $payload );
file_put_contents( $src_dir . '/empty.txt', '' );
file_put_contents( $src_dir . '/hello.txt', '123456789' );
file_put_contents( $src_dir . '/café.txt', 'unicode-name' );

$files = array(
	array(
		'src'  => $src_dir . '/hello.txt',
		'name' => 'database.sql',
	),
	array(
		'src'  => $src_dir . '/blob.bin',
		'name' => 'wp-content/uploads/blob.bin',
	),
	array(
		'src'  => $src_dir . '/empty.txt',
		'name' => 'wp-content/uploads/empty.txt',
	),
	array(
		'src'  => $src_dir . '/café.txt',
		'name' => 'wp-content/uploads/café.txt',
	),
);

$zip_path = $dir . '/out.zip';
$cd_path  = $dir . '/central.dir';
$stream   = UC_Migrate_Zip_Stream::create( $zip_path, $cd_path );
$index    = 0;
$guard    = 0;
while ( $index < count( $files ) || ! empty( $stream['current'] ) ) {
	++$guard;
	if ( $guard > 100000 ) {
		fwrite( STDERR, "tick guard\n" );
		exit( 1 );
	}
	$saved  = unserialize( serialize( $stream ) );
	$stream = $saved;
	UC_Migrate_Zip_Stream::rewind_to_committed( $stream );
	if ( empty( $stream['current'] ) ) {
		UC_Migrate_Zip_Stream::start( $stream, $files[ $index ]['src'], $files[ $index ]['name'] );
		++$index;
	}
	UC_Migrate_Zip_Stream::pump( $stream, microtime( true ) + 2, 4096 );
}
UC_Migrate_Zip_Stream::rewind_to_committed( $stream );
UC_Migrate_Zip_Stream::finish( $stream );

$zip = new ZipArchive();
check( true === $zip->open( $zip_path ), 'zip opens' );
check( 4 === $zip->numFiles, 'four entries' );

$expect = array(
	'database.sql'                 => '123456789',
	'wp-content/uploads/blob.bin'  => $payload,
	'wp-content/uploads/empty.txt' => '',
	'wp-content/uploads/café.txt'  => 'unicode-name',
);
foreach ( $expect as $name => $body ) {
	$got = $zip->getFromName( $name );
	check( $got === $body, 'extract ' . $name );
	$stat = $zip->statName( $name );
	$crc  = is_array( $stat ) ? sprintf( '%08x', $stat['crc'] & 0xFFFFFFFF ) : '';
	check( $crc === hash( 'crc32b', $body ), 'crc ' . $name );
	check( is_array( $stat ) && 0 === (int) $stat['comp_method'], 'store ' . $name );
}
$zip->close();

$extract = $dir . '/extract';
mkdir( $extract );
$zip = new ZipArchive();
$zip->open( $zip_path );
check( true === $zip->extractTo( $extract ), 'extractTo' );
$zip->close();
check(
	file_get_contents( $extract . '/wp-content/uploads/blob.bin' ) === $payload,
	'extractTo blob bytes'
);

// ZIP64 framing on a small archive (same headers a >4GB archive uses).
$zip64_path = $dir . '/zip64.zip';
$zip64_cd   = $dir . '/zip64.cd';
$stream64   = UC_Migrate_Zip_Stream::create( $zip64_path, $zip64_cd, true );
UC_Migrate_Zip_Stream::start( $stream64, $src_dir . '/hello.txt', 'database.sql' );
UC_Migrate_Zip_Stream::pump( $stream64, microtime( true ) + 5, 1000000 );
check( empty( $stream64['current'] ), 'zip64 entry closed' );
UC_Migrate_Zip_Stream::finish( $stream64 );
$zip = new ZipArchive();
check( true === $zip->open( $zip64_path ), 'zip64 opens' );
check( '123456789' === $zip->getFromName( 'database.sql' ), 'zip64 extract' );
$zip->close();

// Entry count above the 16-bit EOCD field.
$many_path = $dir . '/many.zip';
$many_cd   = $dir . '/many.cd';
$many      = UC_Migrate_Zip_Stream::create( $many_path, $many_cd );
$empty     = $src_dir . '/empty.txt';
$total     = 65540;
for ( $i = 0; $i < $total; $i++ ) {
	UC_Migrate_Zip_Stream::start( $many, $empty, 'f' . $i . '.txt' );
	UC_Migrate_Zip_Stream::pump( $many, microtime( true ) + 5, 10 );
}
UC_Migrate_Zip_Stream::finish( $many );
$zip = new ZipArchive();
check( true === $zip->open( $many_path ), 'zip64 count opens' );
check( $total === $zip->numFiles, 'zip64 entry count ' . $zip->numFiles );
check( '' === $zip->getFromName( 'f0.txt' ), 'first empty entry' );
check( '' === $zip->getFromName( 'f65539.txt' ), 'last empty entry' );
$zip->close();

if ( $failed > 0 ) {
	fwrite( STDERR, "Failures: {$failed}\nLeft {$dir}\n" );
	exit( 1 );
}

$it = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::CHILD_FIRST
);
foreach ( $it as $item ) {
	if ( $item->isDir() ) {
		rmdir( $item->getPathname() );
	} else {
		unlink( $item->getPathname() );
	}
}
rmdir( $dir );

echo "ALL ZIP STREAM CHECKS PASSED\n";
exit( 0 );
