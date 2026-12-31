<?php
/**
 * Bring another My Account plugin's set-up over: preview, import, undo.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Migrate' ) ) {

	/**
	 * Writes a reader's plan ( see ACFW_Migrate_Source ) and can take it back.
	 *
	 * Nothing runs until a shop manager imports from Settings → Import / Export.
	 * The other plugin's data is only read, never changed. Before the first
	 * import our own options are saved in BACKUP, so Undo puts them back.
	 * Customers' pictures and answers are copied in batches afterwards ( JOB )
	 * and only where a customer has none of ours; each customer copied to is
	 * marked with the meta keys written ( MARK ), which Undo removes again.
	 */
	class ACFW_Migrate {

		/**
		 * Option: our options before the first import, and WooCommerce slugs changed.
		 *
		 * @var string
		 */
		const BACKUP = 'acfw_migrate_backup';

		/**
		 * Option: sources imported, with the shortcodes kept working for each.
		 *
		 * @var string
		 */
		const DONE = 'acfw_migrated';

		/**
		 * Option: the customer copy still to do.
		 *
		 * @var string
		 */
		const JOB = 'acfw_migrate_job';

		/**
		 * User meta: the meta keys an import wrote for this customer.
		 *
		 * @var string
		 */
		const MARK = '_acfw_migrated';

		/**
		 * AJAX nonce action.
		 *
		 * @var string
		 */
		const NONCE = 'acfw_migrate';

		/**
		 * Parts a shop manager can choose.
		 *
		 * @var string[]
		 */
		const PARTS = array( 'menu', 'design', 'settings', 'fields', 'customers' );

		/**
		 * Shortcodes of other plugins we can stand in for => our callback.
		 *
		 * @var array
		 */
		const ALIASES = array(
			'sysbasics_dashboard_menu' => 'alias_menu',
			'sysbasics_user_avatar'    => 'alias_avatar',
			'macfw_account_greeting'   => 'alias_greeting',
		);

		/**
		 * Hook the shortcode stand-ins and the customer copy.
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'aliases' ), 20 );
			add_action( 'wp_ajax_acfw_migrate_customers', array( $this, 'ajax_customers' ) );
		}

		/**
		 * Every reader, by ID.
		 *
		 * @return ACFW_Migrate_Source[]
		 */
		public static function sources() {
			static $sources = null;
			if ( null !== $sources ) {
				return $sources;
			}
			require_once ACFW_DIR . 'includes/migrate/abstract-acfw-migrate-source.php';
			$classes = array(
				'sysbasics'         => 'ACFW_Migrate_SysBasics',
				'themegrill'        => 'ACFW_Migrate_ThemeGrill',
				'coderit'           => 'ACFW_Migrate_CoderIT',
				'advanced-accounts' => 'ACFW_Migrate_Advanced_Accounts',
				'menu-builder'      => 'ACFW_Migrate_Menu_Builder',
				'gou'               => 'ACFW_Migrate_Gou',
			);
			$sources = array();
			foreach ( $classes as $file => $class ) {
				require_once ACFW_DIR . 'includes/migrate/class-acfw-migrate-' . $file . '.php';
				$source                   = new $class();
				$sources[ $source->id() ] = $source;
			}

			/**
			 * Readers for other My Account plugins ( id => ACFW_Migrate_Source ).
			 *
			 * @param ACFW_Migrate_Source[] $sources Readers.
			 */
			$sources = (array) apply_filters( 'acfw_migrate_sources', $sources );
			$sources = array_filter(
				$sources,
				function ( $source ) {
					return $source instanceof ACFW_Migrate_Source;
				}
			);
			return $sources;
		}

		/**
		 * Readers whose plugin left a set-up on this site.
		 *
		 * @return ACFW_Migrate_Source[]
		 */
		public static function found() {
			return array_filter(
				self::sources(),
				function ( $source ) {
					return $source->found();
				}
			);
		}

		/**
		 * The store's account pages now: key => label.
		 *
		 * @return array
		 */
		public static function menu_defaults() {
			$out = array();
			if ( function_exists( 'ACFW' ) && ACFW()->items ) {
				foreach ( ACFW()->items->get_defaults() as $key => $item ) {
					$out[ (string) $key ] = (string) ( $item['label'] ?? $key );
				}
			}
			return $out;
		}

		/**
		 * The saved state from before the first import, if there is one.
		 *
		 * @return array|null
		 */
		public static function backup() {
			$backup = get_option( self::BACKUP );
			return is_array( $backup ) ? $backup : null;
		}

		/**
		 * The customer copy still to do, if any.
		 *
		 * @return array|null
		 */
		public static function job() {
			$job = get_option( self::JOB );
			return is_array( $job ) ? $job : null;
		}

		/**
		 * Number of customers holding any of these meta keys.
		 *
		 * @param string[] $metas Meta keys.
		 * @return int
		 */
		public static function count_customers( $metas ) {
			$metas = array_values( array_filter( array_map( 'strval', (array) $metas ) ) );
			if ( ! $metas ) {
				return 0;
			}
			$query = new WP_User_Query(
				array(
					'fields'      => 'ID',
					'number'      => 1,
					'count_total' => true,
					'meta_query'  => self::meta_exists( $metas ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Run once per preview by a shop manager.
				)
			);
			return (int) $query->get_total();
		}

		/**
		 * Import a source's plan.
		 *
		 * @param string   $id    Source ID.
		 * @param string[] $parts Parts to bring over ( see PARTS ).
		 * @return array|WP_Error Report: source, items, design, settings, fields, customers, notes.
		 */
		public static function apply( $id, $parts ) {
			$sources = self::sources();
			if ( ! isset( $sources[ $id ] ) || ! $sources[ $id ]->found() ) {
				return new WP_Error( 'acfw_migrate_source', __( 'No set-up from that plugin was found.', 'my-account-dashboard-builder' ) );
			}
			$parts = array_values( array_intersect( self::PARTS, array_map( 'strval', (array) $parts ) ) );
			if ( ! $parts ) {
				return new WP_Error( 'acfw_migrate_parts', __( 'Choose at least one part to bring over.', 'my-account-dashboard-builder' ) );
			}

			$source = $sources[ $id ];
			$plan   = $source->plan();

			// Our set-up as it was before the first import is what Undo restores.
			$backup = self::backup();
			if ( ! $backup ) {
				require_once ACFW_DIR . 'includes/admin/class-acfw-import-export.php';
				$export = ACFW_Import_Export::export();
				$backup = array(
					'time'    => time(),
					'options' => $export['options'],
					'wc'      => array(),
				);
			}
			$backup['sources'][ $id ] = time();
			update_option( self::BACKUP, $backup, false );

			$report = array(
				'source'    => $source->label(),
				'items'     => 0,
				'design'    => 0,
				'settings'  => 0,
				'fields'    => 0,
				'customers' => in_array( 'customers', $parts, true ),
				'notes'     => (array) $plan['notes'],
			);

			if ( in_array( 'menu', $parts, true ) ) {
				if ( $plan['items'] ) {
					$report['items'] = self::write_menu( $plan );
				}
				foreach ( (array) $plan['wc_slugs'] as $option => $slug ) {
					if ( ! array_key_exists( $option, $backup['wc'] ) ) {
						$backup['wc'][ $option ] = get_option( $option, null );
					}
					update_option( $option, acfw_ascii_slug( $slug ) );
				}
				update_option( self::BACKUP, $backup, false );
			}

			if ( in_array( 'design', $parts, true ) ) {
				foreach ( ACFW_Design::sanitize_values( $plan['design'] ) as $name => $value ) {
					update_option( $name, $value );
					++$report['design'];
				}
			}

			if ( in_array( 'settings', $parts, true ) ) {
				$report['settings'] = self::write_settings( $plan['settings'] );
			}

			$answers = array();
			if ( in_array( 'fields', $parts, true ) && $plan['fields'] ) {
				$answers          = self::write_fields( $plan['fields'] );
				$report['fields'] = count( $plan['fields'] );
			}

			if ( $report['customers'] && ( ! empty( $plan['avatar']['meta'] ) || $answers ) ) {
				update_option(
					self::JOB,
					array(
						'source'  => $id,
						'avatar'  => (array) $plan['avatar'],
						'answers' => $answers,
						'offset'  => 0,
						'copied'  => 0,
					),
					false
				);
			}

			$done        = get_option( self::DONE );
			$done        = is_array( $done ) ? $done : array();
			$done[ $id ] = array(
				'time'    => time(),
				'aliases' => array_values( array_intersect( array_keys( self::ALIASES ), (array) $plan['aliases'] ) ),
			);
			update_option( self::DONE, $done );

			update_option( 'acfw_flush_rewrite_rules', 1 );
			ACFW()->items->build( true );

			return $report;
		}

		/**
		 * Replace our menu with the plan's.
		 *
		 * @param array $plan Plan.
		 * @return int Items written.
		 */
		protected static function write_menu( $plan ) {
			$defaults = self::menu_defaults();
			$reserved = acfw_reserved_item_keys();
			$used     = array();
			$order    = array();
			$count    = 0;

			// The plan is the whole menu, so our current items go.
			foreach ( acfw_list_owned_option_names() as $name ) {
				if ( 0 === strpos( $name, 'acfw_item_' ) ) {
					delete_option( $name );
				}
			}

			foreach ( (array) $plan['items'] as $key => $item ) {
				$key = self::final_key( $key, $item, $defaults, $reserved, $used );
				if ( '' === $key ) {
					continue;
				}
				$node = array( 'type' => (string) $item['type'] );
				if ( 'group' === $item['type'] ) {
					$node['children'] = array();
					foreach ( (array) ( $item['children'] ?? array() ) as $child_key => $child ) {
						$child_key = self::final_key( $child_key, $child, $defaults, $reserved, $used );
						if ( '' === $child_key || 'group' === ( $child['type'] ?? '' ) ) {
							continue;
						}
						self::save_item( $child_key, $child, $defaults );
						$node['children'][ $child_key ] = array( 'type' => (string) $child['type'] );
						++$count;
					}
				}
				self::save_item( $key, $item, $defaults );
				$order[ $key ] = $node;
				++$count;
			}

			// Pages the store has that their menu left out were hidden there.
			if ( 'hide' === $plan['unlisted'] ) {
				foreach ( $defaults as $key => $label ) {
					if ( isset( $used[ $key ] ) || acfw_ascii_slug( $key ) !== $key ) {
						continue;
					}
					self::save_item(
						$key,
						array(
							'type'   => 'endpoint',
							'label'  => $label,
							'active' => false,
						),
						$defaults
					);
					// Hidden, so where it sits does not show; at the end it moves nothing.
					$order[ $key ] = array( 'type' => 'endpoint' );
				}
			}

			ACFW()->items->save_order( $order );
			return $count;
		}

		/**
		 * The key an item is saved under: WooCommerce's own pages keep theirs,
		 * others get one no other page or route uses.
		 *
		 * @param string $key      Key in the plan.
		 * @param array  $item     Item.
		 * @param array  $defaults The store's pages ( key => label ).
		 * @param array  $reserved Names an item must not take.
		 * @param array  $used     Keys saved so far, updated.
		 * @return string Empty to leave the item out.
		 */
		protected static function final_key( $key, $item, $defaults, $reserved, &$used ) {
			$key = acfw_ascii_slug( (string) $key );
			if ( '' === $key || ! is_array( $item ) ) {
				return '';
			}
			if ( isset( $defaults[ $key ] ) && 'endpoint' === ( $item['type'] ?? '' ) && empty( $item['slug'] ) ) {
				if ( isset( $used[ $key ] ) ) {
					return '';
				}
				$used[ $key ] = true;
				return $key;
			}
			$base = $key;
			$n    = 2;
			while ( isset( $used[ $key ] ) || isset( $defaults[ $key ] ) || in_array( $key, $reserved, true ) ) {
				$key = $base . '-' . $n;
				++$n;
			}
			$used[ $key ] = true;
			return $key;
		}

		/**
		 * Save one item, cleaned like a save from the Menu Items screen.
		 *
		 * @param string $key      Key.
		 * @param array  $item     Item options.
		 * @param array  $defaults The store's pages ( key => label ).
		 */
		protected static function save_item( $key, $item, $defaults ) {
			unset( $item['children'] );
			if ( '' === trim( (string) ( $item['label'] ?? '' ) ) && isset( $defaults[ $key ] ) ) {
				$item['label'] = $defaults[ $key ];
			}
			if ( isset( $item['content'] ) && ! current_user_can( 'unfiltered_html' ) ) {
				$item['content'] = wp_kses_post( (string) $item['content'] );
			}
			foreach ( array(
				'icon'     => 'acfw_sanitize_icon',
				'icon_url' => 'esc_url_raw',
				'class'    => 'sanitize_text_field',
				'badge'    => 'sanitize_text_field',
			) as $field => $clean ) {
				if ( isset( $item[ $field ] ) ) {
					$item[ $field ] = call_user_func( $clean, (string) $item[ $field ] );
				}
			}
			if ( isset( $item['usr_roles'] ) ) {
				$item['usr_roles'] = array_values( array_filter( array_map( 'sanitize_key', (array) $item['usr_roles'] ) ) );
			}
			if ( isset( $item['vis_users'] ) ) {
				$item['vis_users'] = array_values( array_filter( array_map( 'absint', (array) $item['vis_users'] ) ) );
			}
			ACFW()->items->save_item( $key, (string) $item['type'], $item, false );
		}

		/**
		 * Write the settings the plan carries.
		 *
		 * @param array $settings Option name => value.
		 * @return int Settings written.
		 */
		protected static function write_settings( $settings ) {
			$count = 0;
			foreach ( (array) $settings as $name => $value ) {
				switch ( $name ) {
					case 'acfw_default_endpoint':
						$value = acfw_ascii_slug( (string) $value );
						$flat  = ACFW()->items->get_flat_items();
						if ( ! isset( $flat[ $value ] ) || 'endpoint' !== ( $flat[ $value ]['type'] ?? 'endpoint' ) ) {
							continue 2;
						}
						break;
					case 'acfw_ajax_navigation':
						$value = 'yes' === $value ? 'yes' : 'no';
						break;
					case 'acfw_dashboard_notice':
						$value = current_user_can( 'unfiltered_html' ) ? (string) $value : wp_kses_post( (string) $value );
						break;
					default:
						continue 2;
				}
				update_option( $name, $value );
				++$count;
			}
			return $count;
		}

		/**
		 * Add the plan's customer fields to ours.
		 *
		 * @param array $fields Field definitions, each with `from_meta`.
		 * @return array Their meta key => our field, for copying answers.
		 */
		protected static function write_fields( $fields ) {
			$ours    = ACFW_Fields::all();
			$answers = array();
			foreach ( (array) $fields as $field ) {
				$from = (string) ( $field['from_meta'] ?? '' );
				unset( $field['from_meta'] );
				$clean = acfw_fields_sanitize_definitions( array( $field ) );
				if ( ! $clean ) {
					continue;
				}
				$clean = $clean[0];

				// The same field imported again is reused, not added twice.
				$same = null;
				$keys = wp_list_pluck( $ours, 'key' );
				foreach ( $ours as $existing ) {
					if ( $existing['key'] === $clean['key'] && $existing['label'] === $clean['label'] ) {
						$same = $existing;
					}
				}
				if ( ! $same ) {
					$base = $clean['key'];
					$n    = 2;
					while ( in_array( $clean['key'], $keys, true ) ) {
						$clean['key'] = substr( $base, 0, 26 ) . '_' . $n;
						++$n;
					}
					$ours[] = $clean;
					$same   = $clean;
				}
				if ( '' !== $from ) {
					$answers[ $from ] = $same;
				}
			}
			update_option( ACFW_Fields::OPTION, $ours );
			return $answers;
		}

		/**
		 * Copy the next batch of customers' pictures and answers.
		 *
		 * @param int $limit Customers per batch.
		 * @return array done, processed, total, copied.
		 */
		public static function customers_batch( $limit = 100 ) {
			$job = self::job();
			if ( ! $job ) {
				return array(
					'done'      => true,
					'processed' => 0,
					'total'     => 0,
					'copied'    => 0,
				);
			}
			$metas = array_keys( (array) $job['answers'] );
			if ( ! empty( $job['avatar']['meta'] ) ) {
				$metas[] = (string) $job['avatar']['meta'];
			}

			$query = new WP_User_Query(
				array(
					'fields'      => 'ID',
					'number'      => $limit,
					'offset'      => (int) $job['offset'],
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'count_total' => true,
					'meta_query'  => self::meta_exists( $metas ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A shop manager's one-off import, in batches.
				)
			);
			$ids   = array_map( 'intval', (array) $query->get_results() );
			$total = (int) $query->get_total();
			foreach ( $ids as $uid ) {
				if ( self::copy_customer( $uid, $job ) ) {
					++$job['copied'];
				}
			}
			$job['offset'] += count( $ids );

			$done = count( $ids ) < $limit || $job['offset'] >= $total;
			if ( $done ) {
				delete_option( self::JOB );
			} else {
				update_option( self::JOB, $job, false );
			}
			return array(
				'done'      => $done,
				'processed' => min( $job['offset'], $total ),
				'total'     => $total,
				'copied'    => (int) $job['copied'],
			);
		}

		/**
		 * Copy one customer's picture and answers where ours are empty.
		 *
		 * @param int   $uid User ID.
		 * @param array $job Job.
		 * @return bool Whether anything was copied.
		 */
		protected static function copy_customer( $uid, $job ) {
			$written = array();
			$avatar  = (array) ( $job['avatar'] ?? array() );
			$has_own = get_user_meta( $uid, ACFW_Avatar::META, true ) || get_user_meta( $uid, ACFW_Avatar::REF, true ) || get_user_meta( $uid, ACFW_Avatar::SRC, true );
			if ( ! empty( $avatar['meta'] ) && ! $has_own ) {
				list( $ref, $src ) = self::avatar_source( get_user_meta( $uid, (string) $avatar['meta'], true ), (string) ( $avatar['kind'] ?? 'id' ) );
				if ( $ref ) {
					update_user_meta( $uid, ACFW_Avatar::REF, $ref );
					$written[] = ACFW_Avatar::REF;
				} elseif ( '' !== $src ) {
					update_user_meta( $uid, ACFW_Avatar::SRC, $src );
					$written[] = ACFW_Avatar::SRC;
				}
			}

			foreach ( (array) $job['answers'] as $from => $field ) {
				$meta = ACFW_Fields::META . $field['key'];
				if ( '' !== (string) get_user_meta( $uid, $meta, true ) ) {
					continue;
				}
				$value = acfw_field_sanitize_value( $field, get_user_meta( $uid, (string) $from, true ) );
				if ( '' !== $value ) {
					update_user_meta( $uid, $meta, $value );
					$written[] = $meta;
				}
			}

			if ( $written ) {
				$mark = get_user_meta( $uid, self::MARK, true );
				update_user_meta( $uid, self::MARK, array_values( array_unique( array_merge( is_array( $mark ) ? $mark : array(), $written ) ) ) );
			}
			return (bool) $written;
		}

		/**
		 * Where a customer's picture is: a Media Library ID, or else a URL.
		 *
		 * @param mixed  $value Stored value.
		 * @param string $kind  id | url | sizes ( size => URL, with `full` ).
		 * @return array array( attachment ID, URL ).
		 */
		protected static function avatar_source( $value, $kind ) {
			if ( 'id' === $kind ) {
				$id = absint( $value );
				return array( $id && wp_attachment_is_image( $id ) ? $id : 0, '' );
			}
			if ( 'sizes' === $kind ) {
				$value = is_array( $value ) ? ( $value['full'] ?? end( $value ) ) : $value;
			}
			$url = trim( (string) $value );
			if ( '' === $url ) {
				return array( 0, '' );
			}
			if ( ! preg_match( '#^(https?:)?//#i', $url ) ) {
				// Older saves kept a path inside the uploads folder.
				$uploads = wp_get_upload_dir();
				$url     = trailingslashit( $uploads['baseurl'] ) . ltrim( $url, '/' );
			}
			$id = attachment_url_to_postid( $url );
			return array( $id && wp_attachment_is_image( $id ) ? $id : 0, esc_url_raw( $url ) );
		}

		/**
		 * A meta query matching users who have any of these keys.
		 *
		 * @param string[] $metas Meta keys.
		 * @return array
		 */
		protected static function meta_exists( $metas ) {
			$query = array( 'relation' => 'OR' );
			foreach ( $metas as $meta ) {
				$query[] = array(
					'key'     => (string) $meta,
					'compare' => 'EXISTS',
				);
			}
			return $query;
		}

		/**
		 * Put back our set-up from before the first import.
		 *
		 * @return true|WP_Error
		 */
		public static function undo() {
			$backup = self::backup();
			if ( ! $backup ) {
				return new WP_Error( 'acfw_migrate_undo', __( 'There is no import to undo.', 'my-account-dashboard-builder' ) );
			}

			require_once ACFW_DIR . 'includes/admin/class-acfw-import-export.php';
			foreach ( acfw_list_owned_option_names() as $name ) {
				if ( ! in_array( $name, ACFW_Import_Export::SKIP, true ) ) {
					delete_option( $name );
				}
			}
			foreach ( (array) $backup['options'] as $name => $value ) {
				if ( acfw_is_owned_option( (string) $name ) ) {
					update_option( $name, $value );
				}
			}
			foreach ( (array) $backup['wc'] as $name => $value ) {
				if ( null === $value ) {
					delete_option( $name );
				} else {
					update_option( $name, $value );
				}
			}

			$users = get_users(
				array(
					'meta_key' => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A shop manager's one-off undo.
					'fields'   => 'ID',
					'number'   => -1,
				)
			);
			foreach ( $users as $uid ) {
				foreach ( (array) get_user_meta( (int) $uid, self::MARK, true ) as $meta ) {
					if ( 0 === strpos( (string) $meta, 'acfw_' ) ) {
						delete_user_meta( (int) $uid, (string) $meta );
					}
				}
				delete_user_meta( (int) $uid, self::MARK );
			}

			delete_option( self::JOB );
			delete_option( self::DONE );
			delete_option( self::BACKUP );
			update_option( 'acfw_flush_rewrite_rules', 1 );
			ACFW()->items->build( true );
			return true;
		}

		/**
		 * Register the stand-ins for shortcodes of imported plugins that are gone.
		 */
		public function aliases() {
			$done = get_option( self::DONE );
			if ( ! is_array( $done ) ) {
				return;
			}
			foreach ( $done as $record ) {
				foreach ( (array) ( $record['aliases'] ?? array() ) as $tag ) {
					if ( isset( self::ALIASES[ $tag ] ) && ! shortcode_exists( $tag ) ) {
						add_shortcode( $tag, array( $this, self::ALIASES[ $tag ] ) );
					}
				}
			}
		}

		/**
		 * [sysbasics_dashboard_menu]: the account menu.
		 *
		 * @return string
		 */
		public function alias_menu() {
			return function_exists( 'acfw_account_menu_render' ) ? (string) acfw_account_menu_render() : '';
		}

		/**
		 * [sysbasics_user_avatar size=""]: the customer's picture.
		 *
		 * @param array|string $atts Attributes.
		 * @return string
		 */
		public function alias_avatar( $atts ) {
			if ( ! is_user_logged_in() ) {
				return '';
			}
			$atts = shortcode_atts( array( 'size' => 150 ), $atts );
			return (string) get_avatar( get_current_user_id(), max( 16, absint( $atts['size'] ) ) );
		}

		/**
		 * [macfw_account_greeting format="" tag="" class=""]: a greeting with smart tags.
		 *
		 * @param array|string $atts Attributes.
		 * @return string
		 */
		public function alias_greeting( $atts ) {
			if ( ! is_user_logged_in() ) {
				return '';
			}
			$atts = shortcode_atts(
				array(
					'format' => __( 'Hello, {first_name}!', 'my-account-dashboard-builder' ),
					'tag'    => 'p',
					'class'  => 'macfw-account-greeting',
				),
				$atts
			);
			$tag  = in_array( $atts['tag'], array( 'p', 'h1', 'h2', 'h3', 'h4', 'span', 'div' ), true ) ? $atts['tag'] : 'p';
			return sprintf( '<%1$s class="%2$s">%3$s</%1$s>', $tag, esc_attr( $atts['class'] ), wp_kses_post( acfw_apply_smart_tags( sanitize_text_field( $atts['format'] ) ) ) );
		}

		/**
		 * AJAX: copy the next batch of customers.
		 */
		public function ajax_customers() {
			check_ajax_referer( self::NONCE, 'nonce' );
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'my-account-dashboard-builder' ) ), 403 );
			}
			wp_send_json_success( self::customers_batch() );
		}
	}
}
