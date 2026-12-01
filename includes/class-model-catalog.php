<?php
/**
 * Documented models, capabilities and parameter rules.
 *
 * Source: https://docs.byteplus.com/en/docs/ModelArk/seedream-5-5 and
 * https://docs.byteplus.com/en/docs/ModelArk/image-generation-api (checked 2026-12-01).
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Static catalog. Values are deliberately limited to what the official docs state.
 */
final class Model_Catalog {

	public const DEFAULT_MODEL = 'dola-seedream-5-5-261028';

	public const SIZE_TIERS       = array( '1K', '1.5K', '2K' );
	public const LAYER_SIZE_TIERS = array( 'auto', '1K', '1.5K', '2K' );

	/** Output pixel range for WxH sizes on Seedream 5.5. */
	public const MIN_OUTPUT_PIXELS = 921600;
	public const MAX_OUTPUT_PIXELS = 8294400;

	/** Input constraints. */
	public const MAX_INPUT_BYTES        = 31457280; // 30 MB.
	public const MAX_INPUT_PIXELS       = 36000000;
	public const MIN_INPUT_PIXELS       = 196;
	public const MIN_LAYER_INPUT_PIXELS = 262144;
	public const MAX_REFERENCE_IMAGES   = 10;

	/** Layer decomposition max_images range (Seedream 5.5). */
	public const LAYER_MIN_IMAGES = 2;
	public const LAYER_MAX_IMAGES = 100;

	/** Prompt length guard (docs recommend ≤ 600 English words). */
	public const MAX_PROMPT_CHARS = 4000;

	/**
	 * Generation input formats accepted by the API.
	 */
	public const GENERATION_INPUT_MIME = array( 'image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/tiff', 'image/gif', 'image/heic', 'image/heif' );

	/**
	 * Layer decomposition input formats.
	 */
	public const LAYER_INPUT_MIME = array( 'image/png', 'image/jpeg' );

	/**
	 * Documented models.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function models(): array {
		return array(
			'dola-seedream-5-5-261028'       => array(
				'label'             => 'Seedream 5.5',
				'text_to_rgba'      => true,
				'image_to_rgba'     => true,
				'rgba_needs_alpha'  => false,
				'layer_max_layers'  => 99,
				'layer_max_images'  => true,
				'text_recognition'  => true,
				'max_output_pixels' => 8294400,
				'background_values' => array( 'auto', 'transparent', 'opaque' ),
			),
			'dola-seedream-5-0-pro-260628'   => array(
				'label'             => 'Seedream 5.0 pro',
				'text_to_rgba'      => false,
				'image_to_rgba'     => true,
				'rgba_needs_alpha'  => true,
				'layer_max_layers'  => 16,
				'layer_max_images'  => false,
				'text_recognition'  => false,
				'max_output_pixels' => 4624220,
				'background_values' => array( 'transparent', 'opaque' ),
			),
			'dola-seedream-5-0-flash-260915' => array(
				'label'             => 'Seedream 5.0 flash',
				'text_to_rgba'      => false,
				'image_to_rgba'     => true,
				'rgba_needs_alpha'  => true,
				'layer_max_layers'  => 16,
				'layer_max_images'  => false,
				'text_recognition'  => false,
				'max_output_pixels' => 4624220,
				'background_values' => array( 'transparent', 'opaque' ),
			),
		);
	}

	/**
	 * Capability profile.
	 *
	 * @param string $model Model ID.
	 * @return array<string,mixed>
	 */
	public static function profile( string $model ): array {
		$models = self::models();
		return $models[ $model ] ?? $models[ self::DEFAULT_MODEL ];
	}

	/**
	 * Whether the model is one of the documented ones.
	 *
	 * @param string $model Model ID.
	 */
	public static function is_known_model( string $model ): bool {
		return array_key_exists( $model, self::models() );
	}

	/**
	 * Custom Endpoint IDs / model IDs: conservative charset.
	 *
	 * @param string $id ID.
	 */
	public static function is_valid_custom_id( string $id ): bool {
		return (bool) preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,127}$/', $id );
	}

	/**
	 * Reference dimensions mapped by the model for each tier/aspect (official table).
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function size_table(): array {
		return array(
			'1K'   => array(
				'1:1'  => '1024x1024',
				'4:3'  => '1152x864',
				'3:4'  => '864x1152',
				'16:9' => '1424x800',
				'9:16' => '800x1424',
				'3:2'  => '1248x832',
				'2:3'  => '832x1248',
				'21:9' => '1568x672',
			),
			'1.5K' => array(
				'1:1'  => '1536x1536',
				'4:3'  => '1792x1344',
				'3:4'  => '1344x1792',
				'16:9' => '2048x1152',
				'9:16' => '1152x2048',
				'3:2'  => '1872x1248',
				'2:3'  => '1248x1872',
				'21:9' => '2352x1008',
			),
			'2K'   => array(
				'1:1'  => '2048x2048',
				'4:3'  => '2368x1776',
				'3:4'  => '1776x2368',
				'16:9' => '2816x1584',
				'9:16' => '1584x2816',
				'3:2'  => '2496x1664',
				'2:3'  => '1664x2496',
				'21:9' => '3136x1344',
			),
		);
	}

	/**
	 * Explicit dimensions for a tier + aspect ratio (used for ad formats and vertical edits).
	 *
	 * @param string $tier   Tier.
	 * @param string $aspect Aspect ratio key.
	 */
	public static function dimensions_for( string $tier, string $aspect ): ?string {
		$table = self::size_table();
		return $table[ $tier ][ $aspect ] ?? null;
	}

	/**
	 * Validates a generation size value: tier or WxH within documented limits.
	 *
	 * @param string $size  Size.
	 * @param string $model Model profile.
	 */
	public static function is_valid_generation_size( string $size, string $model = self::DEFAULT_MODEL ): bool {
		if ( in_array( $size, self::SIZE_TIERS, true ) ) {
			return true;
		}
		if ( ! preg_match( '/^(\d{2,5})x(\d{2,5})$/', $size, $m ) ) {
			return false;
		}
		$w      = (int) $m[1];
		$h      = (int) $m[2];
		$pixels = $w * $h;
		$max    = (int) self::profile( $model )['max_output_pixels'];
		if ( $pixels < self::MIN_OUTPUT_PIXELS || $pixels > $max ) {
			return false;
		}
		$ratio = $w / $h;
		return $ratio >= 1 / 16 && $ratio <= 16;
	}

	/**
	 * Validates a layer decomposition size.
	 *
	 * @param string $size Size.
	 */
	public static function is_valid_layer_size( string $size ): bool {
		return in_array( $size, self::LAYER_SIZE_TIERS, true );
	}

	/**
	 * Validates input image dimensions for a scenario.
	 *
	 * @param int  $width  Width.
	 * @param int  $height Height.
	 * @param bool $layers Layer decomposition scenario.
	 * @return string|null Error key or null when valid.
	 */
	public static function check_input_dimensions( int $width, int $height, bool $layers ): ?string {
		if ( $width <= 0 || $height <= 0 ) {
			return 'unknown_dimensions';
		}
		$pixels = $width * $height;
		$min    = $layers ? self::MIN_LAYER_INPUT_PIXELS : self::MIN_INPUT_PIXELS;
		if ( $pixels < $min ) {
			return 'too_small';
		}
		if ( ! $layers && ( $width <= 14 || $height <= 14 ) ) {
			return 'too_small';
		}
		$ratio = $width / $height;
		if ( $ratio < 1 / 16 || $ratio > 16 ) {
			return 'bad_ratio';
		}
		// Larger than MAX_INPUT_PIXELS is handled by resizing, not rejected.
		return null;
	}
}
