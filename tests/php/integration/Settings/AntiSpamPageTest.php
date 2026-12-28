<?php
/**
 * AntiSpamPageTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Admin\MaxMindDb;
use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\Settings\AntiSpamPage;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;

/**
 * Test the Anti-Spam settings page with the saved settings.
 *
 * @group settings
 */
class AntiSpamPageTest extends HCaptchaWPTestCase {

	/**
	 * The page does not print the saved MaxMind key, and saving a blank field keeps it.
	 *
	 * @return void
	 */
	public function test_maxmind_key_is_not_printed_and_blank_keeps_it(): void {
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( PluginSettingsBase::OPTION_NAME, [ 'maxmind_key' => 'saved-maxmind-license' ] );
		hcaptcha()->init_hooks();

		$tab = hcaptcha()->settings()->get_tab( AntiSpamPage::class );

		self::assertInstanceOf( AntiSpamPage::class, $tab );

		$field = array_merge(
			[
				'disabled'    => false,
				'placeholder' => '',
			],
			$this->get_protected_property( $tab, 'form_fields' )['maxmind_key'],
			[ 'field_id' => 'maxmind_key' ]
		);

		ob_start();
		$this->set_method_accessibility( $tab, 'print_text_field' )->invoke( $tab, $field );
		$html = (string) ob_get_clean();

		self::assertStringNotContainsString( 'saved-maxmind-license', $html );
		self::assertStringContainsString( 'placeholder="' . str_repeat( '*', 40 ) . '"', $html );
		self::assertStringContainsString( 'value=""', $html );

		$saved = $tab->pre_update_option_filter( [ 'maxmind_key' => '' ], get_option( PluginSettingsBase::OPTION_NAME ) );

		self::assertSame( 'saved-maxmind-license', $saved['maxmind_key'] );

		// The saved key has its own removal control.
		self::assertStringContainsString( 'name="hcaptcha_settings[maxmind_key__remove]"', $html );

		$removed = $tab->pre_update_option_filter(
			[
				'maxmind_key'         => '',
				'maxmind_key__remove' => '1',
			],
			get_option( PluginSettingsBase::OPTION_NAME )
		);

		self::assertSame( '', $removed['maxmind_key'] );
		self::assertArrayNotHasKey( 'maxmind_key__remove', $removed );
	}

	/**
	 * Imports outside the Anti-spam tab synchronize blocklist updates once per change.
	 */
	public function test_import_syncs_disposable_email(): void {
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( PluginSettingsBase::OPTION_NAME, [ 'disposable_email' => [ 'on' ] ] );
		hcaptcha()->init_hooks();

		$loaded   = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$original = $loaded;
		$email    = Mockery::mock( DisposableEmail::class );
		$email->shouldReceive( 'deactivate' )->once()->ordered();
		$email->shouldReceive( 'activate' )->once()->ordered();

		$loaded[ DisposableEmail::class ] = $email;
		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded );

		try {
			$transfer                                = new SettingsTransfer();
			$payload                                 = $transfer->build_export_payload();
			$payload['settings']['disposable_email'] = [];
			self::assertNull( $transfer->apply_import_payload( $payload, false, true ) );
			self::assertNull( $transfer->apply_import_payload( $payload ) );
			self::assertEmpty( get_option( PluginSettingsBase::OPTION_NAME )['disposable_email'] );

			$payload['settings']['disposable_email'] = [ 'on' ];
			self::assertNull( $transfer->apply_import_payload( $payload ) );
			self::assertSame( [ 'on' ], get_option( PluginSettingsBase::OPTION_NAME )['disposable_email'] );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $original );
		}
	}

	/**
	 * An import that changes the MaxMind key loads or stops the database as the Anti-spam tab does.
	 *
	 * @return void
	 */
	public function test_import_changing_maxmind_key_syncs_database(): void {
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( PluginSettingsBase::OPTION_NAME, [ 'maxmind_key' => '' ] );
		hcaptcha()->init_hooks();

		$loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$original       = $loaded_classes;
		$db             = Mockery::mock( MaxMindDb::class );

		$db->shouldReceive( 'activate' )->once()->with( 'imported-maxmind-license' );
		$db->shouldReceive( 'deactivate' )->once();

		$loaded_classes[ MaxMindDb::class ] = $db;

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );

		$transfer = new SettingsTransfer();
		$payload  = $transfer->build_export_payload();

		try {
			$payload['keys'] = [ 'maxmind_key' => 'imported-maxmind-license' ];

			self::assertNull( $transfer->apply_import_payload( $payload, true ) );
			self::assertSame( 'imported-maxmind-license', get_option( PluginSettingsBase::OPTION_NAME )['maxmind_key'] );

			$payload['keys']     = [ 'maxmind_key' => '' ];
			$payload['settings'] = array_merge( $payload['settings'], [ 'theme' => 'dark' ] );

			// The admin form's removal flag cannot override the import opt-in.
			$payload['settings']['maxmind_key__remove'] = '1';
			self::assertNull( $transfer->apply_import_payload( $payload, false ) );
			self::assertSame( 'imported-maxmind-license', get_option( PluginSettingsBase::OPTION_NAME )['maxmind_key'] );
			unset( $payload['settings']['maxmind_key__remove'] );

			self::assertNull( $transfer->apply_import_payload( $payload, true ) );
			self::assertSame( '', get_option( PluginSettingsBase::OPTION_NAME )['maxmind_key'] );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $original );
		}
	}
}
