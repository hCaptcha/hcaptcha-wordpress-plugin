<?php
/**
 * EasyDigitalDownloadsTestCase class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\EasyDigitalDownloads;

use EDD\Database\Tables\Customer_Email_Addresses;
use EDD\Database\Tables\Customers;
use EDD\Database\Tables\Orders;
use EDD\Database\Tables\Sessions;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;

/**
 * Shared setup for tests that load the native Easy Digital Downloads plugin.
 */
abstract class EasyDigitalDownloadsTestCase extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'easy-digital-downloads/easy-digital-downloads.php';

	/**
	 * Replay EDD's deferred bootstrap after test setup.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'plugins_loaded' ];

	/**
	 * Restore plugin callbacks after WordPress resets test hooks.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Whether this process has initialized the temporary EDD tables.
	 *
	 * @var bool
	 */
	private static bool $tables_ready = false;

	/**
	 * EDD loads the Stripe callbacks only once, whichever test loads the plugin first.
	 */
	protected function before_load_test_plugins(): void {
		add_filter(
			'edd_get_option_stripe_elements_mode',
			static function () {
				return 'card-elements';
			}
		);
	}

	/**
	 * Prepare the tables used by native checkout, registration and account recovery.
	 */
	public function setUp(): void {
		parent::setUp();

		// WordPress creates temporary tables that survive rollbacks but are invisible to SHOW TABLES.
		if ( self::$tables_ready ) {
			return;
		}

		foreach ( [ new Sessions(), new Customers(), new Customer_Email_Addresses(), new Orders() ] as $table ) {
			if ( ! $table->exists() ) {
				self::assertTrue( $table->create(), 'Could not create ' . get_class( $table ) );
			}
		}

		self::$tables_ready = true;
	}
}
