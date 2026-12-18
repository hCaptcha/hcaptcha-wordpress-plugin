/* global hCaptchaBindEvents */

wp.hooks.addFilter(
	'hcaptcha.submitButtonSelector',
	'hcaptcha',
	( submitButtonSelector ) => {
		return submitButtonSelector + ', button.kb-forms-submit';
	},
);

wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha',
	( isAjaxSubmitButton, submitButtonElement ) => {
		if (
			submitButtonElement.classList.contains( 'kb-forms-submit' )
		) {
			return true;
		}

		return isAjaxSubmitButton;
	},
);

const originalSend = XMLHttpRequest.prototype.send;

XMLHttpRequest.prototype.send = function( body ) {
	if ( typeof body === 'string' && body.includes( 'h-captcha-response' ) ) {
		const originalStateChange = this.onreadystatechange;

		this.onreadystatechange = function( ...args ) {
			if ( this.readyState === XMLHttpRequest.DONE ) {
				this.onreadystatechange = originalStateChange;
				hCaptchaBindEvents();
			}

			originalStateChange?.apply( this, args );
		};
	}

	return originalSend.apply( this, arguments );
};
