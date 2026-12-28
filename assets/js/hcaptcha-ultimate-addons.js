/* global jQuery */

import { helper } from './hcaptcha-helper.js';

wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha',
	( isAjaxSubmitButton, submitButtonElement ) => {
		if (
			submitButtonElement.classList.contains( 'uael-login-form-submit' ) ||
			submitButtonElement.classList.contains( 'uael-register-submit' )
		) {
			return true;
		}

		return isAjaxSubmitButton;
	},
);

( function( $ ) {
	const requests = new WeakMap();
	let clickedForm;

	// UAEL starts its request in the button's click handler, before the event bubbles.
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest?.( '.uael-login-form-submit, .uael-register-submit' );
		if ( ! button ) {
			return;
		}

		clickedForm = button.closest( '.uael-login-form, .uael-registration-form' );
		clickedForm?.querySelector( '.hcaptcha-uael-error' )?.remove();
		window.setTimeout( () => {
			clickedForm = null;
		}, 0 );
	}, true );

	function getForm( action ) {
		const selector = action === 'uael_login_form_submit' ? '.uael-login-form' : '.uael-registration-form';
		const forms = document.querySelectorAll( selector );

		return clickedForm?.matches( selector ) ? clickedForm : forms.length === 1 && forms[ 0 ];
	}

	// noinspection JSCheckFunctionSignatures
	$.ajaxPrefilter( function( options, original, xhr ) {
		const data = options.data ?? '';

		if ( typeof data !== 'string' ) {
			return;
		}

		const params = new URLSearchParams( data );
		const action = params.get( 'action' );

		if ( action !== 'uael_login_form_submit' && action !== 'uael_register_user' ) {
			return;
		}

		const form = getForm( action );
		if ( ! form ) {
			return;
		}
		if ( xhr ) {
			requests.set( xhr, form );
		}
		const $node = $( form );

		helper.addHCaptchaData(
			options,
			'uael_login_form_submit',
			'hcaptcha_login_nonce',
			$node,
		);

		helper.addHCaptchaData(
			options,
			'uael_register_user',
			'hcaptcha_ultimate_addons_register_nonce',
			$node,
		);
	} );

	$( document ).on( 'ajaxSuccess', function( event, xhr, settings ) {
		const params = new URLSearchParams( settings.data );
		const action = params.get( 'action' );

		if ( action !== 'uael_login_form_submit' && action !== 'uael_register_user' ) {
			return;
		}

		const form = requests.get( xhr ) || getForm( action );
		const widget = form && form.querySelector( 'h-captcha' );
		if ( ! widget?.isConnected ) {
			return;
		}

		form.querySelector( '.hcaptcha-uael-error' )?.remove();
		window.hCaptchaBindEvents( widget );

		const response = xhr.responseJSON ?? JSON.parse( xhr.responseText );

		if ( response?.success ) {
			return;
		}

		const data = response?.data ?? '';

		/**
		 * @typedef {Object|string} data
		 * @property {string} hCaptchaError hCaptcha error
		 */
		const hCaptchaError = data?.hCaptchaError ?? '';

		if ( ! hCaptchaError ) {
			return;
		}

		$( widget ).after(
			$( '<span class="uael-register-field-message hcaptcha-uael-error">' )
				.append( $( '<span class="uael-loginform-error">' ).text( hCaptchaError ) ),
		);
	} );
}( jQuery ) );
