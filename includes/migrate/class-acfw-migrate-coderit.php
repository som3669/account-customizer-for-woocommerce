<?php
/**
 * Reader for Coder IT Solution's Customize My Account for WooCommerce.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_CoderIT' ) ) {

	/**
	 * Everything lives in `cits_woo_custom_settings`: WooCommerce's pages as
	 * keyed maps ( `endpoints` lists only the ones switched on, in order ),
	 * custom tabs as the `custom_endpoints` list, and the design keys. Sign-up
	 * fields are in `macfw_registration_settings`, answers in `macfw_{key}`.
	 */
	class ACFW_Migrate_CoderIT extends ACFW_Migrate_Source {

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'coderit';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'Customize My Account for WooCommerce ( Coder IT Solution )', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin file.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array( 'my-account-customize-for-wp/my-account-customize-for-wp.php' );
		}

		/**
		 * Whether a menu or tabs were saved.
		 *
		 * @return bool
		 */
		public function found() {
			$settings = get_option( 'cits_woo_custom_settings' );
			return is_array( $settings ) && ( isset( $settings['endpoints'] ) || ! empty( $settings['custom_endpoints'] ) );
		}

		/**
		 * Stored options, licence state, and the block content of builder tabs.
		 *
		 * @return array
		 */
		public function read() {
			$settings = get_option( 'cits_woo_custom_settings' );
			$settings = is_array( $settings ) ? $settings : array();
			$license  = get_option( 'macfw_license_status' );

			$pages = array();
			foreach ( (array) ( $settings['custom_endpoints'] ?? array() ) as $tab ) {
				$id = absint( is_array( $tab ) ? ( $tab['page_id'] ?? 0 ) : 0 );
				if ( $id && 'macfw_tab_page' === get_post_type( $id ) ) {
					$pages[ $id ] = (string) get_post_field( 'post_content', $id );
				}
			}

			$registration = get_option( 'macfw_registration_settings' );
			$login        = get_option( 'macfw_login_settings' );
			$auth         = get_option( 'macfw_auth_settings' );
			$banner       = get_option( 'macfw_promo_banner_settings' );

			return array(
				'defaults'     => ACFW_Migrate::menu_defaults(),
				'settings'     => $settings,
				'pro'          => is_array( $license ) && ! empty( $license['valid'] ),
				'pages'        => $pages,
				'registration' => is_array( $registration ) ? $registration : array(),
				'login'        => is_array( $login ) ? $login : array(),
				'auth'         => is_array( $auth ) ? $auth : array(),
				'banner'       => is_array( $banner ) ? $banner : array(),
			);
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$settings = (array) ( $raw['settings'] ?? array() );
			$defaults = (array) ( $raw['defaults'] ?? array() );
			$tabs     = array_values( array_filter( (array) ( $settings['custom_endpoints'] ?? array() ), 'is_array' ) );
			$slugs    = array_map( 'strval', wp_list_pluck( $tabs, 'slug' ) );
			$labels   = (array) ( $settings['endpoint_labels'] ?? array() );
			$icons    = (array) ( $settings['endpoint_icons'] ?? array() );
			$taken    = array();
			$items    = array();
			$notes    = array();
			$unknown  = array();

			// Never saved: WooCommerce's own order. Saved: only the keys switched on.
			$saved = isset( $settings['endpoints'] ) && is_array( $settings['endpoints'] );
			$order = $saved ? array_map( 'strval', array_keys( $settings['endpoints'] ) ) : array_map( 'strval', array_keys( $defaults ) );
			foreach ( $order as $key ) {
				// Logout goes last; a page of a plugin that is gone has nothing to show.
				if ( 'customer-logout' === $key || in_array( $key, $slugs, true ) || ! isset( $defaults[ $key ] ) ) {
					continue;
				}
				$items[ $key ] = $this->standard_item( $key, $labels, $icons );
				$taken[ $key ] = true;
			}

			$shown = 0;
			$extra = 0;
			$built = false;
			foreach ( $tabs as $tab ) {
				$slug = (string) ( $tab['slug'] ?? '' );
				if ( '' === $slug ) {
					continue;
				}
				$label = trim( (string) ( $tab['title'] ?? '' ) );
				$opts  = array(
					'active'           => self::on( $tab['enabled'] ?? 0 ),
					'slug'             => acfw_ascii_slug( $slug ),
					'content_position' => 'override',
				);
				$icon  = self::icon( (string) ( $tab['icon'] ?? '' ) );
				if ( '' !== $icon ) {
					$opts['icon'] = $icon;
				}
				if ( ! empty( $tab['roles'] ) ) {
					$opts = array_merge( $opts, self::roles( (array) $tab['roles'] ) );
				}

				$builder = (string) ( $settings['page_builder'] ?? 'wp_editor' );
				$page    = absint( $tab['page_id'] ?? 0 );
				$content = (string) ( $tab['content'] ?? '' );
				if ( 'gutenberg' === $builder && $page && isset( $raw['pages'][ $page ] ) ) {
					$opts['content']     = (string) $raw['pages'][ $page ];
					$opts['editor_type'] = 'block';
				} else {
					if ( in_array( $builder, array( 'elementor', 'bricks' ), true ) && $page ) {
						$built = true;
					}
					if ( '' !== trim( $content ) ) {
						$opts['content']     = self::tags( $content, array(), false, $unknown );
						$opts['editor_type'] = 'classic';
					}
				}

				// The free edition shows the first two switched-on tabs only.
				if ( $opts['active'] ) {
					++$shown;
					if ( $shown > 2 && empty( $raw['pro'] ) ) {
						$opts['active'] = false;
						++$extra;
					}
				}

				$key           = self::key( $slug, $taken );
				$items[ $key ] = self::item( 'endpoint', '' !== $label ? $label : ucfirst( $slug ), $opts );
			}

			if ( in_array( 'customer-logout', $order, true ) || ! $saved ) {
				$items['customer-logout'] = $this->standard_item( 'customer-logout', $labels, $icons );
			}

			if ( $extra ) {
				/* translators: %d: number of tabs. */
				$notes[] = sprintf( _n( '%d tab was switched on but hidden by their free version, so it comes over switched off.', '%d tabs were switched on but hidden by their free version, so they come over switched off.', $extra, 'my-account-dashboard-builder' ), $extra );
			}
			if ( $built ) {
				$notes[] = __( 'Tabs built with Elementor or Bricks keep only their text content: rebuild their layout by hand.', 'my-account-dashboard-builder' );
			}
			if ( ! empty( $raw['login']['enable_custom_login'] ) ) {
				$notes[] = __( 'The custom login page design has no match here.', 'my-account-dashboard-builder' );
			}
			if ( ! empty( $raw['banner']['enable_banner'] ) ) {
				$notes[] = __( 'The promo banner does not come over: add it again under Banners.', 'my-account-dashboard-builder' );
			}
			$auth = (array) ( $raw['auth'] ?? array() );
			if ( ! empty( $auth['twofa_enable'] ) || ! empty( $auth['magic_link_enable'] ) || ! empty( $auth['passkey_enable'] ) || ! empty( $auth['single_session'] ) || ! empty( $auth['auto_logout_enable'] ) ) {
				$notes[] = __( 'Two-step login, magic links, passkeys and session limits have no match here.', 'my-account-dashboard-builder' );
			}

			$plan = array(
				'items'    => $items,
				'unlisted' => $saved ? 'hide' : 'show',
				'design'   => $this->design( $settings ),
				'fields'   => $this->fields( (array) ( $raw['registration'] ?? array() ) ),
				'avatar'   => array(
					'meta' => 'macfw_custom_avatar_id',
					'kind' => 'id',
				),
				'aliases'  => array( 'macfw_account_greeting' ),
				'notes'    => array_merge( $notes, self::tags_note( $unknown ) ),
			);

			if ( ! empty( $settings['macfw_greeting_show'] ) && '' !== trim( (string) ( $settings['macfw_greeting_text'] ?? '' ) ) ) {
				$plan['design']['acfw_dashboard_title'] = self::tags( (string) $settings['macfw_greeting_text'] );
			}

			return $plan;
		}

		/**
		 * A WooCommerce page with their label and icon.
		 *
		 * @param string $key    Key.
		 * @param array  $labels Their labels.
		 * @param array  $icons  Their icons.
		 * @return array
		 */
		protected function standard_item( $key, $labels, $icons ) {
			$extra = array();
			$icon  = self::icon( (string) ( $icons[ $key ] ?? '' ) );
			if ( '' !== $icon ) {
				$extra['icon'] = $icon;
			}
			return self::item( 'endpoint', (string) ( $labels[ $key ] ?? '' ), $extra );
		}

		/**
		 * Design Studio values.
		 *
		 * @param array $settings `cits_woo_custom_settings`.
		 * @return array
		 */
		protected function design( $settings ) {
			$design    = array();
			$positions = array(
				'left'       => 'vertical-left',
				'right'      => 'vertical-right',
				'horizontal' => 'horizontal',
			);
			if ( isset( $positions[ $settings['menu_position'] ?? '' ] ) ) {
				$design['acfw_menu_position'] = $positions[ $settings['menu_position'] ];
			}

			$styles = array(
				'default'            => 'simple',
				'simple_design'      => 'simple',
				'modern_design'      => 'modern',
				'dark_design'        => 'simple',
				'corporate_design'   => 'classic',
				'gradient_design'    => 'modern',
				'neumorphism_design' => 'modern',
			);
			$style  = (string) ( $settings['select_design'] ?? '' );
			if ( isset( $styles[ $style ] ) ) {
				$design['acfw_menu_style'] = $styles[ $style ];
			}
			if ( 'dark_design' === $style ) {
				$design['acfw_color_scheme'] = 'dark';
			}

			if ( ! empty( $settings['enable_custom_colors'] ) ) {
				$nav = (array) ( $settings['cits_navigation_colors'] ?? array() );
				// An untouched colour input posts #000000: treat it as "not chosen".
				$pick   = function ( $name ) use ( $nav ) {
					$hex = self::hex( (string) ( $nav[ $name ] ?? '' ) );
					return '#000000' === $hex ? '' : $hex;
				};
				$accent = $pick( 'active_bg' );
				$pairs  = array(
					'acfw_accent_color' => '' !== $accent ? $accent : $pick( 'icon_color' ),
					'acfw_text_color'   => $pick( 'text' ),
					'acfw_menu_bg'      => $pick( 'item_bg' ),
					'acfw_hover_bg'     => $pick( 'hover_bg' ),
				);
				$design = array_merge( $design, array_filter( $pairs ) );
			}

			$font = (array) ( $settings['macfw_font_settings'] ?? array() );
			if ( ! empty( $font['enable'] ) && isset( $font['nav_size'] ) && is_numeric( $font['nav_size'] ) ) {
				$design['acfw_font_size'] = (int) $font['nav_size'];
			}
			if ( isset( $settings['macfw_show_order_count'] ) ) {
				$design['acfw_show_counts'] = ! empty( $settings['macfw_show_order_count'] ) ? 'yes' : 'no';
			}

			if ( isset( $settings['cits_display_avatar'] ) ) {
				$shown                        = ! empty( $settings['cits_display_avatar'] );
				$design['acfw_avatar_enable'] = $shown ? 'yes' : 'no';
				$design['acfw_avatar_upload'] = $shown && empty( $settings['cits_disable_avatar_upload'] ) ? 'yes' : 'no';
			}
			if ( isset( $settings['cits_avatar_size'] ) && is_numeric( $settings['cits_avatar_size'] ) ) {
				$design['acfw_avatar_size'] = (int) $settings['cits_avatar_size'];
			}
			if ( ! empty( $settings['cits_hide_username'] ) ) {
				$design['acfw_avatar_show_name'] = 'no';
			}

			return $design;
		}

		/**
		 * Their custom sign-up fields as ours.
		 *
		 * @param array $registration `macfw_registration_settings`.
		 * @return array
		 */
		protected function fields( $registration ) {
			if ( empty( $registration['enable_custom_fields'] ) ) {
				return array();
			}
			$types  = array( 'text', 'textarea', 'email', 'tel', 'number', 'date', 'select', 'checkbox' );
			$fields = array();
			foreach ( (array) ( $registration['fields'] ?? array() ) as $field ) {
				if ( ! is_array( $field ) || ! empty( $field['builtin'] ) || empty( $field['enabled'] ) || '' === (string) ( $field['key'] ?? '' ) ) {
					continue;
				}
				$type     = in_array( $field['type'] ?? 'text', $types, true ) ? $field['type'] : 'text';
				$fields[] = array(
					'key'         => (string) $field['key'],
					'label'       => (string) ( $field['label'] ?? $field['key'] ),
					'type'        => $type,
					'required'    => ! empty( $field['required'] ),
					'placeholder' => (string) ( $field['placeholder'] ?? '' ),
					'help'        => (string) ( $field['description'] ?? '' ),
					'options'     => array_map( 'trim', explode( ',', (string) ( $field['options'] ?? '' ) ) ),
					'places'      => array(
						'register' => ! empty( $field['show_on_register'] ),
						'account'  => ! empty( $field['show_on_edit'] ),
						'order'    => false,
					),
					'from_meta'   => 'macfw_' . $field['key'],
				);
			}
			return $fields;
		}
	}
}
