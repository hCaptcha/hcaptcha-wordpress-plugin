<?php
/**
 * Notification class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Admin;

use ElementorPro\Plugin;

/**
 * Class Notifications.
 *
 * Show notifications in the admin.
 */
class Notifications extends NotificationsBase {

	/**
	 * Admin script handle.
	 */
	public const HANDLE = 'hcaptcha-notifications';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaNotificationsObject';

	/**
	 * Dismiss notification ajax action.
	 */
	public const DISMISS_NOTIFICATION_ACTION = 'hcaptcha-dismiss-notification';

	/**
	 * Reset notifications ajax action.
	 */
	public const RESET_NOTIFICATIONS_ACTION = 'hcaptcha-reset-notifications';

	/**
	 * Dismissed user meta.
	 */
	public const HCAPTCHA_DISMISSED_META_KEY = 'hcaptcha_dismissed';

	/**
	 * Notifications.
	 *
	 * @var array
	 */
	protected array $notifications = [];

	/**
	 * Init class.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->init_hooks();
	}

	/**
	 * Init class hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
		add_action( 'wp_ajax_' . self::DISMISS_NOTIFICATION_ACTION, [ $this, 'dismiss_notification' ] );
		add_action( 'wp_ajax_' . self::RESET_NOTIFICATIONS_ACTION, [ $this, 'reset_notifications' ] );
	}

	/**
	 * Get notifications.
	 *
	 * @return array
	 * @noinspection HtmlUnknownTarget
	 */
	protected function get_notifications(): array {
		$settings  = hcaptcha()->settings();
		$urls      = $this->prepare_urls();
		$has_stats = $settings->is_on( 'statistics' );

		$notifications = [
			'register'            => [
				'title'       => __( 'Set up hCaptcha', 'hcaptcha-for-forms-and-more' ),
				'message'     => sprintf(
					/* translators: %s: Link to create an hCaptcha account. */
					__( 'To use the plugin, %s and get your keys. Then select Live mode below and enter your keys.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
						esc_url( $urls['register'] ),
						esc_html__( 'create an hCaptcha account', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'      => [
					'url'    => $urls['onboarding'],
					'text'   => __( 'Show Setup Wizard', 'hcaptcha-for-forms-and-more' ),
					'target' => '_self',
				],
				'notice_type' => 'warning',
				'dismissible' => false,
			],
			'pro-free-trial'      => [
				'title'   => __( 'Try Pro for free', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: hCaptcha Pro link, 2: dashboard link. */
					__( 'Want low friction and custom themes? %1$s is for you. %2$s, no credit card required.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['pro'],
						__( 'hCaptcha Pro', 'hcaptcha-for-forms-and-more' )
					),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['dashboard'],
						__( 'Start a free trial in your dashboard', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'  => $urls['pro'],
					'text' => __( 'Try Pro', 'hcaptcha-for-forms-and-more' ),
				],
			],
			'post-leadership'     => [
				'title'   => __( 'hCaptcha\'s Leadership', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'hCaptcha Named a Technology Leader in Bot Management: 2023 SPARK Matrix™', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['post_leadership'],
					'text' => __( 'Read post', 'hcaptcha-for-forms-and-more' ),
				],
			],
			'please-rate'         => [
				'title'   => __( 'Rate hCaptcha plugin', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: plugin name, 2: wp.org review link with stars, 3: wp.org review link with text. */
					__( 'Please rate %1$s %2$s on %3$s. Thank you!', 'hcaptcha-for-forms-and-more' ),
					'<strong>' . $settings->get_plugin_name() . '</strong>',
					sprintf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer">★★★★★</a>',
						$urls['rate']
					),
					sprintf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer">WordPress.org</a>',
						$urls['rate']
					)
				),
				'button'  => [
					'url'  => $urls['rate'],
					'text' => __( 'Rate', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 3.8.0.
			'search-integrations' => [
				'title'   => __( 'Search on Integrations page', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'You can search for plugin an themes on the Integrations page.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['search_integrations'],
					'text' => __( 'Start search', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 3.9.0.
			'enterprise-support'  => [
				'title'   => __( 'Support for Enterprise features', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'The hCaptcha plugin commenced support for Enterprise features. Solve your fraud and abuse problem today.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['enterprise_features'],
					'text' => __( 'Get started', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.0.0.
			'statistics'          => [
				'title'   => __( 'Events statistics and Forms admin page', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: statistics switch link, 2: the 'forms' page link. */
					__( '%1$s events statistics and %2$s how your forms are used.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['statistics'],
						__( 'Turn on', 'hcaptcha-for-forms-and-more' )
					),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['forms'],
						__( 'see', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'  => $urls['statistics'],
					'text' => __( 'Turn on stats', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.0.0.
			'events_page'         => [
				'title'   => __( 'Events admin page', 'hcaptcha-for-forms-and-more' ),
				'message' => $this->get_events_message( $urls ),
				'button'  => [
					'url'  => $has_stats ? $urls['dashboard'] : $urls['statistics'],
					'text' => $has_stats ? __( 'Upgrade to Pro', 'hcaptcha-for-forms-and-more' ) : __( 'Turn on stats', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.0.0.
			'force'               => [
				'title'   => __( 'Force hCaptcha', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Force hCaptcha check before submitting the form and simplify the user experience.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['force'],
					'text' => __( 'Turn on force', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.2.0.
			'auto-activation'     => [
				'title'   => __( 'Activation of dependent plugins', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Automatic activation of dependent plugins on the Integrations page. Try to activate Elementor or Woo Wishlists.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['integrations'],
					'text' => __( 'Try auto-activation', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.4.0.
			'admin-elementor'     => [
				'title'   => __( 'Add hCaptcha to Elementor Pro Form', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Add hCaptcha to Elementor Pro Form in the Elementor admin editor.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'      => $urls['elementor_edit_form'],
					'text'     => __( 'See an example', 'hcaptcha-for-forms-and-more' ),
					'lightbox' => true,
				],
			],
			// Added in 4.12.0.
			'passive-mode'        => [
				'title'   => __( 'Friction-free “No CAPTCHA” & 99.9% passive modes', 'hcaptcha-for-forms-and-more' ),
				'message' => $this->get_passive_mode_message( $urls ),
				'button'  => [
					'url'      => $urls['passive_mode_demo'],
					'text'     => __( 'See an example', 'hcaptcha-for-forms-and-more' ),
					'lightbox' => true,
				],
			],
			// Added in 4.13.0.
			'protect-content'     => [
				'title'   => __( 'Protect Site Content', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: the protect switch link, 2: Pro link. */
					__( '%1$s selected site URLs from bots with hCaptcha. Works best with %2$s 99.9%% passive mode.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['protect_content'],
						__( 'Protect', 'hcaptcha-for-forms-and-more' )
					),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['dashboard'],
						__( 'Pro', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'      => $urls['protect_content_demo'],
					'text'     => __( 'See an example', 'hcaptcha-for-forms-and-more' ),
					'lightbox' => true,
				],
			],
			// Added in 4.18.0.
			'antispam-token'      => [
				'title'   => __( 'Anti-Spam Token', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: the submit time switch link. */
					__( 'Add minimum form %1$s for bot detection before processing hCaptcha.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['token'],
						__( 'submit time', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'  => $urls['token'],
					'text' => __( 'Turn on minimum submit time', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.18.0.
			'antispam-honeypot'   => [
				'title'   => __( 'Anti-Spam Honeypot', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: the honeypot switch link. */
					__( 'Add a hidden %1$s field for bot detection before processing hCaptcha.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['honeypot'],
						__( 'honeypot', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'  => $urls['honeypot'],
					'text' => __( 'Turn on honeypot', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.21.0.
			'ai-abilities'        => [
				'title'   => __( 'AI-ready security actions', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Selected hCaptcha features are now available via the WordPress Abilities API for automation and AI-driven threat response. WordPress 6.9 is required.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['ai_abilities'],
					'text' => __( 'Read documentation', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.23.0.
			'export-import'       => [
				'title'   => __( 'Settings Export and Import', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Export and import plugin settings from the Tools page, WP-CLI, or the WordPress Abilities API.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['tools'],
					'text' => __( 'Open tools', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.25.0.
			'migration-wizard'    => [
				'title'   => __( 'Migration Wizard', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'Easily migrate from reCAPTCHA or Cloudflare Turnstile to hCaptcha. The Migration Wizard scans your site and applies changes in one click.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['migration_wizard'],
					'text' => __( 'Open wizard', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 4.27.0.
			'trusted-ip-headers'  => [
				'title'   => __( 'Trusted IP Headers', 'hcaptcha-for-forms-and-more' ),
				'message' => sprintf(
				/* translators: 1: Trusted IP Headers settings link. */
					__( 'Choose which proxy or CDN IP headers hCaptcha can trust in %1$s.', 'hcaptcha-for-forms-and-more' ),
					sprintf(
						'<a href="%1$s" target="_blank">%2$s</a>',
						$urls['trusted_ip_headers'],
						__( 'Anti-Spam settings', 'hcaptcha-for-forms-and-more' )
					)
				),
				'button'  => [
					'url'  => $urls['trusted_ip_headers'],
					'text' => __( 'Review headers', 'hcaptcha-for-forms-and-more' ),
				],
			],
			// Added in 5.5.0.
			'rest-api-protection' => [
				'title'   => __( 'Unique REST API Protection', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'hCaptcha now protects selected content in WordPress REST responses and search, verifies native REST comments, and blocks REST post-password attempts when the corresponding protections are enabled. No other plugin in our October 2026 review of the 10 most-installed WordPress.org plugins tagged captcha offered all three.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $urls['protect_content'],
					'text' => __( 'Configure Content Protection', 'hcaptcha-for-forms-and-more' ),
				],
			],
		];

		$notifications = $this->select_active_notifications( $notifications );

		// Added in 4.4.0.
		return array_merge( $notifications, $this->cf7_admin_notification() );
	}

	/**
	 * Describe the remaining steps for viewing events.
	 *
	 * @param array $urls Notification links.
	 */
	private function get_events_message( array $urls ): string {
		$settings = hcaptcha()->settings();
		$link     = '<a href="%s" target="_blank">%s</a>';

		if ( $settings->is_pro() || $settings->is_on( 'statistics' ) ) {
			$action = $settings->is_pro()
				? sprintf( $link, $urls['statistics'], __( 'Turn on statistics', 'hcaptcha-for-forms-and-more' ) )
				: sprintf( $link, $urls['dashboard'], __( 'Upgrade to Pro', 'hcaptcha-for-forms-and-more' ) );

			/* translators: %s: Link to turn on statistics or upgrade to Pro. */
			return sprintf( __( '%s to view recorded form events.', 'hcaptcha-for-forms-and-more' ), $action );
		}

		return sprintf(
			/* translators: 1: Statistics switch link, 2: Pro link, 3: Events page link. */
			__( '%1$s events statistics and %2$s to %3$s retained statistics on form events.', 'hcaptcha-for-forms-and-more' ),
			sprintf( $link, $urls['statistics'], __( 'Turn on', 'hcaptcha-for-forms-and-more' ) ),
			sprintf( $link, $urls['dashboard'], __( 'upgrade to Pro', 'hcaptcha-for-forms-and-more' ) ),
			sprintf( $link, $urls['events'], __( 'see', 'hcaptcha-for-forms-and-more' ) )
		);
	}

	/**
	 * Describe the remaining steps for passive mode.
	 *
	 * @param array $urls Notification links.
	 */
	private function get_passive_mode_message( array $urls ): string {
		$settings = hcaptcha()->settings();
		$link     = '<a href="%s" target="_blank">%s</a>';
		$upgrade  = sprintf( $link, $urls['dashboard'], __( 'Upgrade to Pro', 'hcaptcha-for-forms-and-more' ) );
		$size     = sprintf( $link, $urls['size'], __( 'Invisible Size', 'hcaptcha-for-forms-and-more' ) );

		if ( $settings->is_pro() ) {
			/* translators: %s: Widget size link. */
			return sprintf( __( 'Select %s to use passive mode without a visible widget.', 'hcaptcha-for-forms-and-more' ), $size );
		}

		if ( $settings->is( 'size', 'invisible' ) ) {
			/* translators: %s: Upgrade link. */
			return sprintf( __( '%s to use passive mode with your invisible widget.', 'hcaptcha-for-forms-and-more' ), $upgrade );
		}

		return sprintf(
			/* translators: 1: Pro link, 2: Size select link. */
			__( '%1$s and use %2$s. The hCaptcha widget will not appear, and the Challenge popup will be shown only to bots.', 'hcaptcha-for-forms-and-more' ),
			$upgrade,
			$size
		);
	}

	/**
	 * Contact Form 7 admin notification.
	 *
	 * @return array
	 */
	private function cf7_admin_notification(): array {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return [];
		}

		// Get the latest CF7 form.
		$args      = [
			'post_type'      => 'wpcf7_contact_form',
			'posts_per_page' => 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];
		$cf7_forms = get_posts( $args );

		if ( empty( $cf7_forms ) ) {
			return [];
		}

		$form_id = $cf7_forms[0]->ID;
		$live    = hcaptcha()->settings()->is( 'cf7_status', 'live' );

		return [
			'admin-cf7' => [
				'title'   => __( 'Live form in Contact Form 7 admin', 'hcaptcha-for-forms-and-more' ),
				'message' => __( 'With the hCaptcha plugin, you can see a live form on the form edit admin page.', 'hcaptcha-for-forms-and-more' ),
				'button'  => [
					'url'  => $live
						? admin_url( "?page=wpcf7&post=$form_id&action=edit#postbox-container-live" )
						: $this->prepare_urls()['integrations'] . '#cf7_status_3',
					'text' => $live
						? __( 'Use live form', 'hcaptcha-for-forms-and-more' )
						: __( 'Enable live form', 'hcaptcha-for-forms-and-more' ),
				],
			],
		];
	}

	/**
	 * Show notifications.
	 *
	 * @param bool $setup_only Whether to show only the setup notification.
	 *
	 * @return void
	 */
	public function show( bool $setup_only = false ): void {
		$notifications = $this->get_visible_notifications( $setup_only );

		if ( ! $notifications ) {
			return;
		}

		?>
		<div id="hcaptcha-notifications" class="<?php echo esc_attr( $setup_only ? 'hcaptcha-setup-notice' : '' ); ?>">
			<div id="hcaptcha-notifications-header">
				<?php esc_html_e( 'Notifications', 'hcaptcha-for-forms-and-more' ); ?>
			</div>
			<?php

			/**
			 * Filter whether to shuffle notifications.
			 *
			 * @param bool $shuffle Whether to shuffle notifications.
			 */
			$shuffle = (bool) apply_filters( 'hcap_shuffle_notifications', true );

			if ( $shuffle ) {
				$notifications = $this->shuffle_assoc( $notifications );
				$notifications = $this->make_key_first( $notifications, 'register' );
			} else {
				$notifications = array_reverse( $notifications );
			}

			foreach ( $notifications as $id => $notification ) {
				$notification    = $this->validate_notification( (array) $notification );
				$title           = $notification['title'];
				$message         = $notification['message'];
				$button_url      = $notification['button']['url'];
				$button_text     = $notification['button']['text'];
				$button_lightbox = $notification['button']['lightbox'];
				$button_target   = $notification['button']['target'];
				$notice_type     = $notification['notice_type'];
				$dismissible     = $notification['dismissible'];

				$lightbox_class = $button_lightbox ? ' hcaptcha-lightbox' : '';
				ob_start();

				?>
				<div class="hcaptcha-notification-buttons hidden">
					<?php

					if ( $button_url && $button_text ) {
						?>
						<a
								href="<?php echo esc_url( $button_url ); ?>"
								class="button button-primary <?php echo esc_attr( $lightbox_class ); ?>"
								target="<?php echo esc_attr( $button_target ); ?>">
							<?php echo esc_html( $button_text ); ?>
						</a>
						<?php
					}

					?>
				</div>
				<?php

				$button = ob_get_clean();

				// We need the 'inline' class below to prevent moving the 'notice' div after h2 by common.js script in WP Core.
				?>
				<div
						class="hcaptcha-notification notice notice-<?php echo esc_attr( $notice_type ); ?><?php echo esc_attr( $dismissible ? ' is-dismissible' : '' ); ?> inline"
						data-id="<?php echo esc_attr( $id ); ?>">
					<div class="hcaptcha-notification-title">
						<?php echo esc_html( $title ); ?>
					</div>
					<p><?php echo wp_kses_post( $message ); ?></p>
					<?php echo wp_kses_post( $button ); ?>
				</div>
				<?php
			}

			$next_disabled = count( $notifications ) === 1 ? 'disabled' : '';

			?>
			<div id="hcaptcha-notifications-footer">
				<div id="hcaptcha-navigation">
					<span>
						<span id="hcaptcha-navigation-page">1</span>
						<?php esc_html_e( 'of', 'hcaptcha-for-forms-and-more' ); ?>
						<span id="hcaptcha-navigation-pages"><?php echo count( $notifications ); ?></span>
					</span>
					<button type="button" class="prev button disabled" aria-label="<?php esc_attr_e( 'Previous notification', 'hcaptcha-for-forms-and-more' ); ?>" disabled></button>
					<button type="button" class="next button <?php echo esc_attr( $next_disabled ); ?>" aria-label="<?php esc_attr_e( 'Next notification', 'hcaptcha-for-forms-and-more' ); ?>"<?php disabled( 1, count( $notifications ) ); ?>></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get the notifications to display on the current screen.
	 *
	 * @param bool $setup_only Whether to show only the setup notification.
	 *
	 * @return array
	 */
	private function get_visible_notifications( bool $setup_only ): array {
		$notifications = $this->get_notifications();

		if ( $setup_only ) {
			return array_intersect_key( $notifications, [ 'register' => true ] );
		}

		$user    = wp_get_current_user();
		$user_id = $user->ID ?? 0;

		// phpcs:ignore Generic.Commenting.DocComment.MissingShort
		$dismissed = get_user_meta( $user_id, self::HCAPTCHA_DISMISSED_META_KEY, true ) ?: [];

		return array_diff_key( $notifications, array_flip( $dismissed ) );
	}

	/**
	 * Whether the current user has dismissed an active notification.
	 *
	 * @return bool
	 */
	public function has_dismissed_notifications(): bool {
		$user      = wp_get_current_user();
		$dismissed = get_user_meta( $user->ID ?? 0, self::HCAPTCHA_DISMISSED_META_KEY, true );

		if ( ! is_array( $dismissed ) || ! $dismissed ) {
			return false;
		}

		$notifications = $this->get_notifications();

		foreach ( $dismissed as $id ) {
			if ( is_string( $id ) && isset( $notifications[ $id ] ) && ( $notifications[ $id ]['dismissible'] ?? true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue class scripts.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/notifications$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		wp_localize_script(
			self::HANDLE,
			self::OBJECT,
			[
				'ajaxUrl'                   => admin_url( 'admin-ajax.php' ),
				'dismissNotificationAction' => self::DISMISS_NOTIFICATION_ACTION,
				'dismissNotificationNonce'  => wp_create_nonce( self::DISMISS_NOTIFICATION_ACTION ),
				'dismissNotificationError'  => __( 'Error dismissing notification.', 'hcaptcha-for-forms-and-more' ),
				'resetNotificationAction'   => self::RESET_NOTIFICATIONS_ACTION,
				'resetNotificationNonce'    => wp_create_nonce( self::RESET_NOTIFICATIONS_ACTION ),
			]
		);

		wp_enqueue_style(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/notifications$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);
	}

	/**
	 * Ajax action to dismiss notification.
	 *
	 * @return void
	 */
	public function dismiss_notification(): void {
		// Run a security check.
		if ( ! check_ajax_referer( self::DISMISS_NOTIFICATION_ACTION, 'nonce', false ) ) {
			wp_send_json_error( esc_html__( 'Your session has expired. Please reload the page.', 'hcaptcha-for-forms-and-more' ) );
		}

		// Check for permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'You are not allowed to perform this action.', 'hcaptcha-for-forms-and-more' ) );
		}

		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';

		if ( ! $this->update_dismissed( $id ) ) {
			wp_send_json_error( esc_html__( 'Error dismissing notification.', 'hcaptcha-for-forms-and-more' ) );
		}

		wp_send_json_success();
	}

	/**
	 * Update dismissed notifications.
	 *
	 * @param string $id Notification id.
	 *
	 * @return bool
	 */
	private function update_dismissed( string $id ): bool {
		if ( ! $id ) {
			return false;
		}

		$user    = wp_get_current_user();
		$user_id = $user->ID ?? 0;

		$dismissed = get_user_meta( $user_id, self::HCAPTCHA_DISMISSED_META_KEY, true ) ?: [];

		if ( in_array( $id, $dismissed, true ) ) {
			return false;
		}

		$dismissed[] = $id;

		return (bool) update_user_meta( $user_id, self::HCAPTCHA_DISMISSED_META_KEY, $dismissed );
	}

	/**
	 * Ajax action to reset notifications.
	 *
	 * @return void
	 */
	public function reset_notifications(): void {
		// Run a security check.
		if ( ! check_ajax_referer( self::RESET_NOTIFICATIONS_ACTION, 'nonce', false ) ) {
			wp_send_json_error( esc_html__( 'Your session has expired. Please reload the page.', 'hcaptcha-for-forms-and-more' ) );
		}

		// Check for permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'You are not allowed to perform this action.', 'hcaptcha-for-forms-and-more' ) );
		}

		if ( ! $this->remove_dismissed() ) {
			wp_send_json_error( esc_html__( 'Error removing dismissed notifications.', 'hcaptcha-for-forms-and-more' ) );
		}

		ob_start();
		$this->show();

		wp_send_json_success( wp_kses_post( ob_get_clean() ) );
	}

	/**
	 * Remove the dismissed status for all notifications.
	 *
	 * @return bool
	 */
	private function remove_dismissed(): bool {
		$user    = wp_get_current_user();
		$user_id = $user->ID ?? 0;

		return delete_user_meta( $user_id, self::HCAPTCHA_DISMISSED_META_KEY );
	}

	/**
	 * Shuffle array retaining its keys.
	 *
	 * @param array $arr Array.
	 *
	 * @return array
	 */
	private function shuffle_assoc( array $arr ): array {
		$new_arr = [];
		$keys    = array_keys( $arr );

		shuffle( $keys );

		foreach ( $keys as $key ) {
			$new_arr[ $key ] = $arr[ $key ];
		}

		return $new_arr;
	}

	/**
	 * Make a key the first element in an associative array.
	 *
	 * @param array  $arr An array.
	 * @param string $key Key.
	 *
	 * @return array
	 */
	protected function make_key_first( array $arr, string $key ): array {
		if ( ! array_key_exists( $key, $arr ) ) {
			return $arr;
		}

		// Remove the key-value pair from the original array.
		$value = $arr[ $key ];
		unset( $arr[ $key ] );

		// Merge the key-value pair back into the array at the beginning.
		return array_merge( [ $key => $value ], $arr );
	}

	/**
	 * Validate notification.
	 *
	 * @param array $notification Notification.
	 *
	 * @return mixed
	 */
	private function validate_notification( array $notification ): array {
		$notification['title']              = $notification['title'] ?: '';
		$notification['message']            = $notification['message'] ?? '';
		$notification['button']['url']      = $notification['button']['url'] ?? '';
		$notification['button']['text']     = $notification['button']['text'] ?? '';
		$notification['button']['lightbox'] = $notification['button']['lightbox'] ?? '';
		$notification['button']['target']   = $notification['button']['target'] ?? '_blank';
		$notification['notice_type']        = $notification['notice_type'] ?? 'info';
		$notification['dismissible']        = $notification['dismissible'] ?? true;

		return $notification;
	}

	/**
	 * Select active notifications.
	 *
	 * @param array $notifications Notifications.
	 *
	 * @return array
	 */
	private function select_active_notifications( array $notifications ): array {
		$settings = hcaptcha()->settings();

		// Key: option name, value: notification id.
		$settings_map = [
			'statistics'          => 'statistics',
			'force'               => 'force',
			'protect_content'     => 'protect-content',
			'antispam'            => 'antispam',
			'set_min_submit_time' => 'antispam-token',
			'honeypot'            => 'antispam-honeypot',
		];

		foreach ( $settings_map as $option => $notification_id ) {
			if ( $settings->is_on( $option ) ) {
				unset( $notifications[ $notification_id ] );
			}
		}

		if ( ! empty( $settings->get( 'site_key' ) ) && ! empty( $settings->get( 'secret_key' ) ) ) {
			unset( $notifications['register'] );
		}

		if ( $settings->is_pro() ) {
			unset( $notifications['pro-free-trial'] );
		}

		if ( $settings->is_pro() && $settings->is_on( 'statistics' ) ) {
			unset( $notifications['events_page'] );
		}

		if ( ! class_exists( Plugin::class, false ) ) {
			unset( $notifications['admin-elementor'] );
		}

		if ( $settings->is_pro() && $settings->is( 'size', 'invisible' ) ) {
			unset( $notifications['passive-mode'] );
		}

		return $notifications;
	}
}
