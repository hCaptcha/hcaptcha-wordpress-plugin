/* global HCaptchaJetpackObject */

/**
 * @param HCaptchaJetpackObject.hCaptcha
 */

const jetpack = window.hCaptchaJetpack || ( function( document, window, wp ) {
	/**
	 * Public functions and properties.
	 *
	 * @type {Object}
	 */
	const app = {
		// Init app.
		init() {
			app.addFormSelectorFilter();
			document.addEventListener( 'hCaptchaBeforeBindEvents', app.beforeBindEvents );
		},

		// Add filter to include Jetpack contact forms in the form selector.
		addFormSelectorFilter() {
			wp.hooks.addFilter(
				'hcaptcha.formSelector',
				'hcaptcha',
				( formSelector ) => {
					return formSelector + ', div.jetpack-contact-form';
				},
			);
		},

		// Handle hCaptchaBeforeBindEvents event.
		beforeBindEvents() {
			document.querySelectorAll( '.wp-block .jetpack-contact-form' ).forEach( ( form ) => {
				const button = form.querySelector( '.wp-block-jetpack-button, .wp-block-button' );
				if ( ! button || form.querySelector( '.h-captcha, h-captcha' ) ) {
					return;
				}

				const newElement = document.createElement( 'div' );
				newElement.innerHTML = HCaptchaJetpackObject.hCaptcha;
				button.parentNode.insertBefore( newElement, button );
			} );
		},
	};

	return app;
}( document, window, wp ) );

window.hCaptchaJetpack = jetpack;

jetpack.init();
