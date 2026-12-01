<?php
/**
 * Media library and product image management.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Imports generated files as attachments and manages product images with explicit actions only.
 * Original product photos are never deleted or modified.
 */
class Media_Manager {

	public const META_GENERATED        = '_seedream_studio_generated';
	public const META_PRODUCT          = '_seedream_studio_product_id';
	public const META_JOB              = '_seedream_studio_job_id';
	public const META_SOURCE           = '_seedream_studio_source_id';
	public const META_PROMPT           = '_seedream_studio_prompt';
	public const META_MODEL            = '_seedream_studio_model';
	public const META_MODE             = '_seedream_studio_mode';
	public const META_MARKETING        = '_seedream_studio_marketing';
	public const META_CREATED          = '_seedream_studio_created';
	public const META_ORIGINAL_IMAGE   = '_seedream_studio_original_image_id';
	public const META_ORIGINAL_GALLERY = '_seedream_studio_original_gallery';

	/**
	 * Results repository.
	 *
	 * @var Result_Repository
	 */
	private Result_Repository $results;

	/**
	 * Constructor.
	 *
	 * @param Result_Repository $results Results.
	 */
	public function __construct( Result_Repository $results ) {
		$this->results = $results;
		add_action( 'delete_attachment', array( $this, 'on_delete_attachment' ) );
	}

	/**
	 * Keeps the results table consistent when media is deleted from the library.
	 *
	 * @param int $attachment_id Attachment.
	 */
	public function on_delete_attachment( $attachment_id ): void {
		if ( get_post_meta( (int) $attachment_id, self::META_GENERATED, true ) ) {
			$this->results->delete_by_attachment( (int) $attachment_id );
		}
	}

	/**
	 * Imports a validated temp file into the media library.
	 *
	 * @param array{path:string,mime:string,width:int,height:int,bytes:int} $file  Validated file.
	 * @param int                                                           $product_id Product (post_parent).
	 * @param array<string,mixed>                                           $meta  job_id, source_id, prompt, model, mode, label.
	 * @return int Attachment ID.
	 * @throws Api_Exception On failure (temp file removed).
	 */
	public function import( array $file, int $product_id, array $meta ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$product = wc_get_product( $product_id );
		$base    = $product ? sanitize_title( $product->get_name() ) : 'image';
		$base    = substr( $base, 0, 60 );
		$ext     = 'image/png' === $file['mime'] ? 'png' : ( 'image/webp' === $file['mime'] ? 'webp' : 'jpg' );
		$suffix  = sanitize_file_name( (string) ( $meta['label'] ?? 'result' ) );
		$name    = sanitize_file_name( sprintf( '%s-seedream-%s-%d.%s', $base, $suffix, (int) ( $meta['job_id'] ?? 0 ), $ext ) );

		$title = $product
			? sprintf(
				/* translators: 1: product name, 2: generation mode label. */
				__( '%1$s — Seedream %2$s', 'seedream-studio-for-woocommerce' ),
				wp_strip_all_tags( $product->get_name() ),
				(string) ( $meta['mode_label'] ?? '' )
			)
			: __( 'Seedream result', 'seedream-studio-for-woocommerce' );

		$file_array = array(
			'name'     => $name,
			'tmp_name' => $file['path'],
		);

		wp_raise_memory_limit( 'image' );
		$attachment_id = media_handle_sideload( $file_array, $product_id, $title );

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $file['path'] );
			throw new Api_Exception(
				__( 'The image was generated but could not be saved in the media library. Check the uploads folder permissions and free disk space.', 'seedream-studio-for-woocommerce' ),
				'storage',
				array( 'detail' => $attachment_id->get_error_message() )
			);
		}

		$attachment_id = (int) $attachment_id;
		update_post_meta( $attachment_id, self::META_GENERATED, 1 );
		update_post_meta( $attachment_id, self::META_PRODUCT, $product_id );
		update_post_meta( $attachment_id, self::META_JOB, (int) ( $meta['job_id'] ?? 0 ) );
		update_post_meta( $attachment_id, self::META_SOURCE, (int) ( $meta['source_id'] ?? 0 ) );
		update_post_meta( $attachment_id, self::META_PROMPT, wp_slash( (string) ( $meta['prompt'] ?? '' ) ) );
		update_post_meta( $attachment_id, self::META_MODEL, (string) ( $meta['model'] ?? '' ) );
		update_post_meta( $attachment_id, self::META_MODE, (string) ( $meta['mode'] ?? '' ) );
		update_post_meta( $attachment_id, self::META_CREATED, time() );
		if ( $product ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_strip_all_tags( $product->get_name() ) );
		}

		return $attachment_id;
	}

	/**
	 * Image info for the UI (URLs only, never file paths).
	 *
	 * @param int    $attachment_id Attachment.
	 * @param string $role          featured|gallery|generated|original.
	 * @return array<string,mixed>|null
	 */
	public static function image_payload( int $attachment_id, string $role = '' ): ?array {
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		$full = wp_get_attachment_image_url( $attachment_id, 'full' );
		if ( ! $full ) {
			return null;
		}
		return array(
			'id'        => $attachment_id,
			'role'      => $role,
			'thumb'     => (string) wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			'medium'    => (string) wp_get_attachment_image_url( $attachment_id, 'medium_large' ),
			'full'      => (string) $full,
			'width'     => (int) ( $meta['width'] ?? 0 ),
			'height'    => (int) ( $meta['height'] ?? 0 ),
			'mime'      => (string) get_post_mime_type( $attachment_id ),
			'generated' => (bool) get_post_meta( $attachment_id, self::META_GENERATED, true ),
			'title'     => wp_strip_all_tags( get_the_title( $attachment_id ) ),
		);
	}

	/**
	 * Whether an attachment was created by this plugin.
	 *
	 * @param int $attachment_id Attachment.
	 */
	public static function is_generated( int $attachment_id ): bool {
		return (bool) get_post_meta( $attachment_id, self::META_GENERATED, true );
	}

	/**
	 * Saves the original featured image and gallery once, before the first change.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function remember_original( \WC_Product $product ): void {
		$id = $product->get_id();
		if ( '' === get_post_meta( $id, self::META_ORIGINAL_IMAGE, true ) ) {
			update_post_meta( $id, self::META_ORIGINAL_IMAGE, (int) $product->get_image_id() );
			update_post_meta( $id, self::META_ORIGINAL_GALLERY, array_map( 'intval', $product->get_gallery_image_ids() ) );
		}
	}

	/**
	 * Sets a generated image as the product's featured image (explicit user action).
	 *
	 * @param int $product_id    Product.
	 * @param int $attachment_id Attachment.
	 * @return true|\WP_Error
	 */
	public function set_featured( int $product_id, int $attachment_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'sdst_invalid', __( 'Invalid product or image.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->remember_original( $product );
		$product->set_image_id( $attachment_id );
		$product->save();
		return true;
	}

	/**
	 * Adds an image to the product gallery (explicit user action).
	 *
	 * @param int $product_id    Product.
	 * @param int $attachment_id Attachment.
	 * @return true|\WP_Error
	 */
	public function add_to_gallery( int $product_id, int $attachment_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'sdst_invalid', __( 'Invalid product or image.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->remember_original( $product );
		$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
		if ( ! in_array( $attachment_id, $gallery, true ) ) {
			$gallery[] = $attachment_id;
			$product->set_gallery_image_ids( $gallery );
			$product->save();
		}
		return true;
	}

	/**
	 * Removes an image from the gallery.
	 *
	 * @param int $product_id    Product.
	 * @param int $attachment_id Attachment.
	 */
	public function remove_from_gallery( int $product_id, int $attachment_id ): void {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		$gallery = array_values( array_diff( array_map( 'intval', $product->get_gallery_image_ids() ), array( $attachment_id ) ) );
		$product->set_gallery_image_ids( $gallery );
		$product->save();
	}

	/**
	 * Restores the original featured image and gallery saved before the first change.
	 *
	 * @param int $product_id Product.
	 * @return true|\WP_Error
	 */
	public function restore_original( int $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'sdst_invalid', __( 'Invalid product.', 'seedream-studio-for-woocommerce' ) );
		}
		$stored = get_post_meta( $product_id, self::META_ORIGINAL_IMAGE, true );
		if ( '' === $stored ) {
			return new \WP_Error( 'sdst_no_original', __( 'This product images were never changed by Seedream Studio, so there is nothing to restore.', 'seedream-studio-for-woocommerce' ) );
		}
		$image   = (int) $stored;
		$gallery = get_post_meta( $product_id, self::META_ORIGINAL_GALLERY, true );
		$gallery = is_array( $gallery ) ? array_values( array_filter( array_map( 'intval', $gallery ), 'wp_attachment_is_image' ) ) : array();

		$product->set_image_id( $image && wp_attachment_is_image( $image ) ? $image : '' );
		$product->set_gallery_image_ids( $gallery );
		$product->save();
		return true;
	}

	/**
	 * Whether the attachment is currently used as the product image or in its gallery.
	 *
	 * @param int $product_id    Product.
	 * @param int $attachment_id Attachment.
	 */
	public function is_in_use( int $product_id, int $attachment_id ): bool {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}
		return (int) $product->get_image_id() === $attachment_id || in_array( $attachment_id, array_map( 'intval', $product->get_gallery_image_ids() ), true );
	}

	/**
	 * Permanently deletes a generated attachment (never originals).
	 *
	 * @param int $attachment_id Attachment.
	 * @return true|\WP_Error
	 */
	public function delete_generated( int $attachment_id ) {
		if ( ! self::is_generated( $attachment_id ) ) {
			return new \WP_Error( 'sdst_not_generated', __( 'Only images created by Seedream Studio can be deleted from here. Original photos are never deleted.', 'seedream-studio-for-woocommerce' ) );
		}
		$product_id = (int) get_post_meta( $attachment_id, self::META_PRODUCT, true );
		if ( $product_id && $this->is_in_use( $product_id, $attachment_id ) ) {
			return new \WP_Error( 'sdst_in_use', __( 'This image is currently used by the product (main image or gallery). Restore the original or remove it from the gallery first.', 'seedream-studio-for-woocommerce' ) );
		}
		if ( ! current_user_can( 'delete_post', $attachment_id ) ) {
			return new \WP_Error( 'sdst_forbidden', __( 'You are not allowed to delete this image.', 'seedream-studio-for-woocommerce' ) );
		}
		wp_delete_attachment( $attachment_id, true );
		return true;
	}
}
