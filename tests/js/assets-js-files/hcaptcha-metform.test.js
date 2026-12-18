// noinspection JSUnresolvedReference

import $ from 'jquery';
import HCaptchaCustomElement from '../../../src/js/hcaptcha/hcaptcha-custom-element.js';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha MetForm', () => {
	let helperMock;

	beforeAll( () => {
		window.customElements.define( 'h-captcha', HCaptchaCustomElement );
	} );

	function loadMetForm() {
		jest.resetModules();

		helperMock = {
			getHCaptchaData: jest.fn( () => ( {
				'h-captcha-response': 'response-token',
				'hcaptcha-widget-id': 'widget-id',
				hcaptcha_metform_nonce: 'nonce-value',
			} ) ),
			installFetchEvents: jest.fn(),
		};

		jest.doMock( '../../../assets/js/hcaptcha-helper.js', () => ( {
			helper: helperMock,
		} ) );

		window.hCaptchaBindEvents = jest.fn();
		document.body.innerHTML = `
			<div class="mf-form-wrapper" data-form-id="123">
				<form class="metform-form-content">
					<div class="hcaptcha-metform-placeholder">
						<h-captcha classname="h-captcha hcaptcha-api-delayed"></h-captcha><input name="hcaptcha_metform_nonce">
					</div>
				</form>
			</div>
		`;

		require( '../../../assets/js/hcaptcha-metform.js' );
	}

	beforeEach( () => {
		loadMetForm();
	} );

	afterEach( () => {
		$( document ).off( '.hcaptchaMetForm' );
		window.removeEventListener( 'hCaptchaFetch:complete', window.hCaptchaMetForm.fetchComplete );
		delete window.hCaptchaMetForm;
		delete window.hCaptchaBindEvents;
		jest.dontMock( '../../../assets/js/hcaptcha-helper.js' );
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'binds each React widget once with its classes restored, including on remount', () => {
		expect( helperMock.installFetchEvents ).toHaveBeenCalledTimes( 1 );
		expect( document.querySelectorAll( '.hcaptcha-metform-placeholder h-captcha' ) ).toHaveLength( 1 );
		expect( document.querySelector( '.hcaptcha-metform-placeholder' ).hasAttribute( 'data-hcaptcha-html' ) ).toBe( false );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
		const widget = document.querySelector( '.hcaptcha-metform-placeholder h-captcha' );
		expect( widget.className ).toBe( 'h-captcha hcaptcha-api-delayed' );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledWith( widget );

		$( '.metform-form-content' ).trigger( 'metform/after_form_load' );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );

		widget.outerHTML = '<h-captcha classname="h-captcha"></h-captcha>';
		$( '.metform-form-content' ).trigger( 'metform/after_form_load' );
		expect( document.querySelectorAll( '.mf-form-wrapper .h-captcha' ) ).toHaveLength( 1 );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'ignores encoded markup supplied by page content', () => {
		const forged = document.createElement( 'div' );
		forged.className = 'hcaptcha-metform-placeholder';
		forged.setAttribute( 'data-hcaptcha-html', window.encodeURIComponent( '<img src=x onerror=alert(1)>' ) );
		document.body.append( forged );
		const alternate = document.createElement( 'div' );
		alternate.className = 'hcaptcha-metform-placeholder';
		alternate.setAttribute( 'data-hcaptcha-html', '<svg onload=alert(1)>' );
		document.body.append( alternate );

		$( '.metform-form-content' ).trigger( 'metform/after_form_load' );

		expect( forged.querySelector( 'img' ) ).toBeNull();
		expect( alternate.querySelector( 'svg' ) ).toBeNull();
	} );

	test( 'adds hCaptcha fields before MetForm submission', () => {
		const formData = {
			email: 'person@example.com',
		};
		const wrapper = document.querySelector( '.mf-form-wrapper' );

		$( wrapper ).trigger( 'metform/before_submit', [ formData ] );

		expect( helperMock.getHCaptchaData ).toHaveBeenCalledWith( wrapper, 'hcaptcha_metform_nonce' );
		expect( formData ).toEqual( {
			email: 'person@example.com',
			'h-captcha-response': 'response-token',
			'hcaptcha-widget-id': 'widget-id',
			hcaptcha_metform_nonce: 'nonce-value',
		} );
	} );

	test( 'ignores an invalid MetForm payload', () => {
		$( '.mf-form-wrapper' ).trigger( 'metform/before_submit' );

		expect( helperMock.getHCaptchaData ).not.toHaveBeenCalled();
	} );

	test( 'binds hCaptcha again after a MetForm request completes', () => {
		window.dispatchEvent(
			new CustomEvent( 'hCaptchaFetch:complete', {
				detail: {
					args: [ '/wp-json/metform/v1/entries/insert/123' ],
				},
			} ),
		);

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 2 );

		window.dispatchEvent(
			new CustomEvent( 'hCaptchaFetch:complete', {
				detail: {
					args: [ { url: '/wp-json/another/v1/route' } ],
				},
			} ),
		);

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 2 );
	} );
} );
