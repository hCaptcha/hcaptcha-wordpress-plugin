// noinspection JSUnresolvedFunction,JSUnresolvedVariable

// Tests for HCaptchaCustomElement
import HCaptchaCustomElement from '../../../src/js/hcaptcha/hcaptcha-custom-element.js';

describe( 'HCaptchaCustomElement', () => {
	beforeEach( () => {
		// Fresh mocks before each test
		window.hCaptchaBindEvents = jest.fn();
		window.hCaptcha = {
			addSyncedEventListener: jest.fn(),
		};
	} );

	test( 'connectedCallback registers synced listener with hCaptchaBindEvents', () => {
		// Ensure the element is registered in the custom elements registry (required by JSDOM)
		if ( ! window.customElements.get( 'h-captcha' ) ) {
			window.customElements.define( 'h-captcha', HCaptchaCustomElement );
		}
		const el = document.createElement( 'h-captcha' );

		// Act
		el.connectedCallback();

		// Assert: the custom element should call the binding function directly
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [
		[ 'sorting a solved row', 'answer', 'answer', false, 1 ],
		[ 'an unanswered row', '', '', false, 2 ],
		[ 'an expired answer', 'answer', '', false, 2 ],
		[ 'a different form', 'answer', 'answer', true, 2 ],
	] )( 'reconnecting after %s', ( label, response, current, move, calls ) => {
		if ( ! window.customElements.get( 'h-captcha' ) ) {
			window.customElements.define( 'h-captcha', HCaptchaCustomElement );
		}
		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = { getResponse: () => current };
		document.body.innerHTML = '<form class="hcaptcha-download-manager"><h-captcha></h-captcha></form><form class="hcaptcha-download-manager"></form>';
		const widget = document.querySelector( 'h-captcha' );
		widget.innerHTML = '<textarea name="h-captcha-response"></textarea>';
		widget.querySelector( 'textarea' ).value = response;

		if ( move ) {
			document.forms[ 1 ].append( widget );
		} else {
			document.body.append( document.forms[ 0 ] );
		}

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( calls );
		document.body.innerHTML = '';
		delete window.hcaptcha;
		delete window.hCaptchaGetWidgetId;
	} );

	test( 'connectedCallback works when element is attached to DOM', () => {
		if ( ! window.customElements.get( 'h-captcha' ) ) {
			window.customElements.define( 'h-captcha', HCaptchaCustomElement );
		}
		const el = document.createElement( 'h-captcha' );
		document.body.appendChild( el );

		// Manually call connectedCallback to simulate a lifecycle hook in JSDOM
		el.connectedCallback();

		// Ensure a binding function called at least once (maybe invoked automatically upon DOM attachment)
		expect( window.hCaptchaBindEvents ).toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( el );
	} );
} );
