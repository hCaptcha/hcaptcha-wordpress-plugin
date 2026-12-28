<?php
/**
 * Onboarding Wizard class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Admin;

use HCaptcha\Helpers\Request;
use HCaptcha\Settings\AntiSpamPage;
use HCaptcha\Settings\General;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;

/**
 * Class OnboardingWizard.
 *
 * Guides new users through initial setup on admin settings pages.
 */
class OnboardingWizard {

	/**
	 * Script/style handle.
	 */
	public const HANDLE = 'hcaptcha-onboarding';

	/**
	 * Script localization object name.
	 */
	private const OBJECT = 'HCaptchaOnboardingObject';

	/**
	 * Ajax action to update a wizard step.
	 */
	public const UPDATE_ACTION = 'hcaptcha_onboarding_update';

	/**
	 * GET action to update a wizard step.
	 */
	public const STEP_ACTION = 'hcaptcha_onboarding_step';

	/**
	 * GET action to run onboarding automatic setup.
	 */
	public const AUTO_SETUP_ACTION = 'hcaptcha_onboarding_auto_setup';

	/**
	 * GET parameter to force a specific wizard step.
	 */
	public const STEP_PARAM = 'onboarding';

	/**
	 * GET parameter to continue onboarding automatic setup after saving General settings.
	 */
	public const AUTO_SETUP_PARAM = 'auto-setup';

	/**
	 * GET nonce parameter.
	 */
	public const NONCE_PARAM = 'hcaptcha_onboarding_nonce';

	/**
	 * Option name for the onboarding wizard state.
	 */
	public const OPTION_NAME = 'onboarding_wizard';

	/**
	 * Current admin tab.
	 *
	 * @var PluginSettingsBase
	 */
	private PluginSettingsBase $tab;

	/**
	 * General tab instance.
	 *
	 * @var PluginSettingsBase
	 */
	private PluginSettingsBase $general_tab;

	/**
	 * Anti-Spam tab instance.
	 *
	 * @var PluginSettingsBase
	 */
	private PluginSettingsBase $antispam_tab;

	/**
	 * Integration tab instance.
	 *
	 * @var PluginSettingsBase
	 */
	private PluginSettingsBase $integrations_tab;

	/**
	 * Plugin settings instance.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * OnboardingWizard constructor.
	 *
	 * @param PluginSettingsBase $tab Current admin tab.
	 */
	public function __construct( PluginSettingsBase $tab ) {
		$this->tab = $tab;

		$this->init_hooks();
	}

	/**
	 * Init class hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->settings         = hcaptcha()->settings();
		$this->general_tab      = $this->settings->get_tab( General::class );
		$this->antispam_tab     = $this->settings->get_tab( AntiSpamPage::class );
		$this->integrations_tab = $this->settings->get_tab( Integrations::class );

		$this->init_wizard_state();
	}

	/**
	 * Init class hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'plugins_loaded', [ $this, 'init' ] );

		if ( wp_doing_ajax() ) {
			add_action( 'wp_ajax_' . self::UPDATE_ACTION, [ $this, 'ajax_update' ] );

			return;
		}

		add_action( 'current_screen', [ $this, 'maybe_handle_direct_step' ], 30 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
	}

	/**
	 * If GET parameter wizard=x is provided, set the wizard step and redirect to the proper page.
	 * This allows manual restart/positioning of the onboarding for testing or support.
	 *
	 * @return void
	 */
	public function maybe_handle_direct_step(): void {
		$step = Request::filter_input( INPUT_GET, self::STEP_PARAM );

		if ( ! is_string( $step ) || '' === $step ) {
			return;
		}

		if ( ! self::verify_request( self::STEP_ACTION ) ) {
			return;
		}

		// Accept a numeric step only: onb=1..9.
		$num = (int) $step;

		if ( $num < 1 || $num > 9 ) {
			$num = 1;
		}

		// Persist a step in the main settings option.
		$this->set_wizard_state( 'step ' . $num );

		// Determine the target page by step.
		if ( $num <= 5 ) {
			$target_tab = $this->general_tab;
		} elseif ( $num <= 7 ) {
			$target_tab = $this->antispam_tab;
		} else {
			$target_tab = $this->integrations_tab;
		}

		$url = $this->tab->tab_url( $target_tab );

		$this->redirect_after_direct_step( $url );
	}

	/**
	 * Verify a GET onboarding request.
	 *
	 * @param string $action Nonce action.
	 *
	 * @return bool
	 */
	public static function verify_request( string $action ): bool {
		$tab = hcaptcha()->settings()->get_tab( General::class );

		if ( ! $tab || ! $tab->can_manage_settings() ) {
			return false;
		}

		$nonce = Request::filter_input( INPUT_GET, self::NONCE_PARAM );

		if ( ! is_string( $nonce ) ) {
			return false;
		}

		return (bool) wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Redirect after direct step changes are applied.
	 *
	 * @param string $url Redirect URL.
	 *
	 * @return void
	 */
	protected function redirect_after_direct_step( string $url ): void {
		// @codeCoverageIgnoreStart
		wp_safe_redirect( $url );

		exit;
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Enqueue assets and localize config.
	 */
	public function admin_enqueue_scripts(): void {
		if ( ! $this->tab->is_options_screen() ) {
			return;
		}

		if ( $this->general_tab->is_options_screen() && $this->general_tab->get_active_tab() !== $this->tab ) {
			return;
		}

		$wizard = $this->get_wizard_state();

		// Show the wizard only after the user explicitly starts it.
		if ( ! preg_match( '/^step [1-9]$/', $wizard ) ) {
			return;
		}

		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		$min            = hcap_min_suffix();
		$script_version = constant( 'HCAPTCHA_VERSION' );

		if ( '' === $min ) {
			$script_mtime    = filemtime( constant( 'HCAPTCHA_PATH' ) . '/assets/js/onboarding-wizard.js' );
			$script_version .= false === $script_mtime ? '' : '-' . $script_mtime;
		}

		wp_enqueue_script(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/onboarding-wizard$min.js",
			[ 'jquery', $this->tab::HANDLE ],
			$script_version,
			true
		);

		wp_enqueue_style(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/onboarding-wizard$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);

		$current_step = preg_match( '/^step\s\d+$/', $wizard ) ? $wizard : 'step 1';

		// Selector map.
		$selectors = [
			'general'      => [
				'site_key'            => '#site_key',
				'secret_key'          => '#secret_key',
				'mode'                => 'select[name="hcaptcha_settings[mode]"], input[name="hcaptcha_settings[mode]"]',
				'check_config'        => '#check_config',
				'force'               => '#force_1',
				'honeypot'            => '#honeypot_1',
				'set_min_submit_time' => '#set_min_submit_time_1',
				'antispam_check'      => '#antispam_1',
				'antispam_provider'   => 'select[name="hcaptcha_settings[antispam_provider]"]',
				'save'                => '#hcaptcha-options #submit',
			],
			'antispam'     => [
				'bot_detection' => '.hcaptcha-section-bot-detection+table',
				'save'          => '#hcaptcha-options #submit',
			],
			'integrations' => [
				'integrations_list' => '.hcaptcha-enabled-section+h3+table tr:first-child',
				'save'              => '#hcaptcha-options #submit',
			],
		];

		// Steps text (i18n-ready).
		$steps = [
			1 => __( 'Get your keys at hcaptcha.com', 'hcaptcha-for-forms-and-more' ),
			2 => __( 'Switch Mode to Live', 'hcaptcha-for-forms-and-more' ),
			3 => __( 'Enter keys, solve hCaptcha and Check Config', 'hcaptcha-for-forms-and-more' ),
			4 => __( 'Enable Force (recommended)', 'hcaptcha-for-forms-and-more' ),
			5 => __( 'Save settings', 'hcaptcha-for-forms-and-more' ),
			6 => __( 'Review bot detection options', 'hcaptcha-for-forms-and-more' ),
			7 => __( 'Save settings', 'hcaptcha-for-forms-and-more' ),
			8 => __( 'Enable hCaptcha for installed plugins', 'hcaptcha-for-forms-and-more' ),
			9 => __( 'Save settings', 'hcaptcha-for-forms-and-more' ),
		];

		// Detect which settings page we are on by looking at the body class via the section title echoing into form class.
		if ( $this->tab === $this->integrations_tab ) {
			$page = 'integrations';
		} elseif ( $this->tab === $this->antispam_tab ) {
			$page = 'antispam';
		} else {
			$page = 'general';
		}

		wp_localize_script(
			self::HANDLE,
			self::OBJECT,
			[
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'updateAction'    => self::UPDATE_ACTION,
				'updateNonce'     => wp_create_nonce( self::UPDATE_ACTION ),
				'nonceParam'      => self::NONCE_PARAM,
				'autoSetupNonce'  => wp_create_nonce( self::AUTO_SETUP_ACTION ),
				'autoSetupParam'  => self::AUTO_SETUP_PARAM,
				'page'            => $page,
				'currentStep'     => $current_step,
				'selectors'       => $selectors,
				'steps'           => $steps,
				'signupUrl'       => 'https://www.hcaptcha.com/signup-interstitial/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=sk',
				'generalUrl'      => $settings->tab_url( General::class ),
				'antispamUrl'     => $settings->tab_url( AntiSpamPage::class ),
				'integrationsUrl' => $settings->tab_url( Integrations::class ),
				'stepParam'       => self::STEP_PARAM,
				'stepNonce'       => wp_create_nonce( self::STEP_ACTION ),
				'iconAnimatedUrl' => constant( 'HCAPTCHA_URL' ) . '/assets/images/hcaptcha-icon-animated.svg',
				'videoUrl'        => 'https://youtu.be/khKYehgr8t0',
				'ratingUrl'       => 'https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post',
				'i18n'            => [
					'done'            => __( 'Done', 'hcaptcha-for-forms-and-more' ),
					'unsavedChanges'  => __( 'You have unsaved changes.', 'hcaptcha-for-forms-and-more' ),
					'goToSave'        => __( 'Go to Save settings', 'hcaptcha-for-forms-and-more' ),
					'discardChanges'  => __( 'Leave without saving', 'hcaptcha-for-forms-and-more' ),
					'cancel'          => __( 'Cancel', 'hcaptcha-for-forms-and-more' ),
					'finishError'     => __( 'Could not finish setup. Please try again.', 'hcaptcha-for-forms-and-more' ),
					'choiceTitle'     => __( 'How would you like to continue?', 'hcaptcha-for-forms-and-more' ),
					'choiceBody'      => __( 'Your keys are configured and verified. We can now apply the recommended setup automatically, or you can continue step by step.', 'hcaptcha-for-forms-and-more' ),
					'choiceAutoBody'  => __( 'Automatic setup will enable Force, Honeypot, and minimum submit time, apply available reCAPTCHA migrations, and save your settings.', 'hcaptcha-for-forms-and-more' ),
					'choiceAutoCta'   => __( 'Apply recommended setup automatically', 'hcaptcha-for-forms-and-more' ),
					'choiceManualCta' => __( 'Continue step by step', 'hcaptcha-for-forms-and-more' ),
					'close'           => __( 'Close', 'hcaptcha-for-forms-and-more' ),
					'steps'           => __( 'Onboarding Steps', 'hcaptcha-for-forms-and-more' ),
					'next'            => __( 'Next', 'hcaptcha-for-forms-and-more' ),
					'welcomeTitle'    => __( 'Welcome to hCaptcha for WordPress', 'hcaptcha-for-forms-and-more' ),
					'welcomeBody'     => __( 'The hCaptcha plugin supports 60+ WordPress plugins and themes. This short tour will highlight the key settings so you can get up and running quickly.', 'hcaptcha-for-forms-and-more' ),
					'letsGo'          => __( "Let's Go!", 'hcaptcha-for-forms-and-more' ),
					'sub1'            => __( 'The secret key is shown only once — save it safely.', 'hcaptcha-for-forms-and-more' ),
					'videoCta'        => __( 'Watch a quick setup video', 'hcaptcha-for-forms-and-more' ),
					'videoTitle'      => __( 'Quick Setup Video', 'hcaptcha-for-forms-and-more' ),
					'ratingTitle'     => __( 'Congrats — setup complete!', 'hcaptcha-for-forms-and-more' ),
					'ratingBody'      => __( 'You’ve completed the onboarding wizard. If hCaptcha helps you, please consider leaving a 5‑star review on WordPress.org — your support motivates us to build even more great features. Thank you!', 'hcaptcha-for-forms-and-more' ),
					'ratingCta'       => __( 'Rate hCaptcha on WordPress.org', 'hcaptcha-for-forms-and-more' ),
				],
			]
		);
	}

	/**
	 * AJAX: update a wizard step in a hcaptcha_settings option.
	 */
	public function ajax_update(): void {
		// Security.
		if ( ! check_ajax_referer( self::UPDATE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( esc_html__( 'Your session has expired. Please reload the page.', 'hcaptcha-for-forms-and-more' ) );
		}

		if ( ! $this->tab->can_manage_settings() ) {
			wp_send_json_error( esc_html__( 'You are not allowed to perform this action.', 'hcaptcha-for-forms-and-more' ) );
		}

		$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';

		// Accept values: 'step x' or 'completed'.
		if ( 'completed' !== $value && 1 !== preg_match( '/^step\s\d+$/', $value ) ) {
			wp_send_json_error( esc_html__( 'Bad value', 'hcaptcha-for-forms-and-more' ) );
		}

		$this->set_wizard_state( $value );

		$stored = $this->tab->get_raw_settings()[ self::OPTION_NAME ] ?? '';

		if ( $stored !== $value ) {
			wp_send_json_error( esc_html__( 'Could not save the setup step.', 'hcaptcha-for-forms-and-more' ) );
		}

		wp_send_json_success();
	}

	/**
	 * Init the onboarding wizard state to 'completed' if keys are set.
	 *
	 * @return void
	 */
	private function init_wizard_state(): void {
		$wizard = $this->get_wizard_state();

		if ( $wizard ) {
			return;
		}

		// Get the site and secret key here directly from options.
		$site_key   = $this->settings->get( 'site_key' );
		$secret_key = $this->settings->get( 'secret_key' );

		if ( $site_key && $secret_key ) {
			// Do not run the wizard if the user has already made initial settings.
			$this->set_wizard_state( 'completed' );
		}
	}

	/**
	 * Get the current wizard state from the database.
	 *
	 * @return string
	 */
	private function get_wizard_state(): string {
		return $this->settings->get( self::OPTION_NAME );
	}

	/**
	 * Set the wizard state in the database.
	 *
	 * @param string $state Wizard state.
	 *
	 * @return void
	 */
	private function set_wizard_state( string $state ): void {
		$this->tab->update_option( self::OPTION_NAME, $state );
	}
}
