// noinspection JSUnresolvedReference

import $ from 'jquery';

global.jQuery = $;

describe( 'SupportCandy portal', () => {
	let observer;

	afterEach( () => {
		observer?.disconnect();
		jest.useRealTimers();
		jest.restoreAllMocks();
		delete window.hcaptcha;
		delete window.hCaptchaGetWidgetId;
	} );

	test( 'mounts portal challenges and handles protected and exempt uploads', async () => {
		const ajaxPrefilter = jest.spyOn( $, 'ajaxPrefilter' );
		const NativeMutationObserver = window.MutationObserver;
		jest.spyOn( window, 'MutationObserver' ).mockImplementation( function( callback ) {
			observer = new NativeMutationObserver( callback );
			return observer;
		} );
		const nativeUpload = jest.fn();
		window.wp = { hooks: { addFilter: jest.fn() } };
		window.hCaptchaBindEvents = jest.fn();
		window.hCaptchaReset = jest.fn();
		window.wpsc_file_upload = nativeUpload;
		window.HCaptchaSupportCandyPortal = {
			widgets: {
				login: '<div class="h-captcha">Login</div>',
				register: '<div class="h-captcha">Register</div>',
				profile: '<div class="h-captcha">Profile</div>',
				upload: '<input type="hidden" class="hcaptcha-widget-id" name="hcaptcha-widget-id" value="widget-id">' +
					'<h-captcha class="h-captcha" data-size="normal"></h-captcha>' +
					'<input name="hcaptcha_support_candy_upload_nonce" value="signed-nonce"><input id="hcap_hp_demo" name="hcap_hp_demo" value="">',
			},
		};
		document.body.innerHTML = `
			<form class="wpsc-default-login"><input name="action" value="wpsc_default_login"></form>
			<form class="wpsc-default-login"></form>
			<form class="wpsc-authenticate-registration">
				<button onclick="wpsc_set_default_registration(this)">Sign Up</button>
				<button onclick="window.location.reload()">Cancel</button>
			</form>
			<form class="wpsc-my-profile"></form>
			<div><button class="wpsc-button primary" onclick="wpsc_submit_my_profile(this)">Save Changes</button></div>
			<div class="wpsc-body">
				<form class="wpsc-create-ticket"><input type="file"><div class="h-captcha">Ticket</div></form>
				<div><button id="wpsc-ct-submit" class="wpsc-button primary">Submit</button></div>
			</div>
		`;

		require( '../../../assets/js/hcaptcha-support-candy-portal.js' );

		expect( document.querySelectorAll( 'form.wpsc-default-login .h-captcha' ) ).toHaveLength( 1 );
		expect( document.querySelectorAll( 'form.wpsc-authenticate-registration .h-captcha' ) ).toHaveLength( 1 );
		expect( document.querySelectorAll( 'form.wpsc-my-profile .h-captcha' ) ).toHaveLength( 1 );
		expect( document.querySelectorAll( '.hcaptcha-support-candy-upload .h-captcha' ) ).toHaveLength( 1 );
		const formFilter = window.wp.hooks.addFilter.mock.calls[ 0 ][ 2 ];
		const file = document.querySelector( 'input[type="file"]' );
		const ticket = document.querySelector( '.wpsc-create-ticket' );
		const upload = document.querySelector( '.hcaptcha-support-candy-upload' );
		expect( file.closest( formFilter( 'form', true ) ) ).toBe( ticket );
		expect( upload.matches( formFilter( 'form', false ) ) ).toBe( true );
		expect( ticket.contains( upload ) ).toBe( false );
		expect( document.getElementById( 'wpsc-ct-submit' ).form ).toBe( ticket );
		expect( document.querySelector( 'button[onclick^="wpsc_submit_my_profile"]' ).form )
			.toBe( document.querySelector( '.wpsc-my-profile' ) );
		const [ , , submitSelector ] = window.wp.hooks.addFilter.mock.calls.find(
			( [ hook ] ) => hook === 'hcaptcha.submitButtonSelector',
		);
		const registrationForm = document.querySelector( '.wpsc-authenticate-registration' );
		expect( registrationForm.querySelector( submitSelector( '[type="submit"]' ) )?.textContent ).toBe( 'Sign Up' );
		expect( window.wpsc_file_upload.hCaptchaPatched ).toBe( true );
		const timingToken = document.createElement( 'input' );
		timingToken.name = 'hcap_fst_token';
		timingToken.value = 'timing-token';
		upload.append( timingToken );

		const prefilter = ajaxPrefilter.mock.calls[ 0 ][ 0 ];
		const data = new FormData();
		data.set( 'action', 'wpsc_file_upload' );
		const jqXHR = { always: jest.fn() };

		prefilter( { data }, {}, jqXHR );

		expect( data.get( 'hcaptcha_support_candy_upload_nonce' ) ).toBe( 'signed-nonce' );
		expect( data.has( 'hcap_hp_demo' ) ).toBe( true );
		expect( data.get( 'hcap_fst_token' ) ).toBe( 'timing-token' );
		expect( jqXHR.always ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );

		const response = document.createElement( 'textarea' );
		response.name = 'h-captcha-response';
		upload.querySelector( '.h-captcha' ).append( response );
		window.hCaptchaReset.mockImplementation( () => {
			response.value = '';
		} );
		window.hcaptcha = { execute: jest.fn().mockResolvedValue( {} ) };
		window.hCaptchaGetWidgetId = jest.fn().mockReturnValue( '' );
		const requests = [];
		nativeUpload.mockImplementation( () => {
			const request = $.Deferred();
			requests.push( request );
			prefilter( { data }, {}, request );
		} );
		jest.useFakeTimers();
		window.wpsc_file_upload( 'file', 'id', 'attachment' );
		window.wpsc_file_upload( 'second', 'id', 'attachment' );
		await jest.advanceTimersByTimeAsync( 500 );
		expect( nativeUpload ).not.toHaveBeenCalled();
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();

		response.value = 'solved-token';
		await jest.advanceTimersByTimeAsync( 500 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 1 );
		expect( nativeUpload ).toHaveBeenCalledWith( 'file', 'id', 'attachment' );
		expect( data.get( response.name ) ).toBe( 'solved-token' );
		requests[ 0 ].resolve();
		expect( window.hCaptchaReset ).toHaveBeenCalled();

		upload.querySelector( '.h-captcha' ).dataset.size = 'invisible';
		await jest.advanceTimersByTimeAsync( 250 );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
		window.hCaptchaGetWidgetId.mockReturnValue( 'upload-widget' );
		await jest.advanceTimersByTimeAsync( 500 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 1 );
		response.value = 'second-token';
		await jest.advanceTimersByTimeAsync( 250 );
		expect( data.get( response.name ) ).toBe( 'second-token' );
		expect( nativeUpload ).toHaveBeenNthCalledWith( 2, 'second', 'id', 'attachment' );
		requests[ 1 ].reject();

		window.wpsc_file_upload( 'second', 'id', 'attachment' );
		await jest.advanceTimersByTimeAsync( 250 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 2 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 2 );
		response.value = 'retry-token';
		await jest.advanceTimersByTimeAsync( 250 );
		expect( data.get( response.name ) ).toBe( 'retry-token' );
		expect( nativeUpload ).toHaveBeenNthCalledWith( 3, 'second', 'id', 'attachment' );
		requests[ 2 ].resolve();

		upload.querySelector( '.h-captcha' ).remove();
		window.wpsc_file_upload( 'exempt-file', 'id', 'attachment' );
		await jest.advanceTimersByTimeAsync( 250 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 4 );
		expect( nativeUpload ).toHaveBeenCalledWith( 'exempt-file', 'id', 'attachment' );
		requests[ 3 ].resolve();
	} );
} );
