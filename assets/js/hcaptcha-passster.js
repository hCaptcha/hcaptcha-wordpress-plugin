/* global jQuery */

import { helper } from './hcaptcha-helper.js';
import { requestResponse } from './hcaptcha-upload.js';

let activeForm;

const refreshTokens = ( form ) => {
	if ( ! form ) {
		return;
	}

	if ( typeof window.hCaptchaReset === 'function' ) {
		window.hCaptchaReset( form );
	}

	form.querySelectorAll( '[name="h-captcha-response"], [name="g-recaptcha-response"]' ).forEach( ( response ) => {
		response.value = '';
	} );

	if ( window.hCaptchaFST ) {
		window.hCaptchaFST.getToken();
	}
};

wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha',
	( isAjaxSubmitButton, submitButtonElement ) => {
		if ( submitButtonElement.classList.contains( 'passster-submit' ) ) {
			return true;
		}

		return isAjaxSubmitButton;
	},
);

// Passster starts the REST request in its button handler, before the click bubbles.
document.addEventListener( 'click', ( event ) => {
	activeForm = event.target.closest?.( '.passster-submit' )?.closest( 'form' );
}, true );

( function( $ ) {
	const areaForm = ( area ) => $( '[data-area]' ).filter( ( index, el ) => el.dataset.area === area ).closest( 'form' );

	// noinspection JSCheckFunctionSignatures
	$.ajaxPrefilter( function( options ) {
		const data = options.data ?? '';

		if ( typeof data !== 'string' ) {
			return;
		}

		const urlParams = new URLSearchParams( data );
		const area = urlParams.get( 'area' );
		if ( ! area || 'validate_input' !== urlParams.get( 'action' ) ) {
			return;
		}

		helper.addHCaptchaData(
			options,
			'validate_input',
			'hcaptcha_passster_nonce',
			areaForm( area ),
		);
	} );

	$( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
		if ( typeof settings.data !== 'string' ) {
			return;
		}

		const params = new URLSearchParams( settings.data );

		if ( 'validate_input' !== params.get( 'action' ) ) {
			return;
		}

		const form = areaForm( params.get( 'area' ) )[ 0 ];

		refreshTokens( form );
	} );
}( jQuery ) );

/**
 * Get the hCaptcha fields for an unlock link. Passster checks its password when the page opens.
 *
 * @param {HTMLElement} link Container of the widget for the link.
 * @return {Promise<Object>} Fields. It never resolves when the visitor closes the challenge or hCaptcha does not load:
 *                           Passster would leave the page then, and the visitor would lose the link.
 */
const getLinkFields = async ( link ) => {
	const response = await requestResponse( link, jQuery.Deferred() ).catch( () => '' );

	if ( ! response ) {
		return new Promise( () => {} );
	}

	return { ...helper.getHCaptchaData( link, 'hcaptcha_passster_nonce' ), 'h-captcha-response': response };
};

( function() {
	const originalFetch = window.fetch;
	const grants = new Map();

	if ( typeof originalFetch !== 'function' ) {
		return;
	}

	window.fetch = async function( resource, options = {} ) {
		const url = new URL( typeof resource === 'string' ? resource : resource?.url ?? '', document.baseURI );
		const route = url.searchParams.get( 'rest_route' ) || url.pathname;
		const endpoint = url.origin === location.origin && route.match( /\/passster\/v1\/(unlock|hash)$/i )?.[ 1 ].toLowerCase();
		const form = endpoint === 'unlock' ? activeForm : null;
		let requestOptions = options;
		let postId;

		if ( ( form || endpoint === 'hash' ) && typeof options.body === 'string' ) {
			try {
				const data = JSON.parse( options.body );
				postId = String( data.post_id );
				const grant = grants.get( postId );
				grants.delete( postId );
				const link = document.querySelector( '.hcaptcha-passster-link' );
				let fields;

				if ( form ) {
					fields = helper.getHCaptchaData( form, 'hcaptcha_passster_nonce' );
				} else if ( grant ) {
					fields = { hcaptcha_grant: grant };
				} else if ( link ) {
					fields = await getLinkFields( link );
				}

				if ( fields ) {
					requestOptions = { ...options, body: JSON.stringify( { ...data, ...fields } ) };
				}
			} catch {
				// Pass through malformed or non-JSON request bodies unchanged.
			}
		}

		try {
			const response = await originalFetch.call( this, resource, requestOptions );
			const grant = form && response.headers?.get( 'X-HCaptcha-Grant' );
			if ( grant && postId ) {
				grants.set( postId, grant );
			}
			return response;
		} finally {
			refreshTokens( form );
		}
	};
}() );
