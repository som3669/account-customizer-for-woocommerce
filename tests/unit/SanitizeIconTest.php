<?php
/**
 * Tests for acfw_sanitize_icon(), which guards the class strings printed into
 * the menu markup's class attribute.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use Brain\Monkey\Functions;

class SanitizeIconTest extends TestCase {

	/**
	 * @dataProvider provide_icons
	 */
	public function test_it_sanitizes( string $input, string $expected ): void {
		$this->assertSame( $expected, acfw_sanitize_icon( $input ) );
	}

	public function provide_icons(): array {
		return array(
			'font awesome class'  => array( 'fas fa-user', 'fas fa-user' ),
			'dashicon class'      => array( 'dashicons dashicons-cart', 'dashicons dashicons-cart' ),
			'underscores kept'    => array( 'my_icon-2', 'my_icon-2' ),
			'trimmed'             => array( '  fas fa-user  ', 'fas fa-user' ),
			'empty'               => array( '', '' ),
			'quotes dropped'      => array( 'fa" onmouseover="alert(1)', 'fa onmouseoveralert1' ),
			'angle brackets gone' => array( '<span>fas</span>', 'fas' ),
			'script stripped'     => array( '<script>alert(1)</script>fas', 'fas' ),
			'dots dropped'        => array( 'fa.fa-user', 'fafa-user' ),
			'slashes dropped'     => array( 'fa/fa-user', 'fafa-user' ),
			'semicolons dropped'  => array( 'fas;color:red', 'fascolorred' ),
		);
	}

	/**
	 * The output is used inside a double-quoted HTML attribute, so it must never
	 * be able to close that attribute.
	 */
	public function test_output_can_never_break_out_of_an_attribute(): void {
		$payloads = array(
			'" onload="alert(1)',
			"' onload='alert(1)",
			'><img src=x onerror=alert(1)>',
			'fas fa-user" autofocus onfocus="alert(1)',
		);

		foreach ( $payloads as $payload ) {
			$clean = acfw_sanitize_icon( $payload );
			$this->assertDoesNotMatchRegularExpression( '/["\'<>=()]/', $clean, 'Leaked a dangerous character' );
		}
	}

	public function test_dashicons_are_labelled_apart_from_font_awesome(): void {
		$this->assertSame( 'Cart', acfw_icon_label( 'fas fa-cart' ) );
		$this->assertSame( 'Cart (Dashicons)', acfw_icon_label( 'dashicons-cart' ) );
		$this->assertSame( 'dashicons-cart', acfw_sanitize_icon( 'dashicons-cart' ) );
	}

	public function test_the_library_offers_dashicons_in_the_stored_form(): void {
		Functions\when( 'apply_filters' )->returnArg( 2 );
		$list = acfw_icon_list();

		$this->assertContains( 'fas fa-user', $list );
		$this->assertContains( 'dashicons-cart', $list );
		$this->assertSame( count( $list ), count( array_unique( $list ) ), 'No icon is listed twice' );
	}
}
