<?php
/**
 * Tests for the SysBasics ( Customize My Account for WooCommerce ) reader.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Migrate_SysBasics;

class MigrateSysBasicsTest extends MigrateTestCase {

	private function raw() {
		return array(
			'defaults'  => self::DEFAULTS,
			'menu'      => array(
				'dashboard'          => array(
					'show'          => 'yes',
					'endpoint_name' => 'Dashboard',
					'wcmamtx_type'  => 'endpoint',
					'parent'        => 'none',
					'icon_source'   => 'custom',
					'icon'          => 'fa fa-tachometer-alt',
					'content_dash'  => '<p>Welcome {first_name} to {site_name} {user_ip_address}</p>',
				),
				'custom-group-1'     => array(
					'endpoint_name'      => 'Shopping',
					'wcmamtx_type'       => 'group',
					'parent'             => 'none',
					'group_open_default' => '01',
				),
				'orders'             => array(
					'endpoint_name' => 'Orders',
					'wcmamtx_type'  => 'endpoint',
					'parent'        => 'custom-group-1',
					'count_bubble'  => '01',
					'count_of'      => 'order_count',
					'visibleto'     => 'specific',
					'roles'         => array( 'customer' ),
					'content'       => '<p>Not placed on this page</p>',
				),
				'downloads'          => array(
					'endpoint_name'    => 'Files',
					'wcmamtx_type'     => 'endpoint',
					'parent'           => 'custom-group-1',
					'show'             => 'no',
					'content'          => '<p>Your files</p>',
					'content_settings' => 'before',
				),
				'custom-separater-1' => array(
					'endpoint_name' => '',
					'wcmamtx_type'  => 'separater',
					'parent'        => 'none',
				),
				'custom-heading-1'   => array(
					'endpoint_name' => 'More',
					'wcmamtx_type'  => 'heading',
					'parent'        => 'none',
				),
				'custom-endpoint-1'  => array(
					'endpoint_name' => 'Rewards',
					'endpoint_key'  => 'rewards',
					'wcmamtx_type'  => 'endpoint',
					'parent'        => 'none',
					'content'       => '<p>Points</p>',
					'icon_source'   => 'dashicon',
					'dashicon'      => 'dashicons-star-filled',
					'visibleto'     => 'specific_exclude',
					'roles'         => array( 'wholesale' ),
				),
				'custom-link-1'      => array(
					'endpoint_name'    => 'Blog',
					'wcmamtx_type'     => 'link',
					'parent'           => 'none',
					'link_inputtarget' => 'https://example.test/blog',
					'link_targetblank' => '01',
					'visibleto'        => 'specific_user',
					'users'            => array( '5', 'x' ),
				),
				'edit-account'       => array(
					'endpoint_name' => 'Account',
					'wcmamtx_type'  => 'endpoint',
					'parent'        => 'none',
					'visibleto'     => 'specific_exclude_user',
					'class'         => 'a,b',
					'content'       => '<p>Before the form</p>',
				),
				// Another plugin's page, now gone.
				'members-area'       => array(
					'endpoint_name' => 'Members',
					'third_party'   => 'yes',
				),
				// An item saved as a plain label.
				'customer-logout'    => 'Log out',
			),
			'layout'    => array(
				'guest_dashboard_enable' => '01',
				'google_social_login'    => 'yes',
			),
			'legacy'    => array( 'menu_position' => 'right' ),
			'avatar'    => array(
				'disable_avatar'      => 'yes',
				'allow_avatar_change' => 'yes',
				'round_avatar'        => 'no',
				'avatar_size'         => '120',
				'webcam_capture'      => 'yes',
			),
			'icon_urls' => array(),
		);
	}

	public function test_flat_menu_becomes_a_tree_with_every_item_type() {
		$items = ( new ACFW_Migrate_SysBasics() )->map( $this->raw() )['items'];

		$this->assertSame( array( 'dashboard', 'custom-group-1', 'custom-separater-1', 'custom-heading-1', 'rewards', 'custom-link-1', 'edit-account', 'customer-logout' ), array_keys( $items ) );
		$this->assertSame( 'fas fa-tachometer-alt', $items['dashboard']['icon'] );
		$this->assertArrayNotHasKey( 'content', $items['dashboard'], 'The dashboard intro becomes the notice, not page content.' );

		$group = $items['custom-group-1'];
		$this->assertSame( 'group', $group['type'] );
		$this->assertTrue( $group['open'] );
		$this->assertSame( array( 'orders', 'downloads' ), array_keys( $group['children'] ) );
		$this->assertSame( 'roles', $group['children']['orders']['visibility'] );
		$this->assertFalse( $group['children']['downloads']['active'] );
		$this->assertSame( '<p>Your files</p>', $group['children']['downloads']['content'] );
		$this->assertSame( 'before', $group['children']['downloads']['content_position'] );

		$this->assertSame( 'separator', $items['custom-separater-1']['type'] );
		$this->assertSame( 'heading', $items['custom-heading-1']['type'] );
		$this->assertSame( 'More', $items['custom-heading-1']['label'] );

		$rewards = $items['rewards'];
		$this->assertFalse( $rewards['active'], 'Their free version never shows custom pages.' );
		$this->assertSame( 'rewards', $rewards['slug'] );
		$this->assertSame( 'override', $rewards['content_position'] );
		$this->assertSame( 'dashicons-star-filled', $rewards['icon'] );
		$this->assertSame( 'except', $rewards['visibility'] );
		$this->assertSame( array( 'wholesale' ), $rewards['usr_roles'] );

		$this->assertSame( 'https://example.test/blog', $items['custom-link-1']['url'] );
		$this->assertTrue( $items['custom-link-1']['target_blank'] );
		$this->assertSame( array( 5 ), $items['custom-link-1']['vis_users'] );

		$this->assertSame( 'a b', $items['edit-account']['class'] );
		$this->assertSame( '<p>Before the form</p>', $items['edit-account']['content'] );
		$this->assertSame( 'after', $items['edit-account']['content_position'] );
		$this->assertArrayNotHasKey( 'content', $group['children']['orders'], 'Their content only showed on the pages they placed it on.' );
		$this->assertSame( 'Log out', $items['customer-logout']['label'] );
		$this->assertTrue( $items['customer-logout']['active'] );
	}

	public function test_design_reads_their_inverted_avatar_flags() {
		$design = ( new ACFW_Migrate_SysBasics() )->map( $this->raw() )['design'];

		$this->assertSame( 'vertical-right', $design['acfw_menu_position'] );
		$this->assertSame( 'yes', $design['acfw_show_counts'] );
		$this->assertSame( 'yes', $design['acfw_avatar_enable'], 'disable_avatar = yes shows the picture.' );
		$this->assertSame( 'no', $design['acfw_avatar_upload'], 'allow_avatar_change = yes stops changes.' );
		$this->assertSame( 'square', $design['acfw_avatar_shape'] );
		$this->assertSame( 120, $design['acfw_avatar_size'] );
		$this->assertSame( 'yes', $design['acfw_avatar_camera'] );
		$this->assertArrayNotHasKey( 'acfw_avatar_crop', $design );
	}

	public function test_dashboard_intro_notes_aliases_and_avatar() {
		$plan = ( new ACFW_Migrate_SysBasics() )->map( $this->raw() );

		$this->assertSame( '<p>Welcome {first_name} to {site_title} {user_ip_address}</p>', $plan['settings']['acfw_dashboard_notice'] );
		$this->assertSame( array( 'sysbasics_dashboard_menu', 'sysbasics_user_avatar' ), $plan['aliases'] );
		$this->assertSame(
			array(
				'meta' => 'sysbasics_user_avatar',
				'kind' => 'sizes',
			),
			$plan['avatar']
		);
		$this->assertNote( '1 custom page is saved', $plan['notes'] );
		$this->assertNote( 'Hiding an item from chosen customers', $plan['notes'] );
		$this->assertNote( 'guest dashboard', $plan['notes'] );
		$this->assertNote( 'Google and Facebook login', $plan['notes'] );
		$this->assertNote( '{user_ip_address}', $plan['notes'] );
	}

	public function test_horizontal_menu_wins_over_the_side() {
		$raw                              = $this->raw();
		$raw['legacy']['horizontal_menu'] = 'yes';
		$this->assertSame( 'horizontal', ( new ACFW_Migrate_SysBasics() )->map( $raw )['design']['acfw_menu_position'] );
	}

	public function test_child_of_a_missing_group_stays_at_the_top() {
		$raw = $this->raw();
		unset( $raw['menu']['custom-group-1'] );
		$items = ( new ACFW_Migrate_SysBasics() )->map( $raw )['items'];
		$this->assertArrayHasKey( 'orders', $items );
		$this->assertArrayHasKey( 'downloads', $items );
	}
}
