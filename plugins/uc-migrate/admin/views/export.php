<?php
/**
 * Export tab view.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$zips = UC_Migrate_Storage::list_zips();
?>
<div class="uc-migrate-panel">
	<h2><?php esc_html_e( 'Create archive', 'uc-migrate' ); ?></h2>
	<p>
		<?php esc_html_e( 'Packages the database and wp-content into a .zip using short AJAX steps (avoids 504 gateway timeouts on large media libraries). Uploads are stored uncompressed from their live paths — no second copy of the media library.', 'uc-migrate' ); ?>
	</p>

	<form id="uc-migrate-export-form">
		<p>
			<label>
				<input type="checkbox" id="uc-migrate-exclude-aio" name="exclude_aio" value="1" checked />
				<?php esc_html_e( 'Exclude All-in-One WP Migration plugin folders from the archive', 'uc-migrate' ); ?>
			</label>
		</p>
		<p>
			<button type="submit" class="button button-primary" id="uc-migrate-export-submit"><?php esc_html_e( 'Export site to .zip', 'uc-migrate' ); ?></button>
			<button type="button" class="button" id="uc-migrate-export-cancel" hidden><?php esc_html_e( 'Cancel', 'uc-migrate' ); ?></button>
		</p>
		<div id="uc-migrate-export-progress" class="uc-migrate-progress" hidden>
			<div class="uc-migrate-progress-bar"><span id="uc-migrate-export-bar"></span></div>
			<p id="uc-migrate-export-status"></p>
		</div>
	</form>
</div>

<div class="uc-migrate-panel">
	<h2><?php esc_html_e( 'Existing archives', 'uc-migrate' ); ?></h2>
	<?php if ( empty( $zips ) ) : ?>
		<p><?php esc_html_e( 'No archives yet.', 'uc-migrate' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'File', 'uc-migrate' ); ?></th>
					<th><?php esc_html_e( 'Size', 'uc-migrate' ); ?></th>
					<th><?php esc_html_e( 'Created', 'uc-migrate' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'uc-migrate' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $zips as $zip ) : ?>
					<tr>
						<td><code><?php echo esc_html( $zip['name'] ); ?></code></td>
						<td><?php echo esc_html( UC_Migrate_Storage::format_bytes( $zip['size'] ) ); ?></td>
						<td><?php echo esc_html( gmdate( 'Y-m-d H:i:s', $zip['mtime'] ) . ' UTC' ); ?></td>
						<td class="uc-migrate-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<?php wp_nonce_field( 'uc_migrate_download' ); ?>
								<input type="hidden" name="action" value="uc_migrate_download" />
								<input type="hidden" name="zip_file" value="<?php echo esc_attr( $zip['name'] ); ?>" />
								<button type="submit" class="button button-small"><?php esc_html_e( 'Download', 'uc-migrate' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Delete this archive?');">
								<?php wp_nonce_field( 'uc_migrate_delete' ); ?>
								<input type="hidden" name="action" value="uc_migrate_delete" />
								<input type="hidden" name="zip_file" value="<?php echo esc_attr( $zip['name'] ); ?>" />
								<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'uc-migrate' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
