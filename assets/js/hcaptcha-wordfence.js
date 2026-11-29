/* global jQuery */

jQuery( document ).on( 'ajaxComplete', ( event, xhr, settings ) => {
	const fields = new URLSearchParams( settings.data );

	if ( fields.get( 'action' ) !== 'wordfence_ls_authenticate' ) {
		return;
	}

	const widget = fields.get( 'hcaptcha-widget-id' );
	if ( ! widget ) {
		return;
	}

	const response = fields.get( 'h-captcha-response' );

	for ( const form of document.forms ) {
		if ( form.elements.namedItem( 'hcaptcha-widget-id' )?.value !== widget ||
			form.elements.namedItem( 'h-captcha-response' )?.value !== response ) {
			continue;
		}

		const preflightField = 'hcap_wordfence_fst_token';
		form.elements.namedItem( preflightField )?.remove();

		if ( xhr.responseJSON?.login ) {
			// The live timing field can refresh while the user enters a second factor.
			const token = fields.get( 'hcap_fst_token' );
			if ( token && response ) {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = preflightField;
				input.value = token;
				form.appendChild( input );
			}
			continue;
		}

		window.hCaptchaReset?.( form );

		if ( form.elements.namedItem( 'hcap_fst_token' ) ) {
			window.hCaptchaFST?.getToken();
		}
	}
} );
