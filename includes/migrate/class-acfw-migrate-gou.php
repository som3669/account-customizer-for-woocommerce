<?php
/**
 * Reader for Gou Manage My Account Menu – User Roles.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_Gou' ) ) {

	/**
	 * The menu is the `{prefix}manage_wctabs` table: one row per item, nested
	 * through `parent_id` ( up to four levels ), in `menu_order`. Colours and
	 * the menu's place are in `woocommerce_gwat_layout`.
	 */
	class ACFW_Migrate_Gou extends ACFW_Migrate_Source {

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'gou';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'Gou Manage My Account Menu – User Roles', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin file.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array( 'gou-wc-account-tabs/gou-woo-account-tabs.php' );
		}

		/**
		 * Their table's name.
		 *
		 * @return string
		 */
		protected static function table() {
			global $wpdb;
			return $wpdb->prefix . 'manage_wctabs';
		}

		/**
		 * Whether their table exists. It is only made when their settings are first opened.
		 *
		 * @return bool
		 */
		public function found() {
			if ( ! get_option( 'gwats_config_page_settings' ) ) {
				return false;
			}
			global $wpdb;
			$table = self::table();
			return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Another plugin's table, read once per preview.
		}

		/**
		 * Their rows, the content of the pages they show, and their settings.
		 *
		 * @return array
		 */
		public function read() {
			$rows = array();
			if ( $this->found() ) {
				global $wpdb;
				$table = self::table();
				$rows  = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY menu_order ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Another plugin's table, read once per preview; the name is built from the prefix.
				$rows  = is_array( $rows ) ? $rows : array();
			}

			$pages = array();
			foreach ( $rows as $row ) {
				$id = absint( $row['page_id'] ?? 0 );
				if ( 'page' === ( $row['menu_type'] ?? '' ) && $id && ! isset( $pages[ $id ] ) ) {
					$pages[ $id ] = array(
						'content'   => (string) get_post_field( 'post_content', $id ),
						'elementor' => 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ),
					);
				}
			}

			$config = get_option( 'woocommerce_gwat_config' );
			$layout = get_option( 'woocommerce_gwat_layout' );
			return array(
				'defaults' => ACFW_Migrate::menu_defaults(),
				'rows'     => $rows,
				'pages'    => $pages,
				'enabled'  => is_array( $config ) && 'yes' === ( $config['enable'] ?? '' ),
				'layout'   => is_array( $layout ) ? $layout : array(),
			);
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$rows     = array();
			$children = array();
			foreach ( (array) ( $raw['rows'] ?? array() ) as $row ) {
				if ( is_array( $row ) && ! empty( $row['id'] ) ) {
					$rows[ (int) $row['id'] ] = $row;
				}
			}
			foreach ( $rows as $id => $row ) {
				$parent = (int) ( $row['parent_id'] ?? 0 );
				if ( $parent && isset( $rows[ $parent ] ) ) {
					$children[ $parent ][] = $id;
				}
			}

			$taken   = array();
			$items   = array();
			$flags   = array(
				'deep'      => false,
				'elementor' => false,
			);
			$context = array(
				'rows'     => $rows,
				'children' => $children,
				'raw'      => $raw,
			);
			foreach ( $rows as $id => $row ) {
				$parent = (int) ( $row['parent_id'] ?? 0 );
				if ( $parent && isset( $rows[ $parent ] ) ) {
					continue;
				}
				if ( ! empty( $children[ $id ] ) ) {
					// A parent is a toggle that opens its children, like our group.
					$key  = self::key( stripslashes( (string) ( $row['menu_title'] ?? 'group' ) ), $taken, 'group' );
					$kids = array();
					foreach ( $this->descendants( $id, $children, $flags ) as $child_id ) {
						$entry = $this->map_row( $rows[ $child_id ], $context, $taken, $flags );
						if ( $entry ) {
							$kids[ $entry[0] ] = $entry[1];
						}
					}
					$items[ $key ] = self::item(
						'group',
						stripslashes( (string) ( $row['menu_title'] ?? '' ) ),
						array_merge(
							array(
								'active'   => 't' === ( $row['is_active'] ?? '' ),
								'children' => $kids,
							),
							'' !== (string) ( $row['user_roles'] ?? '' ) ? self::roles( (string) $row['user_roles'] ) : array()
						)
					);
					continue;
				}
				$entry = $this->map_row( $row, $context, $taken, $flags );
				if ( $entry ) {
					$items[ $entry[0] ] = $entry[1];
				}
			}

			$plan = array(
				'items'  => $items,
				'design' => $this->design( (array) ( $raw['layout'] ?? array() ) ),
				'notes'  => array(),
			);
			if ( empty( $raw['enabled'] ) ) {
				$plan['notes'][] = __( 'Their menu was switched off on this site, so customers saw WooCommerce’s own menu.', 'my-account-dashboard-builder' );
			}
			if ( $flags['deep'] ) {
				$plan['notes'][] = __( 'Items nested more than one level deep move up into their top group.', 'my-account-dashboard-builder' );
			}
			if ( $flags['elementor'] ) {
				$plan['notes'][] = __( 'Pages built with Elementor keep only their text content: rebuild their layout by hand.', 'my-account-dashboard-builder' );
			}
			return $plan;
		}

		/**
		 * Every row under a parent, depth first, in menu order.
		 *
		 * @param int   $id       Parent row ID.
		 * @param array $children Row ID => child row IDs.
		 * @param array $flags    Notes to add, updated.
		 * @param int   $depth    Depth of $id's children ( internal ).
		 * @return int[]
		 */
		protected function descendants( $id, $children, &$flags, $depth = 1 ) {
			$out = array();
			foreach ( $children[ $id ] ?? array() as $child ) {
				$out[] = $child;
				if ( ! empty( $children[ $child ] ) && $depth < 4 ) {
					$flags['deep'] = true;
					$out           = array_merge( $out, $this->descendants( $child, $children, $flags, $depth + 1 ) );
				}
			}
			return $out;
		}

		/**
		 * One row that is not a parent: our key and options, or null.
		 *
		 * @param array $row     Row.
		 * @param array $context rows, children and what read() returned.
		 * @param array $taken   Keys used so far, updated.
		 * @param array $flags   Notes to add, updated.
		 * @return array|null
		 */
		protected function map_row( $row, $context, &$taken, &$flags ) {
			$defaults = (array) ( $context['raw']['defaults'] ?? array() );
			$label    = stripslashes( (string) ( $row['menu_title'] ?? '' ) );
			$wc_key   = (string) ( $row['old_slug'] ?? '' );
			$slug     = (string) ( $row['slug'] ?? '' );
			$extra    = array( 'active' => 't' === ( $row['is_active'] ?? '' ) );
			if ( '' !== (string) ( $row['user_roles'] ?? '' ) ) {
				$extra = array_merge( $extra, self::roles( (string) $row['user_roles'] ) );
			}

			if ( 'link' === ( $row['menu_type'] ?? '' ) ) {
				$extra['url'] = (string) ( $row['custom_link'] ?? '#' );
				return array( self::key( '' !== $slug ? $slug : $label, $taken, 'link' ), self::item( 'link', $label, $extra ) );
			}

			$page = $context['raw']['pages'][ absint( $row['page_id'] ?? 0 ) ] ?? null;
			if ( 'page' === ( $row['menu_type'] ?? '' ) && is_array( $page ) ) {
				// The page's content replaced the whole account page.
				$extra['content']          = (string) $page['content'];
				$extra['editor_type']      = false !== strpos( (string) $page['content'], '<!-- wp:' ) ? 'block' : 'classic';
				$extra['content_position'] = 'override';
				$flags['elementor']        = $flags['elementor'] || ! empty( $page['elementor'] );
			}

			$key = '' !== $wc_key ? $wc_key : $slug;
			if ( isset( $defaults[ $key ] ) ) {
				$taken[ $key ] = true;
				return array( $key, self::item( 'endpoint', $label, $extra ) );
			}
			if ( '' !== $wc_key || '' === $slug ) {
				// A page of a plugin that is gone has nothing to show.
				return null;
			}
			$extra['slug']             = acfw_ascii_slug( $slug );
			$extra['content_position'] = 'override';
			return array( self::key( $slug, $taken ), self::item( 'endpoint', $label, $extra ) );
		}

		/**
		 * Design Studio values from their layout settings.
		 *
		 * @param array $layout `woocommerce_gwat_layout`.
		 * @return array
		 */
		protected function design( $layout ) {
			if ( ! $layout ) {
				return array();
			}
			$design    = array();
			$positions = array(
				'left'  => 'vertical-left',
				'right' => 'vertical-right',
				'top'   => 'horizontal',
			);
			if ( isset( $positions[ $layout['type'] ?? '' ] ) ) {
				$design['acfw_menu_position'] = $positions[ $layout['type'] ];
			}
			$pairs = array(
				'acfw_text_color'   => self::hex( (string) ( $layout['menu_color'] ?? '' ) ),
				'acfw_accent_color' => self::hex( (string) ( $layout['menu_hover'] ?? '' ) ),
				'acfw_menu_bg'      => self::hex( (string) ( $layout['menu_background'] ?? '' ) ),
			);
			return array_merge( $design, array_filter( $pairs ) );
		}
	}
}
