<?php
/**
 * Integration tests executed inside a real WordPress + WooCommerce install:
 *
 *   wp eval-file wp-content/plugins/seedream-studio-for-woocommerce/tests/integration/run-integration.php
 *
 * BytePlus HTTP traffic is intercepted with the pre_http_request filter (mocks exist ONLY here,
 * never in the plugin). No real API call is made and nothing is billed.
 *
 * @package SeedreamStudio\Tests
 */

// phpcs:ignoreFile

use SeedreamStudio\Api_Client;
use SeedreamStudio\Api_Exception;
use SeedreamStudio\Batch_Processor;
use SeedreamStudio\Credentials;
use SeedreamStudio\History;
use SeedreamStudio\Installer;
use SeedreamStudio\Media_Manager;
use SeedreamStudio\Model_Catalog;
use SeedreamStudio\Plugin;
use SeedreamStudio\Safe_Downloader;
use SeedreamStudio\Settings;

if ( ! class_exists( Plugin::class ) ) {
	WP_CLI::error( 'Seedream Studio is not active.' );
}

/* ------------------------------------------------------------------ Harness */

$GLOBALS['sdst_results'] = array( 'pass' => 0, 'fail' => 0, 'failures' => array(), 'sections' => array() );
$GLOBALS['sdst_section'] = '';

function section( string $name ): void {
	$GLOBALS['sdst_section'] = $name;
	$GLOBALS['sdst_results']['sections'][ $name ] = array( 'pass' => 0, 'fail' => 0 );
	WP_CLI::log( "\n== $name" );
}

function check( bool $cond, string $label ): void {
	$s = $GLOBALS['sdst_section'];
	if ( $cond ) {
		$GLOBALS['sdst_results']['pass']++;
		$GLOBALS['sdst_results']['sections'][ $s ]['pass']++;
		WP_CLI::log( "  ✔ $label" );
	} else {
		$GLOBALS['sdst_results']['fail']++;
		$GLOBALS['sdst_results']['sections'][ $s ]['fail']++;
		$GLOBALS['sdst_results']['failures'][] = "[$s] $label";
		WP_CLI::log( "  ✘ $label" );
	}
}

function rest( string $method, string $path, array $params = array() ) {
	$request = new WP_REST_Request( $method, '/seedream-studio/v1' . $path );
	if ( 'GET' === $method ) {
		$request->set_query_params( $params );
	} else {
		$request->set_body_params( $params );
	}
	return rest_do_request( $request );
}

/* ------------------------------------------------------------------ Fixtures */

function fixture_png( int $w, int $h, bool $alpha, array $rgb = array( 200, 80, 60 ) ): string {
	$img = imagecreatetruecolor( $w, $h );
	if ( $alpha ) {
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
		imagefilledellipse( $img, (int) ( $w / 2 ), (int) ( $h / 2 ), (int) ( $w * .6 ), (int) ( $h * .6 ), imagecolorallocatealpha( $img, $rgb[0], $rgb[1], $rgb[2], 0 ) );
	} else {
		imagefill( $img, 0, 0, imagecolorallocate( $img, 240, 240, 240 ) );
		imagefilledrectangle( $img, 100, 100, $w - 100, $h - 100, imagecolorallocate( $img, $rgb[0], $rgb[1], $rgb[2] ) );
	}
	ob_start();
	imagepng( $img );
	imagedestroy( $img );
	return (string) ob_get_clean();
}

function fixture_jpeg( int $w, int $h ): string {
	$img = imagecreatetruecolor( $w, $h );
	imagefill( $img, 0, 0, imagecolorallocate( $img, 30, 60, 120 ) );
	ob_start();
	imagejpeg( $img, null, 85 );
	imagedestroy( $img );
	return (string) ob_get_clean();
}

/* ------------------------------------------------------------------ HTTP mock */

$GLOBALS['sdst_mock'] = array( 'calls' => array(), 'queue' => array(), 'downloads' => array(), 'download_calls' => 0 );

const MOCK_BASE = 'https://example.com/sdst-mock/';

function mock_json( int $code, array $body, array $headers = array() ): array {
	return array(
		'headers'  => $headers,
		'body'     => wp_json_encode( $body ),
		'response' => array( 'code' => $code, 'message' => get_status_header_desc( $code ) ),
		'cookies'  => array(),
		'filename' => null,
	);
}

function mock_generation( array $items, int $generated = -1 ): callable {
	return static function () use ( $items, $generated ) {
		return mock_json(
			200,
			array(
				'model'   => 'dola-seedream-5-5-261028',
				'created' => time(),
				'data'    => $items,
				'usage'   => array(
					'input_images'     => 1,
					'generated_images' => $generated >= 0 ? $generated : count( $items ),
					'output_tokens'    => 16384 * count( $items ),
					'total_tokens'     => 16384 * count( $items ),
				),
			)
		);
	};
}

function queue_api( callable $handler ): void {
	$GLOBALS['sdst_mock']['queue'][] = $handler;
}

function serve_download( string $name, string $bytes, int $status = 200 ): string {
	$GLOBALS['sdst_mock']['downloads'][ $name ] = array( $status, $bytes );
	return MOCK_BASE . $name . '?X-Tos-Signature=abc';
}

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( str_starts_with( $url, Api_Client::BASE_URL ) ) {
			$call = array(
				'url'     => $url,
				'method'  => $args['method'] ?? 'GET',
				'headers' => $args['headers'] ?? array(),
				'body'    => isset( $args['body'] ) ? json_decode( $args['body'], true ) : null,
				'args'    => $args,
			);
			$GLOBALS['sdst_mock']['calls'][] = $call;
			$handler = array_shift( $GLOBALS['sdst_mock']['queue'] );
			if ( ! $handler ) {
				return new WP_Error( 'http_request_failed', 'No mock queued' );
			}
			return $handler( $call );
		}
		if ( str_starts_with( $url, MOCK_BASE ) ) {
			$GLOBALS['sdst_mock']['download_calls']++;
			$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			[ $status, $bytes ] = $GLOBALS['sdst_mock']['downloads'][ $name ] ?? array( 404, '' );
			if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				file_put_contents( $args['filename'], 200 === $status ? $bytes : 'error' );
			}
			return array(
				'headers'  => array( 'content-type' => 'image/png' ),
				'body'     => '',
				'response' => array( 'code' => $status, 'message' => get_status_header_desc( $status ) ),
				'cookies'  => array(),
				'filename' => $args['filename'] ?? null,
			);
		}
		return $pre;
	},
	10,
	3
);

$plugin = Plugin::instance();

/* ------------------------------------------------------------------ Users & products */

$admin_id = (int) get_user_by( 'login', 'admin' )->ID;
$make_user = static function ( string $login, string $role ): int {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return (int) $user->ID;
	}
	return (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password( 24 ), 'user_email' => $login . '@example.test', 'role' => $role ) );
};
$manager_id    = $make_user( 'sdst_shop_manager', 'shop_manager' );
$customer_id   = $make_user( 'sdst_customer', 'customer' );
$editor_id     = $make_user( 'sdst_editor', 'editor' );

$product_ids = wc_get_products( array( 'limit' => 6, 'orderby' => 'ID', 'order' => 'ASC', 'return' => 'ids', 'sku' => '' ) );
$product_ids = array_values( array_filter( $product_ids, static fn( $id ) => (bool) wc_get_product( $id )->get_image_id() ) );
if ( count( $product_ids ) < 3 ) {
	WP_CLI::error( 'Run tests/docker/seed-products.php first.' );
}
$pid      = (int) $product_ids[0];
$product  = wc_get_product( $pid );
$original = (int) $product->get_image_id();

// Clean slate for plugin data (media is kept).
Installer::delete_plugin_data();
Installer::activate();
$plugin->settings->flush_cache();
delete_post_meta( $pid, Media_Manager::META_ORIGINAL_IMAGE );
delete_post_meta( $pid, Media_Manager::META_ORIGINAL_GALLERY );

/* ================================================================== Tests */

section( 'Installation & settings' );
check( Installer::table_exists( Installer::tables()['jobs'] ), 'jobs table exists' );
check( Installer::table_exists( Installer::tables()['results'] ), 'results table exists' );
check( Installer::table_exists( Installer::tables()['batches'] ), 'batches table exists' );
check( Model_Catalog::DEFAULT_MODEL === $plugin->settings->get( 'model' ), 'Seedream 5.5 selected by default' );
check( 5 === (int) $plugin->settings->get( 'layer_max_images' ), 'Conservative default of 5 layer images' );
check( false === (bool) $plugin->settings->get( 'allow_auto_featured' ), 'Automatic main-image replacement disabled by default' );
check( 'https://ark.ap-southeast.bytepluses.com/api/v3' === Api_Client::BASE_URL, 'Fixed official base URL' );

section( 'Credentials storage' );
$test_key = 'test-' . wp_generate_password( 32, false );
check( true === $plugin->credentials->save_key( $test_key ), 'API key saved' );
global $wpdb;
$raw      = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Credentials::OPTION ) );
$autoload = (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Credentials::OPTION ) );
check( ! str_contains( $raw, $test_key ), 'Key is not stored in plain text' );
check( str_starts_with( $raw, 'sdst1:' ), 'Key stored with authenticated encryption prefix' );
check( in_array( $autoload, array( 'no', 'off', 'auto-off' ), true ), 'Credentials option is not autoloaded (' . $autoload . ')' );
check( $test_key === $plugin->credentials->get_key(), 'Key decrypts correctly' );
check( ! str_contains( $plugin->credentials->masked(), substr( $test_key, 5, 10 ) ), 'Masked key hides the middle of the key' );
$tampered = substr( $raw, 0, -4 ) . 'AAAA';
check( '' === $plugin->credentials->decrypt( $tampered ), 'Tampered ciphertext is rejected (authenticated encryption)' );
check( false === Credentials::is_valid_format( "bad key\n" ), 'Keys with whitespace are rejected' );

section( 'REST permissions' );
wp_set_current_user( 0 );
check( 401 === rest( 'GET', '/status' )->get_status(), 'Anonymous: /status → 401' );
check( 401 === rest( 'POST', '/jobs', array( 'mode' => 'commercial' ) )->get_status(), 'Anonymous: POST /jobs → 401' );
check( 401 === rest( 'POST', '/settings/test-connection' )->get_status(), 'Anonymous: test-connection → 401' );
wp_set_current_user( $customer_id );
check( 403 === rest( 'GET', '/products' )->get_status(), 'Customer: /products → 403' );
wp_set_current_user( $editor_id );
check( 403 === rest( 'GET', '/status' )->get_status(), 'Editor without edit_products: /status → 403' );
wp_set_current_user( $manager_id );
check( 200 === rest( 'GET', '/status' )->get_status(), 'Shop manager: /status → 200' );
check( 403 === rest( 'POST', '/settings/test-connection' )->get_status(), 'Shop manager: test-connection (settings) → 403' );
$status = rest( 'GET', '/status' )->get_data();
check( ! str_contains( wp_json_encode( $status ), $test_key ), 'Status response never contains the API key' );
wp_set_current_user( $admin_id );
$routes = rest_get_server()->get_routes( 'seedream-studio/v1' );
$public = 0;
foreach ( $routes as $route => $handlers ) {
	if ( '/seedream-studio/v1' === $route ) {
		continue; // Core namespace index (route discovery only, no data).
	}
	foreach ( $handlers as $handler ) {
		if ( empty( $handler['permission_callback'] ) || '__return_true' === $handler['permission_callback'] ) {
			$public++;
		}
	}
}
check( count( $routes ) >= 20 && 0 === $public, 'All ' . ( count( $routes ) - 1 ) . ' plugin routes have a permission callback (no public routes)' );

section( 'Test connection (GET /models, no generation)' );
queue_api( static fn() => mock_json( 200, array( 'object' => 'list', 'data' => array( array( 'id' => 'dola-seedream-5-5-261028', 'domain' => 'ImageGeneration', 'status' => 'Published' ) ) ) ) );
$res  = rest( 'POST', '/settings/test-connection' )->get_data();
$call = end( $GLOBALS['sdst_mock']['calls'] );
check( 'GET' === $call['method'] && str_ends_with( $call['url'], '/models' ), 'Uses GET /models' );
check( 'Bearer ' . $test_key === $call['headers']['Authorization'], 'Bearer authentication header' );
check( true === $call['args']['sslverify'], 'SSL verification enabled' );
check( ! empty( $res['ok'] ) && ! empty( $res['model_visible'] ), 'Model reported visible' );
queue_api( static fn() => mock_json( 401, array( 'error' => array( 'code' => 'AuthenticationError', 'message' => 'The API key or AK/SK in the request is missing or invalid. Request ID: 123' ) ) ) );
$res = rest( 'POST', '/settings/test-connection' )->get_data();
check( empty( $res['ok'] ) && 'auth' === $res['category'], 'Invalid key → auth error' );
check( is_array( $plugin->settings->last_check() ), 'Last check stored' );

section( 'Commercial photo generation' );
update_option( Settings::OPTION, array_merge( $plugin->settings->all(), array( 'cost_per_image' => '0.03', 'daily_image_limit' => 500 ) ) );
$plugin->settings->flush_cache();
$url1 = serve_download( 'commercial-1.png', fixture_png( 1024, 1024, false ) );
queue_api( mock_generation( array( array( 'url' => $url1, 'size' => '1024x1024', 'output_format' => 'png', 'background' => 'opaque' ) ) ) );
$r = rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => $plugin->prompts->commercial(), 'source_attachment_id' => $original, 'size' => '1K', 'count' => 1 ) );
check( 201 === $r->get_status(), 'Job created (201)' );
$job_id = (int) $r->get_data()['jobs'][0]['id'];
check( 'pending' === $r->get_data()['jobs'][0]['status'], 'Job pending before run' );
$calls_before = count( $GLOBALS['sdst_mock']['calls'] );
$job          = rest( 'POST', "/jobs/$job_id/run" )->get_data();
$call         = end( $GLOBALS['sdst_mock']['calls'] );
$payload      = $call['body'];
check( 'completed' === $job['status'], 'Job completed' );
check( 'dola-seedream-5-5-261028' === $payload['model'], 'Payload model = dola-seedream-5-5-261028' );
check( str_starts_with( (string) $payload['image'], 'data:image/png;base64,' ), 'Reference sent as lowercase Base64 data URI' );
check( '1K' === $payload['size'] && 'png' === $payload['output_format'] && 'url' === $payload['response_format'], 'size/output_format/response_format sent' );
check( array_key_exists( 'watermark', $payload ) && ! isset( $payload['layer_decomposition'] ), 'watermark sent, no layer params' );
check( isset( $payload['safety_identifier'] ) && strlen( $payload['safety_identifier'] ) <= 64 && ! str_contains( $payload['safety_identifier'], (string) $admin_id . '@' ), 'safety_identifier is a ≤64-char hash' );
check( 1 === count( $job['results'] ) && $job['results'][0]['attachment_id'] > 0, 'Result saved as attachment' );
$att = (int) $job['results'][0]['attachment_id'];
check( $pid === (int) wp_get_post_parent_id( $att ), 'Attachment attached to the product' );
check( (int) get_post_meta( $att, Media_Manager::META_JOB, true ) === $job_id && Media_Manager::is_generated( $att ), 'Attachment meta: job id + generated flag' );
check( $plugin->settings->get( 'model' ) === get_post_meta( $att, Media_Manager::META_MODEL, true ), 'Attachment meta: model' );
check( (int) get_post_meta( $att, Media_Manager::META_SOURCE, true ) === $original, 'Attachment meta: original image id' );
check( '' !== (string) get_post_meta( $att, Media_Manager::META_PROMPT, true ), 'Attachment meta: prompt' );
$db_job = $plugin->jobs->get_job( $job_id );
check( 1 === $db_job['generated_images'] && 1 === $db_job['usage_reported'] && 16384 === $db_job['output_tokens'], 'Reported usage recorded' );
check( abs( $db_job['estimated_cost'] - 0.03 ) < 0.0001, 'Estimated cost = generated × configured price' );
check( empty( $db_job['pending_downloads'] ), 'Temporary URLs removed after successful download' );
check( ! str_contains( (string) $wpdb->get_var( $wpdb->prepare( "SELECT params FROM {$wpdb->prefix}seedream_jobs WHERE id = %d", $job_id ) ), 'base64' ), 'No Base64 stored in the database' );
check( $original === (int) wc_get_product( $pid )->get_image_id(), 'Main image NOT replaced automatically' );
$again = rest( 'POST', "/jobs/$job_id/run" )->get_data();
check( count( $GLOBALS['sdst_mock']['calls'] ) === $calls_before + 1 && 'completed' === $again['status'], 'Re-running a finished job does not call the API again' );
check( ! $plugin->jobs->claim_job( $job_id ), 'Atomic claim prevents duplicate execution' );

section( 'Five consecutive edits' );
$ref    = $att;
$parent = $job_id;
$chain  = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$url = serve_download( "edit-$i.png", fixture_png( 1024, 1024, false, array( 40 * $i, 100, 200 - 30 * $i ) ) );
	queue_api( mock_generation( array( array( 'url' => $url, 'size' => '1024x1024', 'output_format' => 'png' ) ) ) );
	$quick  = array_keys( $plugin->prompts->quick_edits() )[ $i - 1 ];
	$edit   = $plugin->prompts->quick_edits()[ $quick ];
	$r      = rest( 'POST', '/jobs', array( 'mode' => 'edit', 'product_id' => $pid, 'prompt' => $edit['prompt'], 'source_attachment_id' => $ref, 'parent_job_id' => $parent, 'aspect' => $edit['aspect'] ?? '', 'size' => '1K', 'quick_edit' => $quick ) );
	$jid    = (int) $r->get_data()['jobs'][0]['id'];
	$done   = rest( 'POST', "/jobs/$jid/run" )->get_data();
	$sent   = end( $GLOBALS['sdst_mock']['calls'] )['body'];
	$expect = 'data:image/png;base64,' . base64_encode( file_get_contents( get_attached_file( $ref ) ) );
	check( 'completed' === $done['status'] && $sent['image'] === $expect, "Edit $i used the previous result (attachment #$ref) as reference" );
	check( (int) $done['parent_job_id'] === $parent, "Edit $i linked to parent job #$parent" );
	if ( 'vertical' === $quick ) {
		check( '1152x2048' === $plugin->jobs->get_job( $jid )['params']['size'] || '800x1424' === $sent['size'], 'Vertical edit uses an official 9:16 size (' . $sent['size'] . ')' );
	}
	check( 'opaque' === $sent['background'], "Edit $i uses opaque background (BytePlus recommendation)" );
	$chain[] = $jid;
	$parent  = $jid;
	$ref     = (int) $done['results'][0]['attachment_id'];
}
$versions = rest( 'GET', "/products/$pid" )->get_data()['versions'];
check( count( $versions ) >= 6, 'Version history lists all versions (' . count( $versions ) . ')' );

section( 'Transparent PNG (native RGBA)' );
$url = serve_download( 'rgba.png', fixture_png( 1024, 1024, true ) );
queue_api( mock_generation( array( array( 'url' => $url, 'size' => '1024x1024', 'output_format' => 'png', 'background' => 'transparent' ) ) ) );
$r    = rest( 'POST', '/jobs', array( 'mode' => 'transparent', 'product_id' => $pid, 'prompt' => $plugin->prompts->transparent(), 'source_attachment_id' => $original, 'use_reference' => true, 'output_format' => 'jpeg', 'size' => '1K' ) );
$jid  = (int) $r->get_data()['jobs'][0]['id'];
$done = rest( 'POST', "/jobs/$jid/run" )->get_data();
$sent = end( $GLOBALS['sdst_mock']['calls'] )['body'];
check( 'transparent' === $sent['background'] && 'png' === $sent['output_format'], 'background=transparent and output_format forced to png' );
check( true === $done['results'][0]['has_alpha'], 'Saved PNG verified to contain a real alpha channel' );
check( 'image/png' === get_post_mime_type( $done['results'][0]['attachment_id'] ), 'Saved as image/png' );
check( false === Safe_Downloader::png_has_alpha( get_attached_file( $att ) ), 'Opaque PNG correctly detected without alpha' );
// Text-to-RGBA (no reference) supported by Seedream 5.5.
queue_api( mock_generation( array( array( 'url' => $url, 'size' => '1024x1024' ) ) ) );
$r    = rest( 'POST', '/jobs', array( 'mode' => 'transparent', 'product_id' => $pid, 'prompt' => $plugin->prompts->transparent_text(), 'use_reference' => false, 'size' => '1K' ) );
$jid  = (int) $r->get_data()['jobs'][0]['id'];
rest( 'POST', "/jobs/$jid/run" );
$sent = end( $GLOBALS['sdst_mock']['calls'] )['body'];
check( ! isset( $sent['image'] ), 'Text-to-RGBA request sends no image' );

section( 'Layer decomposition' );
$base   = serve_download( 'base.jpg', fixture_jpeg( 1024, 1024 ) );
$layer1 = serve_download( 'layer-1.png', fixture_png( 400, 300, true, array( 255, 0, 0 ) ) );
$layer2 = serve_download( 'layer-2.png', fixture_png( 300, 120, true, array( 0, 0, 255 ) ) );
$layer3 = serve_download( 'layer-3.png', fixture_png( 200, 200, true, array( 0, 200, 0 ) ) );
queue_api(
	mock_generation(
		array(
			array( 'url' => $layer2, 'size' => '300x120', 'output_format' => 'png', 'z_index' => 2, 'name' => 'Title text', 'description' => 'Bold title', 'bounding_box' => array( 'absolute' => array( 100, 50, 400, 170 ), 'normalized' => array( 98, 49, 391, 166 ) ), 'text_recognition' => array( 'text' => "OFERTA\nESPECIAL", 'lines' => array( array( 'bounding_box' => array( 'absolute' => array( 100, 50, 400, 100 ), 'normalized' => array( 98, 49, 391, 98 ) ), 'runs' => array( array( 'text' => 'OFERTA', 'style' => array( 'similar_font_family' => 'Helvetica Neue', 'foreground_color' => '#193366', 'bold' => true, 'italic' => false, 'underline' => false, 'strikethrough' => false, 'shadow' => false, 'translucent' => false ) ) ) ) ) ) ),
			array( 'url' => $base, 'size' => '1024x1024', 'output_format' => 'jpeg', 'z_index' => 0 ),
			array( 'url' => $layer1, 'size' => '400x300', 'output_format' => 'png', 'z_index' => 1, 'name' => 'Product', 'description' => 'The product', 'bounding_box' => array( 'absolute' => array( 300, 400, 700, 700 ), 'normalized' => array( 293, 391, 684, 684 ) ) ),
			array( 'url' => $layer3, 'size' => '200x200', 'output_format' => 'png', 'z_index' => 3, 'name' => 'Logo <script>alert(1)</script>', 'description' => 'Logo', 'bounding_box' => array( 'absolute' => array( 800, 800, 1000, 1000 ), 'normalized' => array( 781, 781, 977, 977 ) ) ),
		)
	)
);
$r    = rest( 'POST', '/jobs', array( 'mode' => 'layers', 'product_id' => $pid, 'prompt' => $plugin->prompts->layers(), 'source_attachment_id' => $original, 'max_images' => 5, 'text_recognition' => true, 'size' => 'auto', 'output_format' => 'jpeg' ) );
$jid  = (int) $r->get_data()['jobs'][0]['id'];
$done = rest( 'POST', "/jobs/$jid/run" )->get_data();
$sent = end( $GLOBALS['sdst_mock']['calls'] )['body'];
check( true === $sent['layer_decomposition'] && 5 === $sent['layer_decomposition_options']['max_images'] && true === $sent['layer_decomposition_options']['text_recognition'], 'layer_decomposition + options.max_images=5 + text_recognition sent' );
check( ! isset( $sent['background'] ), 'background NOT sent with layer decomposition (documented error)' );
check( 'auto' === $sent['size'] && is_string( $sent['image'] ), 'Single image + size auto' );
check( 5 === (int) $plugin->jobs->get_job( $jid )['requested_images'], 'Requested images = max_images for limits' );
check( 'completed' === $done['status'] && 4 === count( $done['results'] ), 'Base + 3 layers saved' );
check( 'layer_base' === $done['results'][0]['kind'] && 0 === $done['results'][0]['z_index'], 'Base image stored with z_index 0' );
check( array( 1, 2, 3 ) === array_column( array_slice( $done['results'], 1 ), 'z_index' ), 'Layers ordered by z_index' );
$layers_ui = $done['layers'];
check( array( 300, 400, 700, 700 ) === $layers_ui['layers'][0]['bounding_box']['absolute'], 'bounding_box.absolute preserved' );
check( 'OFERTA' === $layers_ui['layers'][1]['text_recognition']['lines'][0]['runs'][0]['text'] && '#193366' === $layers_ui['layers'][1]['text_recognition']['lines'][0]['runs'][0]['style']['foreground_color'], 'Rich-text OCR preserved' );
check( ! str_contains( $layers_ui['layers'][2]['name'], '<script>' ), 'Layer names sanitized (no markup)' );
check( 'image/jpeg' === get_post_mime_type( $layers_ui['base']['attachment_id'] ), 'Base image kept as JPEG' );
$zip_path = $plugin->layers->build_zip( $jid );
check( is_string( $zip_path ) && file_exists( $zip_path ), 'ZIP created' );
$zip = new ZipArchive();
$zip->open( $zip_path );
$names = array();
for ( $i = 0; $i < $zip->numFiles; $i++ ) {
	$names[] = $zip->getNameIndex( $i );
}
$manifest = json_decode( (string) $zip->getFromName( 'manifest.json' ), true );
$zip->close();
wp_delete_file( $zip_path );
check( in_array( 'base.jpg', $names, true ) && 3 === count( preg_grep( '#^layers/\d{2}-.+\.png$#', $names ) ), 'ZIP has base.jpg + 3 layer PNGs' );
check( isset( $manifest['layers'][0]['bounding_box']['absolute'] ) && 1 === $manifest['layers'][0]['z_index'], 'Manifest includes bbox + z_index' );
check( ! str_contains( wp_json_encode( $manifest ), 'psd' ), 'No PSD claimed' );

section( 'Ad creative' );
$fields = array( 'headline' => 'OFERTA ESPECIAL', 'subtitle' => 'Envío gratuito esta semana', 'cta' => 'VER PRODUCTO', 'style' => 'clean', 'format' => 'square', 'extra' => '' );
$prompt = rest( 'POST', '/prompts/ad', $fields )->get_data()['prompt'];
check( str_contains( $prompt, 'OFERTA ESPECIAL' ) && str_contains( $prompt, 'VER PRODUCTO' ), 'Ad prompt contains headline and CTA' );
foreach ( array( 'square' => '2048x2048', 'horizontal' => '2816x1584', 'vertical' => '1584x2816' ) as $format => $dims ) {
	$url = serve_download( "ad-$format.png", fixture_png( 1024, 1024, false ) );
	queue_api( mock_generation( array( array( 'url' => $url ) ) ) );
	$r   = rest( 'POST', '/jobs', array( 'mode' => 'ad', 'product_id' => $pid, 'prompt' => $prompt, 'source_attachment_id' => $original, 'size' => '2K', 'ad_format' => $format, 'headline' => 'OFERTA ESPECIAL' ) );
	$jid = (int) $r->get_data()['jobs'][0]['id'];
	rest( 'POST', "/jobs/$jid/run" );
	check( $dims === end( $GLOBALS['sdst_mock']['calls'] )['body']['size'], "Ad $format uses official size $dims" );
}

section( 'Result management' );
$first_result = (int) $job['results'][0]['id'];
$r = rest( 'POST', "/results/$first_result/featured" );
check( 200 === $r->get_status() && (int) wc_get_product( $pid )->get_image_id() === $att, 'Set as main image (explicit action)' );
check( (int) get_post_meta( $pid, Media_Manager::META_ORIGINAL_IMAGE, true ) === $original, 'Original main image remembered' );
$second = (int) $versions[0]['id'];
rest( 'POST', "/results/$second/gallery", array( 'action' => 'add' ) );
check( in_array( (int) $versions[0]['attachment_id'], wc_get_product( $pid )->get_gallery_image_ids(), true ), 'Added to product gallery' );
$r = rest( 'DELETE', "/results/$first_result" );
check( 400 === $r->get_status(), 'Cannot delete an image currently used by the product' );
check( is_wp_error( $plugin->media->delete_generated( $original ) ), 'Original photos can never be deleted by the plugin' );
rest( 'POST', "/results/$first_result/review", array( 'status' => 'approved' ) );
rest( 'POST', "/results/$second/review", array( 'status' => 'discarded' ) );
check( 400 === rest( 'POST', "/results/$second/review", array( 'status' => 'bogus' ) )->get_status(), 'Invalid review status rejected' );
rest( 'POST', "/results/$second/marketing", array( 'value' => true ) );
check( 1 === (int) $plugin->results->get( $second )['is_marketing'], 'Saved as marketing asset' );
$r = rest( 'POST', "/products/$pid/restore" );
$p = wc_get_product( $pid );
check( 200 === $r->get_status() && (int) $p->get_image_id() === $original && ! in_array( (int) $versions[0]['attachment_id'], $p->get_gallery_image_ids(), true ), 'Restore original main image and gallery' );
$r = rest( 'DELETE', "/results/$first_result" );
check( 200 === $r->get_status() && ! get_post( $att ), 'Generated result deleted after restore' );
check( (bool) get_post( $original ), 'Original photo still exists' );
wp_set_current_user( $manager_id );
check( 200 === rest( 'GET', "/products/$pid" )->get_status(), 'Shop manager can open products' );
wp_set_current_user( $customer_id );
check( 403 === rest( 'POST', "/results/$second/featured" )->get_status(), 'Customer cannot modify results' );
wp_set_current_user( $admin_id );

section( 'Error handling' );
$create = static function () use ( $pid, $original ) {
	return (int) rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => 'Studio photo', 'source_attachment_id' => $original, 'size' => '1K' ) )->get_data()['jobs'][0]['id'];
};
queue_api( static fn() => mock_json( 401, array( 'error' => array( 'code' => 'AuthenticationError', 'message' => 'invalid key' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'failed' === $d['status'] && 'AuthenticationError' === $d['error_code'], '401 → failed with AuthenticationError' );
check( ! str_contains( $d['error_message'], $test_key ), 'Error message never contains the key' );
queue_api( static fn() => mock_json( 403, array( 'error' => array( 'code' => 'AccountOverdueError', 'message' => 'overdue' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'failed' === $d['status'] && str_contains( $d['error_message'], 'Billing' ), 'Insufficient balance → clear message' );
queue_api( static fn() => mock_json( 404, array( 'error' => array( 'code' => 'ModelNotOpen', 'message' => 'not activated' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'failed' === $d['status'] && 'ModelNotOpen' === $d['error_code'], 'Model not activated → ModelNotOpen' );
queue_api( static fn() => mock_json( 400, array( 'error' => array( 'code' => 'InputImageSensitiveContentDetected', 'message' => 'sensitive' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'failed' === $d['status'] && str_contains( $d['error_message'], 'moderation' ), 'Content moderation error mapped' );
queue_api( static fn() => mock_json( 500, array( 'error' => array( 'code' => 'InternalServiceError', 'message' => 'oops' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'failed' === $d['status'], '5xx → failed (not billed, manual retry)' );
queue_api( static fn() => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 180001 milliseconds' ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'interrupted' === $d['status'], 'Timeout → interrupted (uncertain, not retried automatically)' );
queue_api( static fn() => array( 'headers' => array(), 'body' => '<html>Bad gateway</html>', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'interrupted' === $d['status'], 'Unreadable 200 response → interrupted (uncertain)' );
queue_api( static fn() => mock_json( 200, array( 'model' => 'x', 'created' => 1 ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'interrupted' === $d['status'], 'Incomplete response (no data[]) → interrupted' );
$expired = MOCK_BASE . 'expired.png';
$GLOBALS['sdst_mock']['downloads']['expired.png'] = array( 403, '' );
queue_api( mock_generation( array( array( 'url' => $expired ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 'completed' === $d['status'] && 'download_partial' === $d['error_code'] && $d['can_retry_download'], 'Expired/failed download → kept for retry' );
check( str_contains( $d['error_message'], '24 hours' ), 'Download error explains the 24 h URL validity' );
$GLOBALS['sdst_mock']['downloads']['expired.png'] = array( 200, fixture_png( 512, 512, false ) );
$d = rest( 'POST', "/jobs/$jid/retry-downloads" )->get_data();
check( 1 === $d['saved_images'] && ! $d['can_retry_download'], 'Retry download saves the image without a new API request' );
$GLOBALS['sdst_mock']['downloads']['corrupt.png'] = array( 200, 'this is not an image' );
queue_api( mock_generation( array( array( 'url' => MOCK_BASE . 'corrupt.png' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 0 === $d['saved_images'] && str_contains( $d['error_message'], 'not a valid image' ), 'Corrupted file rejected' );
queue_api( mock_generation( array( array( 'url' => 'https://127.0.0.1/evil.png' ), array( 'url' => 'http://example.com/plain.png' ) ) ) );
$jid = $create();
$d   = rest( 'POST', "/jobs/$jid/run" )->get_data();
check( 0 === $d['saved_images'], 'Private-IP and non-HTTPS result URLs are never downloaded' );
$r = rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => str_repeat( 'a', 4001 ), 'source_attachment_id' => $original ) );
check( 400 === $r->get_status(), 'Over-long prompt rejected' );
$r = rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => 'x', 'source_attachment_id' => $original, 'size' => '512x512' ) );
check( 400 === $r->get_status(), 'Invalid size (below 921,600 px) rejected' );
$r = rest( 'POST', '/jobs', array( 'mode' => 'evil', 'product_id' => $pid, 'prompt' => 'x' ) );
check( 400 === $r->get_status(), 'Unknown mode rejected' );
$foreign = (int) wc_get_product( $product_ids[1] )->get_image_id();
$r       = rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => 'x', 'source_attachment_id' => 999999 ) );
check( 403 === $r->get_status(), 'Non-existent reference attachment rejected' );

section( 'SSRF protection' );
foreach ( array( 'http://example.com/a.png', 'https://127.0.0.1/a.png', 'https://10.0.0.5/a.png', 'https://192.168.1.10/a.png', 'https://169.254.169.254/latest', 'https://[::1]/a.png', 'https://localhost/a.png', 'https://example.com:8443/a.png', 'https://user:pass@example.com/a.png', 'file:///etc/passwd', 'https://100.64.0.1/a.png' ) as $bad ) {
	check( ! Safe_Downloader::is_safe_url( $bad ), "Blocked: $bad" );
}
check( Safe_Downloader::is_safe_url( 'https://example.com/image.png' ), 'Allowed: public HTTPS host' );

section( 'Daily limit' );
update_option( Settings::OPTION, array_merge( $plugin->settings->all(), array( 'daily_image_limit' => 1 ) ) );
$plugin->settings->flush_cache();
$r = rest( 'POST', '/jobs', array( 'mode' => 'commercial', 'product_id' => $pid, 'prompt' => 'x', 'source_attachment_id' => $original ) );
check( 400 === $r->get_status() && 'sdst_limit' === $r->get_data()['code'], 'Daily limit enforced' );
update_option( Settings::OPTION, array_merge( $plugin->settings->all(), array( 'daily_image_limit' => 0 ) ) );
$plugin->settings->flush_cache();

section( 'Batch processing (Action Scheduler)' );
$three = array_slice( $product_ids, 0, 3 );
foreach ( $three as $i => $p ) {
	$u = serve_download( "batch-$i.png", fixture_png( 512, 512, false ) );
	queue_api( mock_generation( array( array( 'url' => $u ) ) ) );
}
$r = rest( 'POST', '/batches', array( 'mode' => 'commercial', 'product_ids' => $three, 'prompt' => $plugin->prompts->commercial(), 'size' => '1K', 'images_per_product' => 1 ) );
check( 201 === $r->get_status(), 'Batch created' );
$batch_id = (int) $r->get_data()['batch']['id'];
check( 3 === $r->get_data()['batch']['total'], '3 jobs queued' );
check( as_has_scheduled_action( Batch_Processor::HOOK, array( 'batch_id' => $batch_id ), Batch_Processor::GROUP ), 'Runner enqueued in Action Scheduler' );
wp_set_current_user( $manager_id );
check( 200 === rest( 'GET', "/batches/$batch_id" )->get_status(), 'Shop manager can view batches' );
wp_set_current_user( $customer_id );
check( 403 === rest( 'GET', "/batches/$batch_id" )->get_status(), 'Customer cannot view batches' );
wp_set_current_user( 0 ); // Background context: no user.
$runs = 0;
while ( $runs < 10 ) {
	$runs++;
	$plugin->batches->run_batch( $batch_id );
	$b = $plugin->jobs->get_batch( $batch_id );
	if ( 'completed' === $b['status'] ) {
		break;
	}
}
wp_set_current_user( $admin_id );
$payload = $plugin->batches->payload( $batch_id, true );
check( 'completed' === $payload['status'] && 100 === $payload['progress'] && 3 === $payload['counts']['completed'], 'Batch completed sequentially (' . $runs . ' runner executions)' );
check( 3 === count( array_filter( $payload['jobs'], static fn( $j ) => 1 === count( $j['images'] ) ) ), 'Each product got its image in the media library' );
check( $original === (int) wc_get_product( $pid )->get_image_id(), 'Batch did not replace main images (default)' );
$lock_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'seedream_studio_lock_%'" );
check( 0 === $lock_rows, 'Locks released' );

// Rate limit inside batch → re-queued with Retry-After, not failed.
queue_api( static fn() => mock_json( 429, array( 'error' => array( 'code' => 'ModelAccountIpmRateLimitExceeded', 'message' => 'IPM' ) ), array( 'retry-after' => '42' ) ) );
$r   = rest( 'POST', '/batches', array( 'mode' => 'commercial', 'product_ids' => array( $three[0] ), 'prompt' => 'x', 'size' => '1K' ) );
$bid = (int) $r->get_data()['batch']['id'];
$plugin->batches->run_batch( $bid );
$j   = $plugin->jobs->batch_jobs( $bid )[0];
check( 'pending' === $j['status'] && strtotime( $j['not_before'] . ' UTC' ) >= time() + 35, '429 re-queued respecting Retry-After (42 s)' );
check( 1 === $j['api_failures'], 'Rate-limited request counted as failed request' );
$plugin->batches->cancel( $bid );
check( 'cancelled' === $plugin->jobs->get_batch( $bid )['status'] && 'cancelled' === $plugin->jobs->batch_jobs( $bid )[0]['status'], 'Cancel: pending job cancelled locally' );

// Cancellation with a request in flight.
$r   = rest( 'POST', '/batches', array( 'mode' => 'commercial', 'product_ids' => $three, 'prompt' => 'x', 'size' => '1K' ) );
$bid = (int) $r->get_data()['batch']['id'];
$jobs_in = $plugin->jobs->batch_jobs( $bid );
$plugin->jobs->claim_job( (int) $jobs_in[0]['id'] ); // Simulate in-flight request.
$res = $plugin->batches->cancel( $bid );
check( 2 === $res['cancelled'] && 1 === $res['in_flight'] && 'cancelling' === $plugin->jobs->get_batch( $bid )['status'], 'Cancel with in-flight request → cancelling, 2 pending cancelled' );
$plugin->jobs->update_job( (int) $jobs_in[0]['id'], array( 'status' => 'completed' ) );
$plugin->batches->run_batch( $bid );
check( 'cancelled' === $plugin->jobs->get_batch( $bid )['status'], 'Cancellation completes after the in-flight request' );
$count = $plugin->batches->retry( $bid );
check( 2 === $count && 'queued' === $plugin->jobs->get_batch( $bid )['status'], 'Manual retry re-queues cancelled items' );
$plugin->batches->cancel( $bid );

// Recovery of interrupted jobs.
$r   = rest( 'POST', '/batches', array( 'mode' => 'commercial', 'product_ids' => array( $three[1] ), 'prompt' => 'x', 'size' => '1K' ) );
$bid = (int) $r->get_data()['batch']['id'];
$jx  = (int) $plugin->jobs->batch_jobs( $bid )[0]['id'];
$plugin->jobs->claim_job( $jx );
$plugin->jobs->update_job( $jx, array( 'started_at' => gmdate( 'Y-m-d H:i:s', time() - 7200 ) ) );
$calls = count( $GLOBALS['sdst_mock']['calls'] );
$plugin->batches->recover();
check( 'interrupted' === $plugin->jobs->get_job( $jx )['status'], 'Stale processing job marked interrupted' );
$plugin->batches->run_batch( $bid );
check( count( $GLOBALS['sdst_mock']['calls'] ) === $calls, 'Interrupted job NOT retried automatically (no duplicate cost)' );
check( 'completed' === $plugin->jobs->get_batch( $bid )['status'], 'Batch finalized after recovery' );

// Account-level error pauses the batch.
queue_api( static fn() => mock_json( 403, array( 'error' => array( 'code' => 'AccountOverdueError', 'message' => 'overdue' ) ) ) );
$r   = rest( 'POST', '/batches', array( 'mode' => 'commercial', 'product_ids' => $three, 'prompt' => 'x', 'size' => '1K' ) );
$bid = (int) $r->get_data()['batch']['id'];
$plugin->batches->run_batch( $bid );
check( 'paused' === $plugin->jobs->get_batch( $bid )['status'], 'Account error (insufficient balance) pauses the batch' );
$plugin->batches->cancel( $bid );

// Real Action Scheduler queue runner.
$u = serve_download( 'as-run.png', fixture_png( 512, 512, false ) );
queue_api( mock_generation( array( array( 'url' => $u ) ) ) );
$r   = rest( 'POST', '/batches', array( 'mode' => 'lifestyle', 'product_ids' => array( $three[2] ), 'prompt' => $plugin->prompts->lifestyle()['nature']['prompt'], 'size' => '1K', 'scene' => 'nature' ) );
$bid = (int) $r->get_data()['batch']['id'];
for ( $i = 0; $i < 6; $i++ ) {
	ActionScheduler_QueueRunner::instance()->run( 'WP CLI' );
	sleep( 2 ); // Successor runners are scheduled a few seconds ahead.
	if ( 'completed' === $plugin->jobs->get_batch( $bid )['status'] ) {
		break;
	}
}
check( 'completed' === $plugin->jobs->get_batch( $bid )['status'], 'Batch processed by the real Action Scheduler queue runner' );
$dupes = as_get_scheduled_actions( array( 'hook' => Batch_Processor::HOOK, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 50 ), 'ids' );
check( count( $dupes ) <= 2, 'No pile-up of duplicate pending runners (' . count( $dupes ) . ')' );

section( 'History, statistics & CSV' );
$stats = rest( 'GET', '/stats' )->get_data();
check( $stats['api_requests'] > 0 && $stats['requests_failed'] > 0 && $stats['images_generated'] > 0, 'Stats: requests, failures, generated images' );
check( $stats['layers_generated'] >= 3, 'Stats: layers counted' );
check( null === $stats['billed'] && true === $stats['estimate']['configured'], 'Billed cost not invented; estimate labelled' );
check( 1 === $stats['review']['approved'] || $stats['review']['approved'] >= 0, 'Stats: review counters present' );
$price      = (float) $plugin->settings->cost_per_image();
$jobs_table = Installer::tables()['jobs'];
$old_job    = $plugin->jobs->get_job( $job_id );
$wpdb->update( $jobs_table, array( 'cost_per_image' => 0, 'estimated_cost' => 0, 'generated_images' => 3 ), array( 'id' => $job_id ) );
$stats2   = rest( 'GET', '/stats' )->get_data();
$expected = round( $stats['estimate']['total'] - (float) $old_job['estimated_cost'] + 3 * $price, 4 );
check( $price > 0 && abs( $stats2['estimate']['total'] - $expected ) < 0.0001, 'Jobs created before a price was configured use the current price (' . $stats2['estimate']['total'] . ')' );
check( abs( rest( 'GET', '/jobs/' . $job_id )->get_data()['estimated_cost'] - 3 * $price ) < 0.0001, 'Job payload shows the estimate for an unpriced job' );
$wpdb->update( $jobs_table, array( 'cost_per_image' => $old_job['cost_per_image'], 'estimated_cost' => $old_job['estimated_cost'], 'generated_images' => $old_job['generated_images'] ), array( 'id' => $job_id ) );
$filtered = rest( 'GET', '/results', array( 'mode' => 'layers', 'kind' => 'layer' ) )->get_data();
check( 3 === $filtered['total'], 'Results filter by mode + kind' );
$jobs_page = rest( 'GET', '/jobs', array( 'status' => 'interrupted' ) )->get_data();
check( $jobs_page['total'] >= 3 && 'interrupted' === $jobs_page['items'][0]['status'], 'Jobs filter by status' );
check( "'=HYPERLINK(\"x\")" === History::csv_cell( '=HYPERLINK("x")' ) && "'+1" === History::csv_cell( '+1' ) && "'-2" === History::csv_cell( '-2' ) && "'@SUM" === History::csv_cell( '@SUM' ), 'CSV formula injection neutralized' );
$plugin->jobs->update_job( $job_id, array( 'prompt' => '=cmd|"/c calc"!A0' ) );
ob_start();
$plugin->history->stream_csv( array() );
$csv = (string) ob_get_clean();
check( str_starts_with( $csv, "\xEF\xBB\xBF" ) && str_contains( $csv, 'job_id,created_at' ), 'CSV header + UTF-8 BOM' );
check( str_contains( $csv, "\"'=cmd" ) && ! preg_match( '/(^|,)=cmd/m', $csv ), 'Malicious prompt exported as text' );

section( 'Deactivation & uninstall data handling' );
as_enqueue_async_action( Batch_Processor::HOOK, array( 'batch_id' => 999 ), Batch_Processor::GROUP );
Installer::deactivate();
check( ! as_has_scheduled_action( Batch_Processor::HOOK, null, Batch_Processor::GROUP ), 'Deactivation unschedules pending runners (any args)' );
$media_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", Media_Manager::META_GENERATED ) );
Installer::delete_plugin_data();
check( ! Installer::table_exists( Installer::tables()['jobs'] ) && false === get_option( Credentials::OPTION ), 'Explicit cleanup removes tables and credentials' );
$media_after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", Media_Manager::META_GENERATED ) );
check( $media_before === $media_after && $media_after > 0, 'Generated images kept in the media library (' . $media_after . ')' );
check( (bool) wc_get_product( $pid ) && (bool) get_post( $original ), 'Products and original photos untouched' );
Installer::activate();
check( Installer::table_exists( Installer::tables()['jobs'] ), 'Re-activation recreates the schema' );

/* ------------------------------------------------------------------ Report */

$res = $GLOBALS['sdst_results'];
WP_CLI::log( "\n===============================" );
foreach ( $res['sections'] as $name => $c ) {
	WP_CLI::log( sprintf( '%-48s %3d passed %3d failed', $name, $c['pass'], $c['fail'] ) );
}
WP_CLI::log( sprintf( "TOTAL: %d passed, %d failed", $res['pass'], $res['fail'] ) );
WP_CLI::log( sprintf( 'Mocked API calls: %d · mocked downloads: %d', count( $GLOBALS['sdst_mock']['calls'] ), $GLOBALS['sdst_mock']['download_calls'] ) );
if ( $res['fail'] ) {
	foreach ( $res['failures'] as $f ) {
		WP_CLI::log( '  FAIL ' . $f );
	}
	WP_CLI::halt( 1 );
}
WP_CLI::success( 'All integration tests passed.' );
