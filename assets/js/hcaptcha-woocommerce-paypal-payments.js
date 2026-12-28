/* global hcaptcha */

import { helper } from './hcaptcha-helper.js';

const app = {
	observer: null,
	blockCaptcha: null,
	widgetBuilderTimer: null,
	widgetBuilderAttempts: 0,
	payPalSdkTimer: null,
	payPalSdkAttempts: 0,
	checkoutCaptchaData: null,

	// Response that saved a payment method. The server accepts it once more, with the checkout form.
	savedResponse: '',
	payPalNamespaces: [
		'paypal',
		'ppcpBlocksPaypalExpressButtons',
		'ppcp-blocks-editor-paypal-buttons',
	],

	init() {
		window.hCaptchaWooCommercePayPalPayments = app;

		wp.hooks.addFilter(
			'hcaptcha.formSelector',
			'hcaptcha',
			( formSelector ) => {
				return app.getFormSelector( formSelector );
			},
		);

		app.installPayPalButtonsWrapper();
		app.installPayPalSdkWrapper();
		app.listenForPayPalSdk();
		app.installFetchWrapper();
		document.addEventListener( 'hCaptchaSubmitted', app.storeCheckoutCaptchaData );

		if ( app.hasPayPalCaptcha() ) {
			app.moveBlockCaptcha();
			app.observeBlockCaptcha();
		}
	},

	getFormSelector( formSelector ) {
		return formSelector + ', .hcaptcha-woocommerce-paypal-payments, .widget_shopping_cart';
	},

	installPayPalButtonsWrapper() {
		// noinspection JSUnresolvedReference
		const paypalWidgetBuilder = window.widgetBuilder;

		if ( ! paypalWidgetBuilder ) {
			app.schedulePayPalButtonsWrapper();

			return;
		}

		if ( paypalWidgetBuilder.__hCaptchaWooCommercePayPalPaymentsWrapped ) {
			return;
		}

		const previousRegisterButtons = paypalWidgetBuilder.registerButtons.bind( paypalWidgetBuilder );

		paypalWidgetBuilder.registerButtons = ( wrapper, options ) => {
			return previousRegisterButtons(
				wrapper,
				app.wrapPayPalButtonOptions( wrapper, options ),
			);
		};

		if ( paypalWidgetBuilder.buttons instanceof Map ) {
			for ( const entry of paypalWidgetBuilder.buttons.values() ) {
				entry.options = app.wrapPayPalButtonOptions(
					entry.wrapper,
					entry.options,
				);
			}
		}

		paypalWidgetBuilder.__hCaptchaWooCommercePayPalPaymentsWrapped = true;
	},

	schedulePayPalButtonsWrapper() {
		if ( app.widgetBuilderTimer || app.widgetBuilderAttempts > 40 ) {
			return;
		}

		app.widgetBuilderAttempts += 1;
		app.widgetBuilderTimer = setTimeout( () => {
			app.widgetBuilderTimer = null;
			app.installPayPalButtonsWrapper();
		}, 50 );
	},

	installPayPalSdkWrapper() {
		let wrapped = false;

		for ( const namespace of app.payPalNamespaces ) {
			wrapped = app.wrapPayPalNamespace( namespace ) || wrapped;
		}

		if ( ! wrapped ) {
			app.schedulePayPalSdkWrapper();
		}
	},

	wrapPayPalNamespace( namespace ) {
		const paypal = window[ namespace ];

		if ( ! paypal ) {
			return false;
		}

		app.watchPayPalButtons( paypal );

		return true;
	},

	listenForPayPalSdk() {
		if ( ! window.jQuery ) {
			return;
		}

		window.jQuery( document ).on( 'ppcp-paypal-loaded', ( ...args ) => {
			app.wrapLoadedPayPalNamespace( args[ 1 ] );
		} );
	},

	wrapLoadedPayPalNamespace( paypal ) {
		if ( ! paypal ) {
			return;
		}

		app.watchPayPalButtons( paypal );
	},

	watchPayPalButtons( paypal ) {
		const marker = '__hCaptchaWooCommercePayPalPaymentsButtonsWatched';
		let buttons = paypal.Buttons;

		if ( paypal[ marker ] ) {
			return;
		}

		try {
			Object.defineProperty( paypal, 'Buttons', {
				configurable: true,
				get() {
					return buttons;
				},
				set( nextButtons ) {
					buttons = app.wrapPayPalButtons( paypal, nextButtons );
				},
			} );
		} catch {
			paypal.Buttons = app.wrapPayPalButtons( paypal, buttons );
			paypal[ marker ] = true;

			return;
		}

		buttons = app.wrapPayPalButtons( paypal, buttons );
		paypal[ marker ] = true;
	},

	wrapPayPalButtons( paypal, buttons ) {
		if ( ! buttons || buttons.__hCaptchaWooCommercePayPalPaymentsWrapped ) {
			return buttons;
		}

		const previousButtons = buttons.bind( paypal );

		const wrappedButtons = ( options ) => {
			return previousButtons( app.wrapPayPalButtonOptions( '', options ) );
		};

		Object.assign( wrappedButtons, buttons );

		wrappedButtons.__hCaptchaWooCommercePayPalPaymentsWrapped = true;

		return wrappedButtons;
	},

	schedulePayPalSdkWrapper() {
		if ( app.payPalSdkTimer || app.payPalSdkAttempts > 40 ) {
			return;
		}

		app.payPalSdkAttempts += 1;
		app.payPalSdkTimer = setTimeout( () => {
			app.payPalSdkTimer = null;
			app.installPayPalSdkWrapper();
		}, 50 );
	},

	wrapPayPalButtonOptions( wrapper, options ) {
		if ( ! options || options.__hCaptchaWooCommercePayPalPaymentsWrapped ) {
			return options;
		}

		const onClick = options.onClick;

		return {
			...options,
			__hCaptchaWooCommercePayPalPaymentsWrapped: true,
			async onClick( data, actions ) {
				try {
					await app.executeCaptchaBeforePayPal( wrapper );
				} catch ( error ) {
					if ( actions?.reject ) {
						return actions.reject();
					}

					throw error;
				}

				const result = typeof onClick === 'function'
					? await onClick.call( this, data, actions )
					: undefined;

				return result === undefined && actions?.resolve ? actions.resolve() : result;
			},
		};
	},

	installFetchWrapper() {
		if ( window.__hCaptchaWooCommercePayPalPaymentsFetchWrapped ) {
			return;
		}

		const previousFetch = window.fetch;

		window.fetch = async ( resource, config = {} ) => {
			const url = app.getUrl( resource );

			if ( url.includes( 'wc-ajax=ppc-create-setup-token' ) ) {
				return app.savePaymentMethod( previousFetch, resource, config );
			}

			if ( ! url.includes( 'wc-ajax=ppc-create-order' ) ) {
				return previousFetch( resource, config );
			}

			let requestConfig = app.prepareCreateOrderConfig( config );
			const requestBody = app.getJsonBody( requestConfig.body );

			if (
				app.usesCheckoutCaptcha( requestBody.context ) &&
				! requestBody[ 'h-captcha-response' ]
			) {
				await app.executeCheckoutCaptcha();

				requestConfig = app.prepareCreateOrderConfig( config );
			} else if ( ! requestBody[ 'h-captcha-response' ] ) {
				await app.executePayPalCaptcha( '' );

				requestConfig = app.prepareCreateOrderConfig( config );
			}

			return previousFetch( resource, requestConfig ).finally( app.resetCaptcha );
		};

		window.__hCaptchaWooCommercePayPalPaymentsFetchWrapped = true;
	},

	resetCaptcha() {
		app.checkoutCaptchaData = null;
		window.hCaptchaBindEvents?.();

		if ( app.hasPayPalCaptcha() ) {
			app.moveBlockCaptcha();
		}
	},

	/**
	 * Send the request that starts saving of a payment method with the fields of the widget.
	 *
	 * @param {function(string|Request, Object): Promise<Response>} previousFetch Original fetch function.
	 * @param {string|Request}                                      resource      Requested resource.
	 * @param {Object}                                              config        Request options.
	 *
	 * @return {Promise<Response>} Response.
	 */
	async savePaymentMethod( previousFetch, resource, config ) {
		const { root, nonceName, isCheckout } = app.getSavingCaptcha();

		await ( isCheckout ? app.executeCheckoutCaptcha() : app.executeCaptcha( root ) );

		if ( root?.querySelector( '[name="hcap_fst_token"]' ) ) {
			await window.hCaptchaFST?.runWhenReady?.( root, () => {} );
		}

		const fields = isCheckout ? app.getCheckoutCaptchaData() : helper.getHCaptchaData( root, nonceName );
		const body = JSON.stringify( { ...app.getJsonBody( config.body ), ...fields } );
		let saved = false;

		try {
			const response = await previousFetch( resource, { ...config, body } );
			const result = await response.clone().json().catch( () => null );

			saved = result?.success === true;

			return response;
		} finally {
			if ( isCheckout && saved ) {
				// PayPal submits the checkout with the same response after the approval.
				app.checkoutCaptchaData = null;
				app.savedResponse = fields[ 'h-captcha-response' ];
				window.hCaptchaFST?.getToken?.();
			} else {
				app.resetCaptcha();
			}
		}
	},

	/**
	 * Get the widget of the form in which PayPal saves a payment method.
	 *
	 * @return {{root: Element|null, nonceName: string, isCheckout: boolean}} Element with the widget, and its nonce field.
	 */
	getSavingCaptcha() {
		const accountCaptcha = app.getAccountCaptcha();

		if ( accountCaptcha ) {
			return { ...accountCaptcha, isCheckout: false };
		}

		const checkoutRoot = app.getCheckoutCaptchaRoot();

		if ( app.hasCheckoutCaptcha( checkoutRoot ) ) {
			return {
				root: checkoutRoot,
				nonceName: 'hcaptcha_wc_checkout_nonce',
				isCheckout: true,
			};
		}

		return {
			root: app.getClosestPayPalCaptchaRoot( '' ),
			nonceName: 'hcaptcha_woocommerce_paypal_payments_nonce',
			isCheckout: false,
		};
	},

	/**
	 * Get the widget of the form that adds a payment method to the account or changes the card of a subscription.
	 *
	 * @return {{root: Element, nonceName: string}|null} Element with the widget, and its nonce field.
	 */
	getAccountCaptcha() {
		const form = document.querySelector( 'form#add_payment_method, form#order_review' );
		const paypalRoot = form?.querySelector( '.hcaptcha-woocommerce-paypal-payments' );

		if ( paypalRoot ) {
			return {
				root: paypalRoot,
				nonceName: 'hcaptcha_woocommerce_paypal_payments_nonce',
			};
		}

		// A form excluded from the protection has only the ID of the widget.
		if ( form?.id === 'add_payment_method' && form.querySelector( '[name="hcaptcha-widget-id"]' ) ) {
			return {
				root: form,
				nonceName: 'hcaptcha_wc_add_payment_method_nonce',
			};
		}

		return null;
	},

	storeCheckoutCaptchaData() {
		const data = helper.getHCaptchaData(
			app.getCheckoutCaptchaRoot(),
			'hcaptcha_wc_checkout_nonce',
		);

		if ( data[ 'h-captcha-response' ] ) {
			app.checkoutCaptchaData = data;
		}
	},

	getUrl( resource ) {
		return typeof resource === 'string' ? resource : resource?.url ?? '';
	},

	prepareCreateOrderConfig( config ) {
		const requestConfig = { ...config };
		const body = app.getJsonBody( requestConfig.body );

		if ( app.usesCheckoutCaptcha( body.context ) ) {
			Object.assign( body, app.getCheckoutCaptchaData() );
		} else {
			Object.assign(
				body,
				app.getCaptchaData( 'hcaptcha_woocommerce_paypal_payments_nonce' ),
			);
		}

		requestConfig.body = JSON.stringify( body );

		return requestConfig;
	},

	getJsonBody( rawBody ) {
		try {
			return JSON.parse( rawBody );
			// eslint-disable-next-line no-unused-vars
		} catch ( e ) {
			return {};
		}
	},

	isCheckoutContext( context ) {
		return [ 'checkout', 'checkout-block' ].includes( context );
	},

	usesCheckoutCaptcha( context ) {
		const checkoutRoot = app.getCheckoutCaptchaRoot();

		return app.isCheckoutContext( context ) && app.hasCheckoutCaptcha( checkoutRoot );
	},

	async executeCaptchaBeforePayPal( wrapper ) {
		const accountCaptcha = app.getAccountCaptcha();

		if ( accountCaptcha ) {
			await app.executeCaptcha( accountCaptcha.root );

			return;
		}

		if ( wrapper && ! app.isCheckoutButtonWrapper( wrapper ) ) {
			await app.executePayPalCaptcha( wrapper );

			return;
		}

		const checkoutRoot = app.getCheckoutCaptchaRoot();

		if ( app.hasCheckoutCaptcha( checkoutRoot ) ) {
			await app.executeCheckoutCaptcha();

			return;
		}

		await app.executePayPalCaptcha( wrapper );
	},

	async executeCheckoutCaptcha() {
		if ( app.isUnused( app.getCheckoutCaptchaData()[ 'h-captcha-response' ] ) ) {
			return;
		}

		const checkoutRoot = app.getCheckoutCaptchaRoot();

		await app.executeCaptcha( checkoutRoot );
	},

	async executePayPalCaptcha( wrapper ) {
		const paypalRoot = app.getClosestPayPalCaptchaRoot( wrapper );

		await app.executeCaptcha( paypalRoot );
	},

	async executeCaptcha( root ) {
		const captcha = root?.querySelector( '.h-captcha' );
		const response = root?.querySelector( '[name="h-captcha-response"]' )?.value;

		if ( ! captcha || app.isUnused( response ) ) {
			return;
		}

		const widgetId = window.hCaptcha?.getWidgetId( captcha );

		if ( ! widgetId || typeof hcaptcha === 'undefined' ) {
			return;
		}

		if ( response ) {
			hcaptcha.reset( widgetId );
		}

		// The SDK settles this widget's own promise on solve, error or challenge close.
		await hcaptcha.execute( widgetId, { async: true } );
	},

	/**
	 * Whether the response can confirm a new request of PayPal.
	 *
	 * @param {string|undefined} response Response of the widget.
	 *
	 * @return {boolean} False when there is no response, or it has already saved a payment method.
	 */
	isUnused( response ) {
		return !! response && response !== app.savedResponse;
	},

	isCheckoutButtonWrapper( wrapper ) {
		const checkoutRoot = app.getCheckoutCaptchaRoot();
		const wrapperElement = app.getWrapperElement( wrapper );

		return !! (
			checkoutRoot &&
			wrapperElement &&
			checkoutRoot.contains( wrapperElement )
		);
	},

	getWrapperElement( wrapper ) {
		const wrapperSelector = Array.isArray( wrapper ) ? wrapper[ 0 ] : wrapper;

		if ( typeof wrapperSelector === 'string' ) {
			if ( ! wrapperSelector ) {
				return null;
			}

			return document.querySelector( wrapperSelector );
		}

		return wrapperSelector instanceof Element ? wrapperSelector : null;
	},

	getClosestPayPalCaptchaRoot( wrapper ) {
		const wrapperElement = app.getWrapperElement( wrapper );
		const captchaSelector = '.hcaptcha-woocommerce-paypal-payments';
		const wrapperCaptcha = wrapperElement
			?.closest( '.ppc-button-wrapper, .wc-block-components-express-payment' )
			?.querySelector( captchaSelector );

		return wrapperCaptcha || document.querySelector( captchaSelector );
	},

	getCheckoutCaptchaData() {
		const data = helper.getHCaptchaData(
			app.getCheckoutCaptchaRoot(),
			'hcaptcha_wc_checkout_nonce',
		);

		if ( data[ 'h-captcha-response' ] || ! app.checkoutCaptchaData ) {
			return data;
		}

		return {
			...data,
			...app.checkoutCaptchaData,
		};
	},

	getCheckoutCaptchaRoot() {
		return (
			document.querySelector( 'div[data-block-name="woocommerce/checkout"]' ) ||
			document.querySelector( '.wp-block-woocommerce-checkout' ) ||
			document.querySelector( '.wc-block-checkout' ) ||
			document.querySelector( 'form.checkout' )
		);
	},

	hasCheckoutCaptcha( checkoutRoot ) {
		return !! checkoutRoot?.querySelector( '[name="hcaptcha_wc_checkout_nonce"]' );
	},

	hasPayPalCaptcha() {
		return document.querySelector( '.hcaptcha-woocommerce-paypal-payments' ) !== null;
	},

	getCaptchaData( nonceName ) {
		const captchaRoots = app.getCaptchaRoots();
		const data = {};

		for ( const captchaRoot of captchaRoots ) {
			const rootData = helper.getHCaptchaData( captchaRoot, nonceName );

			for ( const [ name, value ] of Object.entries( rootData ) ) {
				const hasData = Object.prototype.hasOwnProperty.call( data, name );

				if (
					! hasData ||
					( data[ name ] === '' && value !== '' )
				) {
					data[ name ] = value;
				}
			}
		}

		return data;
	},

	getCaptchaRoots() {
		const captchaSelector = '.hcaptcha-woocommerce-paypal-payments';
		const roots = [];
		const addRoot = ( root ) => {
			if ( root && ! roots.includes( root ) ) {
				roots.push( root );
			}
		};

		const paypalCaptcha =
			document.querySelector(
				'.wc-block-components-express-payment ' + captchaSelector,
			) || document.querySelector( captchaSelector );

		addRoot( paypalCaptcha );
		addRoot( paypalCaptcha?.closest( 'form' ) );
		addRoot(
			paypalCaptcha?.closest( 'div[data-block-name="woocommerce/checkout"]' ),
		);
		addRoot(
			paypalCaptcha?.closest( 'div[data-block-name="woocommerce/cart"]' ),
		);
		addRoot( document );

		return roots;
	},

	observeBlockCaptcha() {
		if (
			app.observer ||
			typeof MutationObserver === 'undefined' ||
			! document.body
		) {
			return;
		}

		app.observer = new MutationObserver( app.moveBlockCaptcha );

		app.observer.observe( document.body, {
			childList: true,
			subtree: true,
		} );
	},

	moveBlockCaptcha() {
		app.moveClassicCartCaptcha();

		const buttonContainers = document.querySelectorAll(
			'.wc-block-components-express-payment__event-buttons',
		);

		for ( const buttonContainer of buttonContainers ) {
			const wrapper = buttonContainer.closest( '.wc-block-components-express-payment' );

			// WooCommerce also uses this container for wallets provided by other gateways.
			if ( ! buttonContainer.querySelector( '[id^="express-payment-method-ppcp-"]' ) ) {
				if ( app.blockCaptcha && wrapper?.contains( app.blockCaptcha ) ) {
					app.blockCaptcha.style.display = 'none';
				}
				continue;
			}

			const captcha = app.getBlockCaptcha( wrapper );

			if ( ! captcha ) {
				continue;
			}

			app.blockCaptcha = captcha;
			if ( buttonContainer.previousElementSibling !== captcha ) {
				buttonContainer.before( captcha );
			}

			captcha.style.removeProperty( 'display' );
		}
	},

	moveClassicCartCaptcha() {
		const checkoutContainers = document.querySelectorAll(
			'.wc-proceed-to-checkout',
		);

		for ( const checkoutContainer of checkoutContainers ) {
			const checkoutButton = checkoutContainer.querySelector(
				'.checkout-button',
			);
			const captcha = checkoutContainer.querySelector(
				'.hcaptcha-woocommerce-paypal-payments',
			);

			if ( ! checkoutButton || ! captcha ) {
				continue;
			}

			if ( checkoutButton.nextElementSibling !== captcha ) {
				checkoutButton.after( captcha );
			}

			captcha.style.removeProperty( 'display' );
		}
	},

	getBlockCaptcha( wrapper ) {
		const captchaSelector = '.hcaptcha-woocommerce-paypal-payments';

		if ( ! wrapper ) {
			return null;
		}

		const currentCaptcha = wrapper.querySelector( captchaSelector );

		if ( currentCaptcha ) {
			return currentCaptcha;
		}

		const available = Array.from( document.querySelectorAll( captchaSelector ) ).find( ( element ) => {
			return ! element.closest( '.wc-block-components-express-payment' );
		} );

		// WooCommerce removes the whole express area while no wallets are eligible.
		return available || ( ! app.blockCaptcha?.isConnected ? app.blockCaptcha : null );
	},
};

app.init();
