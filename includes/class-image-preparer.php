<?php
/**
 * Converts media library images into validated Base64 data URIs for the API.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Reference image preparation. The Base64 payload only lives in memory for the duration of the
 * request; it is never stored in the database or logs.
 */
class Image_Preparer {

	/** Long edge used when a reference must be downscaled (outputs are ≤ ~3K anyway). */
	public const MAX_EDGE = 2880;

	/** Files above this size are re-encoded to keep requests and memory reasonable. */
	public const TARGET_BYTES = 8388608; // 8 MB.

	/**
	 * Prepares a reference image.
	 *
	 * @param int  $attachment_id Attachment.
	 * @param bool $for_layers    Layer decomposition scenario (png/jpeg only, ≥ 512×512 px total).
	 * @return array{data_uri:string,mime:string,width:int,height:int,bytes:int}
	 * @throws Api_Exception On invalid input.
	 */
	public function prepare( int $attachment_id, bool $for_layers = false ): array {
		$path = $this->resolve_path( $attachment_id );

		$mime = (string) wp_get_image_mime( $path );
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $mime || ! is_array( $info ) ) {
			throw new Api_Exception( __( 'The reference image could not be read. It may be corrupted or in an unsupported format.', 'seedream-studio-for-woocommerce' ), 'input' );
		}
		$width  = (int) $info[0];
		$height = (int) $info[1];
		$bytes  = (int) filesize( $path );

		$error = Model_Catalog::check_input_dimensions( $width, $height, $for_layers );
		if ( null !== $error ) {
			throw new Api_Exception( $this->dimension_message( $error, $for_layers ), 'input' );
		}

		$allowed      = $for_layers ? Model_Catalog::LAYER_INPUT_MIME : Model_Catalog::GENERATION_INPUT_MIME;
		$needs_conv   = ! in_array( $mime, $allowed, true );
		$needs_shrink = $bytes > self::TARGET_BYTES || max( $width, $height ) > self::MAX_EDGE || ( $width * $height ) > Model_Catalog::MAX_INPUT_PIXELS;

		$temp = '';
		if ( $needs_conv || $needs_shrink ) {
			$temp = $this->reencode( $path, $mime, $needs_shrink );
			$path = $temp;
			$mime = (string) wp_get_image_mime( $path );
			$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $info ) ) {
				wp_delete_file( $temp );
				throw new Api_Exception( __( 'The reference image could not be converted.', 'seedream-studio-for-woocommerce' ), 'input' );
			}
			$width  = (int) $info[0];
			$height = (int) $info[1];
			$bytes  = (int) filesize( $path );
		}

		if ( $bytes > Model_Catalog::MAX_INPUT_BYTES ) {
			if ( $temp ) {
				wp_delete_file( $temp );
			}
			throw new Api_Exception( __( 'The reference image is larger than 30 MB, the maximum accepted by BytePlus.', 'seedream-studio-for-woocommerce' ), 'input' );
		}

		$this->assert_memory( $bytes );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( $path );
		if ( $temp ) {
			wp_delete_file( $temp );
		}
		if ( false === $raw ) {
			throw new Api_Exception( __( 'The reference image could not be read from disk.', 'seedream-studio-for-woocommerce' ), 'input' );
		}

		$format = strtolower( substr( $mime, 6 ) ); // Lowercase format, as required by the API.
		$uri    = 'data:image/' . $format . ';base64,' . base64_encode( $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		unset( $raw );

		return array(
			'data_uri' => $uri,
			'mime'     => $mime,
			'width'    => $width,
			'height'   => $height,
			'bytes'    => $bytes,
		);
	}

	/**
	 * Resolves the attachment file and guards against path traversal.
	 *
	 * @param int $attachment_id Attachment.
	 * @throws Api_Exception When the file is missing or outside uploads.
	 */
	public function resolve_path( int $attachment_id ): string {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! wp_attachment_is_image( $attachment_id ) ) {
			throw new Api_Exception( __( 'The selected reference image does not exist in the media library.', 'seedream-studio-for-woocommerce' ), 'input' );
		}
		$real    = realpath( $file );
		$uploads = wp_upload_dir( null, false );
		$base    = realpath( (string) $uploads['basedir'] );
		if ( false === $real || false === $base || ! str_starts_with( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) ) || ! is_readable( $real ) ) {
			throw new Api_Exception( __( 'The reference image file is not accessible on the server.', 'seedream-studio-for-woocommerce' ), 'input' );
		}
		return $real;
	}

	/**
	 * Re-encodes (and optionally downsizes) an image into a temp PNG/JPEG file.
	 *
	 * @param string $path   Source path.
	 * @param string $mime   Source MIME.
	 * @param bool   $shrink Whether to cap the long edge.
	 * @throws Api_Exception When no image editor is available.
	 */
	private function reencode( string $path, string $mime, bool $shrink ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() is not loaded in REST/cron requests.
		wp_raise_memory_limit( 'image' );
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			throw new Api_Exception( __( 'The server has no image library (GD or Imagick) able to process the reference image.', 'seedream-studio-for-woocommerce' ), 'input', array( 'detail' => $editor->get_error_message() ) );
		}
		if ( $shrink ) {
			$size = $editor->get_size();
			if ( max( (int) $size['width'], (int) $size['height'] ) > self::MAX_EDGE ) {
				$editor->resize( self::MAX_EDGE, self::MAX_EDGE, false );
			}
		}
		// PNG keeps transparency; everything else becomes high-quality JPEG.
		$target = in_array( $mime, array( 'image/png', 'image/webp', 'image/gif' ), true ) ? 'image/png' : 'image/jpeg';
		$editor->set_quality( 90 );
		$temp = wp_tempnam( 'sdst-ref' );
		$ext  = 'image/png' === $target ? '.png' : '.jpg';
		wp_delete_file( $temp );
		$saved = $editor->save( $temp . $ext, $target );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			throw new Api_Exception( __( 'The reference image could not be converted.', 'seedream-studio-for-woocommerce' ), 'input' );
		}
		return (string) $saved['path'];
	}

	/**
	 * Ensures enough PHP memory for Base64 + JSON encoding (≈ 4× the file size).
	 *
	 * @param int $bytes File size.
	 * @throws Api_Exception When memory is insufficient.
	 */
	public function assert_memory( int $bytes ): void {
		wp_raise_memory_limit( 'admin' );
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return; // Unlimited.
		}
		$needed = (int) ( $bytes * 4.2 ) + 16 * MB_IN_BYTES;
		if ( memory_get_usage( true ) + $needed > $limit ) {
			throw new Api_Exception( __( 'The server does not have enough PHP memory to send this reference image. Use a smaller image or increase WP_MAX_MEMORY_LIMIT.', 'seedream-studio-for-woocommerce' ), 'memory' );
		}
	}

	/**
	 * Message for dimension errors.
	 *
	 * @param string $error      Error key.
	 * @param bool   $for_layers Layer scenario.
	 */
	private function dimension_message( string $error, bool $for_layers ): string {
		if ( 'bad_ratio' === $error ) {
			return __( 'The reference image aspect ratio must be between 1:16 and 16:1.', 'seedream-studio-for-woocommerce' );
		}
		if ( 'too_small' === $error ) {
			return $for_layers
				? __( 'Layer decomposition needs an image of at least 512×512 pixels in total area.', 'seedream-studio-for-woocommerce' )
				: __( 'The reference image is too small (each side must be larger than 14 pixels).', 'seedream-studio-for-woocommerce' );
		}
		return __( 'The reference image dimensions could not be determined.', 'seedream-studio-for-woocommerce' );
	}
}
