// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Classified Listing', () => {
	beforeEach( () => {
		global.wp = { hooks: { addFilter: jest.fn() } };
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};
		document.body.innerHTML = `
			<form id="rtcl-login-form" class="rtcl-login-form">
				<textarea name="h-captcha-response">login</textarea>
			</form>
			<form id="rtcl-register-form" class="rtcl-register-form">
				<textarea name="h-captcha-response">register</textarea>
			</form>
			<form id="rtcl-contact-form" class="rtcl-contact-form">
				<textarea name="h-captcha-response">contact</textarea>
			</form>
			<form id="rtcl-report-abuse-form">
				<textarea name="h-captcha-response">report</textarea>
			</form>
			<form id="rtcl-post-form">
				<textarea name="h-captcha-response">listing</textarea>
				<button type="submit">Submit</button>
			</form>
			<form id="rtcl-fb-extra-form">
				<textarea name="h-captcha-response">builder</textarea>
			</form>
		`;

		require( '../../../assets/js/hcaptcha-classified-listing.js' );
	} );

	test( 'leaves retry handling to the native AJAX listing form', () => {
		const [ , , filter ] = wp.hooks.addFilter.mock.calls.find( ( [ hook ] ) => hook === 'hcaptcha.ajaxSubmitButton' );

		expect( filter( false, document.querySelector( '#rtcl-post-form button' ) ) ).toBe( true );
		expect( filter( false, document.createElement( 'button' ) ) ).toBe( false );
	} );

	afterEach( () => {
		$( document ).off( 'ajaxComplete' );
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete global.wp;
		document.body.innerHTML = '';
		jest.resetModules();
	} );

	test( 'treats the builder and its captcha as one form for interaction only', () => {
		const [ hook, , filter ] = wp.hooks.addFilter.mock.calls[ 0 ];
		const selector = 'form, div.other-form';

		expect( hook ).toBe( 'hcaptcha.formSelector' );
		expect( filter( selector, false ) ).toBe( selector );
		expect( filter( selector, true ) ).toBe(
			'form:not(#rtcl-form-builder-container form), div.other-form, #rtcl-form-builder-container',
		);
	} );

	test.each( [
		[ 'rtcl_login_request', '#rtcl-login-form' ],
		[ 'rtcl_registration_request', '#rtcl-register-form' ],
		[ 'rtcl_public_send_contact_email', '#rtcl-contact-form' ],
		[ 'rtcl_public_report_abuse', '#rtcl-report-abuse-form' ],
		[ 'rtcl_post_new_listing', '#rtcl-post-form' ],
		[ 'rtcl_update_listing', '#rtcl-fb-extra-form' ],
	] )( 'refreshes tokens after %s', ( action, selector ) => {
		const data = new FormData();
		data.append( 'action', action );

		$( document ).trigger( 'ajaxComplete', [ {}, { data } ] );

		const form = document.querySelector( selector );

		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( '[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'ignores unrelated ajax requests', () => {
		const data = new FormData();
		data.append( 'action', 'other_action' );

		$( document ).trigger( 'ajaxComplete', [ {}, { data } ] );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );
} );
