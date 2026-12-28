<?php
/**
 * WooCommerceTestCase class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\WC;

use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use tad\FunctionMocker\FunctionMocker;
use function Patchwork\relay;

/**
 * Base test case for the live WooCommerce plugin.
 */
abstract class WooCommerceTestCase extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'woocommerce/woocommerce.php';

	/**
	 * Hooks to replay after loading WooCommerce.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'after_setup_theme',
		'init',
	];

	/**
	 * Set up the test.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		parent::setUp();

		$woocommerce = WC();

		if ( ! did_action( 'woocommerce_loaded' ) ) {
			$woocommerce->on_plugins_loaded();
		}

		if ( ! defined( 'WC_TEMPLATE_PATH' ) ) {
			$woocommerce->setup_environment();
		}

		if ( ! function_exists( 'woocommerce_output_all_notices' ) ) {
			$woocommerce->include_template_functions();
		}

		if ( null === $woocommerce->countries ) {
			$woocommerce->init();
		} elseif ( ! did_action( 'woocommerce_init' ) ) {
			do_action( 'woocommerce_init' );
		}
	}

	/**
	 * Supply the native CLI input fixture while preserving the real provider response decoder.
	 *
	 * @param array $data Native request fixture.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	protected function prepare_native_input( array $data ): void {
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\Utils::json_decode_arr',
			static function ( string $json ) use ( $data ): array {
				// php://input is empty in the CLI test; siteverify responses always use the real decoder.
				return '' === $json ? $data : relay();
			}
		);
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
	}
}
