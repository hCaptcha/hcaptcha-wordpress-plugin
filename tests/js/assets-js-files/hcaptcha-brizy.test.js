// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Brizy', () => {
	let ajaxPrefilterCallback;
	let originalAjaxPrefilter;
	let helperMock;
	let fetchListeners;

	function loadBrizy() {
		jest.resetModules();
		helperMock = {
			installFetchEvents: jest.fn(),
			getHCaptchaData: jest.fn( () => ( {
				'h-captcha-response': 'response-token',
				'hcaptcha-widget-id': 'widget-id',
				hcaptcha_brizy_nonce: 'nonce-value',
				hcap_hp_dynamic: '',
				hcap_hp_sig: 'honeypot-signature',
				hcap_fst_token: 'fst-token',
			} ) ),
		};
		jest.doMock( '../../../assets/js/hcaptcha-helper.js', () => ( {
			helper: helperMock,
		} ) );

		originalAjaxPrefilter = $.ajaxPrefilter;
		$.ajaxPrefilter = jest.fn( ( callback ) => {
			ajaxPrefilterCallback = callback;
		} );

		document.body.innerHTML = '<form class="brz-form"><div class="h-captcha"></div></form>';
		global.wp = { hooks: { addFilter: jest.fn() } };
		window.hCaptchaBindEvents = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		const addListener = jest.spyOn( window, 'addEventListener' );
		require( '../../../assets/js/hcaptcha-brizy.js' );
		fetchListeners = addListener.mock.calls.filter( ( [ name ] ) => name.startsWith( 'hCaptchaFetch:' ) );
	}

	beforeEach( () => {
		ajaxPrefilterCallback = null;
		loadBrizy();
	} );

	afterEach( () => {
		$( document ).off( 'ajaxComplete' );
		fetchListeners.forEach( ( [ name, listener ] ) => window.removeEventListener( name, listener ) );
		$.ajaxPrefilter = originalAjaxPrefilter;
		jest.dontMock( '../../../assets/js/hcaptcha-helper.js' );
		document.body.innerHTML = '';
		delete window.hCaptchaBindEvents;
		delete window.hCaptchaFST;
		delete global.wp;
		jest.restoreAllMocks();
	} );

	test( 'selects Brizy submit buttons without an explicit type', () => {
		const [ hook, , addSelector ] = wp.hooks.addFilter.mock.calls[ 0 ];
		const form = document.querySelector( '.brz-form' );
		form.innerHTML = '<button class="brz-btn-submit">Send</button>';

		expect( hook ).toBe( 'hcaptcha.submitButtonSelector' );
		expect( form.querySelector( addSelector( '[type="submit"]' ) ) ).toBe( form.firstElementChild );
	} );

	test( 'excludes Brizy field wrappers from honeypot placement', () => {
		const [ hook, , filterInputs ] = wp.hooks.addFilter.mock.calls[ 1 ];
		document.body.innerHTML = `
			<form class="brz-form"><div class="brz-forms2__item"><textarea></textarea></div></form>
			<form><input></form>
		`;
		const [ textarea, input ] = document.querySelectorAll( 'textarea, input' );

		expect( hook ).toBe( 'hcaptcha.honeypotInputs' );
		expect( filterInputs( [ textarea, input ] ) ).toEqual( [ input ] );
	} );

	test( 'ignores non-Brizy ajax actions', () => {
		const data = new FormData();

		data.set( 'data', JSON.stringify( [] ) );

		ajaxPrefilterCallback( {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=other_action',
			data,
		} );

		expect( helperMock.getHCaptchaData ).not.toHaveBeenCalled();
		expect( data.get( 'data' ) ).toBe( '[]' );
	} );

	test( 'adds hCaptcha, honeypot, and FST data to Brizy form data', () => {
		const data = new FormData();
		document.querySelector( '.brz-form' ).dataset.hcapBrizyFields = 'signed-fields';

		data.set(
			'data',
			JSON.stringify(
				[
					{
						name: 'email',
						value: 'person@test.test',
						required: true,
					},
				],
			),
		);

		ajaxPrefilterCallback( {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
			data,
		} );

		const fields = JSON.parse( data.get( 'data' ) );

		expect( data.get( 'hcap_brizy_fields' ) ).toBe( 'signed-fields' );
		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith(
			document.querySelector( '.brz-form' ),
			'hcaptcha_brizy_nonce',
		);
		expect( fields ).toEqual(
			[
				{
					name: 'email',
					value: 'person@test.test',
					required: true,
				},
				{
					name: 'h-captcha-response',
					value: 'response-token',
					required: false,
				},
				{
					name: 'hcaptcha-widget-id',
					value: 'widget-id',
					required: false,
				},
				{
					name: 'hcaptcha_brizy_nonce',
					value: 'nonce-value',
					required: false,
				},
				{
					name: 'hcap_hp_dynamic',
					value: '',
					required: false,
				},
				{
					name: 'hcap_hp_sig',
					value: 'honeypot-signature',
					required: false,
				},
				{
					name: 'hcap_fst_token',
					value: 'fst-token',
					required: false,
				},
			],
		);
	} );

	test( 'updates an hCaptcha field already serialized by Brizy', () => {
		const data = new FormData();

		data.set(
			'data',
			JSON.stringify(
				[
					{
						name: 'hcap_fst_token',
						value: 'stale-token',
						required: false,
					},
				],
			),
		);

		ajaxPrefilterCallback( {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
			data,
		} );

		const fields = JSON.parse( data.get( 'data' ) );
		const fstFields = fields.filter( ( field ) => field.name === 'hcap_fst_token' );

		expect( fstFields ).toEqual(
			[
				{
					name: 'hcap_fst_token',
					value: 'fst-token',
					required: false,
				},
			],
		);
	} );

	test( 'refreshes hCaptcha and FST after a Brizy AJAX request', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
		} ] );

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'adds captcha data from the submitted Brizy form to its fetch request', () => {
		document.body.innerHTML = `
			<form class="brz-form" data-brz-form-id="first"><div class="h-captcha"></div></form>
			<form class="brz-form" data-brz-form-id="second"><div class="h-captcha"></div></form>
		`;
		const body = new FormData();
		body.set( 'form_id', 'second' );
		body.set( 'data', '[]' );
		const detail = { args: [ '/wp-admin/admin-ajax.php?action=brizy_submit_form', { body } ] };

		window.dispatchEvent( new CustomEvent( 'hCaptchaFetch:before', { detail } ) );
		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith(
			document.querySelector( '[data-brz-form-id="second"]' ),
			'hcaptcha_brizy_nonce',
		);
		expect( JSON.parse( body.get( 'data' ) ) ).toContainEqual( {
			name: 'h-captcha-response',
			value: 'response-token',
			required: false,
		} );

		window.dispatchEvent( new CustomEvent( 'hCaptchaFetch:complete', { detail } ) );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'uses the submitting Brizy instance even when the widget ID repeats', () => {
		document.body.innerHTML = `
			<form class="brz-form" data-brz-form-id="shared"><div class="h-captcha"></div><input name="hcaptcha-widget-id" value="same"></form>
		`.repeat( 2 );
		const form = document.forms[ 1 ];
		form.dispatchEvent( new Event( 'submit', { bubbles: true } ) );
		const data = new FormData();
		data.set( 'form_id', 'shared' );
		data.set( 'data', JSON.stringify( [ { name: 'hcaptcha-widget-id', value: 'same' } ] ) );
		ajaxPrefilterCallback( { url: '/?action=brizy_submit_form', data } );
		expect( helperMock.getHCaptchaData.mock.calls[ 0 ][ 0 ] ).toBe( form );
	} );

	test( 'selects the submitted widget when Brizy instances share a form ID', () => {
		document.body.innerHTML = `
			<form class="brz-form" data-brz-form-id="shared"><div class="h-captcha"></div><input name="hcaptcha-widget-id" value="first-widget"><button>Send</button></form>
			<form class="brz-form" data-brz-form-id="shared"><div class="h-captcha"></div><input name="hcaptcha-widget-id" value="second-widget"><button>Send</button></form>
		`;
		const forms = document.querySelectorAll( '.brz-form' );
		const body = new FormData();
		body.set( 'form_id', 'shared' );
		body.set( 'data', JSON.stringify( [ { name: 'hcaptcha-widget-id', value: 'second-widget' } ] ) );

		ajaxPrefilterCallback( {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
			data: body,
		} );

		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith( forms[ 1 ], 'hcaptcha_brizy_nonce' );

		helperMock.getHCaptchaData.mockClear();
		forms[ 1 ].querySelector( 'button' ).focus();
		body.set( 'data', '[]' );
		ajaxPrefilterCallback( {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
			data: body,
		} );
		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith( forms[ 1 ], 'hcaptcha_brizy_nonce' );
	} );

	test( 'ignores unrelated AJAX requests', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, {
			url: 'https://test.test/wp-admin/admin-ajax.php?action=other_action',
		} ] );

		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'refreshes hCaptcha when FST is disabled', () => {
		delete window.hCaptchaFST;

		expect( () => {
			$( document ).trigger( 'ajaxComplete', [ {}, {
				url: 'https://test.test/wp-admin/admin-ajax.php?action=brizy_submit_form',
			} ] );
		} ).not.toThrow();
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );
} );
