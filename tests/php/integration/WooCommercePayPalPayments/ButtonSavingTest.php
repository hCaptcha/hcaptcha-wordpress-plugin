<?php
/**
 * ButtonSavingTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WooCommercePayPalPayments;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\WC\WooCommerceTestCase;
use HCaptcha\WC\Checkout;
use HCaptcha\WooCommercePayPalPayments\Button;
use WP_REST_Request;

/**
 * Test the request of PayPal Payments that starts saving of a payment method.
 *
 * @group wc
 * @group paypal-payments
 */
class ButtonSavingTest extends WooCommerceTestCase {
	/**
	 * Native action.
	 */
	private const REQUEST = 'wc_ajax_ppc-create-setup-token';

	/**
	 * Nonce names, nonce actions, sources and form IDs of the widgets.
	 */
	private const FORMS = [
		'paypal'   => [
			'hcaptcha_woocommerce_paypal_payments_nonce',
			'hcaptcha_woocommerce_paypal_payments',
			'woocommerce-paypal-payments/woocommerce-paypal-payments.php',
			'paypal_button',
		],
		'account'  => [
			'hcaptcha_wc_add_payment_method_nonce',
			'hcaptcha_wc_add_payment_method',
			'woocommerce/woocommerce.php',
			'add_payment_method',
		],
		'checkout' => [
			'hcaptcha_wc_checkout_nonce',
			'hcaptcha_wc_checkout',
			'woocommerce/woocommerce.php',
			'checkout',
		],
	];

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		wc_clear_notices();
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * The request passes only with the solved challenge of a form that saves a payment method.
	 *
	 * @param string      $form     Form whose nonce is sent.
	 * @param string      $widget   Form whose widget ID is sent.
	 * @param array       $status   Protected WooCommerce forms.
	 * @param bool        $solved   The challenge is solved.
	 * @param string|null $expected Expected error.
	 *
	 * @dataProvider dp_test_verify_saving
	 */
	public function test_verify_saving( string $form, string $widget, array $status, bool $solved, ?string $expected ): void {
		wp_set_current_user( 1 );

		$fields = $this->get_fields( $form, $widget, $status );

		if ( ! $solved ) {
			$fields['h-captcha-response'] = '';
		}

		new Button();

		self::assertSame( $expected, $this->request_saving( $fields ) );

		// Only the checkout is submitted again with the same response.
		self::assertSame( null === $expected && 'checkout' === $form ? 1 : 0, $this->count_grants() );
	}

	/**
	 * Data provider for test_verify_saving().
	 *
	 * @return array
	 */
	public function dp_test_verify_saving(): array {
		$all   = [ 'add_payment_method', 'checkout' ];
		$empty = 'Please complete the hCaptcha.';

		return [
			'PayPal'                              => [ 'paypal', 'paypal', [], true, null ],
			'PayPal with protected forms'         => [ 'paypal', 'paypal', $all, true, null ],
			'PayPal, not solved'                  => [ 'paypal', 'paypal', [], false, $empty ],
			'account'                             => [ 'account', 'account', $all, true, null ],
			'account, not solved'                 => [ 'account', 'account', $all, false, $empty ],
			'account, widget of another form'     => [ 'account', 'checkout', $all, true, 'Bad hCaptcha signature!' ],
			'account, form is not protected'      => [ 'account', 'account', [], true, 'Bad hCaptcha nonce!' ],
			'checkout'                            => [ 'checkout', 'checkout', $all, true, null ],
			'checkout, not solved'                => [ 'checkout', 'checkout', $all, false, $empty ],
			'checkout, checkout is not protected' => [ 'checkout', 'checkout', [], true, 'Bad hCaptcha nonce!' ],
		];
	}

	/**
	 * A guest cannot omit the fields of the widget.
	 */
	public function test_verify_saving_without_fields(): void {
		$this->get_fields( 'paypal', 'paypal', [] );

		new Button();

		self::assertSame( 'Anti-spam check failed.', $this->request_saving( [ 'nonce' => 'native' ] ) );
	}

	/**
	 * The owner can exclude the form of the account. It then has only the signed ID of the widget.
	 *
	 * @param string      $form     Excluded form.
	 * @param array       $status   Protected WooCommerce forms.
	 * @param string|null $expected Expected error.
	 *
	 * @dataProvider dp_test_excluded_form
	 */
	public function test_excluded_form( string $form, array $status, ?string $expected ): void {
		$excluded = self::FORMS[ $form ][3];

		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $form_id ) use ( $excluded ): bool {
				return $excluded !== $form_id && $value;
			},
			10,
			3
		);

		$fields = $this->get_fields( $form, $form, $status );

		$fields['h-captcha-response']      = '';
		$fields[ self::FORMS[ $form ][0] ] = '';

		new Button();

		self::assertSame( $expected, $this->request_saving( $fields ) );
	}

	/**
	 * Data provider for test_excluded_form().
	 *
	 * @return array
	 */
	public function dp_test_excluded_form(): array {
		$empty = 'Please complete the hCaptcha.';

		return [
			'account'                             => [ 'account', [ 'add_payment_method' ], null ],
			'account, form is not protected'      => [ 'account', [], $empty ],
			'the checkout always has a challenge' => [ 'checkout', [ 'checkout' ], $empty ],
		];
	}

	/**
	 * After PayPal has saved the method for a free trial, the checkout is submitted once with the same response.
	 *
	 * @param bool   $is_block Checkout block.
	 * @param string $gateway  Payment method of the checkout.
	 * @param int    $user_id  Customer that submits the checkout.
	 * @param bool   $expected The checkout is accepted.
	 *
	 * @dataProvider dp_test_checkout_after_saving
	 */
	public function test_checkout_after_saving( bool $is_block, string $gateway, int $user_id, bool $expected ): void {
		$fields = $this->get_fields( 'checkout', 'checkout', [ 'checkout' ] );

		$this->accept_response_once();

		new Button();

		self::assertNull( $this->request_saving( $fields ) );

		wp_set_current_user( $user_id );

		$fields['payment_method'] = $gateway;

		self::assertSame( $expected, null === $this->request_checkout( $fields, $is_block ) );
		self::assertNotNull( $this->request_checkout( $fields, $is_block ) );
	}

	/**
	 * Data provider for test_checkout_after_saving().
	 *
	 * @return array
	 */
	public function dp_test_checkout_after_saving(): array {
		return [
			'button'                => [ false, 'ppcp-gateway', 0, true ],
			'cards'                 => [ false, 'ppcp-credit-card-gateway', 0, true ],
			'another gateway'       => [ false, 'bacs', 0, false ],
			'another user'          => [ false, 'ppcp-gateway', 1, false ],
			'block button'          => [ true, 'ppcp-gateway', 0, true ],
			'block another gateway' => [ true, 'bacs', 0, false ],
			'block another user'    => [ true, 'ppcp-gateway', 1, false ],
		];
	}

	/**
	 * Prepare the fields of a solved widget.
	 *
	 * @param string $form   Form whose nonce is sent.
	 * @param string $widget Form whose widget ID is sent.
	 * @param array  $status Protected WooCommerce forms.
	 *
	 * @return array
	 */
	private function get_fields( string $form, string $widget, array $status ): array {
		[ $nonce, $action ]       = self::FORMS[ $form ];
		[ , , $source, $form_id ] = self::FORMS[ $widget ];

		$this->prepare_verify_post( $nonce, $action );
		hcaptcha()->settings()->set( 'woocommerce_status', $status );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ $source ],
				'form_id' => $form_id,
			]
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$fields = wp_unslash( $_POST );
		$_POST  = [];

		return $fields;
	}

	/**
	 * Send the request of PayPal Payments.
	 *
	 * @param array $fields Fields of the request.
	 *
	 * @return string|null Error message.
	 */
	private function request_saving( array $fields ): ?string {
		hcaptcha()->has_result = false;

		$this->prepare_native_input( $fields );

		ob_start();
		do_action( self::REQUEST );
		$output = (string) ob_get_clean();

		if ( '' === $output ) {
			return null;
		}

		$result = json_decode( $output, true );

		self::assertFalse( $result['success'] );

		return $result['data']['message'];
	}

	/**
	 * Submit the checkout.
	 *
	 * @param array $fields   Fields of the checkout.
	 * @param bool  $is_block Checkout block.
	 *
	 * @return string|null Error message.
	 */
	private function request_checkout( array $fields, bool $is_block ): ?string {
		hcaptcha()->has_result = false;

		$subject = new Checkout();

		if ( $is_block ) {
			$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
			$request->set_body_params( $fields );

			$result = $subject->verify_block( null, [], $request );

			// The fields do not stay in the global request.
			self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

			return $result ? $result->get_error_message() : null;
		}

		wc_clear_notices();

		$_POST = wp_slash( $fields );

		$subject->verify();

		$_POST = [];

		return wc_get_notices( 'error' )[0]['notice'] ?? null;
	}

	/**
	 * Count stored grants.
	 *
	 * @return int
	 */
	private function count_grants(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE 'hcap\_wc\_order\_pay\_%'" );
	}
}
