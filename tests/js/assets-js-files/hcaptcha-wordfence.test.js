// noinspection JSUnresolvedReference

import $ from 'jquery';

describe( 'Wordfence login retry', () => {
	const request = { data: new URLSearchParams( {
		action: 'wordfence_ls_authenticate',
		'hcaptcha-widget-id': 'login',
		'h-captcha-response': 'submitted',
		hcap_fst_token: 'preflight-token',
	} ).toString() };

	beforeAll( () => {
		global.jQuery = $;
		require( '../../../assets/js/hcaptcha-wordfence.js' );
	} );

	beforeEach( () => {
		document.body.innerHTML = [ 'submitted', 'other' ].map( ( token ) => (
			`<form><input name="hcaptcha-widget-id" value="login"><input name="h-captcha-response" value="${ token }"><input name="hcap_fst_token"></form>`
		) ).join( '' );
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = { getToken: jest.fn() };
	} );

	it( 'refreshes only the attempted form after a rejected password', () => {
		$( document ).trigger( 'ajaxComplete', [ { responseJSON: { login: 1 } }, request ] );
		$( document ).trigger( 'ajaxComplete', [ { responseJSON: { error: 'Invalid password' } }, request ] );
		expect( document.forms[ 0 ].elements.namedItem( 'hcap_wordfence_fst_token' ) ).toBeNull();
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.forms[ 0 ] );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the verified response while Wordfence prompts for a second factor', () => {
		const form = document.forms[ 0 ];
		form.elements.hcap_fst_token.value = 'refreshed-while-request-was-in-flight';
		$( document ).trigger( 'ajaxComplete', [ { responseJSON: { login: 1, two_factor_required: true } }, request ] );
		form.elements.hcap_fst_token.value = 'refreshed-while-entering-totp';
		const submission = new FormData( form );
		expect( submission.getAll( 'hcap_wordfence_fst_token' ) ).toEqual( [ 'preflight-token' ] );
		expect( submission.get( 'hcap_fst_token' ) ).toBe( 'refreshed-while-entering-totp' );
		expect( new FormData( document.forms[ 1 ] ).has( 'hcap_wordfence_fst_token' ) ).toBe( false );
		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );
} );
