<?php
/**
 * Minimal WordPress stubs so pure classes can be unit-tested without a database.
 * Integration behaviour is covered by tests/integration/run-integration.php in a real install.
 *
 * @package SeedreamStudio\Tests
 */

// phpcs:ignoreFile

define( 'ABSPATH', __DIR__ . '/' );
define( 'SEEDREAM_STUDIO_VERSION', '1.0.0' );
define( 'SEEDREAM_STUDIO_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MB_IN_BYTES', 1048576 );

$GLOBALS['sdst_test_options'] = array();
$GLOBALS['sdst_test_filters'] = array();

function __( $text, $domain = '' ) { return $text; }
function esc_html__( $text, $domain = '' ) { return $text; }
function apply_filters( $hook, $value ) { return $GLOBALS['sdst_test_filters'][ $hook ] ?? $value; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_text_field( $text ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function esc_url_raw( $url, $protocols = null ) {
	$scheme = strtolower( (string) parse_url( (string) $url, PHP_URL_SCHEME ) );
	return ( $protocols && ! in_array( $scheme, $protocols, true ) ) ? '' : (string) $url;
}
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_salt( $scheme = 'auth' ) { return 'unit-test-salt-' . $scheme . str_repeat( 'x', 48 ); }
function get_option( $name, $default = false ) { return $GLOBALS['sdst_test_options'][ $name ] ?? $default; }
function add_option( $name, $value, $dep = '', $autoload = null ) {
	if ( array_key_exists( $name, $GLOBALS['sdst_test_options'] ) ) { return false; }
	$GLOBALS['sdst_test_options'][ $name ] = $value; return true;
}
function update_option( $name, $value, $autoload = null ) { $GLOBALS['sdst_test_options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['sdst_test_options'][ $name ] ); return true; }
function wp_http_validate_url( $url ) { return $url; }

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'SeedreamStudio\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = SEEDREAM_STUDIO_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', substr( $class, strlen( $prefix ) ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '' ) {}
		public function get_error_message() { return $this->message; }
	}
}
