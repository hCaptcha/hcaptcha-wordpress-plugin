/* global jQuery, hCaptchaBindEvents, elementorFrontend */

jQuery( document ).on( 'ajaxSuccess', function( event, xhr, settings ) {
	const params = new URLSearchParams( settings.data );

	if ( params.get( 'action' ) !== 'elementor_pro_forms_send_form' ) {
		return;
	}

	hCaptchaBindEvents();
} );

const atomicFormOriginalMessages = new WeakMap();
const atomicInstances = new WeakMap();
let nextInstance = 0;

// Elementor builds its own FormData. Repeated templates can share both signed and form IDs.
document.addEventListener( 'elementor/atomic-form/before-submit', ( { target, detail } ) => {
	if ( ! target.querySelector?.( '[data-hcaptcha-atomic-widget]' ) || typeof detail?.addFields !== 'function' ) {
		return;
	}

	if ( ! atomicInstances.has( target ) ) {
		atomicInstances.set( target, String( ++nextInstance ) );
	}
	detail.addFields( { hcap_atomic_instance: atomicInstances.get( target ) } );
} );

const setAtomicFormMessage = ( form, message ) => {
	const paragraph = form.querySelector( '[data-e-type="e-form-error-message"] > :is(p, span)' );

	if ( ! paragraph ) {
		return;
	}

	const original = atomicFormOriginalMessages.get( paragraph );

	if ( ! message ) {
		if ( original ) {
			paragraph.replaceChildren( original );
			atomicFormOriginalMessages.delete( paragraph );
		}

		return;
	}

	if ( ! original ) {
		const content = document.createDocumentFragment();
		while ( paragraph.firstChild ) {
			content.appendChild( paragraph.firstChild );
		}
		atomicFormOriginalMessages.set( paragraph, content );
	}

	paragraph.textContent = message;
};

const hcaptchaElementorPro = function() {
	if ( 'undefined' === typeof elementorFrontend ) {
		return;
	}

	if ( ! window.hCaptchaAtomicFormFetchWrapped && 'function' === typeof window.fetch ) {
		const originalFetch = window.fetch;

		window.fetch = function( resource, options ) {
			const payload = options?.body;
			let form;

			if (
				payload instanceof FormData &&
				payload.get( 'action' ) === 'elementor_pro_atomic_forms_send_form'
			) {
				const candidates = [ ...document.querySelectorAll( 'form[data-e-type="e-form"]' ) ]
					.filter( ( item ) =>
						item.dataset.id === payload.get( 'form_id' ) &&
						item.querySelector( '[data-hcaptcha-atomic-widget]' ),
					);
				const submittedWidgetId = payload.get( 'hcaptcha-widget-id' );
				const instance = payload.get( 'hcap_atomic_instance' );
				if ( instance ) {
					payload.delete( 'hcap_atomic_instance' );
					form = candidates.find( ( item ) => atomicInstances.get( item ) === instance );
				} else if ( submittedWidgetId ) {
					const matches = candidates.filter( ( item ) => item.querySelector( '[name="hcaptcha-widget-id"]' )?.value === submittedWidgetId );
					form = matches.length === 1 ? matches[ 0 ] : null;
				} else if ( candidates.length === 1 ) {
					form = candidates[ 0 ];
				}

				if ( form ) {
					const names = [
						'h-captcha-response',
						'hcaptcha-widget-id',
						'hcap_hp_sig',
						'hcap_fst_token',
						form.querySelector( 'input[name^="hcap_hp_"]:not([name="hcap_hp_sig"])' )?.name,
					];

					for ( const name of names ) {
						if ( ! name ) {
							continue;
						}

						const field = form.querySelector( `[name="${ name }"]` );

						if ( field ) {
							payload.set( name, field.value );
						}
					}
				}
			}

			const response = originalFetch.call( this, resource, options );

			if ( form && response && 'function' === typeof response.then ) {
				const captcha = form.querySelector( '.h-captcha' );
				const reset = () => {
					if ( captcha ) {
						window.hCaptchaReset?.( captcha );
					}
					window.hCaptchaFST?.getToken();
				};
				response.then( ( result ) => {
					reset();

					if ( ! result?.ok || 'function' !== typeof result.clone ) {
						setAtomicFormMessage( form, '' );
						return;
					}

					result.clone().json().then( ( data ) => {
						if ( true !== data?.success ) {
							const isCaptchaError = false === data?.success && result.headers?.get( 'X-HCaptcha-Error' ) === '1';
							setAtomicFormMessage( form, isCaptchaError && 'string' === typeof data.data?.message ? data.data.message : '' );
						}
					} ).catch( () => setAtomicFormMessage( form, '' ) );
				}, () => {
					reset();
					setAtomicFormMessage( form, '' );
				} );
			}

			return response;
		};

		window.hCaptchaAtomicFormFetchWrapped = true;
	}

	wp.hooks.addFilter(
		'hcaptcha.params',
		'hcaptcha',
		( params ) => {
			if ( ! elementorFrontend.isEditMode?.() ) {
				return params;
			}

			try {
				return window.parent.HCaptchaMainObject?.params || params;
			} catch {
				// A cross-origin editor cannot share its settings.
				return params;
			}
		},
	);

	wp.hooks.addFilter(
		'hcaptcha.ajaxSubmitButton',
		'hcaptcha',
		( isAjaxSubmitButton, submitButtonElement ) => {
			if ( submitButtonElement.closest( '.elementor-form, form[data-e-type="e-form"]' ) ) {
				return true;
			}

			return isAjaxSubmitButton;
		},
	);
};

window.hCaptchaElementorPro = hcaptchaElementorPro;

jQuery( document ).ready( hcaptchaElementorPro );
