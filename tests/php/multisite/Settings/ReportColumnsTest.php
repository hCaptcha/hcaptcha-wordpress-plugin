<?php
/**
 * ReportColumnsTest class file.
 *
 * @package HCaptchaTests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Admin\Events\EventsTable;
use HCaptcha\Admin\Events\FormsTable;
use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Check the network screen and load hook used by each report.
 */
class ReportColumnsTest extends WPTestCase {

	/**
	 * Network screens have a suffix that the load hook does not have.
	 *
	 * @param string $table_class Report table class.
	 * @param string $hook        Plugin page hook.
	 * @param int    $expected    Number of configurable columns.
	 *
	 * @dataProvider report_provider
	 */
	public function test_network_columns( string $table_class, string $hook, int $expected ): void {
		set_current_screen( $hook . '-network' );

		try {
			$table = new $table_class( $hook );
			self::assertSame( 10, has_action( 'load-' . $hook, [ $table, 'add_screen_option' ] ) );

			ob_start();
			get_current_screen()->render_list_table_columns_preferences();
			$html = ob_get_clean();

			self::assertSame( $expected, substr_count( $html, 'hide-column-tog' ) );
		} finally {
			set_current_screen( 'front' );
		}
	}

	/**
	 * Report table cases.
	 *
	 * @return array
	 */
	public function report_provider(): array {
		return [
			[ FormsTable::class, 'hcaptcha_page_hcaptcha-forms', 2 ],
			[ EventsTable::class, 'hcaptcha_page_hcaptcha-events', 5 ],
		];
	}
}
