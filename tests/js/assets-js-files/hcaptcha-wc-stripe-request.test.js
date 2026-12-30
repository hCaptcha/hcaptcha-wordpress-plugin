import $ from 'jquery';
import HCaptcha from '../../../src/js/hcaptcha/hcaptcha';

describe( 'Stripe checkout initialization', () => {
	let listeners;
	let prefilter;

	/**
	 * Send a request of the gateway.
	 *
	 * @param {string} body Request body.
	 * @return {{request: Object, send: () => void, getData: () => URLSearchParams}} Pending request.
	 */
	const sendRequest = ( body ) => {
		const request = $.Deferred();
		const send = jest.fn();
		const options = { url: '/?wc-ajax=wc_stripe_create_payment_intent', xhr: () => ( { send } ) };

		request.abort = jest.fn( () => request.reject() );
		prefilter( options, {}, request );
		options.xhr().send( body );

		return { request, send, getData: () => new URLSearchParams( send.mock.calls[ 0 ][ 0 ] ) };
	};

	/**
	 * Show the checkout with the card and BLIK, for which Stripe needs an intent.
	 *
	 * @param {string} widget Attributes of the widget.
	 * @return {Object} Elements of the checkout.
	 */
	const showCheckout = ( widget = 'data-size="normal"' ) => {
		document.body.innerHTML = `
			<form class="search"></form>
			<form class="checkout">
				<input type="radio" name="payment_method" value="stripe">
				<input type="radio" name="payment_method" value="stripe_blik" checked>
				<input type="hidden" name="hcaptcha_wc_checkout_nonce" value="proof">
				<input type="hidden" name="hcaptcha-widget-id" value="signed">
				<h-captcha class="h-captcha" ${ widget }><textarea name="h-captcha-response"></textarea></h-captcha>
			</form>`;
		const find = ( selector ) => document.querySelector( selector );
		const captcha = find( 'h-captcha' );
		captcha.scrollIntoView = jest.fn();

		return {
			captcha,
			card: find( '[value="stripe"]' ),
			blik: find( '[value="stripe_blik"]' ),
			response: find( 'textarea' ),
			submit: ( selector ) => find( selector ).dispatchEvent( new Event( 'submit', { bubbles: true, cancelable: true } ) ),
		};
	};

	beforeEach( () => {
		jest.resetModules();
		listeners = jest.spyOn( document, 'addEventListener' );
		window.jQuery = $;
		window.hCaptchaReset = jest.fn();
		jest.spyOn( $, 'ajaxPrefilter' ).mockImplementation( ( filter ) => {
			prefilter = filter;
		} );
		require( '../../../assets/js/hcaptcha-wc-stripe-request.js' );
	} );

	afterEach( () => {
		jest.useRealTimers();
		listeners.mock.calls.forEach( ( [ type, listener, options ] ) => document.removeEventListener( type, listener, options ) );
		jest.restoreAllMocks();
		delete window.jQuery;
		delete window.hcaptcha;
		delete window.hCaptchaFST;
		delete window.hCaptchaGetWidgetId;
		delete window.hCaptchaReset;
		delete window.wp;
		document.body.innerHTML = '';
	} );

	test( 'waits quietly for the widget when the checkout opens with a method that needs an intent', async () => {
		jest.useFakeTimers();
		const { captcha, response } = showCheckout();
		const { request, send, getData } = sendRequest( 'stripe_order_id=&payment_method_type=blik' );

		await jest.advanceTimersByTimeAsync( 1000 );
		jest.setSystemTime( Date.now() + 600000 );
		await jest.advanceTimersByTimeAsync( 1000 );
		expect( send ).not.toHaveBeenCalled();
		expect( request.abort ).not.toHaveBeenCalled();
		expect( captcha.scrollIntoView ).not.toHaveBeenCalled();

		response.value = 'token';
		await jest.advanceTimersByTimeAsync( 200 );
		expect( getData().get( 'h-captcha-response' ) ).toBe( 'token' );
		expect( getData().get( 'hcaptcha_wc_checkout_nonce' ) ).toBe( 'proof' );
	} );

	test.each( [
		[ 'keeps', { success: true }, 0 ],
		[ 'resets', { success: false }, 1 ],
	] )( '%s the response after %j', async ( result, answer, times ) => {
		jest.useFakeTimers();
		const { response } = showCheckout();
		response.value = 'token';
		const { request, send } = sendRequest( 'payment_method_type=blik' );

		await jest.advanceTimersByTimeAsync( 0 );
		expect( send ).toHaveBeenCalledTimes( 1 );
		request.resolve( answer );
		await jest.advanceTimersByTimeAsync( 0 );
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( times );
	} );

	test( 'shows the widget to the visitor who has chosen the method', async () => {
		jest.useFakeTimers();
		const { captcha, blik } = showCheckout();

		blik.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		sendRequest( 'payment_method_type=blik' );
		await jest.advanceTimersByTimeAsync( 1000 );
		expect( captcha.scrollIntoView ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'opens a challenge only after the visitor has started to use the page', async () => {
		jest.useFakeTimers();
		showCheckout( 'data-size="invisible"' );
		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = { execute: jest.fn( async () => ( { response: 'token' } ) ) };
		const { getData } = sendRequest( 'payment_method_type=blik' );

		await jest.advanceTimersByTimeAsync( 1000 );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();

		document.body.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		await jest.advanceTimersByTimeAsync( 200 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( getData().get( 'h-captcha-response' ) ).toBe( 'token' );
	} );

	test( 'does not hold an order paid by another method', async () => {
		jest.useFakeTimers();
		const { card, response, submit } = showCheckout();
		const { request, send } = sendRequest( 'payment_method_type=blik' );

		card.checked = true;
		response.value = 'token';
		await jest.advanceTimersByTimeAsync( 1000 );
		submit( '.search' );
		await jest.advanceTimersByTimeAsync( 200 );
		expect( request.state() ).toBe( 'pending' );

		submit( '.checkout' );
		await jest.advanceTimersByTimeAsync( 200 );
		expect( request.abort ).toHaveBeenCalled();
		expect( send ).not.toHaveBeenCalled();
		expect( response.value ).toBe( 'token' );
		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
	} );

	test( 'lets the server answer when the visitor places the order with an unsolved widget', async () => {
		jest.useFakeTimers();
		const { submit } = showCheckout();
		const { send } = sendRequest( 'payment_method_type=blik' );

		submit( '.checkout' );
		await jest.advanceTimersByTimeAsync( 200 );
		expect( send ).toHaveBeenCalledWith( 'payment_method_type=blik' );
	} );

	test.each( [ true, false ] )( 'initializes an existing order with its own fields (Pay for Order enabled: %s)', async ( enabled ) => {
		const nonce = enabled ? 'hcaptcha_wc_order_pay_nonce' : 'hcaptcha_wc_checkout_nonce';
		document.body.innerHTML = `
			<form><input name="hcaptcha_wc_checkout_nonce" value="unrelated"></form>
			<form id="order_review">
				<div class="${ enabled ? '' : 'hcaptcha-wc-checkout-proof' }">
					<input name="${ nonce }" value="nonce">
					<input name="hcaptcha-widget-id" value="signed">
					<textarea name="h-captcha-response">token</textarea>
				</div>
			</form>`;
		const request = $.Deferred();
		const send = jest.fn();
		const options = { url: '/?wc-ajax=wc_stripe_create_payment_intent', xhr: () => ( { send } ) };
		prefilter( options, {}, request );
		options.xhr().send( 'stripe_order_id=&payment_method_type=acss_debit' );
		await new Promise( ( resolve ) => setTimeout( resolve ) );
		const data = new URLSearchParams( send.mock.calls[ 0 ][ 0 ] );
		expect( data.get( nonce ) ).toBe( 'nonce' );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'token' );
		request.resolve();
	} );

	test.each( [ 'create_payment_intent', 'create_checkout_session', 'init_setup_intent' ] )( 'protects %s and preserves gateway data', async ( action ) => {
		document.body.innerHTML = `
			<form class="checkout">
				<input name="billing_email">
				<div class="hcaptcha-wc-checkout-proof">
					<input type="hidden" name="hcaptcha_wc_checkout_nonce" value="proof">
					<input type="hidden" name="hcaptcha-widget-id" value="signed">
					<h-captcha class="h-captcha"><textarea name="h-captcha-response">token</textarea></h-captcha>
					<input id="hcap_hp_demo" name="hcap_hp_demo" value="">
					<input type="hidden" name="hcap_hp_sig" value="signature">
				</div>
			</form>`;
		const form = document.querySelector( 'form' );
		window.wp = { hooks: { applyFilters: ( hook, value ) => value } };
		const app = new HCaptcha();
		app.moveHP( form );
		app.addFSTToken( form );
		expect( document.getElementById( 'hcap_hp_demo' ).parentElement ).toBe( form );
		form.insertAdjacentHTML( 'afterbegin', '<input name="hcaptcha-widget-id" value="unrelated"><input name="h-captcha-response" value="other">' );
		window.hCaptchaFST = {
			runWhenReady: jest.fn( async ( owner ) => {
				owner.querySelector( '[name="hcap_fst_token"]' ).value = 'ready';
				return true;
			} ),
		};
		const request = $.Deferred();
		const send = jest.fn();
		const options = { url: '/?wc-ajax=wc_stripe_' + action, xhr: () => ( { send } ) };
		prefilter( options, {}, request );
		options.xhr().send( 'security=gateway' );
		expect( send ).not.toHaveBeenCalled();
		await new Promise( ( resolve ) => setTimeout( resolve ) );
		expect( window.hCaptchaFST.runWhenReady ).toHaveBeenCalledWith( form, expect.any( Function ) );
		const data = new URLSearchParams( send.mock.calls[ 0 ][ 0 ] );
		expect( data.get( 'security' ) ).toBe( 'gateway' );
		expect( data.get( 'hcaptcha_wc_checkout_nonce' ) ).toBe( 'proof' );
		expect( data.get( 'hcap_hp_demo' ) ).toBe( '' );
		expect( data.get( 'hcap_hp_sig' ) ).toBe( 'signature' );
		expect( data.get( 'hcap_fst_token' ) ).toBe( 'ready' );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'token' );
		request.resolve();
	} );

	test.each( [ true, false ] )( 'routes account initialization with its native nonce (protected: %s)', async ( protectedForm ) => {
		document.body.innerHTML = `
			<form class="checkout"><input name="hcaptcha_wc_checkout_nonce" value="unrelated"></form>
			<form id="add_payment_method">
				<input name="woocommerce-add-payment-method-nonce" value="account-context">
				<input type="radio" name="payment_method" value="stripe_acss_debit" checked>
				${ protectedForm ? `<input name="hcaptcha_wc_add_payment_method_nonce" value="account-proof">
				<input name="hcaptcha-widget-id" value="signed-account">
				<h-captcha class="h-captcha"><textarea name="h-captcha-response">account-token</textarea></h-captcha>` : '' }
			</form>`;
		const request = $.Deferred();
		const send = jest.fn();
		const options = { url: '/?wc-ajax=wc_stripe_init_setup_intent', xhr: () => ( { send } ) };
		prefilter( options, {}, request );
		options.xhr().send( 'payment_method_type=acss_debit&_ajax_nonce=stripe-nonce' );
		await new Promise( ( resolve ) => setTimeout( resolve ) );
		const data = new URLSearchParams( send.mock.calls[ 0 ][ 0 ] );

		expect( data.get( 'woocommerce-add-payment-method-nonce' ) ).toBe( 'account-context' );
		expect( data.get( 'payment_method' ) ).toBe( 'stripe_acss_debit' );
		expect( data.get( '_ajax_nonce' ) ).toBe( 'stripe-nonce' );
		expect( data.get( 'hcaptcha_wc_checkout_nonce' ) ).toBeNull();
		expect( data.get( 'h-captcha-response' ) ).toBe( protectedForm ? 'account-token' : null );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( protectedForm ? 'signed-account' : null );
		request.resolve();
	} );
} );
