/* global jQuery, hCaptchaBindEvents */

wp.hooks.addFilter(
	'hcaptcha.submitButton',
	'hcaptcha-quform',
	( button, form ) => form.querySelector( 'button.quform-submit[name="quform_submit"]' ) ?? button,
);

jQuery( document ).on( 'ajaxSuccess', function( event, xhr, settings ) {
	const params = new URLSearchParams( settings.data );

	if ( params.get( 'quform_submit' ) !== 'submit' ) {
		return;
	}

	hCaptchaBindEvents();
} );
