<?php
/**
 * Admin UI — Runs / Compare screens.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Keywords_Admin {

	const SLUG = 'uc-keywords';

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		add_action( 'wp_ajax_uc_keywords_run_start', array( $this, 'ajax_run_start' ) );
		add_action( 'wp_ajax_uc_keywords_run_step', array( $this, 'ajax_run_step' ) );
		add_action( 'wp_ajax_uc_keywords_run_cancel', array( $this, 'ajax_run_cancel' ) );

		add_action( 'admin_post_uc_keywords_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_uc_keywords_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_uc_keywords_rename', array( $this, 'handle_rename' ) );
		add_action( 'admin_post_uc_keywords_compare', array( $this, 'handle_compare' ) );
	}

	public function menu(): void {
		add_menu_page(
			__( 'UC Keywords', 'uc-keywords' ),
			__( 'UC Keywords', 'uc-keywords' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-editor-ul',
			58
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
			'uc-keywords-admin',
			UC_KEYWORDS_URL . 'assets/admin.css',
			array(),
			UC_KEYWORDS_VERSION
		);

		$deps = array();
		// Laziest MD render: CDN marked.js only when viewing a run.
		if ( ! empty( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_enqueue_script(
				'marked',
				'https://cdn.jsdelivr.net/npm/marked@15.0.7/marked.min.js',
				array(),
				'15.0.7',
				true
			);
			$deps[] = 'marked';
		}

		wp_enqueue_script(
			'uc-keywords-admin',
			UC_KEYWORDS_URL . 'assets/admin.js',
			$deps,
			UC_KEYWORDS_VERSION . '.' . filemtime( UC_KEYWORDS_PATH . 'assets/admin.js' ),
			true
		);

		wp_localize_script(
			'uc-keywords-admin',
			'ucKeywords',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'uc_keywords_run' ),
				'i18n'    => array(
					'error'   => __( 'Request failed.', 'uc-keywords' ),
					'start'   => __( 'Starting run…', 'uc-keywords' ),
					'done'    => __( 'Run complete.', 'uc-keywords' ),
					'cancel'  => __( 'Run cancelled.', 'uc-keywords' ),
				),
			)
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access UC Keywords.', 'uc-keywords' ) );
		}

		UC_Keywords_Storage::ensure_dirs();

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'runs'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'runs', 'compare' ), true ) ) {
			$tab = 'runs';
		}

		$view = isset( $_GET['view'] ) ? basename( sanitize_text_field( wp_unslash( $_GET['view'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap uc-keywords-wrap">';
		echo '<h1>' . esc_html__( 'UC Keywords', 'uc-keywords' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'In-browser n-gram keyword runs with metrics and compare. Runs are stored like migrate archives.', 'uc-keywords' ) . '</p>';

		$this->notice();
		$this->tabs( $tab );

		if ( $view ) {
			$this->render_view( $view );
		} elseif ( 'compare' === $tab ) {
			include UC_KEYWORDS_PATH . 'admin/views/compare.php';
		} else {
			include UC_KEYWORDS_PATH . 'admin/views/run.php';
		}

		echo '</div>';
	}

	private function tabs( string $current ): void {
		$tabs = array(
			'runs'    => __( 'Runs', 'uc-keywords' ),
			'compare' => __( 'Compare', 'uc-keywords' ),
		);
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			$url   = admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $slug );
			$class = $current === $slug ? ' nav-tab-active' : '';
			echo '<a class="nav-tab' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
	}

	private function notice(): void {
		if ( empty( $_GET['uc_keywords_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$code = sanitize_key( wp_unslash( $_GET['uc_keywords_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'deleted'  => __( 'Run deleted.', 'uc-keywords' ),
			'renamed'  => __( 'Run renamed.', 'uc-keywords' ),
			'compared' => __( 'Compare report saved to runs.', 'uc-keywords' ),
			'error'    => __( 'Something went wrong.', 'uc-keywords' ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		$class = ( 'error' === $code ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $map[ $code ] ) . '</p></div>';
	}

	private function render_view( string $basename ): void {
		$path = UC_Keywords_Storage::run_path( $basename );
		if ( ! $path ) {
			echo '<p>' . esc_html__( 'Run not found.', 'uc-keywords' ) . '</p>';
			return;
		}
		$md    = (string) file_get_contents( $path );
		$title = UC_Keywords_Storage::run_title( $basename );
		$wide  = str_ends_with( $basename, '-compare.md' ) ? ' uc-keywords-panel-wide' : '';
		echo '<div class="uc-keywords-panel' . esc_attr( $wide ) . '">';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=runs' ) ) . '">' . esc_html__( '← Back to runs', 'uc-keywords' ) . '</a></p>';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		if ( $title !== $basename ) {
			echo '<p class="description"><code>' . esc_html( $basename ) . '</code></p>';
		}
		echo '<div id="uc-keywords-md-out" class="uc-keywords-md"></div>';
		echo '<textarea id="uc-keywords-md-src" class="uc-keywords-md-src" hidden readonly>' . esc_textarea( $md ) . '</textarea>';
		echo '</div>';
	}

	public function ajax_run_start(): void {
		$this->ajax_guard();
		$settings = get_option( 'uc_keywords_settings', array() );
		$default_max = isset( $settings['max_pages'] ) ? (int) $settings['max_pages'] : 50;

		$runner = new UC_Keywords_Runner();
		$result = $runner->start(
			array(
				'source'     => isset( $_POST['source'] ) ? esc_url_raw( wp_unslash( $_POST['source'] ) ) : '',
				'site'       => ! empty( $_POST['site'] ),
				'max_pages'  => isset( $_POST['max_pages'] ) ? (int) $_POST['max_pages'] : $default_max,
				'top'        => isset( $_POST['top'] ) ? (int) $_POST['top'] : 100,
				'ngram_max'  => isset( $_POST['ngram_max'] ) ? (int) $_POST['ngram_max'] : 3,
				'keep_stops' => ! empty( $_POST['keep_stops'] ),
				'paste_text' => isset( $_POST['paste_text'] ) ? wp_unslash( $_POST['paste_text'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			)
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_run_step(): void {
		$this->ajax_guard();
		$runner = new UC_Keywords_Runner();
		$result = $runner->step();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_run_cancel(): void {
		$this->ajax_guard();
		$runner = new UC_Keywords_Runner();
		$runner->cancel();
		wp_send_json_success( array( 'message' => __( 'Cancelled.', 'uc-keywords' ) ) );
	}

	private function ajax_guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'uc-keywords' ) ), 403 );
		}
		check_ajax_referer( 'uc_keywords_run', 'nonce' );
	}

	public function handle_download(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_download' );
		$file = isset( $_POST['run_file'] ) ? sanitize_text_field( wp_unslash( $_POST['run_file'] ) ) : '';
		$path = UC_Keywords_Storage::run_path( $file );
		if ( ! $path ) {
			wp_die( esc_html__( 'File not found.', 'uc-keywords' ) );
		}
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_delete' );
		$file = isset( $_POST['run_file'] ) ? sanitize_text_field( wp_unslash( $_POST['run_file'] ) ) : '';
		$path = UC_Keywords_Storage::run_path( $file );
		if ( $path ) {
			unlink( $path );
			$json = preg_replace( '/\.md$/', '.json', $path );
			if ( $json && is_file( $json ) ) {
				unlink( $json );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=runs&uc_keywords_notice=deleted' ) );
		exit;
	}

	public function handle_rename(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_rename' );
		$file  = isset( $_POST['run_file'] ) ? sanitize_text_field( wp_unslash( $_POST['run_file'] ) ) : '';
		$title = isset( $_POST['run_title'] ) ? sanitize_text_field( wp_unslash( $_POST['run_title'] ) ) : '';
		$result = UC_Keywords_Storage::rename_run( $file, $title );
		$notice = is_wp_error( $result ) ? 'error' : 'renamed';
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=runs&uc_keywords_notice=' . $notice ) );
		exit;
	}

	public function handle_compare(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_compare' );

		$file_a = isset( $_POST['run_a'] ) ? sanitize_text_field( wp_unslash( $_POST['run_a'] ) ) : '';
		$file_b = isset( $_POST['run_b'] ) ? sanitize_text_field( wp_unslash( $_POST['run_b'] ) ) : '';
		$path_a = UC_Keywords_Storage::run_path( $file_a );
		$path_b = UC_Keywords_Storage::run_path( $file_b );
		if ( ! $path_a || ! $path_b ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=compare&uc_keywords_notice=error' ) );
			exit;
		}

		$compare = new UC_Keywords_Compare();
		$a       = $compare->parse_table( (string) file_get_contents( $path_a ) );
		$b       = $compare->parse_table( (string) file_get_contents( $path_b ) );
		if ( is_wp_error( $a ) || is_wp_error( $b ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=compare&uc_keywords_notice=error' ) );
			exit;
		}

		$label_a = UC_Keywords_Storage::run_title( $file_a );
		$label_b = UC_Keywords_Storage::run_title( $file_b );
		$report  = $compare->report( $a, $b, $label_a, $label_b );
		$stamp   = gmdate( 'Ymd-His' );
		$name    = 'uc-keywords-' . $stamp . '-compare.md';
		$title   = sprintf(
			/* translators: 1: run A title, 2: run B title */
			__( 'Compare: %1$s vs %2$s', 'uc-keywords' ),
			$label_a,
			$label_b
		);
		UC_Keywords_Storage::ensure_dirs();
		file_put_contents( trailingslashit( UC_Keywords_Storage::runs_dir() ) . $name, $report );
		file_put_contents(
			trailingslashit( UC_Keywords_Storage::runs_dir() ) . 'uc-keywords-' . $stamp . '-compare.json',
			wp_json_encode(
				array(
					'plugin'  => 'uc-keywords',
					'type'    => 'compare',
					'file'    => $name,
					'title'   => $title,
					'source'  => $label_a . ' vs ' . $label_b,
					'created' => gmdate( 'c' ),
					'metrics' => array(
						'unique_a' => count( array_diff( array_keys( $a ), array_keys( $b ) ) ),
						'unique_b' => count( array_diff( array_keys( $b ), array_keys( $a ) ) ),
						'shared'   => count( array_intersect( array_keys( $a ), array_keys( $b ) ) ),
					),
				),
				JSON_PRETTY_PRINT
			)
		);

		wp_safe_redirect(
			admin_url(
				'admin.php?page=' . self::SLUG . '&tab=runs&view=' . rawurlencode( $name ) . '&uc_keywords_notice=compared'
			)
		);
		exit;
	}
}
