<?php
/**
 * Reader for My Account Menu Builder for WooCommerce.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_Menu_Builder' ) ) {

	/**
	 * `wmab_menu_items` is the whole menu as an ordered list. It replaces
	 * WooCommerce's menu, so anything not listed was hidden.
	 */
	class ACFW_Migrate_Menu_Builder extends ACFW_Migrate_Source {

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'menu-builder';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'My Account Menu Builder for WooCommerce', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin file.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array( 'my-account-menu-builder-for-woocommerce/my-account-menu-builder-for-woocommerce.php' );
		}

		/**
		 * Whether a menu was saved.
		 *
		 * @return bool
		 */
		public function found() {
			$items = get_option( 'wmab_menu_items' );
			return is_array( $items ) && $items;
		}

		/**
		 * The stored menu.
		 *
		 * @return array
		 */
		public function read() {
			$items = get_option( 'wmab_menu_items' );
			return array(
				'defaults' => ACFW_Migrate::menu_defaults(),
				'items'    => is_array( $items ) ? $items : array(),
			);
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$defaults = (array) ( $raw['defaults'] ?? array() );
			$taken    = array();
			$items    = array();
			$counts   = false;
			$subtitle = false;

			foreach ( (array) ( $raw['items'] ?? array() ) as $data ) {
				if ( ! is_array( $data ) ) {
					continue;
				}
				$type  = in_array( $data['type'] ?? '', array( 'endpoint', 'link', 'separator' ), true ) ? $data['type'] : 'endpoint';
				$extra = array( 'active' => ! isset( $data['enabled'] ) || self::on( $data['enabled'] ) );
				$icon  = self::icon( (string) ( $data['icon'] ?? '' ) );
				if ( '' !== $icon ) {
					$extra['icon'] = $icon;
				}
				if ( ! empty( $data['roles'] ) ) {
					$extra = array_merge( $extra, self::roles( (array) $data['roles'] ) );
				}
				$class = trim( (string) ( $data['css_class'] ?? '' ) );
				if ( '' !== $class ) {
					$extra['class'] = $class;
				}
				if ( '' !== trim( (string) ( $data['badge'] ?? '' ) ) && 'separator' !== $type ) {
					$extra['badge'] = (string) $data['badge'];
				}
				$counts   = $counts || in_array( $data['badge_count'] ?? '', array( 'orders', 'downloads' ), true );
				$subtitle = $subtitle || '' !== trim( (string) ( $data['description'] ?? '' ) );

				if ( 'separator' === $type ) {
					$key           = self::key( (string) ( $data['id'] ?? 'separator' ), $taken, 'separator' );
					$items[ $key ] = self::item( 'separator', '', $extra );
					continue;
				}
				if ( 'link' === $type ) {
					$extra['url']          = (string) ( $data['url'] ?? '#' );
					$extra['target_blank'] = '_blank' === ( $data['target'] ?? '' );
					$key                   = self::key( (string) ( $data['id'] ?? $data['title'] ?? 'link' ), $taken, 'link' );
					$items[ $key ]         = self::item( 'link', (string) ( $data['title'] ?? '' ), $extra );
					continue;
				}

				$slug = (string) ( $data['endpoint'] ?? '' );
				$slug = '' !== $slug ? $slug : (string) ( $data['id'] ?? '' );
				if ( isset( $defaults[ $slug ] ) ) {
					// A WooCommerce page: their content only ever showed on their own pages.
					$key           = $slug;
					$taken[ $key ] = true;
				} else {
					$content = trim( (string) ( $data['content'] ?? '' ) );
					if ( '' !== $content ) {
						$extra['content']     = $content;
						$extra['editor_type'] = 'classic';
					}
					$extra['content_position'] = 'override';
					$extra['slug']             = acfw_ascii_slug( $slug );
					$key                       = self::key( $slug, $taken );
				}
				$items[ $key ] = self::item( 'endpoint', (string) ( $data['title'] ?? '' ), $extra );
			}

			$plan = array(
				'items'    => $items,
				'unlisted' => 'hide',
				'notes'    => array(),
			);
			if ( $counts ) {
				$plan['design'] = array( 'acfw_show_counts' => 'yes' );
			}
			if ( $subtitle ) {
				$plan['notes'][] = __( 'Descriptions under menu labels have no match here.', 'my-account-dashboard-builder' );
			}
			return $plan;
		}
	}
}
