// noinspection JSUnresolvedReference

import $ from 'jquery';

global.jQuery = $;

describe( 'SupportCandy portal', () => {
	test( 'mounts portal challenges and carries a token into uploads', async () => {
		const ajaxPrefilter = jest.spyOn( $, 'ajaxPrefilter' );
		const NativeMutationObserver = window.MutationObserver;
		let observer;
		const mutationObserver = jest.spyOn( window, 'MutationObserver' ).mockImplementation( function( callback ) {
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
				upload: '<div class="h-captcha"><input name="hcaptcha_support_candy_upload_nonce" value="signed-nonce"><input id="hcap_hp_demo" name="hcap_hp_demo" value=""></div>',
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
		response.value = 'solved-token';
		document.querySelector( '.hcaptcha-support-candy-upload' ).append( response );
		window.wpsc_file_upload( 'file', 'id', 'attachment' );
		await new Promise( ( resolve ) => window.setTimeout( resolve, 350 ) );

		expect( nativeUpload ).toHaveBeenCalledWith( 'file', 'id', 'attachment' );
		jqXHR.always.mock.calls[ 0 ][ 0 ]();
		expect( window.hCaptchaReset ).toHaveBeenCalled();
		observer.disconnect();
		mutationObserver.mockRestore();
		ajaxPrefilter.mockRestore();
	} );
} );
