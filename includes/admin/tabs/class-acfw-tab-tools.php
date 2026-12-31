<?php
/**
 * Import / Export tab.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Tab_Tools' ) ) {

	/**
	 * Renders the Import / Export tab and handles its actions.
	 */
	class ACFW_Tab_Tools extends ACFW_Admin_Tab {

		/**
		 * Transient prefix ( + user ID ) for the last import's report.
		 *
		 * @var string
		 */
		const REPORT = 'acfw_migrate_report_';

		/**
		 * Handle POST actions for the tools tab.
		 *
		 * @param string     $action Sanitized action slug.
		 * @param ACFW_Items $items  Menu items manager.
		 */
		public function handle( $action, $items ) {
			// Nonce is verified in ACFW_Admin::handle_actions() before dispatch.
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			switch ( $action ) {

				case 'export':
					$json = ACFW_Import_Export::export_json();
					nocache_headers();
					header( 'Content-Type: application/json; charset=utf-8' );
					header( 'Content-Disposition: attachment; filename=my-account-dashboard-builder-' . gmdate( 'Y-m-d' ) . '.json' );
					header( 'Content-Length: ' . strlen( $json ) );
					echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
					exit;

				case 'import':
					$json = '';
					// Not unslashed on purpose: a PHP upload path on Windows contains
					// backslashes that wp_unslash() would strip, breaking the read.
					$tmp = isset( $_FILES['acfw_import_file']['tmp_name'] )
						? sanitize_text_field( $_FILES['acfw_import_file']['tmp_name'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash
						: '';

					if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
						$json = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					} elseif ( ! empty( $_POST['acfw_import_json'] ) ) {
						$json = wp_unslash( $_POST['acfw_import_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated as JSON in importer.
					}
					$result = ACFW_Import_Export::import( (string) $json );
					if ( is_wp_error( $result ) ) {
						$this->add_notice( $result->get_error_message(), 'error' );
					} else {
						$this->add_notice( __( 'Configuration imported.', 'my-account-dashboard-builder' ), 'success' );
					}
					// The notice says what happened; a generic "Changes saved." next to an error would contradict it.
					$this->redirect_args['updated'] = false;
					break;

				case 'migrate_run':
					$source = isset( $_POST['acfw_migrate_source'] ) ? sanitize_key( wp_unslash( $_POST['acfw_migrate_source'] ) ) : '';
					$parts  = isset( $_POST['acfw_migrate_parts'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['acfw_migrate_parts'] ) ) : array();
					$result = ACFW_Migrate::apply( $source, $parts );
					if ( is_wp_error( $result ) ) {
						$this->add_notice( $result->get_error_message(), 'error' );
						$this->redirect_args['migrate'] = $source;
					} else {
						set_transient( self::REPORT . get_current_user_id(), $result, HOUR_IN_SECONDS );
						/* translators: %s: plugin name. */
						$this->add_notice( sprintf( __( 'Imported from %s.', 'my-account-dashboard-builder' ), $result['source'] ), 'success' );
					}
					$this->redirect_args['updated'] = false;
					break;

				case 'migrate_undo':
					$result = ACFW_Migrate::undo();
					if ( is_wp_error( $result ) ) {
						$this->add_notice( $result->get_error_message(), 'error' );
					} else {
						delete_transient( self::REPORT . get_current_user_id() );
						$this->add_notice( __( 'Import undone: your earlier set-up is back.', 'my-account-dashboard-builder' ), 'success' );
					}
					$this->redirect_args['updated'] = false;
					break;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}

		/**
		 * Render the Import / Export tab.
		 */
		public function render() {
			$this->render_migrate();
			?>
			<div class="acfw-card">
				<h2 class="acfw-section-title"><?php esc_html_e( 'Export', 'my-account-dashboard-builder' ); ?></h2>
				<p class="acfw-hint"><?php esc_html_e( 'Download all endpoints, design settings and banners as a JSON file.', 'my-account-dashboard-builder' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( self::NONCE ); ?>
					<input type="hidden" name="acfw_action" value="export" />
					<div class="acfw-form-footer" style="justify-content:flex-start;border-top:0;padding-top:0;margin-top:8px;">
						<button type="submit" class="button button-primary">
							<span class="dashicons dashicons-download" style="vertical-align:text-bottom;"></span>
							<?php esc_html_e( 'Export configuration', 'my-account-dashboard-builder' ); ?>
						</button>
					</div>
				</form>
			</div>

			<div class="acfw-card">
				<h2 class="acfw-section-title"><?php esc_html_e( 'Import', 'my-account-dashboard-builder' ); ?></h2>
				<p class="acfw-hint"><?php esc_html_e( 'Upload a JSON file, or paste its contents. This overwrites your current configuration.', 'my-account-dashboard-builder' ); ?></p>
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( self::NONCE ); ?>
					<input type="hidden" name="acfw_action" value="import" />
					<div class="acfw-field">
						<label><?php esc_html_e( 'JSON file', 'my-account-dashboard-builder' ); ?></label>
						<input type="file" name="acfw_import_file" accept="application/json,.json" />
					</div>
					<div class="acfw-field">
						<label><?php esc_html_e( 'Or paste JSON', 'my-account-dashboard-builder' ); ?></label>
						<textarea name="acfw_import_json" rows="6" placeholder="{ &quot;plugin&quot;: &quot;my-account-dashboard-builder&quot;, … }"></textarea>
					</div>
					<div class="acfw-form-footer">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Import configuration', 'my-account-dashboard-builder' ); ?></button>
					</div>
				</form>
			</div>
			<?php
		}

		/**
		 * Switch from another plugin: what was found, the last import, and a preview.
		 */
		protected function render_migrate() {
			$found  = ACFW_Migrate::found();
			$backup = ACFW_Migrate::backup();
			$job    = ACFW_Migrate::job();
			$report = get_transient( self::REPORT . get_current_user_id() );
			$pick   = isset( $_GET['migrate'] ) ? sanitize_key( wp_unslash( $_GET['migrate'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which preview to show.
			$base   = admin_url( 'admin.php?page=' . self::PAGE . '&tab=general&section=tools' );
			?>
			<div class="acfw-card acfw-migrate" id="acfw-migrate">
				<h2 class="acfw-section-title"><?php esc_html_e( 'Switch from another plugin', 'my-account-dashboard-builder' ); ?></h2>
				<p class="acfw-hint"><?php esc_html_e( 'Bring over the menu, design, settings and customers’ profile pictures another My Account plugin set up. Its own data is only read, never changed, so you can switch back.', 'my-account-dashboard-builder' ); ?></p>

				<?php
				if ( is_array( $report ) ) {
					$this->render_migrate_report( $report );
				}
				if ( $job ) {
					$this->render_migrate_progress();
				}
				if ( $backup ) :
					?>
					<div class="acfw-migrate-box">
						<p>
							<?php
							/* translators: %s: date and time. */
							echo esc_html( sprintf( __( 'Last import: %s.', 'my-account-dashboard-builder' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $backup['time'] ) ) );
							echo ' ';
							esc_html_e( 'Undo puts back the menu, design and settings you had before the first import, and takes away the pictures and answers it copied to customers. Changes made since then are lost.', 'my-account-dashboard-builder' );
							?>
						</p>
						<form method="post">
							<?php wp_nonce_field( self::NONCE ); ?>
							<input type="hidden" name="acfw_action" value="migrate_undo" />
							<button type="submit" class="button" data-acfw-confirm="<?php esc_attr_e( 'Put back your set-up from before the import?', 'my-account-dashboard-builder' ); ?>"><?php esc_html_e( 'Undo import', 'my-account-dashboard-builder' ); ?></button>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( $found ) : ?>
					<ul class="acfw-migrate-sources">
						<?php foreach ( $found as $id => $source ) : ?>
							<li class="<?php echo $pick === $id ? 'is-current' : ''; ?>">
								<span class="acfw-migrate-source-name"><?php echo esc_html( $source->label() ); ?></span>
								<span class="acfw-node-badge"><?php echo $source->active() ? esc_html__( 'Active', 'my-account-dashboard-builder' ) : esc_html__( 'Switched off', 'my-account-dashboard-builder' ); ?></span>
								<a class="button" href="<?php echo esc_url( add_query_arg( 'migrate', $id, $base ) . '#acfw-migrate' ); ?>"><?php esc_html_e( 'See what comes over', 'my-account-dashboard-builder' ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: plugin names, comma separated. */
								__( 'No set-up from a plugin we can read was found. We read: %s.', 'my-account-dashboard-builder' ),
								implode(
									', ',
									array_map(
										static function ( $source ) {
											return $source->label();
										},
										ACFW_Migrate::sources()
									)
								)
							)
						);
						?>
					</p>
				<?php endif; ?>

				<?php
				if ( isset( $found[ $pick ] ) ) {
					$this->render_migrate_preview( $found[ $pick ] );
				}
				?>
			</div>
			<?php
		}

		/**
		 * What one plugin's set-up becomes, with the form to import it.
		 *
		 * @param ACFW_Migrate_Source $source Reader.
		 */
		protected function render_migrate_preview( $source ) {
			$plan     = $source->plan();
			$design   = ACFW_Design::sanitize_values( $plan['design'] );
			$avatars  = empty( $plan['avatar']['meta'] ) ? 0 : ACFW_Migrate::count_customers( array( $plan['avatar']['meta'] ) );
			$answers  = $plan['fields'] ? ACFW_Migrate::count_customers( wp_list_pluck( $plan['fields'], 'from_meta' ) ) : 0;
			$settings = $this->migrate_settings_lines( $plan );
			$parts    = array_filter(
				array(
					'menu'      => $plan['items'] || $plan['wc_slugs'] ? __( 'Menu', 'my-account-dashboard-builder' ) : '',
					'design'    => $design ? __( 'Design', 'my-account-dashboard-builder' ) : '',
					'settings'  => $settings ? __( 'Settings', 'my-account-dashboard-builder' ) : '',
					'fields'    => $plan['fields'] ? __( 'Customer fields', 'my-account-dashboard-builder' ) : '',
					'customers' => $avatars || $answers ? __( 'Customers’ pictures and answers', 'my-account-dashboard-builder' ) : '',
				)
			);
			?>
			<div class="acfw-migrate-preview">
				<h3>
					<?php
					/* translators: %s: plugin name. */
					echo esc_html( sprintf( __( 'What comes over from %s', 'my-account-dashboard-builder' ), $source->label() ) );
					?>
				</h3>
				<?php if ( $source->active() ) : ?>
					<p class="acfw-hint"><?php esc_html_e( 'It is still active. Switch it off after the import: two menu builders change the same menu.', 'my-account-dashboard-builder' ); ?></p>
				<?php endif; ?>

				<?php if ( $plan['items'] ) : ?>
					<h4><?php esc_html_e( 'Menu', 'my-account-dashboard-builder' ); ?></h4>
					<?php $this->render_migrate_items( $plan['items'] ); ?>
					<?php if ( 'hide' === $plan['unlisted'] ) : ?>
						<p class="acfw-hint"><?php esc_html_e( 'Account pages their menu left out come over switched off.', 'my-account-dashboard-builder' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<?php foreach ( (array) $plan['wc_slugs'] as $option => $slug ) : ?>
					<p class="acfw-hint">
						<?php
						/* translators: 1: old page address part, 2: new one. */
						echo esc_html( sprintf( __( 'Page address “%1$s” becomes “%2$s”, as it was there.', 'my-account-dashboard-builder' ), get_option( $option, '' ), $slug ) );
						?>
					</p>
				<?php endforeach; ?>

				<?php if ( $design ) : ?>
					<h4><?php esc_html_e( 'Design', 'my-account-dashboard-builder' ); ?></h4>
					<ul class="acfw-migrate-list">
						<?php foreach ( $this->migrate_design_lines( $design ) as $line ) : ?>
							<li><?php echo wp_kses_post( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( $settings ) : ?>
					<h4><?php esc_html_e( 'Settings', 'my-account-dashboard-builder' ); ?></h4>
					<ul class="acfw-migrate-list">
						<?php foreach ( $settings as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( $plan['fields'] ) : ?>
					<h4><?php esc_html_e( 'Customer fields', 'my-account-dashboard-builder' ); ?></h4>
					<ul class="acfw-migrate-list">
						<?php foreach ( $plan['fields'] as $field ) : ?>
							<li><?php echo esc_html( $field['label'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( $avatars || $answers ) : ?>
					<h4><?php esc_html_e( 'Customers', 'my-account-dashboard-builder' ); ?></h4>
					<ul class="acfw-migrate-list">
						<?php if ( $avatars ) : ?>
							<?php /* translators: %s: number of customers. */ ?>
							<li><?php echo esc_html( sprintf( _n( 'Profile picture of %s customer', 'Profile pictures of %s customers', $avatars, 'my-account-dashboard-builder' ), number_format_i18n( $avatars ) ) ); ?></li>
						<?php endif; ?>
						<?php if ( $answers ) : ?>
							<?php /* translators: %s: number of customers. */ ?>
							<li><?php echo esc_html( sprintf( _n( 'Field answers of %s customer', 'Field answers of %s customers', $answers, 'my-account-dashboard-builder' ), number_format_i18n( $answers ) ) ); ?></li>
						<?php endif; ?>
					</ul>
					<p class="acfw-hint"><?php esc_html_e( 'A customer who already has a picture or an answer here keeps theirs.', 'my-account-dashboard-builder' ); ?></p>
				<?php endif; ?>

				<?php if ( $plan['notes'] ) : ?>
					<h4><?php esc_html_e( 'Does not come over', 'my-account-dashboard-builder' ); ?></h4>
					<ul class="acfw-migrate-list acfw-migrate-notes">
						<?php foreach ( $plan['notes'] as $note ) : ?>
							<li><?php echo esc_html( $note ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( $parts ) : ?>
					<form method="post" class="acfw-migrate-form">
						<?php wp_nonce_field( self::NONCE ); ?>
						<input type="hidden" name="acfw_action" value="migrate_run" />
						<input type="hidden" name="acfw_migrate_source" value="<?php echo esc_attr( $source->id() ); ?>" />
						<fieldset>
							<legend><?php esc_html_e( 'Bring over', 'my-account-dashboard-builder' ); ?></legend>
							<?php foreach ( $parts as $part => $label ) : ?>
								<label><input type="checkbox" name="acfw_migrate_parts[]" value="<?php echo esc_attr( $part ); ?>" checked="checked" /> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<p class="acfw-hint"><?php esc_html_e( 'The menu replaces yours, and design and settings overwrite the same options. Your set-up is saved first, so Undo can put it back.', 'my-account-dashboard-builder' ); ?></p>
						<button type="submit" class="button button-primary" data-acfw-confirm="<?php esc_attr_e( 'Import now? Your current set-up is saved first, so you can undo it.', 'my-account-dashboard-builder' ); ?>"><?php esc_html_e( 'Import', 'my-account-dashboard-builder' ); ?></button>
					</form>
				<?php else : ?>
					<p><?php esc_html_e( 'There is nothing from this plugin to bring over.', 'my-account-dashboard-builder' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * The planned menu as a list.
		 *
		 * @param array      $items    Plan items.
		 * @param array|null $defaults The store's pages ( key => label ), looked up when null.
		 */
		protected function render_migrate_items( $items, $defaults = null ) {
			$defaults = is_array( $defaults ) ? $defaults : ACFW_Migrate::menu_defaults();
			$roles    = wp_roles()->get_names();
			$types    = array(
				'group'     => __( 'Group', 'my-account-dashboard-builder' ),
				'link'      => __( 'Link', 'my-account-dashboard-builder' ),
				'heading'   => __( 'Heading', 'my-account-dashboard-builder' ),
				'separator' => __( 'Separator', 'my-account-dashboard-builder' ),
			);
			echo '<ul class="acfw-migrate-menu">';
			foreach ( $items as $key => $item ) {
				$type  = (string) ( $item['type'] ?? 'endpoint' );
				$label = trim( (string) ( $item['label'] ?? '' ) );
				$tags  = array();
				if ( '' === $label && 'endpoint' === $type && isset( $defaults[ $key ] ) ) {
					// Saved with the store's own label, as on import.
					$label = $defaults[ $key ];
				}
				if ( isset( $types[ $type ] ) ) {
					$tags[] = $types[ $type ];
				}
				if ( empty( $item['active'] ) ) {
					$tags[] = __( 'Switched off', 'my-account-dashboard-builder' );
				}
				if ( ! empty( $item['usr_roles'] ) ) {
					$names = array_map(
						static function ( $role ) use ( $roles ) {
							return isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role;
						},
						(array) $item['usr_roles']
					);
					/* translators: %s: role names. */
					$tags[] = sprintf( 'except' === ( $item['visibility'] ?? '' ) ? __( 'Not for: %s', 'my-account-dashboard-builder' ) : __( 'Only: %s', 'my-account-dashboard-builder' ), implode( ', ', $names ) );
				}
				if ( ! empty( $item['vis_users'] ) ) {
					$tags[] = __( 'Chosen customers', 'my-account-dashboard-builder' );
				}
				if ( '' !== trim( (string) ( $item['content'] ?? '' ) ) ) {
					$tags[] = __( 'Has content', 'my-account-dashboard-builder' );
				}
				echo '<li><span class="acfw-migrate-item">' . esc_html( '' !== $label ? $label : ( 'separator' === $type ? '———' : '—' ) ) . '</span>';
				foreach ( $tags as $tag ) {
					echo ' <span class="acfw-node-badge">' . esc_html( $tag ) . '</span>';
				}
				if ( ! empty( $item['children'] ) ) {
					$this->render_migrate_items( $item['children'], $defaults );
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		/**
		 * Planned design values as readable lines ( HTML, already escaped ).
		 *
		 * @param array $design Option => value.
		 * @return string[]
		 */
		protected function migrate_design_lines( $design ) {
			$fields = ACFW_Design::fields();
			$lines  = array();
			foreach ( $design as $key => $value ) {
				$field = $fields[ $key ];
				switch ( $field['type'] ) {
					case 'color':
						$shown = '<span class="acfw-migrate-swatch" style="background:' . esc_attr( $value ) . '"></span> ' . esc_html( $value );
						break;
					case 'choice':
						$shown = esc_html( $field['choices'][ $value ] ?? $value );
						break;
					case 'toggle':
						$shown = 'yes' === $value ? esc_html__( 'On', 'my-account-dashboard-builder' ) : esc_html__( 'Off', 'my-account-dashboard-builder' );
						break;
					case 'image':
						$shown = esc_html( wp_basename( (string) $value ) );
						break;
					default:
						$shown = esc_html( (string) $value );
				}
				$lines[] = esc_html( $field['label'] ) . ': ' . $shown;
			}
			return $lines;
		}

		/**
		 * Planned settings as readable lines.
		 *
		 * @param array $plan Plan.
		 * @return string[]
		 */
		protected function migrate_settings_lines( $plan ) {
			$lines = array();
			foreach ( (array) $plan['settings'] as $name => $value ) {
				switch ( $name ) {
					case 'acfw_default_endpoint':
						$flat  = acfw_flatten_items( $plan['items'] );
						$label = isset( $flat[ $value ]['label'] ) && '' !== $flat[ $value ]['label'] ? $flat[ $value ]['label'] : $value;
						/* translators: %s: page name. */
						$lines[] = sprintf( __( 'My Account opens on: %s', 'my-account-dashboard-builder' ), $label );
						break;
					case 'acfw_ajax_navigation':
						$lines[] = 'yes' === $value ? __( 'Pages open without a full reload: on', 'my-account-dashboard-builder' ) : __( 'Pages open without a full reload: off', 'my-account-dashboard-builder' );
						break;
					case 'acfw_dashboard_notice':
						$lines[] = __( 'Dashboard notice text', 'my-account-dashboard-builder' );
						break;
				}
			}
			return $lines;
		}

		/**
		 * What the last import did.
		 *
		 * @param array $report Report from ACFW_Migrate::apply().
		 */
		protected function render_migrate_report( $report ) {
			?>
			<div class="acfw-migrate-box is-done">
				<p>
					<strong>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Imported from %s.', 'my-account-dashboard-builder' ), $report['source'] ) );
						?>
					</strong>
					<?php
					/* translators: 1: menu items, 2: design options, 3: settings, 4: customer fields. */
					echo esc_html( sprintf( __( 'Menu items: %1$d. Design options: %2$d. Settings: %3$d. Customer fields: %4$d.', 'my-account-dashboard-builder' ), (int) $report['items'], (int) $report['design'], (int) $report['settings'], (int) $report['fields'] ) );
					?>
				</p>
				<?php if ( ! empty( $report['notes'] ) ) : ?>
					<p><?php esc_html_e( 'Not brought over:', 'my-account-dashboard-builder' ); ?></p>
					<ul class="acfw-migrate-list acfw-migrate-notes">
						<?php foreach ( (array) $report['notes'] as $note ) : ?>
							<li><?php echo esc_html( $note ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<p><?php esc_html_e( 'Next: open My Account with “View as a customer” to check it, then switch the other plugin off.', 'my-account-dashboard-builder' ); ?></p>
			</div>
			<?php
		}

		/**
		 * The bar that copies customers' pictures and answers in batches.
		 */
		protected function render_migrate_progress() {
			?>
			<div class="acfw-migrate-box acfw-migrate-progress"
				data-nonce="<?php echo esc_attr( wp_create_nonce( ACFW_Migrate::NONCE ) ); ?>"
				<?php /* translators: 1: customers checked so far, 2: customers in all. */ ?>
				data-running="<?php esc_attr_e( 'Customers checked: %1$s of %2$s…', 'my-account-dashboard-builder' ); ?>"
				<?php /* translators: %s: number of customers. */ ?>
				data-done="<?php esc_attr_e( 'Done. Customers given a picture or answers: %s.', 'my-account-dashboard-builder' ); ?>"
				data-failed="<?php esc_attr_e( 'The copy stopped. Reload this page to carry on.', 'my-account-dashboard-builder' ); ?>">
				<p class="acfw-migrate-progress-text" role="status"><?php esc_html_e( 'Copying customers’ profile pictures and answers…', 'my-account-dashboard-builder' ); ?></p>
				<progress max="100" value="0"></progress>
			</div>
			<?php
		}
	}
}
