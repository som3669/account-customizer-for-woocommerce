<?php
/**
 * Tests for menu headings and separators.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

class MenuDividersTest extends TestCase {

	/**
	 * A menu from a list of types, keyed by position ( "0-endpoint", "1-separator", … ).
	 *
	 * @param string[] $types Item types, in order.
	 * @return array
	 */
	private function menu( array $types ): array {
		$menu = array();
		foreach ( $types as $i => $type ) {
			$menu[ $i . '-' . $type ] = array( 'type' => $type );
		}
		return $menu;
	}

	public function test_both_types_are_dividers_and_nothing_else_is(): void {
		$this->assertTrue( acfw_is_divider( array( 'type' => 'heading' ) ) );
		$this->assertTrue( acfw_is_divider( array( 'type' => 'separator' ) ) );
		$this->assertFalse( acfw_is_divider( array( 'type' => 'group' ) ) );
		$this->assertFalse( acfw_is_divider( array() ) );
	}

	public function test_a_menu_without_dividers_is_left_as_it_is(): void {
		$menu = $this->menu( array( 'endpoint', 'group', 'link', 'page', 'endpoint' ) );
		$this->assertSame( $menu, acfw_tidy_dividers( $menu ) );
	}

	public function test_dividers_between_items_stay(): void {
		$menu = $this->menu( array( 'heading', 'endpoint', 'separator', 'heading', 'link' ) );
		$this->assertSame( array_keys( $menu ), array_keys( acfw_tidy_dividers( $menu ) ) );
	}

	public function test_separators_at_the_ends_or_side_by_side_go(): void {
		$menu = $this->menu( array( 'separator', 'endpoint', 'separator', 'separator', 'link', 'separator' ) );
		$this->assertSame( array( '1-endpoint', '3-separator', '4-link' ), array_keys( acfw_tidy_dividers( $menu ) ) );
	}

	public function test_a_heading_with_nothing_under_it_goes(): void {
		$menu = $this->menu( array( 'endpoint', 'heading', 'heading', 'link', 'heading' ) );
		$this->assertSame( array( '0-endpoint', '2-heading', '3-link' ), array_keys( acfw_tidy_dividers( $menu ) ) );
	}

	public function test_dropping_one_divider_does_not_strand_another(): void {
		// The empty heading goes, which leaves the separator before it at the end.
		$menu = $this->menu( array( 'heading', 'endpoint', 'separator', 'heading', 'separator' ) );
		$this->assertSame( array( '0-heading', '1-endpoint' ), array_keys( acfw_tidy_dividers( $menu ) ) );
	}

	public function test_a_menu_of_dividers_only_is_empty(): void {
		$this->assertSame( array(), acfw_tidy_dividers( $this->menu( array( 'heading', 'separator', 'heading' ) ) ) );
	}

	public function test_dividers_link_nowhere(): void {
		$this->assertSame( '', acfw_item_url( 'section', array( 'type' => 'heading' ) ) );
		$this->assertSame( '', acfw_item_url( 'line', array( 'type' => 'separator' ) ) );
	}

	public function test_the_order_tree_keeps_both_types_and_nests_them_in_groups(): void {
		$tree = acfw_sanitize_order_tree(
			array(
				'intro' => array( 'type' => 'heading' ),
				'more'  => array(
					'type'     => 'group',
					'children' => array( 'line' => array( 'type' => 'separator' ) ),
				),
			)
		);

		$this->assertSame( 'heading', $tree['intro']['type'] );
		$this->assertSame( 'separator', $tree['more']['children']['line']['type'] );
	}
}
