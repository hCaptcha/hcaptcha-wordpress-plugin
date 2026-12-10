// noinspection JSUnresolvedReference

describe( 'hCaptcha WooCommerce Pay for Order gateway payments', () => {
	let middleware;

	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = '<form id="order_review"><h-captcha class="h-captcha"></h-captcha></form>';
		window.wp = { apiFetch: { use: jest.fn() } };
		global.wp = window.wp;
		window.hCaptchaReset = jest.fn();

		require( '../../../assets/js/hcaptcha-wc-order-pay.js' );
		middleware = window.wp.apiFetch.use.mock.calls[ 0 ][ 0 ];
	} );

	afterEach( () => {
		delete window.hCaptchaReset;
		delete global.wp;
		delete window.wp;
	} );

	test.each( [
		[ 'path', { method: 'POST', path: '/wc-stripe/v1/order/pay' } ],
		[ 'frontend request', { method: 'POST', url: '/?wc-ajax=wc_stripe_frontend_request&path=/wc-stripe/v1/order/pay' } ],
		[ 'REST route', { method: 'POST', url: '/?rest_route=/wc-stripe/v1/order/pay' } ],
		[ 'pretty permalink', { method: 'POST', url: '/wp-json/wc-stripe/v1/order/pay' } ],
	] )( 'resets the widget when the payment fails (%s)', async ( name, options ) => {
		const failure = new Error( 'Card declined' );

		await expect( middleware( options, () => Promise.reject( failure ) ) ).rejects.toBe( failure );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.querySelector( 'h-captcha' ) );
	} );

	test( 'keeps the token after a successful payment for the native submission', async () => {
		const response = { complete: true };

		await expect( middleware( { method: 'POST', path: '/wc-stripe/v1/order/pay' }, () => Promise.resolve( response ) ) ).resolves.toBe( response );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
	} );

	test.each( [
		[ 'WooPayments', { method: 'POST', path: '/wc/store/v1/checkout/42', data: { key: 'wc_order_key' } } ],
		[ 'WooCommerce Stripe', { method: 'POST', path: '/wc/store/v1/checkout/42?key=wc_order_key', data: { key: 'wc_order_key' } } ],
		[ 'REST route', { method: 'POST', url: '/?rest_route=/wc/store/v1/checkout/42', data: { key: 'wc_order_key' } } ],
	] )( 'adds the widget fields to a Store API order payment (%s)', async ( name, options ) => {
		document.body.innerHTML = `
			<form id="order_review">
				<input type="hidden" name="h-captcha-response" value="token">
				<input type="hidden" name="hcaptcha-widget-id" value="widget">
				<input type="hidden" name="hcaptcha_wc_order_pay_nonce" value="nonce">
				<input type="text" id="hcap_hp_abc" name="hcap_hp_abc" value="">
				<input type="hidden" name="hcap_hp_sig" value="sig">
				<input type="hidden" name="hcap_fst_token" value="fst">
				<h-captcha class="h-captcha"></h-captcha>
			</form>
		`;
		const next = jest.fn( () => Promise.resolve( { status: 'success' } ) );

		await expect( middleware( options, next ) ).resolves.toEqual( { status: 'success' } );

		expect( next.mock.calls[ 0 ][ 0 ].data ).toEqual( {
			key: 'wc_order_key',
			'h-captcha-response': 'token',
			'hcaptcha-widget-id': 'widget',
			hcaptcha_wc_order_pay_nonce: 'nonce',
			hcap_hp_abc: '',
			hcap_hp_sig: 'sig',
			hcap_fst_token: 'fst',
		} );
		expect( options.data ).toEqual( { key: 'wc_order_key' } );
		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
	} );

	test( 'resets the widget when a Store API order payment fails', async () => {
		const failure = new Error( 'Payment failed' );

		await expect(
			middleware( { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} }, () => Promise.reject( failure ) ),
		).rejects.toBe( failure );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.querySelector( 'h-captcha' ) );
	} );

	test.each( [
		[ 'the cart checkout', { method: 'POST', path: '/wc/store/v1/checkout', data: {} } ],
		[ 'a GET order request', { method: 'GET', path: '/wc/store/v1/checkout/42' } ],
		[ 'a body without data', { method: 'POST', path: '/wc/store/v1/checkout/42', body: 'raw' } ],
	] )( 'does not change %s', async ( name, options ) => {
		const next = jest.fn( () => Promise.resolve( 'response' ) );

		await expect( middleware( options, next ) ).resolves.toBe( 'response' );

		expect( next ).toHaveBeenCalledWith( options );
	} );

	test.each( [
		[ 'another route', { method: 'POST', path: '/wc-stripe/v1/cart/checkout' } ],
		[ 'a GET request', { method: 'GET', path: '/wc-stripe/v1/order/pay' } ],
		[ 'another origin', { method: 'POST', url: 'https://example.org/wp-json/wc-stripe/v1/order/pay' } ],
	] )( 'ignores %s', async ( name, options ) => {
		const failure = new Error( 'Failed' );

		await expect( middleware( options, () => Promise.reject( failure ) ) ).rejects.toBe( failure );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
	} );
} );
