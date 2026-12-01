<?php
/**
 * Settings page.
 *
 * @package SeedreamStudio
 *
 * @var \SeedreamStudio\Settings    $settings
 * @var \SeedreamStudio\Credentials $credentials
 * @var array<string,mixed>         $diagnostics
 */

use SeedreamStudio\Admin;
use SeedreamStudio\Api_Client;
use SeedreamStudio\Credentials;
use SeedreamStudio\Model_Catalog;
use SeedreamStudio\Settings;

defined( 'ABSPATH' ) || exit;

$sdst_values  = $settings->all();
$sdst_source  = $credentials->source();
$sdst_masked  = $credentials->masked();
$sdst_check   = $settings->last_check();
$sdst_opt     = Settings::OPTION;
$sdst_notice  = isset( $_GET['sdst_notice'] ) ? sanitize_key( wp_unslash( $_GET['sdst_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$sdst_backend = Credentials::cipher_backend();
$sdst_field   = static function ( string $key ) use ( $sdst_opt ): string {
	return $sdst_opt . '[' . $key . ']';
};
?>
<div class="wrap sdst-wrap">
	<?php Admin::header( __( 'Settings', 'seedream-studio-for-woocommerce' ), __( 'Connect your BytePlus ModelArk account and set defaults and limits', 'seedream-studio-for-woocommerce' ) ); ?>
	<hr class="wp-header-end">
	<?php settings_errors( $sdst_opt ); ?>
	<?php if ( 'cleanup_done' === $sdst_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Plugin settings, API key and history were deleted. Images in the media library were kept.', 'seedream-studio-for-woocommerce' ); ?></p></div>
	<?php elseif ( 'cleanup_unconfirmed' === $sdst_notice ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Tick the confirmation box to delete the plugin data.', 'seedream-studio-for-woocommerce' ); ?></p></div>
	<?php endif; ?>

	<div class="sdst-app sdst-settings">
		<div class="sdst-callout is-info">
			<strong><?php esc_html_e( 'Data and costs', 'seedream-studio-for-woocommerce' ); ?></strong>
			<?php esc_html_e( 'Product images and prompts you use are sent to BytePlus (ModelArk) for processing, and every generated image may be billed to your BytePlus account. This plugin is free, unofficial and not affiliated with BytePlus; it has no licences, subscriptions or telemetry.', 'seedream-studio-for-woocommerce' ); ?>
		</div>

		<form method="post" action="options.php" autocomplete="off">
			<?php settings_fields( Settings::GROUP ); ?>

			<section class="sdst-card">
				<header class="sdst-card-head">
					<h2><?php esc_html_e( 'BytePlus ModelArk connection', 'seedream-studio-for-woocommerce' ); ?></h2>
					<span class="sdst-pill <?php echo 'none' === $sdst_source ? 'is-warn' : 'is-ok'; ?>">
						<span class="sdst-dot" aria-hidden="true"></span>
						<?php
						if ( 'constant' === $sdst_source ) {
							esc_html_e( 'Configured in wp-config.php', 'seedream-studio-for-woocommerce' );
						} elseif ( 'database' === $sdst_source ) {
							esc_html_e( 'API key configured', 'seedream-studio-for-woocommerce' );
						} else {
							esc_html_e( 'API key not configured', 'seedream-studio-for-woocommerce' );
						}
						?>
					</span>
				</header>

				<div class="sdst-grid-2">
					<div class="sdst-field">
						<label for="sdst-api-key"><?php esc_html_e( 'API Key', 'seedream-studio-for-woocommerce' ); ?></label>
						<?php if ( 'constant' === $sdst_source ) : ?>
							<input type="text" id="sdst-api-key" class="sdst-input" value="<?php echo esc_attr( $sdst_masked ); ?>" disabled>
							<p class="sdst-help"><?php esc_html_e( 'The key is defined with the SEEDREAM_STUDIO_API_KEY constant, which has priority over the database. Edit wp-config.php to change it.', 'seedream-studio-for-woocommerce' ); ?></p>
						<?php else : ?>
							<input type="password" id="sdst-api-key" class="sdst-input" name="<?php echo esc_attr( Settings::KEY_FIELD ); ?>" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $sdst_masked ? esc_attr( $sdst_masked ) : esc_attr__( 'Paste your ModelArk API key', 'seedream-studio-for-woocommerce' ); ?>">
							<p class="sdst-help">
								<?php
								echo $sdst_masked
									? esc_html__( 'A key is stored. Leave the field empty to keep it, or paste a new key to replace it.', 'seedream-studio-for-woocommerce' )
									: esc_html__( 'Create an API key in the BytePlus console (ModelArk → API Key Management). It is stored encrypted on your server and never sent to the browser.', 'seedream-studio-for-woocommerce' );
								?>
							</p>
							<?php if ( $sdst_masked ) : ?>
								<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( Settings::REMOVE_KEY_FIELD ); ?>" value="1"> <?php esc_html_e( 'Remove the stored API key', 'seedream-studio-for-woocommerce' ); ?></label>
							<?php endif; ?>
							<?php if ( $credentials->decrypt_failed() ) : ?>
								<p class="sdst-help is-error"><?php esc_html_e( 'The stored key cannot be decrypted (the site security keys probably changed). Paste the key again.', 'seedream-studio-for-woocommerce' ); ?></p>
							<?php endif; ?>
							<?php if ( 'none' === $sdst_backend ) : ?>
								<p class="sdst-help is-error"><?php esc_html_e( 'No encryption library (sodium or OpenSSL) is available: the key would be stored only obfuscated. Prefer the wp-config.php constant.', 'seedream-studio-for-woocommerce' ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</div>

					<div class="sdst-field">
						<label for="sdst-model"><?php esc_html_e( 'Seedream model', 'seedream-studio-for-woocommerce' ); ?></label>
						<select id="sdst-model" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'model' ) ); ?>">
							<?php foreach ( Model_Catalog::models() as $sdst_id => $sdst_model ) : ?>
								<option value="<?php echo esc_attr( $sdst_id ); ?>" <?php selected( $sdst_values['model'], $sdst_id ); ?>><?php echo esc_html( $sdst_model['label'] . ' — ' . $sdst_id ); ?></option>
							<?php endforeach; ?>
							<option value="custom" <?php selected( $sdst_values['model'], 'custom' ); ?>><?php esc_html_e( 'Custom inference Endpoint ID (Seedream 5.5)', 'seedream-studio-for-woocommerce' ); ?></option>
						</select>
						<p class="sdst-help"><?php esc_html_e( 'Seedream 5.5 (dola-seedream-5-5-261028) is recommended and selected by default.', 'seedream-studio-for-woocommerce' ); ?></p>
						<input type="text" class="sdst-input sdst-mt" name="<?php echo esc_attr( $sdst_field( 'custom_model' ) ); ?>" value="<?php echo esc_attr( $sdst_values['custom_model'] ); ?>" placeholder="<?php esc_attr_e( 'Endpoint ID, only if your account requires it', 'seedream-studio-for-woocommerce' ); ?>" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,127}">
					</div>
				</div>

				<div class="sdst-field">
					<span class="sdst-label"><?php esc_html_e( 'Endpoint and region', 'seedream-studio-for-woocommerce' ); ?></span>
					<code class="sdst-code"><?php echo esc_html( Api_Client::BASE_URL ); ?></code>
					<p class="sdst-help"><?php esc_html_e( 'This is the only data-plane base URL documented by BytePlus (ap-southeast), so it is fixed and cannot be changed. Requests always use HTTPS with certificate verification.', 'seedream-studio-for-woocommerce' ); ?></p>
				</div>

				<div class="sdst-test">
					<button type="button" class="sdst-btn is-secondary" id="sdst-test-connection" <?php disabled( 'none' === $sdst_source ); ?>>
						<?php esc_html_e( 'Test connection', 'seedream-studio-for-woocommerce' ); ?>
					</button>
					<span class="sdst-help"><?php esc_html_e( 'Uses the ModelArk model list endpoint: it does not generate images and does not consume credits.', 'seedream-studio-for-woocommerce' ); ?></span>
					<div id="sdst-test-result" class="sdst-test-result" aria-live="polite">
						<?php if ( $sdst_check ) : ?>
							<div class="sdst-callout <?php echo ! empty( $sdst_check['ok'] ) ? 'is-success' : 'is-error'; ?>">
								<strong><?php esc_html_e( 'Last check:', 'seedream-studio-for-woocommerce' ); ?></strong>
								<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $sdst_check['time'] ) ); ?> —
								<?php echo esc_html( (string) ( $sdst_check['message'] ?? '' ) ); ?>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<p class="sdst-links">
					<a href="<?php echo esc_url( Admin::CONSOLE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the BytePlus console', 'seedream-studio-for-woocommerce' ); ?> ↗</a>
					<a href="<?php echo esc_url( Admin::DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Seedream 5.5 documentation', 'seedream-studio-for-woocommerce' ); ?> ↗</a>
					<a href="<?php echo esc_url( Admin::API_DOCS ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Image generation API reference', 'seedream-studio-for-woocommerce' ); ?> ↗</a>
				</p>
			</section>

			<section class="sdst-card">
				<header class="sdst-card-head"><h2><?php esc_html_e( 'Generation defaults', 'seedream-studio-for-woocommerce' ); ?></h2></header>
				<div class="sdst-grid-3">
					<div class="sdst-field">
						<label for="sdst-size"><?php esc_html_e( 'Default resolution', 'seedream-studio-for-woocommerce' ); ?></label>
						<select id="sdst-size" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'default_size' ) ); ?>">
							<?php foreach ( Model_Catalog::SIZE_TIERS as $sdst_tier ) : ?>
								<option value="<?php echo esc_attr( $sdst_tier ); ?>" <?php selected( $sdst_values['default_size'], $sdst_tier ); ?>><?php echo esc_html( $sdst_tier ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="sdst-field">
						<label for="sdst-format"><?php esc_html_e( 'Default output format', 'seedream-studio-for-woocommerce' ); ?></label>
						<select id="sdst-format" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'default_output_format' ) ); ?>">
							<option value="png" <?php selected( $sdst_values['default_output_format'], 'png' ); ?>>PNG</option>
							<option value="jpeg" <?php selected( $sdst_values['default_output_format'], 'jpeg' ); ?>>JPEG</option>
						</select>
					</div>
					<div class="sdst-field">
						<label for="sdst-count"><?php esc_html_e( 'Images per generation', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-count" type="number" min="1" max="4" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'images_per_generation' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['images_per_generation'] ); ?>">
						<p class="sdst-help"><?php esc_html_e( 'Seedream 5.5 returns one image per request, so each extra image is an extra billed request.', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
				</div>
				<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( $sdst_field( 'watermark' ) ); ?>" value="1" <?php checked( ! empty( $sdst_values['watermark'] ) ); ?>> <?php esc_html_e( 'Add the BytePlus “AI generated” watermark (API default: enabled)', 'seedream-studio-for-woocommerce' ); ?></label>
				<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( $sdst_field( 'safety_identifier' ) ); ?>" value="1" <?php checked( ! empty( $sdst_values['safety_identifier'] ) ); ?>> <?php esc_html_e( 'Send an anonymous hashed user identifier (safety_identifier), as recommended by BytePlus to detect abuse', 'seedream-studio-for-woocommerce' ); ?></label>
			</section>

			<section class="sdst-card">
				<header class="sdst-card-head"><h2><?php esc_html_e( 'Costs and limits', 'seedream-studio-for-woocommerce' ); ?></h2></header>
				<div class="sdst-grid-3">
					<div class="sdst-field">
						<label for="sdst-cost"><?php esc_html_e( 'Estimated cost per image', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-cost" type="text" inputmode="decimal" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'cost_per_image' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['cost_per_image'] ); ?>" placeholder="0.00">
						<p class="sdst-help"><?php esc_html_e( 'Enter the price from your BytePlus pricing page. Used only for local estimates; the plugin cannot read real billing.', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
					<div class="sdst-field">
						<label for="sdst-currency"><?php esc_html_e( 'Currency (ISO code)', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-currency" type="text" maxlength="3" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'currency' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['currency'] ); ?>">
					</div>
					<div class="sdst-field">
						<label for="sdst-daily"><?php esc_html_e( 'Daily image limit', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-daily" type="number" min="0" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'daily_image_limit' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['daily_image_limit'] ); ?>">
						<p class="sdst-help"><?php esc_html_e( 'Maximum images requested per day from this site (0 = no limit). Layers count as images.', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
					<div class="sdst-field">
						<label for="sdst-batch-max"><?php esc_html_e( 'Max products per batch', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-batch-max" type="number" min="1" max="500" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'batch_max_products' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['batch_max_products'] ); ?>">
					</div>
					<div class="sdst-field">
						<label for="sdst-batch-img"><?php esc_html_e( 'Max images per product in batches', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-batch-img" type="number" min="1" max="4" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'batch_max_images_per_product' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['batch_max_images_per_product'] ); ?>">
					</div>
					<div class="sdst-field">
						<label for="sdst-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-timeout" type="number" min="30" max="600" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'request_timeout' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['request_timeout'] ); ?>">
					</div>
					<div class="sdst-field">
						<label for="sdst-layer-def"><?php esc_html_e( 'Default images per layer decomposition', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-layer-def" type="number" min="2" max="100" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'layer_max_images' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['layer_max_images'] ); ?>">
						<p class="sdst-help"><?php esc_html_e( 'Base image + layers. Conservative default: 5.', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
					<div class="sdst-field">
						<label for="sdst-layer-max"><?php esc_html_e( 'Maximum images per layer decomposition', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-layer-max" type="number" min="2" max="100" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'layer_hard_limit' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['layer_hard_limit'] ); ?>">
						<p class="sdst-help"><?php esc_html_e( 'The API accepts up to 100 (1 base + 99 layers).', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
				</div>
			</section>

			<section class="sdst-card">
				<header class="sdst-card-head"><h2><?php esc_html_e( 'Product images and storage', 'seedream-studio-for-woocommerce' ); ?></h2></header>
				<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( $sdst_field( 'allow_auto_featured' ) ); ?>" value="1" <?php checked( ! empty( $sdst_values['allow_auto_featured'] ) ); ?>> <?php esc_html_e( 'Allow batches to replace the main product image automatically (off by default; originals are kept and can be restored)', 'seedream-studio-for-woocommerce' ); ?></label>
				<div class="sdst-grid-3">
					<div class="sdst-field">
						<label for="sdst-retention"><?php esc_html_e( 'Keep history for (days)', 'seedream-studio-for-woocommerce' ); ?></label>
						<input id="sdst-retention" type="number" min="0" class="sdst-input" name="<?php echo esc_attr( $sdst_field( 'history_retention_days' ) ); ?>" value="<?php echo esc_attr( (string) $sdst_values['history_retention_days'] ); ?>">
						<p class="sdst-help"><?php esc_html_e( '0 = forever. Only history rows are purged; images stay in the media library.', 'seedream-studio-for-woocommerce' ); ?></p>
					</div>
				</div>
				<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( $sdst_field( 'debug_logging' ) ); ?>" value="1" <?php checked( ! empty( $sdst_values['debug_logging'] ) ); ?>> <?php esc_html_e( 'Debug logging in WooCommerce → Status → Logs (never logs keys, headers or images)', 'seedream-studio-for-woocommerce' ); ?></label>
				<label class="sdst-check"><input type="checkbox" name="<?php echo esc_attr( $sdst_field( 'delete_data_on_uninstall' ) ); ?>" value="1" <?php checked( ! empty( $sdst_values['delete_data_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete settings, API key and history when the plugin is uninstalled (generated images are never deleted)', 'seedream-studio-for-woocommerce' ); ?></label>
			</section>

			<p class="sdst-actions"><button type="submit" class="sdst-btn is-primary"><?php esc_html_e( 'Save settings', 'seedream-studio-for-woocommerce' ); ?></button></p>
		</form>

		<section class="sdst-card">
			<header class="sdst-card-head"><h2><?php esc_html_e( 'System diagnostics', 'seedream-studio-for-woocommerce' ); ?></h2></header>
			<?php
			$sdst_memory = (string) ini_get( 'memory_limit' );
			$sdst_rows   = array(
				array( __( 'Action Scheduler', 'seedream-studio-for-woocommerce' ), $diagnostics['scheduler_available'], $diagnostics['scheduler_available'] ? __( 'Available', 'seedream-studio-for-woocommerce' ) : __( 'Missing', 'seedream-studio-for-woocommerce' ) ),
				array( __( 'Background queue', 'seedream-studio-for-woocommerce' ), 0 === (int) $diagnostics['past_due_actions'], 0 === (int) $diagnostics['past_due_actions'] ? __( 'Running normally', 'seedream-studio-for-woocommerce' ) : __( 'Tasks are overdue: WP-Cron or Action Scheduler may not be running', 'seedream-studio-for-woocommerce' ) ),
				array( 'WP-Cron', ! $diagnostics['wp_cron_disabled'], $diagnostics['wp_cron_disabled'] ? __( 'Disabled (DISABLE_WP_CRON): make sure a real cron job calls wp-cron.php', 'seedream-studio-for-woocommerce' ) : __( 'Enabled', 'seedream-studio-for-woocommerce' ) ),
				array( 'PHP', version_compare( PHP_VERSION, '8.1', '>=' ), PHP_VERSION ),
				array( __( 'PHP memory limit', 'seedream-studio-for-woocommerce' ), wp_convert_hr_to_bytes( $sdst_memory ) <= 0 || wp_convert_hr_to_bytes( $sdst_memory ) >= 128 * MB_IN_BYTES, $sdst_memory ),
				array( __( 'Image library', 'seedream-studio-for-woocommerce' ), wp_image_editor_supports( array( 'mime_type' => 'image/png' ) ), wp_image_editor_supports( array( 'mime_type' => 'image/png' ) ) ? __( 'GD or Imagick available', 'seedream-studio-for-woocommerce' ) : __( 'Missing', 'seedream-studio-for-woocommerce' ) ),
				array( __( 'ZIP export', 'seedream-studio-for-woocommerce' ), class_exists( 'ZipArchive' ), class_exists( 'ZipArchive' ) ? __( 'Available', 'seedream-studio-for-woocommerce' ) : __( 'PHP Zip extension missing', 'seedream-studio-for-woocommerce' ) ),
				array( __( 'Key encryption', 'seedream-studio-for-woocommerce' ), 'none' !== $sdst_backend, 'sodium' === $sdst_backend ? 'XChaCha20-Poly1305 (sodium)' : ( 'openssl' === $sdst_backend ? 'AES-256-GCM (OpenSSL)' : __( 'Unavailable', 'seedream-studio-for-woocommerce' ) ) ),
			);
			?>
			<ul class="sdst-diag">
				<?php foreach ( $sdst_rows as [ $sdst_label, $sdst_ok, $sdst_text ] ) : ?>
					<li class="<?php echo $sdst_ok ? 'is-ok' : 'is-warn'; ?>"><span class="sdst-dot" aria-hidden="true"></span><strong><?php echo esc_html( $sdst_label ); ?></strong><span><?php echo esc_html( (string) $sdst_text ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<p class="sdst-links"><a href="<?php echo esc_url( $diagnostics['scheduled_actions_url'] ); ?>"><?php esc_html_e( 'View scheduled actions', 'seedream-studio-for-woocommerce' ); ?></a></p>
		</section>

		<section class="sdst-card is-danger">
			<header class="sdst-card-head"><h2><?php esc_html_e( 'Delete plugin data', 'seedream-studio-for-woocommerce' ); ?></h2></header>
			<p><?php esc_html_e( 'Deletes the settings, the stored API key, the generation history and statistics. Products, original photos and generated images in the media library are not deleted.', 'seedream-studio-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="seedream_studio_cleanup">
				<?php wp_nonce_field( 'sdst_cleanup' ); ?>
				<label class="sdst-check"><input type="checkbox" name="sdst_confirm_cleanup" value="1"> <?php esc_html_e( 'I understand this cannot be undone', 'seedream-studio-for-woocommerce' ); ?></label>
				<button type="submit" class="sdst-btn is-danger"><?php esc_html_e( 'Delete plugin data', 'seedream-studio-for-woocommerce' ); ?></button>
			</form>
		</section>
	</div>
</div>
