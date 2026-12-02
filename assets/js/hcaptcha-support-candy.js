/* global jQuery */

/**
 * Get the Support Candy action from AJAX request data.
 *
 * @param {FormData|string|Object} data AJAX request data.
 * @return {string} AJAX action.
 */
const getAction = ( data ) => {
	if ( data instanceof FormData ) {
		return data.get( 'action' ) ?? '';
	}

	if ( 'string' === typeof data ) {
		return new URLSearchParams( data ).get( 'action' ) ?? '';
	}

	return data?.action ?? '';
};

wp.hooks.addFilter(
	'hcaptcha.submitButtonSelector',
	'hcaptcha',
	( submitButtonSelector ) => {
		return submitButtonSelector + ', button.wpsc-button.primary';
	},
);

wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha',
	( isAjaxSubmitButton, submitButtonElement ) => {
		if (
			submitButtonElement.classList.contains( 'wpsc-button' ) &&
			submitButtonElement.classList.contains( 'primary' )
		) {
			return true;
		}

		return isAjaxSubmitButton;
	},
);

jQuery( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
	if ( getAction( settings.data ) !== 'wpsc_set_ticket_form' ) {
		return;
	}

	if ( 'function' === typeof window.hCaptchaFST?.getToken ) {
		window.hCaptchaFST.getToken();
	}
} );
