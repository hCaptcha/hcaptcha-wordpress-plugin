/**
 * WPDiscuz script file.
 */

/* global jQuery */

document.addEventListener( 'DOMContentLoaded', function() {
	wp.hooks.addFilter(
		'hcaptcha.ajaxSubmitButton',
		'hcaptcha',
		( isAjaxSubmitButton, submitButtonElement ) => {
			if ( submitButtonElement.classList.contains( 'wc_comm_submit' ) || submitButtonElement.classList.contains( 'wpd-inline-submit' ) ) {
				return true;
			}

			return isAjaxSubmitButton;
		},
	);

	const threadsElement = document.getElementById( 'wpd-threads' );

	if ( ! threadsElement ) {
		return;
	}

	// Define the callback function for the MutationObserver.
	const observerCallback = function( mutationsList ) {
		for ( const mutation of mutationsList ) {
			[ ...mutation.addedNodes ].map( ( node ) => {
				if (
					node.nodeType === Node.ELEMENT_NODE &&
					node.classList.contains( 'wpd-form' ) &&
					node.querySelector( '.h-captcha' )
				) {
					window.hCaptchaBindEvents();
				}

				return node;
			} );
		}
	};

	// Create a MutationObserver instance.
	const observer = new MutationObserver( observerCallback );

	const config = {
		childList: true,
		subtree: true,
	};

	// Start observing the #wpd-threads element for child node additions.
	observer.observe( threadsElement, config );
} );

jQuery( document ).on( 'ajaxComplete', function( event, xhr, settings ) {
	const params = settings.data instanceof FormData ? settings.data : new URLSearchParams( settings.data );
	const action = params.get( 'action' );

	if ( ! [ 'wpdAddComment', 'wpdAddSubscription', 'wpdGetInlineCommentForm', 'wpdAddInlineComment' ].includes( action ) ) {
		return;
	}

	window.hCaptchaBindEvents();

	if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
		window.hCaptchaFST.getToken();
	}
} );
