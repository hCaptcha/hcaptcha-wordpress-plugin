/* global jQuery */

import { helper } from './hcaptcha-helper.js';

( function( $ ) {
	// Divi 4 calls its subscription handler directly on Enter, bypassing the button's click listeners.
	document.addEventListener( 'keypress', ( event ) => {
		if (
			event.key !== 'Enter' || event.defaultPrevented || event.isComposing ||
			! event.target.matches?.( '.et_pb_newsletter_form .et_pb_newsletter_field input.input' )
		) {
			return;
		}

		const form = event.target.form;
		const button = form?.querySelector( 'a.et_pb_newsletter_button.et_pb_button' );

		if ( ! button || ! form.querySelector( '.h-captcha[data-size="invisible"], .h-captcha[data-force="true"]' ) ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();
		button.click();
	}, true );

	// noinspection JSCheckFunctionSignatures
	$.ajaxPrefilter( function( options ) {
		// eslint-disable-next-line @wordpress/no-global-active-element
		let $form = $( document.activeElement ).closest( 'form' );

		$form = $form.length ? $form : $( '.et_pb_newsletter_form form' );

		helper.addHCaptchaData(
			options,
			'et_pb_submit_subscribe_form',
			'hcaptcha_divi_email_optin_nonce',
			$form,
		);
	} );

	$( document ).on( 'ajaxSuccess', function( event, xhr, settings ) {
		const params = new URLSearchParams( settings.data );

		if ( params.get( 'action' ) !== 'et_pb_submit_subscribe_form' ) {
			return;
		}

		window.hCaptchaBindEvents();
	} );
}( jQuery ) );
