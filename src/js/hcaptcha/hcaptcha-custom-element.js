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

		window.hCaptchaBindEvents( this );
	}
}

export default HCaptchaCustomElement;
