<?php
/**
 * SurfaceMapping class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard;

/**
 * Class SurfaceMapping.
 *
 * Maps normalized surface identifiers to hCaptcha integration settings.
 */
class SurfaceMapping {

	/**
	 * Surface-to-hCaptcha mapping.
	 *
	 * Each entry: surface_id => [ option_key, option_value, label ].
	 *
	 * @var array
	 */
	private const MAP = [
		// WordPress core.
		'wp_comment'                 => [ 'wp_status', 'comment', 'WordPress Comment' ],
		'wp_login'                   => [ 'wp_status', 'login', 'WordPress Login' ],
		'wp_lost_password'           => [ 'wp_status', 'lost_pass', 'WordPress Lost Password' ],
		'wp_password_protected'      => [ 'wp_status', 'password_protected', 'WordPress Post/Page Password' ],
		'wp_register'                => [ 'wp_status', 'register', 'WordPress Register' ],
		'wp_signup'                  => [ 'wp_status', 'signup', 'WordPress Signup' ],

		// ACF Extended.
		'acfe_form'                  => [ 'acfe_status', 'form', 'ACF Extended' ],
		// Affiliates.
		'affiliates_login'           => [ 'affiliates_status', 'login', 'Affiliates Login' ],
		'affiliates_register'        => [ 'affiliates_status', 'register', 'Affiliates Register' ],
		// Asgaros Forum.
		'asgaros_form'               => [ 'asgaros_status', 'form', 'Asgaros Forum' ],
		// Avada.
		'avada_form'                 => [ 'avada_status', 'form', 'Avada Form' ],
		'avada_login'                => [ 'avada_status', 'login', 'Avada Login' ],
		'avada_lost_password'        => [ 'avada_status', 'lost_pass', 'Avada Lost Password' ],
		'avada_register'             => [ 'avada_status', 'register', 'Avada Register' ],
		// Back In Stock Notifier.
		'back_in_stock_form'         => [ 'back_in_stock_notifier_status', 'form', 'Back In Stock Notifier' ],
		// bbPress.
		'bbpress_login'              => [ 'bbp_status', 'login', 'bbPress Login' ],
		'bbpress_lost_password'      => [ 'bbp_status', 'lost_pass', 'bbPress Lost Password' ],
		'bbpress_new_topic'          => [ 'bbp_status', 'new_topic', 'bbPress New Topic' ],
		'bbpress_register'           => [ 'bbp_status', 'register', 'bbPress Register' ],
		'bbpress_reply'              => [ 'bbp_status', 'reply', 'bbPress Reply' ],

		// BuddyPress.
		'buddypress_create_group'    => [ 'bp_status', 'create_group', 'BuddyPress Create Group' ],
		'buddypress_registration'    => [ 'bp_status', 'registration', 'BuddyPress Register' ],

		// Beaver Builder.
		'beaver_builder_contact'     => [ 'beaver_builder_status', 'contact', 'Beaver Builder Contact Form' ],
		'beaver_builder_login'       => [ 'beaver_builder_status', 'login', 'Beaver Builder Login' ],
		'beaver_builder_subscribe'   => [ 'beaver_builder_status', 'subscribe', 'Beaver Builder Subscribe' ],
		// Blocksy.
		'blocksy_newsletter'         => [ 'blocksy_status', 'newsletter_subscribe', 'Blocksy Newsletter' ],
		'blocksy_product_review'     => [ 'blocksy_status', 'product_review', 'Blocksy Product Review' ],
		'blocksy_waitlist'           => [ 'blocksy_status', 'waitlist', 'Blocksy Waitlist' ],
		// Brizy.
		'brizy_form'                 => [ 'brizy_status', 'form', 'Brizy Form' ],

		// Contact Form 7.
		'cf7_form'                   => [ 'cf7_status', 'form', 'Contact Form 7 Auto' ],
		'cf7_embed'                  => [ 'cf7_status', 'embed', 'Contact Form 7 Embed' ],
		'cf7_replace_rsc'            => [ 'cf7_status', 'replace_rsc', 'Contact Form 7 Really Simple CAPTCHA' ],
		'cf7_live'                   => [ 'cf7_status', 'live', 'Contact Form 7 Live Form' ],
		// Classified Listing.
		'classified_contact'         => [ 'classified_listing_status', 'contact', 'Classified Listing Contact' ],
		'classified_login'           => [ 'classified_listing_status', 'login', 'Classified Listing Login' ],
		'classified_lost_password'   => [ 'classified_listing_status', 'lost_pass', 'Classified Listing Lost Password' ],
		'classified_register'        => [ 'classified_listing_status', 'register', 'Classified Listing Register' ],
		'classified_listing'         => [ 'classified_listing_status', 'listing', 'Classified Listing New Listing' ],
		'classified_report_abuse'    => [ 'classified_listing_status', 'report_abuse', 'Classified Listing Report Abuse' ],

		// CoBlocks.
		'coblocks_form'              => [ 'coblocks_status', 'form', 'CoBlocks' ],
		// Colorlib Login Customizer.
		'colorlib_login'             => [ 'colorlib_customizer_status', 'login', 'Colorlib Login' ],
		'colorlib_lost_password'     => [ 'colorlib_customizer_status', 'lost_pass', 'Colorlib Lost Password' ],
		'colorlib_register'          => [ 'colorlib_customizer_status', 'register', 'Colorlib Register' ],
		// Customer Reviews for WooCommerce.
		'customer_reviews_qa'        => [ 'customer_reviews_status', 'q&a', 'Customer Reviews Q&A' ],
		'customer_reviews_review'    => [ 'customer_reviews_status', 'review', 'Customer Reviews Review' ],
		// Divi theme and builder.
		'divi_comment'               => [ 'divi_status', 'comment', 'Divi Comment' ],
		'divi_contact'               => [ 'divi_status', 'contact', 'Divi Contact' ],
		'divi_email_optin'           => [ 'divi_status', 'email_optin', 'Divi Email Optin' ],
		'divi_login'                 => [ 'divi_status', 'login', 'Divi Login' ],
		'divi_builder_comment'       => [ 'divi_builder_status', 'comment', 'Divi Builder Comment' ],
		'divi_builder_contact'       => [ 'divi_builder_status', 'contact', 'Divi Builder Contact' ],
		'divi_builder_email_optin'   => [ 'divi_builder_status', 'email_optin', 'Divi Builder Email Optin' ],
		'divi_builder_login'         => [ 'divi_builder_status', 'login', 'Divi Builder Login' ],
		// Extra theme.
		'extra_comment'              => [ 'extra_status', 'comment', 'Extra Comment' ],
		'extra_contact'              => [ 'extra_status', 'contact', 'Extra Contact' ],
		'extra_email_optin'          => [ 'extra_status', 'email_optin', 'Extra Email Optin' ],
		'extra_login'                => [ 'extra_status', 'login', 'Extra Login' ],

		// Download Manager.
		'download_manager_button'    => [ 'download_manager_status', 'button', 'Download Manager Button' ],
		'download_manager_login'     => [ 'download_manager_status', 'login', 'Download Manager Login' ],
		'download_manager_register'  => [ 'download_manager_status', 'register', 'Download Manager Register' ],

		// Easy Digital Downloads.
		'edd_checkout'               => [ 'easy_digital_downloads_status', 'checkout', 'Easy Digital Downloads Checkout' ],
		'edd_login'                  => [ 'easy_digital_downloads_status', 'login', 'Easy Digital Downloads Login' ],
		'edd_lost_password'          => [ 'easy_digital_downloads_status', 'lost_pass', 'Easy Digital Downloads Lost Password' ],
		'edd_register'               => [ 'easy_digital_downloads_status', 'register', 'Easy Digital Downloads Register' ],

		// Elementor Pro.
		'elementor_form'             => [ 'elementor_pro_status', 'form', 'Elementor Pro Form' ],
		'elementor_login'            => [ 'elementor_pro_status', 'login', 'Elementor Pro Login' ],
		// Events Manager.
		'events_manager_booking'     => [ 'events_manager_status', 'booking', 'Events Manager Booking' ],
		// Essential Addons for Elementor.
		'essential_addons_login'     => [ 'essential_addons_status', 'login', 'Essential Addons Login' ],
		'essential_addons_register'  => [ 'essential_addons_status', 'register', 'Essential Addons Register' ],
		'essential_addons_lost_pass' => [ 'essential_addons_status', 'lost_pass', 'Essential Addons Lost Password' ],

		// Essential Blocks.
		'essential_blocks_form'      => [ 'essential_blocks_status', 'form', 'Essential Blocks Form' ],

		// Fluent Forms.
		'fluent_form'                => [ 'fluent_status', 'form', 'Fluent Forms' ],

		// Formidable Forms.
		'formidable_form'            => [ 'formidable_forms_status', 'form', 'Formidable Forms' ],

		// Forminator.
		'forminator_form'            => [ 'forminator_status', 'form', 'Forminator' ],

		// GiveWP.
		'give_wp_form'               => [ 'give_wp_status', 'form', 'GiveWP' ],
		'give_wp_donor_dashboard'    => [ 'give_wp_status', 'donor_dashboard', 'GiveWP Donor Dashboard Email Access' ],

		// Gravity Forms.
		'gravity_form'               => [ 'gravity_status', 'form', 'Gravity Forms Auto' ],
		'gravity_embed'              => [ 'gravity_status', 'embed', 'Gravity Forms Embed' ],
		// HTML Forms.
		'html_forms_form'            => [ 'html_forms_status', 'form', 'HTML Forms' ],
		// Icegram Express.
		'icegram_form'               => [ 'icegram_express_status', 'form', 'Icegram Express' ],

		// Ninja Forms.
		'ninja_form'                 => [ 'ninja_status', 'form', 'Ninja Forms' ],

		// Otter Blocks.
		'otter_form'                 => [ 'otter_status', 'form', 'Otter Blocks' ],

		// Jetpack Forms.
		'jetpack_form'               => [ 'jetpack_status', 'contact', 'Jetpack' ],
		// LearnDash.
		'learndash_login'            => [ 'learn_dash_status', 'login', 'LearnDash Login' ],
		'learndash_lost_password'    => [ 'learn_dash_status', 'lost_pass', 'LearnDash Lost Password' ],
		'learndash_register'         => [ 'learn_dash_status', 'register', 'LearnDash Register' ],
		// LearnPress.
		'learnpress_checkout'        => [ 'learn_press_status', 'checkout', 'LearnPress Checkout' ],
		'learnpress_login'           => [ 'learn_press_status', 'login', 'LearnPress Login' ],
		'learnpress_register'        => [ 'learn_press_status', 'register', 'LearnPress Register' ],
		// Login/Signup Popup.
		'login_popup_login'          => [ 'login_signup_popup_status', 'login', 'Login/Signup Popup Login' ],
		'login_popup_register'       => [ 'login_signup_popup_status', 'register', 'Login/Signup Popup Register' ],
		// Mailchimp.
		'mailchimp_form'             => [ 'mailchimp_status', 'form', 'Mailchimp Form' ],
		// Maintenance.
		'maintenance_login'          => [ 'maintenance_status', 'login', 'Maintenance Login' ],

		// Kadence Forms.
		'kadence_form'               => [ 'kadence_status', 'form', 'Kadence Form' ],
		'kadence_advanced'           => [ 'kadence_status', 'advanced_form', 'Kadence Advanced' ],

		// Mailpoet Forms.
		'mailpoet_form'              => [ 'mailpoet_status', 'form', 'Mailpoet' ],

		// Modern Events Calendar Pro.
		'mec_booking'                => [ 'mec_status', 'booking', 'Modern Events Calendar Booking' ],
		'mec_fes'                    => [ 'mec_status', 'fes', 'Modern Events Calendar Frontend Event Submission' ],

		// MetForm.
		'metform_form'               => [ 'metform_status', 'form', 'MetForm' ],

		// MemberPress.
		'memberpress_login'          => [ 'memberpress_status', 'login', 'MemberPress Login' ],
		'memberpress_lost_password'  => [ 'memberpress_status', 'lost_pass', 'MemberPress Lost Password' ],
		'memberpress_register'       => [ 'memberpress_status', 'register', 'MemberPress Register' ],
		// Passster and Password Protected.
		'passster_protect'           => [ 'passster_status', 'protect', 'Passster Protection' ],
		'password_protected_form'    => [ 'password_protected_status', 'protect', 'Password Protected Form' ],
		// Profile Builder.
		'profile_builder_login'      => [ 'profile_builder_status', 'login', 'Profile Builder Login' ],
		'profile_builder_lost_pass'  => [ 'profile_builder_status', 'lost_pass', 'Profile Builder Lost Password' ],
		'profile_builder_register'   => [ 'profile_builder_status', 'register', 'Profile Builder Register' ],
		// Quform.
		'quform_form'                => [ 'quform_status', 'form', 'Quform Form' ],

		// WooCommerce PayPal Payments.
		'paypal_payments_button'     => [ 'paypal_payments_status', 'button', 'WooCommerce PayPal Payments Button' ],

		// Brevo.
		'sendinblue_form'            => [ 'sendinblue_status', 'form', 'Brevo' ],
		// Simple Download Monitor and Simple Membership.
		'simple_download_form'       => [ 'simple_download_monitor_status', 'form', 'Simple Download Monitor' ],
		'simple_membership_login'    => [ 'simple_membership_status', 'login', 'Simple Membership Login' ],
		'simple_membership_lost'     => [ 'simple_membership_status', 'lost_pass', 'Simple Membership Lost Password' ],
		'simple_membership_register' => [ 'simple_membership_status', 'register', 'Simple Membership Register' ],

		// Spectra.
		'spectra_form'               => [ 'spectra_status', 'form', 'Spectra Form' ],
		// Subscriber.
		'subscriber_form'            => [ 'subscriber_status', 'form', 'Subscriber Form' ],
		// SupportCandy and Theme My Login.
		'supportcandy_form'          => [ 'supportcandy_status', 'form', 'SupportCandy Form' ],
		'supportcandy_login'         => [ 'supportcandy_status', 'login', 'SupportCandy Portal Login' ],
		'supportcandy_register'      => [ 'supportcandy_status', 'register', 'SupportCandy Portal Registration' ],
		'supportcandy_profile'       => [ 'supportcandy_status', 'profile', 'SupportCandy Profile' ],
		'supportcandy_upload'        => [ 'supportcandy_status', 'upload', 'SupportCandy File Upload' ],
		'theme_my_login_login'       => [ 'theme_my_login_status', 'login', 'Theme My Login Login' ],
		'theme_my_login_lost_pass'   => [ 'theme_my_login_status', 'lost_pass', 'Theme My Login Lost Password' ],
		'theme_my_login_register'    => [ 'theme_my_login_status', 'register', 'Theme My Login Register' ],
		'theme_my_login_signup'      => [ 'theme_my_login_status', 'signup', 'Theme My Login Signup' ],

		// Tutor LMS.
		'tutor_login'                => [ 'tutor_status', 'login', 'Tutor LMS Login' ],
		'tutor_checkout'             => [ 'tutor_status', 'checkout', 'Tutor LMS Checkout' ],
		'tutor_lost_password'        => [ 'tutor_status', 'lost_pass', 'Tutor LMS Lost Password' ],
		'tutor_register'             => [ 'tutor_status', 'register', 'Tutor LMS Register' ],
		// Ultimate Addons for Elementor.
		'ultimate_addons_login'      => [ 'ultimate_addons_status', 'login', 'Ultimate Addons Login' ],
		'ultimate_addons_register'   => [ 'ultimate_addons_status', 'register', 'Ultimate Addons Register' ],

		// Ultimate Member.
		'ultimate_member_login'      => [ 'ultimate_member_status', 'login', 'Ultimate Member Login' ],
		'ultimate_member_password'   => [ 'ultimate_member_status', 'lost_pass', 'Ultimate Member Lost Password' ],
		'ultimate_member_register'   => [ 'ultimate_member_status', 'register', 'Ultimate Member Register' ],
		// UsersWP.
		'userswp_forgot'             => [ 'users_wp_status', 'forgot', 'UsersWP Forgot Password' ],
		'userswp_login'              => [ 'users_wp_status', 'login', 'UsersWP Login' ],
		'userswp_register'           => [ 'users_wp_status', 'register', 'UsersWP Register' ],

		// WooCommerce.
		'wc_login'                   => [ 'woocommerce_status', 'login', 'WooCommerce Login' ],
		'wc_register'                => [ 'woocommerce_status', 'register', 'WooCommerce Register' ],
		'wc_checkout'                => [ 'woocommerce_status', 'checkout', 'WooCommerce Checkout' ],
		'wc_lost_password'           => [ 'woocommerce_status', 'lost_pass', 'WooCommerce Lost Password' ],
		'wc_add_payment_method'      => [ 'woocommerce_status', 'add_payment_method', 'WooCommerce Add Payment Method' ],
		'wc_order_tracking'          => [ 'woocommerce_status', 'order_tracking', 'WooCommerce Order Tracking' ],
		'wc_order_withdrawal'        => [ 'woocommerce_status', 'order_withdrawal', 'WooCommerce Order Withdrawal' ],
		'wc_order_pay'               => [ 'woocommerce_status', 'order_pay', 'WooCommerce Pay for Order' ],
		// WooCommerce Germanized and Wishlists.
		'wc_germanized_return'       => [ 'woocommerce_germanized_status', 'return_request', 'WooCommerce Germanized Return Request' ],
		'wc_wishlists_create'        => [ 'woocommerce_wishlists_status', 'create_list', 'WooCommerce Wishlists Create List' ],
		// WP Job Openings.
		'wp_job_openings_form'       => [ 'wp_job_openings_status', 'form', 'WP Job Openings Form' ],

		// Wordfence.
		'wordfence_login'            => [ 'wordfence_status', 'login', 'Wordfence Login' ],

		// WPForms.
		'wpforms_form'               => [ 'wpforms_status', 'form', 'WPForms Auto' ],
		'wpforms_embed'              => [ 'wpforms_status', 'embed', 'WPForms Embed' ],

		// wpDiscuz.
		'wpdiscuz_comment_form'      => [ 'wpdiscuz_status', 'comment_form', 'wpDiscuz Comment Form' ],
		'wpdiscuz_subscribe_form'    => [ 'wpdiscuz_status', 'subscribe_form', 'wpDiscuz Subscribe Form' ],
		// wpForo.
		'wpforo_new_topic'           => [ 'wpforo_status', 'new_topic', 'wpForo New Topic' ],
		'wpforo_reply'               => [ 'wpforo_status', 'reply', 'wpForo Reply' ],
		'wpforo_login'               => [ 'wpforo_status', 'login', 'wpForo Login' ],
		'wpforo_lost_password'       => [ 'wpforo_status', 'lost_pass', 'wpForo Lost Password' ],
		'wpforo_register'            => [ 'wpforo_status', 'register', 'wpForo Register' ],
	];

	/**
	 * Get the mapping for a surface.
	 *
	 * @param string $surface_id Normalized surface identifier.
	 *
	 * @return array|null [ option_key, option_value, label ] or null.
	 */
	public static function get( string $surface_id ): ?array {
		return self::MAP[ $surface_id ] ?? null;
	}

	/**
	 * Check if a surface is supported.
	 *
	 * @param string $surface_id Normalized surface identifier.
	 *
	 * @return bool
	 */
	public static function is_supported( string $surface_id ): bool {
		return isset( self::MAP[ $surface_id ] );
	}

	/**
	 * Get all supported surface IDs.
	 *
	 * @return string[]
	 */
	public static function get_all_surface_ids(): array {
		return array_keys( self::MAP );
	}

	/**
	 * Get the full map.
	 *
	 * @return array
	 */
	public static function get_all(): array {
		return self::MAP;
	}
}
