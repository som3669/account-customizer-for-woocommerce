<?php
/**
 * Tests for the Coder IT ( My Account Customize for WP ) reader.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Migrate_CoderIT;

class MigrateCoderItTest extends MigrateTestCase {

	private function raw( array $settings = array(), array $over = array() ) {
		return array_merge(
			array(
				'defaults'     => self::DEFAULTS,
				'settings'     => array_merge(
					array(
						'endpoints'                  => array(
							'orders'          => '1',
							'dashboard'       => '1',
							'rewards'         => '1',
							'customer-logout' => '1',
							'members-area'    => '1',
						),
						'endpoint_labels'            => array(
							'orders'    => 'Purchases',
							'dashboard' => '',
						),
						'endpoint_icons'             => array( 'orders' => 'dashicons-cart' ),
						'custom_endpoints'           => array(
							array(
								'title'   => 'Rewards',
								'slug'    => 'rewards',
								'icon'    => 'dashicons-star-filled',
								'content' => '<p>Hi {first_name} {member_since} {foo}</p>',
								'enabled' => 1,
								'roles'   => array( 'customer' ),
							),
							array(
								'title'   => 'Wishlist',
								'slug'    => 'wishlist',
								'content' => 'x',
								'enabled' => 1,
							),
							array(
								'title'   => 'Support',
								'slug'    => 'support',
								'content' => 'y',
								'enabled' => 1,
							),
							array(
								'title'   => '',
								'slug'    => 'old',
								'content' => '',
								'enabled' => 0,
							),
						),
						'page_builder'               => 'wp_editor',
						'menu_position'              => 'horizontal',
						'select_design'              => 'dark_design',
						'enable_custom_colors'       => 1,
						'cits_navigation_colors'     => array(
							'active_bg'  => '#000000',
							'icon_color' => '#ff6600',
							'text'       => '#222222',
							'item_bg'    => '#000000',
							'hover_bg'   => 'rgb(240, 240, 240)',
						),
						'macfw_font_settings'        => array(
							'enable'   => 1,
							'nav_size' => '15',
						),
						'macfw_show_order_count'     => 1,
						'cits_display_avatar'        => 1,
						'cits_disable_avatar_upload' => 1,
						'cits_avatar_size'           => '90',
						'cits_hide_username'         => 1,
						'macfw_greeting_show'        => 1,
						'macfw_greeting_text'        => 'Hello {first_name}',
					),
					$settings
				),
				'pro'          => false,
				'pages'        => array(),
				'registration' => array(
					'enable_custom_fields' => 1,
					'fields'               => array(
						array(
							'builtin' => 1,
							'key'     => 'billing_phone',
							'label'   => 'Phone',
							'enabled' => 1,
						),
						array(
							'key'              => 'company_size',
							'label'            => 'Company size',
							'type'             => 'select',
							'options'          => 'Small, Large',
							'required'         => 1,
							'show_on_register' => 1,
							'show_on_edit'     => 1,
							'enabled'          => 1,
							'description'      => 'How big',
						),
						array(
							'key'     => 'site',
							'label'   => 'Website',
							'type'    => 'url',
							'enabled' => 1,
						),
						array(
							'key'     => 'off',
							'label'   => 'Off',
							'type'    => 'text',
							'enabled' => 0,
						),
					),
				),
				'login'        => array( 'enable_custom_login' => 1 ),
				'auth'         => array( 'twofa_enable' => 1 ),
				'banner'       => array(),
			),
			$over
		);
	}

	public function test_saved_menu_order_tabs_after_pages_and_logout_last() {
		$plan  = ( new ACFW_Migrate_CoderIT() )->map( $this->raw() );
		$items = $plan['items'];

		$this->assertSame( array( 'orders', 'dashboard', 'rewards', 'wishlist', 'support', 'old', 'customer-logout' ), array_keys( $items ) );
		$this->assertSame( 'hide', $plan['unlisted'], 'Pages left out of a saved menu were switched off there.' );

		$this->assertSame( 'Purchases', $items['orders']['label'] );
		$this->assertSame( 'dashicons-cart', $items['orders']['icon'] );
		$this->assertSame( '', $items['dashboard']['label'], 'An empty label falls back to the store’s label on save.' );

		$rewards = $items['rewards'];
		$this->assertTrue( $rewards['active'] );
		$this->assertSame( 'rewards', $rewards['slug'] );
		$this->assertSame( 'override', $rewards['content_position'] );
		$this->assertSame( '<p>Hi {first_name} {member_since} {foo}</p>', $rewards['content'] );
		$this->assertSame( 'classic', $rewards['editor_type'] );
		$this->assertSame( 'dashicons-star-filled', $rewards['icon'] );
		$this->assertSame( array( 'customer' ), $rewards['usr_roles'] );

		$this->assertTrue( $items['wishlist']['active'] );
		$this->assertFalse( $items['support']['active'], 'Their free version shows two tabs only.' );
		$this->assertFalse( $items['old']['active'] );
		$this->assertSame( 'Old', $items['old']['label'] );

		$this->assertNote( '1 tab was switched on but hidden', $plan['notes'] );
		$this->assertNote( 'custom login page', $plan['notes'] );
		$this->assertNote( 'Two-step login', $plan['notes'] );
		$this->assertNote( '{foo}', $plan['notes'] );
	}

	public function test_pro_licence_keeps_every_tab_on() {
		$items = ( new ACFW_Migrate_CoderIT() )->map( $this->raw( array(), array( 'pro' => true ) ) )['items'];
		$this->assertTrue( $items['support']['active'] );
	}

	public function test_menu_never_saved_uses_the_store_order() {
		$settings = $this->raw()['settings'];
		unset( $settings['endpoints'] );
		$plan = ( new ACFW_Migrate_CoderIT() )->map( $this->raw( array(), array( 'settings' => $settings ) ) );

		$this->assertSame( array( 'dashboard', 'orders', 'downloads', 'edit-address', 'payment-methods', 'edit-account', 'rewards', 'wishlist', 'support', 'old', 'customer-logout' ), array_keys( $plan['items'] ) );
		$this->assertSame( 'show', $plan['unlisted'] );
	}

	public function test_block_pages_come_over_and_builder_pages_raise_a_note() {
		$tabs = array(
			array(
				'title'   => 'Rewards',
				'slug'    => 'rewards',
				'page_id' => 40,
				'enabled' => 1,
			),
		);

		$plan = ( new ACFW_Migrate_CoderIT() )->map(
			$this->raw(
				array(
					'page_builder'     => 'gutenberg',
					'custom_endpoints' => $tabs,
				),
				array( 'pages' => array( 40 => '<!-- wp:paragraph --><p>Points</p><!-- /wp:paragraph -->' ) )
			)
		);
		$this->assertSame( 'block', $plan['items']['rewards']['editor_type'] );
		$this->assertSame( '<!-- wp:paragraph --><p>Points</p><!-- /wp:paragraph -->', $plan['items']['rewards']['content'] );

		$plan = ( new ACFW_Migrate_CoderIT() )->map(
			$this->raw(
				array(
					'page_builder'     => 'elementor',
					'custom_endpoints' => $tabs,
				)
			)
		);
		$this->assertArrayNotHasKey( 'content', $plan['items']['rewards'] );
		$this->assertNote( 'Elementor or Bricks', $plan['notes'] );
	}

	public function test_design_skips_untouched_black_and_reads_avatar_and_greeting() {
		$plan   = ( new ACFW_Migrate_CoderIT() )->map( $this->raw() );
		$design = $plan['design'];

		$this->assertSame( 'horizontal', $design['acfw_menu_position'] );
		$this->assertSame( 'simple', $design['acfw_menu_style'] );
		$this->assertSame( 'dark', $design['acfw_color_scheme'] );
		$this->assertSame( '#ff6600', $design['acfw_accent_color'] );
		$this->assertSame( '#222222', $design['acfw_text_color'] );
		$this->assertArrayNotHasKey( 'acfw_menu_bg', $design );
		$this->assertSame( '#f0f0f0', $design['acfw_hover_bg'] );
		$this->assertSame( 15, $design['acfw_font_size'] );
		$this->assertSame( 'yes', $design['acfw_show_counts'] );
		$this->assertSame( 'yes', $design['acfw_avatar_enable'] );
		$this->assertSame( 'no', $design['acfw_avatar_upload'] );
		$this->assertSame( 90, $design['acfw_avatar_size'] );
		$this->assertSame( 'no', $design['acfw_avatar_show_name'] );
		$this->assertSame( 'Hello {first_name}', $design['acfw_dashboard_title'] );

		$this->assertSame( array( 'macfw_account_greeting' ), $plan['aliases'] );
		$this->assertSame(
			array(
				'meta' => 'macfw_custom_avatar_id',
				'kind' => 'id',
			),
			$plan['avatar']
		);
	}

	public function test_only_their_own_switched_on_fields_come_over() {
		$fields = ( new ACFW_Migrate_CoderIT() )->map( $this->raw() )['fields'];

		$this->assertSame( array( 'company_size', 'site' ), wp_list_pluck( $fields, 'key' ) );
		$this->assertSame( 'select', $fields[0]['type'] );
		$this->assertSame( array( 'Small', 'Large' ), $fields[0]['options'] );
		$this->assertTrue( $fields[0]['required'] );
		$this->assertSame( 'How big', $fields[0]['help'] );
		$this->assertSame(
			array(
				'register' => true,
				'account'  => true,
				'order'    => false,
			),
			$fields[0]['places']
		);
		$this->assertSame( 'macfw_company_size', $fields[0]['from_meta'] );
		$this->assertSame( 'text', $fields[1]['type'], 'A type we have no match for becomes text.' );

		$raw                                         = $this->raw();
		$raw['registration']['enable_custom_fields'] = 0;
		$this->assertSame( array(), ( new ACFW_Migrate_CoderIT() )->map( $raw )['fields'] );
	}
}
