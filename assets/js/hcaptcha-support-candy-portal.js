/* global HCaptchaSupportCandyPortal, hcaptcha, jQuery */
// noinspection JSUnresolvedReference

const widgets = HCaptchaSupportCandyPortal.widgets;
const forms = {
	login: 'form.wpsc-default-login',
	register: 'form.wpsc-authenticate-registration',
	profile: 'form.wpsc-my-profile',
};
let uploadQueue = Promise.resolve();
let queuedUploads = 0;
let uploadFinished = null;
let uploadStarted = false;
let activeUpload = null;
let formNumber = 0;

const uploadSelector = '.hcaptcha-support-candy-upload';
const uploadArea = '.wpsc-body, .wpsc-modal-body';

const associateButton = ( form, button ) => {
	if ( ! button || button.form === form ) {
		return;
	}

	form.id ||= 'hcaptcha-support-candy-form-' + ++formNumber;
	button.type = 'button';
	button.setAttribute( 'form', form.id );
};

const patchUpload = () => {
	if ( ! widgets.upload || 'function' !== typeof window.wpsc_file_upload || window.wpsc_file_upload.hCaptchaPatched ) {
		return;
	}

	const nativeUpload = window.wpsc_file_upload;
	const nativePending = window.wpsc_uploads_pending;
	if ( typeof nativePending === 'function' ) {
		window.wpsc_uploads_pending = ( ...args ) => {
			if ( nativePending( ...args ) ) {
				return true;
			}
			if ( queuedUploads && window.supportcandy?.translations?.upload_in_progress ) {
				const wrapper = activeUpload || document.querySelector( uploadSelector );
				if ( wrapper && ! wrapper.querySelector( '.hcaptcha-upload-status' ) ) {
					const status = document.createElement( 'p' );
					status.className = 'hcaptcha-upload-status';
					status.setAttribute( 'role', 'status' );
					status.textContent = window.supportcandy.translations.upload_in_progress;
					wrapper.append( status );
				}
			}
			return queuedUploads > 0;
		};
	}

	const wrappedUpload = ( ...args ) => {
		const attachment = [ ...document.getElementsByClassName( args[ 1 ] ) ]
			.find( ( node ) => node.matches( '.wpsc-editor-attachment-container, input[type="file"]' ) );
		const area = attachment?.closest( uploadArea ) || document;
		const wrapper = area.querySelector( uploadSelector );
		const isCurrent = () => wrapper?.isConnected && ( ! attachment || attachment.isConnected );
		queuedUploads++;
		uploadQueue = uploadQueue.then( () => new Promise( ( resolve ) => {
			activeUpload = wrapper;
			let executing = false;
			const expires = Date.now() + 120000;
			const waitForToken = window.setInterval( () => {
				const widget = wrapper?.querySelector( '.h-captcha' );
				// The hidden ID also accompanies a challenge that has not rendered yet.
				const exempt = ! widget && wrapper?.querySelector( '.hcaptcha-widget-id' );
				const widgetId = wrapper && window.hCaptchaGetWidgetId?.( wrapper );
				const response = wrapper?.querySelector( 'textarea[name="h-captcha-response"]' )?.value;

				if ( ! isCurrent() || Date.now() > expires ) {
					window.clearInterval( waitForToken );
					resolve();
					return;
				}

				if ( ! response && ! exempt ) {
					if ( widgetId && widget && ! executing && ( widget.dataset.size === 'invisible' || widget.dataset.force === 'true' ) ) {
						executing = true;
						hcaptcha.execute( widgetId, { async: true } ).catch( () => {
							window.clearInterval( waitForToken );
							window.hCaptchaReset?.( wrapper );
							resolve();
						} );
					}

					return;
				}

				window.clearInterval( waitForToken );
				const startUpload = () => {
					if ( ! isCurrent() ) {
						resolve();
						return;
					}

					uploadStarted = false;
					uploadFinished = resolve;
					nativeUpload( ...args );

					window.setTimeout( () => {
						// A local file rejection never sent the response to the server.
						if ( ! uploadStarted && uploadFinished === resolve ) {
							uploadFinished = null;
							resolve();
						}
					}, 2000 );
				};
				if ( window.hCaptchaFST && wrapper.querySelector( '[name="hcap_fst_token"]' ) ) {
					window.hCaptchaFST.runWhenReady( wrapper, startUpload ).then( ( started ) => {
						if ( ! started ) {
							window.hCaptchaReset?.( wrapper );
							resolve();
						}
					} );
				} else {
					startUpload();
				}
			}, 250 );
		} ) ).finally( () => {
			activeUpload = null;
			queuedUploads--;
			wrapper?.querySelector( '.hcaptcha-upload-status' )?.remove();
		} );
	};

	wrappedUpload.hCaptchaPatched = true;
	window.wpsc_file_upload = wrappedUpload;
};

// Custom elements bind themselves when connected. Only legacy markup needs an explicit bind.
const bindLegacyWidget = ( container ) => {
	const widget = container.querySelector( '.h-captcha:not(h-captcha):not(.hcaptcha-widget-id)' );
	if ( widget ) {
		window.hCaptchaBindEvents?.( widget );
	}
};

const mount = () => {
	document.querySelectorAll( 'form.wpsc-create-ticket' ).forEach( ( form ) => {
		const button = form.nextElementSibling?.querySelector( '#wpsc-ct-submit' );
		associateButton( form, button );
		if ( ! form.dataset.hCaptchaPortalMounted ) {
			form.dataset.hCaptchaPortalMounted = '1';
			bindLegacyWidget( form );
		}
	} );

	for ( const [ surface, selector ] of Object.entries( forms ) ) {
		if ( ! widgets[ surface ] ) {
			continue;
		}

		document.querySelectorAll( selector ).forEach( ( form ) => {
			if ( 'login' === surface && ! form.querySelector( 'input[name="action"][value="wpsc_default_login"]' ) ) {
				return;
			}

			if ( surface === 'profile' ) {
				const button = form.nextElementSibling?.querySelector( 'button[onclick^="wpsc_submit_my_profile"]' );
				associateButton( form, button );
			}

			if ( form.querySelector( `.hcaptcha-support-candy-${ surface }` ) ) {
				return;
			}

			if ( surface === 'register' ) {
				const cancel = form.querySelector( 'button[onclick^="window.location.reload"]' );
				if ( cancel ) {
					cancel.type = 'button';
					cancel.addEventListener( 'click', () => form.reset(), true );
				}
			}

			const wrapper = document.createElement( 'div' );
			wrapper.className = `hcaptcha-support-candy-${ surface }`;
			wrapper.innerHTML = widgets[ surface ];
			const register = surface === 'register' && form.querySelector( 'button[onclick^="wpsc_set_default_registration"]' );
			if ( register ) {
				register.before( wrapper );
			} else {
				form.append( wrapper );
			}
			bindLegacyWidget( wrapper );
		} );
	}

	if ( widgets.upload ) {
		document.querySelectorAll( uploadArea ).forEach( ( body ) => {
			const input = body.querySelector( 'input[type="file"], textarea, .mce-tinymce, .tox-tinymce' );
			if ( ! input || input.closest( uploadArea ) !== body || body.querySelector( ':scope > ' + uploadSelector ) ) {
				return;
			}
			const wrapper = document.createElement( 'div' );
			wrapper.className = 'hcaptcha-support-candy-upload';
			wrapper.innerHTML = widgets.upload;
			wrapper.dataset.hcaptchaHpName = wrapper.querySelector( 'input[id^="hcap_hp_"]' )?.name ?? '';
			body.prepend( wrapper );
			bindLegacyWidget( wrapper );
		} );
	}

	patchUpload();
};

window.wp.hooks.addFilter( 'hcaptcha.formSelector', 'hcaptcha-support-candy-portal',
	( selector ) => selector + ', ' + uploadSelector );

window.wp.hooks.addFilter( 'hcaptcha.formInteraction', 'hcaptcha-support-candy-portal',
	( activate, target ) => activate && ! target.closest( '.wpsc-link.wpsc-register' ) );

window.wp.hooks.addFilter( 'hcaptcha.submitButtonSelector', 'hcaptcha-support-candy-portal',
	( selector ) => selector + ', button[form].wpsc-button.primary' +
		', form.wpsc-authenticate-registration button[onclick^="wpsc_set_default_registration"]' );

window.wp.hooks.addFilter( 'hcaptcha.renderParams', 'hcaptcha-support-candy-portal', ( params, widget ) => {
	// Uploads are independent of any form the visitor previously submitted.
	return widget.closest( uploadSelector ) ? { ...params, callback: undefined } : params;
} );

const loadForUpload = ( event ) => {
	const interaction = window.HCaptchaMainObject?.formInteractionEvent;
	const control = event.target.closest?.( 'input[type="file"], [onclick^="wpsc_trigger_desc_attachments"]' );
	if ( interaction && event.isTrusted && widgets.upload && control?.closest( uploadArea ) ) {
		document.dispatchEvent( new CustomEvent( interaction ) );
	}
};

document.addEventListener( 'click', loadForUpload, true );
document.addEventListener( 'change', loadForUpload, true );

new MutationObserver( mount ).observe( document.body, { childList: true, subtree: true } );
mount();

jQuery.ajaxPrefilter( ( options, originalOptions, jqXHR ) => {
	if ( ! widgets.upload || ! ( options.data instanceof FormData ) || 'wpsc_file_upload' !== options.data.get( 'action' ) ) {
		return;
	}

	const wrapper = activeUpload || document.querySelector( uploadSelector );

	if ( ! wrapper ) {
		return;
	}

	uploadStarted = true;

	wrapper.querySelectorAll( 'input[name], textarea[name]' ).forEach( ( field ) => {
		options.data.set( field.name, field.value );
	} );

	const hpName = wrapper.dataset.hcaptchaHpName;
	const hpField = hpName ? document.getElementsByName( hpName )[ 0 ] : null;
	const fstField = wrapper.querySelector( 'input[name="hcap_fst_token"]' );

	if ( hpField ) {
		options.data.set( hpName, hpField.value );
	}
	if ( fstField ) {
		options.data.set( fstField.name, fstField.value );
	}

	jqXHR.always( () => {
		// The timing token stays for the ticket: a new one would be too fresh for the next request.
		window.hCaptchaReset?.( wrapper );
		uploadFinished?.();
		uploadFinished = null;
	} );
} );

jQuery( document ).on( 'ajaxComplete', ( event, xhr, settings ) => {
	const data = settings.data instanceof FormData ? settings.data : new URLSearchParams( settings.data || '' );
	const surface = Object.keys( forms ).find( ( key ) => data.get( 'action' ) === {
		login: 'wpsc_default_login',
		register: 'wpsc_authenticate_registration',
		profile: 'wpsc_set_my_profile',
	}[ key ] );

	if ( ! surface || ! widgets[ surface ] ) {
		return;
	}

	document.querySelectorAll( forms[ surface ] ).forEach( ( form ) => window.hCaptchaReset?.( form ) );
	window.hCaptchaFST?.getToken?.();
} );
