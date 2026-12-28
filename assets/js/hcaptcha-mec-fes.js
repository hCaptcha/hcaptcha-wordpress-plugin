/**
 * Place the hCaptcha widget inside MEC's frontend event submission form.
 */
const placeHCaptcha = () => {
	document.querySelectorAll( '.hcaptcha-mec-fes' ).forEach( ( widget ) => {
		let formContainer = widget.previousElementSibling;

		while ( formContainer && ! formContainer.classList.contains( 'mec-fes-form' ) ) {
			formContainer = formContainer.previousElementSibling;
		}

		const form = formContainer?.querySelector( '#mec_fes_form' );
		const submit = form?.querySelector( '.mec-fes-sub-button' );

		if ( submit ) {
			submit.parentElement.insertBefore( widget, submit );
		}
	} );
};

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', placeHCaptcha );
} else {
	placeHCaptcha();
}

// MEC cancels the native submission and lets the visitor correct AJAX validation errors.
wp.hooks.addFilter(
	'hcaptcha.ajaxSubmitButton',
	'hcaptcha/mec-fes',
	( isAjax, button ) => isAjax || button.matches( '#mec_fes_form .mec-fes-sub-button' ),
);

// MEC sends images in separate requests before it serializes the event form.
const uploads = [ 'mec_fes_upload_featured_image', 'mec_event_gallery_image_upload' ];
const imageInput = '#mec_featured_image_file, #mec_event_gallery_image_uploader, input[id^="mec_fes_"][id$="_thumbnail_file"]';
const pending = new WeakMap();
const ready = new WeakSet();

document.addEventListener( 'change', ( event ) => {
	const input = event.target;
	const form = input.closest?.( '#mec_fes_form' );
	const widget = form?.querySelector( '.hcaptcha-mec-fes .h-captcha' );
	if ( ! widget || ! input.matches( imageInput ) || ready.has( input ) || ! input.files?.length ) {
		return;
	}

	event.stopImmediatePropagation();
	const interaction = window.HCaptchaMainObject?.formInteractionEvent;
	if ( interaction ) {
		document.dispatchEvent( new CustomEvent( interaction ) );
	}
	const automatic = widget.dataset.size === 'invisible' || widget.dataset.force === 'true';
	if ( ! automatic && ! form.querySelector( '[name="h-captcha-response"]' )?.value ) {
		widget.scrollIntoView?.( { block: 'center' } );
	}

	window.clearInterval( pending.get( form ) );
	const expires = Date.now() + 120000;
	let executing = false;
	const resume = () => {
		ready.add( input );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		ready.delete( input );
	};
	const refuse = () => {
		// Without a response the image is refused, and MEC shows the reason next to its field.
		window.clearInterval( timer );
		resume();
		// Let the visitor select the same file again.
		input.value = '';
	};
	const timer = window.setInterval( () => {
		if ( ! input.isConnected ) {
			window.clearInterval( timer );
			return;
		}

		if ( ! form.querySelector( '[name="h-captcha-response"]' )?.value ) {
			const id = window.hCaptchaGetWidgetId?.( widget );
			if ( automatic && id && ! executing ) {
				executing = true;
				window.hcaptcha.execute( id, { async: true } ).catch( () => {
					window.hCaptchaReset?.( form );
					refuse();
				} );
			} else if ( ! executing && Date.now() > expires ) {
				refuse();
			}
			return;
		}

		window.clearInterval( timer );

		if ( window.hCaptchaFST && form.querySelector( '[name="hcap_fst_token"]' ) ) {
			window.hCaptchaFST.runWhenReady( form, resume );
		} else {
			resume();
		}
	}, 200 );
	pending.set( form, timer );
}, true );

window.jQuery?.ajaxPrefilter?.( ( options, original, xhr ) => {
	const data = options.data;
	if ( options.crossDomain ) {
		return;
	}

	const eventSubmission = typeof data === 'string' && new URLSearchParams( data ).get( 'action' ) === 'mec_fes_form';
	if ( ! eventSubmission && ! ( data instanceof FormData && uploads.includes( data.get( 'action' ) ) ) ) {
		return;
	}

	const form = document.querySelector( '#mec_fes_form' );
	if ( ! form?.querySelector( '.hcaptcha-mec-fes' ) ) {
		return;
	}

	if ( ! eventSubmission ) {
		const fields = '.hcaptcha-mec-fes [name], [name^="hcap_hp_"], [name="hcap_fst_token"], [name="mec[post_id]"]';
		form.querySelectorAll( fields ).forEach( ( field ) => data.set( field.name, field.value ) );
	}
	xhr.always( () => {
		window.hCaptchaReset?.( form );

		// An image leaves the timing token to the event: a new one would be too fresh for the next request.
		if ( eventSubmission ) {
			window.hCaptchaFST?.getToken?.();
		}
	} );
} );
