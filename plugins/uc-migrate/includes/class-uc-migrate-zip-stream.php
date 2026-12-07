<?php
/**
 * Append-only ZIP writer (STORE, ZIP64 when the archive needs it).
 *
 * ZipArchive rewrites every existing entry on close(). Packing a multi-gigabyte
 * export by reopening the zip on each AJAX tick is quadratic: a 5GB archive
 * added a few dozen megabytes at a time rewrites hundreds of gigabytes.
 * This writer appends each file once and writes the central directory at the end.
 *
 * Offsets in the returned state are the committed prefix. Call
 * rewind_to_committed() at the start of a tick so a killed request cannot
 * leave a partial chunk or a duplicate central-directory record.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Zip_Stream {

	const CHUNK = 1048576;

	/**
	 * @return array<string,mixed>
	 */
	public static function create( string $zip_path, string $cd_path, bool $force_zip64 = false ): array {
		$zip = fopen( $zip_path, 'wb' );
		if ( ! $zip ) {
			throw new RuntimeException( 'Could not create archive.' );
		}
		fclose( $zip );

		$cd = fopen( $cd_path, 'wb' );
		if ( ! $cd ) {
			throw new RuntimeException( 'Could not create archive index.' );
		}
		fclose( $cd );

		return array(
			'zip_path'     => $zip_path,
			'cd_path'      => $cd_path,
			'zip_offset'   => 0,
			'cd_bytes'     => 0,
			'entry_count'  => 0,
			'need_zip64'   => $force_zip64,
			'force_zip64'  => $force_zip64,
			'current'      => null,
		);
	}

	/**
	 * Drop any bytes written after the last committed offsets.
	 *
	 * @param array<string,mixed> $stream Stream state.
	 */
	public static function rewind_to_committed( array $stream ): void {
		self::trim( (string) $stream['zip_path'], (int) $stream['zip_offset'] );
		self::trim( (string) $stream['cd_path'], (int) ( $stream['cd_bytes'] ?? 0 ) );
	}

	/**
	 * @param array<string,mixed> $stream Stream state.
	 */
	public static function start( array &$stream, string $src, string $name ): void {
		if ( ! empty( $stream['current'] ) ) {
			throw new RuntimeException( 'Archive entry already open.' );
		}
		if ( ! is_file( $src ) || ! is_readable( $src ) ) {
			throw new RuntimeException( 'Could not read ' . $src );
		}

		$size = filesize( $src );
		if ( false === $size ) {
			throw new RuntimeException( 'Could not stat ' . $src );
		}

		$name = str_replace( '\\', '/', $name );
		$name = ltrim( $name, '/' );
		if ( '' === $name || str_contains( $name, "\0" ) || str_contains( $name, '../' ) || strlen( $name ) > 65535 ) {
			throw new RuntimeException( 'Unsafe archive name.' );
		}

		$offset    = (int) $stream['zip_offset'];
		$file_zip64 = ! empty( $stream['force_zip64'] ) || $size >= 0xFFFFFFFF;
		$off_zip64  = ! empty( $stream['force_zip64'] ) || $offset >= 0xFFFFFFFF;
		$mtime      = filemtime( $src );
		list( $dos_time, $dos_date ) = self::dos_datetime( false === $mtime ? time() : (int) $mtime );

		$stream['current'] = array(
			'src'           => $src,
			'name'          => $name,
			'size'          => (int) $size,
			'pos'           => 0,
			'crc'           => 0,
			'local_offset'  => $offset,
			'dos_time'      => $dos_time,
			'dos_date'      => $dos_date,
			'header_written'=> false,
			'file_zip64'    => $file_zip64,
			'offset_zip64'  => $off_zip64,
		);
	}

	/**
	 * Copy up to $max_bytes of the open entry, or finish it.
	 *
	 * @param array<string,mixed> $stream Stream state.
	 * @return int Payload bytes copied (not headers).
	 */
	public static function pump( array &$stream, float $deadline, int $max_bytes ): int {
		if ( empty( $stream['current'] ) || ! is_array( $stream['current'] ) ) {
			return 0;
		}

		$cur      = $stream['current'];
		$written  = 0;
		$out      = fopen( (string) $stream['zip_path'], 'r+b' );
		if ( ! $out ) {
			throw new RuntimeException( 'Could not open archive for append.' );
		}

		try {
			if ( empty( $cur['header_written'] ) ) {
				self::seek( $out, (int) $stream['zip_offset'] );
				$header = self::local_header( $cur );
				self::write_all( $out, $header );
				$stream['zip_offset']   = (int) $stream['zip_offset'] + strlen( $header );
				$cur['header_written']  = true;
				$cur['local_offset']    = (int) $cur['local_offset'];
			} else {
				self::seek( $out, (int) $stream['zip_offset'] );
			}

			$in = fopen( (string) $cur['src'], 'rb' );
			if ( ! $in ) {
				throw new RuntimeException( 'Could not read ' . $cur['src'] );
			}

			try {
				if ( (int) $cur['pos'] > 0 && 0 !== fseek( $in, (int) $cur['pos'] ) ) {
					throw new RuntimeException( 'Could not resume ' . $cur['src'] );
				}

				$target   = (int) $cur['size'];
				$finished = ( (int) $cur['pos'] >= $target );

				while ( ! $finished && $written < $max_bytes && microtime( true ) < $deadline ) {
					$want = (int) min( self::CHUNK, $max_bytes - $written, $target - (int) $cur['pos'] );
					if ( $want < 1 ) {
						break;
					}
					$buf = fread( $in, $want );
					if ( false === $buf ) {
						throw new RuntimeException( 'Could not read ' . $cur['src'] );
					}
					if ( '' === $buf ) {
						$finished = true;
						break;
					}
					self::write_all( $out, $buf );
					$len = strlen( $buf );
					$cur['crc']             = self::crc32_combine( (int) $cur['crc'], self::crc32_block( $buf ), $len );
					$cur['pos']             = (int) $cur['pos'] + $len;
					$stream['zip_offset']   = (int) $stream['zip_offset'] + $len;
					$written               += $len;
					if ( (int) $cur['pos'] >= $target ) {
						$finished = true;
					}
				}
			} finally {
				fclose( $in );
			}

			if ( $finished ) {
				$desc = self::data_descriptor( (int) $cur['crc'], (int) $cur['pos'], ! empty( $cur['file_zip64'] ) );
				self::write_all( $out, $desc );
				$stream['zip_offset'] = (int) $stream['zip_offset'] + strlen( $desc );
				self::append_central( $stream, $cur );
				$stream['current'] = null;
			} else {
				$stream['current'] = $cur;
			}
		} finally {
			fclose( $out );
		}

		return $written;
	}

	/**
	 * Append the central directory and end records. Safe to call again:
	 * bytes past zip_offset (a previous end record) are trimmed first.
	 *
	 * @param array<string,mixed> $stream Stream state.
	 */
	public static function finish( array $stream ): void {
		if ( ! empty( $stream['current'] ) ) {
			throw new RuntimeException( 'Cannot finalize archive while a file is open.' );
		}

		self::rewind_to_committed( $stream );

		$zip = fopen( (string) $stream['zip_path'], 'r+b' );
		if ( ! $zip ) {
			throw new RuntimeException( 'Could not open archive for finalize.' );
		}

		try {
			self::seek( $zip, (int) $stream['zip_offset'] );
			$cd_size = (int) ( $stream['cd_bytes'] ?? 0 );
			$cd      = fopen( (string) $stream['cd_path'], 'rb' );
			if ( ! $cd ) {
				throw new RuntimeException( 'Could not read archive index.' );
			}
			try {
				$left = $cd_size;
				while ( $left > 0 ) {
					$buf = fread( $cd, (int) min( self::CHUNK, $left ) );
					if ( ! is_string( $buf ) || '' === $buf ) {
						throw new RuntimeException( 'Archive index ended early.' );
					}
					self::write_all( $zip, $buf );
					$left -= strlen( $buf );
				}
			} finally {
				fclose( $cd );
			}

			$count = (int) $stream['entry_count'];
			$need  = ! empty( $stream['need_zip64'] )
				|| $count >= 0xFFFF
				|| (int) $stream['zip_offset'] >= 0xFFFFFFFF
				|| $cd_size >= 0xFFFFFFFF;
			self::write_all(
				$zip,
				self::end_records( $count, $cd_size, (int) $stream['zip_offset'], $need )
			);
		} finally {
			fclose( $zip );
		}
	}

	/**
	 * CRC of $suffix (length $len2) combined onto the CRC of the prefix.
	 * Same contract as zlib's crc32_combine: both CRCs are finalized values
	 * (PHP hash('crc32b') / zlib crc32).
	 */
	public static function crc32_combine( int $crc1, int $crc2, int $len2 ): int {
		if ( $len2 <= 0 ) {
			return $crc1 & 0xFFFFFFFF;
		}

		$odd    = array( 0 => 0xedb88320 );
		$row    = 1;
		for ( $n = 1; $n < 32; $n++ ) {
			$odd[ $n ] = $row;
			$row     <<= 1;
		}

		$even = self::gf2_matrix_square( $odd );
		$odd  = self::gf2_matrix_square( $even );
		$crc1 &= 0xFFFFFFFF;

		do {
			$even = self::gf2_matrix_square( $odd );
			if ( 0 !== ( $len2 & 1 ) ) {
				$crc1 = self::gf2_matrix_times( $even, $crc1 );
			}
			$len2 >>= 1;
			if ( 0 === $len2 ) {
				break;
			}

			$odd = self::gf2_matrix_square( $even );
			if ( 0 !== ( $len2 & 1 ) ) {
				$crc1 = self::gf2_matrix_times( $odd, $crc1 );
			}
			$len2 >>= 1;
		} while ( 0 !== $len2 );

		return ( $crc1 ^ ( $crc2 & 0xFFFFFFFF ) ) & 0xFFFFFFFF;
	}

	/**
	 * @param array<int,int> $mat Matrix rows.
	 */
	private static function gf2_matrix_times( array $mat, int $vec ): int {
		$sum = 0;
		$i   = 0;
		$vec &= 0xFFFFFFFF;
		while ( 0 !== $vec ) {
			if ( 0 !== ( $vec & 1 ) ) {
				$sum ^= (int) $mat[ $i ];
			}
			$vec >>= 1;
			++$i;
		}
		return $sum & 0xFFFFFFFF;
	}

	/**
	 * @param array<int,int> $mat Matrix rows.
	 * @return array<int,int>
	 */
	private static function gf2_matrix_square( array $mat ): array {
		$square = array();
		for ( $n = 0; $n < 32; $n++ ) {
			$square[ $n ] = self::gf2_matrix_times( $mat, (int) $mat[ $n ] );
		}
		return $square;
	}

	private static function crc32_block( string $data ): int {
		return hexdec( hash( 'crc32b', $data ) );
	}

	/**
	 * @param array<string,mixed> $cur Open entry.
	 */
	private static function local_header( array $cur ): string {
		$name  = (string) $cur['name'];
		$zip64 = ! empty( $cur['file_zip64'] );
		$extra = '';
		$comp  = 0;
		$size  = 0;
		if ( $zip64 ) {
			$comp  = 0xFFFFFFFF;
			$size  = 0xFFFFFFFF;
			$extra = pack( 'vv', 0x0001, 16 ) . self::le64( 0 ) . self::le64( 0 );
		}

		$hdr  = pack( 'V', 0x04034b50 );
		$hdr .= pack( 'v', $zip64 ? 45 : 20 );
		$hdr .= pack( 'v', 0x0808 );
		$hdr .= pack( 'v', 0 );
		$hdr .= pack( 'v', (int) $cur['dos_time'] );
		$hdr .= pack( 'v', (int) $cur['dos_date'] );
		$hdr .= pack( 'V', 0 );
		$hdr .= pack( 'V', $comp );
		$hdr .= pack( 'V', $size );
		$hdr .= pack( 'v', strlen( $name ) );
		$hdr .= pack( 'v', strlen( $extra ) );
		return $hdr . $name . $extra;
	}

	private static function data_descriptor( int $crc, int $size, bool $zip64 ): string {
		$out  = pack( 'V', 0x08074b50 );
		$out .= pack( 'V', $crc & 0xFFFFFFFF );
		if ( $zip64 ) {
			return $out . self::le64( $size ) . self::le64( $size );
		}
		$out .= pack( 'V', $size & 0xFFFFFFFF );
		$out .= pack( 'V', $size & 0xFFFFFFFF );
		return $out;
	}

	/**
	 * @param array<string,mixed> $stream Stream state.
	 * @param array<string,mixed> $cur    Finished entry.
	 */
	private static function append_central( array &$stream, array $cur ): void {
		$record = self::central_entry( $cur );
		$cd     = fopen( (string) $stream['cd_path'], 'r+b' );
		if ( ! $cd ) {
			throw new RuntimeException( 'Could not open archive index.' );
		}
		try {
			self::seek( $cd, (int) ( $stream['cd_bytes'] ?? 0 ) );
			self::write_all( $cd, $record );
		} finally {
			fclose( $cd );
		}

		$stream['cd_bytes']    = (int) ( $stream['cd_bytes'] ?? 0 ) + strlen( $record );
		$stream['entry_count'] = (int) $stream['entry_count'] + 1;
		if ( ! empty( $cur['file_zip64'] ) || ! empty( $cur['offset_zip64'] ) ) {
			$stream['need_zip64'] = true;
		}
	}

	/**
	 * @param array<string,mixed> $cur Finished entry.
	 */
	private static function central_entry( array $cur ): string {
		$name       = (string) $cur['name'];
		$size       = (int) $cur['pos'];
		$offset     = (int) $cur['local_offset'];
		$size64     = ! empty( $cur['file_zip64'] ) || $size >= 0xFFFFFFFF;
		$off64      = ! empty( $cur['offset_zip64'] ) || $offset >= 0xFFFFFFFF;
		$extra_body = '';
		if ( $size64 ) {
			$extra_body .= self::le64( $size ) . self::le64( $size );
		}
		if ( $off64 ) {
			$extra_body .= self::le64( $offset );
		}
		$extra   = '' === $extra_body ? '' : pack( 'vv', 0x0001, strlen( $extra_body ) ) . $extra_body;
		$version = ( $size64 || $off64 ) ? 45 : 20;

		$hdr  = pack( 'V', 0x02014b50 );
		$hdr .= pack( 'v', ( 3 << 8 ) | $version );
		$hdr .= pack( 'v', $version );
		$hdr .= pack( 'v', 0x0808 );
		$hdr .= pack( 'v', 0 );
		$hdr .= pack( 'v', (int) $cur['dos_time'] );
		$hdr .= pack( 'v', (int) $cur['dos_date'] );
		$hdr .= pack( 'V', ( (int) $cur['crc'] ) & 0xFFFFFFFF );
		$hdr .= pack( 'V', $size64 ? 0xFFFFFFFF : $size );
		$hdr .= pack( 'V', $size64 ? 0xFFFFFFFF : $size );
		$hdr .= pack( 'v', strlen( $name ) );
		$hdr .= pack( 'v', strlen( $extra ) );
		$hdr .= pack( 'v', 0 );
		$hdr .= pack( 'v', 0 );
		$hdr .= pack( 'v', 0 );
		$hdr .= pack( 'V', ( 0100644 & 0xFFFF ) << 16 );
		$hdr .= pack( 'V', $off64 ? 0xFFFFFFFF : $offset );
		return $hdr . $name . $extra;
	}

	private static function end_records( int $count, int $cd_size, int $cd_offset, bool $zip64 ): string {
		$out = '';
		if ( $zip64 ) {
			$out .= pack( 'V', 0x06064b50 );
			$out .= self::le64( 44 );
			$out .= pack( 'v', 45 );
			$out .= pack( 'v', 45 );
			$out .= pack( 'V', 0 );
			$out .= pack( 'V', 0 );
			$out .= self::le64( $count );
			$out .= self::le64( $count );
			$out .= self::le64( $cd_size );
			$out .= self::le64( $cd_offset );

			$locator_offset = $cd_offset + $cd_size;
			$out           .= pack( 'V', 0x07064b50 );
			$out           .= pack( 'V', 0 );
			$out           .= self::le64( $locator_offset );
			$out           .= pack( 'V', 1 );
		}

		$count_field = ( $zip64 && $count >= 0xFFFF ) ? 0xFFFF : $count;
		$size_field  = ( $zip64 && $cd_size >= 0xFFFFFFFF ) ? 0xFFFFFFFF : $cd_size;
		$off_field   = ( $zip64 && $cd_offset >= 0xFFFFFFFF ) ? 0xFFFFFFFF : $cd_offset;

		$out .= pack( 'V', 0x06054b50 );
		$out .= pack( 'v', 0 );
		$out .= pack( 'v', 0 );
		$out .= pack( 'v', $count_field );
		$out .= pack( 'v', $count_field );
		$out .= pack( 'V', $size_field );
		$out .= pack( 'V', $off_field );
		$out .= pack( 'v', 0 );
		return $out;
	}

	/**
	 * @return array{0:int,1:int}
	 */
	private static function dos_datetime( int $unix ): array {
		$d    = getdate( $unix );
		$time = ( ( $d['hours'] & 0x1F ) << 11 ) | ( ( $d['minutes'] & 0x3F ) << 5 ) | ( intdiv( (int) $d['seconds'], 2 ) & 0x1F );
		$date = ( ( ( (int) $d['year'] - 1980 ) & 0x7F ) << 9 ) | ( ( $d['mon'] & 0x0F ) << 5 ) | ( $d['mday'] & 0x1F );
		return array( $time, $date );
	}

	private static function le64( int $n ): string {
		if ( $n < 0 ) {
			throw new RuntimeException( 'Negative archive size.' );
		}
		$lo = $n & 0xFFFFFFFF;
		$hi = ( $n >> 32 ) & 0xFFFFFFFF;
		return pack( 'VV', $lo, $hi );
	}

	/**
	 * @param resource $fh Handle.
	 */
	private static function seek( $fh, int $offset ): void {
		if ( 0 !== fseek( $fh, $offset ) ) {
			throw new RuntimeException( 'Could not seek in archive.' );
		}
	}

	/**
	 * @param resource $fh Handle.
	 */
	private static function write_all( $fh, string $data ): void {
		$len = strlen( $data );
		$off = 0;
		while ( $off < $len ) {
			$n = fwrite( $fh, substr( $data, $off ) );
			if ( false === $n || 0 === $n ) {
				throw new RuntimeException( 'Failed to write archive (disk full?).' );
			}
			$off += $n;
		}
	}

	private static function trim( string $path, int $length ): void {
		clearstatcache( true, $path );
		$size = filesize( $path );
		if ( false === $size ) {
			throw new RuntimeException( 'Missing archive file: ' . $path );
		}
		if ( $size < $length ) {
			throw new RuntimeException( 'Archive is shorter than the saved offset. Cancel and start again.' );
		}
		if ( $size === $length ) {
			return;
		}
		$fh = fopen( $path, 'r+b' );
		if ( ! $fh ) {
			throw new RuntimeException( 'Could not trim archive.' );
		}
		$ok = ftruncate( $fh, $length );
		fclose( $fh );
		if ( ! $ok ) {
			throw new RuntimeException( 'Could not trim partial archive write.' );
		}
	}
}
