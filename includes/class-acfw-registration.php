<?php
/**
 * Sign-up and log-in protection: blocked email domains, email confirmation for
 * new My Account sign-ups, and a CAPTCHA on the My Account forms.
 *
 * Every part is off until it is set up on Settings → Sign-up & login.
 *
 * @package AccountCustomizerForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACFW_Registration' ) ) {

	/**
	 * Registration and log-in protection.
	 */
	class ACFW_Registration {

		/**
		 * User meta set on a sign-up that still has to confirm its email address.
		 *
		 * @var string
		 */
		const META = 'acfw_email_verify';

		/**
		 * How long a confirmation link works, in seconds.
		 *
		 * @var int
		 */
		const LINK_TTL = 604800;

		/**
		 * Seconds between two confirmation emails to one customer.
		 *
		 * @var int
		 */
		const RESEND_GAP = 120;

		/**
		 * Hook only the parts that are switched on.
		 */
		public function __construct() {
			if ( array() !== self::blocked_domains() ) {
				add_filter( 'woocommerce_registration_errors', array( $this, 'block_domains' ), 10, 3 );
			}

			if ( self::verify_enabled() ) {
				add_action( 'woocommerce_created_customer', array( $this, 'flag_new_customer' ), 10, 1 );
				add_filter( 'woocommerce_registration_auth_new_customer', array( $this, 'auth_new_customer' ), 10, 2 );
				add_filter( 'authenticate', array( $this, 'refuse_unconfirmed' ), 30 );
				add_action( 'template_redirect', array( $this, 'handle_links' ) );
				// Setting a password from an emailed link proves the inbox too.
				add_action( 'after_password_reset', array( $this, 'confirmed_by_reset' ) );
			}
			// Staff can confirm an address by hand, even after the feature is switched off.
			add_filter( 'user_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_action( 'admin_init', array( $this, 'confirm_by_hand' ) );

			if ( self::captcha() ) {
				foreach ( self::captcha_forms() as $form ) {
					add_action( 'woocommerce_' . $form . '_form', array( $this, 'captcha_widget' ) );
				}
				add_filter( 'woocommerce_process_login_errors', array( $this, 'captcha_login' ) );
				add_filter( 'woocommerce_process_registration_errors', array( $this, 'captcha_register' ) );
				add_action( 'lostpassword_post', array( $this, 'captcha_lost_password' ) );
			}
		}

		// ---- Settings ---------------------------------------------------------------------

		/**
		 * Blocked email domains.
		 *
		 * @return string[]
		 */
		public static function blocked_domains() {
			return acfw_parse_domain_list( get_option( 'acfw_blocked_domains', '' ) );
		}

		/**
		 * Is email confirmation for new sign-ups on?
		 *
		 * @return bool
		 */
		public static function verify_enabled() {
			return 'yes' === get_option( 'acfw_verify_email', 'no' );
		}

		/**
		 * The CAPTCHA services offered.
		 *
		 * @return array slug => script, widget class, response field and verify URL.
		 */
		public static function captcha_providers() {
			return array(
				'recaptcha' => array(
					'label'  => __( 'Google reCAPTCHA ( v2 checkbox )', 'my-account-dashboard-builder' ),
					'script' => 'https://www.google.com/recaptcha/api.js',
					'class'  => 'g-recaptcha',
					'field'  => 'g-recaptcha-response',
					'verify' => 'https://www.google.com/recaptcha/api/siteverify',
				),
				'turnstile' => array(
					'label'  => __( 'Cloudflare Turnstile', 'my-account-dashboard-builder' ),
					'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js',
					'class'  => 'cf-turnstile',
					'field'  => 'cf-turnstile-response',
					'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				),
			);
		}

		/**
		 * The CAPTCHA in use, with its keys, or null while it is off or a key is missing.
		 *
		 * @return array|null
		 */
		public static function captcha() {
			$providers = self::captcha_providers();
			$slug      = (string) get_option( 'acfw_captcha', 'none' );
			$site      = trim( (string) get_option( 'acfw_captcha_site_key', '' ) );
			$secret    = trim( (string) get_option( 'acfw_captcha_secret', '' ) );
			if ( ! isset( $providers[ $slug ] ) || '' === $site || '' === $secret ) {
				return null;
			}
			return $providers[ $slug ] + array(
				'site'   => $site,
				'secret' => $secret,
			);
		}

		/**
		 * The forms the CAPTCHA protects.
		 *
		 * @return string[] Any of login, register, lostpassword.
		 */
		public static function captcha_forms() {
			return acfw_sanitize_captcha_forms( get_option( 'acfw_captcha_forms', array( 'login', 'register' ) ) );
		}

		// ---- Blocked domains ----------------------------------------------------------------

		/**
		 * Refuse a sign-up from a blocked domain ( My Account and checkout ).
		 *
		 * @param WP_Error $errors   Errors so far.
		 * @param string   $username Username.
		 * @param string   $email    Email address.
		 * @return WP_Error
		 */
		public function block_domains( $errors, $username, $email ) {
			if ( is_wp_error( $errors ) && acfw_email_domain_blocked( $email, self::blocked_domains() ) ) {
				$errors->add( 'acfw_blocked_domain', __( 'Sign-ups with this email address are not allowed. Please use another one.', 'my-account-dashboard-builder' ) );
			}
			return $errors;
		}

		// ---- Email confirmation ------------------------------------------------------------

		/**
		 * Did this request come from the My Account sign-up form?
		 *
		 * Checkout, the block checkout and accounts made in wp-admin are not asked
		 * to confirm.
		 *
		 * @return bool
		 */
		protected static function from_account_form() {
			if ( ! isset( $_POST['register'] ) ) {
				return false;
			}
			$nonce = isset( $_POST['woocommerce-register-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-register-nonce'] ) ) : '';
			return (bool) wp_verify_nonce( $nonce, 'woocommerce-register' );
		}

		/**
		 * Ask a new My Account sign-up to confirm their email address.
		 *
		 * @param int $customer_id New customer ID.
		 */
		public function flag_new_customer( $customer_id ) {
			if ( ! self::from_account_form() ) {
				return;
			}
			$user = get_userdata( $customer_id );
			if ( ! $user ) {
				return;
			}
			self::send_link( $user );
			if ( function_exists( 'wc_add_notice' ) ) {
				/* translators: %s: email address. */
				wc_add_notice( sprintf( __( 'Almost done: we sent a link to %s. Open it to confirm your email address, then log in.', 'my-account-dashboard-builder' ), '<strong>' . esc_html( $user->user_email ) . '</strong>' ), 'notice' );
			}
		}

		/**
		 * No automatic log-in for a sign-up that still has to confirm.
		 *
		 * @param bool $auth        Log the new customer in.
		 * @param int  $customer_id New customer ID.
		 * @return bool
		 */
		public function auth_new_customer( $auth, $customer_id ) {
			return self::pending( $customer_id ) ? false : $auth;
		}

		/**
		 * Is a customer still to confirm their email address?
		 *
		 * @param int $user_id User ID.
		 * @return bool
		 */
		public static function pending( $user_id ) {
			$data = get_user_meta( (int) $user_id, self::META, true );
			return is_array( $data ) && ! empty( $data['hash'] );
		}

		/**
		 * Store a fresh confirmation key and email the link.
		 *
		 * @param WP_User $user Customer.
		 */
		protected static function send_link( $user ) {
			$key = wp_generate_password( 32, false );
			update_user_meta(
				$user->ID,
				self::META,
				array(
					'hash' => wp_hash( $key ),
					'time' => time(),
				)
			);

			$link = add_query_arg(
				array(
					'acfw_verify' => $user->ID,
					'key'         => $key,
				),
				wc_get_page_permalink( 'myaccount' )
			);
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$name = '' !== $user->first_name ? $user->first_name : $user->display_name;

			/* translators: %s: customer's first name. */
			$body  = '<p>' . sprintf( esc_html__( 'Hi %s,', 'my-account-dashboard-builder' ), esc_html( $name ) ) . '</p>';
			$body .= '<p>' . esc_html__( 'Please confirm your email address to finish setting up your account.', 'my-account-dashboard-builder' ) . '</p>';
			$body .= '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Confirm my email address', 'my-account-dashboard-builder' ) . '</a></p>';
			$body .= '<p>' . esc_html__( 'The link works for 7 days. If you did not sign up, you can ignore this email.', 'my-account-dashboard-builder' ) . '</p>';

			/* translators: %s: site name. */
			$subject = sprintf( __( 'Confirm your email address for %s', 'my-account-dashboard-builder' ), $site );
			$heading = __( 'Confirm your email address', 'my-account-dashboard-builder' );
			$headers = "Content-Type: text/html\r\n";
			if ( function_exists( 'WC' ) ) {
				$mailer = WC()->mailer();
				$mailer->send( $user->user_email, $subject, $mailer->wrap_message( $heading, $body ), $headers );
			} else {
				wp_mail( $user->user_email, $subject, $body, $headers );
			}
		}

		/**
		 * A password set from an emailed link confirms the address.
		 *
		 * @param WP_User $user Customer.
		 */
		public function confirmed_by_reset( $user ) {
			if ( $user instanceof WP_User ) {
				delete_user_meta( $user->ID, self::META );
			}
		}

		/**
		 * Signature of a customer's "send it again" link.
		 *
		 * @param int $user_id User ID.
		 * @return string Empty when nothing is pending.
		 */
		protected static function resend_key( $user_id ) {
			$data = get_user_meta( (int) $user_id, self::META, true );
			return is_array( $data ) && ! empty( $data['hash'] ) ? wp_hash( 'acfw_resend|' . (int) $user_id . '|' . $data['hash'] ) : '';
		}

		/**
		 * Refuse to log in a customer who has not confirmed yet ( after the password check ).
		 *
		 * @param WP_User|WP_Error|null $user Result so far.
		 * @return WP_User|WP_Error|null
		 */
		public function refuse_unconfirmed( $user ) {
			if ( ! ( $user instanceof WP_User ) || ! self::pending( $user->ID ) ) {
				return $user;
			}
			$resend = add_query_arg(
				array(
					'acfw_resend' => $user->ID,
					'key'         => self::resend_key( $user->ID ),
				),
				wc_get_page_permalink( 'myaccount' )
			);
			return new WP_Error(
				'acfw_email_unconfirmed',
				sprintf(
					/* translators: %s: link that sends the confirmation email again. */
					__( 'Please confirm your email address first: open the link we emailed you when you signed up. %s', 'my-account-dashboard-builder' ),
					'<a href="' . esc_url( $resend ) . '">' . esc_html__( 'Send it again', 'my-account-dashboard-builder' ) . '</a>'
				)
			);
		}

		/**
		 * The confirmation and "send it again" links.
		 */
		public function handle_links() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- each link carries its own signed key, checked below.
			if ( isset( $_GET['acfw_verify'], $_GET['key'] ) ) {
				$this->confirm( absint( $_GET['acfw_verify'] ), sanitize_text_field( wp_unslash( $_GET['key'] ) ) );
			} elseif ( isset( $_GET['acfw_resend'], $_GET['key'] ) ) {
				$this->resend( absint( $_GET['acfw_resend'] ), sanitize_text_field( wp_unslash( $_GET['key'] ) ) );
			}
			// phpcs:enable
		}

		/**
		 * Confirm an address from the emailed link.
		 *
		 * @param int    $user_id User ID.
		 * @param string $key     Key from the link.
		 */
		protected function confirm( $user_id, $key ) {
			$data = get_user_meta( $user_id, self::META, true );
			$ok   = is_array( $data ) && ! empty( $data['hash'] ) && hash_equals( (string) $data['hash'], wp_hash( $key ) );

			if ( $ok && time() - (int) ( $data['time'] ?? 0 ) <= self::LINK_TTL ) {
				delete_user_meta( $user_id, self::META );
				wc_add_notice( __( 'Thank you, your email address is confirmed. You can log in now.', 'my-account-dashboard-builder' ), 'success' );
			} else {
				wc_add_notice( __( 'This link has expired or was already used. Try logging in: if your address still needs confirming, you can get a new link there.', 'my-account-dashboard-builder' ), 'error' );
			}
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}

		/**
		 * Send the confirmation email again ( the link is shown only after a right password ).
		 *
		 * @param int    $user_id User ID.
		 * @param string $key     Signature from the link.
		 */
		protected function resend( $user_id, $key ) {
			$expected = self::resend_key( $user_id );
			$data     = get_user_meta( $user_id, self::META, true );
			$user     = get_userdata( $user_id );

			if ( '' === $expected || ! hash_equals( $expected, $key ) || ! $user ) {
				wc_add_notice( __( 'This link is not valid any more. Log in to get a new one.', 'my-account-dashboard-builder' ), 'error' );
			} elseif ( time() - (int) ( $data['time'] ?? 0 ) < self::RESEND_GAP ) {
				wc_add_notice( __( 'We sent you a link a moment ago. Please check your inbox and spam folder.', 'my-account-dashboard-builder' ), 'notice' );
			} else {
				self::send_link( $user );
				/* translators: %s: email address. */
				wc_add_notice( sprintf( __( 'We sent a new link to %s.', 'my-account-dashboard-builder' ), esc_html( $user->user_email ) ), 'success' );
			}
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}

		/**
		 * "Confirm email" under an unconfirmed customer on the Users screen.
		 *
		 * @param array   $actions Row actions.
		 * @param WP_User $user    Listed user.
		 * @return array
		 */
		public function row_action( $actions, $user ) {
			if ( $user instanceof WP_User && self::pending( $user->ID ) && current_user_can( 'edit_user', $user->ID ) ) {
				$url                           = wp_nonce_url( add_query_arg( 'acfw_confirm_email', $user->ID, admin_url( 'users.php' ) ), 'acfw_confirm_email_' . $user->ID );
				$actions['acfw_confirm_email'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Confirm email', 'my-account-dashboard-builder' ) . '</a>';
			}
			return $actions;
		}

		/**
		 * Staff confirm a customer's address from the Users screen.
		 */
		public function confirm_by_hand() {
			if ( ! isset( $_GET['acfw_confirm_email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked next.
				return;
			}
			$user_id = absint( $_GET['acfw_confirm_email'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked next.
			check_admin_referer( 'acfw_confirm_email_' . $user_id );
			if ( ! current_user_can( 'edit_user', $user_id ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'my-account-dashboard-builder' ), 403 );
			}
			delete_user_meta( $user_id, self::META );
			wp_safe_redirect( remove_query_arg( array( 'acfw_confirm_email', '_wpnonce' ), wp_get_referer() ? wp_get_referer() : admin_url( 'users.php' ) ) );
			exit;
		}

		// ---- CAPTCHA -------------------------------------------------------------------------

		/**
		 * Print the CAPTCHA in a My Account form.
		 */
		public function captcha_widget() {
			$captcha = self::captcha();
			if ( ! $captcha ) {
				return;
			}
			wp_enqueue_script(
				'acfw-captcha',
				$captcha['script'],
				array(),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the service serves its own current script.
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			printf(
				'<div class="acfw-captcha %1$s" data-sitekey="%2$s" style="margin:0 0 1em"></div>',
				esc_attr( $captcha['class'] ),
				esc_attr( $captcha['site'] )
			);
		}

		/**
		 * Check the CAPTCHA answer that came with this request ( once per request ).
		 *
		 * @return bool
		 */
		public static function captcha_passes() {
			static $result = null;
			if ( null !== $result ) {
				return $result;
			}
			$captcha = self::captcha();
			if ( ! $captcha ) {
				$result = true;
				return $result;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked the form's nonce; this is the CAPTCHA's own token.
			$answer = isset( $_POST[ $captcha['field'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $captcha['field'] ] ) ) : '';
			if ( '' === $answer ) {
				$result = false;
				return $result;
			}
			$response = wp_remote_post(
				$captcha['verify'],
				array(
					'timeout' => 10,
					'body'    => array(
						'secret'   => $captcha['secret'],
						'response' => $answer,
						'remoteip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
					),
				)
			);
			$body     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$result   = is_array( $body ) && ! empty( $body['success'] );
			return $result;
		}

		/**
		 * Add the CAPTCHA error to a form's errors when the check fails.
		 *
		 * @param WP_Error $errors Errors so far.
		 * @param string   $form   Form slug.
		 * @return WP_Error
		 */
		protected function captcha_check( $errors, $form ) {
			if ( is_wp_error( $errors ) && in_array( $form, self::captcha_forms(), true ) && ! self::captcha_passes() ) {
				$errors->add( 'acfw_captcha', __( 'Please confirm that you are not a robot, then try again.', 'my-account-dashboard-builder' ) );
			}
			return $errors;
		}

		/**
		 * CAPTCHA on the My Account log-in form.
		 *
		 * @param WP_Error $errors Errors so far.
		 * @return WP_Error
		 */
		public function captcha_login( $errors ) {
			return $this->captcha_check( $errors, 'login' );
		}

		/**
		 * CAPTCHA on the My Account sign-up form.
		 *
		 * @param WP_Error $errors Errors so far.
		 * @return WP_Error
		 */
		public function captcha_register( $errors ) {
			return $this->captcha_check( $errors, 'register' );
		}

		/**
		 * CAPTCHA on WooCommerce's lost password form ( not wp-login.php ).
		 *
		 * @param WP_Error $errors Errors so far.
		 */
		public function captcha_lost_password( $errors ) {
			if ( isset( $_POST['wc_reset_password'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks the form's nonce.
				$this->captcha_check( $errors, 'lostpassword' );
			}
		}
	}
}
