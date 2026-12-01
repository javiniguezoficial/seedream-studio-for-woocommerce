<?php
/**
 * Batch processing page shell (hydrated by admin/assets/js/batch.js).
 *
 * @package SeedreamStudio
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap sdst-wrap">
	<?php \SeedreamStudio\Admin::header( __( 'Batch Processing', 'seedream-studio-for-woocommerce' ), __( 'Generate images for several products with a persistent background queue', 'seedream-studio-for-woocommerce' ) ); ?>
	<hr class="wp-header-end">
	<div id="sdst-batch" class="sdst-app" aria-live="polite">
		<div class="sdst-loading-screen"><span class="sdst-spinner" aria-hidden="true"></span><?php esc_html_e( 'Loading…', 'seedream-studio-for-woocommerce' ); ?></div>
	</div>
	<noscript><p><?php esc_html_e( 'Seedream Studio needs JavaScript enabled.', 'seedream-studio-for-woocommerce' ); ?></p></noscript>
</div>
