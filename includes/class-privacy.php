<?php
/**
 * Privacy policy suggestion.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Adds suggested text to Settings → Privacy → Policy Guide.
 */
class Privacy {

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Registers the suggested privacy policy text.
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p>' . esc_html__( 'This store uses Seedream Studio for WooCommerce in its administration area to create product images with the BytePlus ModelArk API. When a store administrator generates an image, the product photo used as reference and the text instructions (prompt) are sent to BytePlus (BytePlus Pte. Ltd.) for processing. Customer data is not sent.', 'seedream-studio-for-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If enabled, a non-reversible hashed identifier of the store user who made the request is also sent, as recommended by BytePlus for abuse prevention. Processing by BytePlus is governed by the BytePlus terms and privacy policy published on byteplus.com.', 'seedream-studio-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Seedream Studio for WooCommerce', 'seedream-studio-for-woocommerce' ), wp_kses_post( $content ) );
	}
}
