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
		add_action( 'wp_ajax_uc_keywords_spell_start', array( $this, 'ajax_spell_start' ) );
		add_action( 'wp_ajax_uc_keywords_spell_step', array( $this, 'ajax_spell_step' ) );
		add_action( 'wp_ajax_uc_keywords_spell_cancel', array( $this, 'ajax_spell_cancel' ) );
		add_action( 'wp_ajax_uc_keywords_volume', array( $this, 'ajax_volume' ) );

		add_action( 'admin_post_uc_keywords_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_uc_keywords_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_uc_keywords_rename', array( $this, 'handle_rename' ) );
		add_action( 'admin_post_uc_keywords_compare', array( $this, 'handle_compare' ) );
		add_action( 'admin_post_uc_keywords_canvas_upload', array( $this, 'handle_canvas_upload' ) );
		add_action( 'admin_post_uc_keywords_canvas_download', array( $this, 'handle_canvas_download' ) );
		add_action( 'admin_post_uc_keywords_canvas_delete', array( $this, 'handle_canvas_delete' ) );
		add_action( 'admin_post_uc_keywords_canvas_from_runs', array( $this, 'handle_canvas_from_runs' ) );

		add_filter( 'script_loader_tag', array( $this, 'module_script' ), 10, 2 );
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
					'timeout' => __( 'The server took too long to answer. Try again, or crawl fewer pages.', 'uc-keywords' ),
					'spellStart' => __( 'Starting spellcheck…', 'uc-keywords' ),
					'spellDone'  => __( 'Spellcheck complete.', 'uc-keywords' ),
					'spellCancel'=> __( 'Spellcheck cancelled.', 'uc-keywords' ),
					'volumeStart' => __( 'Estimating last month…', 'uc-keywords' ),
					'volumeDone'  => __( 'Estimate complete.', 'uc-keywords' ),
				),
			)
		);

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'runs'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'canvas' === $tab && UC_Keywords_Storage::user_canvas( get_current_user_id() ) ) {
			wp_enqueue_script(
				'uc-keywords-canvas',
				UC_KEYWORDS_URL . 'assets/canvas.js',
				array(),
				UC_KEYWORDS_VERSION . '.' . filemtime( UC_KEYWORDS_PATH . 'assets/canvas.js' ),
				true
			);
		}
	}

	/**
	 * The canvas boot script imports the vendored viewer as an ES module.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 */
	public function module_script( string $tag, string $handle ): string {
		if ( 'uc-keywords-canvas' !== $handle || str_contains( $tag, 'type=' ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script type="module" ', $tag );
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access UC Keywords.', 'uc-keywords' ) );
		}

		UC_Keywords_Storage::ensure_dirs();

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'runs'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'runs', 'compare', 'canvas', 'spellcheck', 'volume' ), true ) ) {
			$tab = 'runs';
		}

		$view = isset( $_GET['view'] ) ? basename( sanitize_text_field( wp_unslash( $_GET['view'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap uc-keywords-wrap">';
		echo '<h1>' . esc_html__( 'UC Keywords', 'uc-keywords' ) . '</h1>';
		echo '<p class="uc-keywords-ga"><a href="' . esc_url( UC_KEYWORDS_GA_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Analytics', 'uc-keywords' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'In-browser n-gram keyword runs with metrics and compare. Runs are stored like migrate archives.', 'uc-keywords' ) . '</p>';

		$this->notice();
		$this->tabs( $tab );

		if ( $view ) {
			$this->render_view( $view );
		} elseif ( 'compare' === $tab ) {
			include UC_KEYWORDS_PATH . 'admin/views/compare.php';
		} elseif ( 'canvas' === $tab ) {
			include UC_KEYWORDS_PATH . 'admin/views/canvas.php';
		} elseif ( 'spellcheck' === $tab ) {
			include UC_KEYWORDS_PATH . 'admin/views/spellcheck.php';
		} elseif ( 'volume' === $tab ) {
			include UC_KEYWORDS_PATH . 'admin/views/volume.php';
		} else {
			include UC_KEYWORDS_PATH . 'admin/views/run.php';
		}

		echo '</div>';
	}

	private function tabs( string $current ): void {
		$tabs = array(
			'runs'       => __( 'Runs', 'uc-keywords' ),
			'compare'    => __( 'Compare', 'uc-keywords' ),
			'canvas'     => __( 'Canvas', 'uc-keywords' ),
			'spellcheck' => __( 'Spellcheck', 'uc-keywords' ),
			'volume'     => __( 'Volume', 'uc-keywords' ),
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
			'deleted'        => __( 'Run deleted.', 'uc-keywords' ),
			'renamed'        => __( 'Run renamed.', 'uc-keywords' ),
			'compared'       => __( 'Compare report saved to runs.', 'uc-keywords' ),
			'compare_count'  => __( 'Choose two to five keyword runs.', 'uc-keywords' ),
			'uploaded'       => __( 'Canvas saved.', 'uc-keywords' ),
			'canvas_deleted' => __( 'Canvas deleted.', 'uc-keywords' ),
			'canvas_invalid' => __( 'That file is not a JSON Canvas (.canvas with a nodes array).', 'uc-keywords' ),
			'canvas_generated' => __( 'Canvas generated from the selected runs.', 'uc-keywords' ),
			'canvas_runs'    => __( 'Choose at least one run to import.', 'uc-keywords' ),
			'canvas_limit'   => __( 'Canvas import supports up to five keyword runs.', 'uc-keywords' ),
			'error'          => __( 'Something went wrong.', 'uc-keywords' ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		$class = in_array( $code, array( 'error', 'canvas_invalid', 'canvas_runs', 'canvas_limit', 'compare_count' ), true ) ? 'notice-error' : 'notice-success';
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

	public function ajax_spell_start(): void {
		$this->ajax_guard();
		$spell  = new UC_Keywords_Spellcheck();
		$ignore = isset( $_POST['ignore'] ) ? wp_unslash( $_POST['ignore'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$result = $spell->start( is_string( $ignore ) ? $ignore : '' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_spell_step(): void {
		$this->ajax_guard();
		$spell  = new UC_Keywords_Spellcheck();
		$result = $spell->step();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_spell_cancel(): void {
		$this->ajax_guard();
		$spell = new UC_Keywords_Spellcheck();
		$spell->cancel();
		wp_send_json_success( array( 'message' => __( 'Cancelled.', 'uc-keywords' ) ) );
	}

	public function ajax_volume(): void {
		$this->ajax_guard();
		$raw    = isset( $_POST['terms'] ) ? wp_unslash( $_POST['terms'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$volume = new UC_Keywords_Volume();
		$result = $volume->lookup_text( is_string( $raw ) ? $raw : '' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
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

		$runs = $this->posted_runs( false );
		if ( is_wp_error( $runs ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=compare&uc_keywords_notice=compare_count' ) );
			exit;
		}

		$saved = ( new UC_Keywords_Compare() )->save_runs( $runs );
		if ( is_wp_error( $saved ) ) {
			$notice = ( 'uc_keywords_compare_count' === $saved->get_error_code() ) ? 'compare_count' : 'error';
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=compare&uc_keywords_notice=' . $notice ) );
			exit;
		}

		wp_safe_redirect(
			admin_url(
				'admin.php?page=' . self::SLUG . '&tab=runs&view=' . rawurlencode( $saved['name'] ) . '&uc_keywords_notice=compared'
			)
		);
		exit;
	}

	public function handle_canvas_upload(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_canvas_upload' );

		$redirect = admin_url( 'admin.php?page=' . self::SLUG . '&tab=canvas' );
		$file     = isset( $_FILES['canvas_file'] ) ? $_FILES['canvas_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size < 1 || $size > 2 * MB_IN_BYTES ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}

		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		if ( ! preg_match( '/\.canvas$/i', $name ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}

		$raw = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}
		$data = json_decode( $raw, true );
		if (
			! is_array( $data )
			|| ! isset( $data['nodes'] )
			|| ! is_array( $data['nodes'] )
			|| ( isset( $data['edges'] ) && ! is_array( $data['edges'] ) )
		) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}

		$result = UC_Keywords_Storage::save_user_canvas( get_current_user_id(), $name, $raw );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_invalid', $redirect ) );
			exit;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'uc_keywords_notice' => 'uploaded',
					'canvas'             => $result,
				),
				$redirect
			)
		);
		exit;
	}

	public function handle_canvas_download(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_canvas_download' );

		$name   = isset( $_GET['canvas'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['canvas'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$canvas = UC_Keywords_Storage::user_canvas( get_current_user_id(), $name );
		if ( ! $canvas || ! is_readable( $canvas['path'] ) ) {
			wp_die( esc_html__( 'No canvas stored for this user.', 'uc-keywords' ) );
		}

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $canvas['name'] . '"' );
		header( 'Content-Length: ' . (string) $canvas['size'] );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $canvas['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	public function handle_canvas_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_canvas_delete' );

		$name   = isset( $_POST['canvas'] ) ? basename( sanitize_file_name( wp_unslash( $_POST['canvas'] ) ) ) : '';
		$result = UC_Keywords_Storage::delete_user_canvas( get_current_user_id(), $name );
		$notice = is_wp_error( $result ) ? 'error' : 'canvas_deleted';
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=canvas&uc_keywords_notice=' . $notice ) );
		exit;
	}

	public function handle_canvas_from_runs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-keywords' ) );
		}
		check_admin_referer( 'uc_keywords_canvas_from_runs' );

		$redirect = admin_url( 'admin.php?page=' . self::SLUG . '&tab=canvas' );
		$picked   = $this->posted_runs( true );
		if ( is_wp_error( $picked ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'canvas_runs', $redirect ) );
			exit;
		}

		$resolved = $this->canvas_keyword_runs( $picked );
		if ( is_wp_error( $resolved ) ) {
			$notice = ( 'uc_keywords_canvas_limit' === $resolved->get_error_code() ) ? 'canvas_limit' : 'canvas_runs';
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', $notice, $redirect ) );
			exit;
		}

		$compare_payload = null;
		if ( count( $resolved ) >= UC_Keywords_Compare::MIN_RUNS ) {
			$saved = $this->compare_for_canvas( $picked, $resolved );
			if ( is_wp_error( $saved ) ) {
				wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'error', $redirect ) );
				exit;
			}
			$compare_payload = array(
				'sets'     => $saved['sets'],
				'analysis' => $saved['analysis'],
			);
		}

		$builder = new UC_Keywords_Canvas();
		$canvas  = $builder->from_runs( $resolved, $compare_payload );
		if ( is_wp_error( $canvas ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'error', $redirect ) );
			exit;
		}

		$result = UC_Keywords_Storage::save_user_canvas(
			get_current_user_id(),
			$builder->filename( $resolved ),
			$builder->encode( $canvas )
		);
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'uc_keywords_notice', 'error', $redirect ) );
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'uc_keywords_notice' => 'canvas_generated',
					'canvas'             => $result,
				),
				$redirect
			)
		);
		exit;
	}

	/**
	 * @return string[]
	 */
	private function posted_run_files(): array {
		$picked = isset( $_POST['run_files'] ) ? (array) wp_unslash( $_POST['run_files'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$wanted = array();
		foreach ( $picked as $file ) {
			$wanted[] = sanitize_text_field( (string) $file );
		}
		return array_values( array_unique( array_filter( $wanted ) ) );
	}

	/**
	 * @param bool $allow_compare Whether compare reports may be selected.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function posted_runs( bool $allow_compare ) {
		$wanted = $this->posted_run_files();
		if ( ! $wanted ) {
			return new WP_Error( 'uc_keywords_runs', __( 'Choose at least one run.', 'uc-keywords' ) );
		}
		$by_name = UC_Keywords_Storage::runs_by_name();
		$runs    = array();
		foreach ( $wanted as $name ) {
			if ( empty( $by_name[ $name ] ) ) {
				return new WP_Error( 'uc_keywords_runs', __( 'Run not found.', 'uc-keywords' ) );
			}
			if ( ! $allow_compare && UC_Keywords_Storage::is_compare( $name ) ) {
				return new WP_Error( 'uc_keywords_runs', __( 'Compare uses keyword runs.', 'uc-keywords' ) );
			}
			$runs[] = $by_name[ $name ];
		}
		return $runs;
	}

	/**
	 * Expand selected compare reports to their source keyword runs.
	 *
	 * @param array<int, array<string, mixed>> $picked Selected runs.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function canvas_keyword_runs( array $picked ) {
		$by_name = UC_Keywords_Storage::runs_by_name();
		$files   = array();
		foreach ( $picked as $run ) {
			if ( UC_Keywords_Storage::is_compare( $run['name'] ) ) {
				foreach ( UC_Keywords_Storage::compare_source_files( $run ) as $file ) {
					$files[] = $file;
				}
				continue;
			}
			$files[] = $run['name'];
		}
		$files = array_values( array_unique( $files ) );
		if ( ! $files ) {
			return new WP_Error( 'uc_keywords_canvas_runs', __( 'Choose at least one run to import.', 'uc-keywords' ) );
		}
		if ( count( $files ) > UC_Keywords_Compare::MAX_RUNS ) {
			return new WP_Error( 'uc_keywords_canvas_limit', __( 'Canvas import supports up to five keyword runs.', 'uc-keywords' ) );
		}

		$runs = array();
		foreach ( $files as $file ) {
			if ( empty( $by_name[ $file ] ) || UC_Keywords_Storage::is_compare( $file ) ) {
				return new WP_Error( 'uc_keywords_canvas_runs', __( 'A compare report is missing its source keyword runs.', 'uc-keywords' ) );
			}
			$runs[] = $by_name[ $file ];
		}
		return $runs;
	}

	/**
	 * Reuse a selected compare when it already covers these keyword runs;
	 * otherwise write a new compare report first.
	 *
	 * @param array<int, array<string, mixed>> $picked   Selected runs.
	 * @param array<int, array<string, mixed>> $resolved Keyword runs.
	 * @return array<string, mixed>|WP_Error
	 */
	private function compare_for_canvas( array $picked, array $resolved ) {
		$want = array();
		foreach ( $resolved as $run ) {
			$want[] = $run['name'];
		}
		sort( $want );

		$compare = new UC_Keywords_Compare();
		foreach ( $picked as $run ) {
			if ( ! UC_Keywords_Storage::is_compare( $run['name'] ) ) {
				continue;
			}
			$have = UC_Keywords_Storage::compare_source_files( $run );
			sort( $have );
			if ( $have === $want ) {
				$sets = $compare->sets_from_runs( $resolved );
				if ( is_wp_error( $sets ) ) {
					return $sets;
				}
				return array(
					'sets'     => $sets,
					'analysis' => $compare->analyze( $sets ),
				);
			}
		}

		return $compare->save_runs( $resolved );
	}
}
