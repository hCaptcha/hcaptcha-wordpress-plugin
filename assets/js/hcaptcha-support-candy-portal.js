/* global HCaptchaSupportCandyPortal, hcaptcha, jQuery */
// noinspection JSUnresolvedReference

const widgets = HCaptchaSupportCandyPortal.widgets;
const forms = {
	login: 'form.wpsc-default-login',
	register: 'form.wpsc-authenticate-registration',
	profile: 'form.wpsc-my-profile',
};
let uploadQueue = Promise.resolve();
let uploadFinished = null;
let uploadStarted = false;
let formNumber = 0;

const uploadSelector = '.hcaptcha-support-candy-upload';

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
	const wrappedUpload = ( ...args ) => {
		uploadQueue = uploadQueue.then( () => new Promise( ( resolve ) => {
			let executing = false;
			const expires = Date.now() + 120000;
			const waitForToken = window.setInterval( () => {
				const wrapper = document.querySelector( uploadSelector );
				const widget = wrapper?.querySelector( '.h-captcha' );
				// The hidden ID also accompanies a challenge that has not rendered yet.
				const exempt = ! widget && wrapper?.querySelector( '.hcaptcha-widget-id' );
				const widgetId = wrapper && window.hCaptchaGetWidgetId?.( wrapper );
				const response = wrapper?.querySelector( 'textarea[name="h-captcha-response"]' )?.value;

				if ( ! wrapper || Date.now() > expires ) {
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
					uploadStarted = false;
					uploadFinished = resolve;
					nativeUpload( ...args );

					window.setTimeout( () => {
						if ( ! uploadStarted && uploadFinished === resolve ) {
							window.hCaptchaReset?.( wrapper );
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
		} ) );
	};

	wrappedUpload.hCaptchaPatched = true;
	window.wpsc_file_upload = wrappedUpload;
};

const mount = () => {
	let added = false;

	document.querySelectorAll( 'form.wpsc-create-ticket' ).forEach( ( form ) => {
		const button = form.nextElementSibling?.querySelector( '#wpsc-ct-submit' );
		associateButton( form, button );
		added ||= !! form.querySelector( '.h-captcha' ) && ! form.dataset.hCaptchaPortalMounted;
		form.dataset.hCaptchaPortalMounted = '1';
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

			const wrapper = document.createElement( 'div' );
			wrapper.className = `hcaptcha-support-candy-${ surface }`;
			wrapper.innerHTML = widgets[ surface ];
			form.append( wrapper );
			added = true;
		} );
	}

	if ( widgets.upload ) {
		const body = document.querySelector( 'div.wpsc-body' );
		const input = body?.querySelector( 'input[type="file"]' );

		if ( input && ! body.querySelector( uploadSelector ) ) {
			const wrapper = document.createElement( 'div' );
			wrapper.className = 'hcaptcha-support-candy-upload';
			wrapper.innerHTML = widgets.upload;
			wrapper.dataset.hcaptchaHpName = wrapper.querySelector( 'input[id^="hcap_hp_"]' )?.name ?? '';
			body.prepend( wrapper );
			added = true;
		}
	}

	patchUpload();

	if ( added ) {
		window.hCaptchaBindEvents?.();
	}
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
	if ( interaction && event.isTrusted && widgets.upload && control?.closest( '.wpsc-body' ) ) {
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

	const wrapper = document.querySelector( uploadSelector );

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
		window.hCaptchaReset?.( wrapper );
		window.hCaptchaFST?.getToken?.();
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
