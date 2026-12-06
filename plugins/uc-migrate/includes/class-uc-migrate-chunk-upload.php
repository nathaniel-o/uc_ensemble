<?php
/**
 * Chunked AJAX upload to assemble large zip archives on disk.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Chunk_Upload {

	public function hooks(): void {
		add_action( 'wp_ajax_uc_migrate_chunk_upload', array( $this, 'handle_chunk' ) );
		add_action( 'wp_ajax_uc_migrate_chunk_status', array( $this, 'handle_status' ) );
	}

	/**
	 * Receive one chunk and append to a temp file. On last chunk, move to exports/.
	 */
	public function handle_chunk(): void {
		$this->authorize();

		$upload_id = isset( $_POST['upload_id'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['upload_id'] ) ) : '';
		$index     = isset( $_POST['chunk_index'] ) ? (int) $_POST['chunk_index'] : -1;
		$total     = isset( $_POST['chunk_total'] ) ? (int) $_POST['chunk_total'] : 0;
		$filename  = isset( $_POST['filename'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['filename'] ) ) : 'upload.zip';

		if ( '' === $upload_id || $index < 0 || $total < 1 ) {
			wp_send_json_error( array( 'message' => 'Invalid chunk parameters.' ), 400 );
		}

		if ( empty( $_FILES['chunk'] ) || ! isset( $_FILES['chunk']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => 'Missing chunk file.' ), 400 );
		}

		$tmp = (string) $_FILES['chunk']['tmp_name'];
		if ( ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => 'Invalid upload.' ), 400 );
		}

		UC_Migrate_Storage::ensure_dirs();
		$part_path = trailingslashit( UC_Migrate_Storage::chunks_dir() ) . $upload_id . '.part';

		if ( 0 === $index && file_exists( $part_path ) ) {
			unlink( $part_path );
		}

		$in  = fopen( $tmp, 'rb' );
		$out = fopen( $part_path, 'ab' );
		if ( ! $in || ! $out ) {
			wp_send_json_error( array( 'message' => 'Could not open chunk streams.' ), 500 );
		}
		stream_copy_to_stream( $in, $out );
		fclose( $in );
		fclose( $out );

		$done = ( $index + 1 ) >= $total;
		$path = null;
		$name = null;

		if ( $done ) {
			if ( ! str_ends_with( strtolower( $filename ), '.zip' ) ) {
				$filename .= '.zip';
			}
			$safe = 'upload-' . gmdate( 'Ymd-His' ) . '-' . preg_replace( '/[^a-zA-Z0-9._-]/', '_', $filename );
			$dest = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $safe;
			if ( ! rename( $part_path, $dest ) ) {
				wp_send_json_error( array( 'message' => 'Could not finalize uploaded zip.' ), 500 );
			}
			$path = $dest;
			$name = $safe;
		}

		wp_send_json_success(
			array(
				'upload_id'   => $upload_id,
				'chunk_index' => $index,
				'chunk_total' => $total,
				'done'        => $done,
				'path'        => $path,
				'filename'    => $name,
				'size'        => $path ? filesize( $path ) : ( file_exists( $part_path ) ? filesize( $part_path ) : 0 ),
			)
		);
	}

	/**
	 * Optional status probe.
	 */
	public function handle_status(): void {
		$this->authorize();
		$upload_id = isset( $_POST['upload_id'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['upload_id'] ) ) : '';
		$part_path = trailingslashit( UC_Migrate_Storage::chunks_dir() ) . $upload_id . '.part';
		wp_send_json_success(
			array(
				'exists' => file_exists( $part_path ),
				'size'   => file_exists( $part_path ) ? filesize( $part_path ) : 0,
			)
		);
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden.' ), 403 );
		}
		check_ajax_referer( 'uc_migrate_chunk', 'nonce' );
	}
}
