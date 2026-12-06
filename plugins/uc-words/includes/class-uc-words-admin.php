<?php
/**
 * Admin UI — wp-admin only (manage_options).
 *
 * @package UC_Words
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Words_Admin {

	const SLUG = 'uc-words';

	/** @var UC_Words_Runner */
	private $runner;

	public function __construct() {
		$this->runner = new UC_Words_Runner();
	}

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_uc_words_cloud', array( $this, 'handle_cloud' ) );
		add_action( 'admin_post_uc_words_define', array( $this, 'handle_define' ) );
		add_action( 'admin_post_uc_words_settings', array( $this, 'handle_settings' ) );
	}

	public function menu() {
		add_menu_page(
			__( 'UC Words', 'uc-words' ),
			__( 'UC Words', 'uc-words' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-editor-textcolor',
			58
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'uc-words-admin',
			UC_WORDS_URL . 'assets/admin.css',
			array(),
			UC_WORDS_VERSION
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access UC Words.', 'uc-words' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'cloud'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'cloud', 'define', 'settings' ), true ) ) {
			$tab = 'cloud';
		}

		echo '<div class="wrap uc-words-wrap">';
		echo '<h1>' . esc_html__( 'UC Words', 'uc-words' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Admin-only word tools. No public endpoints.', 'uc-words' ) . '</p>';

		$this->tabs( $tab );

		if ( 'define' === $tab ) {
			$this->render_define();
		} elseif ( 'settings' === $tab ) {
			$this->render_settings();
		} else {
			$this->render_cloud();
		}

		$this->render_flash();
		echo '</div>';
	}

	/**
	 * @param string $current Current tab.
	 */
	private function tabs( $current ) {
		$base = admin_url( 'admin.php?page=' . self::SLUG );
		$tabs = array(
			'cloud'    => __( 'Cloud', 'uc-words' ),
			'define'   => __( 'Define', 'uc-words' ),
			'settings' => __( 'Settings', 'uc-words' ),
		);
		echo '<nav class="nav-tab-wrapper uc-words-tabs">';
		foreach ( $tabs as $slug => $label ) {
			$class = $slug === $current ? ' nav-tab-active' : '';
			printf(
				'<a class="nav-tab%s" href="%s">%s</a>',
				esc_attr( $class ),
				esc_url( add_query_arg( 'tab', $slug, $base ) ),
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	private function render_cloud() {
		$settings = $this->runner->settings();
		?>
		<div class="uc-words-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'uc_words_cloud' ); ?>
				<input type="hidden" name="action" value="uc_words_cloud" />

				<label for="uc-words-source"><?php esc_html_e( 'Source (URL or server file path)', 'uc-words' ); ?></label>
				<input type="text" id="uc-words-source" name="source" required placeholder="https://untouchedcocktails.com/" />

				<label>
					<input type="checkbox" name="site" value="1" checked />
					<?php esc_html_e( 'Crawl all pages on this site (same host)', 'uc-words' ); ?>
				</label>

				<label for="uc-words-max-pages"><?php esc_html_e( 'Max pages', 'uc-words' ); ?></label>
				<input type="number" id="uc-words-max-pages" name="max_pages" min="1" max="<?php echo esc_attr( (string) UC_WORDS_DEFAULT_MAX_PAGES ); ?>" value="<?php echo esc_attr( (string) (int) $settings['max_pages'] ); ?>" />

				<label for="uc-words-top"><?php esc_html_e( 'Top words (0 = all)', 'uc-words' ); ?></label>
				<input type="number" id="uc-words-top" name="top" min="0" value="100" />

				<label>
					<input type="checkbox" name="keep_stops" value="1" />
					<?php esc_html_e( 'Keep common stopwords (the, and, …)', 'uc-words' ); ?>
				</label>

				<label>
					<input type="checkbox" name="make_image" value="1" <?php checked( $this->runner->python_available() ); ?> />
					<?php esc_html_e( 'Generate PNG word cloud (requires Python settings)', 'uc-words' ); ?>
				</label>

				<label>
					<input type="checkbox" name="equal_size" value="1" />
					<?php esc_html_e( 'Same size for every word (PNG)', 'uc-words' ); ?>
				</label>

				<label for="uc-words-width"><?php esc_html_e( 'Image width (px)', 'uc-words' ); ?></label>
				<input type="number" id="uc-words-width" name="width" min="1" value="800" />

				<label for="uc-words-height"><?php esc_html_e( 'Image height (px)', 'uc-words' ); ?></label>
				<input type="number" id="uc-words-height" name="height" min="1" value="400" />

				<p class="uc-words-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Run cloud', 'uc-words' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	private function render_define() {
		?>
		<div class="uc-words-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'uc_words_define' ); ?>
				<input type="hidden" name="action" value="uc_words_define" />

				<label for="uc-words-term"><?php esc_html_e( 'Term', 'uc-words' ); ?></label>
				<input type="text" id="uc-words-term" name="term" required placeholder="abend" />

				<label>
					<input type="checkbox" name="fetch" value="1" />
					<?php esc_html_e( 'Force download latest Jargon File', 'uc-words' ); ?>
				</label>
				<label>
					<input type="checkbox" name="cache" value="1" />
					<?php esc_html_e( 'Cache download under uploads/uc-words/', 'uc-words' ); ?>
				</label>

				<p class="uc-words-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Look up', 'uc-words' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	private function render_settings() {
		$s = $this->runner->settings();
		?>
		<div class="uc-words-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'uc_words_settings' ); ?>
				<input type="hidden" name="action" value="uc_words_settings" />

				<label for="uc-python-bin"><?php esc_html_e( 'Python binary', 'uc-words' ); ?></label>
				<input type="text" id="uc-python-bin" name="python_bin" value="<?php echo esc_attr( $s['python_bin'] ); ?>" />

				<label for="uc-words-script"><?php esc_html_e( 'Path to uc-words.py', 'uc-words' ); ?></label>
				<input type="text" id="uc-words-script" name="uc_words_script" value="<?php echo esc_attr( $s['uc_words_script'] ); ?>" />

				<label for="uc-jargon-file"><?php esc_html_e( 'Local jargon.txt path', 'uc-words' ); ?></label>
				<input type="text" id="uc-jargon-file" name="jargon_file" value="<?php echo esc_attr( $s['jargon_file'] ); ?>" />

				<label for="uc-default-max"><?php esc_html_e( 'Default max pages', 'uc-words' ); ?></label>
				<input type="number" id="uc-default-max" name="max_pages" min="1" max="<?php echo esc_attr( (string) UC_WORDS_DEFAULT_MAX_PAGES ); ?>" value="<?php echo esc_attr( (string) (int) $s['max_pages'] ); ?>" />

				<label>
					<input type="checkbox" name="prefer_python" value="1" <?php checked( ! empty( $s['prefer_python'] ) ); ?> />
					<?php esc_html_e( 'Prefer Python CLI when available', 'uc-words' ); ?>
				</label>

				<p class="description">
					<?php
					echo $this->runner->python_available()
						? esc_html__( 'Python bridge: ready.', 'uc-words' )
						: esc_html__( 'Python bridge: not ready (PHP fallback will be used for counts).', 'uc-words' );
					?>
				</p>

				<p class="uc-words-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'uc-words' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	public function handle_cloud() {
		$this->guard( 'uc_words_cloud' );

		$source = isset( $_POST['source'] ) ? trim( wp_unslash( $_POST['source'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$source = $this->sanitize_source( $source );

		$result = $this->runner->run_cloud(
			array(
				'source'     => $source,
				'site'       => ! empty( $_POST['site'] ),
				'max_pages'  => isset( $_POST['max_pages'] ) ? (int) $_POST['max_pages'] : UC_WORDS_DEFAULT_MAX_PAGES,
				'top'        => isset( $_POST['top'] ) ? (int) $_POST['top'] : 100,
				'keep_stops' => ! empty( $_POST['keep_stops'] ),
				'make_image' => ! empty( $_POST['make_image'] ),
				'equal_size' => ! empty( $_POST['equal_size'] ),
				'width'      => isset( $_POST['width'] ) ? max( 1, (int) $_POST['width'] ) : 800,
				'height'     => isset( $_POST['height'] ) ? max( 1, (int) $_POST['height'] ) : 400,
			)
		);

		$this->store_flash( 'cloud', $result );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=cloud' ) );
		exit;
	}

	public function handle_define() {
		$this->guard( 'uc_words_define' );

		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$result = $this->runner->run_define(
			$term,
			array(
				'fetch' => ! empty( $_POST['fetch'] ),
				'cache' => ! empty( $_POST['cache'] ),
			)
		);

		$this->store_flash( 'define', $result );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=define' ) );
		exit;
	}

	public function handle_settings() {
		$this->guard( 'uc_words_settings' );

		$settings = array(
			'python_bin'      => isset( $_POST['python_bin'] ) ? sanitize_text_field( wp_unslash( $_POST['python_bin'] ) ) : 'python3',
			'uc_words_script' => isset( $_POST['uc_words_script'] ) ? $this->sanitize_path( wp_unslash( $_POST['uc_words_script'] ) ) : '',
			'jargon_file'     => isset( $_POST['jargon_file'] ) ? $this->sanitize_path( wp_unslash( $_POST['jargon_file'] ) ) : '',
			'prefer_python'   => ! empty( $_POST['prefer_python'] ) ? 1 : 0,
			'max_pages'       => isset( $_POST['max_pages'] ) ? max( 1, min( UC_WORDS_DEFAULT_MAX_PAGES, (int) $_POST['max_pages'] ) ) : UC_WORDS_DEFAULT_MAX_PAGES,
		);
		update_option( 'uc_words_settings', $settings );

		$this->store_flash( 'settings', array( 'ok' => true ) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=settings' ) );
		exit;
	}

	/**
	 * @param string $action Nonce action.
	 */
	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'uc-words' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Allow http(s) URLs or absolute readable paths (no .. traversal games).
	 *
	 * @param string $source Source.
	 * @return string
	 */
	private function sanitize_source( $source ) {
		$source = trim( $source );
		if ( preg_match( '#^https?://#i', $source ) ) {
			return esc_url_raw( $source );
		}
		return $this->sanitize_path( $source );
	}

	/**
	 * @param string $path Path.
	 * @return string
	 */
	private function sanitize_path( $path ) {
		$path = trim( (string) $path );
		$path = str_replace( "\0", '', $path );
		return $path;
	}

	/**
	 * @param string          $kind   Kind.
	 * @param array|string|WP_Error $payload Payload.
	 */
	private function store_flash( $kind, $payload ) {
		if ( is_wp_error( $payload ) ) {
			$data = array(
				'kind'  => $kind,
				'error' => $payload->get_error_message(),
			);
		} elseif ( 'define' === $kind && is_string( $payload ) ) {
			$data = array(
				'kind'  => 'define',
				'entry' => $payload,
			);
		} elseif ( 'settings' === $kind ) {
			$data = array(
				'kind' => 'settings',
				'ok'   => true,
			);
		} else {
			$data = array(
				'kind'      => 'cloud',
				'counts'    => isset( $payload['counts'] ) ? $payload['counts'] : array(),
				'engine'    => isset( $payload['engine'] ) ? $payload['engine'] : '',
				'image_url' => isset( $payload['image_url'] ) ? $payload['image_url'] : '',
				'note'      => isset( $payload['note'] ) ? $payload['note'] : '',
				'source'    => isset( $payload['source'] ) ? $payload['source'] : '',
			);
		}
		set_transient( $this->flash_key(), $data, 5 * MINUTE_IN_SECONDS );
	}

	private function flash_key() {
		return 'uc_words_flash_' . get_current_user_id();
	}

	private function render_flash() {
		$data = get_transient( $this->flash_key() );
		if ( ! $data || ! is_array( $data ) ) {
			return;
		}
		delete_transient( $this->flash_key() );

		echo '<div class="uc-words-result">';
		if ( ! empty( $data['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $data['error'] ) . '</p></div>';
			echo '</div>';
			return;
		}

		if ( 'settings' === $data['kind'] ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'uc-words' ) . '</p></div>';
			echo '</div>';
			return;
		}

		if ( 'define' === $data['kind'] ) {
			echo '<h2>' . esc_html__( 'Entry', 'uc-words' ) . '</h2>';
			echo '<pre>' . esc_html( $data['entry'] ) . '</pre>';
			echo '</div>';
			return;
		}

		// Cloud result.
		echo '<h2>' . esc_html__( 'Results', 'uc-words' ) . '</h2>';
		echo '<p class="uc-words-meta">';
		printf(
			/* translators: 1: engine 2: source */
			esc_html__( 'Engine: %1$s — Source: %2$s', 'uc-words' ),
			esc_html( (string) $data['engine'] ),
			esc_html( (string) $data['source'] )
		);
		echo '</p>';
		if ( ! empty( $data['note'] ) ) {
			echo '<p class="uc-words-meta">' . esc_html( $data['note'] ) . '</p>';
		}
		if ( ! empty( $data['image_url'] ) ) {
			printf(
				'<p><img class="uc-words-image" src="%s" alt="%s" /></p>',
				esc_url( $data['image_url'] ),
				esc_attr__( 'Word cloud', 'uc-words' )
			);
		}

		$counts = isset( $data['counts'] ) && is_array( $data['counts'] ) ? $data['counts'] : array();
		if ( $counts ) {
			$max = max( array_values( $counts ) );
			echo '<div class="uc-words-cloud-viz" aria-hidden="true">';
			foreach ( $counts as $word => $n ) {
				$size = 0.85 + ( 1.75 * ( $n / max( 1, $max ) ) );
				printf(
					'<span style="font-size:%sem">%s</span>',
					esc_attr( number_format( $size, 2, '.', '' ) ),
					esc_html( (string) $word )
				);
			}
			echo '</div>';

			echo '<table class="uc-words-counts"><thead><tr><th>' . esc_html__( 'Count', 'uc-words' ) . '</th><th>' . esc_html__( 'Word', 'uc-words' ) . '</th></tr></thead><tbody>';
			foreach ( $counts as $word => $n ) {
				printf(
					'<tr><td>%d</td><td>%s</td></tr>',
					(int) $n,
					esc_html( (string) $word )
				);
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
