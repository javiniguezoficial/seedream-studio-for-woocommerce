<?php
/**
 * Editable default prompts (translatable).
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * All default prompts are suggestions: the user can edit every one of them before sending.
 * Product preservation is requested in the prompt, but never guaranteed by the model.
 */
class Prompt_Library {

	/**
	 * Commercial photography default.
	 */
	public function commercial(): string {
		return __( 'Keep the product exactly as it is: its shape, proportions, materials, colors and logo. Place it on a modern studio table, natural side lighting, clean background and soft depth of field. Professional commercial photography for an online store.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Lifestyle scenes.
	 *
	 * @return array<string,array{label:string,prompt:string}>
	 */
	public function lifestyle(): array {
		$keep = __( 'Keep the product exactly as it is: shape, proportions, materials, colors and logo.', 'seedream-studio-for-woocommerce' );
		return array(
			'desk'    => array(
				'label'  => __( 'Modern desk', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product on a tidy modern desk with a laptop, a plant and a coffee cup, soft morning window light, realistic lifestyle photography.', 'seedream-studio-for-woocommerce' ),
			),
			'studio'  => array(
				'label'  => __( 'Photo studio', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product in a professional photo studio with a seamless paper backdrop, softbox lighting and a subtle floor reflection.', 'seedream-studio-for-woocommerce' ),
			),
			'urban'   => array(
				'label'  => __( 'Urban scene', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product in a stylish urban street scene at golden hour, concrete and glass textures, shallow depth of field, editorial lifestyle photography.', 'seedream-studio-for-woocommerce' ),
			),
			'nature'  => array(
				'label'  => __( 'Nature', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product outdoors on a natural stone surrounded by moss and soft foliage, diffused daylight, fresh and organic atmosphere.', 'seedream-studio-for-woocommerce' ),
			),
			'sport'   => array(
				'label'  => __( 'Sports setting', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product in an energetic sports setting, gym or running track, dynamic lighting and motion feeling, high-contrast commercial photography.', 'seedream-studio-for-woocommerce' ),
			),
			'premium' => array(
				'label'  => __( 'Premium setting', 'seedream-studio-for-woocommerce' ),
				'prompt' => $keep . ' ' . __( 'Place the product on a black marble pedestal with elegant gold accents, dramatic rim lighting and a dark luxurious background, high-end advertising photography.', 'seedream-studio-for-woocommerce' ),
			),
		);
	}

	/**
	 * Quick consecutive-edit actions.
	 *
	 * @return array<string,array{label:string,prompt:string,aspect?:string}>
	 */
	public function quick_edits(): array {
		return array(
			'dark_studio'   => array(
				'label'  => __( 'Dark studio background', 'seedream-studio-for-woocommerce' ),
				'prompt' => __( 'Change only the background to a dark studio background. Keep the product, its position, lighting on the product and every other detail unchanged.', 'seedream-studio-for-woocommerce' ),
			),
			'blue_light'    => array(
				'label'  => __( 'Soft blue light from the left', 'seedream-studio-for-woocommerce' ),
				'prompt' => __( 'Add soft blue lighting coming from the left side. Keep the product, the background and the composition unchanged.', 'seedream-studio-for-woocommerce' ),
			),
			'water'         => array(
				'label'  => __( 'Water droplets around', 'seedream-studio-for-woocommerce' ),
				'prompt' => __( 'Add small water droplets and particles floating around the product. Keep the product itself, the background and the lighting unchanged.', 'seedream-studio-for-woocommerce' ),
			),
			'stone_surface' => array(
				'label'  => __( 'Matte grey stone surface', 'seedream-studio-for-woocommerce' ),
				'prompt' => __( 'Change the surface under the product to matte grey stone. Keep the product, the background and the lighting unchanged.', 'seedream-studio-for-woocommerce' ),
			),
			'vertical'      => array(
				'label'  => __( 'Adapt to vertical format', 'seedream-studio-for-woocommerce' ),
				'prompt' => __( 'Adapt the composition to a vertical 9:16 format, extending the scene naturally above and below. Keep the product and the style unchanged.', 'seedream-studio-for-woocommerce' ),
				'aspect' => '9:16',
			),
		);
	}

	/**
	 * Transparent PNG default (image-to-RGBA).
	 */
	public function transparent(): string {
		return __( 'Extract the product and place it on a fully transparent background. Keep the product exactly the same: shape, proportions, materials, colors, logo and details. Clean, sharp edges, no background, no floor and no cast shadow. Set a transparent background.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Transparent PNG default without a reference (text-to-RGBA).
	 */
	public function transparent_text(): string {
		return __( 'A product sticker-style illustration on a transparent background. Clean sharp edges, no background. Set a transparent background.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Layer decomposition default.
	 */
	public function layers(): string {
		return __( 'Separate the product, the background and any text into complete, independent layers. Preserve the appearance, colors and original position of each element, and naturally fill the areas left in the base image.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Ad creative visual styles.
	 *
	 * @return array<string,string>
	 */
	public function ad_styles(): array {
		return array(
			'clean'   => __( 'Clean and minimal', 'seedream-studio-for-woocommerce' ),
			'bold'    => __( 'Bold and vibrant', 'seedream-studio-for-woocommerce' ),
			'premium' => __( 'Premium and elegant', 'seedream-studio-for-woocommerce' ),
			'playful' => __( 'Playful and colorful', 'seedream-studio-for-woocommerce' ),
			'tech'    => __( 'Modern tech, dark gradient', 'seedream-studio-for-woocommerce' ),
		);
	}

	/**
	 * Ad formats mapped to the official 2K size table.
	 *
	 * @return array<string,array{label:string,aspect:string,word:string}>
	 */
	public function ad_formats(): array {
		return array(
			'square'     => array(
				'label'  => __( 'Square 1:1', 'seedream-studio-for-woocommerce' ),
				'aspect' => '1:1',
				'word'   => __( 'square', 'seedream-studio-for-woocommerce' ),
			),
			'horizontal' => array(
				'label'  => __( 'Horizontal 16:9', 'seedream-studio-for-woocommerce' ),
				'aspect' => '16:9',
				'word'   => __( 'horizontal', 'seedream-studio-for-woocommerce' ),
			),
			'vertical'   => array(
				'label'  => __( 'Vertical 9:16', 'seedream-studio-for-woocommerce' ),
				'aspect' => '9:16',
				'word'   => __( 'vertical', 'seedream-studio-for-woocommerce' ),
			),
		);
	}

	/**
	 * Builds the ad creative prompt. The text is rendered by the model inside the image.
	 *
	 * @param array<string,string> $fields headline, subtitle, cta, style, format, extra.
	 */
	public function build_ad_prompt( array $fields ): string {
		$formats = $this->ad_formats();
		$styles  = $this->ad_styles();
		$format  = $formats[ $fields['format'] ?? 'square' ]['word'] ?? $formats['square']['word'];
		$style   = $styles[ $fields['style'] ?? 'clean' ] ?? $styles['clean'];

		$parts   = array();
		$parts[] = sprintf(
			/* translators: %s: format word (square, horizontal, vertical). */
			__( 'Create a %s advertising creative using this product. Keep the product intact: shape, proportions, colors and logo.', 'seedream-studio-for-woocommerce' ),
			$format
		);
		if ( '' !== trim( (string) ( $fields['headline'] ?? '' ) ) ) {
			/* translators: %s: headline text. */
			$parts[] = sprintf( __( 'Add the headline "%s" as large, highly legible text.', 'seedream-studio-for-woocommerce' ), self::quote( $fields['headline'] ) );
		}
		if ( '' !== trim( (string) ( $fields['subtitle'] ?? '' ) ) ) {
			/* translators: %s: subtitle text. */
			$parts[] = sprintf( __( 'Below it, add the subtitle "%s".', 'seedream-studio-for-woocommerce' ), self::quote( $fields['subtitle'] ) );
		}
		if ( '' !== trim( (string) ( $fields['cta'] ?? '' ) ) ) {
			/* translators: %s: call to action text. */
			$parts[] = sprintf( __( 'Add a small call-to-action button with the text "%s".', 'seedream-studio-for-woocommerce' ), self::quote( $fields['cta'] ) );
		}
		/* translators: %s: visual style. */
		$parts[] = sprintf( __( 'Visual style: %s. Clean layout with a clear visual hierarchy and correctly spelled text.', 'seedream-studio-for-woocommerce' ), $style );
		if ( '' !== trim( (string) ( $fields['extra'] ?? '' ) ) ) {
			$parts[] = trim( (string) $fields['extra'] );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Normalizes quotes inside ad texts.
	 *
	 * @param string $text Text.
	 */
	private static function quote( string $text ): string {
		return trim( str_replace( '"', '\'', $text ) );
	}

	/**
	 * Everything the studio UI needs.
	 *
	 * @return array<string,mixed>
	 */
	public function for_ui(): array {
		return array(
			'commercial'       => $this->commercial(),
			'lifestyle'        => $this->lifestyle(),
			'quick_edits'      => $this->quick_edits(),
			'transparent'      => $this->transparent(),
			'transparent_text' => $this->transparent_text(),
			'layers'           => $this->layers(),
			'ad_styles'        => $this->ad_styles(),
			'ad_formats'       => $this->ad_formats(),
		);
	}
}
