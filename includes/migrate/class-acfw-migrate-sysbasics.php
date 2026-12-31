<?php
/**
 * Reader for SysBasics' Customize My Account for WooCommerce.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_SysBasics' ) ) {

	/**
	 * The menu is the flat, ordered `wcmamtx_advanced_settings` map: a child
	 * names its group in `parent`. Flags are strings ( "yes", "01" ), and the
	 * profile picture flags in `wcmamtx_avatar_settings` read backwards.
	 */
	class ACFW_Migrate_SysBasics extends ACFW_Migrate_Source {

		/**
		 * Their smart tags named differently from ours.
		 *
		 * @var array
		 */
		const TAGS = array( 'site_name' => 'site_title' );

		/**
		 * WooCommerce pages their before / after content applies to.
		 *
		 * @var array
		 */
		const PLACED = array( 'downloads', 'edit-address', 'edit-account', 'payment-methods' );

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'sysbasics';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'Customize My Account for WooCommerce ( SysBasics )', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin file.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array( 'customize-my-account-for-woocommerce/customize-my-account-for-woocommerce.php' );
		}

		/**
		 * Whether a menu was saved.
		 *
		 * @return bool
		 */
		public function found() {
			return (bool) self::entries( get_option( 'wcmamtx_advanced_settings' ) );
		}

		/**
		 * Stored options, and the URL of every uploaded menu icon.
		 *
		 * @return array
		 */
		public function read() {
			$menu      = self::entries( get_option( 'wcmamtx_advanced_settings' ) );
			$icon_urls = array();
			foreach ( $menu as $item ) {
				$id = is_array( $item ) && 'upload' === ( $item['icon_source'] ?? '' ) ? absint( $item['upload_icon'] ?? 0 ) : 0;
				if ( $id ) {
					$icon_urls[ $id ] = (string) wp_get_attachment_url( $id );
				}
			}

			return array(
				'defaults'  => ACFW_Migrate::menu_defaults(),
				'menu'      => $menu,
				'layout'    => self::entries( get_option( 'wcmamtx_layout' ) ),
				'legacy'    => self::entries( get_option( 'wcmamtx_plugin_options' ) ),
				'avatar'    => self::entries( get_option( 'wcmamtx_avatar_settings' ) ),
				'icon_urls' => $icon_urls,
			);
		}

		/**
		 * An option as a map, without the `0 => false` a missing option leaves
		 * behind after their `(array) get_option()`.
		 *
		 * @param mixed $value Option value.
		 * @return array
		 */
		protected static function entries( $value ) {
			if ( ! is_array( $value ) ) {
				return array();
			}
			unset( $value[0] );
			return $value;
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$defaults = (array) ( $raw['defaults'] ?? array() );
			$menu     = (array) ( $raw['menu'] ?? array() );
			$taken    = array();
			$keys     = array();
			$unknown  = array();
			$mapped   = array();
			$parents  = array();
			$notes    = array();
			$hidden   = 0;
			$counts   = false;
			$exclude  = false;

			foreach ( $menu as $their_key => $data ) {
				$their_key = (string) $their_key;
				$data      = is_array( $data ) ? $data : array( 'endpoint_name' => (string) $data );
				$type      = (string) ( $data['wcmamtx_type'] ?? 'endpoint' );
				$types     = array(
					'endpoint'  => 'endpoint',
					'link'      => 'link',
					'group'     => 'group',
					'separater' => 'separator',
					'heading'   => 'heading',
				);
				$type      = $types[ $type ] ?? 'endpoint';
				$is_custom = 'endpoint' === $type && ! isset( $defaults[ $their_key ] ) && 'yes' !== ( $data['third_party'] ?? '' );

				// A page of a plugin that is gone has nothing to show.
				if ( 'endpoint' === $type && ! $is_custom && ! isset( $defaults[ $their_key ] ) ) {
					continue;
				}

				$extra = array( 'active' => 'no' !== ( $data['show'] ?? 'yes' ) );

				switch ( $data['icon_source'] ?? 'default' ) {
					case 'custom':
						$icon = self::icon( (string) ( $data['icon'] ?? '' ) );
						break;
					case 'dashicon':
						$icon = self::icon( (string) ( $data['dashicon'] ?? '' ) );
						break;
					default:
						$icon = '';
				}
				$upload = absint( $data['upload_icon'] ?? 0 );
				if ( 'upload' === ( $data['icon_source'] ?? '' ) && $upload && ! empty( $raw['icon_urls'][ $upload ] ) ) {
					$extra['icon_source'] = 'upload';
					$extra['icon_url']    = (string) $raw['icon_urls'][ $upload ];
				} elseif ( '' !== $icon ) {
					$extra['icon'] = $icon;
				}

				$class = trim( str_replace( ',', ' ', (string) ( $data['class'] ?? '' ) ) );
				if ( '' !== $class ) {
					$extra['class'] = $class;
				}

				switch ( $data['visibleto'] ?? 'all' ) {
					case 'specific':
						$extra = array_merge( $extra, self::roles( (array) ( $data['roles'] ?? array() ) ) );
						break;
					case 'specific_exclude':
						$extra = array_merge( $extra, self::roles( (array) ( $data['roles'] ?? array() ), 'except' ) );
						break;
					case 'specific_user':
						$extra['vis_users'] = array_values( array_filter( array_map( 'absint', (array) ( $data['users'] ?? array() ) ) ) );
						break;
					case 'specific_exclude_user':
						$exclude = true;
						break;
				}

				if ( 'endpoint' === $type ) {
					$content = trim( (string) ( $data['content'] ?? '' ) );
					if ( '' !== $content && ( $is_custom || in_array( $their_key, self::PLACED, true ) ) ) {
						$extra['content']          = self::tags( $content, self::TAGS, false, $unknown );
						$extra['editor_type']      = 'classic';
						$extra['content_position'] = $is_custom ? 'override' : ( 'before' === ( $data['content_settings'] ?? '' ) ? 'before' : 'after' );
					}
					if ( $is_custom ) {
						// Their free edition never shows custom pages; only Pro does.
						$extra['active'] = false;
						++$hidden;
					}
				} elseif ( 'link' === $type ) {
					$extra['url']          = (string) ( $data['link_inputtarget'] ?? '#' );
					$extra['target_blank'] = self::on( $data['link_targetblank'] ?? '' );
				} elseif ( 'group' === $type ) {
					$extra['open'] = self::on( $data['group_open_default'] ?? '' );
				}

				if ( '01' === ( $data['count_bubble'] ?? '' ) && in_array( $data['count_of'] ?? '', array( 'order_count', 'downloads_count' ), true ) ) {
					$counts = true;
				}

				if ( $is_custom ) {
					$slug          = (string) ( $data['endpoint_key'] ?? '' );
					$slug          = '' !== $slug ? $slug : $their_key;
					$key           = self::key( $slug, $taken );
					$extra['slug'] = acfw_ascii_slug( $slug );
				} elseif ( 'endpoint' === $type ) {
					$key           = $their_key;
					$taken[ $key ] = true;
				} else {
					$key = self::key( $their_key, $taken, $type );
				}
				$keys[ $their_key ] = $key;

				$mapped[ $key ]  = self::item( $type, (string) ( $data['endpoint_name'] ?? '' ), $extra );
				$parents[ $key ] = (string) ( $data['parent'] ?? 'none' );
			}

			// A child sits under its group; one level, like theirs.
			$items = array();
			foreach ( $mapped as $key => $item ) {
				$parent = $parents[ $key ];
				if ( 'none' === $parent || '' === $parent || ! isset( $keys[ $parent ] ) || 'group' !== ( $mapped[ $keys[ $parent ] ]['type'] ?? '' ) || 'group' === $item['type'] ) {
					$items[ $key ] = $item;
				}
			}
			foreach ( $mapped as $key => $item ) {
				$parent = $parents[ $key ];
				if ( isset( $keys[ $parent ], $items[ $keys[ $parent ] ] ) && 'group' === $items[ $keys[ $parent ] ]['type'] && ! isset( $items[ $key ] ) ) {
					$items[ $keys[ $parent ] ]['children'][ $key ] = $item;
				}
			}

			if ( $hidden ) {
				/* translators: %d: number of pages. */
				$notes[] = sprintf( _n( '%d custom page is saved but only shows with their Pro version, so it comes over switched off.', '%d custom pages are saved but only show with their Pro version, so they come over switched off.', $hidden, 'my-account-dashboard-builder' ), $hidden );
			}
			if ( $exclude ) {
				$notes[] = __( 'Hiding an item from chosen customers has no match here: those items show to everyone.', 'my-account-dashboard-builder' );
			}

			$plan = array(
				'items'    => $items,
				'design'   => $this->design( $raw, $counts ),
				'settings' => array(),
				'avatar'   => array(
					'meta' => 'sysbasics_user_avatar',
					'kind' => 'sizes',
				),
				'aliases'  => array( 'sysbasics_dashboard_menu', 'sysbasics_user_avatar' ),
				'notes'    => $notes,
			);

			$dashboard = trim( (string) ( $menu['dashboard']['content_dash'] ?? '' ) );
			if ( '' !== $dashboard ) {
				$plan['settings']['acfw_dashboard_notice'] = self::tags( $dashboard, self::TAGS, false, $unknown );
			}

			$layout = (array) ( $raw['layout'] ?? array() );
			if ( '01' === ( $layout['guest_dashboard_enable'] ?? '' ) ) {
				$plan['notes'][] = __( 'The guest dashboard for visitors who are not logged in has no match here.', 'my-account-dashboard-builder' );
			}
			if ( 'yes' === ( $layout['google_social_login'] ?? '' ) || 'yes' === ( $layout['facebook_social_login'] ?? '' ) ) {
				$plan['notes'][] = __( 'Google and Facebook login have no match here, and their keys are not copied.', 'my-account-dashboard-builder' );
			}
			$plan['notes'] = array_merge( $plan['notes'], self::tags_note( $unknown ) );

			return $plan;
		}

		/**
		 * Design Studio values.
		 *
		 * @param array $raw    What read() returned.
		 * @param bool  $counts An item showed an order or download count.
		 * @return array
		 */
		protected function design( $raw, $counts ) {
			$design = array();
			$legacy = (array) ( $raw['legacy'] ?? array() );
			$layout = (array) ( $raw['layout'] ?? array() );

			if ( 'yes' === ( $legacy['horizontal_menu'] ?? '' ) || '06' === ( $layout['nav_style'] ?? '' ) ) {
				$design['acfw_menu_position'] = 'horizontal';
			} elseif ( isset( $legacy['menu_position'] ) ) {
				$design['acfw_menu_position'] = 'right' === $legacy['menu_position'] ? 'vertical-right' : 'vertical-left';
			}
			if ( $counts ) {
				$design['acfw_show_counts'] = 'yes';
			}

			$avatar = (array) ( $raw['avatar'] ?? array() );
			if ( isset( $avatar['disable_avatar'] ) ) {
				// Their "disable_avatar" = yes shows the picture, and
				// "allow_avatar_change" = yes stops customers changing it.
				$shown                        = 'yes' === $avatar['disable_avatar'];
				$design['acfw_avatar_enable'] = $shown ? 'yes' : 'no';
				$design['acfw_avatar_upload'] = $shown && 'yes' !== ( $avatar['allow_avatar_change'] ?? '' ) ? 'yes' : 'no';
			}
			if ( isset( $avatar['round_avatar'] ) ) {
				$design['acfw_avatar_shape'] = 'no' === $avatar['round_avatar'] ? 'square' : 'circle';
			}
			if ( isset( $avatar['avatar_size'] ) && is_numeric( $avatar['avatar_size'] ) ) {
				$design['acfw_avatar_size'] = (int) $avatar['avatar_size'];
			}
			if ( isset( $avatar['max_size'] ) && is_numeric( $avatar['max_size'] ) ) {
				$design['acfw_avatar_upload_max'] = (int) $avatar['max_size'];
			}
			if ( 'yes' === ( $avatar['webcam_capture'] ?? '' ) ) {
				$design['acfw_avatar_camera'] = 'yes';
			}
			if ( 'yes' === ( $avatar['enable_cropping'] ?? '' ) ) {
				$design['acfw_avatar_crop'] = 'yes';
			}

			return $design;
		}
	}
}
