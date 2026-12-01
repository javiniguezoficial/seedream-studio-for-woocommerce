<?php
/**
 * TEST-ONLY mu-plugin (never shipped). When the option `sdst_test_http_mock` is set, it emulates
 * the documented ModelArk responses and the result-image downloads for real HTTP requests to this
 * local site, so REST and WP-Cron code paths run exactly as in production (no WP-CLI preloading).
 *
 * @package SeedreamStudio\Tests
 */

// phpcs:ignoreFile

// Application passwords over plain HTTP on this local dev site only.
add_filter( 'wp_is_application_passwords_available', '__return_true' );

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$mode = get_option( 'sdst_test_http_mock' );
		if ( ! $mode ) {
			return $pre;
		}
		if ( str_starts_with( $url, 'https://ark.ap-southeast.bytepluses.com/api/v3/images/generations' ) ) {
			update_option( 'sdst_test_http_calls', (int) get_option( 'sdst_test_http_calls', 0 ) + 1, false );
			$body = json_decode( (string) $args['body'], true );
			$data = array( array( 'url' => 'https://example.com/sdst-http/result.png', 'size' => '1024x1024', 'output_format' => 'png', 'background' => 'opaque' ) );
			if ( ! empty( $body['layer_decomposition'] ) ) {
				$data = array(
					array( 'url' => 'https://example.com/sdst-http/base.png', 'z_index' => 0, 'size' => '1024x1024' ),
					array( 'url' => 'https://example.com/sdst-http/layer.png', 'z_index' => 1, 'size' => '512x512', 'name' => 'Product', 'bounding_box' => array( 'absolute' => array( 100, 100, 612, 612 ), 'normalized' => array( 98, 98, 598, 598 ) ) ),
				);
			}
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'model' => $body['model'] ?? '', 'created' => time(), 'data' => $data, 'usage' => array( 'generated_images' => count( $data ), 'input_images' => 1, 'output_tokens' => 4096, 'total_tokens' => 4096 ) ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		if ( str_starts_with( $url, 'https://example.com/sdst-http/' ) ) {
			if ( 'fail-downloads' === $mode ) {
				return new WP_Error( 'http_request_failed', 'Simulated download failure' );
			}
			$img = imagecreatetruecolor( 512, 512 );
			imagesavealpha( $img, true );
			imagefill( $img, 0, 0, imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
			imagefilledellipse( $img, 256, 256, 300, 300, imagecolorallocate( $img, 230, 90, 60 ) );
			imagepng( $img, $args['filename'] );
			imagedestroy( $img );
			return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
		}
		return $pre;
	},
	10,
	3
);
