// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Passster', () => {
	let helperMock;
	let requestResponse;
	let ajaxPrefilterCallback;
	let originalAjaxPrefilter;
	let originalFetch;
	let fetchMock;
	let captureClick;

	function loadPassster() {
		jest.resetModules();
		helperMock = {
			addHCaptchaData: jest.fn(),
			getHCaptchaData: jest.fn( () => ( {
				'h-captcha-response': 'captcha-response',
				hcap_fst_token: 'fst-token',
			} ) ),
		};
		jest.doMock( '../../../assets/js/hcaptcha-helper.js', () => ( {
			helper: helperMock,
		} ) );
		requestResponse = jest.fn();
		jest.doMock( '../../../assets/js/hcaptcha-upload.js', () => ( { requestResponse } ) );
		window.wp = {
			hooks: {
				addFilter: jest.fn(),
			},
		};
		global.wp = window.wp;
		originalAjaxPrefilter = $.ajaxPrefilter;
		$.ajaxPrefilter = jest.fn( ( callback ) => {
			ajaxPrefilterCallback = callback;
		} );

		const addListener = jest.spyOn( document, 'addEventListener' );
		require( '../../../assets/js/hcaptcha-passster.js' );
		captureClick = addListener.mock.calls.find( ( [ type, , capture ] ) => type === 'click' && capture )[ 1 ];
	}

	beforeEach( () => {
		document.body.innerHTML = `
			<form id="area-form">
				<div data-area="secret"></div>
				<textarea name="h-captcha-response">response</textarea>
				<button type="button" class="passster-submit">Submit</button>
			</form>
		`;
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};
		originalFetch = window.fetch;
		fetchMock = jest.fn().mockResolvedValue( { ok: true } );
		window.fetch = fetchMock;
		loadPassster();
	} );

	afterEach( () => {
		$( document ).off( 'click ajaxComplete' );
		document.removeEventListener( 'click', captureClick, true );
		$.ajaxPrefilter = originalAjaxPrefilter;
		jest.dontMock( '../../../assets/js/hcaptcha-helper.js' );
		jest.dontMock( '../../../assets/js/hcaptcha-upload.js' );
		delete window.wp;
		delete global.wp;
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		window.fetch = originalFetch;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'marks Passster submit buttons as ajax submit buttons', () => {
		const callback = window.wp.hooks.addFilter.mock.calls[ 0 ][ 2 ];
		const submitButton = document.createElement( 'button' );
		const otherButton = document.createElement( 'button' );

		submitButton.classList.add( 'passster-submit' );

		expect( callback( false, submitButton ) ).toBe( true );
		expect( callback( false, otherButton ) ).toBe( false );
		expect( callback( true, otherButton ) ).toBe( true );
	} );

	test( 'ignores non-string, empty and unrelated AJAX data', () => {
		const emptyOptions = {};

		ajaxPrefilterCallback( emptyOptions );
		for ( const area of [ '', 'New York', '1.2' ] ) {
			const data = 'action=other&area=' + area;
			const request = { data };
			ajaxPrefilterCallback( request );
			expect( request.data ).toBe( data );
		}
		ajaxPrefilterCallback( { data: { area: 'secret' } } );

		expect( helperMock.addHCaptchaData ).not.toHaveBeenCalled();
	} );

	test( 'adds hCaptcha data for the Passster area form', () => {
		const options = {
			data: 'action=validate_input&area=secret',
		};

		ajaxPrefilterCallback( options );

		expect( helperMock.addHCaptchaData ).toHaveBeenCalledWith(
			options,
			'validate_input',
			'hcaptcha_passster_nonce',
			expect.objectContaining( {
				0: document.getElementById( 'area-form' ),
				length: 1,
			} ),
		);
	} );

	test( 'refreshes tokens after a legacy ajax request', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=validate_input&area=secret' } ] );

		const form = document.getElementById( 'area-form' );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( '[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'adds hCaptcha data to REST unlock and refreshes tokens', async () => {
		const button = document.querySelector( '.passster-submit' );
		let requestPromise;

		button.addEventListener( 'click', () => {
			requestPromise = window.fetch( '/wp-json/passster/v1/unlock', {
				method: 'POST',
				body: JSON.stringify( { password: 'bad-password' } ),
			} );
		} );
		button.click();
		document.body.click();

		const response = await requestPromise;

		expect( response ).toEqual( { ok: true } );
		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith(
			document.getElementById( 'area-form' ),
			'hcaptcha_passster_nonce',
		);
		expect( fetchMock ).toHaveBeenCalledTimes( 1 );

		const request = JSON.parse( fetchMock.mock.calls[ 0 ][ 1 ].body );

		expect( request ).toEqual( {
			password: 'bad-password',
			'h-captcha-response': 'captcha-response',
			hcap_fst_token: 'fst-token',
		} );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.getElementById( 'area-form' ) );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'forwards the grant once to the same post on the same origin', async () => {
		document.querySelector( '.passster-submit' ).click();
		fetchMock.mockResolvedValueOnce( { headers: { get: () => 'grant' } } );
		const options = { body: JSON.stringify( { post_id: 12 } ) };
		await window.fetch( '/wp-json/passster/v1/unlock', options );
		await window.fetch( 'https://example.test/wp-json/passster/v1/hash', options );
		await window.fetch( '/wp-json/passster/v1/hash', { body: '{"post_id":13}' } );
		await window.fetch( '/?rest_route=/passster/v1/hash', options );
		await window.fetch( '/wp-json/passster/v1/hash', options );

		expect( fetchMock.mock.calls.slice( 1 ).map( ( [ , request ] ) => JSON.parse( request.body ).hcaptcha_grant ) )
			.toEqual( [ undefined, undefined, 'grant', undefined ] );
	} );

	test( 'asks for a response before it checks the password of an unlock link', async () => {
		document.body.insertAdjacentHTML( 'beforeend', '<div class="hcaptcha-passster-link" hidden></div>' );
		const link = document.querySelector( '.hcaptcha-passster-link' );
		requestResponse.mockResolvedValue( 'link-response' );

		await window.fetch( '/wp-json/passster/v1/hash', { body: JSON.stringify( { password: 'secret', post_id: 12 } ) } );

		expect( requestResponse ).toHaveBeenCalledTimes( 1 );
		expect( requestResponse.mock.calls[ 0 ][ 0 ] ).toBe( link );
		expect( requestResponse.mock.calls[ 0 ][ 1 ].state() ).toBe( 'pending' );
		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith( link, 'hcaptcha_passster_nonce' );
		expect( JSON.parse( fetchMock.mock.calls[ 0 ][ 1 ].body ) ).toEqual( {
			password: 'secret',
			post_id: 12,
			'h-captcha-response': 'link-response',
			hcap_fst_token: 'fst-token',
		} );
	} );

	test.each( [
		[ 'the visitor closes the challenge', () => Promise.reject( 'challenge-closed' ) ],
		[ 'hCaptcha does not load', () => Promise.resolve( '' ) ],
	] )( 'keeps the page with an unlock link when %s', async ( name, result ) => {
		document.body.insertAdjacentHTML( 'beforeend', '<div class="hcaptcha-passster-link" hidden></div>' );
		requestResponse.mockImplementation( result );
		const done = jest.fn();

		window.fetch( '/wp-json/passster/v1/hash', { body: '{"post_id":12}' } ).then( done, done );
		await new Promise( ( resolve ) => setTimeout( resolve, 20 ) );

		expect( requestResponse ).toHaveBeenCalledTimes( 1 );
		expect( fetchMock ).not.toHaveBeenCalled();
		// Passster leaves the page when it gets any answer.
		expect( done ).not.toHaveBeenCalled();
	} );

	test( 'does not ask again when an unlock has already given a grant', async () => {
		document.body.insertAdjacentHTML( 'beforeend', '<div class="hcaptcha-passster-link" hidden></div>' );
		document.querySelector( '.passster-submit' ).click();
		fetchMock.mockResolvedValueOnce( { headers: { get: () => 'grant' } } );
		const options = { body: JSON.stringify( { post_id: 12 } ) };

		await window.fetch( '/wp-json/passster/v1/unlock', options );
		await window.fetch( '/wp-json/passster/v1/hash', options );

		expect( requestResponse ).not.toHaveBeenCalled();
		expect( JSON.parse( fetchMock.mock.calls[ 1 ][ 1 ].body ).hcaptcha_grant ).toBe( 'grant' );
	} );

	test( 'ignores unrelated and incomplete legacy AJAX responses', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, { data: {} } ] );
		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=other&area=secret' } ] );
		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=validate_input&area=missing' } ] );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'clears legacy responses when optional reset and FST hooks are absent', () => {
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;

		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=validate_input&area=secret' } ] );

		expect( document.querySelector( '[name="h-captcha-response"]' ).value ).toBe( '' );
	} );

	test( 'passes through non-unlock fetches and requests without a selected form', async () => {
		await window.fetch( undefined );
		await window.fetch( { url: '/passster/v1/unlock' } );

		expect( fetchMock ).toHaveBeenCalledWith( undefined, {} );
		expect( fetchMock ).toHaveBeenCalledWith( { url: '/passster/v1/unlock' }, {} );
		expect( helperMock.getHCaptchaData ).not.toHaveBeenCalled();
	} );

	test( 'passes malformed and non-string unlock bodies through before refreshing', async () => {
		document.querySelector( '.passster-submit' ).click();

		await window.fetch( '/passster/v1/unlock', { body: '{bad json' } );
		await window.fetch( '/passster/v1/unlock', { body: { password: 'secret' } } );

		expect( fetchMock.mock.calls[ 0 ][ 1 ].body ).toBe( '{bad json' );
		expect( fetchMock.mock.calls[ 1 ][ 1 ].body ).toEqual( { password: 'secret' } );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'does not wrap fetch when the browser has no fetch implementation', () => {
		window.fetch = undefined;
		jest.resetModules();

		require( '../../../assets/js/hcaptcha-passster.js' );

		expect( window.fetch ).toBeUndefined();
	} );
} );
