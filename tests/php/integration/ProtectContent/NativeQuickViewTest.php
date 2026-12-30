<?php
/**
 * NativeQuickViewTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Test fixtures intentionally model native AJAX requests.

use Essential_Addons_Elementor\Classes\Bootstrap;
use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\WC\WooCommerceTestCase;
use Mockery;
use RuntimeException;
use WC_Product_Simple;

/** Test the real Essential Addons AJAX quick-view renderer. */
class NativeQuickViewTest extends WooCommerceTestCase {

	/**
	 * Native dependencies.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'woocommerce/woocommerce.php',
		'elementor/elementor.php',
		'essential-addons-for-elementor-lite/essential_adons_elementor.php',
	];

	/** The anonymous quick-view transport must obey the product's own rule. */
	public function test_native_quick_view_obeys_source_clearance(): void {
		wp_set_current_user( 0 );
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_name( 'PRIVATE-QUICK-VIEW-MARKER' );
		$product->set_description( 'PRIVATE-QUICK-VIEW-MARKER' );
		$product->set_regular_price( '10' );
		$id   = $product->save();
		$rule = get_permalink( $id );
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => '/another-protected-resource/',
			]
		);
		hcaptcha()->init_hooks();
		$controller = Mockery::mock( Bootstrap::class )->makePartial();
		$controller->shouldAllowMockingProtectedMethods();
		$controller->shouldReceive( 'eael_get_widget_settings' )->andReturn( [] );
		$hook     = 'wp_ajax_nopriv_eael_product_quickview_popup';
		$previous = $GLOBALS['wp_filter'][ $hook ] ?? null;
		remove_all_actions( $hook );
		add_action( $hook, [ $controller, 'eael_product_quickview_popup' ] );
		$subject = new ProtectContent();
		$subject->init();
		$before_post    = $_POST;
		$before_request = $_REQUEST;
		$status         = 0;
		$handler        = static function () use ( &$status ) {
			return static function ( $message, $title, $args ) use ( &$status ): void {
				$status = $args['response'] ?? 200;
				throw new RuntimeException( 'native-quick-view-complete' );
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $handler );
		add_filter( 'wp_die_handler', $handler );

		try {
			$_POST    = [
				'security'   => wp_create_nonce( 'essential-addons-elementor' ),
				'product_id' => $id,
				'page_id'    => 1,
				'widget_id'  => 'example',
			];
			$_REQUEST = $_POST;
			$output   = $this->dispatch( $hook );
			self::assertSame( 200, $status );
			self::assertStringContainsString( 'PRIVATE-QUICK-VIEW-MARKER', $output );

			update_option(
				'hcaptcha_settings',
				[
					'protect_content' => [ 'on' ],
					'protected_urls'  => $rule,
				]
			);
			hcaptcha()->settings()->refresh_settings();
			$subject->init();
			$status = 0;
			$output = $this->dispatch( $hook );
			$denied = json_decode( $output, true );
			self::assertFalse( $denied['success'] );
			self::assertSame( 'hcaptcha_content_protected', $denied['data'][0]['code'] );
			self::assertStringNotContainsString( 'PRIVATE-QUICK-VIEW-MARKER', $output );

			$session = 'v1.' . str_repeat( 'a', 64 );
			$this->set_protected_property( $subject, 'resource_scope', $rule );
			$_COOKIE['hcaptcha_content_protection_session'] = $session;
			$_COOKIE['hcaptcha_content_protection']         = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
			$status = 0;
			$output = $this->dispatch( $hook );
			self::assertSame( 200, $status );
			self::assertStringContainsString( 'PRIVATE-QUICK-VIEW-MARKER', $output );
		} finally {
			$_POST    = $before_post;
			$_REQUEST = $before_request;
			unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $handler );
			remove_filter( 'wp_die_handler', $handler );
			if ( null === $previous ) {
				unset( $GLOBALS['wp_filter'][ $hook ] );
			} else {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact hook state captured by the fixture.
				$GLOBALS['wp_filter'][ $hook ] = $previous;
			}
		}
	}

	/**
	 * Dispatch the native AJAX callback and capture its ordinary terminal response.
	 *
	 * @param string $hook AJAX action.
	 * @return string
	 * @throws RuntimeException When the native renderer fails before its terminal response.
	 */
	private function dispatch( string $hook ): string {
		ob_start();
		try {
			do_action( $hook );
		} catch ( RuntimeException $exception ) {
			if ( 'native-quick-view-complete' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			$output = (string) ob_get_clean();
		}

		return $output;
	}
}
