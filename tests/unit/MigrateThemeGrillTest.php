<?php
/**
 * Tests for the ThemeGrill ( Customize My Account Page ) reader.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Migrate_ThemeGrill;

class MigrateThemeGrillTest extends MigrateTestCase {

	private function raw( array $over = array() ) {
		return array_merge(
			array(
				'defaults'      => self::DEFAULTS,
				'endpoints'     => array(
					'dashboard'       => array(
						'type'             => 'endpoint',
						'enable'           => true,
						'label'            => 'Home',
						'icon'             => 'fas fa-home',
						'content'          => '<p>Hi {{first_name}} at {{site_name}} {{page_url}}</p>',
						'content_position' => 'before',
					),
					'shop-group'      => array(
						'type'     => 'group',
						'enable'   => true,
						'label'    => 'Shopping',
						'icon'     => 'fas fa-shopping-cart',
						'children' => array(
							'orders'    => array(
								'type'      => 'endpoint',
								'enable'    => true,
								'label'     => 'My orders',
								'class'     => array( 'one', 'two' ),
								'user_role' => array( 'customer' ),
							),
							'downloads' => array(
								'type'   => 'endpoint',
								'enable' => false,
								'label'  => '',
							),
						),
					),
					// A page of a plugin that is gone.
					'members-area'    => array(
						'type'  => 'endpoint',
						'label' => 'Members',
					),
					// The free edition's untouched sample page.
					'tgwc-custom'     => array(
						'type'    => 'endpoint',
						'is_free' => true,
						'enable'  => false,
						'label'   => 'Custom',
						'slug'    => 'tgwc-custom',
						'content' => '',
					),
					'my-rewards'      => array(
						'type'             => 'endpoint',
						'enable'           => true,
						'label'            => 'Rewards',
						'slug'             => 'my-rewards',
						'content'          => '<p>Points</p>',
						'content_position' => 'after',
						'choose_icon_type' => 'custom_icon_upload',
						'custom_icon'      => '12',
					),
					'help-link'       => array(
						'type'    => 'link',
						'enable'  => true,
						'label'   => 'Help',
						'url'     => 'https://example.test/help',
						'new_tab' => true,
						'icon'    => 'fas fa-question-circle',
					),
					'customer-logout' => array(
						'type'             => 'endpoint',
						'enable'           => true,
						'label'            => 'Sign out',
						'content_position' => 'main',
					),
				),
				'customize'     => array(),
				'settings'      => array(
					'default_endpoint'              => 'orders',
					'enable_ajax_navigation'        => true,
					'group_accordion_default_state' => 'expanded',
					'custom_avatar'                 => true,
				),
				'logout_button' => '1',
				'icon_urls'     => array( 12 => 'https://example.test/wp-content/uploads/rewards.png' ),
			),
			$over
		);
	}

	public function test_menu_keeps_order_groups_content_and_custom_pages() {
		$plan  = ( new ACFW_Migrate_ThemeGrill() )->map( $this->raw() );
		$items = $plan['items'];

		$this->assertSame( array( 'dashboard', 'shop-group', 'my-rewards', 'help-link', 'customer-logout' ), array_keys( $items ) );

		$this->assertSame( 'Home', $items['dashboard']['label'] );
		$this->assertSame( 'fas fa-home', $items['dashboard']['icon'] );
		$this->assertSame( '<p>Hi {first_name} at {site_title} {{page_url}}</p>', $items['dashboard']['content'] );
		$this->assertSame( 'before', $items['dashboard']['content_position'] );
		$this->assertSame( 'classic', $items['dashboard']['editor_type'] );

		$group = $items['shop-group'];
		$this->assertSame( 'group', $group['type'] );
		$this->assertSame( array( 'orders', 'downloads' ), array_keys( $group['children'] ) );
		$this->assertSame( 'one two', $group['children']['orders']['class'] );
		$this->assertSame( 'roles', $group['children']['orders']['visibility'] );
		$this->assertSame( array( 'customer' ), $group['children']['orders']['usr_roles'] );
		$this->assertFalse( $group['children']['downloads']['active'] );

		$rewards = $items['my-rewards'];
		$this->assertSame( 'my-rewards', $rewards['slug'] );
		$this->assertSame( 'override', $rewards['content_position'] );
		$this->assertSame( 'upload', $rewards['icon_source'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/rewards.png', $rewards['icon_url'] );
		$this->assertArrayNotHasKey( 'icon', $rewards );

		$this->assertSame( 'link', $items['help-link']['type'] );
		$this->assertSame( 'https://example.test/help', $items['help-link']['url'] );
		$this->assertTrue( $items['help-link']['target_blank'] );

		$this->assertSame( 'override', $items['customer-logout']['content_position'] );
		$this->assertArrayNotHasKey( 'content', $items['customer-logout'] );
	}

	public function test_settings_avatar_and_notes() {
		$plan = ( new ACFW_Migrate_ThemeGrill() )->map( $this->raw() );

		$this->assertSame(
			array(
				'acfw_default_endpoint' => 'orders',
				'acfw_ajax_navigation'  => 'yes',
			),
			$plan['settings']
		);
		$this->assertSame( 'yes', $plan['design']['acfw_group_open'] );
		$this->assertSame( 'yes', $plan['design']['acfw_avatar_enable'] );
		$this->assertSame( 'yes', $plan['design']['acfw_avatar_upload'] );
		$this->assertSame(
			array(
				'meta' => 'tgwc_avatar_image',
				'kind' => 'id',
			),
			$plan['avatar']
		);
		$this->assertNote( 'Log out was a button', $plan['notes'] );
		$this->assertNote( '{{page_url}}', $plan['notes'] );
	}

	public function test_landing_page_pointing_at_a_left_out_page_is_dropped() {
		$raw                                 = $this->raw();
		$raw['settings']['default_endpoint'] = 'members-area';
		$plan                                = ( new ACFW_Migrate_ThemeGrill() )->map( $raw );
		$this->assertArrayNotHasKey( 'acfw_default_endpoint', $plan['settings'] );
	}

	public function test_custom_palette_colours_and_customizer_design() {
		$plan = ( new ACFW_Migrate_ThemeGrill() )->map(
			$this->raw(
				array(
					'customize' => array(
						'layout'     => array(
							'menu_position' => 'tab',
							'menu_style'    => 'modern',
							'color_palette' => array(
								'activePalette' => array( 'modern' => 'custom_1' ),
								'palettes'      => array(
									'custom_1' => array(
										'colors' => array(
											'item_text'       => array(
												'normal' => '#333333',
												'active' => 'rgba(0, 128, 0, 1)',
											),
											'item_background' => array(
												'normal' => '#ffffff',
												'hover'  => 'rgba(0,0,0,0.05)',
											),
										),
									),
								),
							),
						),
						'navigation' => array(
							'font_size' => '16',
							'show_icon' => false,
						),
						'avatar'     => array(
							'type'              => 'circle',
							'default'           => 'https://example.test/a.png',
							'upload_size_limit' => '1024',
						),
					),
				)
			)
		);
		$design = $plan['design'];

		$this->assertSame( 'horizontal', $design['acfw_menu_position'] );
		$this->assertSame( 'modern', $design['acfw_menu_style'] );
		$this->assertSame( '#008000', $design['acfw_accent_color'] );
		$this->assertSame( '#333333', $design['acfw_text_color'] );
		$this->assertSame( '#ffffff', $design['acfw_menu_bg'] );
		$this->assertArrayNotHasKey( 'acfw_hover_bg', $design, 'A see-through hover is left out.' );
		$this->assertSame( 16, $design['acfw_font_size'] );
		$this->assertSame( 'no', $design['acfw_show_icons'] );
		$this->assertSame( 'circle', $design['acfw_avatar_shape'] );
		$this->assertSame( 'https://example.test/a.png', $design['acfw_avatar_image'] );
		$this->assertSame( 1024, $design['acfw_avatar_upload_max'] );
	}

	public function test_built_in_palette_gives_its_accent_and_legacy_layout_its_side() {
		$plan = ( new ACFW_Migrate_ThemeGrill() )->map(
			$this->raw(
				array(
					'customize' => array(
						'layout'  => array(
							'menu_style'    => 'classic',
							'color_palette' => array( 'activePalette' => array( 'classic' => 'classic_royal_blue' ) ),
						),
						'wrapper' => array(
							'menu_style'       => 'sidebar',
							'sidebar_position' => 'right',
						),
					),
				)
			)
		);
		$this->assertSame( '#1e40af', $plan['design']['acfw_accent_color'] );
		$this->assertSame( 'classic', $plan['design']['acfw_menu_style'] );
		$this->assertSame( 'vertical-right', $plan['design']['acfw_menu_position'] );
	}

	public function test_empty_set_up_gives_an_empty_menu() {
		$plan = ( new ACFW_Migrate_ThemeGrill() )->map( array( 'defaults' => self::DEFAULTS ) );
		$this->assertSame( array(), $plan['items'] );
		$this->assertSame( array(), $plan['design'] );
		$this->assertSame( array(), $plan['notes'] );
	}
}
