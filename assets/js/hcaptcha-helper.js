/* global jQuery */

// noinspection JSUnresolvedReference

/**
 * Normalize a possibly jQuery-wrapped node to a plain DOM Element.
 *
 * @private
 *
 * @param {Element|Document|jQuery|Array<Element>|null} nodeOrJQ
 *
 * @return {Element|Document} Returns a DOM Element (or document) representing the root for queries.
 */
function asElement( nodeOrJQ ) {
	if ( ! nodeOrJQ ) {
		return document;
	}

	// jQuery wrapper detection
	if ( nodeOrJQ.jquery || Array.isArray( nodeOrJQ ) ) {
		return nodeOrJQ[ 0 ] || document;
	}

	return nodeOrJQ;
}

/**
 * Safe value extractor for typical form controls.
 *
 * @private
 *
 * @param {Element|null} el
 *
 * @return {string} Returns the string value of the element (empty string if absent).
 */
function getElementValue( el ) {
	if ( ! el ) {
		return '';
	}

	// Prefer value property when available (input, select, textarea)
	if ( 'value' in el ) {
		return String( el.value ?? '' );
	}

	return String( el.getAttribute( 'value' ) ?? '' );
}

export class helper {
	constructor() {
		this.params = null;
	}

	/**
	 * Check if the action matches.
	 *
	 * @param {Object} options     The AJAX options object.
	 * @param {string} actionName  The name of the action to match against.
	 * @param {string} actionValue The value of the action to match against.
	 *
	 * @return {boolean} Returns true if the action matches, false otherwise.
	 */
	static checkAction( options, actionName, actionValue ) {
		return this.getAction( options, actionName ) === actionValue;
	}

	/**
	 * Get action value from AJAX options.
	 *
	 * @param {Object} options    The AJAX options object.
	 * @param {string} actionName The name of the action to match against.
	 *
	 * @return {string} Returns action value.
	 */
	static getAction( options, actionName ) {
		const data = options.data ?? '';

		if ( data instanceof FormData ) {
			return data.get( actionName ) ?? '';
		}

		if ( typeof data === 'object' ) {
			return data.action ?? '';
		}

		if ( typeof data !== 'string' ) {
			return '';
		}

		// Parse existing query string to know which params are already present.
		const queryString = data.startsWith( '?' ) ? data.slice( 1 ) : data;

		try {
			this.params = new URLSearchParams( queryString );
		} catch {
			this.params = new URLSearchParams();
		}

		return this.params.get( actionName ) ?? '';
	}

	/**
	 * Adds hCaptcha data to AJAX options if the action matches.
	 *
	 * @param {Object}             options      The AJAX options object.
	 * @param {string}             options.data Query string of AJAX data.
	 * @param {string}             action       The AJAX action to match against.
	 * @param {string}             nonceName    The name of the nonce field to retrieve.
	 * @param {HTMLElement|jQuery} $node        DOM node or jQuery-wrapped node to search for hCaptcha fields.
	 *
	 * @return {void}
	 */
	static addHCaptchaData( options, action, nonceName, $node ) {
		if ( ! helper.checkAction( options, 'action', action ) ) {
			return;
		}

		const hCaptchaData = helper.getHCaptchaData( $node, nonceName );
		let append = '';

		// Append only missing keys.
		for ( const [ name, val ] of Object.entries( hCaptchaData ) ) {
			if ( this.params.has( name ) ) {
				continue;
			}

			append += `&${ encodeURIComponent( name ) }=${ encodeURIComponent( val ) }`;
		}

		options.data += append;
	}

	/**
	 * Get hCaptcha data from a node.
	 *
	 * @param {HTMLElement|jQuery} $node     Node or jQuery-wrapped node.
	 * @param {string}             nonceName Nonce field name to read.
	 * @param {HTMLElement}        [form]    Form containing the honeypot and timing token.
	 *
	 * @return {Object} Returns a flat map of field names to values (plain object).
	 */
	static getHCaptchaData( $node, nonceName, form ) {
		const root = asElement( $node );
		const shared = form || root;
		const hpInput = shared.querySelector?.( 'input[id^="hcap_hp_"]' );
		const hpName = hpInput?.getAttribute( 'name' ) ?? '';
		const sharedNames = [ hpName, 'hcap_hp_sig', 'hcap_fst_token' ];
		const names = [ 'h-captcha-response', 'hcaptcha-widget-id', nonceName, ...sharedNames ];
		const hCaptchaData = {};

		for ( const name of names ) {
			if ( ! name ) {
				continue;
			}

			const scope = sharedNames.includes( name ) ? shared : root;
			const el = scope.querySelector?.( `[name="${ name }"]` );

			hCaptchaData[ name ] = getElementValue( el );
		}

		return hCaptchaData;
	}

	/**
	 * Installs a composable wrapper around window.fetch and dispatches custom events.
	 * - Does not alter request/response behavior.
	 * - Returns the original Promise from fetch.
	 * - Safe to call multiple times (idempotent).
	 */
	static installFetchEvents() {
		if ( typeof window === 'undefined' || typeof window.fetch !== 'function' ) {
			return;
		}

		// Prevent double wrapping.
		if ( window.__hcapFetchWrapped ) {
			return;
		}

		( function( prevFetch ) {
			window.fetch = function( ...args ) {
				// Fire "before" event prior to the actual call.
				try {
					window.dispatchEvent(
						new CustomEvent( 'hCaptchaFetch:before', { detail: { args } } ),
					);
				} catch {
					// Never break the chain because of event listener errors.
				}

				const p = prevFetch( ...args );

				// Side-subscribe without altering the returned Promise.
				p.then( ( response ) => {
					try {
						// Only listeners that need to read a matching response should clone its stream.
						window.dispatchEvent(
							new CustomEvent( 'hCaptchaFetch:success', {
								detail: { args, response },
							} ),
						);
					} catch {
					}
				} ).catch( ( error ) => {
					try {
						window.dispatchEvent(
							new CustomEvent( 'hCaptchaFetch:error', { detail: { args, error } } ),
						);
					} catch {
					}
				} ).finally( () => {
					try {
						window.dispatchEvent(
							new CustomEvent( 'hCaptchaFetch:complete', { detail: { args } } ),
						);
					} catch {
					}
				} );

				return p;
			};
		}( window.fetch ) );

		// Mark as wrapped (non-enumerable if possible).
		try {
			Object.defineProperty( window, '__hcapFetchWrapped', {
				value: true,
				configurable: true,
			} );
		} catch {
			// Fallback if defineProperty is restricted.
			window.__hcapFetchWrapped = true;
		}
	}
}
