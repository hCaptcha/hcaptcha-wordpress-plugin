<?php
/**
 * Native hCaptcha settings notices for supported integrations.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Admin;

use HCaptcha\Helpers\HCaptcha;

/**
 * Class NativeSettings.
 */
class NativeSettings {
	/**
	 * Admin script handle.
	 */
	private const HANDLE = 'hcaptcha-admin-native-settings';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

	/**
	 * Enqueue notices only for enabled integrations with native hCaptcha settings.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			return;
		}

		$integrations = [
			'customerReviews'   => $settings->is( 'customer_reviews_status', 'review' ),
			'jobOpenings'       => $settings->is( 'wp_job_openings_status', 'form' ),
			'passwordProtected' => $settings->is( 'password_protected_status', 'protect' ),
			'passster'          => $settings->is( 'passster_status', 'protect' ),
		];

		if ( ! in_array( true, $integrations, true ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . '/assets/js/admin-native-settings.js',
			[],
			HCAPTCHA_VERSION,
			true
		);

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		wp_localize_script(
			self::HANDLE,
			'HCaptchaNativeSettingsObject',
			[
				'integrations'      => $integrations,
				'noticeLabel'       => $notice['label'],
				'noticeDescription' => $notice['description'],
			]
		);
	}
}
