<?php
/**
 * Frontend handler: replaces the WooCommerce account navigation and manages
 * per-endpoint content, visibility and styling.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Frontend' ) ) {

	/**
	 * Frontend behaviours.
	 */
	class ACFW_Frontend {

		/**
		 * Resolved menu items (visibility-filtered).
		 *
		 * @var array
		 */
		protected $menu_items = array();

		/**
		 * Whether we are on the account page.
		 *
		 * @var bool
		 */
		protected $is_account = false;

		/**
		 * Whether the menu being rendered offers the pin-to-top star.
		 *
		 * @var bool
		 */
		protected $pinnable = false;

		/**
		 * The dashboard is being collected ( see dashboard_start() ).
		 *
		 * @var bool
		 */
		protected $dash_buffering = false;

		/**
		 * Dashboard parts printed by WooCommerce and other plugins.
		 *
		 * @var array
		 */
		protected $dash_parts = array();

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'wp', array( $this, 'setup' ), 20 );
			add_action( 'template_redirect', array( $this, 'maybe_redirect_to_default_endpoint' ), 20 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 15 );

			// Login / logout redirects + guest message.
			add_filter( 'woocommerce_login_redirect', array( $this, 'login_redirect' ), 20 );
			add_filter( 'woocommerce_logout_default_redirect_url', array( $this, 'logout_redirect' ), 20 );
			add_action( 'woocommerce_before_customer_login_form', array( $this, 'guest_message' ) );

			// Avatar block is rendered inside the nav ( see render_menu ), so it
			// stacks above the menu in the same column instead of beside it.
			// The dashboard's parts ( notice, WooCommerce's greeting, heading,
			// numbers, profile meter, tiles, other plugins' widgets ) are drawn in
			// the order set in the Design Studio: WooCommerce's own template runs as
			// usual, and what it prints is collected and placed with the rest.
			add_action( 'woocommerce_account_content', array( $this, 'dashboard_start' ), 9 );
			add_action( 'woocommerce_account_dashboard', array( $this, 'dashboard_greeting_done' ), -1000 );
			add_action( 'woocommerce_account_dashboard', array( $this, 'dashboard_finish' ), 1000 );
			add_action( 'woocommerce_account_content', array( $this, 'dashboard_finish' ), 11 );
			// Replace the default WooCommerce navigation.
			add_action( 'woocommerce_account_navigation', array( $this, 'render_menu' ), 5 );
			// Inject per-endpoint custom content.
			add_action( 'woocommerce_account_content', array( $this, 'setup_endpoint_content' ), 1 );
			// Endpoint banners (top / bottom).
			add_action( 'woocommerce_account_content', array( $this, 'render_banner_top' ), 2 );
			add_action( 'woocommerce_account_content', array( $this, 'render_banner_bottom' ), 20 );

			// Dashboard column template ( left / center / right ) via body class.
			add_filter( 'body_class', array( $this, 'body_class' ) );

			// Warn on Addresses when phone or billing address is still empty.
			add_filter( 'woocommerce_my_account_my_address_description', array( $this, 'address_missing_warning' ), 20 );
		}

		/**
		 * Body classes for the dashboard column template and the card-style tables.
		 *
		 * @param array $classes Body classes.
		 * @return array
		 */
		public function body_class( $classes ) {
			if ( $this->is_account && 'dashboard' === acfw_get_current_endpoint() ) {
				$tpl       = get_option( 'acfw_dashboard_align', 'left' );
				$tpl       = in_array( $tpl, array( 'left', 'center', 'right' ), true ) ? $tpl : 'left';
				$classes[] = 'acfw-dash-tpl-' . $tpl;
			}
			if ( $this->is_account && 'yes' === get_option( 'acfw_card_tables', 'no' ) ) {
				$classes[] = 'acfw-card-tables';
			}
			return $classes;
		}

		/**
		 * Detect the account page and resolve the visible menu items.
		 */
		public function setup() {

			$this->is_account = function_exists( 'is_account_page' ) && is_account_page();
			$this->is_account = apply_filters( 'acfw_is_account_page', $this->is_account );

			if ( ! $this->is_account ) {
				return;
			}

			$this->menu_items = $this->filter_visible( ACFW()->items->get_items() );

			// Count the page view ( customers only; see Insights ).
			if ( class_exists( 'ACFW_Stats' ) && ACFW_Stats::counts_visitor() ) {
				ACFW_Stats::bump( 'view', acfw_get_current_endpoint() );
			}

			$this->register_endpoint_titles();

			// Remove the default WooCommerce navigation so ours takes over.
			$priority = has_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation' );
			if ( false !== $priority ) {
				remove_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation', $priority );
			}
		}

		/**
		 * Give endpoints that WooCommerce has no title for their menu label as
		 * the page title, instead of the generic "My account".
		 *
		 * Runs early ( priority 9 ) so a plugin that titles its own endpoint
		 * still has the last word.
		 */
		protected function register_endpoint_titles() {
			foreach ( acfw_flatten_items( $this->menu_items ) as $key => $item ) {
				if ( 'endpoint' !== ( $item['type'] ?? 'endpoint' ) || 'customer-logout' === $key || empty( $item['label'] ) ) {
					continue;
				}
				$label = (string) $item['label'];
				add_filter(
					'woocommerce_endpoint_' . $key . '_title',
					static function ( $title ) use ( $label ) {
						return '' === (string) $title ? $label : $title;
					},
					9
				);
			}
		}

		/**
		 * Send customers to the landing endpoint when they open My Account.
		 *
		 * Only the bare account URL on a plain GET redirects: any endpoint
		 * ( /dashboard/ included ), form post, query string or Customizer
		 * preview is left alone.
		 */
		public function maybe_redirect_to_default_endpoint() {

			if ( ! $this->is_account || ! is_user_logged_in() || is_customize_preview() || wp_doing_ajax() ) {
				return;
			}

			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check that the URL carries no query string.
			if ( 'GET' !== $method || ! empty( $_GET ) || ! function_exists( 'WC' ) || '' !== WC()->query->get_current_endpoint() ) {
				return;
			}

			$target = acfw_default_endpoint();
			if ( 'dashboard' === $target ) {
				return;
			}

			$flat = acfw_flatten_items( $this->menu_items );
			if ( ! isset( $flat[ $target ] ) || 'endpoint' !== ( $flat[ $target ]['type'] ?? 'endpoint' ) ) {
				return;
			}

			wp_safe_redirect( wc_get_account_endpoint_url( $target ) );
			exit;
		}

		/**
		 * Filter a set of items by active flag + visibility rules.
		 *
		 * Built-in endpoints whose feature is switched off are dropped, and so
		 * is a group left with no visible children.
		 *
		 * @param array $items Items to filter.
		 * @return array
		 */
		protected function filter_visible( $items ) {
			$off = class_exists( 'ACFW_Commerce' ) ? ACFW_Commerce::disabled_keys() : array();

			foreach ( $items as $key => $item ) {
				if ( in_array( (string) $key, $off, true ) || ! $this->is_visible( $item ) ) {
					unset( $items[ $key ] );
					continue;
				}
				if ( 'group' === ( $item['type'] ?? '' ) ) {
					$children = ! empty( $item['children'] ) ? $this->filter_visible( $item['children'] ) : array();
					if ( empty( $children ) ) {
						unset( $items[ $key ] );
						continue;
					}
					$items[ $key ]['children'] = $children;
				}
			}
			return acfw_tidy_dividers( $items );
		}

		/**
		 * The menu the current visitor gets, rules applied ( for menus outside
		 * the account page, e.g. a header dropdown ).
		 *
		 * @return array
		 */
		public function visible_items() {
			return $this->filter_visible( ACFW()->items->get_items() );
		}

		/**
		 * Is a single item visible to the current user?
		 *
		 * @param array $item Item options.
		 * @return bool
		 */
		protected function is_visible( $item ) {

			if ( isset( $item['active'] ) && ! $item['active'] ) {
				return false;
			}

			return (bool) apply_filters( 'acfw_item_is_visible', acfw_visibility_passes( $item ), $item );
		}

		/**
		 * Enqueue frontend styles/scripts on the account page.
		 */
		public function enqueue_assets() {
			if ( $this->is_account ) {
				$this->enqueue_frontend();
			}
		}

		/**
		 * Enqueue the frontend styles/scripts ( also used by the shortcode/block ).
		 */
		public function enqueue_frontend() {

			if ( wp_style_is( 'acfw-frontend', 'enqueued' ) ) {
				return;
			}

			wp_enqueue_style(
				'acfw-fontawesome',
				ACFW_ASSETS_URL . '/css/fontawesome/all.min.css',
				array(),
				ACFW_VERSION
			);
			list( $fe_css_url, $fe_css_ver ) = acfw_asset_src( 'css/frontend.css' );
			// Dashicons draw the drawer toggle, pin star, stat icons and avatar camera.
			// WordPress only loads them with the admin bar, which customers do not get.
			wp_enqueue_style(
				'acfw-frontend',
				$fe_css_url,
				array( 'acfw-fontawesome', 'dashicons' ),
				$fe_css_ver
			);
			wp_add_inline_style( 'acfw-frontend', self::design_css() );

			$custom_css = get_option( 'acfw_custom_css', '' );
			if ( $custom_css ) {
				wp_add_inline_style( 'acfw-frontend', wp_strip_all_tags( $custom_css ) );
			}

			// Core block styles for endpoints rendered with the Block editor.
			// With separate-core-assets on, wp-block-library is only common.css,
			// so per-block sheets ( video/columns/buttons/… ) must be enqueued
			// or block content renders unstyled.
			$this->enqueue_block_styles();

			list( $fe_js_url, $fe_js_ver ) = acfw_asset_src( 'js/frontend.js' );
			wp_enqueue_script(
				'acfw-frontend',
				$fe_js_url,
				array( 'jquery' ),
				$fe_js_ver,
				true
			);
			wp_localize_script(
				'acfw-frontend',
				'acfw',
				array(
					'ajaxNavigation'    => 'yes' === get_option( 'acfw_ajax_navigation', 'no' ),
					'contentSelector'   => apply_filters( 'acfw_content_selector', '.woocommerce-MyAccount-content' ),
					'logoutConfirm'     => 'yes' === get_option( 'acfw_logout_confirm', 'no' ),
					'logoutMsg'         => __( 'Are you sure you want to log out?', 'my-account-dashboard-builder' ),
					'searchPlaceholder' => __( 'Search…', 'my-account-dashboard-builder' ),
					'searchEmpty'       => __( 'No matching menu items.', 'my-account-dashboard-builder' ),
					/* translators: %s: menu item label. */
					'pinLabel'          => __( 'Pin %s to the top', 'my-account-dashboard-builder' ),
					/* translators: %s: menu item label. */
					'unpinLabel'        => __( 'Unpin %s', 'my-account-dashboard-builder' ),
					'userId'            => get_current_user_id(),
					'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
					'avatarNonce'       => wp_create_nonce( ACFW_Avatar::NONCE ),
					'track'             => class_exists( 'ACFW_Stats' ) && ACFW_Stats::counts_visitor(),
					'trackNonce'        => wp_create_nonce( 'acfw_track' ),
					'cancelAsk'         => class_exists( 'ACFW_Returns' ) && ACFW_Returns::cancel_enabled() ? __( 'Cancel this order?', 'my-account-dashboard-builder' ) : '',
					'avatarRemoveMsg'   => __( 'Remove your profile picture?', 'my-account-dashboard-builder' ),
					'avatarErrorMsg'    => __( 'Upload failed. Please try again.', 'my-account-dashboard-builder' ),
					'avatarTools'       => $this->avatar_tools(),
				)
			);
		}

		/**
		 * Settings for the avatar crop and camera dialog, false while both are off.
		 *
		 * @return array|false
		 */
		protected function avatar_tools() {
			if ( ! class_exists( 'ACFW_Avatar' ) || ! ACFW_Avatar::enabled() ) {
				return false;
			}
			$crop   = 'yes' === get_option( 'acfw_avatar_crop', 'no' );
			$camera = 'yes' === get_option( 'acfw_avatar_camera', 'no' );
			if ( ! $crop && ! $camera ) {
				return false;
			}

			return array(
				'crop'        => $crop,
				'camera'      => $camera,
				'round'       => 'square' !== get_option( 'acfw_avatar_shape', 'circle' ),
				'maxBytes'    => ACFW_Avatar::max_bytes(),
				'buttonClass' => acfw_button_class(),
				'title'       => __( 'Profile picture', 'my-account-dashboard-builder' ),
				'upload'      => __( 'Upload a picture', 'my-account-dashboard-builder' ),
				'takePhoto'   => __( 'Take a photo', 'my-account-dashboard-builder' ),
				'capture'     => __( 'Capture', 'my-account-dashboard-builder' ),
				'cropHint'    => __( 'Drag the picture to move it, and zoom with the slider.', 'my-account-dashboard-builder' ),
				'zoom'        => __( 'Zoom', 'my-account-dashboard-builder' ),
				'save'        => __( 'Use this picture', 'my-account-dashboard-builder' ),
				'cancel'      => __( 'Cancel', 'my-account-dashboard-builder' ),
				'cameraError' => __( 'The camera could not be opened. Allow this site to use it, or upload a picture instead.', 'my-account-dashboard-builder' ),
				'badImage'    => __( 'This picture could not be opened. Please choose another.', 'my-account-dashboard-builder' ),
			);
		}

		/**
		 * Build inline CSS variables from the style options.
		 *
		 * The static stylesheet consumes these tokens, so all theming flows
		 * through a single source of truth. The Menu Items canvas in wp-admin
		 * prints the same rule, so it draws the menu exactly as customers see it. They are declared on every block
		 * the plugin renders, dashboard widgets included, so the accent colour
		 * and corner radius reach the stats, tiles, meter and banners too.
		 *
		 * @return string
		 */
		public static function design_css() {
			$accent  = sanitize_hex_color( get_option( 'acfw_accent_color', '#2563eb' ) );
			$text    = sanitize_hex_color( get_option( 'acfw_text_color', '#383838' ) );
			$accent  = $accent ? $accent : '#2563eb';
			$text    = $text ? $text : '#383838';
			$radius  = absint( get_option( 'acfw_menu_radius', 8 ) );
			$gap     = absint( get_option( 'acfw_menu_gap', 4 ) );
			$padding = absint( get_option( 'acfw_item_padding', 11 ) );
			$avatar  = absint( get_option( 'acfw_avatar_size', 72 ) );
			$fsize   = absint( get_option( 'acfw_font_size', 15 ) );
			$fweight = preg_replace( '/[^0-9]/', '', (string) get_option( 'acfw_font_weight', '500' ) );
			$fweight = $fweight ? $fweight : '500';
			$tint    = self::hex_to_rgba( $accent, 0.10 );

			$menu_bg  = sanitize_hex_color( get_option( 'acfw_menu_bg', '' ) );
			$hover_bg = sanitize_hex_color( get_option( 'acfw_hover_bg', '' ) );
			$active   = sanitize_hex_color( get_option( 'acfw_active_color', '' ) );
			$active   = $active ? $active : $accent;

			$scope = self::token_scope();

			$vars = sprintf(
				'%11$s{--acfw-accent:%1$s;--acfw-text:%2$s;--acfw-accent-tint:%3$s;--acfw-radius:%4$dpx;--acfw-gap:%5$dpx;--acfw-item-padding:%6$dpx;--acfw-avatar-size:%7$dpx;--acfw-font-size:%8$dpx;--acfw-font-weight:%9$s;--acfw-active:%10$s;',
				$accent,
				$text,
				$tint,
				$radius,
				$gap,
				$padding,
				$avatar ? $avatar : 72,
				$fsize ? $fsize : 15,
				$fweight,
				$active,
				$scope
			);
			if ( $menu_bg ) {
				$vars .= '--acfw-menu-bg:' . $menu_bg . ';';
			}
			if ( $hover_bg ) {
				$vars .= '--acfw-hover-bg:' . $hover_bg . ';';
			}

			$fonts = self::font_stacks();
			$ff    = get_option( 'acfw_font_family', 'inherit' );
			if ( isset( $fonts[ $ff ] ) ) {
				$vars .= '--acfw-font-family:' . $fonts[ $ff ] . ';';
			}
			$vars .= '}';

			if ( isset( $fonts[ $ff ] ) ) {
				$vars .= '.acfw-menu{font-family:var(--acfw-font-family);}';
			}

			// A chosen text colour reaches the menu labels. It is set on the nav so
			// the items inherit it and their hover / active colours still win. The
			// default is left out: the menu then keeps the theme's text colour,
			// which stays readable on a dark theme. "Theme style" always inherits.
			if ( '#383838' !== strtolower( $text ) ) {
				$vars .= '.acfw-menu:not(.layout-theme){color:var(--acfw-text);}';
			}

			return $vars;
		}

		/**
		 * Every block the design tokens are declared on ( a CSS selector list ).
		 *
		 * The Studio preview builds the same rule on the fly, so both read it here.
		 *
		 * @return string
		 */
		public static function token_scope() {
			return implode(
				',',
				array(
					'.acfw-menu',
					'.acfw-avatar-block',
					'.acfw-buyagain',
					'.acfw-recent',
					'.acfw-dashboard-title',
					'.acfw-dashboard-notice',
					'.acfw-dashboard-stats',
					'.acfw-tiles',
					'.acfw-profile-meter',
					'.acfw-commerce-widget',
					'.acfw-banner',
					'.acfw-card-tables .woocommerce-MyAccount-content',
				)
			);
		}

		/**
		 * Font stacks behind the "Typeface" choices ( "inherit" keeps the theme's ).
		 *
		 * @return array
		 */
		public static function font_stacks() {
			return array(
				'system' => '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif',
				'serif'  => 'Georgia,"Times New Roman",serif',
				'mono'   => 'ui-monospace,SFMono-Regular,Menlo,Consolas,monospace',
			);
		}

		/**
		 * Convert a hex color to an rgba() string.
		 *
		 * @param string $hex   Hex color (#rrggbb).
		 * @param float  $alpha Alpha channel 0..1.
		 * @return string
		 */
		protected static function hex_to_rgba( $hex, $alpha = 1 ) {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$r = hexdec( substr( $hex, 0, 2 ) );
			$g = hexdec( substr( $hex, 2, 2 ) );
			$b = hexdec( substr( $hex, 4, 2 ) );
			return "rgba({$r},{$g},{$b},{$alpha})";
		}

		/**
		 * Enqueue core block styles when any endpoint uses the Block editor.
		 */
		protected function enqueue_block_styles() {
			$has_block = false;
			// Endpoints inside a group count too.
			foreach ( acfw_flatten_items( $this->menu_items ) as $it ) {
				if ( 'block' === ( $it['editor_type'] ?? 'classic' ) && ! empty( $it['content'] ) ) {
					$has_block = true;
					break;
				}
			}
			if ( ! $has_block ) {
				return;
			}

			wp_enqueue_style( 'wp-block-library' );
			wp_enqueue_style( 'wp-block-library-theme' );

			foreach ( array(
				'wp-block-video',
				'wp-block-audio',
				'wp-block-embed',
				'wp-block-image',
				'wp-block-gallery',
				'wp-block-media-text',
				'wp-block-cover',
				'wp-block-file',
				'wp-block-columns',
				'wp-block-column',
				'wp-block-group',
				'wp-block-search',
				'wp-block-latest-posts',
				'wp-block-latest-comments',
				'wp-block-query',
				'wp-block-post-template',
				'wp-block-post-title',
				'wp-block-accordion',
				'wp-block-buttons',
				'wp-block-button',
				'wp-block-separator',
				'wp-block-spacer',
				'wp-block-list',
				'wp-block-code',
				'wp-block-preformatted',
				'wp-block-shortcode',
				'wp-block-social-links',
				'wp-block-navigation',
				'wp-block-paragraph',
				'wp-block-heading',
				'wp-block-table',
				'wp-block-quote',
				'wp-block-pullquote',
			) as $handle ) {
				if ( wp_style_is( $handle, 'registered' ) ) {
					wp_enqueue_style( $handle );
				}
			}
		}

		/**
		 * Render the admin-authored notice at the top of the account dashboard.
		 *
		 * Dismissal is remembered per browser and keyed on a hash of the text, so
		 * editing the notice shows it again to everyone who dismissed the old one.
		 */
		public function render_dashboard_notice() {

			if ( ! is_user_logged_in() || 'dashboard' !== acfw_get_current_endpoint() ) {
				return;
			}

			$notice = trim( (string) get_option( 'acfw_dashboard_notice', '' ) );
			if ( '' === $notice ) {
				return;
			}

			$notice = ACFW_I18n::translate( 'dashboard_notice', $notice );
			$notice = acfw_apply_smart_tags( $notice );
			$notice = trim( wp_kses_post( $notice ) );
			if ( '' === $notice ) {
				return;
			}

			$styles = array( 'info', 'success', 'warning', 'plain' );
			$style  = (string) get_option( 'acfw_notice_style', 'info' );
			$style  = in_array( $style, $styles, true ) ? $style : 'info';

			$dismissible = 'yes' === get_option( 'acfw_notice_dismiss', 'no' );
			$key         = substr( md5( $notice ), 0, 12 );

			printf(
				'<div class="acfw-dashboard-notice acfw-notice-%1$s%2$s"%3$s>%4$s%5$s</div>',
				esc_attr( $style ),
				$dismissible ? ' is-dismissible' : '',
				$dismissible ? ' data-acfw-notice="' . esc_attr( $key ) . '"' : '',
				wp_kses_post( wpautop( $notice ) ),
				$dismissible
					? '<button type="button" class="acfw-notice-close" aria-label="' . esc_attr__( 'Dismiss this notice', 'my-account-dashboard-builder' ) . '">&times;</button>'
					: ''
			);
		}

		/**
		 * Render a custom dashboard heading.
		 */
		public function render_dashboard_title() {
			$title = trim( (string) get_option( 'acfw_dashboard_title', '' ) );
			if ( '' === $title ) {
				return;
			}
			$title = ACFW_I18n::translate( 'dashboard_title', $title );
			$title = acfw_apply_smart_tags( $title );
			echo '<h2 class="acfw-dashboard-title">' . wp_kses_post( $title ) . '</h2>';
		}

		/**
		 * Render dashboard stat widgets ( orders, spent, downloads, points,
		 * latest order and an orders-by-status pie chart ).
		 *
		 * Counts come from ACFW_Order_Stats, cached per customer, and each card
		 * links to the endpoint it summarises when that endpoint is in the menu.
		 */
		public function render_dashboard_stats() {

			if ( 'yes' !== get_option( 'acfw_dashboard_stats', 'no' ) ) {
				return;
			}

			$user    = wp_get_current_user();
			$user_id = (int) $user->ID;
			if ( ! $user_id || ! class_exists( 'ACFW_Order_Stats' ) ) {
				return;
			}

			$align      = get_option( 'acfw_dashboard_align', 'left' );
			$stats      = ACFW_Order_Stats::get( $user_id );
			$by_status  = $stats['by_status'];
			$orders_url = $this->visible_endpoint_url( 'orders' );
			$cards      = array();

			if ( 'yes' === get_option( 'acfw_stat_orders', 'yes' ) ) {
				$cards[] = $this->stat_card( 'cart', __( 'Total orders', 'my-account-dashboard-builder' ), (int) $stats['total'], $orders_url );
			}
			if ( 'yes' === get_option( 'acfw_stat_pending', 'yes' ) ) {
				$pending = ( $by_status['pending'] ?? 0 ) + ( $by_status['processing'] ?? 0 ) + ( $by_status['on-hold'] ?? 0 );
				$cards[] = $this->stat_card( 'clock', __( 'Pending orders', 'my-account-dashboard-builder' ), $pending, $orders_url );
			}
			if ( 'yes' === get_option( 'acfw_stat_spent', 'yes' ) && function_exists( 'wc_get_customer_total_spent' ) ) {
				$cards[] = $this->stat_card( 'money', __( 'Total spent', 'my-account-dashboard-builder' ), wc_price( wc_get_customer_total_spent( $user_id ) ), $orders_url );
			}
			if ( 'yes' === get_option( 'acfw_stat_refunds', 'no' ) ) {
				$cards[] = $this->stat_card( 'undo', __( 'Refunds', 'my-account-dashboard-builder' ), $by_status['refunded'] ?? 0, $orders_url );
			}
			if ( 'yes' === get_option( 'acfw_stat_aov', 'no' ) && function_exists( 'wc_get_customer_total_spent' ) ) {
				$cards[] = $this->stat_card( 'chart-line', __( 'Average order', 'my-account-dashboard-builder' ), wc_price( acfw_average_order_value( wc_get_customer_total_spent( $user_id ), $by_status ) ), $orders_url );
			}
			if ( 'yes' === get_option( 'acfw_stat_downloads', 'yes' ) && function_exists( 'wc_get_customer_available_downloads' ) ) {
				$cards[] = $this->stat_card( 'download', __( 'Downloads', 'my-account-dashboard-builder' ), (int) acfw_endpoint_count( 'downloads', $user_id ), $this->visible_endpoint_url( 'downloads' ) );
			}
			if ( 'yes' === get_option( 'acfw_stat_points', 'no' ) ) {
				$cards[] = $this->stat_card( 'star-filled', __( 'Reward points', 'my-account-dashboard-builder' ), acfw_points_balance( $user ) );
			}
			$wishlist = 'yes' === get_option( 'acfw_stat_wishlist', 'no' ) ? acfw_wishlist_count() : null;
			if ( null !== $wishlist ) {
				$cards[] = $this->stat_card( 'heart', __( 'Wishlist', 'my-account-dashboard-builder' ), $wishlist, $this->visible_endpoint_url( 'wishlist' ) );
			}

			$html = '';
			if ( $cards ) {
				$html .= '<div class="acfw-stats">' . implode( '', $cards ) . '</div>';
			}

			// Latest order block.
			$latest = ( 'yes' === get_option( 'acfw_stat_latest', 'no' ) && ! empty( $stats['latest'] ) ) ? wc_get_order( $stats['latest'] ) : false;
			if ( $latest ) {
				$html .= sprintf(
					'<div class="acfw-stat-latest"><span class="acfw-stat-latest-label">%s</span> <a href="%s">#%s</a> — %s <span class="acfw-badge">%s</span></div>',
					esc_html__( 'Latest order', 'my-account-dashboard-builder' ),
					esc_url( $latest->get_view_order_url() ),
					esc_html( $latest->get_order_number() ),
					wp_kses_post( $latest->get_formatted_order_total() ),
					esc_html( wc_get_order_status_name( $latest->get_status() ) )
				);
			}

			// Orders-by-status pie ( donut ) chart.
			if ( 'yes' === get_option( 'acfw_stat_piechart', 'no' ) && array_sum( $by_status ) > 0 ) {
				$html .= $this->orders_pie_chart( $by_status );
			}

			$monthly = 'yes' === get_option( 'acfw_stat_monthly', 'no' ) ? ACFW_Order_Stats::monthly( $user_id ) : array();
			if ( array_sum( $monthly ) > 0 ) {
				$html .= $this->monthly_chart( $monthly );
			}

			if ( $html ) {
				printf( '<div class="acfw-dashboard-stats acfw-align-%s">%s</div>', esc_attr( $align ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
		}

		/**
		 * Build one stat card.
		 *
		 * @param string $icon  Dashicon slug ( without prefix ).
		 * @param string $label Card label.
		 * @param mixed  $value Display value ( pre-escaped/price markup allowed ).
		 * @param string $url   Optional link target; the card becomes a link.
		 * @return string
		 */
		protected function stat_card( $icon, $label, $value, $url = '' ) {
			$inner = sprintf(
				'<span class="acfw-stat-icon dashicons dashicons-%s" aria-hidden="true"></span><span class="acfw-stat-value">%s</span><span class="acfw-stat-label">%s</span>',
				esc_attr( $icon ),
				wp_kses_post( (string) $value ),
				esc_html( $label )
			);

			if ( '' !== (string) $url ) {
				return sprintf( '<a class="acfw-stat acfw-stat-link" href="%s">%s</a>', esc_url( $url ), $inner );
			}

			return '<div class="acfw-stat">' . $inner . '</div>';
		}

		/**
		 * URL of an endpoint, only when it is in the menu this customer sees.
		 *
		 * @param string $key Endpoint key.
		 * @return string Empty when the endpoint is hidden or not an endpoint.
		 */
		protected function visible_endpoint_url( $key ) {
			$flat = acfw_flatten_items( $this->menu_items );
			if ( ! isset( $flat[ $key ] ) || 'endpoint' !== ( $flat[ $key ]['type'] ?? 'endpoint' ) ) {
				return '';
			}
			return 'dashboard' === $key ? acfw_dashboard_url() : wc_get_account_endpoint_url( $key );
		}

		/**
		 * Inline SVG donut chart of orders grouped by status.
		 *
		 * @param array $by_status status => count.
		 * @return string
		 */
		protected function orders_pie_chart( $by_status ) {
			$palette = array( '#2563eb', '#16a34a', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9', '#64748b' );
			$total   = array_sum( $by_status );
			$radius  = 60;
			$circ    = 2 * M_PI * $radius;
			$offset  = 0;
			$segs    = '';
			$legend  = '';
			$i       = 0;

			foreach ( $by_status as $status => $count ) {
				$frac    = $count / $total;
				$color   = $palette[ $i % count( $palette ) ];
				$dash    = $frac * $circ;
				$segs   .= sprintf(
					'<circle r="%1$d" cx="80" cy="80" fill="transparent" stroke="%2$s" stroke-width="28" stroke-dasharray="%3$F %4$F" stroke-dashoffset="%5$F"></circle>',
					$radius,
					esc_attr( $color ),
					$dash,
					$circ - $dash,
					- $offset
				);
				$offset += $dash;
				$legend .= sprintf(
					'<li><span class="acfw-pie-dot" style="background:%s"></span>%s <strong>%d</strong></li>',
					esc_attr( $color ),
					esc_html( wc_get_order_status_name( $status ) ),
					(int) $count
				);
				++$i;
			}

			return sprintf(
				'<div class="acfw-pie"><svg viewBox="0 0 160 160" class="acfw-pie-svg" role="img" aria-label="%s"><g transform="rotate(-90 80 80)">%s</g><text x="80" y="86" text-anchor="middle" class="acfw-pie-total">%d</text></svg><ul class="acfw-pie-legend">%s</ul></div>',
				esc_attr__( 'Orders by status', 'my-account-dashboard-builder' ),
				$segs,
				(int) $total,
				$legend
			);
		}

		/**
		 * Inline SVG bar chart of spending per month, with a table for screen readers.
		 *
		 * @param array $months Month ( Y-m ) => total, oldest first.
		 * @return string
		 */
		protected function monthly_chart( $months ) {
			$max   = max( $months );
			$bars  = '';
			$rows  = '';
			$i     = 0;
			$total = array_sum( $months );

			foreach ( $months as $month => $amount ) {
				$time   = strtotime( $month . '-15' );
				$name   = wp_date( 'F Y', $time );
				$money  = wp_strip_all_tags( wc_price( $amount ) );
				$height = $amount > 0 ? max( 3, round( 110 * $amount / $max, 1 ) ) : 2;
				$bars  .= sprintf(
					'<rect class="acfw-bar%1$s" x="%2$d" y="%3$F" width="20" height="%4$F" rx="3"><title>%5$s</title></rect><text x="%6$d" y="142" text-anchor="middle" class="acfw-bars-month">%7$s</text>',
					$amount > 0 ? '' : ' is-empty',
					$i * 30 + 5,
					120 - $height,
					$height,
					esc_html( $name . ': ' . $money ),
					$i * 30 + 15,
					esc_html( wp_date( 'M', $time ) )
				);
				$rows  .= sprintf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $name ), esc_html( $money ) );
				++$i;
			}

			return sprintf(
				'<div class="acfw-bars"><p class="acfw-bars-title">%1$s <strong>%2$s</strong></p><svg viewBox="0 0 360 150" class="acfw-bars-svg" aria-hidden="true" focusable="false">%3$s</svg><table class="acfw-sr"><caption>%4$s</caption>%5$s</table></div>',
				esc_html__( 'Spent in the last 12 months', 'my-account-dashboard-builder' ),
				wp_kses_post( wc_price( $total ) ),
				$bars,
				esc_html__( 'Spending by month', 'my-account-dashboard-builder' ),
				$rows
			);
		}

		/**
		 * Render quick-link tiles on the dashboard endpoint.
		 */
		public function render_dashboard_tiles() {

			if ( 'yes' !== get_option( 'acfw_dashboard_tiles', 'no' ) ) {
				return;
			}

			$tiles = '';
			// Endpoints inside a group get a tile too.
			foreach ( acfw_flatten_items( $this->menu_items ) as $key => $item ) {
				if ( 'endpoint' !== ( $item['type'] ?? 'endpoint' ) || in_array( $key, array( 'dashboard', 'customer-logout' ), true ) ) {
					continue;
				}
				$badge  = $this->item_badge( $item );
				$status = '' === $badge ? $this->status_badge( $key ) : null;
				$count  = '' === $badge && ! $status ? acfw_endpoint_count( $key ) : null;
				$pill   = '' !== $badge ? $badge : ( ! empty( $status['text'] ) ? $status['text'] : ( null !== $count ? (string) $count : '' ) );
				$icon   = acfw_icon_markup( $item['icon'] ?? '', $item['icon_url'] ?? '', 'acfw-tile-icon' );
				$tiles .= sprintf(
					'<a class="acfw-tile" href="%s">%s<span class="acfw-tile-label">%s</span>%s</a>',
					esc_url( wc_get_account_endpoint_url( $key ) ),
					$icon,
					esc_html( $item['label'] ),
					'' !== $pill ? '<span class="acfw-tile-count">' . esc_html( $pill ) . '</span>' : ''
				);
			}

			if ( $tiles ) {
				echo '<div class="acfw-tiles">' . $tiles . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
		}

		/**
		 * Render the customer avatar block above the menu.
		 */
		public function render_avatar() {

			if ( 'yes' !== get_option( 'acfw_avatar_enable', 'no' ) ) {
				return;
			}

			$user = wp_get_current_user();
			if ( empty( $user->ID ) ) {
				return;
			}

			$size = absint( get_option( 'acfw_avatar_size', 72 ) );
			$size = $size ? $size : 72;

			// Precedence: customer upload → admin default image → gravatar.
			$uploaded   = class_exists( 'ACFW_Avatar' ) ? ACFW_Avatar::url( $user->ID, $size > 150 ? 'medium' : 'thumbnail' ) : '';
			$custom     = get_option( 'acfw_avatar_image', '' );
			$can_upload = class_exists( 'ACFW_Avatar' ) && ACFW_Avatar::enabled() && ! ( class_exists( 'ACFW_View_As' ) && ACFW_View_As::active() );

			if ( '' !== $uploaded ) {
				$avatar = sprintf( '<img src="%s" alt="" width="%2$d" height="%2$d" />', esc_url( $uploaded ), $size );
			} elseif ( $custom ) {
				$avatar = sprintf( '<img src="%s" alt="" width="%2$d" height="%2$d" />', esc_url( $custom ), $size );
			} else {
				$avatar = get_avatar( $user->ID, $size );
			}

			$role_label = '';
			if ( ! empty( $user->roles[0] ) ) {
				$roles      = wp_roles()->get_names();
				$role_label = isset( $roles[ $user->roles[0] ] ) ? translate_user_role( $roles[ $user->roles[0] ] ) : '';
			}

			acfw_get_template(
				'myaccount-avatar.php',
				array(
					'user'         => $user,
					'avatar'       => $avatar,
					'shape'        => get_option( 'acfw_avatar_shape', 'circle' ),
					'align'        => get_option( 'acfw_avatar_align', 'center' ),
					'show_name'    => 'yes' === get_option( 'acfw_avatar_show_name', 'yes' ),
					'show_role'    => 'yes' === get_option( 'acfw_avatar_show_role', 'no' ),
					'role_label'   => $role_label,
					'can_upload'   => $can_upload,
					'has_uploaded' => '' !== $uploaded,
				)
			);
		}

		/**
		 * Render the current endpoint's banner when positioned at the top.
		 */
		public function render_banner_top() {
			$this->render_banner( 'top' );
		}

		/**
		 * Render the current endpoint's banner when positioned at the bottom.
		 */
		public function render_banner_bottom() {
			$this->render_banner( 'bottom' );
		}

		/**
		 * Render the current endpoint's assigned banner at a position.
		 *
		 * @param string $position top|bottom.
		 */
		protected function render_banner( $position ) {

			$item  = $this->current_item();
			$slugs = acfw_item_banner_slugs( $item );

			if ( empty( $slugs ) ) {
				return;
			}

			$item_pos = isset( $item['banner_position'] ) && 'bottom' === $item['banner_position'] ? 'bottom' : 'top';
			if ( $item_pos !== $position ) {
				return;
			}

			foreach ( $slugs as $slug ) {
				echo ACFW_Banners::render( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
			}
		}

		/**
		 * Redirect after login to the chosen endpoint.
		 *
		 * @param string $redirect Default redirect URL.
		 * @return string
		 */
		public function login_redirect( $redirect ) {
			$ep = get_option( 'acfw_login_redirect', '' );
			if ( $ep && function_exists( 'wc_get_account_endpoint_url' ) ) {
				return ( 'dashboard' === $ep ) ? acfw_dashboard_url() : wc_get_account_endpoint_url( $ep );
			}
			return $redirect;
		}

		/**
		 * Redirect after logout.
		 *
		 * @param string $url Default logout redirect URL.
		 * @return string
		 */
		public function logout_redirect( $url ) {
			$o = get_option( 'acfw_logout_redirect', 'default' );
			if ( 'home' === $o ) {
				return home_url( '/' );
			}
			if ( 'login' === $o && function_exists( 'wc_get_page_permalink' ) ) {
				return wc_get_page_permalink( 'myaccount' );
			}
			return $url;
		}

		/**
		 * Show a message above the login form for logged-out visitors.
		 */
		public function guest_message() {
			$msg = get_option( 'acfw_guest_message', '' );
			if ( $msg ) {
				$msg = ACFW_I18n::translate( 'guest_message', $msg );
				echo '<div class="acfw-guest-message">' . wp_kses_post( wpautop( $msg ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		/**
		 * The profile fields the completeness meter checks.
		 *
		 * @param WP_User $user User.
		 * @return array[] key => array{ label, done, url }
		 */
		protected function profile_fields( $user ) {
			return acfw_profile_fields( $user );
		}

		/**
		 * Render a profile-completeness meter on the dashboard.
		 *
		 * Below the bar it lists what is still missing, each linked to the
		 * form where the customer can fill it in.
		 */
		public function render_profile_meter() {
			if ( 'yes' !== get_option( 'acfw_profile_meter', 'no' ) ) {
				return;
			}
			$user = wp_get_current_user();
			if ( empty( $user->ID ) ) {
				return;
			}

			$fields  = $this->profile_fields( $user );
			$total   = count( $fields );
			$missing = array_filter(
				$fields,
				static function ( $field ) {
					return empty( $field['done'] );
				}
			);
			$pct     = $total ? (int) round( ( $total - count( $missing ) ) / $total * 100 ) : 0;
			?>
			<div class="acfw-profile-meter<?php echo $missing ? ' has-missing' : ''; ?>">
				<div class="acfw-pm-head">
					<strong id="acfw-pm-label"><?php esc_html_e( 'Profile completeness', 'my-account-dashboard-builder' ); ?></strong>
					<span><?php echo esc_html( $pct ); ?>%</span>
				</div>
				<div class="acfw-pm-bar" role="progressbar" aria-labelledby="acfw-pm-label" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $pct ); ?>"><span style="width:<?php echo esc_attr( $pct ); ?>%"></span></div>
				<?php if ( $missing ) : ?>
					<div class="acfw-missing-notice" role="status">
						<span class="acfw-missing-notice-icon dashicons dashicons-warning" aria-hidden="true"></span>
						<div class="acfw-missing-notice-body">
							<strong class="acfw-missing-notice-title"><?php esc_html_e( 'Still missing', 'my-account-dashboard-builder' ); ?></strong>
							<ul class="acfw-missing-chips">
								<?php foreach ( $missing as $field ) : ?>
									<?php
									$label = isset( $field['label'] ) ? (string) $field['label'] : '';
									$url   = ! empty( $field['url'] ) ? (string) $field['url'] : '';
									?>
									<li>
										<?php if ( $url ) : ?>
											<a class="acfw-missing-chip" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
										<?php else : ?>
											<span class="acfw-missing-chip is-static"><?php echo esc_html( $label ); ?></span>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Warning above the Addresses list when phone or billing address is empty.
		 *
		 * @param string $description Default WooCommerce intro copy.
		 * @return string
		 */
		public function address_missing_warning( $description ) {
			if ( ! is_user_logged_in() ) {
				return $description;
			}

			$user  = wp_get_current_user();
			$chips = '';
			foreach ( acfw_profile_fields( $user ) as $key => $field ) {
				if ( ! empty( $field['done'] ) || ! in_array( $key, array( 'billing_phone', 'billing_address_1' ), true ) ) {
					continue;
				}
				$label  = isset( $field['label'] ) ? (string) $field['label'] : $key;
				$url    = ! empty( $field['url'] ) ? (string) $field['url'] : '';
				$chips .= '<li>';
				if ( $url ) {
					$chips .= '<a class="acfw-missing-chip" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
				} else {
					$chips .= '<span class="acfw-missing-chip is-static">' . esc_html( $label ) . '</span>';
				}
				$chips .= '</li>';
			}

			if ( '' === $chips ) {
				return $description;
			}

			$warning  = '<div class="acfw-missing-notice acfw-address-warning" role="status">';
			$warning .= '<span class="acfw-missing-notice-icon dashicons dashicons-warning" aria-hidden="true"></span>';
			$warning .= '<div class="acfw-missing-notice-body">';
			$warning .= '<strong class="acfw-missing-notice-title">' . esc_html__( 'Still missing', 'my-account-dashboard-builder' ) . '</strong>';
			$warning .= '<ul class="acfw-missing-chips">' . $chips . '</ul>';
			$warning .= '<p class="acfw-missing-notice-hint">' . esc_html__( 'Add your billing address so checkout can fill these in for you.', 'my-account-dashboard-builder' ) . '</p>';
			$warning .= '</div></div>';

			// Description stays inside WooCommerce's wrapping <p>; the notice is a
			// block element the browser lifts above it.
			return $warning . (string) $description;
		}

		/**
		 * Return the account menu markup ( for the shortcode / block ).
		 *
		 * @return string
		 */
		public function menu_markup() {
			if ( ! is_user_logged_in() ) {
				return '';
			}
			if ( empty( $this->menu_items ) ) {
				$this->menu_items = $this->filter_visible( ACFW()->items->get_items() );
			}
			$this->enqueue_frontend();
			ob_start();
			$this->render_menu();
			return ob_get_clean();
		}

		/**
		 * Render the custom account menu.
		 */
		public function render_menu() {

			$position                = get_option( 'acfw_menu_position', 'vertical-left' );
			list( $layout, $preset ) = acfw_menu_style_resolve( get_option( 'acfw_menu_style', 'simple' ) );
			$this->pinnable          = 'yes' === get_option( 'acfw_pin_enable', 'no' );

			// A group holding the current page opens, so the active item shows.
			$items = $this->menu_items;
			foreach ( $items as $key => $item ) {
				if ( 'group' !== ( $item['type'] ?? '' ) || empty( $item['children'] ) ) {
					continue;
				}
				foreach ( array_keys( $item['children'] ) as $child_key ) {
					if ( acfw_is_current_item( (string) $child_key ) ) {
						$items[ $key ]['has_current'] = true;
						break;
					}
				}
			}

			ob_start();
			$this->render_avatar();
			$avatar_html = ob_get_clean();

			acfw_get_template(
				'myaccount-menu.php',
				array(
					'avatar_html' => $avatar_html,
					'items'       => $items,
					'current'     => acfw_get_current_endpoint(),
					'position'    => $position,
					'layout'      => $layout,
					'preset'      => $preset,
					'theme'       => sanitize_html_class( get_template() ),
					'show_icons'  => 'no' !== get_option( 'acfw_show_icons', 'yes' ),
					'group_open'  => 'yes' === get_option( 'acfw_group_open', 'no' ),
					'search'      => 'yes' === get_option( 'acfw_menu_search', 'no' ),
					'sticky'      => 'yes' === get_option( 'acfw_sticky_menu', 'no' ),
					'indicator'   => get_option( 'acfw_active_indicator', 'bar' ),
					'anim'        => get_option( 'acfw_hover_anim', 'none' ),
					'scheme'      => get_option( 'acfw_color_scheme', 'light' ),
					'collapsible' => 'yes' === get_option( 'acfw_collapsible', 'no' ),
					'pinnable'    => $this->pinnable,
					'frontend'    => $this,
				)
			);
		}

		/**
		 * Resolve the current endpoint's options.
		 *
		 * @return array
		 */
		protected function current_item() {
			$current = acfw_get_current_endpoint();
			foreach ( $this->menu_items as $key => $item ) {
				if ( $key === $current ) {
					return $item;
				}
				if ( ! empty( $item['children'][ $current ] ) ) {
					return $item['children'][ $current ];
				}
			}
			return array();
		}

		/**
		 * Wire up custom content for the active endpoint.
		 */
		public function setup_endpoint_content() {

			$key  = acfw_get_current_endpoint();
			$item = $this->current_item();

			$is_custom = $item
				&& 'endpoint' === ( $item['type'] ?? 'endpoint' )
				&& 'dashboard' !== $key
				&& function_exists( 'ACFW' )
				&& ACFW()->items
				&& ! ACFW()->items->is_default( $key );

			// A custom endpoint has no WooCommerce handler, and when
			// woocommerce_account_content() finds none it prints the dashboard
			// under the endpoint's own content. An empty handler stops that.
			if ( $is_custom && ! has_action( 'woocommerce_account_' . $key . '_endpoint' ) ) {
				add_action( 'woocommerce_account_' . $key . '_endpoint', '__return_null' );
			}

			if ( ! acfw_item_has_content( $item ) ) {
				return;
			}

			// Custom endpoints never have WooCommerce body content — always replace
			// so "Before default content" cannot show the full dashboard underneath.
			$position = $is_custom ? 'override' : ( isset( $item['content_position'] ) ? $item['content_position'] : 'before' );

			switch ( $position ) {
				case 'after':
					add_action( 'woocommerce_account_content', array( $this, 'render_endpoint_content' ), 15 );
					break;
				case 'override':
					remove_action( 'woocommerce_account_content', 'woocommerce_account_content' );
					add_action( 'woocommerce_account_content', array( $this, 'render_endpoint_content' ), 10 );
					break;
				case 'before':
				default:
					add_action( 'woocommerce_account_content', array( $this, 'render_endpoint_content' ), 5 );
					break;
			}
		}

		/**
		 * Output the active endpoint's custom content.
		 */
		public function render_endpoint_content() {
			$item = $this->current_item();
			if ( ! acfw_item_has_content( $item ) ) {
				return;
			}

			$user   = wp_get_current_user();
			$editor = acfw_item_editor_type( $item );

			if ( 'elementor' === $editor ) {
				$content = acfw_apply_smart_tags( acfw_elementor_content( $item['elementor_id'] ), $user );
			} elseif ( 'block' === $editor ) {
				$content = acfw_apply_smart_tags( $item['content'], $user );
				// Serialized Gutenberg block markup → rendered HTML.
				$content = do_blocks( $content );
				global $wp_embed;
				if ( isset( $wp_embed ) && is_object( $wp_embed ) ) {
					$content = $wp_embed->autoembed( $content );
				}
				if ( function_exists( 'wp_filter_content_tags' ) ) {
					$content = wp_filter_content_tags( $content );
				}
				$content = do_shortcode( $content );
			} else {
				$content = do_shortcode( wpautop( acfw_apply_smart_tags( $item['content'], $user ) ) );
			}

			$content = apply_filters( 'acfw_endpoint_content', $content, $item, $user );

			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered post-style content.
		}

		/**
		 * The custom badge text of an item, smart tags resolved.
		 *
		 * @param array $item Item options.
		 * @return string Plain text; empty when the item has no badge.
		 */
		protected function item_badge( $item ) {
			if ( empty( $item['badge'] ) ) {
				return '';
			}
			return acfw_badge_text( (string) $item['badge'] );
		}

		/**
		 * The status badge of a menu item, when it has one and they are on.
		 *
		 * @param string $key Item key.
		 * @return array|null array{ type, text, label }
		 */
		protected function status_badge( $key ) {
			if ( 'no' === get_option( 'acfw_status_badges', 'yes' ) || ! is_user_logged_in() ) {
				return null;
			}
			$badges = acfw_status_badges();
			return isset( $badges[ $key ] ) ? $badges[ $key ] : null;
		}

		/**
		 * Dashboard: collect WooCommerce's dashboard output, to place it with the
		 * other parts. Skipped when the dashboard's content replaces WooCommerce's.
		 */
		public function dashboard_start() {
			if ( ! $this->is_account || 'dashboard' !== acfw_get_current_endpoint() || ! has_action( 'woocommerce_account_content', 'woocommerce_account_content' ) ) {
				return;
			}
			$this->dash_buffering = true;
			$this->dash_parts     = array();
			ob_start();
		}

		/**
		 * Dashboard: what WooCommerce's template printed before its hook is the
		 * greeting; what hooks print from here on is other plugins' part.
		 */
		public function dashboard_greeting_done() {
			if ( ! $this->dash_buffering ) {
				return;
			}
			$this->dash_parts['welcome'] = (string) ob_get_clean();
			ob_start();
		}

		/**
		 * Dashboard: print every part in the arranged order. Also runs after
		 * WooCommerce's content, for a theme template that has no dashboard hook.
		 */
		public function dashboard_finish() {
			if ( ! $this->dash_buffering ) {
				return;
			}
			$this->dash_buffering = false;
			$rest                 = (string) ob_get_clean();
			if ( isset( $this->dash_parts['welcome'] ) ) {
				$this->dash_parts['others'] = $rest;
			} else {
				$this->dash_parts['welcome'] = $rest;
			}

			// The Studio's preview also gets the hidden parts, so switching one on
			// or moving it shows at once; customers get only what is shown.
			$preview = class_exists( 'ACFW_Design' ) && ACFW_Design::is_preview();
			$html    = '';
			foreach ( acfw_dashboard_layout() as $key => $shown ) {
				if ( ! $shown && ! $preview ) {
					continue;
				}
				$part = $this->dashboard_part( $key );
				if ( '' === trim( $part ) ) {
					continue;
				}
				$html .= '<div class="acfw-dash-part acfw-dash-' . esc_attr( $key ) . '" data-acfw-part="' . esc_attr( $key ) . '"' . ( $shown ? '' : ' hidden' ) . '>' . $part . '</div>';
			}
			echo '<div class="acfw-dashboard">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the parts are built from escaped markup, or are WooCommerce's and other plugins' own output.
		}

		/**
		 * One part of the dashboard.
		 *
		 * @param string $key Part.
		 * @return string
		 */
		protected function dashboard_part( $key ) {
			if ( in_array( $key, array( 'welcome', 'others' ), true ) ) {
				return $this->dash_parts[ $key ] ?? '';
			}
			$methods = array(
				'notice' => 'render_dashboard_notice',
				'title'  => 'render_dashboard_title',
				'stats'  => 'render_dashboard_stats',
				'meter'  => 'render_profile_meter',
				'tiles'  => 'render_dashboard_tiles',
			);
			ob_start();
			if ( isset( $methods[ $key ] ) ) {
				$this->{$methods[ $key ]}();
			}
			/**
			 * Print a dashboard part added through acfw_dashboard_blocks.
			 *
			 * @param string $key Part.
			 */
			do_action( 'acfw_dashboard_part_' . $key );
			return (string) ob_get_clean();
		}

		/**
		 * Print a heading or a separator between menu items.
		 *
		 * Drawn here rather than in a template, so a theme that overrides the
		 * menu templates still gets them.
		 *
		 * @param string $key  Item key.
		 * @param array  $item Item options.
		 */
		protected function render_divider( $key, $item ) {
			$classes = array( 'acfw-menu-divider', 'acfw-type-' . $item['type'], 'acfw-divider--' . sanitize_html_class( $key ) );
			if ( ! empty( $item['class'] ) ) {
				$classes[] = sanitize_html_class( $item['class'] );
			}
			$classes = implode( ' ', apply_filters( 'acfw_item_classes', $classes, $key, $item ) );

			if ( 'separator' === $item['type'] ) {
				printf( '<li class="%s" aria-hidden="true"></li>', esc_attr( $classes ) );
				return;
			}
			printf( '<li class="%1$s"><span class="acfw-menu-heading">%2$s</span></li>', esc_attr( $classes ), esc_html( $item['label'] ?? '' ) );
		}

		/**
		 * Render a single menu item (used by the template).
		 *
		 * @param string $key   Item key.
		 * @param array  $item  Item options.
		 * @param int    $depth 0 for a top-level item, 1 inside a group.
		 */
		public function render_item( $key, $item, $depth = 0 ) {

			if ( acfw_is_divider( $item ) ) {
				$this->render_divider( $key, $item );
				return;
			}

			$type       = isset( $item['type'] ) ? $item['type'] : 'endpoint';
			$classes    = array( 'acfw-menu-item', 'acfw-type-' . $type );
			$is_current = 'endpoint' === $type && acfw_is_current_item( (string) $key );

			// Keep WooCommerce's own item classes on every row. Core templates
			// emit woocommerce-MyAccount-navigation-link--{endpoint}, and themes,
			// third-party plugins and WooCommerce's E2E suite select on them, so
			// replacing the menu must not drop them.
			$classes[] = 'woocommerce-MyAccount-navigation-link';
			$classes[] = 'woocommerce-MyAccount-navigation-link--' . sanitize_html_class( $key );

			if ( ! empty( $item['class'] ) ) {
				$classes[] = sanitize_html_class( $item['class'] );
			}
			if ( $is_current ) {
				$classes[] = 'is-active';
				$classes[] = 'woocommerce-MyAccount-navigation-link--active';
			}

			if ( 'link' === $type ) {
				$url    = esc_url( $item['url'] );
				$target = ! empty( $item['target_blank'] ) ? ' target="_blank" rel="noopener"' : '';
			} elseif ( 'page' === $type ) {
				$url    = ! empty( $item['page_id'] ) ? esc_url( get_permalink( (int) $item['page_id'] ) ) : '#';
				$target = ! empty( $item['target_blank'] ) ? ' target="_blank" rel="noopener"' : '';
			} else {
				// wc_get_account_endpoint_url() adds the logout nonce, so Log out
				// signs the customer out instead of stopping at WooCommerce's
				// "Are you sure you want to log out?" page.
				$url    = ( 'dashboard' === $key ) ? acfw_dashboard_url() : wc_get_account_endpoint_url( $key );
				$target = '';
			}

			$badge  = $this->item_badge( $item );
			$status = '' === $badge ? $this->status_badge( (string) $key ) : null;
			$count  = ( '' === $badge && empty( $status['text'] ) && 'no' !== get_option( 'acfw_show_counts', 'yes' ) ) ? acfw_endpoint_count( $key ) : null;

			// Fall back to a type-based default icon ( group = folder, page = file ).
			if ( empty( $item['icon'] ) && empty( $item['icon_url'] ) ) {
				$item['icon'] = acfw_default_type_icon( $type );
			}

			acfw_get_template(
				'myaccount-menu-item.php',
				array(
					'key'        => $key,
					'item'       => $item,
					'url'        => $url,
					'target'     => $target,
					'count'      => $count,
					'badge'      => $badge,
					'status'     => $status,
					'is_current' => $is_current,
					// Pinning reorders the top level only, so group children get no star.
					'pinnable'   => $this->pinnable && 0 === (int) $depth,
					'classes'    => implode( ' ', apply_filters( 'acfw_item_classes', $classes, $key, $item ) ),
				)
			);
		}
	}
}
