// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Forminator', () => {
	beforeEach( () => {
		jest.resetModules();
		window.hCaptchaBindEvents = jest.fn();
		global.hCaptchaBindEvents = window.hCaptchaBindEvents;

		require( '../../../assets/js/hcaptcha-forminator.js' );
	} );

	afterEach( () => {
		$( document ).off( 'forminator.front.pagination.buttons.updated' );
		delete window.hCaptcha;
		document.body.innerHTML = '';
		$( document ).off( 'ajaxComplete' );
		delete window.hCaptchaBindEvents;
		delete global.hCaptchaBindEvents;
		jest.restoreAllMocks();
	} );

	test( 'tracks the button when navigating back and forth', () => {
		window.hCaptcha = { bindSubmitButton: jest.fn() };
		document.body.innerHTML = '<form><div class="h-captcha"></div><button type="button"></button></form>';
		const form = document.querySelector( 'form' );
		const button = form.querySelector( 'button' );
		for ( const last of [ true, false, true ] ) {
			button.classList.toggle( 'forminator-button-submit', last );
			$( form ).trigger( 'forminator.front.pagination.buttons.updated' );
			expect( window.hCaptcha.bindSubmitButton ).toHaveBeenLastCalledWith( form, last ? button : null, form.firstElementChild );
		}
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
	} );

	test( 'rebinds hCaptcha after Forminator submit ajax completes only', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=other_action' } ] );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();

		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=forminator_submit_form_custom-forms' } ] );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );
} );
