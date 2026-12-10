/**
 * Pass the Pay for Order hCaptcha to gateway REST payments of the order.
 *
 * Payment Plugins for Stripe sends the solved token to its REST route, which spends it.
 * After a declined card, the visitor needs a new token for the next attempt. A successful
 * payment keeps the token, because the form is then submitted natively with it.
 *
 * Express payments of WooPayments and WooCommerce Stripe pay the order through the
 * Store API without the form fields. The widget fields are added to that request, and
 * the widget is reset when the payment fails.
 */
( function() {
	const stripeRoute = '/wc-stripe/v1/order/pay';
	const storeApiRoute = /^\/wc\/store(?:\/v1)?\/checkout\/\d+\/?$/i;
	const settings = window.HCaptchaWCOrderPayObject || {};
	const nonceName = settings.nonceName || 'hcaptcha_wc_order_pay_nonce';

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
	 * Get the order payment form.
	 *
	 * @return {HTMLElement|null} Form.
	 */
	function getForm() {
		return document.getElementById( 'order_review' );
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
	 * Reset the widget of the order payment form.
	 */
	function resetWidget() {
		const widget = getForm()?.querySelector( 'h-captcha.h-captcha' );

		if ( widget && typeof window.hCaptchaReset === 'function' ) {
			window.hCaptchaReset( widget );
		}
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

	wp.apiFetch.use( ( options, next ) => {
		if ( 'POST' !== String( options?.method || '' ).toUpperCase() ) {
			return next( options );
		}

		const route = getRoute( options );

		if ( stripeRoute === route ) {
			return resetOnFailure( next( options ) );
		}

		if ( ! storeApiRoute.test( route ) ) {
			return next( options );
		}

		const data = options.data;

		if ( ! data || Array.isArray( data ) || 'object' !== typeof data ) {
			return next( options );
		}

		// The token is spent by this request, so a new one is needed after a failure.
		return resetOnFailure( next( { ...options, data: { ...data, ...getProofFields() } } ) );
	} );
}() );
