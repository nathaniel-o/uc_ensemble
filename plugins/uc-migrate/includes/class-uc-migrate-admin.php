<?php
/**
 * Admin UI — Export / Import screens (manage_options).
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Admin {

	const SLUG = 'uc-migrate';

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_uc_migrate_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_uc_migrate_import_path', array( $this, 'handle_import_path' ) );
		add_action( 'admin_post_uc_migrate_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_uc_migrate_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_uc_migrate_import_uploaded', array( $this, 'handle_import_uploaded' ) );
	}

	public function menu(): void {
		add_menu_page(
			__( 'UC Migrate', 'uc-migrate' ),
			__( 'UC Migrate', 'uc-migrate' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-migrate',
			59
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public function assets( $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'uc-migrate-admin',
			UC_MIGRATE_URL . 'assets/admin.css',
			array(),
			UC_MIGRATE_VERSION
		);

		wp_enqueue_script(
			'uc-migrate-admin',
			UC_MIGRATE_URL . 'assets/admin.js',
			array(),
			UC_MIGRATE_VERSION,
			true
		);

		wp_localize_script(
			'uc-migrate-admin',
			'ucMigrate',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'uc_migrate_chunk' ),
				'chunkSize' => UC_MIGRATE_CHUNK_SIZE,
				'importUrl' => admin_url( 'admin-post.php' ),
				'i18n'      => array(
					'uploading' => __( 'Uploading…', 'uc-migrate' ),
					'done'      => __( 'Upload complete. Starting import…', 'uc-migrate' ),
					'error'     => __( 'Upload failed.', 'uc-migrate' ),
				),
			)
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access UC Migrate.', 'uc-migrate' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'export'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'export', 'import' ), true ) ) {
			$tab = 'export';
		}

		echo '<div class="wrap uc-migrate-wrap">';
		echo '<h1>' . esc_html__( 'UC Site Migrate', 'uc-migrate' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Study tool: export database + wp-content to a .zip, then import on another install with URL rewrite.', 'uc-migrate' ) . '</p>';

		$this->notice();
		$this->tabs( $tab );

		if ( 'import' === $tab ) {
			include UC_MIGRATE_PATH . 'admin/views/import.php';
		} else {
			include UC_MIGRATE_PATH . 'admin/views/export.php';
		}

		echo '</div>';
	}

	private function tabs( string $current ): void {
		$tabs = array(
			'export' => __( 'Export', 'uc-migrate' ),
			'import' => __( 'Import', 'uc-migrate' ),
		);
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			$url   = admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $slug );
			$class = $current === $slug ? 'nav-tab nav-tab-active' : 'nav-tab';
			printf(
				'<a href="%s" class="%s">%s</a>',
				esc_url( $url ),
				esc_attr( $class ),
				esc_html( $label )
			);
		}
		echo '</h2>';
	}

	private function notice(): void {
		$key  = 'uc_migrate_notice_' . get_current_user_id();
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			delete_transient( $key );
			$type  = isset( $data['type'] ) ? (string) $data['type'] : 'success';
			$msg   = isset( $data['msg'] ) ? (string) $data['msg'] : '';
			$class = 'success' === $type ? 'notice-success' : 'notice-error';
			if ( '' !== $msg ) {
				printf(
					'<div class="notice %s is-dismissible"><p>%s</p></div>',
					esc_attr( $class ),
					esc_html( $msg )
				);
			}
			if ( ! empty( $data['steps'] ) && is_array( $data['steps'] ) ) {
				echo '<div class="notice notice-info"><ul style="list-style:disc;margin-left:1.25em">';
				foreach ( $data['steps'] as $step ) {
					echo '<li>' . esc_html( (string) $step ) . '</li>';
				}
				echo '</ul></div>';
			}
			return;
		}

		if ( empty( $_GET['ucm_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$type  = isset( $_GET['ucm_type'] ) ? sanitize_key( wp_unslash( $_GET['ucm_type'] ) ) : 'success'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg   = sanitize_text_field( wp_unslash( (string) $_GET['ucm_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$class = 'success' === $type ? 'notice-success' : 'notice-error';
		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr( $class ),
			esc_html( $msg )
		);
	}

	public function handle_export(): void {
		$this->guard_post( 'uc_migrate_export' );

		$exporter = new UC_Migrate_Export();
		$result   = $exporter->run(
			array(
				'exclude_aio' => ! empty( $_POST['exclude_aio'] ),
			)
		);

		if ( empty( $result['ok'] ) ) {
			$this->redirect(
				'export',
				$result['error'] ?? __( 'Export failed.', 'uc-migrate' ),
				'error'
			);
		}

		$name = basename( (string) $result['path'] );
		$this->redirect(
			'export',
			sprintf(
				/* translators: %s: zip filename */
				__( 'Export ready: %s', 'uc-migrate' ),
				$name
			),
			'success'
		);
	}

	public function handle_import_path(): void {
		$this->guard_post( 'uc_migrate_import_path' );

		$zip_name = isset( $_POST['zip_file'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['zip_file'] ) ) : '';
		$zip_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $zip_name;
		$this->run_import_and_redirect( $zip_path );
	}

	public function handle_import_uploaded(): void {
		$this->guard_post( 'uc_migrate_import_uploaded' );

		$zip_name = isset( $_POST['uploaded_file'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['uploaded_file'] ) ) : '';
		$zip_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $zip_name;
		$this->run_import_and_redirect( $zip_path );
	}

	private function run_import_and_redirect( string $zip_path ): void {
		$old_raw = isset( $_POST['old_urls'] ) ? wp_unslash( (string) $_POST['old_urls'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$old_urls = array_filter(
			array_map(
				'trim',
				preg_split( '/[\r\n]+/', $old_raw ) ?: array()
			)
		);
		$new_url = isset( $_POST['new_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['new_url'] ) ) : home_url();
		$swap    = ! empty( $_POST['swap_files'] );

		$importer = new UC_Migrate_Import();
		$result   = $importer->run(
			$zip_path,
			array(
				'old_urls'   => $old_urls,
				'new_url'    => $new_url,
				'swap_files' => $swap,
			)
		);

		if ( empty( $result['ok'] ) ) {
			$this->redirect(
				'import',
				$result['error'] ?? __( 'Import failed.', 'uc-migrate' ),
				'error'
			);
		}

		$steps = isset( $result['steps'] ) ? $result['steps'] : array();
		set_transient(
			'uc_migrate_notice_' . get_current_user_id(),
			array(
				'type'  => 'success',
				'msg'   => __( 'Import completed.', 'uc-migrate' ),
				'steps' => $steps,
			),
			120
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=import' ) );
		exit;
	}

	public function handle_download(): void {
		$this->guard_post( 'uc_migrate_download' );

		$name = isset( $_POST['zip_file'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['zip_file'] ) ) : '';
		$path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $name;
		if ( ! is_readable( $path ) || ! str_ends_with( strtolower( $name ), '.zip' ) ) {
			wp_die( esc_html__( 'File not found.', 'uc-migrate' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	public function handle_delete(): void {
		$this->guard_post( 'uc_migrate_delete' );

		$name = isset( $_POST['zip_file'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['zip_file'] ) ) : '';
		$path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $name;
		if ( is_readable( $path ) && str_ends_with( strtolower( $name ), '.zip' ) ) {
			unlink( $path );
		}
		$this->redirect( 'export', __( 'Archive deleted.', 'uc-migrate' ), 'success' );
	}

	private function guard_post( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-migrate' ) );
		}
		check_admin_referer( $action );
	}

	private function redirect( string $tab, string $message, string $type ): void {
		set_transient(
			'uc_migrate_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'msg'  => $message,
			),
			120
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab ) );
		exit;
	}
}
