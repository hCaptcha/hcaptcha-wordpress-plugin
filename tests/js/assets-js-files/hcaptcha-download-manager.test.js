// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

describe( 'hCaptcha Download Manager', () => {
	const complete = ( data ) => $( document ).trigger( 'ajaxComplete', [ {}, { data } ] );

	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = `
			<form id="loginform"><input name="wpdm_login[log]"></form>
			<form id="registerform"><input name="wpdm_reg[user_login]"></form>`;
		global.jQuery = $;
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = { getToken: jest.fn() };

		require( '../../../assets/js/hcaptcha-download-manager.js' );
	} );

	afterEach( () => {
		$( document ).off( 'ajaxComplete' );
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete global.jQuery;
		document.body.innerHTML = '';
	} );

	test( 'renews the challenge after an answer to the registration', () => {
		const form = document.getElementById( 'registerform' );

		// The form plugin of jQuery serializes the fields.
		complete( $.param( { wpdm_reg: { user_login: 'taken' } } ) );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );

		complete( new FormData( form ) );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 2 );

		// Set Minimum Time is off.
		delete window.hCaptchaFST;
		complete( new FormData( form ) );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 3 );
	} );

	test( 'ignores other requests', () => {
		complete( undefined );
		complete( { action: 'heartbeat' } );
		complete( $.param( { wpdm_login: { log: 'user' } } ) );

		document.getElementById( 'registerform' ).remove();
		complete( $.param( { wpdm_reg: { user_login: 'taken' } } ) );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );
} );
