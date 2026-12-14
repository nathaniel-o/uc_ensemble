<?php
/**
 * Recreate missing WordPress intermediate files at the names already stored
 * in attachment metadata. Does not change post content, attachment IDs, or
 * existing size records.
 *
 * Usage:
 *   php rebuild-default-srcset.php           # dry run
 *   php rebuild-default-srcset.php --write   # create missing files
 *
 * @package drinks-plugin
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 1 );
}

$write = in_array( '--write', $argv, true );

$wp_load = dirname( __DIR__, 4 ) . '/wp-load.php';
if ( ! is_file( $wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found at $wp_load\n" );
	exit( 1 );
}

require $wp_load;

if ( ! function_exists( 'wp_get_image_editor' ) ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
}

wp_raise_memory_limit( 'image' );
set_time_limit( 0 );

$registered = wp_get_registered_image_subsizes();

$ids = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'post_status'    => 'inherit',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);

$counts = array(
	'attachments'    => 0,
	'present'        => 0,
	'missing'        => 0,
	'wrote'          => 0,
	'too_small'      => 0,
	'no_original'    => 0,
	'empty_sizes'    => 0,
	'empty_added'    => 0,
	'errors'         => 0,
);

$samples = array(
	'missing'     => array(),
	'too_small'   => array(),
	'empty_sizes' => array(),
	'errors'      => array(),
);

/**
 * @param array  $samples
 * @param string $bucket
 * @param string $line
 */
function uc_srcset_sample( array &$samples, $bucket, $line ) {
	if ( count( $samples[ $bucket ] ) < 8 ) {
		$samples[ $bucket ][] = $line;
	}
}

/**
 * @param string $original
 * @param int    $width
 * @param int    $height
 * @param bool   $crop
 * @param string $dest
 * @return true|WP_Error
 */
function uc_srcset_write_size( $original, $width, $height, $crop, $dest ) {
	$editor = wp_get_image_editor( $original );
	if ( is_wp_error( $editor ) ) {
		return $editor;
	}

	$resized = $editor->resize( $width, $height, $crop );
	if ( is_wp_error( $resized ) ) {
		return $resized;
	}

	$saved = $editor->save( $dest );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	chmod( $dest, 0664 );
	return true;
}

foreach ( $ids as $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	$meta          = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) || empty( $meta['file'] ) ) {
		continue;
	}

	++$counts['attachments'];

	$original = get_attached_file( $attachment_id );
	if ( ! $original || ! is_file( $original ) ) {
		++$counts['no_original'];
		uc_srcset_sample( $samples, 'errors', "no original #$attachment_id" );
		continue;
	}

	$orig_w = (int) ( $meta['width'] ?? 0 );
	$orig_h = (int) ( $meta['height'] ?? 0 );
	if ( $orig_w < 1 || $orig_h < 1 ) {
		$size = wp_getimagesize( $original );
		if ( is_array( $size ) ) {
			$orig_w = (int) $size[0];
			$orig_h = (int) $size[1];
		}
	}

	$dir   = dirname( $original );
	$sizes = ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) ? $meta['sizes'] : array();

	if ( array() === $sizes ) {
		++$counts['empty_sizes'];
		uc_srcset_sample( $samples, 'empty_sizes', basename( $original ) . " #$attachment_id" );

		if ( ! $write ) {
			continue;
		}

		$added = array();
		foreach ( $registered as $size_name => $size_data ) {
			$dims = image_resize_dimensions(
				$orig_w,
				$orig_h,
				(int) $size_data['width'],
				(int) $size_data['height'],
				$size_data['crop']
			);
			if ( ! $dims ) {
				++$counts['too_small'];
				continue;
			}

			$dst_w = (int) $dims[4];
			$dst_h = (int) $dims[5];
			$ext   = pathinfo( $original, PATHINFO_EXTENSION );
			$base  = wp_basename( $original, '.' . $ext );
			$file  = $base . '-' . $dst_w . 'x' . $dst_h . '.' . $ext;
			$dest  = $dir . '/' . $file;

			if ( ! is_file( $dest ) ) {
				$result = uc_srcset_write_size( $original, (int) $size_data['width'], (int) $size_data['height'], $size_data['crop'], $dest );
				if ( is_wp_error( $result ) || ! is_file( $dest ) ) {
					++$counts['errors'];
					uc_srcset_sample( $samples, 'errors', "empty $file #$attachment_id " . ( is_wp_error( $result ) ? $result->get_error_message() : 'not written' ) );
					continue;
				}
				++$counts['wrote'];
			} else {
				++$counts['present'];
			}

			$added[ $size_name ] = array(
				'file'      => $file,
				'width'     => $dst_w,
				'height'    => $dst_h,
				'mime-type' => get_post_mime_type( $attachment_id ) ?: 'image/jpeg',
			);
		}

		if ( $added ) {
			$meta['sizes'] = $added;
			wp_update_attachment_metadata( $attachment_id, $meta );
			$counts['empty_added'] += count( $added );
		}
		continue;
	}

	foreach ( $sizes as $size_name => $info ) {
		if ( empty( $info['file'] ) ) {
			continue;
		}

		$dest = $dir . '/' . $info['file'];
		if ( is_file( $dest ) ) {
			++$counts['present'];
			continue;
		}

		$target_w = (int) ( $info['width'] ?? 0 );
		$target_h = (int) ( $info['height'] ?? 0 );
		if ( $target_w < 1 || $target_h < 1 ) {
			++$counts['errors'];
			uc_srcset_sample( $samples, 'errors', "bad dimensions {$info['file']} #$attachment_id" );
			continue;
		}

		if ( $orig_w < $target_w || $orig_h < $target_h ) {
			++$counts['too_small'];
			uc_srcset_sample( $samples, 'too_small', $info['file'] . " from {$orig_w}x{$orig_h}" );
			continue;
		}

		++$counts['missing'];
		uc_srcset_sample( $samples, 'missing', $info['file'] );

		if ( ! $write ) {
			continue;
		}

		$crop   = isset( $registered[ $size_name ]['crop'] ) ? $registered[ $size_name ]['crop'] : false;
		$result = uc_srcset_write_size( $original, $target_w, $target_h, $crop, $dest );
		if ( is_wp_error( $result ) || ! is_file( $dest ) ) {
			++$counts['errors'];
			uc_srcset_sample( $samples, 'errors', $info['file'] . ' #' . $attachment_id . ' ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'not written' ) );
			continue;
		}

		++$counts['wrote'];
		if ( 0 === $counts['wrote'] % 100 ) {
			echo "wrote={$counts['wrote']}\n";
		}
	}
}

echo ( $write ? "WRITE\n" : "DRY-RUN\n" );
foreach ( $counts as $key => $value ) {
	echo "$key=$value\n";
}
echo "registered=" . implode( ',', array_keys( $registered ) ) . "\n";
foreach ( $samples as $bucket => $lines ) {
	if ( ! $lines ) {
		continue;
	}
	echo "sample $bucket:\n";
	foreach ( $lines as $line ) {
		echo "  $line\n";
	}
}
