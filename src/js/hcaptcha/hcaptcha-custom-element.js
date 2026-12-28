/**
 * @file class HCaptchaCustomElement.
 */

/**
 * Class HCaptchaCustomElement.
 */
class HCaptchaCustomElement extends HTMLElement {
	// noinspection JSUnusedGlobalSymbols
	connectedCallback() {
		// React 18 writes className literally on custom elements in templates such as MetForm.
		if ( ! this.hasAttribute( 'class' ) && this.hasAttribute( 'classname' ) ) {
			this.className = this.getAttribute( 'classname' );
		}

		// DataTables reconnects the same Download Manager rows on each draw.
		const form = this.closest( 'form.hcaptcha-download-manager' );
		const previousForm = this.downloadForm;
		this.downloadForm = form;

		if ( form && form === previousForm ) {
			const response = this.querySelector( 'textarea[name="h-captcha-response"]' )?.value;
			const widgetId = window.hCaptchaGetWidgetId?.( this );

			if ( response && widgetId && window.hcaptcha?.getResponse?.( widgetId ) === response ) {
				return;
			}
		}

		window.hCaptchaBindEvents( this );
	}
}

export default HCaptchaCustomElement;
