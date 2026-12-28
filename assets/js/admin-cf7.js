/* global jQuery, HCaptchaCF7Object */

/**
 * @param HCaptchaCF7Object.ajaxUrl
 * @param HCaptchaCF7Object.updateFormAction
 * @param HCaptchaCF7Object.updateFormNonce
 */

/**
 * The CF7 Admin Page script.
 *
 * @param {jQuery} $ The jQuery instance.
 */
const cf7 = window.hCaptchaCF7 || ( function( document, window, $ ) {
	/**
	 * Public functions and properties.
	 *
	 * @type {Object}
	 */
	const app = {
		init() {
			$( app.ready );
		},

		ready() {
			const debounce = ( func, delay ) => {
				let debounceTimer;

				return function() {
					const context = this;
					const args = arguments;
					clearTimeout( debounceTimer );
					debounceTimer = setTimeout( () => func.apply( context, args ), delay );
				};
			};

			const observerCallback = ( mutationsList ) => {
				mutationsList.forEach( ( mutation ) => {
					if (
						mutation.target.classList.contains( 'tag-generator-dialog' ) &&
						mutation.type === 'attributes' &&
						mutation.attributeName === 'open' &&
						mutation.oldValue !== null
					) {
						// Tag inserted.
						debounce( onFormChange, 300 )();
					}
				} );
			};

			const onFormChange = () => {
				// CF7 turns single and double line breaks into different markup.
				const newContent = $form.val();

				if ( newContent === content ) {
					return;
				}

				content = newContent;

				const data = {
					action: HCaptchaCF7Object.updateFormAction,
					nonce: HCaptchaCF7Object.updateFormNonce,
					shortcode: $shortcode.val(),
					form: newContent,
				};

				if ( ajaxRequest ) {
					ajaxRequest.abort();
				}

				ajaxRequest = $.post( {
					url: HCaptchaCF7Object.ajaxUrl,
					data,
				} )
					.done( function( response ) {
						if ( ! response.success ) {
							return;
						}

						// The custom element queues its own binding when the SDK is ready.
						$live.html( response.data );
					} );
			};

			const $shortcode = $( '#wpcf7-shortcode' );
			const $form = $( '#wpcf7-form' );
			let content = $form.val();
			const $live = $( '#form-live' );
			let ajaxRequest;

			// Create a MutationObserver instance.
			const observer = new MutationObserver( observerCallback );

			// Configure the observer to watch for attribute changes.
			const config = {
				attributes: true,
				subtree: true,
				attributeFilter: [ 'open' ],
				attributeOldValue: true,
			};

			// Start observing the textarea.
			observer.observe( document.querySelector( '.tag-generator-dialog' ).parentElement, config );

			$form.on( 'input', debounce( onFormChange, 300 ) );
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaCF7 = cf7;

cf7.init();
