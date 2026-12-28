/* global jQuery, hcaptcha, HCaptchaFluentFormObject */

import { helper } from './hcaptcha-helper.js';

const hCaptchaFluentForm = window.hCaptchaFluentForm || ( function( window, $ ) {
	const action = 'fluentform_submit';

	const app = {
		init() {
			// Install global fetch event wrapper (idempotent).
			helper.installFetchEvents();
			window.addEventListener( 'hCaptchaFetch:before', app.fetchBefore );
			window.addEventListener( 'hCaptchaFetch:complete', app.fetchComplete );

			// Initialize conversational form behavior when hCaptcha library is ready.
			document.addEventListener( 'hCaptchaLoaded', app.onHCaptchaLoaded );

			// The empty conversational container cannot receive an interaction until its script runs.
			const interaction = window.HCaptchaMainObject?.formInteractionEvent;
			if ( interaction && window.HCaptchaFluentFormObject && document.querySelector( '.ffc_conv_form' ) ) {
				document.dispatchEvent( new CustomEvent( interaction ) );
			}

			$( document ).on( 'ajaxComplete', app.ajaxCompleteHandler );
		},

		onHCaptchaLoaded() {
			const formSelector = '.ffc_conv_form';

			const forms = [ ...document.querySelectorAll( formSelector ) ].filter( ( form ) => ! form.querySelector( 'h-captcha' ) );

			if ( ! forms.length || ! window.HCaptchaFluentFormObject || document.getElementById( HCaptchaFluentFormObject.id ) ) {
				return;
			}

			const hasOwnCaptcha = () => {
				return document.getElementById( 'hcaptcha-container' ) !== null;
			};

			/**
			 * Process conversational form.
			 *
			 * @param {Element} form Conversational form container.
			 */
			const processForm = ( form ) => {
				const submitBtnSelector = '[class*="ff-btn-submit-"] > img, .ff-btn';

				const addCaptcha = () => {
					if ( form.querySelector( 'h-captcha, #hcaptcha-container' ) ) {
						return;
					}

					const hCaptchaHiddenClass = 'h-captcha-hidden';
					const hCaptchaClass = 'h-captcha';
					const formId = form.closest( '[data-form_id]' )?.getAttribute( 'data-form_id' );
					const hiddenCaptcha = [ ...document.querySelectorAll( '.h-captcha-hidden' ) ]
						.find( ( node ) => node.dataset.formId === formId );
					const submitBtn = form.querySelector( submitBtnSelector );
					if ( ! submitBtn || ! hiddenCaptcha?.querySelector( 'h-captcha' ) ) {
						return;
					}

					/**
					 * @type {HTMLElement}
					 */
					const hCaptchaNode = hiddenCaptcha.cloneNode( true );
					const wrappingForm = document.createElement( 'form' );

					wrappingForm.setAttribute( 'method', 'POST' );
					submitBtn.parentNode.insertBefore( wrappingForm, submitBtn );
					wrappingForm.appendChild( submitBtn );
					submitBtn.before( hCaptchaNode );
					hCaptchaNode.classList.remove( hCaptchaHiddenClass );
					hCaptchaNode.querySelector( 'h-captcha' ).classList.add( hCaptchaClass );
					hCaptchaNode.style.display = 'block';

					window.hCaptchaBindEvents();
				};

				const mutationObserverCallback = () => {
					if ( form.querySelector( '.vff.ffc_last_step' ) ) {
						addCaptcha();
					}
				};

				if ( form.querySelector( '#hcaptcha-container' ) ) {
					return;
				}

				const config = {
					childList: true,
					attributes: true,
					attributeFilter: [ 'class' ],
					subtree: true,
				};

				const observer = new MutationObserver( mutationObserverCallback );
				observer.observe( form, config );
				mutationObserverCallback();
			};

			function waitForElement( form, selector ) {
				return new Promise( ( resolve ) => {
					if ( form.querySelector( selector ) ) {
						return resolve();
					}

					const observer = new MutationObserver( () => {
						if ( form.querySelector( selector ) ) {
							resolve();
							observer.disconnect();
						}
					} );

					observer.observe( form, {
						childList: true,
						subtree: true,
					} );
				} );
			}

			/**
			 * Custom render function using Fluent Forms conversational callback.
			 *
			 * @param {string} container The hCaptcha container selector.
			 * @param {Object} params    Parameters.
			 */
			const render = ( container, params ) => {
				if ( container !== '#hcaptcha-container' && container !== 'hcaptcha-container' && container?.id !== 'hcaptcha-container' ) {
					return originalRender.call( hcaptcha, container, params );
				}
				const renderParams = { ...window.hCaptcha.getParams() };

				if ( hasOwnCaptcha() && renderParams.size === 'invisible' ) {
					// Cannot use invisible hCaptcha with conversational form.
					renderParams.size = 'normal';
				}

				renderParams.callback = params.callback;
				return originalRender.call( hcaptcha, container, renderParams );
			};

			// Intercept render request.
			const originalRender = hcaptcha.render;
			hcaptcha.render = render;

			// Launch Fluent Forms conversational script.
			const t = document.getElementsByTagName( 'script' )[ 0 ];
			const s = document.createElement( 'script' );

			s.type = 'text/javascript';
			s.id = HCaptchaFluentFormObject.id;
			s.src = HCaptchaFluentFormObject.url;
			t.parentNode.insertBefore( s, t );

			forms.forEach( ( form ) => {
				waitForElement( form, '.vff-footer' ).then( () => processForm( form ) );
			} );
		},

		fetchBefore( event ) {
			const config = event?.detail?.args?.[ 1 ] ?? {};
			const body = config.body;

			if ( ! ( body instanceof FormData || body instanceof URLSearchParams ) ) {
				return;
			}

			if ( body.get( 'action' ) !== action ) {
				return;
			}

			const data = body.get( 'data' ) ?? '';
			const formId = body.get( 'form_id' ) ?? '';
			const $node = $( `.ff_conv_app_${ formId }` );
			const nonceName = 'hcaptcha_fluentform_nonce';

			if ( $node?.length ) {
				// Use shared helper to append hCaptcha params only when missing.
				const options = { data };

				helper.addHCaptchaData( options, '', nonceName, $node );
				body.set( 'data', options.data );
				config.body = body;
				event.detail.args[ 1 ] = config;
			}
		},

		fetchComplete( event ) {
			const config = event?.detail?.args?.[ 1 ] ?? {};
			const body = config.body;

			if ( ! ( body instanceof FormData || body instanceof URLSearchParams ) ) {
				return;
			}

			if ( body.get( 'action' ) !== action ) {
				return;
			}

			window.hCaptchaBindEvents();
		},

		// jQuery ajaxComplete handler.
		ajaxCompleteHandler( event, xhr, settings ) {
			const params = new URLSearchParams( settings.data );

			if ( params.get( 'action' ) !== action ) {
				return;
			}

			window.hCaptchaBindEvents();
		},
	};

	return app;
}( window, jQuery ) );

window.hCaptchaFluentForm = hCaptchaFluentForm;

hCaptchaFluentForm.init();
