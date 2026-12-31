<?php
/**
 * Base for the readers that bring another My Account plugin's set-up over.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate_Source' ) ) {

	/**
	 * One other plugin: where its data is, and how it maps onto ours.
	 *
	 * A reader only reads. read() collects what the plugin stored ( and what it
	 * needs looked up, such as attachment URLs ); map() turns that into a plan
	 * without calling WordPress, so the plan can be previewed and unit tested.
	 * ACFW_Migrate writes the plan.
	 */
	abstract class ACFW_Migrate_Source {

		/**
		 * Older Font Awesome names ( 4 and 6 ) and the 5.x name the plugin ships.
		 *
		 * @var array
		 */
		const FA_ALIASES = array(
			'arrow-right-from-bracket' => 'sign-out-alt',
			'arrow-right-to-bracket'   => 'sign-in-alt',
			'arrow-rotate-left'        => 'undo',
			'bag-shopping'             => 'shopping-bag',
			'basket-shopping'          => 'shopping-basket',
			'calendar'                 => 'calendar-alt',
			'calendar-days'            => 'calendar-alt',
			'cart-shopping'            => 'shopping-cart',
			'circle-check'             => 'check-circle',
			'circle-info'              => 'info-circle',
			'circle-question'          => 'question-circle',
			'circle-user'              => 'user-circle',
			'circle-xmark'             => 'times-circle',
			'clock-rotate-left'        => 'history',
			'cloud-arrow-down'         => 'cloud-download-alt',
			'cloud-download'           => 'cloud-download-alt',
			'dashboard'                => 'tachometer-alt',
			'file-lines'               => 'file-alt',
			'file-text'                => 'file-alt',
			'gauge'                    => 'tachometer-alt',
			'gauge-high'               => 'tachometer-alt',
			'gear'                     => 'cog',
			'gears'                    => 'cogs',
			'house'                    => 'home',
			'location-dot'             => 'map-marker-alt',
			'location-pin'             => 'map-marker',
			'magnifying-glass'         => 'search',
			'map-marker'               => 'map-marker-alt',
			'mobile'                   => 'mobile-alt',
			'mobile-screen'            => 'mobile-alt',
			'money'                    => 'money-bill-alt',
			'money-bill-1'             => 'money-bill-alt',
			'pen-to-square'            => 'edit',
			'pencil'                   => 'pencil-alt',
			'right-from-bracket'       => 'sign-out-alt',
			'right-to-bracket'         => 'sign-in-alt',
			'rotate-left'              => 'undo-alt',
			'rotate-right'             => 'redo-alt',
			'share-nodes'              => 'share-alt',
			'shield-halved'            => 'shield-alt',
			'sign-in'                  => 'sign-in-alt',
			'sign-out'                 => 'sign-out-alt',
			'sliders'                  => 'sliders-h',
			'table-list'               => 'th-list',
			'ticket'                   => 'ticket-alt',
			'trash-can'                => 'trash-alt',
			'truck-fast'               => 'shipping-fast',
			'user-circle-o'            => 'user-circle',
			'user-gear'                => 'user-cog',
			'user-pen'                 => 'user-edit',
			'xmark'                    => 'times',
		);

		/**
		 * Short ID, used in URLs and the saved import record.
		 *
		 * @return string
		 */
		abstract public function id();

		/**
		 * Name shown to the shop manager.
		 *
		 * @return string
		 */
		abstract public function label();

		/**
		 * Plugin files ( folder/file.php ) of every edition.
		 *
		 * @return string[]
		 */
		abstract public function plugin_files();

		/**
		 * Whether this plugin left a set-up in the database.
		 *
		 * @return bool
		 */
		abstract public function found();

		/**
		 * Everything map() needs, read from the database.
		 *
		 * @return array
		 */
		abstract public function read();

		/**
		 * Turn what read() returned into a plan ( see complete_plan() ).
		 *
		 * @param array $raw What read() returned.
		 * @return array
		 */
		abstract public function map( $raw );

		/**
		 * Whether one of the plugin's editions is active.
		 *
		 * @return bool
		 */
		public function active() {
			$active = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
			return (bool) array_intersect( $this->plugin_files(), $active );
		}

		/**
		 * The plan for this site's data.
		 *
		 * @return array
		 */
		public function plan() {
			return self::complete_plan( $this->map( $this->read() ) );
		}

		/**
		 * A plan with every part present.
		 *
		 * - items: key => item options in menu order ( a group holds `children` ).
		 * - unlisted: show | hide, for the store's menu entries the plan leaves out.
		 * - design / settings: option name => value.
		 * - fields: customer field definitions, each with the other plugin's `from_meta`.
		 * - avatar: array( meta, kind id | url | sizes ) for each customer's picture.
		 * - wc_slugs: WooCommerce endpoint option => slug.
		 * - aliases: the other plugin's shortcodes to keep working.
		 * - notes: what does not come over, as sentences.
		 *
		 * @param mixed $plan Plan from map().
		 * @return array
		 */
		public static function complete_plan( $plan ) {
			return array_merge(
				array(
					'items'    => array(),
					'unlisted' => 'show',
					'design'   => array(),
					'settings' => array(),
					'fields'   => array(),
					'avatar'   => array(),
					'wc_slugs' => array(),
					'aliases'  => array(),
					'notes'    => array(),
				),
				is_array( $plan ) ? $plan : array()
			);
		}

		/**
		 * A menu item in the plan.
		 *
		 * @param string $type  endpoint | link | group | page | heading | separator.
		 * @param string $label Label.
		 * @param array  $extra More options ( our option names ).
		 * @return array
		 */
		protected static function item( $type, $label, $extra = array() ) {
			return array_merge(
				array(
					'type'   => $type,
					'label'  => trim( wp_strip_all_tags( (string) $label ) ),
					'active' => true,
				),
				$extra
			);
		}

		/**
		 * Visibility options for a role list.
		 *
		 * @param mixed  $roles Role slugs ( array, or a comma-separated string ).
		 * @param string $mode  only | except.
		 * @return array
		 */
		protected static function roles( $roles, $mode = 'only' ) {
			$roles = is_array( $roles ) ? $roles : explode( ',', (string) $roles );
			$roles = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', $roles ) ) ) ) );
			return array(
				'visibility' => acfw_roles_visibility( $roles, $mode ),
				'usr_roles'  => $roles,
			);
		}

		/**
		 * Our icon for another plugin's icon class: a Dashicon, or a Font Awesome 5 class we ship.
		 *
		 * @param string $icon_class Icon class, e.g. "fa fa-heart", "fa-solid fa-house", "dashicons dashicons-cart".
		 * @return string Empty when nothing we ship matches.
		 */
		protected static function icon( $icon_class ) {
			$icon_class = strtolower( trim( (string) $icon_class ) );
			if ( preg_match( '/(?:^|\s)dashicons-([a-z0-9-]+)/', $icon_class, $m ) ) {
				return 'dashicons-' . $m[1];
			}
			if ( ! preg_match_all( '/(?:^|\s)fa-([a-z0-9-]+)/', $icon_class, $m ) ) {
				return '';
			}
			$names = self::fa_names();
			foreach ( $m[1] as $name ) {
				if ( isset( $names[ $name ] ) ) {
					return 'fas fa-' . $name;
				}
				if ( isset( self::FA_ALIASES[ $name ], $names[ self::FA_ALIASES[ $name ] ] ) ) {
					return 'fas fa-' . self::FA_ALIASES[ $name ];
				}
			}
			return '';
		}

		/**
		 * Font Awesome names the icon picker offers, as keys.
		 *
		 * @return array
		 */
		protected static function fa_names() {
			static $names = null;
			if ( null === $names ) {
				$names = array();
				foreach ( acfw_icon_list() as $class ) {
					if ( 0 === strpos( (string) $class, 'fas fa-' ) ) {
						$names[ substr( $class, 7 ) ] = true;
					}
				}
			}
			return $names;
		}

		/**
		 * Rewrite another plugin's smart tags into ours.
		 *
		 * @param string $text    Content.
		 * @param array  $map     Their tag => our tag, for tags named differently.
		 * @param bool   $double  Their tags use double braces ( {{tag}} ).
		 * @param array  $unknown Tags we have no match for, collected as keys.
		 * @return string
		 */
		protected static function tags( $text, $map = array(), $double = false, &$unknown = array() ) {
			$known   = array_keys( acfw_smart_tags() );
			$pattern = $double ? '/\{\{\s*([a-z0-9_]+)\s*\}\}/i' : '/\{([a-z0-9_]+)\}/i';
			return (string) preg_replace_callback(
				$pattern,
				function ( $m ) use ( $map, $known, &$unknown ) {
					$tag = strtolower( $m[1] );
					$tag = isset( $map[ $tag ] ) ? $map[ $tag ] : $tag;
					if ( in_array( '{' . $tag . '}', $known, true ) ) {
						return '{' . $tag . '}';
					}
					$unknown[ $m[0] ] = true;
					return $m[0];
				},
				(string) $text
			);
		}

		/**
		 * A colour as #hex, or empty when it is see-through or not a colour.
		 *
		 * See-through colours are left out: the Design Studio stores solid ones,
		 * and a faint tint saved solid would turn a hover into a block of colour.
		 *
		 * @param string $color Colour.
		 * @return string
		 */
		protected static function hex( $color ) {
			$color = strtolower( trim( (string) $color ) );
			if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ) {
				return $color;
			}
			if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([\d.]+)\s*)?\)$/', $color, $m ) ) {
				if ( isset( $m[4] ) && '' !== $m[4] && (float) $m[4] < 1 ) {
					return '';
				}
				return sprintf( '#%02x%02x%02x', min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
			}
			return '';
		}

		/**
		 * A key nothing else in the plan uses.
		 *
		 * @param string $raw   Their key or label.
		 * @param array  $taken Keys used so far ( key => true ), updated.
		 * @param string $type  Item type, for keys made from labels with no ASCII letters.
		 * @return string
		 */
		protected static function key( $raw, &$taken, $type = 'endpoint' ) {
			$key  = acfw_item_key_from_label( (string) $raw, $type );
			$base = $key;
			$n    = 2;
			while ( isset( $taken[ $key ] ) ) {
				$key = $base . '-' . $n;
				++$n;
			}
			$taken[ $key ] = true;
			return $key;
		}

		/**
		 * A note about the tags that stay as typed.
		 *
		 * @param array $unknown Tags ( as keys ).
		 * @return string[] Zero or one sentence.
		 */
		protected static function tags_note( $unknown ) {
			if ( ! $unknown ) {
				return array();
			}
			/* translators: %s: smart tags such as {page_url}, comma separated. */
			return array( sprintf( __( 'These smart tags have no match here and stay as typed: %s.', 'my-account-dashboard-builder' ), implode( ', ', array_keys( $unknown ) ) ) );
		}

		/**
		 * Whether a stored flag is on ( true, 1, "1", "yes", "01", "on" ).
		 *
		 * @param mixed $value Value.
		 * @return bool
		 */
		protected static function on( $value ) {
			return true === $value || in_array( strtolower( (string) $value ), array( '1', 'yes', '01', 'on', 'true', 't' ), true );
		}
	}
}
