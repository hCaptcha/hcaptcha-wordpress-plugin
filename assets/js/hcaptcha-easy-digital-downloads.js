/* global jQuery */

/**
 * Easy Digital Downloads script file.
 */

const easyDigitalDownloads = window.hCaptchaEasyDigitalDownloads || ( function( document, window, $ ) {
	const app = {
		init() {
			$( document.body ).on( 'edd_checkout_error', app.checkoutErrorHandler );
			$.ajaxPrefilter( app.checkoutLoginPrefilter );
		},

		checkoutErrorHandler() {
			app.resetCaptcha( document.getElementById( 'edd_purchase_form' ) );
		},

		checkoutLoginPrefilter( options, originalOptions, jqXHR ) {
			if ( options.url !== window.edd_global_vars?.ajaxurl ||
				typeof options.data !== 'string' ||
				new URLSearchParams( options.data ).get( 'action' ) !== 'edd_process_checkout_login' ) {
				return;
			}

			const loginFields = document.getElementById( 'edd_login_fields' );
			const proofForm = loginFields?.querySelector( '[name="hcaptcha-widget-id"]' )
				? loginFields
				: document.getElementById( 'edd_purchase_form' );
			const proof = $( proofForm ).find(
				'input[name^="hcap_"], input[name^="hcaptcha_"], input[name="hcaptcha-widget-id"], ' +
				'textarea[name="h-captcha-response"], textarea[name="g-recaptcha-response"]',
			).serialize();
			if ( proof ) {
				options.data += '&' + proof;
			}

			jqXHR.done( ( response ) => {
				if ( typeof response !== 'string' || response.trim() !== 'success' ) {
					app.resetCaptcha( proofForm );
				}
			} );
		},

		resetCaptcha( form ) {
			if ( form ) {
				if ( typeof window.hCaptchaReset === 'function' ) {
					window.hCaptchaReset( form );
				}

				form.querySelectorAll( 'textarea[name="h-captcha-response"], textarea[name="g-recaptcha-response"]' )
					.forEach( ( response ) => {
						response.value = '';
					} );
			}

			if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
				window.hCaptchaFST.getToken();
			}
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaEasyDigitalDownloads = easyDigitalDownloads;

easyDigitalDownloads.init();
