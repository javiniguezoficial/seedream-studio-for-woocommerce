<?php
/**
 * Creates fixture results through the real plugin pipeline with MOCKED BytePlus HTTP responses,
 * to review UI states locally. Test-only; never shipped. Images are GD drawings, not AI output.
 *
 * wp eval-file wp-content/plugins/seedream-studio-for-woocommerce/tests/docker/ui-fixtures.php
 */
// phpcs:ignoreFile
use SeedreamStudio\Api_Client;
use SeedreamStudio\Plugin;

function fx_png( int $w, int $h, bool $alpha, array $rgb ): string {
	$img = imagecreatetruecolor( $w, $h );
	if ( $alpha ) {
		imagealphablending( $img, false ); imagesavealpha( $img, true );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
		imagefilledellipse( $img, (int) ( $w / 2 ), (int) ( $h / 2 ), (int) ( $w * .8 ), (int) ( $h * .8 ), imagecolorallocatealpha( $img, $rgb[0], $rgb[1], $rgb[2], 0 ) );
	} else {
		for ( $y = 0; $y < $h; $y++ ) { imageline( $img, 0, $y, $w, $y, imagecolorallocate( $img, (int) ( $rgb[0] * ( 1 - $y / $h / 2 ) ), (int) ( $rgb[1] * ( 1 - $y / $h / 2 ) ), (int) ( $rgb[2] * ( 1 - $y / $h / 2 ) ) ) ); }
		imagefilledrectangle( $img, (int) ( $w * .3 ), (int) ( $h * .35 ), (int) ( $w * .62 ), (int) ( $h * .8 ), imagecolorallocate( $img, 236, 112, 99 ) );
	}
	ob_start(); imagepng( $img ); imagedestroy( $img ); return (string) ob_get_clean();
}
$GLOBALS['fx'] = array( 'queue' => array(), 'files' => array() );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( str_starts_with( $url, Api_Client::BASE_URL ) ) { return array_shift( $GLOBALS['fx']['queue'] )(); }
	if ( str_starts_with( $url, 'https://example.com/fx/' ) ) {
		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		file_put_contents( $args['filename'], $GLOBALS['fx']['files'][ $name ] );
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
	}
	return $pre;
}, 10, 3 );
function fx_queue( array $items ): void {
	$GLOBALS['fx']['queue'][] = static fn() => array( 'headers' => array(), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null,
		'body' => wp_json_encode( array( 'model' => 'dola-seedream-5-5-261028', 'created' => time(), 'data' => $items, 'usage' => array( 'generated_images' => count( $items ), 'input_images' => 1, 'output_tokens' => 16384 * count( $items ), 'total_tokens' => 16384 * count( $items ) ) ) ) );
}
function fx_file( string $name, string $bytes ): string { $GLOBALS['fx']['files'][ $name ] = $bytes; return 'https://example.com/fx/' . $name; }

$plugin = Plugin::instance();
wp_set_current_user( (int) get_user_by( 'login', 'admin' )->ID );
$pid = (int) wc_get_product_id_by_sku( 'MUG-AUR-01' );
$ref = (int) wc_get_product( $pid )->get_image_id();
$run = static function ( array $input ) use ( $plugin ) { $job = $plugin->generator->create_job( $input ); $plugin->jobs->claim_job( (int) $job['id'] ); return $plugin->generator->execute( (int) $job['id'] ); };

fx_queue( array( array( 'url' => fx_file( 'c1.png', fx_png( 1024, 1024, false, array( 230, 220, 205 ) ) ) ) ) );
$j = $run( array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => $plugin->prompts->commercial(), 'source_attachment_id' => $ref, 'size' => '1K' ) );
$prev = $j; $att = (int) $plugin->results->for_job( (int) $j['id'] )[0]['attachment_id'];
foreach ( array( array( 40, 40, 50 ), array( 40, 60, 110 ) ) as $i => $rgb ) {
	fx_queue( array( array( 'url' => fx_file( "e$i.png", fx_png( 1024, 1024, false, $rgb ) ) ) ) );
	$prev = $run( array( 'mode' => 'edit', 'product_id' => $pid, 'prompt' => 'edit', 'source_attachment_id' => $att, 'parent_job_id' => (int) $prev['id'], 'size' => '1K' ) );
	$att  = (int) $plugin->results->for_job( (int) $prev['id'] )[0]['attachment_id'];
}
fx_queue( array( array( 'url' => fx_file( 't.png', fx_png( 1024, 1024, true, array( 236, 112, 99 ) ) ), 'background' => 'transparent' ) ) );
$run( array( 'mode' => 'transparent', 'product_id' => $pid, 'prompt' => $plugin->prompts->transparent(), 'source_attachment_id' => $ref, 'use_reference' => true, 'size' => '1K' ) );
fx_queue( array(
	array( 'url' => fx_file( 'lb.png', fx_png( 1024, 1024, false, array( 225, 225, 230 ) ) ), 'z_index' => 0, 'size' => '1024x1024' ),
	array( 'url' => fx_file( 'l1.png', fx_png( 330, 460, true, array( 236, 112, 99 ) ) ), 'z_index' => 1, 'size' => '330x460', 'name' => 'Ceramic mug', 'description' => 'Coral ceramic mug with handle', 'bounding_box' => array( 'absolute' => array( 307, 358, 637, 818 ), 'normalized' => array( 300, 350, 622, 799 ) ) ),
	array( 'url' => fx_file( 'l2.png', fx_png( 200, 200, true, array( 80, 140, 220 ) ) ), 'z_index' => 2, 'size' => '200x200', 'name' => 'Badge', 'description' => 'Round blue badge', 'bounding_box' => array( 'absolute' => array( 700, 120, 900, 320 ), 'normalized' => array( 684, 117, 879, 313 ) ) ),
) );
$layers = $run( array( 'mode' => 'layers', 'product_id' => $pid, 'prompt' => $plugin->prompts->layers(), 'source_attachment_id' => $ref, 'max_images' => 5 ) );
WP_CLI::success( 'Fixture results created. Layers job #' . $layers['id'] );
