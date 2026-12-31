<?php
/**
 * Menu items model: build, store and query My Account menu items.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Items' ) ) {

	/**
	 * Manages the ordered set of My Account menu items.
	 *
	 * Storage:
	 *  - acfw_items_order : JSON tree ({ key: {type, children?} }) describing order + structure.
	 *  - acfw_item_{key}  : per-item options array.
	 */
	class ACFW_Items {

		const ITEM_TYPES = array( 'endpoint', 'group', 'link', 'page', 'heading', 'separator' );

		/**
		 * Resolved items (order option merged with per-item options + defaults).
		 *
		 * @var array
		 */
		protected $items = array();

		/**
		 * Default WooCommerce-derived items.
		 *
		 * @var array
		 */
		protected $defaults = array();

		/**
		 * Constructor: hook into init to build items and register endpoints.
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'build' ), 20 );
			add_action( 'init', array( $this, 'register_endpoints' ), 21 );
			add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 22 );

			// A landing endpoint other than the dashboard moves the dashboard to
			// its own /dashboard/ endpoint, which needs a rewrite flush. The add_
			// hook covers the first save, when the option did not exist yet.
			add_action( 'add_option_acfw_default_endpoint', array( $this, 'flag_flush' ) );
			add_action( 'update_option_acfw_default_endpoint', array( $this, 'flag_flush' ) );
		}

		/**
		 * Mark rewrite rules for a flush on the next load.
		 */
		public function flag_flush() {
			update_option( 'acfw_flush_rewrite_rules', 1 );
		}

		/**
		 * Get resolved items.
		 *
		 * @return array
		 */
		public function get_items() {
			return apply_filters( 'acfw_get_items', $this->items );
		}

		/**
		 * Resolved items as one flat key => item list, group children included.
		 *
		 * @return array
		 */
		public function get_flat_items() {
			return acfw_flatten_items( $this->get_items() );
		}

		/**
		 * Every key and endpoint slug the menu already uses.
		 *
		 * @param string $except Item key to leave out ( the one being edited ).
		 * @return array
		 */
		public function used_names( $except = '' ) {
			$names = array();
			foreach ( acfw_flatten_items( $this->items ) as $key => $item ) {
				if ( (string) $key === (string) $except ) {
					continue;
				}
				$names[] = (string) $key;
				if ( ! empty( $item['slug'] ) ) {
					$names[] = (string) $item['slug'];
				}
			}
			return array_values( array_unique( $names ) );
		}

		/**
		 * Is this key one of the WooCommerce-provided ( non-deletable ) items?
		 *
		 * @param string $key Item key.
		 * @return bool
		 */
		public function is_default( $key ) {
			$this->build_defaults();
			return array_key_exists( $key, $this->defaults );
		}

		/**
		 * Get WooCommerce default items.
		 *
		 * @return array
		 */
		public function get_defaults() {
			return $this->defaults;
		}

		/**
		 * Flat list of all item keys, including group children.
		 *
		 * @return array
		 */
		public function get_item_keys() {
			$keys = array();
			foreach ( $this->items as $key => $item ) {
				$keys[] = $key;
				if ( ! empty( $item['children'] ) ) {
					$keys = array_merge( $keys, array_keys( $item['children'] ) );
				}
			}
			return $keys;
		}

		/**
		 * Build the default items from WooCommerce account menu.
		 */
		protected function build_defaults() {

			if ( ! empty( $this->defaults ) ) {
				return;
			}

			$labels = array(
				'dashboard'       => __( 'Dashboard', 'my-account-dashboard-builder' ),
				'orders'          => __( 'Orders', 'my-account-dashboard-builder' ),
				'downloads'       => __( 'Downloads', 'my-account-dashboard-builder' ),
				'edit-address'    => __( 'Addresses', 'my-account-dashboard-builder' ),
				'payment-methods' => __( 'Payment methods', 'my-account-dashboard-builder' ),
				'edit-account'    => __( 'Account details', 'my-account-dashboard-builder' ),
				'customer-logout' => __( 'Log out', 'my-account-dashboard-builder' ),
			);

			$labels = apply_filters( 'woocommerce_account_menu_items', $labels ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- reading WooCommerce's own filter.
			if ( ! is_array( $labels ) ) {
				$labels = array();
			}

			$icons = array(
				'dashboard'       => 'fas fa-tachometer-alt',
				'orders'          => 'fas fa-shopping-cart',
				'downloads'       => 'fas fa-download',
				'edit-address'    => 'fas fa-map-marker-alt',
				'payment-methods' => 'fas fa-credit-card',
				'edit-account'    => 'fas fa-user',
				'customer-logout' => 'fas fa-sign-out-alt',
				'buy-again'       => 'fas fa-cart-plus',
				'recently-viewed' => 'fas fa-history',
			);

			/**
			 * Default icons of built-in and third-party account pages ( key => icon ).
			 *
			 * @param array $icons Icons.
			 */
			$icons = (array) apply_filters( 'acfw_default_icons', $icons );

			foreach ( $labels as $key => $label ) {
				$options          = acfw_default_endpoint_options( $key );
				$options['label'] = $label;
				$options['icon']  = isset( $icons[ $key ] ) ? $icons[ $key ] : '';
				// Logout is a link-style item (no endpoint content).
				$this->defaults[ $key ] = $options;
			}
		}

		/**
		 * Build the resolved items list from stored order + per-item options.
		 *
		 * @param bool $force Force a rebuild even if already built.
		 */
		public function build( $force = false ) {

			if ( ! empty( $this->items ) && ! $force ) {
				return;
			}

			$this->build_defaults();
			$defaults = $this->defaults;

			$order = json_decode( get_option( 'acfw_items_order', '' ), true );
			$order = apply_filters( 'acfw_items_order', $order );

			$this->items = array();

			if ( empty( $order ) || ! is_array( $order ) ) {
				// No saved order: use defaults, but honour any per-item saved options.
				foreach ( $defaults as $key => $options ) {
					$stored              = get_option( 'acfw_item_' . $key, array() );
					$this->items[ $key ] = ( is_array( $stored ) && ! empty( $stored ) )
						? array_merge( $options, $stored )
						: $options;
				}
				$this->restore_default_icons();
				return;
			}

			foreach ( $order as $key => $node ) {

				$type           = ! empty( $node['type'] ) ? $node['type'] : 'endpoint';
				$default_fn     = "acfw_default_{$type}_options";
				$default_option = function_exists( $default_fn ) ? call_user_func( $default_fn, $key ) : array();
				$stored         = get_option( 'acfw_item_' . $key, array() );

				// A WooCommerce item keeps its own label and icon for whatever the
				// stored options leave out: a partial record ( an import, an older
				// save ) must not blank the Dashboard label.
				if ( isset( $defaults[ $key ] ) ) {
					$default_option = array_merge( $default_option, $defaults[ $key ] );
				}

				$options = array_merge( $default_option, is_array( $stored ) ? $stored : array() );

				if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
					$children = array();
					foreach ( $node['children'] as $child_key => $child_node ) {
						$child_type    = ! empty( $child_node['type'] ) ? $child_node['type'] : 'endpoint';
						$child_default = "acfw_default_{$child_type}_options";
						$child_base    = function_exists( $child_default ) ? call_user_func( $child_default, $child_key ) : array();
						$child_stored  = get_option( 'acfw_item_' . $child_key, array() );

						if ( isset( $defaults[ $child_key ] ) ) {
							$child_base = array_merge( $child_base, $defaults[ $child_key ] );
						}

						$children[ $child_key ] = array_merge( $child_base, is_array( $child_stored ) ? $child_stored : array() );
						unset( $defaults[ $child_key ] );
					}
					$options['children'] = $children;
				}

				unset( $defaults[ $key ] );
				$this->items[ $key ] = $options;
			}

			// Add any defaults not present in the saved order. New endpoints
			// ( e.g. Buy Again, Recently Viewed ) should sit above Log out by
			// default, so insert leftovers before customer-logout when it exists.
			if ( ! empty( $defaults ) ) {
				if ( isset( $this->items['customer-logout'] ) ) {
					$logout = $this->items['customer-logout'];
					unset( $this->items['customer-logout'] );
					$this->items = array_merge( $this->items, $defaults, array( 'customer-logout' => $logout ) );
				} else {
					$this->items = array_merge( $this->items, $defaults );
				}
			}

			$this->restore_default_icons();
		}

		/**
		 * Restore a menu item's built-in default icon when its stored icon is empty.
		 */
		protected function restore_default_icons() {
			foreach ( $this->items as $key => $item ) {
				if ( empty( $item['icon'] ) && empty( $item['icon_url'] ) && ! empty( $this->defaults[ $key ]['icon'] ) ) {
					$this->items[ $key ]['icon'] = $this->defaults[ $key ]['icon'];
				}
				if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
					foreach ( $item['children'] as $child_key => $child ) {
						if ( empty( $child['icon'] ) && empty( $child['icon_url'] ) && ! empty( $this->defaults[ $child_key ]['icon'] ) ) {
							$this->items[ $key ]['children'][ $child_key ]['icon'] = $this->defaults[ $child_key ]['icon'];
						}
					}
				}
			}
		}

		/**
		 * Register custom endpoint items as WooCommerce query vars + rewrite endpoints.
		 */
		public function register_endpoints() {

			if ( ! function_exists( 'WC' ) || ! WC()->query ) {
				return;
			}

			$mask = WC()->query->get_endpoints_mask();

			// Endpoints nested in a group need their rewrite rules too.
			/**
			 * Items whose endpoints need a URL ( group menus add their own ).
			 *
			 * @param array $flat Key => item.
			 */
			$reserved = acfw_reserved_item_keys();
			foreach ( (array) apply_filters( 'acfw_endpoint_items', acfw_flatten_items( $this->items ) ) as $key => $item ) {
				if ( 'endpoint' !== ( $item['type'] ?? 'endpoint' ) || 'dashboard' === $key ) {
					continue;
				}
				$slug = ! empty( $item['slug'] ) ? acfw_ascii_slug( $item['slug'] ) : acfw_ascii_slug( $key );
				if ( '' === $slug ) {
					continue;
				}
				if ( isset( WC()->query->query_vars[ $key ] ) ) {
					continue;
				}
				// Never register a rewrite that steals WordPress / WooCommerce routes
				// ( e.g. page, product ) — that made the rest of the store 404.
				if ( ! $this->is_default( $key ) && in_array( $slug, $reserved, true ) ) {
					continue;
				}
				WC()->query->query_vars[ $key ] = $slug;
				add_rewrite_endpoint( $slug, $mask );
			}

			// With another landing endpoint, the bare My Account URL redirects,
			// so the dashboard gets its own endpoint to stay reachable.
			if ( 'dashboard' !== acfw_default_endpoint() && ! isset( WC()->query->query_vars['dashboard'] ) ) {
				WC()->query->query_vars['dashboard'] = 'dashboard';
				add_rewrite_endpoint( 'dashboard', $mask );
			}
		}

		/**
		 * Flush rewrite rules once after an activation or item change.
		 */
		public function maybe_flush_rewrite_rules() {
			if ( get_option( 'acfw_flush_rewrite_rules', 0 ) ) {
				update_option( 'acfw_flush_rewrite_rules', 0 );
				flush_rewrite_rules();
			}
		}

		/**
		 * Persist a single item's options.
		 *
		 * @param string $key     Item key.
		 * @param string $type    Item type.
		 * @param array  $data    Raw options.
		 * @param bool   $rebuild Rebuild items after saving.
		 * @return bool
		 */
		public function save_item( $key, $type, $data, $rebuild = true ) {

			// ASCII-only keys: percent-encoded labels from older versions broke
			// the Menu Items screen after save.
			$key = acfw_ascii_slug( $key );
			if ( ! in_array( $type, self::ITEM_TYPES, true ) || '' === $key ) {
				return false;
			}

			$data['type']   = $type;
			$data['label']  = isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '';
			$data['active'] = ! empty( $data['active'] );

			if ( 'endpoint' === $type ) {
				$slug = ! empty( $data['slug'] ) ? acfw_ascii_slug( $data['slug'] ) : $key;
				if ( '' === $slug || ( in_array( $slug, acfw_reserved_item_keys(), true ) && ! $this->is_default( $key ) ) ) {
					$slug = $key;
				}
				$data['slug'] = $slug;
			} elseif ( 'link' === $type ) {
				$data['url']          = ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '#';
				$data['target_blank'] = ! empty( $data['target_blank'] );
			}

			update_option( 'acfw_item_' . $key, $data );

			if ( $rebuild ) {
				$this->build( true );
			}

			return true;
		}

		/**
		 * Persist the full order/structure tree.
		 *
		 * @param array $order Ordered structure.
		 */
		public function save_order( $order ) {
			update_option( 'acfw_items_order', wp_json_encode( acfw_sanitize_order_tree( $order ) ) );
			update_option( 'acfw_flush_rewrite_rules', 1 );
			$this->build( true );
		}

		/**
		 * Remove a custom item (defaults cannot be removed).
		 *
		 * @param string $key Item key.
		 * @return bool
		 */
		public function remove_item( $key ) {
			$this->build_defaults();
			if ( array_key_exists( $key, $this->defaults ) ) {
				return false;
			}
			delete_option( 'acfw_item_' . $key );
			$this->build( true );
			return true;
		}
	}
}
