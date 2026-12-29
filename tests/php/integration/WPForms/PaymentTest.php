<?php
/**
 * Native PayPal Commerce payment initialization tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\WPForms;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\FormSubmitTime;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\WPForms\Form;
use WPDieException;
use WP_Error;
use WPForms\Integrations\PayPalCommerce\Process\ProcessSingleAjax;
use WPForms\Integrations\PayPalCommerce\Process\ProcessSubscriptionAjax;
use WPForms\Integrations\PayPalCommerce\Process\ProcessSubscriptionProcessorAjax;

/**
 * Run the installed native handlers until their outbound payment request, without contacting PayPal.
 *
 * @group wpforms
 */
class PaymentTest extends HCaptchaPluginWPTestCase {
	/**
	 * Native plugin entry.
	 *
	 * @var string
	 */
	protected static $plugin = 'wpforms-lite/wpforms.php';

	/**
	 * A public native nonce cannot replace the originating protected form's proof.
	 *
	 * @param string $operation Native order or subscription action.
	 * @param bool   $valid     Whether the independent payment proof is valid.
	 * @param bool   $protect_form Whether the saved form has protection enabled.
	 * @param bool   $signed_in Whether the native authenticated dispatcher is used.
	 * @param bool   $other_form Whether the signed widget belongs to another form.
	 *
	 * @dataProvider dp_test_payment_proof
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_payment_proof( string $operation, bool $valid, bool $protect_form = true, bool $signed_in = false, bool $other_form = false ): void { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh -- Native transport, connection and timing controls share one saved form.
		if ( $signed_in ) {
			wp_set_current_user(
				self::factory()->user->create(
					[
						'user_login' => wp_generate_password( 12, false ),
						'user_email' => wp_generate_password( 12, false ) . '@example.com',
					]
				)
			);
		}
		if ( ! wpforms()->obj( 'form' ) ) {
			wpforms()->objects();
		}
		wpforms()->register(
			[
				'name' => 'Access\\Capabilities',
				'id'   => 'access',
				'hook' => false,
			]
		);
		$form_id    = self::factory()->post->create(
			[
				'post_type'    => 'wpforms',
				'post_content' => wp_json_encode(
					[
						'fields'   => [],
						'settings' => [ 'form_title' => 'Payment' ],
						'payments' => [
							'paypal_commerce' => [
								'enable'    => '1',
								'recurring' => [
									'local' => [
										'pp_plan_id'      => 'P-LOCAL',
										'name'            => 'Local plan',
										'total_cycles'    => 0,
										'recurring_times' => 'month',
									],
								],
							],
						],
					]
				),
			]
		);
		$data       = json_decode( get_post( $form_id )->post_content, true );
		$data['id'] = $form_id;
		wp_update_post(
			[
				'ID'           => $form_id,
				'post_content' => wp_json_encode( $data ),
			]
		);
		update_option(
			'wpforms_paypal_commerce_connections',
			[
				'live' => [
					'access_token'            => 'local-token',
					'access_token_expires_in' => time() + HOUR_IN_SECONDS,
					'client_token'            => 'local-client-token',
					'client_id'               => 'local-client',
					'merchant_id'             => 'LOCAL',
					'status'                  => 'valid',
				],
			]
		);
		$this->prepare_verify_post( Form::NAME, Form::ACTION );
		hcaptcha()->settings()->set( 'wpforms_status', [ $protect_form ? 'form' : 'embed' ] );
		add_filter(
			'wpforms_setting',
			static function ( $value, $key ) {
				return 'captcha-provider' === $key ? 'hcaptcha' : $value;
			},
			10,
			2
		);
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		new Form();
		( new ProcessSingleAjax() )->hooks();
		( new ProcessSubscriptionAjax() )->hooks();
		( new ProcessSubscriptionProcessorAjax() )->hooks();
		$_POST += [
			'nonce'                      => wp_create_nonce( 'wpforms-paypal-commerce-create-' . ( 'order' === $operation ? 'order' : 'subscription' ) ),
			'wpforms'                    => [
				'id'     => $form_id,
				'fields' => [],
			],
			'total'                      => '10.00',
			'planId'                     => 'local',
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
				[
					'source'  => HCaptcha::get_class_source( Form::class ),
					'form_id' => $form_id + ( $other_form ? 1 : 0 ),
				]
			),
		];
		if ( ! $valid ) {
			unset( $_POST['h-captcha-response'] );
		}
		$payload = [
			'post_id'   => $form_id,
			'issued_at' => time() - 10,
			'ttl'       => 600,
			'token_id'  => wp_generate_password( 32, false ),
		];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Native legacy timing-token fixture.
		$encoded                 = base64_encode( wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$sig                     = wp_hash( $encoded );
		$token                   = $encoded . '-' . $sig;
		$_POST['hcap_fst_token'] = $token;
		set_transient( 'hcap_fst_nonce_' . $sig, $payload, 600 );
		remove_all_filters( 'hcap_verify_fst_token' );
		$calls   = 0;
		$http    = static function ( $result, $args, $url ) use ( &$calls ) {
			if ( false !== strpos( $url, 'hcaptcha.com/siteverify' ) ) {
				return $result;
			}
			if ( preg_match( '#(?:orders|subscriptions|subscriptions/processor)/create#', $url ) ) {
				++$calls;
			}
			return new WP_Error( 'local_boundary', 'Stopped before external payment service.' );
		};
		$die     = static function (): void {
			throw new WPDieException( 'The request is over.' );
		};
		$handler = static function () use ( $die ) {
			return $die;
		};
		$actions = $GLOBALS['wp_current_filter'];
		add_filter( 'pre_http_request', $http, 20, 3 );
		add_filter( 'wp_die_ajax_handler', $handler );
		add_filter( 'wp_doing_ajax', '__return_true' );
		ob_start();
		try {
			do_action( 'wp_ajax_' . ( $signed_in ? '' : 'nopriv_' ) . 'wpforms_paypal_commerce_' . ( 'processor' === $operation ? 'subscription_processor_create' : 'create_' . $operation ) );
		} catch ( WPDieException $e ) {
			self::assertSame( 'The request is over.', $e->getMessage() );
		} finally {
			$output = (string) ob_get_clean();
			remove_filter( 'pre_http_request', $http, 20 );
			remove_filter( 'wp_die_ajax_handler', $handler );
			$GLOBALS['wp_current_filter'] = $actions; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		self::assertSame( ! $protect_form || ( $valid && ! $other_form ) ? 1 : 0, $calls, $output );
		self::assertSame( $payload, get_transient( 'hcap_fst_nonce_' . $sig ) );
		if ( $valid && $protect_form && ! $other_form ) {
			// Payment initialization leaves the original timing proof for the final form submission.
			self::assertTrue( ( new FormSubmitTime() )->verify_token( 0 ) );
			self::assertFalse( get_transient( 'hcap_fst_nonce_' . $sig ) );
		}
		delete_transient( 'hcap_fst_nonce_' . $sig );
		wp_set_current_user( 0 );
	}

	/**
	 * Native payment operations and their legitimate controls.
	 *
	 * @return array
	 */
	public function dp_test_payment_proof(): array {
		return [
			'order without proof'        => [ 'order', false ],
			'order with proof'           => [ 'order', true ],
			'subscription without proof' => [ 'subscription', false ],
			'subscription with proof'    => [ 'subscription', true ],
			'processor without proof'    => [ 'processor', false ],
			'processor with proof'       => [ 'processor', true ],
			'exempt saved form'          => [ 'order', false, false ],
			'signed-in missing proof'    => [ 'order', false, true, true ],
			'signed-in valid proof'      => [ 'order', true, true, true ],
			'other signed form'          => [ 'order', true, true, false, true ],
		];
	}
}
