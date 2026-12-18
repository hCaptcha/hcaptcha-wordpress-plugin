// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import jquery from 'jquery';

// Set up global jQuery for the script under test
global.jQuery = jquery;
global.$ = jquery;

// Import the script to test
require( '../../../assets/js/hcaptcha-elementor-pro' );

describe( 'Elementor Frontend hCaptcha', () => {
	beforeEach( () => {
		window.fetch = jest.fn().mockResolvedValue( { ok: true } );
		delete window.hCaptchaAtomicFormFetchWrapped;
		window.hCaptchaReset = jest.fn();
		delete window.hCaptchaFST;
		document.body.innerHTML = '';

		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		// Ensure elementorFrontend is defined so hCaptchaElementorPro does not early-return
		global.elementorFrontend = {};

		// Reset possible global callback
		window.hCaptchaBindEvents = jest.fn();
	} );

	test( 'registers wp filters with correct arguments when elementorFrontend is present', () => {
		// Call entry function (normally invoked on jQuery ready)
		window.hCaptchaElementorPro();

		expect( wp.hooks.addFilter ).toHaveBeenCalledTimes( 2 );
		expect( wp.hooks.addFilter ).toHaveBeenCalledWith(
			'hcaptcha.params',
			'hcaptcha',
			expect.any( Function ),
		);
		expect( wp.hooks.addFilter ).toHaveBeenCalledWith(
			'hcaptcha.ajaxSubmitButton',
			'hcaptcha',
			expect.any( Function ),
		);
	} );

	test( 'marks Elementor form submit buttons as Ajax buttons', () => {
		const form = document.createElement( 'form' );
		const submitButton = document.createElement( 'button' );
		const otherButton = document.createElement( 'button' );

		form.classList.add( 'elementor-form' );
		form.appendChild( submitButton );
		window.hCaptchaElementorPro();

		const ajaxSubmitButtonFilter = wp.hooks.addFilter.mock.calls.find(
			( call ) => call[ 0 ] === 'hcaptcha.ajaxSubmitButton',
		)[ 2 ];

		expect( ajaxSubmitButtonFilter( false, submitButton ) ).toBe( true );
		expect( ajaxSubmitButtonFilter( false, otherButton ) ).toBe( false );
		expect( ajaxSubmitButtonFilter( true, otherButton ) ).toBe( true );
	} );

	test( 'marks Atomic Form submit buttons as Ajax buttons', () => {
		const form = document.createElement( 'form' );
		const submitButton = document.createElement( 'button' );
		form.dataset.eType = 'e-form';
		form.appendChild( submitButton );
		window.hCaptchaElementorPro();

		const ajaxSubmitButtonFilter = wp.hooks.addFilter.mock.calls.find(
			( call ) => call[ 0 ] === 'hcaptcha.ajaxSubmitButton',
		)[ 2 ];

		expect( ajaxSubmitButtonFilter( false, submitButton ) ).toBe( true );
	} );

	test( 'adds hCaptcha proof only to the matching Atomic Form request', async () => {
		const form = document.createElement( 'form' );
		form.dataset.eType = 'e-form';
		form.dataset.id = 'form-1';
		form.innerHTML = '<div data-hcaptcha-atomic-widget="true">' +
			'<h-captcha class="h-captcha"></h-captcha>' +
			'<textarea name="h-captcha-response">proof</textarea>' +
			'<input name="hcaptcha-widget-id" value="signed-id">' +
			'<input name="hcap_hp_sig" value="signature">' +
			'<input name="hcap_fst_token" value="timing">' +
			'<input name="hcap_hp_random" value="">' +
			'</div>';
		document.body.appendChild( form );
		window.hCaptchaFST = {
			getToken: jest.fn().mockImplementation( () => {
				form.querySelector( '[name="hcap_fst_token"]' ).value = 'fresh-timing';
				return Promise.resolve();
			} ),
		};

		const originalFetch = window.fetch;
		window.hCaptchaElementorPro();

		const payload = new FormData();
		payload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		payload.set( 'form_id', 'form-1' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: payload } );

		expect( originalFetch ).toHaveBeenCalledTimes( 1 );
		expect( payload.get( 'h-captcha-response' ) ).toBe( 'proof' );
		expect( payload.get( 'hcaptcha-widget-id' ) ).toBe( 'signed-id' );
		expect( payload.get( 'hcap_hp_sig' ) ).toBe( 'signature' );
		expect( payload.get( 'hcap_fst_token' ) ).toBe( 'timing' );
		expect( payload.has( 'hcap_hp_random' ) ).toBe( true );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form.querySelector( '.h-captcha' ) );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );

		const nextPayload = new FormData();
		nextPayload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		nextPayload.set( 'form_id', 'form-1' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: nextPayload } );

		expect( nextPayload.get( 'hcap_fst_token' ) ).toBe( 'fresh-timing' );

		const otherPayload = new FormData();
		otherPayload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		otherPayload.set( 'form_id', 'form-2' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: otherPayload } );

		expect( otherPayload.has( 'h-captcha-response' ) ).toBe( false );

		originalFetch.mockRejectedValueOnce( new Error( 'offline' ) );
		const failedPayload = new FormData();
		failedPayload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		failedPayload.set( 'form_id', 'form-1' );

		await expect( window.fetch( '/admin-ajax.php', { method: 'POST', body: failedPayload } ) )
			.rejects.toThrow( 'offline' );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 3 );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 3 );
	} );

	test( 'keeps the hCaptcha error until the next response without flashing the default message', async () => {
		const form = document.createElement( 'form' );
		form.dataset.eType = 'e-form';
		form.dataset.id = 'form-1';
		form.innerHTML = '<div data-hcaptcha-atomic-widget="true"><h-captcha class="h-captcha"></h-captcha></div>' +
			'<div data-e-type="e-form-error-message"><p><strong>Original</strong> message</p></div>';
		document.body.appendChild( form );

		const paragraph = form.querySelector( '[data-e-type="e-form-error-message"] p' );
		const originalStrong = paragraph.querySelector( 'strong' );
		const nativeFetch = window.fetch;
		nativeFetch.mockResolvedValueOnce( {
			ok: true,
			clone: () => ( {
				json: () => Promise.resolve( { success: false, data: { message: 'Please complete the hCaptcha.' } } ),
			} ),
		} );
		window.hCaptchaElementorPro();

		const payload = new FormData();
		payload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		payload.set( 'form_id', 'form-1' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: payload } );
		await Promise.resolve();

		expect( paragraph.textContent ).toBe( 'Please complete the hCaptcha.' );

		let resolveSuccess;
		nativeFetch.mockImplementationOnce( () => new Promise( ( resolve ) => {
			resolveSuccess = resolve;
		} ) );
		const pendingSubmission = window.fetch( '/admin-ajax.php', { method: 'POST', body: payload } );

		expect( paragraph.textContent ).toBe( 'Please complete the hCaptcha.' );
		resolveSuccess( {
			ok: true,
			clone: () => ( { json: () => Promise.resolve( { success: true } ) } ),
		} );
		await pendingSubmission;
		await Promise.resolve();

		expect( paragraph.textContent ).toBe( 'Please complete the hCaptcha.' );

		nativeFetch.mockResolvedValueOnce( {
			ok: true,
			clone: () => ( { json: () => Promise.resolve( { success: false } ) } ),
		} );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: payload } );
		await Promise.resolve();

		expect( paragraph.textContent ).toBe( 'Original message' );
		expect( paragraph.querySelector( 'strong' ) ).toBe( originalStrong );
	} );

	test( 'uses the submitted widget ID when Atomic Form instances share a form ID', async () => {
		for ( const [ widgetId, proof ] of [ [ 'first-widget', 'first-proof' ], [ 'second-widget', 'second-proof' ] ] ) {
			const form = document.createElement( 'form' );
			form.dataset.eType = 'e-form';
			form.dataset.id = 'shared-form';
			form.innerHTML = '<div data-hcaptcha-atomic-widget="true"><div class="h-captcha"></div>' +
				`<input name="hcaptcha-widget-id" value="${ widgetId }">` +
				`<textarea name="h-captcha-response">${ proof }</textarea></div>`;
			document.body.appendChild( form );
		}
		const forms = document.querySelectorAll( 'form[data-e-type="e-form"]' );
		const originalFetch = window.fetch;
		window.hCaptchaElementorPro();

		const payload = new FormData();
		payload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		payload.set( 'form_id', 'shared-form' );
		payload.set( 'hcaptcha-widget-id', 'second-widget' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: payload } );

		expect( originalFetch ).toHaveBeenCalledTimes( 1 );
		expect( payload.get( 'h-captcha-response' ) ).toBe( 'second-proof' );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( forms[ 1 ].querySelector( '.h-captcha' ) );

		const ambiguousPayload = new FormData();
		ambiguousPayload.set( 'action', 'elementor_pro_atomic_forms_send_form' );
		ambiguousPayload.set( 'form_id', 'shared-form' );
		await window.fetch( '/admin-ajax.php', { method: 'POST', body: ambiguousPayload } );
		expect( ambiguousPayload.has( 'h-captcha-response' ) ).toBe( false );
	} );

	test( 'triggers hCaptchaBindEvents on ajaxSuccess for Elementor Pro form submission', () => {
		// Fire jQuery ajaxSuccess with matching action
		const fakeXhr = {};
		const settings = { data: 'action=elementor_pro_forms_send_form&foo=bar' };
		jquery( document ).trigger( 'ajaxSuccess', [ fakeXhr, settings ] );

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );
} );
