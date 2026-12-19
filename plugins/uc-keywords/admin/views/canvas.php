<?php
/**
 * Canvas tab — upload, view, download, and import keyword runs.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user_id  = get_current_user_id();
$canvases = UC_Keywords_Storage::user_canvases( $user_id );
$picked   = isset( $_GET['canvas'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['canvas'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$canvas   = $picked ? UC_Keywords_Storage::user_canvas( $user_id, $picked ) : null;
if ( ! $canvas && $canvases ) {
	$canvas = $canvases[0];
}

$json = '';
if ( $canvas && is_readable( $canvas['path'] ) ) {
	$decoded = json_decode( (string) file_get_contents( $canvas['path'] ), true );
	if ( is_array( $decoded ) ) {
		$json = (string) wp_json_encode(
			$decoded,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}
}

$tab_url   = admin_url( 'admin.php?page=uc-keywords&tab=canvas' );
$pick_runs = UC_Keywords_Storage::list_runs();
?>
<div class="uc-keywords-panel uc-keywords-panel-canvas">
	<h2><?php esc_html_e( 'Canvas', 'uc-keywords' ); ?></h2>
	<p><?php esc_html_e( 'Upload Obsidian .canvas files, or generate a snapshot from keyword runs. Each canvas is kept for your user under uploads/uc-keywords/canvases/ and is not served as a public file. The most recent file is shown unless you pick another.', 'uc-keywords' ); ?></p>

	<div class="uc-canvas-toolbar">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<?php wp_nonce_field( 'uc_keywords_canvas_upload' ); ?>
			<input type="hidden" name="action" value="uc_keywords_canvas_upload" />
			<label class="screen-reader-text" for="uc-canvas-file"><?php esc_html_e( 'Canvas file', 'uc-keywords' ); ?></label>
			<input type="file" id="uc-canvas-file" name="canvas_file" accept=".canvas,application/json" required />
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload', 'uc-keywords' ); ?></button>
		</form>
		<?php if ( '' !== $json && $canvas ) : ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=uc_keywords_canvas_download&canvas=' . rawurlencode( $canvas['name'] ) ), 'uc_keywords_canvas_download' ) ); ?>"><?php esc_html_e( 'Download', 'uc-keywords' ); ?></a>
		<?php endif; ?>
	</div>

	<h3><?php esc_html_e( 'Import runs', 'uc-keywords' ); ?></h3>
	<p><?php esc_html_e( 'Each keyword run becomes a labeled group with a summary card and one card per keyword. Selecting two to five keyword runs compares them first. Unique keywords stay in their site group. Each overlap becomes a group such as “Shared by site A and site B”, connected to the site groups it belongs to. Every keyword appears in one group.', 'uc-keywords' ); ?></p>
	<?php if ( empty( $pick_runs ) ) : ?>
		<p><?php esc_html_e( 'No runs yet.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uc-keywords-run-pick-form uc-canvas-run-form" data-min="1">
			<?php wp_nonce_field( 'uc_keywords_canvas_from_runs' ); ?>
			<input type="hidden" name="action" value="uc_keywords_canvas_from_runs" />
			<?php
			$pick_name = 'run_files[]';
			include UC_KEYWORDS_PATH . 'admin/views/run-pick.php';
			?>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Generate canvas', 'uc-keywords' ); ?></button>
			</p>
		</form>
	<?php endif; ?>

	<?php if ( $canvases ) : ?>
		<ul class="uc-canvas-list">
			<?php foreach ( $canvases as $item ) : ?>
				<?php $current = $canvas && $item['name'] === $canvas['name']; ?>
				<li>
					<a class="<?php echo $current ? 'uc-canvas-current' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'canvas', $item['name'], $tab_url ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
					<span class="uc-canvas-size"><?php echo esc_html( UC_Keywords_Storage::format_bytes( (int) $item['size'] ) ); ?></span>
					<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=uc_keywords_canvas_download&canvas=' . rawurlencode( $item['name'] ) ), 'uc_keywords_canvas_download' ) ); ?>"><?php esc_html_e( 'Download', 'uc-keywords' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this canvas?', 'uc-keywords' ) ); ?>');">
						<?php wp_nonce_field( 'uc_keywords_canvas_delete' ); ?>
						<input type="hidden" name="action" value="uc_keywords_canvas_delete" />
						<input type="hidden" name="canvas" value="<?php echo esc_attr( $item['name'] ); ?>" />
						<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'uc-keywords' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( '' === $json ) : ?>
		<p><?php esc_html_e( 'No canvas stored yet.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Text cards render here. A card that points at another vault note stays empty, because only the .canvas file is stored.', 'uc-keywords' ); ?></p>
		<div id="uc-canvas-board" class="uc-canvas-board"></div>
		<script type="application/json" id="uc-canvas-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG encoded. ?></script>
	<?php endif; ?>
</div>
