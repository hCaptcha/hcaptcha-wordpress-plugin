<?php
/**
 * Native hCaptcha settings notices for supported integrations.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Admin;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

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
	 * @param string|mixed $hook_suffix Current admin screen hook.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook_suffix ): void {
		// The parent menu prefix can be translated, but the settings page slug is stable.
		$page = explode( '_page_', (string) $hook_suffix, 2 )[1] ?? '';

		if ( ! in_array( $page, [ 'cr-reviews-settings', 'awsm-jobs-settings', 'password-protected', 'passster-settings' ], true ) ) {
			return;
		}

		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			return;
		}

		$tab          = Request::filter_input( INPUT_GET, 'tab' );
		$integrations = [
			'customerReviews'    => 'cr-reviews-settings' === $page && 'forms' === $tab && $settings->is( 'customer_reviews_status', 'review' ),
			'customerReviewsQna' => 'cr-reviews-settings' === $page && 'qna' === $tab && $settings->is( 'customer_reviews_status', 'q&a' ),
			'jobOpenings'        => 'awsm-jobs-settings' === $page && 'form' === $tab && $settings->is( 'wp_job_openings_status', 'form' ),
			'passwordProtected'  => 'password-protected' === $page && 'security' === $tab &&
				in_array( Request::filter_input( INPUT_GET, 'sub-tab' ), [ '', 'all-captchas' ], true ) && $settings->is( 'password_protected_status', 'protect' ),
			'passster'           => 'passster-settings' === $page && $settings->is( 'passster_status', 'protect' ),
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
