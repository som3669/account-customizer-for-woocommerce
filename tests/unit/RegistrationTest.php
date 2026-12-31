<?php
/**
 * Tests for blocked email domains, email confirmation and the CAPTCHA settings.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Registration;
use Brain\Monkey\Functions;
use RuntimeException;

class RegistrationTest extends TestCase {

	/**
	 * Options the code under test reads.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * User meta, by user ID and key.
	 *
	 * @var array
	 */
	private $meta = array();

	/**
	 * Notices added with wc_add_notice().
	 *
	 * @var array
	 */
	private $notices = array();

	/**
	 * Emails sent through the WooCommerce mailer.
	 *
	 * @var array
	 */
	private $mails = array();

	protected function setUp(): void {
		parent::setUp();
		if ( ! class_exists( '\WP_Error' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- minimal stand-ins, WordPress is not loaded.
			eval( 'class WP_Error { public $errors = array(); public function __construct( $code = "", $message = "" ) { if ( $code ) { $this->errors[ $code ][] = $message; } } public function add( $code, $message ) { $this->errors[ $code ][] = $message; } public function get_error_codes() { return array_keys( $this->errors ); } public function get_error_message() { $first = reset( $this->errors ); return $first ? $first[0] : ""; } }' );
		}
		if ( ! class_exists( '\WP_User' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- minimal stand-in, WordPress is not loaded.
			eval( 'class WP_User { public $ID; public $user_email = "jo@example.test"; public $first_name = "Jo"; public $display_name = "Jo"; public function __construct( $id = 0 ) { $this->ID = $id; } }' );
		}

		$this->options = array();
		$this->meta    = array();
		$this->notices = array();
		$this->mails   = array();
		$_POST         = array();

		Functions\when( 'get_option' )->alias(
			function ( $name, $fallback = false ) {
				return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			function ( $uid, $key ) {
				return $this->meta[ $uid ][ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			function ( $uid, $key, $value ) {
				$this->meta[ $uid ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			function ( $uid, $key ) {
				unset( $this->meta[ $uid ][ $key ] );
				return true;
			}
		);
		Functions\when( 'wp_hash' )->alias(
			function ( $data ) {
				return md5( 'salt|' . $data );
			}
		);
		Functions\when( 'wc_get_page_permalink' )->justReturn( 'http://shop.test/my-account/' );
		Functions\when( 'add_query_arg' )->alias(
			function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'is_wp_error' )->alias(
			function ( $thing ) {
				return $thing instanceof \WP_Error;
			}
		);
		Functions\when( 'wc_add_notice' )->alias(
			function ( $message, $type = 'success' ) {
				$this->notices[] = array( $type, $message );
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			function () {
				throw new RuntimeException( 'redirect' );
			}
		);
	}

	protected function tearDown(): void {
		$_POST = array();
		$_GET  = array();
		parent::tearDown();
	}

	/**
	 * Record mail instead of sending it ( WooCommerce's mailer is not loaded ).
	 */
	private function mailer(): void {
		Functions\when( 'wp_mail' )->alias(
			function ( $to, $subject, $message ) {
				$this->mails[] = compact( 'to', 'subject', 'message' );
				return true;
			}
		);
	}

	public function test_domain_lists_are_cleaned_whatever_they_are_typed_like(): void {
		$this->assertSame(
			array( 'mailinator.com', 'spam.io', 'ru', 'tempmail.dev' ),
			acfw_parse_domain_list( " Mailinator.com\n@spam.io, *.ru ;\n.tempmail.dev\n\nmailinator.com" )
		);
		$this->assertSame( "mailinator.com\nspam.io", acfw_sanitize_domain_list( "mailinator.com\r\nSPAM.io" ) );
		$this->assertSame( '', acfw_sanitize_domain_list( array( 'x' ) ) );
	}

	public function test_a_blocked_domain_covers_its_subdomains_only(): void {
		$blocked = array( 'mailinator.com', 'ru' );

		$this->assertTrue( acfw_email_domain_blocked( 'jo@mailinator.com', $blocked ) );
		$this->assertTrue( acfw_email_domain_blocked( 'Jo@Eu.MAILINATOR.com', $blocked ) );
		$this->assertTrue( acfw_email_domain_blocked( 'jo@shop.ru', $blocked ) );
		$this->assertFalse( acfw_email_domain_blocked( 'jo@notmailinator.com', $blocked ) );
		$this->assertFalse( acfw_email_domain_blocked( 'jo@example.com', $blocked ) );
		$this->assertFalse( acfw_email_domain_blocked( 'not-an-email', $blocked ) );
		$this->assertFalse( acfw_email_domain_blocked( 'jo@mailinator.com', array() ) );
	}

	public function test_captcha_settings_only_keep_known_values(): void {
		$this->assertSame( array( 'login', 'lostpassword' ), acfw_sanitize_captcha_forms( array( 'lostpassword', 'checkout', 'login' ) ) );
		$this->assertSame( array(), acfw_sanitize_captcha_forms( null ) );
		$this->assertSame( 'turnstile', acfw_sanitize_captcha_provider( 'turnstile' ) );
		$this->assertSame( 'none', acfw_sanitize_captcha_provider( 'hcaptcha' ) );
	}

	public function test_the_captcha_is_off_until_a_service_and_both_keys_are_set(): void {
		$this->assertNull( ACFW_Registration::captcha() );

		$this->options = array(
			'acfw_captcha'          => 'recaptcha',
			'acfw_captcha_site_key' => 'site',
		);
		$this->assertNull( ACFW_Registration::captcha(), 'No secret key' );

		$this->options['acfw_captcha_secret'] = 'secret';
		$captcha                              = ACFW_Registration::captcha();
		$this->assertSame( 'g-recaptcha-response', $captcha['field'] );
		$this->assertSame( 'site', $captcha['site'] );
	}

	public function test_nothing_is_hooked_while_every_part_is_off(): void {
		new ACFW_Registration();

		$this->assertFalse( has_filter( 'woocommerce_registration_errors' ) );
		$this->assertFalse( has_filter( 'authenticate' ) );
		$this->assertFalse( has_action( 'woocommerce_created_customer' ) );
		$this->assertFalse( has_action( 'woocommerce_login_form' ) );
	}

	public function test_a_sign_up_from_a_blocked_domain_is_refused(): void {
		$this->options['acfw_blocked_domains'] = 'mailinator.com';
		$registration                          = new ACFW_Registration();

		$errors = $registration->block_domains( new \WP_Error(), 'jo', 'jo@mailinator.com' );
		$this->assertSame( array( 'acfw_blocked_domain' ), $errors->get_error_codes() );

		$errors = $registration->block_domains( new \WP_Error(), 'jo', 'jo@example.com' );
		$this->assertSame( array(), $errors->get_error_codes() );
	}

	public function test_only_a_my_account_sign_up_is_asked_to_confirm(): void {
		$this->options['acfw_verify_email'] = 'yes';
		$this->mailer();
		Functions\when( 'get_userdata' )->alias(
			function ( $id ) {
				return new \WP_User( $id );
			}
		);
		Functions\when( 'wp_generate_password' )->justReturn( 'abc123' );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'get_bloginfo' )->justReturn( 'Shop' );
		Functions\when( 'wp_verify_nonce' )->alias(
			function ( $nonce, $action ) {
				return 'good' === $nonce && 'woocommerce-register' === $action ? 1 : false;
			}
		);
		$registration = new ACFW_Registration();

		$registration->flag_new_customer( 7 );
		$this->assertFalse( ACFW_Registration::pending( 7 ), 'Checkout and wp-admin accounts are not asked' );
		$this->assertSame( array(), $this->mails );

		$_POST = array(
			'register'                   => 'Register',
			'woocommerce-register-nonce' => 'good',
		);
		$registration->flag_new_customer( 7 );

		$this->assertTrue( ACFW_Registration::pending( 7 ) );
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'acfw_verify=7&key=abc123', $this->mails[0]['message'] );
		$this->assertSame( 'notice', $this->notices[0][0] );
		$this->assertFalse( $registration->auth_new_customer( true, 7 ), 'Not logged in straight away' );
		$this->assertTrue( $registration->auth_new_customer( true, 8 ) );
	}

	public function test_an_unconfirmed_customer_cannot_log_in_but_can_get_the_link_again(): void {
		$this->options['acfw_verify_email'] = 'yes';
		$this->meta[7][ ACFW_Registration::META ] = array(
			'hash' => md5( 'salt|abc123' ),
			'time' => time(),
		);
		$registration = new ACFW_Registration();

		$result = $registration->refuse_unconfirmed( new \WP_User( 7 ) );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( 'acfw_resend=7', $result->get_error_message() );

		$confirmed = new \WP_User( 8 );
		$this->assertSame( $confirmed, $registration->refuse_unconfirmed( $confirmed ) );
		$this->assertNull( $registration->refuse_unconfirmed( null ) );
	}

	public function test_the_emailed_link_confirms_the_address_once_and_only_in_time(): void {
		$this->options['acfw_verify_email'] = 'yes';
		$registration                       = new ACFW_Registration();

		$this->meta[7][ ACFW_Registration::META ] = array(
			'hash' => md5( 'salt|abc123' ),
			'time' => time() - ACFW_Registration::LINK_TTL - 10,
		);
		$this->follow( $registration, 7, 'abc123' );
		$this->assertTrue( ACFW_Registration::pending( 7 ), 'An expired link does nothing' );
		$this->assertSame( 'error', end( $this->notices )[0] );

		$this->meta[7][ ACFW_Registration::META ]['time'] = time();
		$this->follow( $registration, 7, 'wrong' );
		$this->assertTrue( ACFW_Registration::pending( 7 ), 'A wrong key does nothing' );

		$this->follow( $registration, 7, 'abc123' );
		$this->assertFalse( ACFW_Registration::pending( 7 ) );
		$this->assertSame( 'success', end( $this->notices )[0] );
	}

	public function test_setting_a_password_from_the_email_confirms_the_address(): void {
		$this->meta[7][ ACFW_Registration::META ] = array(
			'hash' => 'x',
			'time' => time(),
		);
		( new ACFW_Registration() )->confirmed_by_reset( new \WP_User( 7 ) );

		$this->assertFalse( ACFW_Registration::pending( 7 ) );
	}

	/**
	 * Open a confirmation link.
	 *
	 * @param ACFW_Registration $registration Instance.
	 * @param int               $user_id      User ID.
	 * @param string            $key          Key in the link.
	 */
	private function follow( ACFW_Registration $registration, int $user_id, string $key ): void {
		$_GET = array(
			'acfw_verify' => (string) $user_id,
			'key'         => $key,
		);
		try {
			$registration->handle_links();
			$this->fail( 'The link should redirect' );
		} catch ( RuntimeException $redirect ) {
			$this->assertSame( 'redirect', $redirect->getMessage() );
		}
	}
}
