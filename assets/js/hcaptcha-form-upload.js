/* global jQuery */

import { protectUpload, queueProof, queueUpload, requestResponse } from './hcaptcha-upload.js';

/**
 * Show hCaptcha before a request of the SupportCandy chatbot.
 *
 * @param {Object}  options   jQuery AJAX options.
 * @param {Object}  request   jQuery request.
 * @param {boolean} isMessage Whether the request is a message. The chatbot answers it without hCaptcha as well.
 */
function protectChatbot( options, request, isMessage ) {
	const root = document.getElementById( 'hcaptcha-wpsc-chatbot' );

	if ( ! root ) {
		return;
	}

	if ( isMessage && options.timeout ) {
		// The limit of the chatbot is only for its answer.
		options.timeout += 120000;
	}

	const create = options.xhr;

	options.xhr = function() {
		const xhr = create.call( this );
		const nativeSend = xhr.send.bind( xhr );

		xhr.send = ( body ) => {
			const cancel = root.querySelector( 'button' );
			let isSent = false;

			const close = () => {
				root.hidden = true;
				cancel.removeEventListener( 'click', skip );
			};
			const sendOnce = ( data ) => {
				if ( isSent || request.state() !== 'pending' ) {
					return;
				}

				isSent = true;

				if ( isMessage ) {
					close();
				}

				nativeSend( data );
			};
			const skip = () => isMessage ? sendOnce( body ) : request.abort();

			cancel.addEventListener( 'click', skip );
			request.always( close );
			root.hidden = false;
			window.hCaptchaBindEvents?.();
			cancel.focus();

			queueProof(
				root,
				{
					state: () => isSent ? 'resolved' : request.state(),
					always: ( callback ) => request.always( callback ),
					abort: skip,
				},
				'hcaptcha_support_candy_new_topic_nonce',
				new URLSearchParams( body ),
				( data ) => sendOnce( data.toString() ),
			);
		};

		return xhr;
	};
}

// jQuery Form populates FormData in beforeSend, after the usual prefilters.
jQuery.ajaxPrefilter( ( options, original, jqXHR ) => {
	const chatAction = options.crossDomain ? '' : original?.data?.action;
	// The server sets this cookie when the chatbot asks whether to create a ticket.
	const isMessage = chatAction === 'wpsc_chatbot_send_message' && document.cookie.split( '; ' ).includes( 'hcaptcha_support_candy_chat=1' );

	if ( isMessage || chatAction === 'wpsc_chatbot_create_ticket' ) {
		protectChatbot( options, jqXHR, isMessage );
		return;
	}

	if ( options.crossDomain || options.processData !== false ) {
		return;
	}

	const beforeSend = options.beforeSend;
	options.beforeSend = function( request, settings ) {
		if ( beforeSend?.call( this, request, settings ) === false ) {
			return false;
		}

		const data = settings.data;
		if ( ! ( data instanceof FormData ) ) {
			return;
		}

		const action = data.get( 'action' );
		if ( data.get( 'quform_ajax_uploading' ) === '1' ) {
			const id = data.get( 'quform_form_id' );
			if ( /^\d+$/.test( id ) ) {
				const uid = data.get( 'quform_form_uid' );
				const selector = `[name="quform_form_id"][value="${ id }"]`;
				const root = uid ? document.getElementById( 'quform-form-' + uid ) : document;
				const form = root?.querySelector( selector )?.form;
				protectUpload( settings, request, form, 'hcaptcha_quform_nonce' );
			}
		}

		if ( action === 'wpsc_tinymce_upload_file' ) {
			protectUpload( settings, request, document.querySelector( '.hcaptcha-support-candy-upload' ), 'hcaptcha_support_candy_upload_nonce' );
		}

		if ( [ 'wppb_ajax_simple_avatar' ].includes( action ) ) {
			const root = document.querySelector( '[name="hcaptcha_profile_builder_register_nonce"]' )
				?.closest( 'form, #hcaptcha-profile-builder-upload' );
			protectUpload( settings, request, root, 'hcaptcha_profile_builder_register_nonce' );
		}

		if ( [ 'um_imageupload', 'um_fileupload' ].includes( action ) ) {
			const id = data.get( 'set_id' );
			const root = /^\d+$/.test( id ) && document.querySelector( `.um-register.um-${ id } form` );
			if ( root ) {
				protectUpload( settings, request, root, 'hcaptcha_um_register_nonce' );
			}
		}

		if ( /[?&]action=nf_fu_upload(&|$)/.test( settings.url ) ) {
			// The server has verified the file with its first chunk.
			const verified = /^bytes [1-9]/.test( settings.headers?.[ 'Content-Range' ] );
			protectUpload( settings, request, ninjaForm( data.get( 'form_id' ) ), '', verified );
		}
	};
} );

/**
 * Find the hCaptcha of a Ninja Form.
 *
 * @param {string} id Form ID. It has a suffix when the page has the same form several times.
 * @return {HTMLElement|null} Element with the hCaptcha fields.
 */
function ninjaForm( id ) {
	const root = document.getElementById( 'nf-form-' + id + '-cont' );

	// The Multi-Part add-on keeps only the current part of a form on the page. The widget can be in another one.
	return root?.querySelector( '[name="hcaptcha-widget-id"]' )
		? root
		: document.getElementById( 'hcaptcha-nf-upload-' + parseInt( id, 10 ) );
}

// Responses for the files of page changes. A form with an open challenge has null.
const pageChanges = new WeakMap();

/**
 * Whether a native submission of Quform only changes the page and brings files, which the server then keeps.
 *
 * @param {HTMLFormElement}  form      Form.
 * @param {HTMLElement|null} submitter Pressed button.
 * @return {boolean} Whether the files need a response of their own.
 */
function keepsFiles( form, submitter ) {
	const isLastPage = form.querySelector( '.quform-last-page.quform-current-page' );

	return ( ! isLastPage || submitter?.value === 'back' ) &&
		// An exempt form has no widget.
		form.querySelector( 'h-captcha, .h-captcha' ) !== null &&
		Array.from( form.elements ).some( ( { files } ) => files?.length );
}

/**
 * Add a response to the form that the browser is about to send.
 *
 * @param {HTMLFormElement} form     Form.
 * @param {string}          response Response.
 */
function addResponse( form, response ) {
	const input = document.createElement( 'input' );

	input.type = 'hidden';
	input.name = 'h-captcha-response';
	input.value = response;

	// The server takes the last field with this name. The widget has one too.
	form.append( input );
	// By then, the browser has read the form. A visitor can return to this page.
	window.setTimeout( () => input.remove() );
}

// Quform without AJAX submits the form to change its page. The widget is on the last page and belongs to the submission.
jQuery( document ).on( 'submit', '.quform-form', async function( event ) {
	const form = this;
	const submitter = event.originalEvent?.submitter ?? null;

	// Quform with AJAX cancels the event.
	if ( event.isDefaultPrevented() ) {
		return;
	}

	let response = pageChanges.get( form );

	if ( typeof response === 'string' ) {
		pageChanges.delete( form );
		addResponse( form, response );
		return;
	}

	if ( ! keepsFiles( form, submitter ) ) {
		return;
	}

	event.preventDefault();

	if ( response === null ) {
		return;
	}

	pageChanges.set( form, null );

	try {
		response = await requestResponse( form, jQuery.Deferred() );
	} catch ( error ) {
		// The visitor has left the challenge and can press the button again.
		if ( /challenge-(closed|expired)/.test( error ) ) {
			pageChanges.delete( form );
			return;
		}

		// The server reports that there is no response.
		response = '';
	}

	pageChanges.set( form, response );

	if ( form.requestSubmit ) {
		form.requestSubmit( submitter || undefined );
	} else {
		( submitter || form.querySelector( '[type="submit"]' ) ).click();
	}
} );

// Plupload and the form builder use native XHR. Limit interception to same-origin WordPress uploads.
const endpoints = new WeakMap();
const { open, send } = XMLHttpRequest.prototype;

XMLHttpRequest.prototype.open = function( method, url, ...args ) {
	const endpoint = new URL( url, document.baseURI );
	endpoints.delete( this );
	if ( method.toUpperCase() === 'POST' && args[ 0 ] !== false && endpoint.origin === window.location.origin && ( endpoint.pathname.endsWith( '/admin-ajax.php' ) || endpoint.pathname.endsWith( '/async-upload.php' ) || endpoint.searchParams.has( 'gf_page' ) ) ) {
		endpoints.set( this, endpoint );
	}
	return open.call( this, method, url, ...args );
};

// The form that the visitor has used last.
let lastForm = null;

[ 'pointerdown', 'keydown', 'click', 'change', 'drop' ].forEach( ( type ) => {
	document.addEventListener(
		type,
		( { target } ) => {
			// An uploader can open a dialog outside the form before it sends the file.
			lastForm = target.closest?.( 'form' ) ?? lastForm;
		},
		true,
	);
} );

/**
 * Choose the form that sends the file. A page can have the same form several times, for example in a popup.
 *
 * @param {HTMLFormElement[]} forms Copies of the form.
 * @return {HTMLFormElement|undefined} The copy used last.
 */
function chooseForm( forms ) {
	return forms.includes( lastForm ) ? lastForm : forms[ 0 ];
}

/**
 * Find the form that sends the file.
 *
 * @param {string} selector Selector of the form.
 * @return {HTMLFormElement|undefined} Form.
 */
function findForm( selector ) {
	return chooseForm( Array.from( document.querySelectorAll( selector ) ) );
}

/**
 * Resolve native upload endpoints to the challenge on the originating form.
 *
 * @param {URL}                      endpoint Request URL.
 * @param {FormData|URLSearchParams} data     Request body.
 * @return {Array} Form and nonce.
 */
function uploadForm( endpoint, data ) {
	const id = data.get( 'form_id' );
	if ( endpoint.searchParams.has( 'gf_page' ) && /^\d+$/.test( id ) && data.has( 'field_id' ) ) {
		return [ findForm( '#gform_' + id ), 'gravity_forms_nonce' ];
	}

	const action = data.get( 'action' ) || endpoint.searchParams.get( 'action' );
	if ( action === 'upload-attachment' && endpoint.pathname.endsWith( '/async-upload.php' ) ) {
		const match = /^wpforms-\D*(\d+)/.exec( data.get( 'post_id' ) );
		return [ match && findForm( '#wpforms-form-' + match[ 1 ] ), 'hcaptcha_wpforms_nonce' ];
	}
	if ( action === 'wpforms_upload_chunk_init' && /^\d+$/.test( id ) ) {
		return [ findForm( '#wpforms-form-' + id ), 'hcaptcha_wpforms_nonce' ];
	}
	if ( [ 'wpforms_paypal_commerce_create_order', 'wpforms_paypal_commerce_create_subscription', 'wpforms_paypal_commerce_subscription_processor_create' ].includes( action ) && /^\d+$/.test( data.get( 'wpforms[id]' ) ) ) {
		return [ findForm( '#wpforms-form-' + data.get( 'wpforms[id]' ) ), 'hcaptcha_wpforms_nonce' ];
	}
	if ( action === 'fluentform_file_upload' && /^\d+$/.test( data.get( 'formId' ) ) ) {
		const formId = data.get( 'formId' );
		const root = findForm( `form.frm-fluent-form[data-form_id="${ formId }"]` ) ||
			document.getElementById( 'fluentform_' + formId ) ||
			// A conversational form shows its widget only at the last question. Until then, the widget is in a template.
			document.querySelector( `.h-captcha-hidden[data-form-id="${ formId }"]` );
		return [ root, 'hcaptcha_fluentform_nonce' ];
	}
	if ( [ 'forminator_multiple_file_upload', 'forminator_update_payment_amount' ].includes( action ) && /^\d+$/.test( id ) ) {
		const forms = Array.from( document.querySelectorAll( '#forminator-module-' + id ) );
		const renderId = data.get( 'render_id' );
		if ( renderId !== null ) {
			return [ forms.find( ( form ) => form.dataset.forminatorRender === renderId ), 'hcaptcha_forminator_nonce' ];
		}
		// Payment fields initialize before interaction. A legacy request must not wait on an arbitrary copy.
		const ambiguous = action === 'forminator_update_payment_amount' && forms.length > 1 && ! forms.includes( lastForm );
		return [ ambiguous ? undefined : chooseForm( forms ), 'hcaptcha_forminator_nonce' ];
	}
	if ( action === 'frm_submit_dropzone' && /^\d+$/.test( id ) ) {
		const field = Object.values( window.__frmDropzone || {} ).find( ( item ) =>
			String( item.formID ) === id && String( item.fieldID ) === data.get( 'field_id' ),
		);
		const owner = /^\d+$/.test( field?.parentFormID ) && Number( field.parentFormID ) ? field.parentFormID : id;
		const inputs = document.querySelectorAll( `form.frm-show-form [name="form_id"][value="${ owner }"]` );
		return [ chooseForm( Array.from( inputs, ( input ) => input.form ) ), 'hcaptcha_formidable_forms_nonce' ];
	}
	if ( [ 'rtcl_gallery_upload', 'rtcl_fb_gallery_image_upload', 'rtcl_fb_file_upload' ].includes( action ) ) {
		const root = document.getElementById( action === 'rtcl_gallery_upload' ? 'rtcl-post-form' : 'rtcl-fb-extra-form' );
		return [ root, 'hcaptcha_classified_listing_listing_nonce' ];
	}
	return [];
}

/**
 * Give a native request the state that a jQuery request has.
 *
 * @param {XMLHttpRequest} xhr Native request.
 * @return {Object} Deferred object, which is rejected when the uploader cancels the request.
 */
function trackRequest( xhr ) {
	const request = jQuery.Deferred();
	const { abort } = xhr;

	// The browser fires no event for a request that is not sent yet, and can still send it later.
	xhr.abort = () => {
		request.reject();
		abort.call( xhr );
	};
	request.abort = () => xhr.abort();

	return request;
}

/**
 * Initialize payment fields after the visitor starts using their form.
 *
 * @param {HTMLElement}              root    Native form.
 * @param {Object}                   request Pending request.
 * @param {string}                   nonce   Nonce field name.
 * @param {FormData}                 body    Native payment fields without files.
 * @param {function(FormData): void} forward Original send operation.
 */
async function initializePayment( root, request, nonce, body, forward ) {
	while ( root.isConnected && request.state() === 'pending' && lastForm !== root && ! root.querySelector( '[name="h-captcha-response"]' )?.value ) {
		await new Promise( ( resolve ) => window.setTimeout( resolve, 200 ) );
	}
	if ( root.isConnected && request.state() === 'pending' ) {
		queueUpload( root, request, nonce, body, forward );
	} else {
		request.abort();
	}
}

XMLHttpRequest.prototype.send = function( data ) {
	const endpoint = endpoints.get( this );
	// WPForms announces a file in an ordinary body before it sends the chunks.
	const init = typeof data === 'string' && data.includes( 'wpforms_upload_chunk_init' );
	if ( ! endpoint || ! ( init || data instanceof FormData ) ) {
		return send.call( this, data );
	}

	const payment = data instanceof FormData && data.get( 'action' ) === 'forminator_update_payment_amount';
	let body = data;
	if ( init ) {
		body = new URLSearchParams( data );
	}
	const form = uploadForm( endpoint, body );
	if ( ! form[ 0 ]?.querySelector( '[name="hcaptcha-widget-id"]' ) ) {
		return send.call( this, data );
	}

	const [ root, nonce ] = form;
	if ( payment ) {
		if ( ! root.querySelector( 'h-captcha, .h-captcha' ) ) {
			return send.call( this, data );
		}
		body = new FormData();
		// Native visibility preparation can upload post images; protected initialization needs only scalar fields.
		for ( const [ name, value ] of data ) {
			if ( typeof value === 'string' ) {
				body.append( name, value );
			}
		}
		initializePayment( root, trackRequest( this ), nonce, body, ( proof ) => send.call( this, proof ) );
		return;
	}
	queueUpload( root, trackRequest( this ), nonce, body, ( proof ) => send.call( this, init ? proof.toString() : proof ) );
};

// Current WPForms PayPal Commerce uses fetch before its final form submission.
const nativeFetch = window.fetch;
if ( typeof nativeFetch === 'function' ) {
	window.fetch = function( input, options ) {
		const endpoint = new URL( typeof input === 'string' || input instanceof URL ? input : input.url, document.baseURI );
		const action = endpoint.searchParams.get( 'action' ) || '';
		if ( endpoint.origin !== window.location.origin || ! endpoint.pathname.endsWith( '/admin-ajax.php' ) ||
			! /^wpforms_paypal_commerce_(?:create_order|create_subscription|subscription_processor_create)$/.test( action ) ||
			options?.method?.toUpperCase() !== 'POST' || ! ( options.body instanceof FormData ) ) {
			return nativeFetch.call( this, input, options );
		}
		const form = uploadForm( endpoint, options.body );
		if ( ! form[ 0 ]?.querySelector( '[name="hcaptcha-widget-id"]' ) ) {
			return nativeFetch.call( this, input, options );
		}
		const [ root, nonce ] = form;
		const request = jQuery.Deferred();
		return new Promise( ( resolve, reject ) => {
			const abort = () => {
				request.reject();
				reject( new DOMException( 'The request was aborted.', 'AbortError' ) );
			};
			request.abort = abort;
			if ( options.signal?.aborted ) {
				abort();
				return;
			}
			options.signal?.addEventListener( 'abort', abort, { once: true } );
			request.always( () => options.signal?.removeEventListener( 'abort', abort ) );
			queueUpload( root, request, nonce, options.body, ( proof ) => {
				nativeFetch.call( this, input, { ...options, body: proof } ).then(
					( response ) => {
						request.resolve();
						resolve( response );
					},
					( error ) => {
						request.reject();
						reject( error );
					},
				);
			} );
		} );
	};
}
