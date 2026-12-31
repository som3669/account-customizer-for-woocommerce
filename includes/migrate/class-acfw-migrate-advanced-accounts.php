<?php
/**
 * Reader for YoOhw Studio's Advanced Accounts for WooCommerce.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_Advanced_Accounts' ) ) {

	/**
	 * One option per property, each keyed by WooCommerce's menu key:
	 * `yoaa_account_endpoints_order`, `_titles`, `_slugs`, `_icons`,
	 * `_visible`, and the custom links in `_custom` with `_custom_url`.
	 */
	class ACFW_Migrate_Advanced_Accounts extends ACFW_Migrate_Source {

		/**
		 * WooCommerce's option holding each page's URL slug.
		 *
		 * @var array
		 */
		const SLUG_OPTIONS = array(
			'orders'          => 'woocommerce_myaccount_orders_endpoint',
			'downloads'       => 'woocommerce_myaccount_downloads_endpoint',
			'edit-address'    => 'woocommerce_myaccount_edit_address_endpoint',
			'payment-methods' => 'woocommerce_myaccount_payment_methods_endpoint',
			'edit-account'    => 'woocommerce_myaccount_edit_account_endpoint',
			'customer-logout' => 'woocommerce_logout_endpoint',
		);

		/**
		 * Short ID.
		 *
		 * @return string
		 */
		public function id() {
			return 'advanced-accounts';
		}

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'Advanced Accounts for WooCommerce ( YoOhw Studio )', 'my-account-dashboard-builder' );
		}

		/**
		 * Plugin file.
		 *
		 * @return string[]
		 */
		public function plugin_files() {
			return array( 'wc-advanced-accounts/wc-advanced-accounts.php' );
		}

		/**
		 * Whether a menu was saved.
		 *
		 * @return bool
		 */
		public function found() {
			return is_array( get_option( 'yoaa_account_endpoints_order' ) ) || is_array( get_option( 'yoaa_account_endpoints_titles' ) );
		}

		/**
		 * Stored options, and the slugs WooCommerce has now.
		 *
		 * @return array
		 */
		public function read() {
			$raw = array( 'defaults' => ACFW_Migrate::menu_defaults() );
			foreach ( array( 'order', 'titles', 'slugs', 'icons', 'visible', 'custom', 'custom_link_enabled', 'custom_url', 'custom_new_tab' ) as $part ) {
				$value        = get_option( 'yoaa_account_endpoints_' . $part );
				$raw[ $part ] = is_array( $value ) ? $value : array();
			}
			$raw['wc_slugs'] = array();
			foreach ( self::SLUG_OPTIONS as $key => $option ) {
				$raw['wc_slugs'][ $key ] = (string) get_option( $option, $key );
			}
			$raw['avatar']        = 'yes' === get_option( 'yoaa_wc_enable_avatar', 'no' );
			$raw['icon_position'] = (string) get_option( 'yoaa_account_endpoint_icon_position', 'left' );
			return $raw;
		}

		/**
		 * The plan.
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		public function map( $raw ) {
			$defaults = (array) ( $raw['defaults'] ?? array() );
			$order    = array_map( 'strval', (array) ( $raw['order'] ?? array() ) );
			$order    = $order ? $order : array_map( 'strval', array_keys( $defaults ) );
			$custom   = array_map( 'strval', (array) ( $raw['custom'] ?? array() ) );
			$titles   = (array) ( $raw['titles'] ?? array() );
			$icons    = (array) ( $raw['icons'] ?? array() );
			$visible  = (array) ( $raw['visible'] ?? array() );
			$taken    = array();
			$items    = array();
			$plan     = array(
				'wc_slugs' => array(),
				'notes'    => array(),
			);
			$tabs     = 0;

			foreach ( $order as $key ) {
				$extra = array( 'active' => ! isset( $visible[ $key ] ) || (bool) $visible[ $key ] );
				$icon  = self::icon( (string) ( $icons[ $key ] ?? '' ) );
				if ( '' !== $icon ) {
					$extra['icon'] = $icon;
				}

				if ( in_array( $key, $custom, true ) ) {
					$url = (string) ( $raw['custom_url'][ $key ] ?? '' );
					if ( empty( $raw['custom_link_enabled'][ $key ] ) || '' === $url ) {
						// Their Premium edition's content tabs: stored elsewhere.
						++$tabs;
						continue;
					}
					$extra['url']          = $url;
					$extra['target_blank'] = ! empty( $raw['custom_new_tab'][ $key ] );
					$new_key               = self::key( $key, $taken, 'link' );
					$items[ $new_key ]     = self::item( 'link', (string) ( $titles[ $key ] ?? '' ), $extra );
					continue;
				}

				if ( ! isset( $defaults[ $key ] ) ) {
					continue;
				}
				$taken[ $key ] = true;
				$items[ $key ] = self::item( 'endpoint', (string) ( $titles[ $key ] ?? '' ), $extra );

				// Their slugs replaced WooCommerce's; keep the same addresses.
				$slug = acfw_ascii_slug( (string) ( $raw['slugs'][ $key ] ?? '' ) );
				if ( isset( self::SLUG_OPTIONS[ $key ] ) && '' !== $slug && ( $raw['wc_slugs'][ $key ] ?? $key ) !== $slug ) {
					$plan['wc_slugs'][ self::SLUG_OPTIONS[ $key ] ] = $slug;
				}
			}

			$plan['items'] = $items;
			if ( ! empty( $raw['avatar'] ) ) {
				$plan['design'] = array(
					'acfw_avatar_enable' => 'yes',
					'acfw_avatar_upload' => 'yes',
				);
			}
			$plan['avatar'] = array(
				'meta' => 'custom_avatar',
				'kind' => 'url',
			);

			if ( $tabs ) {
				/* translators: %d: number of tabs. */
				$plan['notes'][] = sprintf( _n( '%d content tab from their Premium edition cannot be read and is left out.', '%d content tabs from their Premium edition cannot be read and are left out.', $tabs, 'my-account-dashboard-builder' ), $tabs );
			}
			if ( 'right' === ( $raw['icon_position'] ?? 'left' ) ) {
				$plan['notes'][] = __( 'Icons sit before the label here; showing them after it has no match.', 'my-account-dashboard-builder' );
			}

			return $plan;
		}
	}
}
