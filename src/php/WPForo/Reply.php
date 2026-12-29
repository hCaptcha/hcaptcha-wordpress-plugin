<?php
/**
 * The Reply class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

/**
 * Class Reply.
 */
class Reply extends Base {
	/** Native validation before a reply is edited. */
	protected const EDIT_HOOK = 'wpforo_edit_post_data_filter';

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_wpforo_reply';

	/**
	 * Nonce name.
	 */
	protected const NAME = 'hcaptcha_wpforo_reply_nonce';

	/**
	 * Add captcha hook.
	 */
	public const ADD_CAPTCHA_HOOK = 'wpforo_reply_form_buttons_hook';

	/**
	 * Verify hook.
	 */
	protected const VERIFY_HOOK = 'wpforo_add_post_data_filter';
}
