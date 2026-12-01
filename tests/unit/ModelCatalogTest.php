<?php
// phpcs:ignoreFile
use PHPUnit\Framework\TestCase;
use SeedreamStudio\Model_Catalog;

final class ModelCatalogTest extends TestCase {
	public function test_default_model_is_seedream_55(): void {
		$this->assertSame( 'dola-seedream-5-5-261028', Model_Catalog::DEFAULT_MODEL );
		$this->assertTrue( Model_Catalog::is_known_model( 'dola-seedream-5-5-261028' ) );
		$this->assertFalse( Model_Catalog::is_known_model( 'gpt-image-1' ) );
	}

	public function test_generation_size_tiers_and_pixels(): void {
		foreach ( array( '1K', '1.5K', '2K', '2048x2048', '2880x1440', '3840x2160', '1280x720' ) as $ok ) {
			$this->assertTrue( Model_Catalog::is_valid_generation_size( $ok ), $ok );
		}
		foreach ( array( '4K', '512x512', '2881x2881', 'auto', '100x9500', 'abc', '' ) as $bad ) {
			$this->assertFalse( Model_Catalog::is_valid_generation_size( $bad ), $bad );
		}
	}

	public function test_seedream_50_has_lower_pixel_limit(): void {
		$this->assertTrue( Model_Catalog::is_valid_generation_size( '2880x1440', 'dola-seedream-5-5-261028' ) );
		$this->assertFalse( Model_Catalog::is_valid_generation_size( '2880x2880', 'dola-seedream-5-0-pro-260628' ) );
	}

	public function test_layer_sizes(): void {
		$this->assertTrue( Model_Catalog::is_valid_layer_size( 'auto' ) );
		$this->assertTrue( Model_Catalog::is_valid_layer_size( '1.5K' ) );
		$this->assertFalse( Model_Catalog::is_valid_layer_size( '2048x2048' ) );
	}

	public function test_official_size_table(): void {
		$this->assertSame( '2048x2048', Model_Catalog::dimensions_for( '2K', '1:1' ) );
		$this->assertSame( '2816x1584', Model_Catalog::dimensions_for( '2K', '16:9' ) );
		$this->assertSame( '1584x2816', Model_Catalog::dimensions_for( '2K', '9:16' ) );
		$this->assertSame( '800x1424', Model_Catalog::dimensions_for( '1K', '9:16' ) );
		$this->assertNull( Model_Catalog::dimensions_for( '4K', '1:1' ) );
		foreach ( Model_Catalog::size_table() as $tier => $rows ) {
			foreach ( $rows as $dims ) {
				$this->assertTrue( Model_Catalog::is_valid_generation_size( $dims ), "$tier $dims" );
			}
		}
	}

	public function test_input_dimension_rules(): void {
		$this->assertNull( Model_Catalog::check_input_dimensions( 1200, 1200, false ) );
		$this->assertSame( 'too_small', Model_Catalog::check_input_dimensions( 14, 400, false ) );
		$this->assertSame( 'bad_ratio', Model_Catalog::check_input_dimensions( 3400, 200, false ) );
		$this->assertSame( 'too_small', Model_Catalog::check_input_dimensions( 400, 400, true ) );
		$this->assertNull( Model_Catalog::check_input_dimensions( 512, 512, true ) );
	}

	public function test_custom_endpoint_ids(): void {
		$this->assertTrue( Model_Catalog::is_valid_custom_id( 'ep-20261201123456-abcde' ) );
		$this->assertFalse( Model_Catalog::is_valid_custom_id( 'ep/../../x' ) );
		$this->assertFalse( Model_Catalog::is_valid_custom_id( 'https://evil.example' ) );
	}
}
