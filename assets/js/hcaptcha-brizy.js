/* global jQuery */

import { helper } from './hcaptcha-helper.js';

const action = 'brizy_submit_form';
const formSelector = '.brz-form';

wp.hooks.addFilter(
	'hcaptcha.submitButtonSelector',
	'hcaptcha',
	( selector ) => selector + `, ${ formSelector } button.brz-btn-submit`,
);

wp.hooks.addFilter(
	'hcaptcha.honeypotInputs',
	'hcaptcha',
	// Brizy serializes only the first control in each field wrapper.
	( inputs ) => inputs.filter( ( input ) => ! input.closest( '.brz-form .brz-forms__item, .brz-form .brz-forms2__item' ) ),
);

const isBrizyRequest = ( url ) => {
	const query = ( typeof url === 'string' ? url : url?.url ?? '' ).split( '?' )[ 1 ];
	return new URLSearchParams( query ).get( 'action' ) === action;
};

const addHCaptchaData = ( body ) => {
	if ( ! ( body instanceof FormData ) ) {
		return;
	}

	let fields;
	try {
		fields = JSON.parse( body.get( 'data' ) );
	} catch {
		return;
	}

	if ( ! Array.isArray( fields ) ) {
		return;
	}

	const forms = [ ...document.querySelectorAll( formSelector ) ];
	const formId = body.get( 'form_id' );
	const form = forms.find( ( item ) => item.dataset.brzFormId === formId ) ??
		( ! formId && forms.length === 1 ? forms[ 0 ] : null );

	if ( ! form?.querySelector( '.h-captcha:not(.hcaptcha-widget-id)' ) ) {
		return;
	}

	for ( const [ name, value ] of Object.entries( helper.getHCaptchaData( form, 'hcaptcha_brizy_nonce' ) ) ) {
		const existingField = fields.find( ( field ) => field?.name === name );

		if ( existingField ) {
			existingField.value = value;
		} else {
			fields.push( { name, value, required: false } );
		}
	}

	body.set( 'data', JSON.stringify( fields ) );
};

const refresh = () => {
	window.hCaptchaBindEvents();

	if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
		window.hCaptchaFST.getToken();
	}
};

jQuery.ajaxPrefilter( ( options ) => {
	if ( isBrizyRequest( options.url ) ) {
		addHCaptchaData( options.data );
	}
} );

jQuery( document ).on( 'ajaxComplete', ( event, xhr, settings ) => {
	if ( isBrizyRequest( settings.url ) ) {
		refresh();
	}
} );

helper.installFetchEvents();
window.addEventListener( 'hCaptchaFetch:before', ( { detail: { args: [ resource, options ] } } ) => {
	if ( isBrizyRequest( resource ) ) {
		addHCaptchaData( options?.body );
	}
} );
window.addEventListener( 'hCaptchaFetch:complete', ( { detail: { args: [ resource ] } } ) => {
	if ( isBrizyRequest( resource ) ) {
		refresh();
	}
} );
