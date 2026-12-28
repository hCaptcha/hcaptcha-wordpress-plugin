/**
 * Classified Listing script file.
 */

/* global jQuery */

const builderSelector = '#rtcl-form-builder .rtcl-form-submit-btn button.rtcl-fb-btn';
const extraForm = document.getElementById( 'rtcl-fb-extra-form' );

if ( extraForm ) {
	// This form only supplies extra fields. Its own submit button navigates away.
	extraForm.querySelector( 'button.rtcl-submit-btn' )?.remove();
	extraForm.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		const save = document.querySelector( builderSelector );
		if ( event.submitter !== save ) {
			save?.click();
		}
	} );

	const builder = document.getElementById( 'rtcl-form-builder' );
	if ( builder ) {
		const syncButton = () => {
			const save = builder.querySelector( '.rtcl-form-submit-btn button.rtcl-fb-btn' );
			if ( save && save.form !== extraForm ) {
				save.setAttribute( 'form', extraForm.id );
				window.hCaptcha?.bindSubmitButton?.( extraForm, save, extraForm.querySelector( '.h-captcha' ) );
			}
		};
		syncButton();
		new MutationObserver( syncButton ).observe( builder, { childList: true, subtree: true } );
	}
}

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

		const builderButton = document.querySelector( builderSelector );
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
	const sources = new WeakMap();

	// Match before the native success handler clears the submitted form.
	$( document ).on( 'ajaxSend.hcaptchaClassifiedListing', function( event, xhr, settings ) {
		if ( ! ( settings.data instanceof FormData ) ) {
			return;
		}

		const selector = actions[ settings.data.get( 'action' ) ];

		if ( ! selector ) {
			return;
		}

		const forms = document.querySelectorAll( selector );
		const response = settings.data.get( 'h-captcha-response' );
		const matches = forms.length > 1 ? Array.from( forms ).filter( ( form ) =>
			response && form.querySelector( '[name="h-captcha-response"]' )?.value === response,
		) : forms;

		if ( matches.length === 1 ) {
			sources.set( xhr, matches[ 0 ] );
		}
	} );

	$( document ).on( 'ajaxComplete.hcaptchaClassifiedListing', function( event, xhr ) {
		const form = sources.get( xhr );

		if ( ! form?.isConnected ) {
			return;
		}

		sources.delete( xhr );
		window.hCaptchaReset?.( form );

		form.querySelectorAll( '[name="h-captcha-response"], [name="g-recaptcha-response"]' ).forEach( ( response ) => {
			response.value = '';
		} );

		if ( window.hCaptchaFST ) {
			window.hCaptchaFST.getToken();
		}
	} );
}( jQuery ) );
