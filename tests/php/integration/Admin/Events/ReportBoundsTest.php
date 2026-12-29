<?php
/**
 * ReportBoundsTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Admin\Events;

use HCaptcha\Admin\Events\FormsTable;
use HCaptcha\Settings\Integrations;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;

/** Test report output and settings-action bounds. */
class ReportBoundsTest extends HCaptchaWPTestCase {
	/** Preferences are bounded on reads and writes, and fallback cells remain text. */
	public function test_policy_report_bounds(): void {
		$table = new FormsTable( 'hcaptcha-policy-forms' );
		add_filter(
			'hcaptcha_forms_per_page',
			static function (): int {
				return 1000000;
			}
		);
		$method = $this->set_method_accessibility( $table, 'get_items_per_page' );
		self::assertSame( 100, $method->invoke( $table, 'hcaptcha_forms_per_page' ) );
		self::assertSame( 100, $table->set_screen_option( false, 'hcaptcha_forms_per_page', 1000000 ) );
		self::assertSame( 1, $table->set_screen_option( false, 'hcaptcha_forms_per_page', 0 ) );
		self::assertSame( 20, $table->set_screen_option( false, 'hcaptcha_forms_per_page', 20 ) );
		$cell = $this->set_method_accessibility( $table, 'column_default' );
		self::assertSame( '&lt;b&gt;value&lt;/b&gt;', $cell->invoke( $table, (object) [ 'form_id' => '<b>value</b>' ], 'form_id' ) );
	}

	/** An activation-only action must not install a missing dependency. */
	public function test_policy_activation_without_install_consent(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_activation_error' )->andReturn( null );
		$subject->shouldReceive( 'install_plugin' )->never();
		$subject->shouldReceive( 'activate_plugin' )->never();
		$this->set_protected_property( $subject, 'install', false );
		$result = $subject->maybe_activate_plugin( 'hcaptcha-missing-fixture/plugin.php' );
		self::assertWPError( $result );
		self::assertSame( 'plugin_not_installed', $result->get_error_code() );
	}
}
