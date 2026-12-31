<?php
/**
 * Tests for the Advanced Accounts, My Account Menu Builder and Gou readers.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Migrate_Advanced_Accounts;
use ACFW_Migrate_Gou;
use ACFW_Migrate_Menu_Builder;

class MigrateSmallReadersTest extends MigrateTestCase {

	public function test_advanced_accounts_menu_links_and_slugs() {
		$plan = ( new ACFW_Migrate_Advanced_Accounts() )->map(
			array(
				'defaults'            => self::DEFAULTS,
				'order'               => array( 'dashboard', 'orders', 'custom-link-ab12', 'custom-link-cd34', 'downloads', 'edit-account', 'my-points', 'customer-logout' ),
				'titles'              => array(
					'orders'           => 'Purchases',
					'custom-link-ab12' => 'Blog',
					'custom-link-cd34' => 'Tab',
				),
				'slugs'               => array(
					'orders'       => 'purchases',
					'downloads'    => 'downloads',
					'edit-account' => 'Profile Page',
				),
				'icons'               => array(
					'dashboard' => 'fas fa-house',
					'orders'    => 'fas fa-cart-shopping',
				),
				'visible'             => array(
					'downloads' => 0,
					'orders'    => 1,
				),
				'custom'              => array( 'custom-link-ab12', 'custom-link-cd34' ),
				'custom_link_enabled' => array( 'custom-link-ab12' => 1 ),
				'custom_url'          => array( 'custom-link-ab12' => 'https://example.test/blog' ),
				'custom_new_tab'      => array( 'custom-link-ab12' => 1 ),
				'wc_slugs'            => array(
					'orders'          => 'orders',
					'downloads'       => 'downloads',
					'edit-address'    => 'edit-address',
					'payment-methods' => 'payment-methods',
					'edit-account'    => 'edit-account',
					'customer-logout' => 'customer-logout',
				),
				'avatar'              => true,
				'icon_position'       => 'right',
			)
		);
		$items = $plan['items'];

		$this->assertSame( array( 'dashboard', 'orders', 'custom-link-ab12', 'downloads', 'edit-account', 'customer-logout' ), array_keys( $items ) );
		$this->assertSame( 'fas fa-home', $items['dashboard']['icon'] );
		$this->assertSame( 'Purchases', $items['orders']['label'] );
		$this->assertSame( 'fas fa-shopping-cart', $items['orders']['icon'] );
		$this->assertSame( 'link', $items['custom-link-ab12']['type'] );
		$this->assertSame( 'https://example.test/blog', $items['custom-link-ab12']['url'] );
		$this->assertTrue( $items['custom-link-ab12']['target_blank'] );
		$this->assertFalse( $items['downloads']['active'] );
		$this->assertTrue( $items['edit-account']['active'] );

		$this->assertSame(
			array(
				'woocommerce_myaccount_orders_endpoint'       => 'purchases',
				'woocommerce_myaccount_edit_account_endpoint' => 'profile-page',
			),
			$plan['wc_slugs']
		);
		$this->assertSame( 'yes', $plan['design']['acfw_avatar_upload'] );
		$this->assertSame(
			array(
				'meta' => 'custom_avatar',
				'kind' => 'url',
			),
			$plan['avatar']
		);
		$this->assertNote( '1 content tab from their Premium edition', $plan['notes'] );
		$this->assertNote( 'Icons sit before the label', $plan['notes'] );
	}

	public function test_advanced_accounts_with_nothing_saved_keeps_the_store_menu() {
		$plan = ( new ACFW_Migrate_Advanced_Accounts() )->map( array( 'defaults' => self::DEFAULTS ) );
		$this->assertSame( array_keys( self::DEFAULTS ), array_keys( $plan['items'] ) );
		$this->assertSame( array(), $plan['wc_slugs'] );
		$this->assertArrayNotHasKey( 'design', $plan );
		$this->assertSame( array(), $plan['notes'] );
	}

	public function test_menu_builder_items_badges_and_content() {
		$plan  = ( new ACFW_Migrate_Menu_Builder() )->map(
			array(
				'defaults' => self::DEFAULTS,
				'items'    => array(
					array(
						'id'          => 'dashboard',
						'title'       => 'Home',
						'type'        => 'endpoint',
						'endpoint'    => 'dashboard',
						'icon'        => 'dashicons dashicons-admin-home',
						'content'     => '<p>Ignored on WooCommerce pages</p>',
						'enabled'     => true,
						'description' => 'Start here',
					),
					array(
						'id'          => 'orders',
						'title'       => 'Orders',
						'type'        => 'endpoint',
						'endpoint'    => 'orders',
						'badge_count' => 'orders',
						'roles'       => array( 'customer' ),
						'enabled'     => true,
					),
					array(
						'id'   => 'sep_1',
						'type' => 'separator',
					),
					array(
						'id'        => 'rewards',
						'title'     => 'Rewards',
						'type'      => 'endpoint',
						'endpoint'  => 'my-rewards',
						'content'   => '<p>Points</p>',
						'badge'     => 'New',
						'css_class' => 'promo',
						'enabled'   => false,
					),
					array(
						'id'     => 'help',
						'title'  => 'Help',
						'type'   => 'link',
						'url'    => 'https://example.test/help',
						'target' => '_blank',
					),
				),
			)
		);
		$items = $plan['items'];

		$this->assertSame( array( 'dashboard', 'orders', 'sep-1', 'my-rewards', 'help' ), array_keys( $items ) );
		$this->assertSame( 'dashicons-admin-home', $items['dashboard']['icon'] );
		$this->assertArrayNotHasKey( 'content', $items['dashboard'] );
		$this->assertSame( 'roles', $items['orders']['visibility'] );
		$this->assertSame( 'separator', $items['sep-1']['type'] );

		$rewards = $items['my-rewards'];
		$this->assertFalse( $rewards['active'] );
		$this->assertSame( 'my-rewards', $rewards['slug'] );
		$this->assertSame( '<p>Points</p>', $rewards['content'] );
		$this->assertSame( 'override', $rewards['content_position'] );
		$this->assertSame( 'New', $rewards['badge'] );
		$this->assertSame( 'promo', $rewards['class'] );

		$this->assertSame( 'https://example.test/help', $items['help']['url'] );
		$this->assertTrue( $items['help']['target_blank'] );

		$this->assertSame( 'hide', $plan['unlisted'], 'Their menu replaced the store menu wholesale.' );
		$this->assertSame( 'yes', $plan['design']['acfw_show_counts'] );
		$this->assertNote( 'Descriptions under menu labels', $plan['notes'] );
	}

	private function gou_raw() {
		$row = function ( $id, $parent, $title, $slug, $old, $type, $order, $extra = array() ) {
			return array_merge(
				array(
					'id'          => (string) $id,
					'parent_id'   => (string) $parent,
					'menu_title'  => $title,
					'slug'        => $slug,
					'old_slug'    => $old,
					'is_active'   => 't',
					'menu_order'  => (string) $order,
					'menu_type'   => $type,
					'custom_link' => '',
					'page_id'     => '0',
					'user_roles'  => '',
				),
				$extra
			);
		};
		return array(
			'defaults' => self::DEFAULTS,
			'rows'     => array(
				$row( 1, 0, 'Dashboard', 'dashboard', 'dashboard', 'default', 1 ),
				$row( 2, 0, 'Shop', 'shop', '', 'default', 2 ),
				$row( 3, 2, 'Orders', 'my-orders', 'orders', 'default', 3, array( 'user_roles' => 'customer,subscriber' ) ),
				$row( 4, 3, 'Downloads', 'downloads', 'downloads', 'default', 4, array( 'is_active' => 'f' ) ),
				$row( 5, 0, 'Rewards', 'rewards', '', 'page', 5, array( 'page_id' => '40' ) ),
				$row( 6, 0, 'Shop\\\'s blog', 'blog', '', 'link', 6, array( 'custom_link' => 'https://example.test/blog' ) ),
				$row( 7, 0, 'Members', 'members-area', 'members-area', 'default', 7 ),
				$row( 8, 0, 'Guide', 'guide', '', 'page', 8, array( 'page_id' => '41' ) ),
			),
			'pages'    => array(
				40 => array(
					'content'   => '<!-- wp:paragraph --><p>Points</p><!-- /wp:paragraph -->',
					'elementor' => false,
				),
				41 => array(
					'content'   => '<p>Read me</p>',
					'elementor' => true,
				),
			),
			'enabled'  => false,
			'layout'   => array(
				'type'            => 'top',
				'menu_color'      => '#111111',
				'menu_hover'      => '#ff0000',
				'menu_background' => 'rgba(255,255,255,0.5)',
			),
		);
	}

	public function test_gou_rows_become_groups_pages_and_links() {
		$plan  = ( new ACFW_Migrate_Gou() )->map( $this->gou_raw() );
		$items = $plan['items'];

		$this->assertSame( array( 'dashboard', 'shop', 'rewards', 'blog', 'guide' ), array_keys( $items ) );

		$shop = $items['shop'];
		$this->assertSame( 'group', $shop['type'] );
		$this->assertSame( array( 'orders', 'downloads' ), array_keys( $shop['children'] ), 'A grandchild moves up into the top group.' );
		$this->assertSame( array( 'customer', 'subscriber' ), $shop['children']['orders']['usr_roles'] );
		$this->assertFalse( $shop['children']['downloads']['active'] );

		$this->assertSame( 'block', $items['rewards']['editor_type'] );
		$this->assertSame( 'override', $items['rewards']['content_position'] );
		$this->assertSame( 'rewards', $items['rewards']['slug'] );
		$this->assertSame( 'classic', $items['guide']['editor_type'] );

		$this->assertSame( 'link', $items['blog']['type'] );
		$this->assertSame( "Shop's blog", $items['blog']['label'] );
		$this->assertSame( 'https://example.test/blog', $items['blog']['url'] );

		$this->assertNote( 'switched off on this site', $plan['notes'] );
		$this->assertNote( 'more than one level deep', $plan['notes'] );
		$this->assertNote( 'built with Elementor', $plan['notes'] );
	}

	public function test_gou_layout_colours() {
		$design = ( new ACFW_Migrate_Gou() )->map( $this->gou_raw() )['design'];
		$this->assertSame(
			array(
				'acfw_menu_position' => 'horizontal',
				'acfw_text_color'    => '#111111',
				'acfw_accent_color'  => '#ff0000',
			),
			$design
		);
	}
}
