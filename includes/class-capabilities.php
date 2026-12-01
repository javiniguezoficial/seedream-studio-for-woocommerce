<?php
/**
 * Capability helpers.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Central place for every authorization decision.
 *
 * Defaults map to WooCommerce capabilities so Shop Managers can use the studio while API
 * configuration stays restricted to administrators. All of them are filterable.
 */
final class Capabilities {

	/**
	 * Capability to open the Studio, Batch and History pages.
	 */
	public static function studio_cap(): string {
		return (string) apply_filters( 'seedream_studio_capability', 'edit_products' );
	}

	/**
	 * Capability to run batches.
	 */
	public static function batch_cap(): string {
		return (string) apply_filters( 'seedream_studio_batch_capability', 'manage_woocommerce' );
	}

	/**
	 * Capability to manage API settings and credentials.
	 */
	public static function settings_cap(): string {
		return (string) apply_filters( 'seedream_studio_settings_capability', 'manage_options' );
	}

	/**
	 * Capability to export statistics.
	 */
	public static function export_cap(): string {
		return (string) apply_filters( 'seedream_studio_export_capability', 'manage_woocommerce' );
	}

	/**
	 * Can the current user use the studio at all?
	 */
	public static function can_use_studio(): bool {
		return current_user_can( self::studio_cap() ) && current_user_can( 'upload_files' );
	}

	/**
	 * Can the current user run batches?
	 */
	public static function can_batch(): bool {
		return self::can_use_studio() && current_user_can( self::batch_cap() );
	}

	/**
	 * Can the current user manage settings?
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( self::settings_cap() );
	}

	/**
	 * Can the current user export history?
	 */
	public static function can_export(): bool {
		return current_user_can( self::export_cap() );
	}

	/**
	 * Per-product check: the user must be able to edit this specific product.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function can_edit_product( int $product_id ): bool {
		if ( $product_id <= 0 || ! self::can_use_studio() ) {
			return false;
		}
		$post = get_post( $product_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return false;
		}
		return current_user_can( 'edit_post', $product_id );
	}

	/**
	 * Per-attachment read check (reference images).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function can_use_attachment( int $attachment_id ): bool {
		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		return current_user_can( 'read_post', $attachment_id ) || current_user_can( 'edit_post', $attachment_id );
	}
}
