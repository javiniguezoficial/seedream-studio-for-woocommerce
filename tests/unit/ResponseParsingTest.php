<?php
// phpcs:ignoreFile
use PHPUnit\Framework\TestCase;
use SeedreamStudio\Generation_Manager;

final class ResponseParsingTest extends TestCase {
	private function manager(): Generation_Manager {
		return ( new ReflectionClass( Generation_Manager::class ) )->newInstanceWithoutConstructor();
	}

	public function test_layer_items_sorted_and_sanitized(): void {
		$items = $this->manager()->normalize_items(
			array(
				array( 'url' => 'https://x.example/l2.png', 'z_index' => 2, 'name' => '<b>Text</b>', 'bounding_box' => array( 'absolute' => array( '1', 2, 3, 4 ), 'normalized' => array( 1, 2, 3 ) ) ),
				array( 'url' => 'https://x.example/base.jpg', 'z_index' => 0, 'output_format' => 'jpeg' ),
				array( 'url' => 'javascript:alert(1)', 'z_index' => 3 ),
				array( 'error' => array( 'code' => 'x' ) ),
				array( 'url' => 'https://x.example/l1.png', 'z_index' => 1, 'name' => 'Product' ),
			),
			true
		);
		$this->assertSame( array( 0, 1, 2 ), array_column( $items, 'z_index' ) );
		$this->assertSame( 'layer_base', $items[0]['kind'] );
		$this->assertSame( 'layer', $items[1]['kind'] );
		$this->assertSame( 'Text', $items[2]['name'] );
		$this->assertSame( array( 'absolute' => array( 1, 2, 3, 4 ) ), $items[2]['bounding_box'], 'Invalid normalized box dropped' );
		$this->assertGreaterThan( time() + 80000, $items[0]['expires'] );
	}

	public function test_generation_items(): void {
		$items = $this->manager()->normalize_items( array( array( 'url' => 'https://x.example/a.png', 'size' => '2048x2048', 'background' => 'transparent' ) ), false );
		$this->assertCount( 1, $items );
		$this->assertSame( 'image', $items[0]['kind'] );
		$this->assertSame( 'transparent', $items[0]['background'] );
		$this->assertArrayNotHasKey( 'bounding_box', $items[0] );
	}

	public function test_ocr_sanitization(): void {
		$ocr = Generation_Manager::sanitize_ocr(
			array(
				'text'  => "Line 1\nLine <script>2</script>",
				'lines' => array(
					array(
						'bounding_box' => array( 'absolute' => array( 1196, 629, 1358, 658 ), 'normalized' => array( 1, 2, 3, 4 ) ),
						'runs'         => array( array( 'text' => 'Presented By :', 'style' => array( 'similar_font_family' => 'Helvetica Neue', 'foreground_color' => '#193366', 'bold' => true, 'evil' => 'x' ) ) ),
					),
					'not-an-array',
				),
			)
		);
		$this->assertStringNotContainsString( '<script>', $ocr['text'] );
		$this->assertCount( 1, $ocr['lines'] );
		$run = $ocr['lines'][0]['runs'][0];
		$this->assertSame( '#193366', $run['style']['foreground_color'] );
		$this->assertTrue( $run['style']['bold'] );
		$this->assertFalse( $run['style']['italic'] );
		$this->assertArrayNotHasKey( 'evil', $run['style'] );
		$bad = Generation_Manager::sanitize_ocr( array( 'lines' => array( array( 'runs' => array( array( 'style' => array( 'foreground_color' => 'red;}' ) ) ) ) ) ) );
		$this->assertSame( '', $bad['lines'][0]['runs'][0]['style']['foreground_color'] );
	}

	public function test_bbox_rejects_non_arrays(): void {
		$this->assertNull( Generation_Manager::sanitize_bbox( 'x' ) );
		$this->assertNull( Generation_Manager::sanitize_bbox( array( 'absolute' => array( 1, 2 ) ) ) );
	}
}
