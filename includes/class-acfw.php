<?php
/**
 * Main plugin singleton.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW' ) ) {

	/**
	 * Main plugin class.
	 */
	final class ACFW {

		/**
		 * Singleton instance.
		 *
		 * @var ACFW|null
		 */
		protected static $instance = null;

		/**
		 * Items model.
		 *
		 * @var ACFW_Items
		 */
		public $items;

		/**
		 * Frontend handler.
		 *
		 * @var ACFW_Frontend|null
		 */
		public $frontend = null;

		/**
		 * Admin handler.
		 *
		 * @var ACFW_Admin|null
		 */
		public $admin = null;

		/**
		 * Get the singleton instance.
		 *
		 * @return ACFW
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor: wire up the model and context handlers.
		 */
		private function __construct() {

			require_once ACFW_DIR . 'includes/class-acfw-banners.php';
			require_once ACFW_DIR . 'includes/class-acfw-avatar.php';
			require_once ACFW_DIR . 'includes/class-acfw-i18n.php';
			require_once ACFW_DIR . 'includes/class-acfw-commerce.php';
			require_once ACFW_DIR . 'includes/class-acfw-order-stats.php';
			require_once ACFW_DIR . 'includes/class-acfw-design.php';
			require_once ACFW_DIR . 'includes/class-acfw-stats.php';
			require_once ACFW_DIR . 'includes/class-acfw-offers.php';
			require_once ACFW_DIR . 'includes/class-acfw-nav-menu.php';
			require_once ACFW_DIR . 'includes/class-acfw-privacy.php';
			require_once ACFW_DIR . 'includes/class-acfw-fields.php';
			require_once ACFW_DIR . 'includes/class-acfw-returns.php';
			require_once ACFW_DIR . 'includes/class-acfw-addresses.php';
			require_once ACFW_DIR . 'includes/class-acfw-profiles.php';
			require_once ACFW_DIR . 'includes/class-acfw-compat.php';
			require_once ACFW_DIR . 'includes/class-acfw-registration.php';
			require_once ACFW_DIR . 'includes/class-acfw-migrate.php';
			require_once ACFW_DIR . 'includes/customize/class-acfw-customizer.php';

			$this->items = new ACFW_Items();
			new ACFW_Customizer();
			new ACFW_Avatar();
			new ACFW_I18n();
			new ACFW_Commerce();
			new ACFW_Order_Stats();
			new ACFW_Design();
			new ACFW_Stats();
			new ACFW_Offers();
			new ACFW_Nav_Menu();
			new ACFW_Privacy();
			new ACFW_Fields();
			new ACFW_Returns();
			new ACFW_Addresses();
			new ACFW_Profiles();
			new ACFW_Compat();
			new ACFW_Registration();
			new ACFW_Migrate();
			new ACFW_View_As();

			if ( is_admin() ) {
				require_once ACFW_DIR . 'includes/admin/class-acfw-import-export.php';
				require_once ACFW_DIR . 'includes/admin/class-acfw-admin.php';
				$this->admin = new ACFW_Admin();
			} else {
				require_once ACFW_DIR . 'includes/frontend/class-acfw-frontend.php';
				$this->frontend = new ACFW_Frontend();
			}
		}

		/**
		 * Prevent cloning.
		 */
		public function __clone() {}

		/**
		 * Prevent unserialize.
		 */
		public function __wakeup() {}
	}
}

/**
 * Accessor for the main plugin instance.
 *
 * @return ACFW
 */
function ACFW() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	return ACFW::instance();
}
