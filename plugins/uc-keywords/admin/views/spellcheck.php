<?php
/**
 * Spellcheck tab — site-wide Hunspell scan.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$spell   = new UC_Keywords_Spellcheck();
$ready   = $spell->tool_ready();
$results = $spell->latest_results();
?>
<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'Site-wide spellcheck', 'uc-keywords' ); ?></h2>
	<p><?php esc_html_e( 'Checks published posts, pages, and menu labels with Hunspell, the spellchecker already installed on this machine. Unknown words include typos and also names the dictionary does not know, such as some cocktail names. Add those names to the ignore list and run the check again.', 'uc-keywords' ); ?></p>

	<?php if ( ! $ready ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $spell->tool_error_message() ); ?></p></div>
	<?php else : ?>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: hunspell path */
					__( 'Tool: Hunspell (%s) with the plugin English dictionary.', 'uc-keywords' ),
					$spell->hunspell_bin()
				)
			);
			?>
		</p>
		<form id="uc-keywords-spell-form">
			<p>
				<label for="uc-keywords-spell-ignore"><strong><?php esc_html_e( 'Ignore these words', 'uc-keywords' ); ?></strong></label><br />
				<textarea id="uc-keywords-spell-ignore" name="ignore" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'One word per line, such as drink names', 'uc-keywords' ); ?>"><?php echo esc_textarea( $spell->ignore_text() ); ?></textarea>
			</p>
			<p>
				<button type="submit" class="button button-primary" id="uc-keywords-spell-submit"><?php esc_html_e( 'Check site spelling', 'uc-keywords' ); ?></button>
				<button type="button" class="button" id="uc-keywords-spell-cancel" hidden><?php esc_html_e( 'Cancel', 'uc-keywords' ); ?></button>
			</p>
			<div id="uc-keywords-spell-progress" class="uc-keywords-progress" hidden>
				<div class="uc-keywords-progress-bar"><span id="uc-keywords-spell-bar"></span></div>
				<p id="uc-keywords-spell-status"></p>
			</div>
		</form>
	<?php endif; ?>
</div>

<div class="uc-keywords-panel uc-keywords-panel-wide">
	<h2><?php esc_html_e( 'Last spellcheck', 'uc-keywords' ); ?></h2>
	<?php if ( ! $results ) : ?>
		<p><?php esc_html_e( 'No spellcheck has been run yet.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: item count, 2: unique words, 3: unknown words, 4: UTC time */
					__( 'Checked %1$d items, %2$d unique words, %3$d unknown. %4$s UTC.', 'uc-keywords' ),
					(int) ( $results['items'] ?? 0 ),
					(int) ( $results['unique'] ?? 0 ),
					(int) ( $results['misspelled'] ?? 0 ),
					isset( $results['created'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $results['created'] ) ) : ''
				)
			);
			?>
		</p>
		<?php if ( empty( $results['rows'] ) || ! is_array( $results['rows'] ) ) : ?>
			<p><?php esc_html_e( 'No unknown words.', 'uc-keywords' ); ?></p>
		<?php else : ?>
			<table class="widefat striped uc-keywords-spell-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Word', 'uc-keywords' ); ?></th>
						<th><?php esc_html_e( 'Count', 'uc-keywords' ); ?></th>
						<th><?php esc_html_e( 'Suggestions', 'uc-keywords' ); ?></th>
						<th><?php esc_html_e( 'Found on', 'uc-keywords' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $results['rows'] as $row ) : ?>
						<?php
						$pages = is_array( $row['pages'] ?? null ) ? $row['pages'] : array();
						$shown = array_slice( $pages, 0, 6 );
						$more  = max( 0, count( $pages ) - count( $shown ) );
						$sugs  = is_array( $row['suggestions'] ?? null ) ? $row['suggestions'] : array();
						?>
						<tr>
							<td><strong><?php echo esc_html( (string) ( $row['word'] ?? '' ) ); ?></strong></td>
							<td><?php echo esc_html( (string) (int) ( $row['count'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( $sugs ? implode( ', ', $sugs ) : '—' ); ?></td>
							<td>
								<ul class="uc-keywords-spell-pages">
									<?php foreach ( $shown as $page ) : ?>
										<li>
											<?php
											$label = (string) ( $page['title'] ?? '' );
											$edit  = (string) ( $page['edit'] ?? '' );
											$view  = (string) ( $page['url'] ?? '' );
											if ( $edit ) {
												echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $label ) . '</a>';
											} else {
												echo esc_html( $label );
											}
											if ( $view ) {
												echo ' · <a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'uc-keywords' ) . '</a>';
											}
											?>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( $more ) : ?>
									<p class="description">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %d: extra page count */
												__( 'and %d more', 'uc-keywords' ),
												$more
											)
										);
										?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endif; ?>
</div>
