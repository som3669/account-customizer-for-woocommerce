<?php
/**
 * Tests for the banner icon markup.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Banners;
use Brain\Monkey\Functions;
use ReflectionMethod;

class BannerIconTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
	}

	/**
	 * Call the protected static method under test.
	 *
	 * @param array $banner Banner options.
	 * @return string
	 */
	private function markup( array $banner ): string {
		$method = new ReflectionMethod( ACFW_Banners::class, 'icon_markup' );
		$method->setAccessible( true );
		return $method->invoke(
			null,
			$banner + array(
				'icon'        => '',
				'icon_url'    => '',
				'icon_source' => 'choose',
				'icon_width'  => 32,
			)
		);
	}

	public function test_a_dashicon_gets_the_chosen_size(): void {
		$html = $this->markup( array( 'icon' => 'dashicons-cart' ) );

		$this->assertStringContainsString( 'dashicons dashicons-cart', $html );
		$this->assertStringContainsString( 'font-size:32px;width:32px;height:32px;', $html );
	}

	public function test_a_font_awesome_icon_gets_the_chosen_size(): void {
		$html = $this->markup( array( 'icon' => 'fas fa-gift' ) );

		$this->assertStringContainsString( 'fas fa-gift', $html );
		$this->assertStringContainsString( 'font-size:32px;', $html );
	}

	public function test_a_dashicon_without_a_width_uses_the_default(): void {
		$html = $this->markup(
			array(
				'icon'       => 'dashicons-heart',
				'icon_width' => 0,
			)
		);

		$this->assertStringContainsString( 'font-size:40px;width:40px;height:40px;', $html );
	}
}
