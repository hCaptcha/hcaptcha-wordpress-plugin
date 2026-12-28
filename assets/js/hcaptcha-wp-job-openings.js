/**
 * WP Job Openings script file.
 */

/* global jQuery */

jQuery( document ).on(
	'awsmjobs_application_failed awsmjobs_application_submitted',
	'.awsm-application-form',
	function() {
		const frame = this.querySelector( '.h-captcha iframe[data-hcaptcha-widget-id]' );
		const widgetId = frame?.dataset.hcaptchaWidgetId;
		const reset = () => {
			// Recent WP Job Openings versions reset the widget in the AJAX completion callback.
			if ( ! widgetId || ! window.hcaptcha?.getResponse || window.hcaptcha.getResponse( widgetId ) ) {
				window.hCaptchaReset?.( this );
			}

			this.querySelectorAll( '[name="h-captcha-response"], [name="g-recaptcha-response"]' ).forEach( ( response ) => {
				response.value = '';
			} );
		};

		if ( widgetId ) {
			queueMicrotask( () => {
				if ( this.contains( frame ) && frame.dataset.hcaptchaWidgetId === widgetId ) {
					reset();
				}
			} );
		} else {
			reset();
		}

		if ( window.hCaptchaFST ) {
			window.hCaptchaFST.getToken();
		}
	},
);
