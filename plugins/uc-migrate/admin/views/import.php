<?php
/**
 * Import tab view.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$zips     = UC_Migrate_Storage::list_zips();
$new_url  = UC_Migrate_Import::install_url();
$old_hint = "https://untouchedcocktails.com\nhttp://untouchedcocktails.com";
$exports  = UC_Migrate_Storage::exports_dir();
?>
<div class="uc-migrate-panel">
	<h2><?php esc_html_e( 'URL rewrite', 'uc-migrate' ); ?></h2>
	<p><?php esc_html_e( 'Applied after SQL import. Serialized options/meta are handled safely. home and siteurl are set to the new URL.', 'uc-migrate' ); ?></p>
</div>

<div class="uc-migrate-panel">
	<h2><?php esc_html_e( 'Chunked upload', 'uc-migrate' ); ?></h2>
	<p><?php esc_html_e( 'Upload a large .zip in 4 MB pieces so PHP post_max_size does not block the import. After upload completes, import starts automatically.', 'uc-migrate' ); ?></p>

	<form id="uc-migrate-chunk-form" class="uc-migrate-chunk-form">
		<p>
			<label for="uc-migrate-file"><?php esc_html_e( 'Archive (.zip)', 'uc-migrate' ); ?></label><br />
			<input type="file" id="uc-migrate-file" accept=".zip,application/zip" />
		</p>
		<p>
			<label for="uc-migrate-old-urls-chunk"><?php esc_html_e( 'Old URLs (one per line)', 'uc-migrate' ); ?></label><br />
			<textarea id="uc-migrate-old-urls-chunk" name="old_urls" rows="3" class="large-text code"><?php echo esc_textarea( $old_hint ); ?></textarea>
		</p>
		<p>
			<label for="uc-migrate-new-url-chunk"><?php esc_html_e( 'New URL', 'uc-migrate' ); ?></label><br />
			<input type="url" id="uc-migrate-new-url-chunk" name="new_url" class="regular-text code" value="<?php echo esc_attr( $new_url ); ?>" />
		</p>
		<p>
			<label>
				<input type="checkbox" id="uc-migrate-swap-files-chunk" name="swap_files" value="1" checked />
				<?php esc_html_e( 'Restore wp-content files from the archive', 'uc-migrate' ); ?>
			</label>
		</p>
		<p>
			<button type="submit" class="button button-primary" id="uc-migrate-chunk-submit"><?php esc_html_e( 'Upload & import', 'uc-migrate' ); ?></button>
		</p>
		<div id="uc-migrate-chunk-progress" class="uc-migrate-progress" hidden>
			<div class="uc-migrate-progress-bar"><span id="uc-migrate-chunk-bar"></span></div>
			<p id="uc-migrate-chunk-status"></p>
		</div>
	</form>
</div>

<div class="uc-migrate-panel">
	<h2><?php esc_html_e( 'Import from server path', 'uc-migrate' ); ?></h2>
	<p>
		<?php
		printf(
			/* translators: %s: exports directory path */
			esc_html__( 'Place a .zip in %s (e.g. via scp), then choose it here.', 'uc-migrate' ),
			'<code>' . esc_html( $exports ) . '</code>'
		);
		?>
	</p>

	<?php if ( empty( $zips ) ) : ?>
		<p><?php esc_html_e( 'No .zip files found in the exports directory yet.', 'uc-migrate' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('This will replace the current database (and optionally wp-content). Continue?');">
			<?php wp_nonce_field( 'uc_migrate_import_path' ); ?>
			<input type="hidden" name="action" value="uc_migrate_import_path" />
			<p>
				<label for="uc-migrate-zip-file"><?php esc_html_e( 'Archive', 'uc-migrate' ); ?></label><br />
				<select name="zip_file" id="uc-migrate-zip-file">
					<?php foreach ( $zips as $zip ) : ?>
						<option value="<?php echo esc_attr( $zip['name'] ); ?>">
							<?php
							echo esc_html(
								sprintf(
									'%s (%s)',
									$zip['name'],
									UC_Migrate_Storage::format_bytes( $zip['size'] )
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="uc-migrate-old-urls"><?php esc_html_e( 'Old URLs (one per line)', 'uc-migrate' ); ?></label><br />
				<textarea id="uc-migrate-old-urls" name="old_urls" rows="3" class="large-text code"><?php echo esc_textarea( $old_hint ); ?></textarea>
			</p>
			<p>
				<label for="uc-migrate-new-url"><?php esc_html_e( 'New URL', 'uc-migrate' ); ?></label><br />
				<input type="url" id="uc-migrate-new-url" name="new_url" class="regular-text code" value="<?php echo esc_attr( $new_url ); ?>" />
			</p>
			<p>
				<label>
					<input type="checkbox" name="swap_files" value="1" checked />
					<?php esc_html_e( 'Restore wp-content files from the archive', 'uc-migrate' ); ?>
				</label>
			</p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Import selected archive', 'uc-migrate' ); ?></button>
			</p>
		</form>
	<?php endif; ?>
</div>

<form id="uc-migrate-import-uploaded-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
	<?php wp_nonce_field( 'uc_migrate_import_uploaded' ); ?>
	<input type="hidden" name="action" value="uc_migrate_import_uploaded" />
	<input type="hidden" name="uploaded_file" id="uc-migrate-uploaded-file" value="" />
	<input type="hidden" name="old_urls" id="uc-migrate-uploaded-old" value="" />
	<input type="hidden" name="new_url" id="uc-migrate-uploaded-new" value="" />
	<input type="hidden" name="swap_files" id="uc-migrate-uploaded-swap" value="1" />
</form>
