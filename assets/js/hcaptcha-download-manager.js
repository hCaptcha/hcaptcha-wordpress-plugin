/**
 * Download Manager script file.
 */

/* global jQuery */

( function( $ ) {
	const loginName = 'wpdm_reg[user_login]';

	// The server uses the hCaptcha response before it checks the fields of the registration form.
	// After a refusal, the visitor needs a new response to send the form again.
	$( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
		const data = settings?.data;
		const params = data instanceof FormData ? data : new URLSearchParams( typeof data === 'string' ? data : '' );

		if ( ! params.has( loginName ) ) {
			return;
		}

		const form = document.querySelector( `[name="${ loginName }"]` )?.form;

		if ( ! form ) {
			return;
		}

		window.hCaptchaReset?.( form );
		window.hCaptchaFST?.getToken?.();
	} );
}( jQuery ) );
