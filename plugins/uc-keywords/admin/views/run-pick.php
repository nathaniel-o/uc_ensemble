<?php
/**
 * Checkbox list of runs.
 *
 * @package UC_Keywords
 *
 * @var array  $pick_runs Runs to show.
 * @var string $pick_name Input name.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pick_name = isset( $pick_name ) ? (string) $pick_name : 'run_files[]';
?>
<ul class="uc-keywords-run-pick">
	<?php foreach ( $pick_runs as $run ) : ?>
		<li>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $pick_name ); ?>" value="<?php echo esc_attr( $run['name'] ); ?>" />
				<strong><?php echo esc_html( $run['title'] ); ?></strong>
				<code class="uc-keywords-file"><?php echo esc_html( $run['name'] ); ?></code>
			</label>
		</li>
	<?php endforeach; ?>
</ul>
