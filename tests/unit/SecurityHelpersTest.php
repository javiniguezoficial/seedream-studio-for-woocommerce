<?php
// phpcs:ignoreFile
use PHPUnit\Framework\TestCase;
use SeedreamStudio\Credentials;
use SeedreamStudio\History;
use SeedreamStudio\Safe_Downloader;

final class SecurityHelpersTest extends TestCase {
	public function test_csv_formula_injection_is_neutralized(): void {
		foreach ( array( '=1+1', '+SUM(A1)', '-2', '@cmd', "\tx", '|x', '%x' ) as $danger ) {
			$this->assertSame( "'" . $danger, History::csv_cell( $danger ) );
		}
		$this->assertSame( 'Safe text', History::csv_cell( 'Safe text' ) );
		$this->assertSame( '1', History::csv_cell( true ) );
		$this->assertSame( "a\nb", History::csv_cell( "a\r\nb" ) );
	}

	public function test_public_ip_detection(): void {
		foreach ( array( '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.0.1', '169.254.169.254', '0.0.0.0', '100.64.1.1', '198.18.0.1', '::1', '::', 'fc00::1', 'fd12::1', 'fe80::1', '::ffff:127.0.0.1' ) as $ip ) {
			$this->assertFalse( Safe_Downloader::is_public_ip( $ip ), $ip );
		}
		foreach ( array( '8.8.8.8', '1.1.1.1', '2606:4700:4700::1111' ) as $ip ) {
			$this->assertTrue( Safe_Downloader::is_public_ip( $ip ), $ip );
		}
	}

	public function test_unsafe_urls_rejected_without_dns(): void {
		foreach ( array( 'http://8.8.8.8/x.png', 'https://127.0.0.1/x', 'https://user:p@8.8.8.8/', 'https://8.8.8.8:8443/x', 'ftp://8.8.8.8/x', 'https://localhost/x', 'https://printer.local/x', 'https://' . str_repeat( 'a', 5000 ) ) as $url ) {
			$this->assertFalse( Safe_Downloader::is_safe_url( $url ), $url );
		}
		$this->assertTrue( Safe_Downloader::is_safe_url( 'https://8.8.8.8/image.png' ) );
	}

	public function test_download_host_allowlist_filter(): void {
		$GLOBALS['sdst_test_filters']['seedream_studio_allowed_download_hosts'] = array( '.volces.com' );
		$this->assertFalse( Safe_Downloader::is_safe_url( 'https://8.8.8.8/image.png' ) );
		unset( $GLOBALS['sdst_test_filters']['seedream_studio_allowed_download_hosts'] );
	}

	public function test_png_alpha_detection(): void {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD not available.' );
		}
		$rgba = tempnam( sys_get_temp_dir(), 'a' );
		$img  = imagecreatetruecolor( 20, 20 );
		imagesavealpha( $img, true );
		imagepng( $img, $rgba );
		$rgb = tempnam( sys_get_temp_dir(), 'b' );
		$img2 = imagecreatetruecolor( 20, 20 );
		imagepng( $img2, $rgb );
		$this->assertTrue( Safe_Downloader::png_has_alpha( $rgba ) );
		$this->assertFalse( Safe_Downloader::png_has_alpha( $rgb ) );
		$this->assertFalse( Safe_Downloader::png_has_alpha( __FILE__ ) );
		unlink( $rgba );
		unlink( $rgb );
	}

	public function test_credentials_roundtrip_and_tamper(): void {
		$c   = new Credentials();
		$key = 'abcd-1234-' . bin2hex( random_bytes( 12 ) );
		$enc = $c->encrypt( $key );
		$this->assertStringStartsWith( 'sdst1:', $enc );
		$this->assertStringNotContainsString( $key, $enc );
		$this->assertSame( $key, $c->decrypt( $enc ) );
		$this->assertNotSame( $enc, $c->encrypt( $key ), 'Random nonce per encryption' );
		$this->assertSame( '', $c->decrypt( substr( $enc, 0, -3 ) . 'AAA' ) );
		$this->assertSame( '', $c->decrypt( 'garbage' ) );
		$this->assertTrue( $c->save_key( $key ) );
		$this->assertSame( $key, $c->get_key() );
		$this->assertSame( 'database', $c->source() );
		$this->assertSame( 'abcd' . str_repeat( '•', 8 ) . substr( $key, -4 ), $c->masked() );
		$c->delete_key();
		$this->assertSame( 'none', $c->source() );
	}

	public function test_key_format_validation(): void {
		$this->assertTrue( Credentials::is_valid_format( 'a1b2c3d4-e5f6' ) );
		$this->assertFalse( Credentials::is_valid_format( 'short' ) );
		$this->assertFalse( Credentials::is_valid_format( 'has space inside' ) );
		$this->assertFalse( Credentials::is_valid_format( "line\nbreak12345" ) );
	}
}
