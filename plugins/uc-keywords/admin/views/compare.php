<?php
/**
 * Compare tab — pick two saved runs.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$runs = UC_Keywords_Storage::list_runs();
$runs = array_values(
	array_filter(
		$runs,
		static function ( $run ) {
			return ! str_ends_with( $run['name'], '-compare.md' );
		}
	)
);
?>
<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'Compare two runs', 'uc-keywords' ); ?></h2>
	<p><?php esc_html_e( 'Choose two keyword runs. Unique-A and Unique-B tables are shown side by side; the report is saved under Existing runs.', 'uc-keywords' ); ?></p>

	<?php if ( count( $runs ) < 2 ) : ?>
		<p><?php esc_html_e( 'Need at least two keyword runs (not compare reports) before comparing.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'uc_keywords_compare' ); ?>
			<input type="hidden" name="action" value="uc_keywords_compare" />
			<div class="uc-keywords-compare-pick">
				<p>
					<label for="uc-keywords-run-a"><strong><?php esc_html_e( 'Run A', 'uc-keywords' ); ?></strong></label><br />
					<select id="uc-keywords-run-a" name="run_a" required>
						<?php foreach ( $runs as $run ) : ?>
							<option value="<?php echo esc_attr( $run['name'] ); ?>"><?php echo esc_html( $run['title'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="uc-keywords-run-b"><strong><?php esc_html_e( 'Run B', 'uc-keywords' ); ?></strong></label><br />
					<select id="uc-keywords-run-b" name="run_b" required>
						<?php foreach ( $runs as $i => $run ) : ?>
							<option value="<?php echo esc_attr( $run['name'] ); ?>" <?php selected( $i, 1 ); ?>><?php echo esc_html( $run['title'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			</div>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Compare &amp; view side-by-side', 'uc-keywords' ); ?></button>
			</p>
		</form>
	<?php endif; ?>
</div>
