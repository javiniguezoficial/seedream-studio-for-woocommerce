<?php
/**
 * Creative Studio page shell (hydrated by admin/assets/js/studio.js).
 *
 * @package SeedreamStudio
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap sdst-wrap">
	<?php \SeedreamStudio\Admin::header( __( 'Creative Studio', 'seedream-studio-for-woocommerce' ), __( 'Turn your product photos into new visuals with Seedream 5.5', 'seedream-studio-for-woocommerce' ) ); ?>
	<hr class="wp-header-end">
	<div id="sdst-studio" class="sdst-app" aria-live="polite">
		<div class="sdst-loading-screen"><span class="sdst-spinner" aria-hidden="true"></span><?php esc_html_e( 'Loading studio…', 'seedream-studio-for-woocommerce' ); ?></div>
	</div>
	<noscript><p><?php esc_html_e( 'Seedream Studio needs JavaScript enabled.', 'seedream-studio-for-woocommerce' ); ?></p></noscript>
</div>
