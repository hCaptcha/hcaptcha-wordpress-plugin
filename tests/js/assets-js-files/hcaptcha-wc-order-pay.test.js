// noinspection JSUnresolvedReference

import { createHooks } from '@wordpress/hooks';

describe( 'hCaptcha WooCommerce Pay for Order gateway payments', () => {
	let middleware;

	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = '<form id="order_review"><h-captcha class="h-captcha"></h-captcha></form>';
		window.wp = { apiFetch: { use: jest.fn() }, hooks: createHooks() };
		global.wp = window.wp;
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = { getToken: jest.fn() };

		require( '../../../assets/js/hcaptcha-wc-order-pay.js' );
		middleware = window.wp.apiFetch.use.mock.calls[ 0 ][ 0 ];
	} );

	afterEach( () => {
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete window.hCaptchaGetWidgetId;
		delete window.hcaptcha;
		delete window.HCaptchaMainObject;
		jest.useRealTimers();
		delete global.wp;
		delete window.wp;
	} );

	test.each( [
		[ 'add_payment_method', '/wp-admin/admin-ajax.php', 'action=wc_stripe_create_and_confirm_setup_intent' ],
		[ 'add_payment_method', '/?wc-ajax=wc_stripe_create_setup_intent', 'stripe_source_id=pm_test' ],
		// The form that changes the card of a subscription.
		[ 'order_review', '/?wc-ajax=wc_stripe_create_setup_intent', 'stripe_source_id=pm_test' ],
	] )( 'sends account proof of the form %s to official Stripe confirmation at %s', ( formId, url, data ) => {
		document.body.innerHTML = `<form id="${ formId }"><input name="h-captcha-response" value="answer"></form>`;
		window.HCaptchaWCSetupObject = { formId, nonceName: 'hcaptcha_wc_add_payment_method_nonce' };
		window.jQuery = { ajaxPrefilter: jest.fn() };
		jest.resetModules();
		require( '../../../assets/js/hcaptcha-wc-order-pay.js' );
		const prefilter = window.jQuery.ajaxPrefilter.mock.calls[ 0 ][ 0 ];
		delete window.jQuery;
		delete window.HCaptchaWCSetupObject;

		const send = jest.fn();
		const options = { url, data, type: 'post', xhr: () => ( { send } ) };
		prefilter( options, {}, { always: jest.fn(), fail: jest.fn(), state: () => 'pending' } );
		options.xhr().send( data );
		const params = new URLSearchParams( send.mock.calls[ 0 ][ 0 ] );
		expect( params.get( 'h-captcha-response' ) ).toBe( 'answer' );
		expect( params.get( 'payment_method' ) ).toBe( 'stripe' );
	} );

	describe( 'WooPayments confirmation of a new card', () => {
		const ajaxUrl = '/wp-admin/admin-ajax.php';
		const originalFetch = window.fetch;
		let response;
		let sent;

		beforeEach( () => {
			document.body.innerHTML = `
				<form id="add_payment_method">
					<input name="hcaptcha_wc_add_payment_method_nonce" value="proof">
					<h-captcha class="h-captcha"><textarea name="h-captcha-response">answer</textarea></h-captcha>
				</form>
			`;
			response = { success: true };
			sent = jest.fn( () => Promise.resolve( {
				clone: () => ( { json: () => Promise.resolve( response ) } ),
			} ) );
			window.fetch = sent;
			window.HCaptchaWCSetupObject = {
				formId: 'add_payment_method',
				nonceName: 'hcaptcha_wc_add_payment_method_nonce',
				retry: 'Please try again.',
			};
			jest.resetModules();
			require( '../../../assets/js/hcaptcha-wc-order-pay.js' );
			delete window.HCaptchaWCSetupObject;
		} );

		afterEach( () => {
			window.fetch = originalFetch;
		} );

		function getBody( action ) {
			const body = new FormData();

			body.append( 'action', action );

			return body;
		}

		test( 'sends the widget fields and keeps the token for the native submission', async () => {
			await window.fetch( ajaxUrl, { method: 'POST', body: getBody( 'create_setup_intent' ) } );

			expect( Object.fromEntries( sent.mock.calls[ 0 ][ 1 ].body ) ).toEqual( {
				action: 'create_setup_intent',
				hcaptcha_wc_add_payment_method_nonce: 'proof',
				'h-captcha-response': 'answer',
			} );
			expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		} );

		test( 'resets the widget when the card is not accepted', async () => {
			response = { success: false, data: { error: { message: 'Card declined' } } };

			await window.fetch( ajaxUrl, { method: 'POST', body: getBody( 'create_setup_intent' ) } );

			expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
		} );

		test( 'does not send the card without the challenge', async () => {
			document.querySelector( 'textarea' ).value = '';

			await expect( window.fetch( ajaxUrl, { method: 'POST', body: getBody( 'create_setup_intent' ) } ) )
				.rejects.toThrow( 'Please try again.' );

			expect( sent ).not.toHaveBeenCalled();
		} );

		test.each( [
			[ 'another action', ajaxUrl, getBody( 'update_order_status' ) ],
			[ 'another site', 'https://example.com/', getBody( 'create_setup_intent' ) ],
			[ 'another body', ajaxUrl, 'action=create_setup_intent' ],
		] )( 'does not change the request with %s', async ( name, url, body ) => {
			await window.fetch( url, { method: 'POST', body } );

			expect( sent ).toHaveBeenCalledWith( url, { method: 'POST', body } );

			if ( body instanceof FormData ) {
				expect( [ ...body.keys() ] ).toEqual( [ 'action' ] );
			}
		} );
	} );

	test( 'attaches the account form proof only to add-payment-method setup requests', async () => {
		document.body.innerHTML = '<form id="add_payment_method"><input name="hcaptcha_wc_add_payment_method_nonce" value="proof"><input name="h-captcha-response" value="answer"></form>';
		window.HCaptchaWCSetupObject = { formId: 'add_payment_method', nonceName: 'hcaptcha_wc_add_payment_method_nonce' };
		jest.resetModules();
		require( '../../../assets/js/hcaptcha-wc-order-pay.js' );
		const setup = window.wp.apiFetch.use.mock.calls[ 1 ][ 0 ];
		delete window.HCaptchaWCSetupObject;
		const next = jest.fn( () => Promise.resolve( {} ) );
		const url = '/?wc-ajax=wc_stripe_frontend_request&path=/wc-stripe/v1/setup-intent';
		await setup( { url, method: 'POST', data: { context: 'order_pay' } }, next );
		expect( next.mock.calls[ 0 ][ 0 ].data ).toEqual( { context: 'order_pay' } );
		await setup( { url, method: 'POST', data: { context: 'add_payment_method' } }, next );
		expect( next.mock.calls[ 1 ][ 0 ].data ).toEqual( {
			context: 'add_payment_method',
			hcaptcha_wc_add_payment_method_nonce: 'proof',
			'h-captcha-response': 'answer',
		} );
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
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'adds order proof to setup before confirmation', async () => {
		document.body.innerHTML = '<form id="order_review"><input name="h-captcha-response" value="answer"></form>';
		const next = jest.fn();
		const data = { context: 'order_pay', order_id: 7 };
		await middleware( { path: '/wc-stripe/v1/setup-intent', method: 'POST', data }, next );
		expect( next.mock.calls[ 0 ][ 0 ].data ).toEqual( { ...data, 'h-captcha-response': 'answer' } );
	} );

	test( 'keeps the token after a successful payment for the native submission', async () => {
		const response = { complete: true };

		await expect( middleware( { method: 'POST', path: '/wc-stripe/v1/order/pay' }, () => Promise.resolve( response ) ) ).resolves.toBe( response );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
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

	test.each( [
		[ 'WooPayments', '/wc/store/v1/checkout/42' ],
		[ 'WooCommerce Stripe', '/wc/store/v1/checkout/42?key=wc_order_key' ],
	] )( 'waits for Invisible and gets a fresh response after a decline (%s)', async ( gateway, path ) => {
		const widget = document.querySelector( 'h-captcha' );
		widget.dataset.size = 'invisible';
		widget.innerHTML = '<textarea name="h-captcha-response"></textarea>';
		const nativeSubmit = jest.fn();
		const params = window.wp.hooks.applyFilters( 'hcaptcha.renderParams', { callback: nativeSubmit }, widget );
		const options = { method: 'POST', path, data: { gateway } };
		const decline = new Error( 'Declined' );
		const next = jest.fn().mockRejectedValueOnce( decline ).mockResolvedValueOnce( 'paid' );
		let solve;
		window.hCaptchaGetWidgetId = jest.fn().mockReturnValue( 'payment-widget' );
		window.hcaptcha = {
			execute: jest.fn( () => new Promise( ( resolve ) => {
				solve = ( response ) => {
					widget.querySelector( 'textarea' ).value = response;
					params.callback( response );
					resolve( { response } );
				};
			} ) ),
		};
		window.hCaptchaReset.mockImplementation( () => {
			widget.querySelector( 'textarea' ).value = '';
		} );

		const first = middleware( options, next );
		const declined = expect( first ).rejects.toBe( decline );
		expect( middleware( options, next ) ).toBe( first );
		await Promise.resolve();
		expect( next ).not.toHaveBeenCalled();
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledWith( 'payment-widget', { async: true } );
		solve( 'first-token' );
		await declined;
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );

		const retry = middleware( options, next );
		await Promise.resolve();
		expect( next ).toHaveBeenCalledTimes( 1 );
		solve( 'retry-token' );
		await expect( retry ).resolves.toBe( 'paid' );
		expect( next.mock.calls.map( ( [ request ] ) => request.data ) ).toEqual( [
			{ gateway, 'h-captcha-response': 'first-token' },
			{ gateway, 'h-captcha-response': 'retry-token' },
		] );
		expect( nativeSubmit ).not.toHaveBeenCalled();
		params.callback( 'native-token' );
		expect( nativeSubmit ).toHaveBeenCalledWith( 'native-token' );
	} );

	test( 'loads a delayed widget and waits for the form timing token before sending', async () => {
		const widget = document.querySelector( 'h-captcha' );
		widget.dataset.size = 'invisible';
		widget.insertAdjacentHTML( 'afterend', '<input name="hcap_fst_token">' );
		const next = jest.fn().mockResolvedValue( 'paid' );
		const load = jest.fn();
		window.HCaptchaMainObject = { formInteractionEvent: 'load-payment-widget' };
		document.addEventListener( 'load-payment-widget', load, { once: true } );
		window.hCaptchaFST.runWhenReady = jest.fn( async ( form, callback ) => {
			form.querySelector( 'input' ).value = 'timing';
			callback();
			return true;
		} );

		const payment = middleware( { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} }, next );
		expect( next ).not.toHaveBeenCalled();
		expect( load ).toHaveBeenCalledTimes( 1 );
		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = { execute: jest.fn().mockResolvedValue( { response: 'solved' } ) };
		document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );

		await expect( payment ).resolves.toBe( 'paid' );
		expect( next ).toHaveBeenCalledTimes( 1 );
		expect( next.mock.calls[ 0 ][ 0 ].data ).toEqual( { 'h-captcha-response': 'solved', hcap_fst_token: 'timing' } );
	} );

	test( 'a stalled SDK never sends an empty payment and a later attempt can proceed', async () => {
		jest.useFakeTimers();
		document.querySelector( 'h-captcha' ).dataset.size = 'invisible';
		const next = jest.fn().mockResolvedValue( 'paid' );
		const options = { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} };
		const failed = expect( middleware( options, next ) ).rejects.toThrow();
		await jest.advanceTimersByTimeAsync( 10000 );
		await failed;

		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = { execute: jest.fn().mockResolvedValue( { response: 'solved' } ) };
		document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );
		expect( next ).not.toHaveBeenCalled();
		await expect( middleware( options, next ) ).resolves.toBe( 'paid' );
		expect( next ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'does not pay on a dismissed challenge or an empty result and allows retry', async () => {
		document.querySelector( 'h-captcha' ).dataset.size = 'invisible';
		const next = jest.fn().mockResolvedValue( 'paid' );
		const options = { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} };
		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = {
			execute: jest.fn()
				.mockRejectedValueOnce( new Error( 'dismissed' ) )
				.mockResolvedValueOnce( {} )
				.mockResolvedValueOnce( { response: 'solved' } ),
		};

		await expect( middleware( options, next ) ).rejects.toThrow( 'dismissed' );
		await expect( middleware( options, next ) ).rejects.toThrow();
		expect( next ).not.toHaveBeenCalled();
		await expect( middleware( options, next ) ).resolves.toBe( 'paid' );
		expect( next ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'keeps visible challenges manual and does not send an empty response', async () => {
		const widget = document.querySelector( 'h-captcha' );
		widget.dataset.size = 'normal';
		const next = jest.fn().mockResolvedValue( 'paid' );
		const options = { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} };

		await expect( middleware( options, next ) ).rejects.toThrow();
		expect( next ).not.toHaveBeenCalled();
		widget.innerHTML = '<textarea name="h-captcha-response">visible-token</textarea>';
		await expect( middleware( options, next ) ).resolves.toBe( 'paid' );
		expect( next.mock.calls[ 0 ][ 0 ].data[ 'h-captcha-response' ] ).toBe( 'visible-token' );
	} );

	test( 'resets the widget when a Store API order payment fails', async () => {
		document.querySelector( 'h-captcha' ).innerHTML = '<textarea name="h-captcha-response">solved</textarea>';
		const failure = new Error( 'Payment failed' );

		await expect(
			middleware( { method: 'POST', path: '/wc/store/v1/checkout/42', data: {} }, () => Promise.reject( failure ) ),
		).rejects.toBe( failure );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.querySelector( 'h-captcha' ) );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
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
