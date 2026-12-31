<?php
/**
 * Tests for Elementor templates as account page content.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use Brain\Monkey\Functions;

class ElementorContentTest extends TestCase {

	/**
	 * The template IDs the stand-in renderer was asked for, with the CSS flag.
	 *
	 * @var array
	 */
	public static $rendered = array();

	protected function setUp(): void {
		parent::setUp();
		self::$rendered = array();
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- a stand-in for Elementor's singleton, defined once.
			eval(
				'namespace Elementor; class Plugin { public $frontend; public static function instance() { $p = new self(); $p->frontend = new class() { public function get_builder_content_for_display( $id, $with_css ) { \ACFW\Tests\Unit\ElementorContentTest::$rendered[] = array( $id, $with_css ); return "<div class=\"elementor\">Hi {first_name}</div>"; } }; return $p; } }'
			);
		}
	}

	/**
	 * Elementor loaded or not.
	 *
	 * @param bool $on Loaded.
	 */
	private function elementor( bool $on ): void {
		Functions\when( 'did_action' )->alias(
			function ( $hook ) use ( $on ) {
				return 'elementor/loaded' === $hook && $on ? 1 : 0;
			}
		);
	}

	public function test_only_known_editors_are_kept(): void {
		$this->assertSame( 'elementor', acfw_item_editor_type( array( 'editor_type' => 'elementor' ) ) );
		$this->assertSame( 'block', acfw_item_editor_type( array( 'editor_type' => 'block' ) ) );
		$this->assertSame( 'classic', acfw_item_editor_type( array( 'editor_type' => 'divi' ) ) );
		$this->assertSame( 'classic', acfw_item_editor_type( array() ) );
	}

	public function test_classic_and_block_content_work_as_before(): void {
		$this->elementor( false );

		$this->assertTrue( acfw_item_has_content( array( 'content' => '<p>Hi</p>' ) ) );
		$this->assertTrue(
			acfw_item_has_content(
				array(
					'editor_type' => 'block',
					'content'     => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->',
				)
			)
		);
		$this->assertFalse( acfw_item_has_content( array( 'content' => '' ) ) );
		$this->assertFalse( acfw_item_has_content( null ) );
	}

	public function test_an_elementor_template_counts_only_while_elementor_is_active(): void {
		$item = array(
			'editor_type'  => 'elementor',
			'elementor_id' => 12,
			'content'      => '<p>Old classic text</p>',
		);

		$this->elementor( false );
		$this->assertFalse( acfw_item_has_content( $item ), 'Elementor off: the page shows its usual content' );

		$this->elementor( true );
		$this->assertTrue( acfw_item_has_content( $item ) );
		$this->assertFalse( acfw_item_has_content( array( 'editor_type' => 'elementor' ) ), 'No template chosen' );
	}

	public function test_only_a_published_library_template_is_rendered(): void {
		$this->elementor( true );
		Functions\when( 'get_post_type' )->alias(
			function ( $id ) {
				return 12 === $id || 13 === $id ? 'elementor_library' : 'page';
			}
		);
		Functions\when( 'get_post_status' )->alias(
			function ( $id ) {
				return 13 === $id ? 'draft' : 'publish';
			}
		);

		$this->assertSame( '<div class="elementor">Hi {first_name}</div>', acfw_elementor_content( '12' ) );
		$this->assertSame( array( array( 12, true ) ), self::$rendered, 'Rendered once, with its CSS inline' );
		$this->assertSame( '', acfw_elementor_content( 13 ), 'A draft template' );
		$this->assertSame( '', acfw_elementor_content( 40 ), 'A page, not a template' );
		$this->assertSame( '', acfw_elementor_content( 0 ) );
		$this->assertCount( 1, self::$rendered );
	}

	public function test_nothing_is_rendered_while_elementor_is_off(): void {
		$this->elementor( false );

		$this->assertSame( '', acfw_elementor_content( 12 ) );
		$this->assertSame( array(), acfw_elementor_templates() );
		$this->assertSame( array(), self::$rendered );
	}
}
