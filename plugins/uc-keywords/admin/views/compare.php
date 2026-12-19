<?php
/**
 * Compare tab — pick two to five saved keyword runs.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pick_runs = UC_Keywords_Storage::list_keyword_runs();
?>
<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'Compare runs', 'uc-keywords' ); ?></h2>
	<p><?php esc_html_e( 'Choose two to five keyword runs. Unique keywords are grouped by run; shared keywords appear in two or more of the selected runs. The report is saved under Existing runs.', 'uc-keywords' ); ?></p>

	<?php if ( count( $pick_runs ) < UC_Keywords_Compare::MIN_RUNS ) : ?>
		<p><?php esc_html_e( 'Need at least two keyword runs before comparing.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uc-keywords-run-pick-form" data-min="<?php echo esc_attr( (string) UC_Keywords_Compare::MIN_RUNS ); ?>" data-max="<?php echo esc_attr( (string) UC_Keywords_Compare::MAX_RUNS ); ?>">
			<?php wp_nonce_field( 'uc_keywords_compare' ); ?>
			<input type="hidden" name="action" value="uc_keywords_compare" />
			<?php
			$pick_name = 'run_files[]';
			include UC_KEYWORDS_PATH . 'admin/views/run-pick.php';
			?>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Compare &amp; view', 'uc-keywords' ); ?></button>
			</p>
		</form>
	<?php endif; ?>
</div>
