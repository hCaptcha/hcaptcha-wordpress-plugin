// noinspection JSUnusedGlobalSymbols

( function() {
	if ( window.hCaptchaWCStripeExpress ) {
		return;
	}

	const settings = window.HCaptchaWCStripeExpressObject || {};
	const nonceName = settings.nonceName || 'hcaptcha_wc_checkout_nonce';
	const missingProofMessage = settings.missingProofMessage || 'Complete hCaptcha before express checkout.';
	const wrapperSelector = '.hcaptcha-wc-stripe-express-proof';
	const maxProofAge = 90 * 1000;
	const proofStates = new WeakMap();
	const controllerGates = new WeakMap();
	const controllers = new Set();
	const contexts = [ 'product', 'cart', 'minicart', 'express_checkout' ];
	let gateway;

	function getRoots( context ) {
		if ( 'express_checkout' === context ) {
			return [ ...document.querySelectorAll( 'form.checkout .hcaptcha-wc-checkout-proof' ) ];
		}

		return [ ...document.querySelectorAll( `${ wrapperSelector }[data-context="${ context }"]` ) ];
	}

	function getField( root, name ) {
		return root.querySelector( `[name="${ name }"]` );
	}

	// hCaptcha moves the honeypot and time token into the surrounding checkout form.
	function getForm( root ) {
		return root.closest( 'form.checkout' ) || root;
	}

	// A payment spends the time token, and wallet buttons in their iframes cannot renew it on a click.
	function renewTimeToken( root ) {
		if ( getField( getForm( root ), 'hcap_fst_token' ) ) {
			window.hCaptchaFST?.getToken?.();
		}
	}

	function getResponse( root ) {
		return getField( root, 'h-captcha-response' )?.value || '';
	}

	function hasChallenge( root ) {
		return !! root.querySelector( 'h-captcha.h-captcha' );
	}

	function isReady( root ) {
		if ( ! root?.isConnected || ! getField( root, 'hcaptcha-widget-id' )?.value ) {
			return false;
		}

		// The form may be explicitly exempted, but its signed identity is still required.
		if ( ! hasChallenge( root ) ) {
			return true;
		}

		const state = proofStates.get( root );
		const response = getResponse( root );

		return !! response &&
			! state?.spent &&
			state?.token === response &&
			Date.now() - state?.createdAt < maxProofAge;
	}

	function getReadyRoot( context ) {
		return getRoots( context ).find( isReady ) || null;
	}

	function getGatewayContext( element ) {
		if ( element.closest( 'form.checkout' ) ) {
			return 'express_checkout';
		}

		return element.closest( '.wc-proceed-to-checkout' ) ? 'cart' : 'product';
	}

	// Stripe hides the container when there are no wallets for the selected variation.
	function watchWalletVisibility( element, root ) {
		const updateVisibility = () => {
			root.hidden = element.style.display === 'none';
		};

		element.before( root );
		updateVisibility();

		if ( ! window.MutationObserver ) {
			return null;
		}

		const observer = new MutationObserver( updateVisibility );
		observer.observe( element, { attributeFilter: [ 'style' ] } );
		return observer;
	}

	// WooCommerce Stripe Gateway mounts wallet iframes without Payment Plugins' controllers.
	function syncGateway() {
		const element = document.getElementById( 'wc-stripe-express-checkout-element' );

		if ( gateway && ( gateway.element !== element || ! gateway.root.isConnected ) ) {
			gateway.observer?.disconnect();
			gateway = null;
		}

		if ( ! element ) {
			return;
		}

		if ( ! gateway ) {
			const context = getGatewayContext( element );
			const [ root ] = getRoots( context );

			if ( ! root ) {
				return;
			}

			// Shared widgets must remain visible for the other payment methods.
			const observer = root.hidden ? watchWalletVisibility( element, root ) : null;
			gateway = { element, context, root, observer };
		}

		const blocked = ! isReady( gateway.root );
		if ( element.hasAttribute( 'inert' ) !== blocked ) {
			element.toggleAttribute( 'inert', blocked );
			element.style.opacity = blocked ? '0.5' : '';
		}
	}

	function syncController( controller ) {
		const context = controller?.context?.getPage?.();

		if ( ! contexts.includes( context ) || 'expressCheckout' !== controller?.gateway?.elementType ) {
			return;
		}

		let gate = controllerGates.get( controller );

		if ( ! gate ) {
			gate = {
				nativeEnabled: controller.gateway._isDisabled !== true,
				enable: controller.enablePaymentElement.bind( controller ),
				disable: controller.disablePaymentElement.bind( controller ),
			};
			controllerGates.set( controller, gate );
			controller.enablePaymentElement = ( ...args ) => {
				gate.nativeEnabled = true;

				return getReadyRoot( context ) ? gate.enable( ...args ) : gate.disable();
			};
			controller.disablePaymentElement = ( ...args ) => {
				gate.nativeEnabled = false;

				return gate.disable( ...args );
			};
		}

		controllers.add( controller );

		if ( ! getReadyRoot( context ) ) {
			gate.disable();
		} else if ( gate.nativeEnabled ) {
			gate.enable();
		}
	}

	function syncControllers( context ) {
		syncGateway();
		for ( const controller of controllers ) {
			if ( context === controller.context?.getPage?.() ) {
				syncController( controller );
			}
		}
	}

	function syncAllControllers() {
		syncGateway();
		for ( const controller of controllers ) {
			syncController( controller );
		}
	}

	function forgetProof( root ) {
		const state = proofStates.get( root );

		if ( state ) {
			clearTimeout( state.timeout );
			proofStates.delete( root );
		}
	}

	function recordSolved( context, token ) {
		if ( ! token ) {
			return false;
		}

		let matched = false;

		for ( const root of getRoots( context ) ) {
			if ( ! hasChallenge( root ) || getResponse( root ) !== token ) {
				continue;
			}

			const previous = proofStates.get( root );

			if ( previous?.token === token ) {
				matched = matched || ! previous.spent;
				continue;
			}

			forgetProof( root );
			const state = { token, createdAt: Date.now(), spent: false };
			state.timeout = setTimeout( () => {
				if ( proofStates.get( root ) === state ) {
					proofStates.delete( root );
					syncControllers( context );
				}
			}, maxProofAge );
			proofStates.set( root, state );
			matched = true;

			// The time token must live at least as long as the proof.
			if ( window.hCaptchaFST && ! window.hCaptchaFST.isReady( getForm( root ), maxProofAge ) ) {
				renewTimeToken( root );
			}
		}

		if ( matched ) {
			syncControllers( context );
		}

		return matched;
	}

	function onSolved( context, token ) {
		if ( ! recordSolved( context, token ) ) {
			// hCaptcha can invoke the callback before updating its response field.
			setTimeout( () => recordSolved( context, token ), 0 );
		}
	}

	function onExpired( context ) {
		for ( const root of getRoots( context ) ) {
			forgetProof( root );
		}

		syncControllers( context );
	}

	function getProofFields( root ) {
		const form = getForm( root );
		const hpInput = form.querySelector( 'input[id^="hcap_hp_"]' );
		const names = [
			'h-captcha-response',
			'hcaptcha-widget-id',
			nonceName,
			hpInput?.name,
			'hcap_hp_sig',
			'hcap_fst_token',
		];
		const fields = {};

		for ( const name of names ) {
			if ( ! name ) {
				continue;
			}

			const scope = name === hpInput?.name || name === 'hcap_fst_token' ? form : root;
			const field = getField( scope, name );

			if ( field ) {
				fields[ name ] = field.value;
			}
		}

		return fields;
	}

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
			return url.searchParams.get( 'path' );
		}

		const restRoute = url.searchParams.get( 'rest_route' );

		if ( restRoute ) {
			return restRoute;
		}

		const path = url.pathname.replace( /\/+$/, '' );
		const index = path.indexOf( '/wp-json/' );

		return -1 === index ? '' : path.slice( index + '/wp-json'.length );
	}

	function resetProof( root, context ) {
		const widget = root.querySelector( 'h-captcha.h-captcha' );
		forgetProof( root );

		if ( widget && typeof window.hCaptchaReset === 'function' ) {
			window.hCaptchaReset( widget );
		}

		renewTimeToken( root );
		syncControllers( context );
	}

	function addProof( options, next ) {
		if ( 'POST' !== String( options?.method || '' ).toUpperCase() ) {
			return next( options );
		}

		const route = getRoute( options );
		const data = options.data;
		const isGateway = '/wc/store/v1/checkout' === route &&
			'stripe' === data?.payment_method && Array.isArray( data.payment_data ) &&
			data.payment_data.some( ( field ) => 'express_payment_type' === field?.key && field.value );

		if ( isGateway ) {
			syncGateway();
			if ( ! gateway ) {
				return next( options );
			}
		} else if ( '/wc-stripe/v1/cart/checkout' !== route ) {
			return next( options );
		}

		const context = isGateway ? gateway.context : data?.context;

		if ( ! data || Array.isArray( data ) || 'object' !== typeof data || ! contexts.includes( context ) ) {
			return Promise.reject( new Error( missingProofMessage ) );
		}

		const root = isGateway ? gateway.root : getReadyRoot( context );

		if ( ! isReady( root ) ) {
			return Promise.reject( new Error( missingProofMessage ) );
		}

		const fields = getProofFields( root );
		const state = proofStates.get( root );

		if ( state ) {
			state.spent = true;
			clearTimeout( state.timeout );
			syncControllers( context );
		}

		let result;

		try {
			result = next( { ...options, data: { ...data, ...fields } } );
		} catch ( error ) {
			resetProof( root, context );
			throw error;
		}

		return Promise.resolve( result ).then(
			( response ) => {
				resetProof( root, context );
				return response;
			},
			( error ) => {
				resetProof( root, context );
				throw error;
			},
		);
	}

	// noinspection UnnecessaryLocalVariableJS
	const app = {
		onProductSolved: ( token ) => onSolved( 'product', token ),
		onCartSolved: ( token ) => onSolved( 'cart', token ),
		onMinicartSolved: ( token ) => onSolved( 'minicart', token ),
		onProductExpired: () => onExpired( 'product' ),
		onCartExpired: () => onExpired( 'cart' ),
		onMinicartExpired: () => onExpired( 'minicart' ),
	};

	window.hCaptchaWCStripeExpress = app;
	syncGateway();
	wp.hooks.addFilter( 'hcaptcha.formSelector', 'hcaptcha-wc-stripe-express', ( selector ) => `${ selector }, ${ wrapperSelector }` );
	wp.apiFetch.use( addProof );
	window.wcStripe?.actions?.addAction( 'payment_element_ready', syncController );
	window.wcStripe?.actions?.addAction( 'express_element_ready', ( availableMethods, paymentGateway ) => {
		syncController( paymentGateway?.controller );
	} );
	if ( window.MutationObserver && document.body ) {
		new MutationObserver( syncAllControllers ).observe( document.body, { childList: true, subtree: true } );
	}
	document.addEventListener( 'hCaptchaSubmitted', ( event ) => {
		onSolved( 'express_checkout', event.detail?.token );
	} );
}() );
