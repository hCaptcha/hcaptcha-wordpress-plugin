/* global jQuery, hCaptchaBindEvents */

jQuery( document ).on( 'forminator.front.pagination.buttons.updated', ( event ) => {
	const form = event.target.closest( 'form' );
	const widget = form?.querySelector( '.h-captcha:not(.hcaptcha-widget-id)' );
	if ( widget ) {
		window.hCaptcha?.bindSubmitButton?.( form, form.querySelector( '.forminator-button-submit' ), widget );
	}
} );

jQuery( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
	const params = new URLSearchParams( settings.data );

	if ( params.get( 'action' ) !== 'forminator_submit_form_custom-forms' ) {
		return;
	}

	hCaptchaBindEvents();
} );
