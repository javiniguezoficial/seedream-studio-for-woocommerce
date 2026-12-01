<?php
/**
 * Plugin Name:       Seedream Studio for WooCommerce
 * Description:       Generate product photos, lifestyle scenes, transparent PNGs, layer decompositions and ad creatives for your WooCommerce products with the official BytePlus ModelArk Seedream 5.5 API (bring your own API key). Unofficial, not affiliated with BytePlus.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Tested up to:      7.1
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Javier Iñiguez
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seedream-studio-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 *
 * @package SeedreamStudio
 */

defined( 'ABSPATH' ) || exit;

define( 'SEEDREAM_STUDIO_VERSION', '1.0.1' );
define( 'SEEDREAM_STUDIO_DB_VERSION', '1' );
define( 'SEEDREAM_STUDIO_FILE', __FILE__ );
define( 'SEEDREAM_STUDIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEEDREAM_STUDIO_URL', plugin_dir_url( __FILE__ ) );
define( 'SEEDREAM_STUDIO_BASENAME', plugin_basename( __FILE__ ) );
define( 'SEEDREAM_STUDIO_SLUG', 'seedream-studio-for-woocommerce' );
define( 'SEEDREAM_STUDIO_MIN_PHP', '8.1' );

if ( version_compare( PHP_VERSION, SEEDREAM_STUDIO_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: minimum PHP version. */
					__( 'Seedream Studio for WooCommerce requires PHP %s or newer. The plugin is inactive.', 'seedream-studio-for-woocommerce' ),
					SEEDREAM_STUDIO_MIN_PHP
				)
			) . '</p></div>';
		}
	);
	return;
}

/**
 * PSR-4-like autoloader mapping SeedreamStudio\Foo_Bar to includes/class-foo-bar.php.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'SeedreamStudio\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = SEEDREAM_STUDIO_DIR . 'includes/class-' . strtolower( str_replace( array( '_', '\\' ), array( '-', '/' ), $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'SeedreamStudio\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SeedreamStudio\\Installer', 'deactivate' ) );

// Declare compatibility with WooCommerce High-Performance Order Storage (the plugin never touches orders).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'SeedreamStudio\\Plugin', 'boot' ), 20 );
