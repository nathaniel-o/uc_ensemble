<?php
/**
 * Runs tab — new run + catalogue.
 *
 * @package UC_Keywords
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = get_option( 'uc_keywords_settings', array() );
$max_pages_default = isset( $settings['max_pages'] ) ? (int) $settings['max_pages'] : 50;
$runs = UC_Keywords_Storage::list_runs();
?>
<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'New keyword run', 'uc-keywords' ); ?></h2>
	<p><?php esc_html_e( 'Crawl a URL (or paste text), extract 1–6 word keywords, and save a Markdown table under uploads/uc-keywords/runs/. URL runs also count backlinks: inbound links from other pages fetched in that run.', 'uc-keywords' ); ?></p>

	<form id="uc-keywords-run-form">
		<p>
			<label for="uc-keywords-source"><strong><?php esc_html_e( 'Source URL', 'uc-keywords' ); ?></strong></label><br />
			<input type="url" class="regular-text" id="uc-keywords-source" name="source" placeholder="https://example.com/" />
		</p>
		<p>
			<label>
				<input type="checkbox" id="uc-keywords-site" name="site" value="1" checked />
				<?php esc_html_e( 'Crawl all same-host pages (sitemap, then links)', 'uc-keywords' ); ?>
			</label>
		</p>
		<p>
			<label for="uc-keywords-max-pages"><?php esc_html_e( 'Max pages', 'uc-keywords' ); ?></label>
			<input type="number" id="uc-keywords-max-pages" name="max_pages" min="1" max="200" value="<?php echo esc_attr( (string) $max_pages_default ); ?>" />
		</p>
		<p>
			<label for="uc-keywords-top"><?php esc_html_e( 'Top keywords (0 = all)', 'uc-keywords' ); ?></label>
			<input type="number" id="uc-keywords-top" name="top" min="0" value="100" />
		</p>
		<p>
			<label for="uc-keywords-ngram"><?php esc_html_e( 'How many keywords in a keyphrase?', 'uc-keywords' ); ?></label>
			<select id="uc-keywords-ngram" name="ngram_max">
				<option value="1"><?php esc_html_e( '1 — single words', 'uc-keywords' ); ?></option>
				<option value="2"><?php esc_html_e( '2 — up to 2-word phrases', 'uc-keywords' ); ?></option>
				<option value="3" selected><?php esc_html_e( '3 — up to 3-word phrases', 'uc-keywords' ); ?></option>
				<option value="4"><?php esc_html_e( '4 — up to 4-word phrases', 'uc-keywords' ); ?></option>
				<option value="5"><?php esc_html_e( '5 — up to 5-word phrases', 'uc-keywords' ); ?></option>
				<option value="6"><?php esc_html_e( '6 — up to 6-word phrases', 'uc-keywords' ); ?></option>
			</select>
			<br />
			<span class="description"><?php esc_html_e( 'This is the n-gram size. The run counts every consecutive word group up to this length. A setting of 3 counts one-word, two-word, and three-word phrases.', 'uc-keywords' ); ?></span>
		</p>
		<p>
			<label>
				<input type="checkbox" id="uc-keywords-keep-stops" name="keep_stops" value="1" />
				<?php esc_html_e( 'Keep common words such as “the”', 'uc-keywords' ); ?>
			</label>
		</p>
		<p>
			<label for="uc-keywords-paste"><strong><?php esc_html_e( 'Or paste text', 'uc-keywords' ); ?></strong></label><br />
			<textarea id="uc-keywords-paste" name="paste_text" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'Optional: analyze pasted copy instead of a URL', 'uc-keywords' ); ?>"></textarea>
		</p>
		<p>
			<button type="submit" class="button button-primary" id="uc-keywords-run-submit"><?php esc_html_e( 'Start run', 'uc-keywords' ); ?></button>
			<button type="button" class="button" id="uc-keywords-run-cancel" hidden><?php esc_html_e( 'Cancel', 'uc-keywords' ); ?></button>
		</p>
		<div id="uc-keywords-run-progress" class="uc-keywords-progress" hidden>
			<div class="uc-keywords-progress-bar"><span id="uc-keywords-run-bar"></span></div>
			<p id="uc-keywords-run-status"></p>
		</div>
	</form>
</div>

<div class="uc-keywords-panel">
	<h2><?php esc_html_e( 'Existing runs', 'uc-keywords' ); ?></h2>
	<?php if ( empty( $runs ) ) : ?>
		<p><?php esc_html_e( 'No runs yet.', 'uc-keywords' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Source', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Pages', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Backlinks', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Significant', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Size', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Created', 'uc-keywords' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'uc-keywords' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $runs as $run ) : ?>
					<?php
					$m      = $run['manifest'];
					$source = isset( $m['source'] ) ? (string) $m['source'] : '—';
					$pages  = isset( $m['metrics']['pages'] ) ? (string) (int) $m['metrics']['pages'] : '—';
					$backs  = isset( $m['metrics']['backlinks'] ) ? (string) (int) $m['metrics']['backlinks'] : '—';
					$sig    = isset( $m['metrics']['significant_words'] ) ? (string) (int) $m['metrics']['significant_words'] : '—';
					$view   = admin_url( 'admin.php?page=uc-keywords&tab=runs&view=' . rawurlencode( $run['name'] ) );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $run['title'] ); ?></strong>
							<?php if ( $run['title'] !== $run['name'] ) : ?>
								<br /><code class="uc-keywords-file"><?php echo esc_html( $run['name'] ); ?></code>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $source ); ?></td>
						<td><?php echo esc_html( $pages ); ?></td>
						<td><?php echo esc_html( $backs ); ?></td>
						<td><?php echo esc_html( $sig ); ?></td>
						<td><?php echo esc_html( UC_Keywords_Storage::format_bytes( $run['size'] ) ); ?></td>
						<td><?php echo esc_html( gmdate( 'Y-m-d H:i:s', $run['mtime'] ) . ' UTC' ); ?></td>
						<td class="uc-keywords-actions">
							<a class="button button-small" href="<?php echo esc_url( $view ); ?>"><?php esc_html_e( 'View', 'uc-keywords' ); ?></a>
							<details class="uc-keywords-rename">
								<summary class="button button-small"><?php esc_html_e( 'Rename', 'uc-keywords' ); ?></summary>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uc-keywords-rename-form">
									<?php wp_nonce_field( 'uc_keywords_rename' ); ?>
									<input type="hidden" name="action" value="uc_keywords_rename" />
									<input type="hidden" name="run_file" value="<?php echo esc_attr( $run['name'] ); ?>" />
									<input type="text" name="run_title" value="<?php echo esc_attr( $run['title'] ); ?>" maxlength="120" required />
									<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'Save', 'uc-keywords' ); ?></button>
								</form>
							</details>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<?php wp_nonce_field( 'uc_keywords_download' ); ?>
								<input type="hidden" name="action" value="uc_keywords_download" />
								<input type="hidden" name="run_file" value="<?php echo esc_attr( $run['name'] ); ?>" />
								<button type="submit" class="button button-small"><?php esc_html_e( 'Download', 'uc-keywords' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Delete this run?');">
								<?php wp_nonce_field( 'uc_keywords_delete' ); ?>
								<input type="hidden" name="action" value="uc_keywords_delete" />
								<input type="hidden" name="run_file" value="<?php echo esc_attr( $run['name'] ); ?>" />
								<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'uc-keywords' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
