<?php
/**
 * Seeds demo WooCommerce products with simple GD-drawn fixture photos.
 * Development/test use only: wp eval-file wp-content/plugins/seedream-studio-for-woocommerce/tests/docker/seed-products.php
 *
 * @package SeedreamStudio\Tests
 */

// phpcs:ignoreFile

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$products = array(
	array( 'Aurora Ceramic Mug', 'MUG-AUR-01', 'Kitchen', array( 236, 112, 99 ), 'mug' ),
	array( 'Trail Runner Sneaker', 'SNK-TRL-42', 'Footwear', array( 52, 152, 219 ), 'shoe' ),
	array( 'Nordic Desk Lamp', 'LMP-NRD-07', 'Home office', array( 241, 196, 15 ), 'lamp' ),
	array( 'Citrus Glow Serum', 'SRM-CIT-30', 'Beauty', array( 230, 126, 34 ), 'bottle' ),
	array( 'Wireless Earbuds Pro', 'AUD-EBP-02', 'Electronics', array( 44, 62, 80 ), 'case' ),
	array( 'Canvas Weekender Bag', 'BAG-WKD-11', 'Travel', array( 39, 174, 96 ), 'bag' ),
);

function sdst_seed_image( array $rgb, string $shape, string $label ): string {
	$w   = 1200;
	$h   = 1200;
	$img = imagecreatetruecolor( $w, $h );
	imageantialias( $img, true );
	// Soft studio background gradient.
	for ( $y = 0; $y < $h; $y++ ) {
		$t = $y / $h;
		$c = imagecolorallocate( $img, (int) ( 245 - 20 * $t ), (int) ( 245 - 18 * $t ), (int) ( 248 - 14 * $t ) );
		imageline( $img, 0, $y, $w, $y, $c );
	}
	$main   = imagecolorallocate( $img, $rgb[0], $rgb[1], $rgb[2] );
	$dark   = imagecolorallocate( $img, (int) ( $rgb[0] * .6 ), (int) ( $rgb[1] * .6 ), (int) ( $rgb[2] * .6 ) );
	$light  = imagecolorallocate( $img, min( 255, $rgb[0] + 60 ), min( 255, $rgb[1] + 60 ), min( 255, $rgb[2] + 60 ) );
	$shadow = imagecolorallocatealpha( $img, 0, 0, 0, 100 );
	$white  = imagecolorallocate( $img, 255, 255, 255 );

	imagefilledellipse( $img, 600, 960, 640, 90, $shadow );
	switch ( $shape ) {
		case 'mug':
			imagefilledrectangle( $img, 380, 420, 760, 930, $main );
			imagefilledellipse( $img, 570, 420, 380, 70, $light );
			imagesetthickness( $img, 46 );
			imagearc( $img, 790, 670, 210, 280, 270, 90, $dark );
			break;
		case 'shoe':
			imagefilledellipse( $img, 600, 760, 760, 300, $main );
			imagefilledrectangle( $img, 240, 760, 960, 900, $main );
			imagefilledrectangle( $img, 230, 880, 980, 930, $white );
			imagefilledellipse( $img, 470, 640, 300, 200, $light );
			break;
		case 'lamp':
			imagefilledrectangle( $img, 585, 420, 615, 900, $dark );
			imagefilledellipse( $img, 600, 920, 300, 60, $dark );
			imagefilledpolygon( $img, array( 430, 460, 770, 460, 690, 280, 510, 280 ), $main );
			break;
		case 'bottle':
			imagefilledrectangle( $img, 460, 420, 740, 920, $main );
			imagefilledrectangle( $img, 550, 300, 650, 420, $dark );
			imagefilledrectangle( $img, 500, 560, 700, 760, $white );
			break;
		case 'case':
			imagefilledellipse( $img, 600, 700, 560, 420, $main );
			imagefilledrectangle( $img, 330, 690, 870, 700, $light );
			imagefilledellipse( $img, 600, 760, 60, 20, $light );
			break;
		default:
			imagefilledrectangle( $img, 320, 520, 880, 900, $main );
			imagesetthickness( $img, 30 );
			imagearc( $img, 600, 520, 340, 300, 180, 360, $dark );
			imagefilledrectangle( $img, 320, 640, 880, 670, $dark );
	}
	imagestring( $img, 5, 40, 1160, $label, $dark );

	$path = wp_tempnam( 'sdst-seed' ) . '.png';
	imagepng( $img, $path );
	imagedestroy( $img );
	return $path;
}

foreach ( $products as [ $name, $sku, $cat, $rgb, $shape ] ) {
	if ( wc_get_product_id_by_sku( $sku ) ) {
		WP_CLI::log( "Exists: $name" );
		continue;
	}
	$term = term_exists( $cat, 'product_cat' );
	if ( ! $term ) {
		$term = wp_insert_term( $cat, 'product_cat' );
	}
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_sku( $sku );
	$product->set_regular_price( (string) wp_rand( 19, 149 ) );
	$product->set_short_description( 'Demo product for Seedream Studio testing.' );
	$product->set_category_ids( array( (int) $term['term_id'] ) );
	$product->set_status( 'publish' );
	$id = $product->save();

	$file = sdst_seed_image( $rgb, $shape, $name );
	$att  = media_handle_sideload( array( 'name' => sanitize_title( $name ) . '.png', 'tmp_name' => $file ), $id, $name );
	if ( is_wp_error( $att ) ) {
		WP_CLI::warning( $att->get_error_message() );
		continue;
	}
	$product->set_image_id( $att );
	$file2 = sdst_seed_image( array_map( fn( $c ) => (int) ( $c * .8 ), $rgb ), $shape, $name . ' (alt)' );
	$att2  = media_handle_sideload( array( 'name' => sanitize_title( $name ) . '-alt.png', 'tmp_name' => $file2 ), $id, $name . ' alt' );
	if ( ! is_wp_error( $att2 ) ) {
		$product->set_gallery_image_ids( array( $att2 ) );
	}
	$product->save();
	WP_CLI::log( "Created #$id $name" );
}
