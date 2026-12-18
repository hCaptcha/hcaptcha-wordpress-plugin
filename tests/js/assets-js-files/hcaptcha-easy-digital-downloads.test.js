// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

describe( 'hCaptcha Easy Digital Downloads', () => {
	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<textarea name="h-captcha-response">hcaptcha-token</textarea>
				<textarea name="g-recaptcha-response">recaptcha-token</textarea>
				<input type="hidden" name="hcap_fst_token" value="fst-token">
			</form>
		`;
		global.jQuery = $;
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		delete window.hCaptchaEasyDigitalDownloads;

		require( '../../../assets/js/hcaptcha-easy-digital-downloads.js' );
	} );

	afterEach( () => {
		$( document.body ).off( 'edd_checkout_error' );
		delete window.hCaptchaEasyDigitalDownloads;
		delete window.edd_global_vars;
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete global.jQuery;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'resets hCaptcha and refreshes FST after a checkout error', () => {
		$( document.body ).trigger( 'edd_checkout_error' );

		const form = document.getElementById( 'edd_purchase_form' );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( 'textarea[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( form.querySelector( 'textarea[name="g-recaptcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'refreshes FST when the checkout form is no longer present', () => {
		document.body.innerHTML = '';

		$( document.body ).trigger( 'edd_checkout_error' );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'resets hCaptcha when FST is disabled', () => {
		delete window.hCaptchaFST;

		expect( () => {
			$( document.body ).trigger( 'edd_checkout_error' );
		} ).not.toThrow();
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'adds checkout login proof to the EDD AJAX request', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<input name="hcap_fst_token" value="timing-token">
				<input name="hcap_hp_abc" value="">
				<fieldset id="edd_login_fields">
					<input name="hcaptcha-widget-id" value="signed-id">
					<input name="hcaptcha_easy_digital_downloads_login_nonce" value="nonce">
					<input name="hcap_hp_sig" value="honeypot-signature">
					<textarea name="h-captcha-response">captcha-token</textarea>
				</fieldset>
			</form>
		`;
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login&edd_user_login=test-user',
		};
		const jqXHR = { done: jest.fn() };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );

		const data = new URLSearchParams( options.data );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed-id' );
		expect( data.get( 'hcaptcha_easy_digital_downloads_login_nonce' ) ).toBe( 'nonce' );
		expect( data.get( 'hcap_hp_sig' ) ).toBe( 'honeypot-signature' );
		expect( data.get( 'hcap_hp_abc' ) ).toBe( '' );
		expect( data.get( 'hcap_fst_token' ) ).toBe( 'timing-token' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'captcha-token' );
		expect( jqXHR.done ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'resets the checkout login challenge after a rejected attempt', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = '<form id="edd_purchase_form"><fieldset id="edd_login_fields"><input name="hcaptcha-widget-id" value="signed-id"><textarea name="h-captcha-response">captcha-token</textarea></fieldset></form>';
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login',
		};
		let callback;
		const jqXHR = { done: jest.fn( ( handler ) => {
			callback = handler;
		} ) };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );
		callback( '<div class="edd_errors">Rejected</div>' );

		const form = document.getElementById( 'edd_purchase_form' );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( 'textarea[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'uses the existing checkout challenge when checkout protection is enabled', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<fieldset id="edd_login_fields"></fieldset>
				<input name="hcaptcha-widget-id" value="checkout-id">
				<textarea name="h-captcha-response">checkout-token</textarea>
			</form>
		`;
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login',
		};
		let callback;
		const jqXHR = { done: jest.fn( ( handler ) => {
			callback = handler;
		} ) };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );
		const data = new URLSearchParams( options.data );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'checkout-id' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'checkout-token' );

		callback( '<div class="edd_errors">Rejected</div>' );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.getElementById( 'edd_purchase_form' ) );
	} );

	test( 'does not send checkout proof to another AJAX destination', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		const options = {
			url: 'https://other.example/ajax',
			data: 'action=edd_process_checkout_login',
		};
		const jqXHR = { done: jest.fn() };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );

		expect( options.data ).toBe( 'action=edd_process_checkout_login' );
		expect( jqXHR.done ).not.toHaveBeenCalled();
	} );
} );
