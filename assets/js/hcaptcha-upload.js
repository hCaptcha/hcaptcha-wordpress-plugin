import { helper } from './hcaptcha-helper.js';

// The hCaptcha API can start loading only when a visitor selects a file.
const API_TIMEOUT = 30000;

// The hCaptcha API ends an abandoned challenge itself. This limit is for a challenge that never opens.
const CHALLENGE_TIMEOUT = 180000;

const queues = new WeakMap();
let challenges = Promise.resolve();

/**
 * Load the hCaptcha API if it waits for an interaction with a form.
 */
function requestAPI() {
	const interaction = window.HCaptchaMainObject?.formInteractionEvent;
	if ( interaction ) {
		document.dispatchEvent( new CustomEvent( interaction ) );
	}
}

/**
 * Send a request with a fresh response of the widget in the form.
 *
 * @param {HTMLElement}                        root  The form that owns the challenge.
 * @param {Object}                             xhr   jQuery request.
 * @param {string}                             nonce Nonce field name.
 * @param {FormData|URLSearchParams}           data  The original payload.
 * @param {function(FormData|URLSearchParams)} send  Original transport.
 * @param {boolean}                            keep  Whether the server accepts the response once more after success.
 * @return {Promise} Resolves when this request ends.
 */
async function sendProof( root, xhr, nonce, data, send, keep ) {
	if ( xhr.state() !== 'pending' || ! root.isConnected ) {
		xhr.abort();
		return;
	}

	const widget = root.querySelector( '.h-captcha' );
	const responseField = () => root.querySelector( 'textarea[name="h-captcha-response"], input[name="h-captcha-response"]' );
	const finished = new Promise( ( resolve ) => xhr.always( ( result ) => resolve( result ) ) );
	const expires = Date.now() + 120000;
	let response;
	let kept = false;

	try {
		requestAPI();

		const automatic = widget && ( widget.dataset.size === 'invisible' || widget.dataset.force === 'true' );
		if ( widget && ! automatic && ! responseField()?.value ) {
			widget.scrollIntoView?.( { block: 'center' } );
		}
		while ( widget && ! responseField()?.value ) {
			if ( ! root.isConnected || Date.now() >= expires || xhr.state() !== 'pending' ) {
				xhr.abort();
				return;
			}
			const id = window.hCaptchaGetWidgetId?.( widget );
			if ( automatic && id ) {
				const result = await window.hcaptcha.execute( id, { async: true } );
				response = result?.response;
				break;
			}
			await new Promise( ( resolve ) => window.setTimeout( resolve, 200 ) );
		}

		// The widget can be nested inside a form that owns the honeypot and timing token.
		const form = root.closest( 'form' ) || root;
		if ( window.hCaptchaFST?.runWhenReady && form.querySelector( '[name="hcap_fst_token"]' ) ) {
			if ( ! await window.hCaptchaFST.runWhenReady( form, () => {} ) ) {
				xhr.abort();
				return;
			}
		}
		if ( xhr.state() !== 'pending' || ! root.isConnected ) {
			xhr.abort();
			return;
		}

		const fields = helper.getHCaptchaData( root, nonce, form );
		const proof = response || responseField()?.value;
		if ( proof ) {
			fields[ 'h-captcha-response' ] = proof;
		}
		for ( const [ name, value ] of Object.entries( fields ) ) {
			data.set( name, value );
		}
		send( data );
		kept = ( await finished )?.success === true && keep;
	} catch {
		xhr.abort();
	} finally {
		if ( ! kept ) {
			window.hCaptchaReset?.( root );
		}
		window.hCaptchaFST?.getToken?.();
	}
}

/**
 * Render an invisible widget that looks like the widget of the form.
 *
 * @param {HTMLElement} widget Widget of the form.
 * @param {HTMLElement} box    Container of the new widget.
 * @return {string} Widget ID.
 */
function renderInvisible( widget, box ) {
	const { hooks } = window.wp;
	const hook = [ 'hcaptcha.renderParams', 'hcaptcha/upload' ];

	for ( const name of [ 'sitekey', 'theme', 'hl', 'orientation' ] ) {
		if ( widget.dataset[ name ] ) {
			box.dataset[ name ] = widget.dataset[ name ];
		}
	}

	box.dataset.size = 'invisible';
	box.hidden = true;
	document.body.append( box );

	// The common callback announces a response of a form. Integrations would submit the form with this one.
	hooks.addFilter( ...hook, ( params ) => ( { ...params, callback: undefined } ) );

	try {
		return window.hCaptcha.render( box );
	} finally {
		hooks.removeFilter( ...hook );
	}
}

/**
 * Ask the visitor to pass a challenge for one file.
 *
 * The widget of the form can be on another page of the form or under a modal window, and its response
 * belongs to the submission. So a file gets its own widget, which opens a challenge over the page.
 *
 * @param {HTMLElement} widget   Widget of the form.
 * @param {Object}      request  jQuery request.
 * @param {number}      deadline Time to stop waiting for the hCaptcha API.
 * @return {Promise<string>} Response. Rejects when the visitor closes the challenge, or it expires or fails.
 */
async function solve( widget, request, deadline ) {
	requestAPI();

	while ( ! window.hcaptcha?.render || ! window.hCaptcha?.render ) {
		if ( Date.now() >= deadline || request.state() !== 'pending' ) {
			return '';
		}
		await new Promise( ( resolve ) => window.setTimeout( resolve, 200 ) );
	}

	const box = document.createElement( 'div' );
	let id = null;
	let timer = null;

	try {
		id = renderInvisible( widget, box );

		const stopped = new Promise( ( resolve ) => {
			timer = window.setTimeout( resolve, CHALLENGE_TIMEOUT );
			request.always( () => resolve() );
		} );
		const result = await Promise.race( [ window.hcaptcha.execute( id, { async: true } ), stopped ] );

		return result?.response ?? '';
	} finally {
		window.clearTimeout( timer );
		if ( id !== null ) {
			window.hcaptcha.remove( id );
		}
		box.remove();
	}
}

/**
 * Wait for a valid timing token in the form.
 *
 * @param {HTMLElement} form Form that owns the timing token.
 */
async function prepareTimingToken( form ) {
	if ( form.querySelector( '[name="hcap_fst_token"]' ) ) {
		await window.hCaptchaFST?.runWhenReady?.( form, () => {} );
	}
}

/**
 * Ask for a response for one file. Challenges open one by one.
 *
 * @param {HTMLElement} root    The form that owns the file.
 * @param {Object}      request Pending jQuery request.
 * @return {Promise<string>} Response. It is empty when hCaptcha does not load. Rejects like `solve()`.
 */
export function requestResponse( root, request ) {
	const widget = root.querySelector( 'h-captcha, .h-captcha' );
	// The widget can be nested inside a form that owns the timing token.
	const form = root.closest( 'form' ) || root;
	const deadline = Date.now() + API_TIMEOUT;

	const ask = async () => {
		if ( ! root.isConnected || request.state() !== 'pending' ) {
			return '';
		}

		// A renewed timing token has the time of the challenge to become old enough.
		await prepareTimingToken( form );
		const response = await solve( widget, request, deadline );
		// The timing token is renewed once more if the API has loaded only now.
		await prepareTimingToken( form );

		return response;
	};

	challenges = challenges.then( ask, ask );

	return challenges;
}

/**
 * Send a file with a response of its own.
 *
 * A file goes to the server even without a response. The server then refuses it in the format
 * of the uploader, which shows the error and leaves its loading state.
 *
 * @param {HTMLElement}                        root     The form that owns the file.
 * @param {Object}                             request  Pending jQuery request.
 * @param {string}                             nonce    Nonce field name.
 * @param {FormData|URLSearchParams}           data     Request body.
 * @param {function(FormData|URLSearchParams)} send     Original transport.
 * @param {boolean}                            verified Whether the server has verified this file with its first chunk.
 */
export function queueUpload( root, request, nonce, data, send, verified = false ) {
	const widget = root.querySelector( 'h-captcha, .h-captcha' );
	// The widget can be nested inside a form that owns the honeypot and timing token.
	const form = root.closest( 'form' ) || root;
	const body = copyBody( data );

	const sendFile = ( response ) => {
		// The uploader has cancelled the file.
		if ( request.state() !== 'pending' ) {
			return;
		}

		// The body can already have the response of the form, which stays for the submission.
		const fields = { ...helper.getHCaptchaData( root, nonce, form ), 'h-captcha-response': response };
		for ( const [ name, value ] of Object.entries( fields ) ) {
			body.set( name, value );
		}
		send( body );
	};

	// An exempt form has no widget. The next chunks of a file need no challenge.
	if ( ! widget || verified ) {
		sendFile( '' );
		return;
	}

	// The server answers instead when there is no response.
	requestResponse( root, request ).catch( () => '' ).then( sendFile );
}

/**
 * Defer only this request's send operation. Keep native validation, transport and progress events.
 *
 * @param {Object}      options  jQuery AJAX options.
 * @param {Object}      request  jQuery request.
 * @param {HTMLElement} root     The form that owns the challenge.
 * @param {string}      nonce    Nonce field name.
 * @param {boolean}     verified Whether the server has verified this file with its first chunk.
 */
export function protectUpload( options, request, root, nonce, verified = false ) {
	if ( options.crossDomain || ! root?.querySelector( '[name="hcaptcha-widget-id"]' ) ) {
		return;
	}

	const create = options.xhr;
	options.xhr = function() {
		const xhr = create.call( this );
		const send = xhr.send.bind( xhr );
		xhr.send = ( data ) => {
			queueUpload( root, request, nonce, data, send, verified );
		};
		return xhr;
	};
}

/**
 * Copy the request body at the moment of sending, as the browser does.
 *
 * An uploader can put the next file into the same body while this request waits for its proof.
 *
 * @param {FormData|URLSearchParams} data Request body.
 * @return {FormData|URLSearchParams} Copy of the body.
 */
function copyBody( data ) {
	const copy = new data.constructor();

	for ( const [ name, value ] of data ) {
		copy.append( name, value );
	}

	return copy;
}

/**
 * Serialize requests sharing a widget so each action obtains a fresh proof.
 *
 * @param {HTMLElement}                        root    Widget container.
 * @param {Object}                             request Pending jQuery request.
 * @param {string}                             nonce   Nonce field name.
 * @param {FormData|URLSearchParams}           data    Request body.
 * @param {function(FormData|URLSearchParams)} send    Original transport.
 * @param {boolean}                            keep    Whether the server accepts the response once more after success.
 */
export function queueProof( root, request, nonce, data, send, keep = false ) {
	const body = copyBody( data );
	const previous = queues.get( root ) || Promise.resolve();
	queues.set( root, previous.then( () => sendProof( root, request, nonce, body, send, keep ) ) );
}
