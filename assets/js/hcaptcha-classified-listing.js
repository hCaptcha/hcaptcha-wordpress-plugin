/**
 * Classified Listing script file.
 */

/* global jQuery */

wp.hooks.addFilter(
	'hcaptcha.formSelector',
	'hcaptcha-classified-listing',
	( selector, forInteraction ) => {
		if ( ! forInteraction ) {
			return selector;
		}

		// The builder renders its fields and its extra form in separate elements.
		return selector.replace( /^form\b/, 'form:not(#rtcl-form-builder-container form)' ) +
			', #rtcl-form-builder-container';
	},
);

wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha-classified-listing',
	( isAjax, button ) => isAjax || button.form?.id === 'rtcl-post-form',
);

wp.hooks.addFilter(
	'hcaptcha.submitButton',
	'hcaptcha-classified-listing',
	( submitButton, form ) => {
		if ( form.id !== 'rtcl-fb-extra-form' ) {
			return submitButton;
		}

		const builderButton = document.querySelector( '#rtcl-form-builder button.rtcl-fb-btn' );
		builderButton?.setAttribute( 'form', form.id );

		return builderButton ?? submitButton;
	},
);

( function( $ ) {
	const actions = {
		rtcl_login_request: 'form#rtcl-login-form, form.rtcl-login-form',
		rtcl_registration_request: 'form#rtcl-register-form, form.rtcl-register-form',
		rtcl_public_send_contact_email: 'form#rtcl-contact-form, form.rtcl-contact-form',
		rtcl_public_report_abuse: 'form#rtcl-report-abuse-form',
		rtcl_post_new_listing: 'form#rtcl-post-form',
		rtcl_update_listing: 'form#rtcl-fb-extra-form',
	};

	$( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
		if ( ! ( settings.data instanceof FormData ) ) {
			return;
		}

		const selector = actions[ settings.data.get( 'action' ) ];

		if ( ! selector ) {
			return;
		}

		const forms = document.querySelectorAll( selector );

		if ( ! forms.length ) {
			return;
		}

		forms.forEach( ( form ) => {
			if ( typeof window.hCaptchaReset === 'function' ) {
				window.hCaptchaReset( form );
			}

			form.querySelectorAll( '[name="h-captcha-response"], [name="g-recaptcha-response"]' ).forEach( ( response ) => {
				response.value = '';
			} );
		} );

		if ( window.hCaptchaFST ) {
			window.hCaptchaFST.getToken();
		}
	} );
}( jQuery ) );
