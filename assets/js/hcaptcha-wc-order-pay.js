/**
 * Pass the Pay for Order or Add Payment Method challenge to gateway REST requests.
 *
 * Payment Plugins for Stripe sends the solved token to its REST route, which spends it.
 * After a declined card, the visitor needs a new token for the next attempt. A successful
 * payment keeps the token, because the form is then submitted natively with it.
 *
 * Express payments of WooPayments and WooCommerce Stripe pay the order through the
 * Store API without the form fields. The widget fields are added to that request, and
 * the widget is reset when the payment fails.
 *
 * The same is done for the requests of WooPayments and WooCommerce Stripe that confirm
 * a new card of the account before its form is submitted.
 */
( function() {
	const stripeRoute = '/wc-stripe/v1/order/pay';
	const storeApiRoute = /^\/wc\/store(?:\/v1)?\/checkout\/\d+\/?$/i;
	const setup = window.HCaptchaWCSetupObject;
	const settings = setup || window.HCaptchaWCOrderPayObject || {};
	const formId = setup?.formId || 'order_review';
	const nonceName = settings.nonceName || 'hcaptcha_wc_order_pay_nonce';
	let pendingPayment;

	// An async express challenge must not also resume a previous native submit.
	wp.hooks.addFilter( 'hcaptcha.renderParams', 'hcaptcha/wc-order-pay', ( params, widget ) => {
		if ( ! widget.closest( `#${ formId }` ) ) {
			return params;
		}

		return {
			...params,
			callback( ...args ) {
				if ( widget !== pendingPayment?.widget ) {
					params.callback?.( ...args );
				}
			},
		};
	} );

	/**
	 * Get the REST route of an apiFetch request on this site.
	 *
	 * @param {Object} options apiFetch options.
	 *
	 * @return {string} Route without the query string, or an empty string.
	 */
	function getRoute( options ) {
		if ( typeof options.url !== 'string' ) {
			return typeof options.path === 'string' ? options.path.split( '?' )[ 0 ] : '';
		}

		let url;

		try {
			url = new URL( options.url, window.location.href );
		} catch {
			return '';
		}

		if ( url.origin !== window.location.origin ) {
			return '';
		}

		if ( 'wc_stripe_frontend_request' === url.searchParams.get( 'wc-ajax' ) ) {
			return ( url.searchParams.get( 'path' ) || '' ).split( '?' )[ 0 ];
		}

		const restRoute = url.searchParams.get( 'rest_route' );

		if ( restRoute ) {
			return restRoute;
		}

		const path = url.pathname.replace( /\/+$/, '' );
		const index = path.indexOf( '/wp-json/' );

		return -1 === index ? '' : path.slice( index + '/wp-json'.length );
	}

	/**
	 * Get the order payment or payment method form.
	 *
	 * @return {HTMLElement|null} Form.
	 */
	function getForm() {
		return document.getElementById( formId );
	}

	/**
	 * Read the widget fields of the order payment form.
	 *
	 * @return {Object} Field values by name.
	 */
	function getProofFields() {
		const form = getForm();
		const fields = {};

		if ( ! form ) {
			return fields;
		}

		const hpInput = form.querySelector( 'input[id^="hcap_hp_"]' );
		const names = [
			'h-captcha-response',
			'hcaptcha-widget-id',
			nonceName,
			hpInput?.name,
			'hcap_hp_sig',
			'hcap_fst_token',
		];

		for ( const name of names ) {
			const field = name ? form.querySelector( `[name="${ name }"]` ) : null;

			if ( field ) {
				fields[ name ] = field.value;
			}
		}

		return fields;
	}

	/**
	 * Express buttons outside the form may not trigger deferred API loading.
	 *
	 * @param {HTMLElement} widget Order payment widget.
	 * @return {Promise<string>} Rendered widget ID.
	 */
	function waitForWidget( widget ) {
		return new Promise( ( resolve, reject ) => {
			const timeout = setTimeout( () => {
				document.removeEventListener( 'hCaptchaAfterBindEvents', onBind );
				reject( new Error( settings.retry ) );
			}, 10000 );

			function onBind() {
				const id = window.hCaptchaGetWidgetId?.( widget );

				if ( id ) {
					clearTimeout( timeout );
					document.removeEventListener( 'hCaptchaAfterBindEvents', onBind );
					resolve( id );
				}
			}

			document.addEventListener( 'hCaptchaAfterBindEvents', onBind );
			const interaction = window.HCaptchaMainObject?.formInteractionEvent;

			if ( interaction ) {
				document.dispatchEvent( new CustomEvent( interaction ) );
			}
		} );
	}

	/**
	 * Finish the challenge and collect the current form fields before sending the payment.
	 *
	 * @param {Object}                    options Store API request.
	 * @param {function(Object): Promise} next    Next apiFetch middleware.
	 * @param {HTMLFormElement}           form    Payment form.
	 * @param {HTMLElement|null}          widget  Challenge, if required.
	 * @return {Promise} Payment result.
	 */
	async function payOrder( options, next, form, widget ) {
		const automatic = widget && ( widget.dataset.size === 'invisible' || widget.dataset.force === 'true' );
		let response;

		if ( automatic && ! form.querySelector( '[name="h-captcha-response"]' )?.value ) {
			const id = window.hCaptchaGetWidgetId?.( widget ) || await waitForWidget( widget );
			const result = await window.hcaptcha.execute( id, { async: true } );
			response = result?.response || widget.querySelector( '[name="h-captcha-response"]' )?.value;
		}

		if ( window.hCaptchaFST?.runWhenReady && form.querySelector( '[name="hcap_fst_token"]' ) ) {
			const ready = await window.hCaptchaFST.runWhenReady( form, () => {} );

			if ( ! ready ) {
				throw new Error( settings.retry );
			}
		}

		if ( form !== getForm() || ( widget && ! form.contains( widget ) ) ) {
			throw new Error( settings.retry );
		}

		const fields = getProofFields();

		if ( response ) {
			fields[ 'h-captcha-response' ] = response;
		}

		if ( widget && ! fields[ 'h-captcha-response' ] ) {
			throw new Error( settings.retry );
		}

		return next( { ...options, data: { ...options.data, ...fields } } );
	}

	/**
	 * Reset the widget of the order payment form.
	 */
	function resetWidget() {
		const widget = getForm()?.querySelector( 'h-captcha.h-captcha' );

		if ( widget && typeof window.hCaptchaReset === 'function' ) {
			window.hCaptchaReset( widget );
		}

		window.hCaptchaFST?.getToken?.();
	}

	/**
	 * Reset the widget when a payment request fails.
	 *
	 * @param {Promise|Object} result Request result.
	 *
	 * @return {Promise} Request result.
	 */
	function resetOnFailure( result ) {
		return Promise.resolve( result ).catch( ( error ) => {
			resetWidget();

			throw error;
		} );
	}

	// Official Stripe uses jQuery for authenticated setup confirmation.
	if ( setup && window.jQuery ) {
		window.jQuery.ajaxPrefilter( ( options, original, request ) => {
			const form = getForm();
			if ( ! form || options.crossDomain || String( options.type ).toUpperCase() !== 'POST' || typeof options.data !== 'string' ) {
				return;
			}

			const url = new URL( options.url, document.baseURI );
			const data = new URLSearchParams( options.data );
			const confirm = data.get( 'action' ) === 'wc_stripe_create_and_confirm_setup_intent';
			const legacy = url.searchParams.get( 'wc-ajax' ) === 'wc_stripe_create_setup_intent';
			if ( url.origin !== window.location.origin || ( ! confirm && ! legacy ) ) {
				return;
			}

			const create = options.xhr;
			options.xhr = function() {
				const xhr = create.call( this );
				const send = xhr.send.bind( xhr );
				xhr.send = ( body ) => {
					if ( pendingPayment ) {
						request.abort();
						return;
					}

					const widget = form.querySelector( 'h-captcha.h-captcha' );
					pendingPayment = { form, widget };
					request.always( ( result ) => {
						pendingPayment = null;
						if ( result?.success === false || result?.status === 'error' ) {
							resetWidget();
						}
					} );
					request.fail( resetWidget );
					payOrder( {}, ( { data: fields } ) => {
						if ( request.state() !== 'pending' ) {
							return;
						}
						const params = new URLSearchParams( body );
						for ( const [ name, value ] of Object.entries( fields ) ) {
							params.set( name, value );
						}
						params.set( 'payment_method', form.querySelector( '[name="payment_method"]:checked' )?.value || 'stripe' );
						send( params.toString() );
					}, form, widget ).catch( () => request.abort() );
				};
				return xhr;
			};
		} );
	}

	/**
	 * Get the body of the WooPayments request that confirms a new card.
	 *
	 * @param {string|URL|Request} resource Requested resource.
	 * @param {Object}             options  Request options.
	 *
	 * @return {FormData|null} Request body.
	 */
	function getCardBody( resource, options ) {
		const body = options?.body;

		if ( ! ( body instanceof FormData ) || 'create_setup_intent' !== body.get( 'action' ) ) {
			return null;
		}

		return new URL( resource?.url ?? resource, document.baseURI ).origin === window.location.origin ? body : null;
	}

	// WooPayments confirms the card before it submits the form.
	if ( setup && window.fetch ) {
		const previousFetch = window.fetch;

		window.fetch = function( ...args ) {
			const form = getForm();
			const body = getCardBody( ...args );

			if ( ! form || ! body ) {
				return previousFetch.apply( this, args );
			}

			if ( pendingPayment ) {
				return Promise.reject( new Error( settings.retry ) );
			}

			const widget = form.querySelector( 'h-captcha.h-captcha' );
			const confirmCard = ( { data } ) => {
				for ( const [ name, value ] of Object.entries( data ) ) {
					body.set( name, value );
				}

				return previousFetch.apply( this, args );
			};

			pendingPayment = { form, widget };

			return resetOnFailure( payOrder( {}, confirmCard, form, widget ) ).then( async ( response ) => {
				const result = await response.clone().json().catch( () => null );

				if ( ! result?.success ) {
					resetWidget();
				}

				return response;
			} ).finally( () => {
				pendingPayment = null;
			} );
		};
	}

	wp.apiFetch.use( ( options, next ) => {
		if ( 'POST' !== String( options?.method || '' ).toUpperCase() ) {
			return next( options );
		}

		const route = getRoute( options );

		if ( stripeRoute === route ) {
			return resetOnFailure( next( options ) );
		}

		const isSetup = route === '/wc-stripe/v1/setup-intent' && options.data?.context === ( setup ? 'add_payment_method' : 'order_pay' );
		if ( ! isSetup && ( setup || ! storeApiRoute.test( route ) ) ) {
			return next( options );
		}

		const data = options.data;
		const form = getForm();

		if ( ! form || ! data || Array.isArray( data ) || 'object' !== typeof data ) {
			return next( options );
		}

		if ( pendingPayment ) {
			return pendingPayment.route === route && pendingPayment.form === form && pendingPayment.data === data
				? pendingPayment.promise
				: Promise.reject( new Error( settings.retry ) );
		}

		// The token is spent by this request, so a new one is needed after a failure.
		const widget = form.querySelector( 'h-captcha.h-captcha' );
		pendingPayment = { route, form, widget, data };
		pendingPayment.promise = resetOnFailure( payOrder( options, next, form, widget ) ).finally( () => {
			pendingPayment = null;
		} );

		return pendingPayment.promise;
	} );
}() );
