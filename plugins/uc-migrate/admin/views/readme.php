<?php
/**
 * README tab view.
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="uc-migrate-panel uc-migrate-readme">
	<?php echo UC_Migrate_Admin::readme_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markdown_to_html() escapes text before adding tags. ?>
</div>
