// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Quform frontend', () => {
	beforeEach( () => {
		jest.resetModules();
		global.wp = { hooks: { addFilter: jest.fn() } };
		window.hCaptchaBindEvents = jest.fn();
		global.hCaptchaBindEvents = window.hCaptchaBindEvents;

		require( '../../../assets/js/hcaptcha-quform.js' );
	} );

	afterEach( () => {
		$( document ).off( 'ajaxSuccess' );
		document.body.innerHTML = '';
		delete window.hCaptchaBindEvents;
		delete global.hCaptchaBindEvents;
		delete global.wp;
		jest.restoreAllMocks();
	} );

	test( 'leaves the widget on the last page of a form with files', () => {
		document.body.innerHTML = `
			<form>
				<div class="quform-element-page"><input type="file"></div>
				<div class="quform-element-page">
					<div class="quform-element-hcaptcha">
						<h-captcha class="h-captcha" data-size="normal"></h-captcha>
						<input name="hcaptcha_quform_nonce">
					</div>
				</div>
			</form>`;
		const page = document.body.innerHTML;
		document.dispatchEvent( new CustomEvent( 'hCaptchaBeforeBindEvents' ) );
		expect( document.body.innerHTML ).toBe( page );
	} );

	test( 'selects Send instead of Next or Back', () => {
		const form = document.createElement( 'form' );
		form.innerHTML = '<button class="quform-next"></button><button class="quform-back"></button><button class="quform-submit" name="quform_submit"></button>';
		const filter = global.wp.hooks.addFilter.mock.calls[ 0 ][ 2 ];
		expect( filter( form.firstChild, form ) ).toBe( form.lastChild );
	} );

	test( 'rebinds hCaptcha after Quform submit ajax success only', () => {
		$( document ).trigger( 'ajaxSuccess', [ {}, { data: 'quform_submit=preview' } ] );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();

		$( document ).trigger( 'ajaxSuccess', [ {}, { data: 'quform_submit=submit' } ] );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );
} );
