<?php
/**
 * Volume tab — approximate prior-month search volume.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$volume  = new UC_Keywords_Volume();
$period  = $volume->period();
$results = $volume->latest_results();
$terms   = '';
if ( $results && ! empty( $results['rows'] ) && is_array( $results['rows'] ) ) {
	$lines = array();
	foreach ( $results['rows'] as $row ) {
		if ( ! empty( $row['term'] ) ) {
			$lines[] = (string) $row['term'];
		}
	}
	$terms = implode( "\n", $lines );
}
?>
<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'Approximate search volume', 'uc-keywords' ); ?></h2>
	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: month label such as November 2026 */
				__( 'Google search pages hide monthly counts. Enter up to five terms to estimate United States searches in %s. The estimate starts from a Keyword Planner-style 12-month average from seodata.dev, then uses Google Trends to shift that average onto last month.', 'uc-keywords' ),
				$period['label']
			)
		);
		?>
	</p>
	<form id="uc-keywords-volume-form">
		<p>
			<label for="uc-keywords-volume-terms"><strong><?php esc_html_e( 'Search terms', 'uc-keywords' ); ?></strong></label><br />
			<textarea id="uc-keywords-volume-terms" name="terms" rows="6" class="large-text" maxlength="500" placeholder="<?php esc_attr_e( 'One term per line, up to five', 'uc-keywords' ); ?>"><?php echo esc_textarea( $terms ); ?></textarea>
			<br />
			<span class="description"><?php esc_html_e( 'One term per line. Repeated lookups of the same terms reuse a local cache for two weeks.', 'uc-keywords' ); ?></span>
		</p>
		<p>
			<button type="submit" class="button button-primary" id="uc-keywords-volume-submit"><?php esc_html_e( 'Estimate last month', 'uc-keywords' ); ?></button>
		</p>
		<p id="uc-keywords-volume-status" class="description" hidden></p>
	</form>
</div>

<div class="uc-keywords-panel uc-keywords-panel-wide" id="uc-keywords-volume-results">
	<h2><?php esc_html_e( 'Last estimate', 'uc-keywords' ); ?></h2>
	<?php if ( ! $results || empty( $results['rows'] ) || ! is_array( $results['rows'] ) ) : ?>
		<p><?php esc_html_e( 'No volume lookup has been run yet.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<?php
		$label = isset( $results['period']['label'] ) ? (string) $results['period']['label'] : $period['label'];
		$when  = isset( $results['created'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $results['created'] ) ) : '';
		?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: month label, 2: UTC time */
					__( 'United States estimates for %1$s. %2$s UTC.', 'uc-keywords' ),
					$label,
					$when
				)
			);
			?>
		</p>
		<table class="widefat striped uc-keywords-volume-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Term', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Approx. last month', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( '12-month average', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'CPC', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Notes', 'uc-keywords' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $results['rows'] as $row ) : ?>
					<tr>
						<td><strong><?php echo esc_html( (string) ( $row['term'] ?? '' ) ); ?></strong></td>
						<td>
							<?php
							echo isset( $row['prior_volume'] ) && null !== $row['prior_volume']
								? esc_html( number_format_i18n( (int) $row['prior_volume'] ) )
								: '—';
							?>
						</td>
						<td>
							<?php
							echo ! empty( $row['avg_volume'] )
								? esc_html( number_format_i18n( (int) $row['avg_volume'] ) )
								: '—';
							?>
						</td>
						<td>
							<?php
							echo isset( $row['cpc'] ) && null !== $row['cpc'] && (float) $row['cpc'] > 0
								? esc_html( '$' . number_format_i18n( (float) $row['cpc'], 2 ) )
								: '—';
							?>
						</td>
						<td><?php echo esc_html( (string) ( $row['note'] ?? '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'These figures are estimates. Google rounds Keyword Planner volumes into bands, and Trends only reports relative interest.', 'uc-keywords' ); ?></p>
	<?php endif; ?>
</div>
