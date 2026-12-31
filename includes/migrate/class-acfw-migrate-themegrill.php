<?php
/**
 * Reader for ThemeGrill's Customize My Account Page ( paid and free ).
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_ThemeGrill' ) ) {

	/**
	 * Both editions store `tgwc_endpoints` ( a tree, one level of groups ),
	 * `tgwc_settings` and the `tgwc_avatar_image` attachment ID the same way;
	 * only the paid one writes the Customizer design in `tgwc_customize`.
	 */
	class ACFW_Migrate_ThemeGrill extends ACFW_Migrate_Source {

		/**
		 * Accent of each built-in colour palette ( `{style}_{family}` ).
		 *
		 * @var array
		 */
		const FAMILIES = array(
			'brick_red'     => '#b23a3a',
			'forest_green'  => '#228b22',
			'royal_blue'    => '#1e40af',
			'sunset_orange' => '#ea580c',
		);

		/**
		 * Their smart tags named differently from ours.
		 *
		 * @var array
		 */
		const TAGS = array( 'site_name' => 'site_title' );

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'themegrill';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'Customize My Account Page ( ThemeGrill )', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin files of both editions.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array(
				'customize-my-account-page-for-woocommerce/customize-my-account-page-for-woocommerce.php',
				'customize-my-account-page/customize-my-account-page.php',
			);
		}

		/**
		 * Whether a menu or a design was saved.
		 *
		 * @return bool
		 */
		public function found() {
			$endpoints = get_option( 'tgwc_endpoints' );
			$customize = get_option( 'tgwc_customize' );
			return ( is_array( $endpoints ) && $endpoints ) || ( is_array( $customize ) && $customize );
		}

		/**
		 * Stored options, and the URL of every uploaded menu icon.
		 *
		 * @return array
		 */
		public function read() {
			$endpoints = get_option( 'tgwc_endpoints' );
			$endpoints = is_array( $endpoints ) ? $endpoints : array();

			$icon_urls = array();
			foreach ( $endpoints as $item ) {
				$items = array_merge( array( $item ), is_array( $item['children'] ?? null ) ? $item['children'] : array() );
				foreach ( $items as $one ) {
					$id = absint( $one['custom_icon'] ?? 0 );
					if ( $id && ! isset( $icon_urls[ $id ] ) ) {
						$icon_urls[ $id ] = (string) wp_get_attachment_url( $id );
					}
				}
			}

			$customize = get_option( 'tgwc_customize' );
			$settings  = get_option( 'tgwc_settings' );

			return array(
				'defaults'      => ACFW_Migrate::menu_defaults(),
				'endpoints'     => $endpoints,
				'customize'     => is_array( $customize ) ? $customize : array(),
				'settings'      => is_array( $settings ) ? $settings : array(),
				'logout_button' => (string) get_option( 'tgwc_override_endpoint_logout_button', '' ),
				'icon_urls'     => $icon_urls,
			);
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$taken   = array();
			$keys    = array();
			$unknown = array();
			$items   = array();
			$notes   = array();

			foreach ( (array) ( $raw['endpoints'] ?? array() ) as $their_key => $data ) {
				$entry = $this->map_item( (string) $their_key, $data, $raw, $taken, $keys, $unknown );
				if ( ! $entry ) {
					continue;
				}
				list( $key, $item ) = $entry;
				if ( 'group' === $item['type'] ) {
					$item['children'] = array();
					foreach ( (array) ( $data['children'] ?? array() ) as $child_key => $child ) {
						$child_entry = $this->map_item( (string) $child_key, $child, $raw, $taken, $keys, $unknown );
						if ( $child_entry && 'group' !== $child_entry[1]['type'] ) {
							$item['children'][ $child_entry[0] ] = $child_entry[1];
						}
					}
				}
				$items[ $key ] = $item;
			}

			if ( '' !== (string) ( $raw['logout_button'] ?? '' ) && isset( $items['customer-logout'] ) ) {
				$notes[] = __( 'Log out was a button in the profile block. Here it stays in the menu.', 'my-account-dashboard-builder' );
			}

			$settings = (array) ( $raw['settings'] ?? array() );
			$plan     = array(
				'items'    => $items,
				'design'   => $this->design( (array) ( $raw['customize'] ?? array() ), $settings ),
				'settings' => array(),
				'avatar'   => array(
					'meta' => 'tgwc_avatar_image',
					'kind' => 'id',
				),
				'notes'    => array_merge( $notes, self::tags_note( $unknown ) ),
			);

			$landing = (string) ( $settings['default_endpoint'] ?? '' );
			if ( '' !== $landing && isset( $keys[ $landing ] ) ) {
				$plan['settings']['acfw_default_endpoint'] = $keys[ $landing ];
			}
			if ( isset( $settings['enable_ajax_navigation'] ) ) {
				$plan['settings']['acfw_ajax_navigation'] = self::on( $settings['enable_ajax_navigation'] ) ? 'yes' : 'no';
			}

			return $plan;
		}

		/**
		 * One menu entry: our key and options, or null to leave it out.
		 *
		 * @param string $their_key Their key.
		 * @param mixed  $data      Their item.
		 * @param array  $raw       What read() returned.
		 * @param array  $taken     Keys used so far, updated.
		 * @param array  $keys      Their key => our key, updated.
		 * @param array  $unknown   Smart tags with no match, updated.
		 * @return array|null
		 */
		protected function map_item( $their_key, $data, $raw, &$taken, &$keys, &$unknown ) {
			if ( ! is_array( $data ) ) {
				return null;
			}
			$type     = in_array( $data['type'] ?? '', array( 'endpoint', 'link', 'group' ), true ) ? $data['type'] : 'endpoint';
			$defaults = (array) ( $raw['defaults'] ?? array() );
			$slug     = (string) ( $data['slug'] ?? '' );
			$content  = (string) ( $data['content'] ?? '' );
			$custom   = 'endpoint' === $type && ! isset( $defaults[ $their_key ] ) && '' !== $slug;

			// The free edition's sample page ( switched off and empty until used ),
			// and pages of plugins that are gone, have nothing to show.
			if ( ! empty( $data['is_free'] ) && empty( $data['enable'] ) && '' === trim( $content ) ) {
				return null;
			}
			if ( 'endpoint' === $type && ! $custom && ! isset( $defaults[ $their_key ] ) ) {
				return null;
			}

			$extra = array( 'active' => ! isset( $data['enable'] ) || self::on( $data['enable'] ) );

			$icon_id = absint( $data['custom_icon'] ?? 0 );
			$icon    = self::icon( (string) ( $data['icon'] ?? '' ) );
			if ( 'custom_icon_upload' === ( $data['choose_icon_type'] ?? '' ) && $icon_id && ! empty( $raw['icon_urls'][ $icon_id ] ) ) {
				$extra['icon_source'] = 'upload';
				$extra['icon_url']    = (string) $raw['icon_urls'][ $icon_id ];
			} elseif ( '' !== $icon ) {
				$extra['icon'] = $icon;
			}

			$class = implode( ' ', array_map( 'sanitize_html_class', array_map( 'strval', (array) ( $data['class'] ?? array() ) ) ) );
			if ( '' !== trim( $class ) ) {
				$extra['class'] = trim( $class );
			}
			if ( ! empty( $data['user_role'] ) ) {
				$extra = array_merge( $extra, self::roles( (array) $data['user_role'] ) );
			}

			if ( 'endpoint' === $type ) {
				if ( '' !== trim( $content ) ) {
					$extra['content']     = self::tags( $content, self::TAGS, true, $unknown );
					$extra['editor_type'] = 'classic';
				}
				$positions                 = array(
					'before' => 'before',
					'after'  => 'after',
					'main'   => 'override',
				);
				$extra['content_position'] = $custom ? 'override' : ( $positions[ $data['content_position'] ?? 'after' ] ?? 'after' );
			} elseif ( 'link' === $type ) {
				$extra['url']          = (string) ( $data['url'] ?? '#' );
				$extra['target_blank'] = self::on( $data['new_tab'] ?? false );
			}

			if ( $custom ) {
				$key           = self::key( $slug, $taken );
				$extra['slug'] = acfw_ascii_slug( $slug );
			} elseif ( 'endpoint' === $type ) {
				$key           = $their_key;
				$taken[ $key ] = true;
			} else {
				$key = self::key( $their_key, $taken, $type );
			}
			$keys[ $their_key ] = $key;

			return array( $key, self::item( $type, (string) ( $data['label'] ?? '' ), $extra ) );
		}

		/**
		 * Design Studio values from the Customizer design.
		 *
		 * @param array $customize `tgwc_customize`.
		 * @param array $settings  `tgwc_settings`.
		 * @return array
		 */
		protected function design( $customize, $settings ) {
			$design = array();

			$group = $customize['navigation']['group_accordion_default_state'] ?? ( $settings['group_accordion_default_state'] ?? '' );
			if ( '' !== $group ) {
				$design['acfw_group_open'] = 'expanded' === $group ? 'yes' : 'no';
			}
			if ( isset( $settings['custom_avatar'] ) ) {
				$on                           = self::on( $settings['custom_avatar'] ) ? 'yes' : 'no';
				$design['acfw_avatar_enable'] = $on;
				$design['acfw_avatar_upload'] = $on;
			}

			if ( ! $customize ) {
				return $design;
			}

			$layout   = (array) ( $customize['layout'] ?? array() );
			$position = (string) ( $layout['menu_position'] ?? '' );
			if ( '' === $position && isset( $customize['wrapper']['menu_style'] ) ) {
				// Before 2.0: a sidebar on one side, or tabs.
				$position = 'tab' === $customize['wrapper']['menu_style'] ? 'tab' : 'vertical-' . ( 'right' === ( $customize['wrapper']['sidebar_position'] ?? '' ) ? 'right' : 'left' );
			}
			$positions = array(
				'vertical-left'  => 'vertical-left',
				'vertical-right' => 'vertical-right',
				'tab'            => 'horizontal',
			);
			if ( isset( $positions[ $position ] ) ) {
				$design['acfw_menu_position'] = $positions[ $position ];
			}

			$style  = (string) ( $layout['menu_style'] ?? 'minimal' );
			$styles = array(
				'minimal' => 'minimal',
				'modern'  => 'modern',
				'classic' => 'classic',
				'legacy'  => 'simple',
			);
			if ( isset( $layout['menu_style'], $styles[ $style ] ) ) {
				$design['acfw_menu_style'] = $styles[ $style ];
			}

			$palette = (array) ( $layout['color_palette'] ?? array() );
			$active  = (string) ( $palette['activePalette'][ $style ] ?? $style . '_brick_red' );
			$colors  = $palette['palettes'][ $active ]['colors'] ?? null;
			if ( is_array( $colors ) ) {
				$accent = self::hex( $colors['item_text']['active'] ?? '' );
				$accent = '' !== $accent ? $accent : self::hex( $colors['item_text']['hover'] ?? '' );
				$accent = '' !== $accent ? $accent : self::hex( $colors['button_background']['normal'] ?? '' );
				$pairs  = array(
					'acfw_accent_color' => $accent,
					'acfw_text_color'   => self::hex( $colors['item_text']['normal'] ?? '' ),
					'acfw_menu_bg'      => self::hex( $colors['item_background']['normal'] ?? '' ),
					'acfw_hover_bg'     => self::hex( $colors['item_background']['hover'] ?? '' ),
				);
				$design = array_merge( $design, array_filter( $pairs ) );
			} elseif ( isset( $layout['color_palette'] ) && preg_match( '/_(' . implode( '|', array_keys( self::FAMILIES ) ) . ')$/', $active, $m ) ) {
				$design['acfw_accent_color'] = self::FAMILIES[ $m[1] ];
			}

			$nav = (array) ( $customize['navigation'] ?? array() );
			if ( isset( $nav['font_size'] ) && is_numeric( $nav['font_size'] ) ) {
				$design['acfw_font_size'] = (int) $nav['font_size'];
			}
			if ( isset( $nav['show_icon'] ) && ! self::on( $nav['show_icon'] ) ) {
				$design['acfw_show_icons'] = 'no';
			}

			$avatar = (array) ( $customize['avatar'] ?? array() );
			if ( isset( $avatar['type'] ) ) {
				$design['acfw_avatar_shape'] = 'circle' === $avatar['type'] ? 'circle' : 'square';
			}
			if ( ! empty( $avatar['default'] ) && is_string( $avatar['default'] ) ) {
				$design['acfw_avatar_image'] = $avatar['default'];
			}
			if ( isset( $avatar['upload_size_limit'] ) && is_numeric( $avatar['upload_size_limit'] ) ) {
				$design['acfw_avatar_upload_max'] = (int) $avatar['upload_size_limit'];
			}

			return $design;
		}
	}
}
