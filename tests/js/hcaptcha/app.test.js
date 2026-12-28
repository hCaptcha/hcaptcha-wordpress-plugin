// noinspection JSUnresolvedFunction,JSUnresolvedVariable

let mockPendingBindings;

// Run immediately unless the test simulates a pending DOM or API.
jest.mock( '../../../src/js/hcaptcha/ready-gate', () => {
	// noinspection JSUnusedGlobalSymbols
	return jest.fn().mockImplementation( () => ( {
		runWhenReady: ( cb ) => mockPendingBindings ? mockPendingBindings.push( cb ) : cb(),
	} ) );
} );

import HCaptcha from '../../../src/js/hcaptcha/hcaptcha.js';

jest.mock( '../../../src/js/hcaptcha/hcaptcha.js', () => {
	const mockHCaptcha = {
		getWidgetId: jest.fn(),
		reset: jest.fn(),
		bindEvents: jest.fn(),
		addSyncedEventListener: jest.fn(),
		submit: jest.fn(),
	};
	return jest.fn( () => mockHCaptcha );
} );

// Import app.js after mocks so that the mocked ReadyGate is used
import '../../../src/js/hcaptcha/app.js';

describe( 'app.js', () => {
	let hCaptcha;

	beforeEach( () => {
		// Update instance and reset mock counters between tests
		hCaptcha = new HCaptcha();
		jest.clearAllMocks();
		global.hCaptcha = hCaptcha;
	} );

	test( 'hCaptchaGetWidgetId should call getWidgetId with the given element', () => {
		const mockEl = {};
		window.hCaptchaGetWidgetId( mockEl );
		expect( hCaptcha.getWidgetId ).toHaveBeenCalledWith( mockEl );
	} );

	test( 'does not initialize a second application instance', () => {
		const existing = window.hCaptcha;
		jest.resetModules();

		require( '../../../src/js/hcaptcha/app.js' );

		expect( window.hCaptcha ).toBe( existing );
	} );

	test( 'hCaptchaReset should call reset with the given element', () => {
		const mockEl = {};
		window.hCaptchaReset( mockEl );
		expect( hCaptcha.reset ).toHaveBeenCalledWith( mockEl );
	} );

	test( 'hCaptchaBindEvents should call bindEvents and dispatch Before/After events', () => {
		let beforeCalled = false;
		let afterCalled = false;

		document.addEventListener( 'hCaptchaBeforeBindEvents', () => {
			beforeCalled = true;
		} );

		document.addEventListener( 'hCaptchaAfterBindEvents', () => {
			afterCalled = true;
		} );

		window.hCaptchaBindEvents();

		expect( beforeCalled ).toBe( true );
		expect( hCaptcha.bindEvents ).toHaveBeenCalled();
		expect( afterCalled ).toBe( true );
	} );

	test( 'coalesces pending connections of the same MEC widget and allows later rebinds', () => {
		mockPendingBindings = [];
		try {
			document.body.innerHTML = '<form id="mec_fes_form"></form><h-captcha></h-captcha><form><h-captcha></h-captcha></form>';
			const [ widget, newsletter ] = document.querySelectorAll( 'h-captcha' );
			document.querySelector( '#mec_fes_form' ).append( widget );

			mockPendingBindings.forEach( ( callback ) => callback() );
			expect( hCaptcha.bindEvents.mock.calls ).toEqual( [ [ widget ], [ newsletter ] ] );
			mockPendingBindings = undefined;

			window.hCaptchaBindEvents( widget );
			expect( hCaptcha.bindEvents ).toHaveBeenCalledTimes( 3 );
		} finally {
			mockPendingBindings = undefined;
			document.body.innerHTML = '';
		}
	} );

	test( 'renders CF7 Apps with its own parameters and resets only the submitted form', () => {
		window.hcaptcha = { render: jest.fn().mockReturnValue( 'cf7apps-widget' ), reset: jest.fn() };

		try {
			document.body.innerHTML = `
				<form>
					<h-captcha class="h-captcha" data-hcap-cf7apps
						data-sitekey="cf7apps-key" data-size="compact" data-theme="dark" data-lang="fr"></h-captcha>
				</form>
				<form>
					<h-captcha class="h-captcha" data-sitekey="hcaptcha-wp-key"></h-captcha>
				</form>
			`;
			const [ cf7AppsWidget, pluginWidget ] = document.querySelectorAll( 'h-captcha' );
			window.hCaptchaBindEvents( cf7AppsWidget );

			expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
			expect( window.hcaptcha.render ).toHaveBeenCalledWith( cf7AppsWidget, {
				sitekey: 'cf7apps-key',
				size: 'compact',
				theme: 'dark',
				hl: 'fr',
			} );
			expect( hCaptcha.bindEvents ).toHaveBeenCalledTimes( 1 );
			expect( hCaptcha.bindEvents ).toHaveBeenCalledWith( pluginWidget );

			pluginWidget.closest( 'form' ).dispatchEvent( new CustomEvent( 'wpcf7submit', { bubbles: true } ) );
			expect( window.hcaptcha.reset ).not.toHaveBeenCalled();

			cf7AppsWidget.closest( 'form' ).dispatchEvent( new CustomEvent( 'wpcf7submit', { bubbles: true } ) );
			expect( window.hcaptcha.reset ).toHaveBeenCalledWith( 'cf7apps-widget' );
		} finally {
			delete window.hcaptcha;
			document.body.innerHTML = '';
		}
	} );

	test( 'hCaptchaSubmit should call submit', () => {
		window.hCaptchaSubmit();
		expect( hCaptcha.submit ).toHaveBeenCalled();
	} );

	test( 'hCaptchaOnLoad should subscribe and trigger hCaptchaLoaded after hCaptchaAfterBindEvents', () => {
		let loadedCalled = false;

		document.addEventListener( 'hCaptchaLoaded', () => {
			loadedCalled = true;
		} );

		window.hCaptchaOnLoad();

		// Simulate bindEvents completion
		document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );

		expect( loadedCalled ).toBe( true );
	} );

	test( 'Integration: onLoad + bindEvents dispatch Before, call bindEvents and trigger Loaded', () => {
		window.hCaptchaOnLoad();

		let beforeCalled = false;
		let loadedCalled = false;

		document.addEventListener( 'hCaptchaBeforeBindEvents', () => {
			beforeCalled = true;
		} );

		document.addEventListener( 'hCaptchaLoaded', () => {
			loadedCalled = true;
		} );

		// Start the binding flow (runWhenReady will immediately invoke the callback due to the mock)
		window.hCaptchaBindEvents();

		expect( beforeCalled ).toBe( true );
		expect( hCaptcha.bindEvents ).toHaveBeenCalled();
		expect( loadedCalled ).toBe( true );
	} );
} );
