<?php
/**
 * Wordfence page-wide CAPTCHA setting on WooCommerce templates.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WC;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\WC\Login;
use HCaptcha\WC\Register;
use HCaptcha\Wordfence\WooCommerce;
use WC_Form_Handler;
use WordfenceLS\Controller_WordfenceLS;

/**
 * Test provider selection against the installed My Account template.
 *
 * @group wc
 * @group wordfence
 */
class WordfenceTest extends WooCommerceTestCase {
	/**
	 * Plugins used by the native form handlers.
	 *
	 * @var string[]
	 */
	protected static $plugin = [ 'woocommerce/woocommerce.php', 'wordfence/wordfence.php' ];

	/**
	 * Recoverable Wordfence migration output on Windows MySQL.
	 *
	 * @var array
	 */
	protected static array $plugin_allowed_activation_errors = [
		'wordfence/wordfence.php' => [ 'unexpected_output' ],
	];

	/** A protected registration creates a customer through the native WooCommerce handler. */
	public function test_native_registration_creates_customer(): void {
		// The WooCommerce entry file may already have been loaded by a previous test group.
		WC_Form_Handler::init();
		$initial = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$this->set_protected_property( hcaptcha(), 'loaded_classes', array_merge( $initial, [ Register::class => new Register() ] ) );
		try {
			$this->prepare_verify_post( 'hcaptcha_wc_register_nonce', 'hcaptcha_wc_register' );
			$_POST['woocommerce-register-nonce']   = wp_create_nonce( 'woocommerce-register' );
			$_POST['email']                        = 'wordfence-wc-registration@example.test';
			$_POST['register']                     = 'Register';
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => HCaptcha::get_class_source( Register::class ),
					'form_id' => 'register',
				]
			);

			update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
			add_filter( 'woocommerce_registration_auth_new_customer', '__return_false' );
			add_filter( 'pre_wp_mail', '__return_true' );
			$wordfence = [ Controller_WordfenceLS::shared(), '_handle_woocommerce_registration' ];
			add_action( 'wp_loaded', $wordfence );
			self::assertNotFalse( has_action( 'wp_loaded', [ WC_Form_Handler::class, 'process_registration' ] ) );
			( new WooCommerce() )->delegate_registration();
			self::assertFalse( has_action( 'wp_loaded', $wordfence ) );

			WC_Form_Handler::process_registration();
			self::assertNotFalse( get_user_by( 'email', 'wordfence-wc-registration@example.test' ) );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $initial );
		}
	}

	/**
	 * Disable the Wordfence CAPTCHA script only if every available account form renders hCaptcha.
	 *
	 * @param bool $login    Protect WooCommerce login.
	 * @param bool $register Protect WooCommerce registration.
	 * @param bool $google   Expected Wordfence provider.
	 *
	 * @dataProvider account_forms
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_account_forms( bool $login, bool $register, bool $google ): void {
		update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
		$subject = new WooCommerce();
		if ( $login ) {
			new Login();
		}
		if ( $register ) {
			new Register();
		}

		wp_enqueue_script( 'wordfence-ls-login', '/wordfence-login.js', [], 'test', true );
		wp_enqueue_script( 'wordfence-ls-recaptcha', '/wordfence-recaptcha.js', [], 'test', true );

		$html = wc_get_template_html( 'myaccount/form-login.php' );
		self::assertSame( (int) $login + (int) $register, substr_count( $html, '<h-captcha' ) );
		$subject->configure_scripts();
		self::assertSame( $google, wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( wp_script_is( 'wordfence-ls-login' ) );
	}

	/** Account forms can use different providers on the same page. */
	public function account_forms(): array {
		return [
			'both forms protected'         => [ true, true, false ],
			'only login protected'         => [ true, false, true ],
			'only registration protected'  => [ false, true, true ],
			'neither account form enabled' => [ false, false, true ],
		];
	}

	/** Widget parameters returned as null by another filter pass through. */
	public function test_record_widget_accepts_null(): void {
		$args = [
			'id' => [
				'source'  => [ 'woocommerce/woocommerce.php' ],
				'form_id' => 'login',
			],
		];

		self::assertSame( [], ( new WooCommerce() )->record_widget( null, $args ) );
	}
}
