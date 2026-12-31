<?php
/**
 * Abstract base class for an admin settings tab.
 *
 * Holds the shared UI helper methods used by the concrete tab classes and
 * declares the render/handle contract implemented by each tab.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Admin_Tab' ) ) {

	/**
	 * Base class every admin tab extends.
	 */
	abstract class ACFW_Admin_Tab {

		const PAGE  = 'my-account-dashboard-builder';
		const NONCE = 'acfw_admin_action';

		/**
		 * Query args a handled action adds to the post-save redirect
		 * ( e.g. which item to reselect ). A false value removes the arg.
		 *
		 * @var array
		 */
		protected $redirect_args = array();

		/**
		 * Messages a handled action wants shown after the redirect.
		 *
		 * @var array[] Each: array{ type: success|warning|error, msg: string }.
		 */
		protected $notices = array();

		/**
		 * Render the tab's content.
		 */
		abstract public function render();

		/**
		 * Handle a POST action for this tab.
		 *
		 * Tabs override this to process their own actions. The default is a
		 * no-op so tabs without save handlers can be iterated safely.
		 *
		 * @param string     $action Sanitized action slug.
		 * @param ACFW_Items $items  Menu items manager.
		 */
		public function handle( $action, $items ) {}

		/**
		 * Redirect args collected while handling an action.
		 *
		 * @return array
		 */
		public function redirect_args() {
			return $this->redirect_args;
		}

		/**
		 * Notices collected while handling an action.
		 *
		 * @return array[]
		 */
		public function notices() {
			return $this->notices;
		}

		/**
		 * Queue a notice for the page shown after the redirect.
		 *
		 * @param string $msg  Message.
		 * @param string $type success | warning | error.
		 */
		protected function add_notice( $msg, $type = 'warning' ) {
			$this->notices[] = array(
				'type' => $type,
				'msg'  => (string) $msg,
			);
		}

		/**
		 * Render a range slider control with a px value bubble.
		 *
		 * @param string $name    Option / field name.
		 * @param int    $current Current value.
		 * @param int    $min     Minimum.
		 * @param int    $max     Maximum.
		 */
		protected function slider( $name, $current, $min = 0, $max = 24 ) {
			$current = '' === $current || null === $current ? $min : (int) $current;
			printf(
				'<input type="range" name="%1$s" min="%2$d" max="%3$d" step="1" value="%4$d" oninput="this.nextElementSibling.textContent=this.value+\'px\'" /><span class="acfw-range-val">%4$dpx</span>',
				esc_attr( $name ),
				(int) $min,
				(int) $max,
				(int) $current
			);
		}

		/**
		 * Info tooltip icon markup for a field label.
		 *
		 * @param string $text Tooltip text.
		 * @return string
		 */
		protected function tip( $text ) {
			return ' <span class="acfw-tip dashicons dashicons-info-outline" title="' . esc_attr( $text ) . '"></span>';
		}

		/**
		 * Render a media uploader box ( dropzone-style: click / drag to pick from
		 * the media library, or paste a URL ) with live preview.
		 *
		 * @param string $name  Field name storing the image URL.
		 * @param string $value Current URL.
		 */
		protected function uploader( $name, $value ) {
			$has = ! empty( $value );
			?>
			<div class="acfw-uploader">
				<div class="acfw-uploader-box <?php echo $has ? 'has-image' : ''; ?>">
					<div class="acfw-uploader-empty">
						<span class="dashicons dashicons-upload"></span>
						<p><?php esc_html_e( 'Drag & drop or', 'my-account-dashboard-builder' ); ?> <button type="button" class="acfw-uploader-browse acfw-media-btn"><?php esc_html_e( 'upload a file', 'my-account-dashboard-builder' ); ?></button></p>
					</div>
					<div class="acfw-uploader-preview">
						<img class="acfw-media-preview" src="<?php echo esc_url( $value ); ?>" alt="" <?php echo $has ? '' : 'hidden'; ?> />
						<button type="button" class="acfw-uploader-remove" title="<?php esc_attr_e( 'Remove', 'my-account-dashboard-builder' ); ?>">&times;</button>
					</div>
				</div>
				<div class="acfw-media-row">
					<input type="url" name="<?php echo esc_attr( $name ); ?>" class="acfw-media-input" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php esc_attr_e( 'Paste image URL', 'my-account-dashboard-builder' ); ?>" />
					<button type="button" class="button acfw-media-btn"><span class="dashicons dashicons-admin-media"></span> <?php esc_html_e( 'Media library', 'my-account-dashboard-builder' ); ?></button>
				</div>
			</div>
			<?php
		}

		/**
		 * Round swatch color control with popover picker + alpha + hex input.
		 * Vanilla port of the reference plugin's banner colour control.
		 *
		 * @param string $name  Field name.
		 * @param string $value Current colour ( hex or rgba ).
		 * @param string $label Swatch caption.
		 */
		protected function color_control( $name, $value, $label = '' ) {
			$value = trim( (string) $value );
			?>
			<span class="acfw-swatch">
				<span class="acfw-bcp-root">
					<button type="button" class="acfw-bcp-control" aria-label="<?php echo esc_attr( $label ? $label : __( 'Select colour', 'my-account-dashboard-builder' ) ); ?>">
						<span class="acfw-bcp-swatch" style="--acfw-bcp-color: <?php echo esc_attr( $value ? $value : 'transparent' ); ?>;"></span>
					</button>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" class="acfw-bcp-input" value="<?php echo esc_attr( $value ); ?>" />
				</span>
				<?php if ( $label ) : ?>
					<span class="acfw-swatch-label"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			</span>
			<?php
		}

		/**
		 * Render a segmented buttonset control (styled radio group).
		 *
		 * @param string $name    Option / field name.
		 * @param string $current Current value.
		 * @param array  $choices  value => label pairs.
		 * @param string $fallback Value used when nothing is stored.
		 */
		protected function buttonset( $name, $current, $choices, $fallback = '', $icons = array() ) {
			$current = ( '' === $current || null === $current ) ? $fallback : $current;
			echo '<div class="acfw-radio-group" role="radiogroup">';
			foreach ( $choices as $value => $label ) {
				$active = (string) $current === (string) $value;
				$icon   = isset( $icons[ $value ] ) ? acfw_ui_icon( $icons[ $value ] ) : '';

				if ( $icon ) {
					printf(
						'<label class="acfw-radio-box acfw-radio-icon acfw-radio-%6$s%1$s"><input type="radio" name="%2$s" value="%3$s" %4$s />%7$s<span class="acfw-radio-text">%5$s</span></label>',
						$active ? ' is-active' : '',
						esc_attr( $name ),
						esc_attr( $value ),
						checked( $current, $value, false ),
						esc_html( $label ),
						esc_attr( $value ),
						wp_kses( $icon, acfw_svg_kses() )
					);
					continue;
				}

				printf(
					'<label class="acfw-radio-box%1$s"><input type="radio" name="%2$s" value="%3$s" %4$s /><span class="acfw-radio-dot"></span><span class="acfw-radio-text">%5$s</span></label>',
					$active ? ' is-active' : '',
					esc_attr( $name ),
					esc_attr( $value ),
					checked( $current, $value, false ),
					esc_html( $label )
				);
			}
			echo '</div>';
		}

		/**
		 * Whether the picked roles are the only ones that see it, or the ones that do not.
		 *
		 * @param string $name       Field name.
		 * @param string $visibility Saved mode: all | roles | except.
		 * @param string $uid        Unique id prefix.
		 */
		protected function roles_mode_select( $name, $visibility, $uid ) {
			?>
			<select id="<?php echo esc_attr( $uid . '-roles-mode' ); ?>" name="<?php echo esc_attr( $name ); ?>" class="acfw-roles-mode acfw-rule-input" aria-label="<?php esc_attr_e( 'How the roles apply', 'my-account-dashboard-builder' ); ?>">
				<option value="only" <?php selected( 'except' !== $visibility ); ?>><?php esc_html_e( 'Only these roles', 'my-account-dashboard-builder' ); ?></option>
				<option value="except" <?php selected( 'except', $visibility ); ?>><?php esc_html_e( 'Everyone except these roles', 'my-account-dashboard-builder' ); ?></option>
			</select>
			<?php
		}

		/**
		 * The "Only these customers" rule: a customer search ( WooCommerce's own
		 * customer search ). Shared by menu items and banners.
		 *
		 * @param string $name   Field name ( "[]" is added ).
		 * @param array  $values Saved rules.
		 * @param string $uid    Unique id prefix.
		 */
		protected function customer_rule_field( $name, $values, $uid ) {
			?>
			<div class="acfw-field">
				<label for="<?php echo esc_attr( $uid . '-customers' ); ?>"><?php esc_html_e( 'Only these customers', 'my-account-dashboard-builder' ); ?></label>
				<select id="<?php echo esc_attr( $uid . '-customers' ); ?>" name="<?php echo esc_attr( $name ); ?>[]" class="acfw-customer-select acfw-rule-input" multiple data-placeholder="<?php esc_attr_e( 'Search by name or email…', 'my-account-dashboard-builder' ); ?>">
					<?php foreach ( acfw_rule_user_ids( $values ) as $acfw_user_id ) : ?>
						<?php $acfw_customer = get_userdata( $acfw_user_id ); ?>
						<option value="<?php echo esc_attr( $acfw_user_id ); ?>" selected><?php echo esc_html( $acfw_customer ? sprintf( '%1$s (#%2$d – %3$s)', $acfw_customer->display_name, $acfw_user_id, $acfw_customer->user_email ) : '#' . $acfw_user_id ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="acfw-hint"><?php esc_html_e( 'Leave empty for every customer. Customer numbers differ between sites, so check this after importing a configuration.', 'my-account-dashboard-builder' ); ?></p>
			</div>
			<?php
		}

		/**
		 * The "Bought any of" rule: a product search ( select2, WooCommerce's own
		 * product search ). Shared by menu items and banners.
		 *
		 * @param string $name   Field name ( "[]" is added ).
		 * @param array  $values Saved rules.
		 * @param string $uid    Unique id prefix.
		 */
		protected function product_rule_field( $name, $values, $uid ) {
			?>
			<div class="acfw-field">
				<label for="<?php echo esc_attr( $uid . '-products' ); ?>"><?php esc_html_e( 'Bought any of', 'my-account-dashboard-builder' ); ?></label>
				<select id="<?php echo esc_attr( $uid . '-products' ); ?>" name="<?php echo esc_attr( $name ); ?>[]" class="acfw-product-select acfw-rule-input" multiple data-placeholder="<?php esc_attr_e( 'Search for a product…', 'my-account-dashboard-builder' ); ?>">
					<?php foreach ( acfw_rule_product_ids( $values ) as $acfw_product_id ) : ?>
						<?php $acfw_product = function_exists( 'wc_get_product' ) ? wc_get_product( $acfw_product_id ) : null; ?>
						<option value="<?php echo esc_attr( $acfw_product_id ); ?>" selected><?php echo esc_html( $acfw_product ? wp_strip_all_tags( $acfw_product->get_formatted_name() ) : '#' . $acfw_product_id ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php
		}

		/**
		 * The order-based rules: at least / at most N orders, a minimum spent,
		 * and "last order more than N days ago". Shared by menu items and banners.
		 *
		 * @param string $pattern sprintf pattern for a field name, e.g. "items[orders][%s]".
		 * @param array  $values  Saved rules.
		 * @param string $uid     Unique id prefix.
		 */
		protected function order_rule_fields( $pattern, $values, $uid ) {
			$field  = function ( $key ) use ( $pattern ) {
				return sprintf( $pattern, $key );
			};
			$max    = acfw_rule_max_orders( $values );
			$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '';
			?>
			<div class="acfw-field">
				<span class="acfw-field-label"><?php esc_html_e( 'Order history', 'my-account-dashboard-builder' ); ?></span>
				<span class="acfw-inline-fields">
					<label class="acfw-inline-field">
						<span><?php esc_html_e( 'At least', 'my-account-dashboard-builder' ); ?></span>
						<input type="number" class="acfw-rule-input acfw-input-short" name="<?php echo esc_attr( $field( 'vis_min_orders' ) ); ?>" min="0" step="1" value="<?php echo esc_attr( ! empty( $values['vis_min_orders'] ) ? absint( $values['vis_min_orders'] ) : '' ); ?>" placeholder="0" />
						<span><?php esc_html_e( 'orders', 'my-account-dashboard-builder' ); ?></span>
					</label>
					<label class="acfw-inline-field">
						<span><?php esc_html_e( 'at most', 'my-account-dashboard-builder' ); ?></span>
						<input type="number" class="acfw-rule-input acfw-input-short" name="<?php echo esc_attr( $field( 'vis_max_orders' ) ); ?>" min="0" step="1" value="<?php echo esc_attr( null === $max ? '' : $max ); ?>" placeholder="–" />
						<span><?php esc_html_e( 'orders', 'my-account-dashboard-builder' ); ?></span>
					</label>
					<label class="acfw-inline-field">
						<span><?php esc_html_e( 'and', 'my-account-dashboard-builder' ); ?></span>
						<span class="acfw-money-row">
							<span class="acfw-money-symbol"><?php echo esc_html( $symbol ); ?></span>
							<input type="number" class="acfw-rule-input acfw-input-short" name="<?php echo esc_attr( $field( 'vis_min_spent' ) ); ?>" min="0" step="0.01" value="<?php echo esc_attr( ! empty( $values['vis_min_spent'] ) ? (float) $values['vis_min_spent'] : '' ); ?>" placeholder="0" />
						</span>
						<span><?php esc_html_e( 'spent', 'my-account-dashboard-builder' ); ?></span>
					</label>
				</span>
				<p class="acfw-hint"><?php esc_html_e( 'Leave a box empty to skip that rule. “At most 0” means customers who have not ordered yet.', 'my-account-dashboard-builder' ); ?></p>
			</div>

			<div class="acfw-field">
				<label for="<?php echo esc_attr( $uid . '-idle' ); ?>"><?php esc_html_e( 'Last order', 'my-account-dashboard-builder' ); ?></label>
				<span class="acfw-inline-fields">
					<span class="acfw-inline-field">
						<span><?php esc_html_e( 'More than', 'my-account-dashboard-builder' ); ?></span>
						<input type="number" id="<?php echo esc_attr( $uid . '-idle' ); ?>" class="acfw-rule-input acfw-input-short" name="<?php echo esc_attr( $field( 'vis_inactive_days' ) ); ?>" min="1" step="1" value="<?php echo esc_attr( ! empty( $values['vis_inactive_days'] ) ? absint( $values['vis_inactive_days'] ) : '' ); ?>" placeholder="–" />
						<span><?php esc_html_e( 'days ago', 'my-account-dashboard-builder' ); ?></span>
					</span>
				</span>
				<p class="acfw-hint"><?php esc_html_e( 'Reach customers who have not ordered for a while, e.g. with a “We miss you” offer. Customers with no orders are left out.', 'my-account-dashboard-builder' ); ?></p>
			</div>
			<?php
		}

		/**
		 * An info icon after a control's label, with a tooltip on hover ( and while
		 * the control has keyboard focus ). The tooltip is also the control's
		 * description: point its aria-describedby at "{$id}-tip".
		 *
		 * @param string $text Tooltip text.
		 * @param string $id   The control's id.
		 * @return string Markup, or '' when there is no text.
		 */
		protected function help( $text, $id ) {
			if ( '' === (string) $text ) {
				return '';
			}
			// Hidden from assistive tech here ( it would join the label ); it is read as the description instead.
			return sprintf(
				'<span class="acfw-help" aria-hidden="true"><span class="dashicons dashicons-info-outline"></span><span class="acfw-help-tip" role="tooltip" id="%1$s">%2$s</span></span>',
				esc_attr( $id . '-tip' ),
				esc_html( $text )
			);
		}

		/**
		 * The tab strip over a settings pane ( General / Content / … ): a WAI-ARIA
		 * tablist drawn as one segmented track. The first tab starts open;
		 * admin.js switches them. Menu items and banners share it.
		 *
		 * @param string $uid      Unique prefix for the tab and panel ids.
		 * @param array  $sections Section key => array( label, dashicon name ).
		 * @param string $label    Accessible name of the tab list.
		 * @param array  $counts   Section key => a number shown in a pill ( hidden at 0 ).
		 */
		protected function section_tabs( $uid, $sections, $label, $counts = array() ) {
			$first = (string) key( $sections );
			?>
			<div class="acfw-section-tabs" role="tablist" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php foreach ( $sections as $section => $meta ) : ?>
					<?php $is_first = $first === (string) $section; ?>
					<button type="button" class="acfw-section-tab<?php echo $is_first ? ' is-active' : ''; ?>" role="tab" id="<?php echo esc_attr( $uid . '-tab-' . $section ); ?>" aria-controls="<?php echo esc_attr( $uid . '-' . $section ); ?>" aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>" tabindex="<?php echo $is_first ? '0' : '-1'; ?>" data-section="<?php echo esc_attr( $section ); ?>">
						<span class="acfw-section-tab-icon dashicons dashicons-<?php echo esc_attr( $meta[1] ); ?>" aria-hidden="true"></span>
						<span class="acfw-section-tab-label"><?php echo esc_html( $meta[0] ); ?></span>
						<?php if ( array_key_exists( $section, $counts ) ) : ?>
							<span class="acfw-section-count"<?php echo $counts[ $section ] ? '' : ' hidden'; ?>><?php echo esc_html( $counts[ $section ] ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
		}

		/**
		 * Build the icon markup for an item (uploaded image or dashicon).
		 *
		 * @param array  $item          Item options.
		 * @param string $wrapper_class Wrapper class.
		 * @return string
		 */
		protected function icon_markup( $item, $wrapper_class ) {
			$icon_url = $item['icon_url'] ?? '';
			$upload   = 'upload' === ( $item['icon_source'] ?? 'choose' );
			$icon     = ( ! $upload && ! empty( $item['icon'] ) ) ? $item['icon'] : '';
			if ( empty( $icon_url ) && '' === $icon ) {
				$type = $item['type'] ?? 'endpoint';
				$icon = acfw_default_type_icon( $type );
			}
			return acfw_icon_markup( $icon, $icon_url, $wrapper_class );
		}

		/**
		 * Icons offered in the icon picker ( class => label ).
		 *
		 * @return array
		 */
		protected function icon_choices() {
			return acfw_icon_choices();
		}

		/**
		 * Render an icon picker.
		 *
		 * Only the current icon is printed as an option: the full library is
		 * sent once for the whole page ( window.acfwIconChoices ) and searched
		 * by select2, instead of repeating a thousand options in every picker.
		 *
		 * @param string $name    Field name.
		 * @param string $current Current icon class.
		 * @param string $id      Optional element id.
		 */
		protected function icon_picker( $name, $current, $id = '' ) {
			$current = (string) $current;
			?>
			<select name="<?php echo esc_attr( $name ); ?>" class="acfw-icon-select"<?php echo $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?> data-placeholder="<?php esc_attr_e( 'Search the icon library…', 'my-account-dashboard-builder' ); ?>">
				<option value=""><?php esc_html_e( '— Select an icon —', 'my-account-dashboard-builder' ); ?></option>
				<?php if ( '' !== $current ) : ?>
					<option value="<?php echo esc_attr( $current ); ?>" selected><?php echo esc_html( acfw_icon_label( $current ) ); ?></option>
				<?php endif; ?>
			</select>
			<?php
		}
	}
}
