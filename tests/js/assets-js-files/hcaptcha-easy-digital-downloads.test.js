// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';
import HCaptcha from '../../../src/js/hcaptcha/hcaptcha';
import { getSubmitButtonSelector } from '../../../src/js/hcaptcha/form-selector';

describe( 'hCaptcha Easy Digital Downloads', () => {
	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<textarea name="h-captcha-response">hcaptcha-token</textarea>
				<textarea name="g-recaptcha-response">recaptcha-token</textarea>
				<input type="hidden" name="hcap_fst_token" value="fst-token">
			</form>
		`;
		global.jQuery = $;
		global.wp = { hooks: { addFilter: jest.fn() } };
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		delete window.hCaptchaEasyDigitalDownloads;

		require( '../../../assets/js/hcaptcha-easy-digital-downloads.js' );
	} );

	afterEach( () => {
		$( document.body ).off( 'edd_checkout_error edd_gateway_loaded' );
		$( document ).off( 'ajaxComplete' );
		jest.useRealTimers();
		delete window.hCaptchaEasyDigitalDownloads;
		delete window.edd_global_vars;
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete window.hCaptcha;
		delete global.hcaptcha;
		delete global.HCaptchaMainObject;
		delete global.jQuery;
		delete global.wp;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'only login bypasses validation of unrelated purchase fields', () => {
		const form = document.getElementById( 'edd_purchase_form' );
		form.innerHTML = `
			<fieldset id="edd_login_fields"><input type="submit" name="edd_login_submit"></fieldset>
			<input type="checkbox" required>
			<button type="submit">Purchase</button>`;
		const [ hook, , filter ] = wp.hooks.addFilter.mock.calls[ 0 ];
		expect( hook ).toBe( 'hcaptcha.ajaxSubmitButton' );
		expect( filter( false, form.querySelector( '[name="edd_login_submit"]' ) ) ).toBe( true );
		expect( filter( false, form.querySelector( 'button' ) ) ).toBe( false );
	} );

	test( 'skips Apply discount when binding checkout and login submitters', () => {
		const form = document.getElementById( 'edd_purchase_form' );
		form.innerHTML = `
			<input type="submit" class="edd-apply-discount edd-submit">
			<fieldset id="edd_login_fields"><input type="submit" name="edd_login_submit"></fieldset>
			<input type="submit" id="edd-purchase-button" name="edd-purchase">`;
		wp.hooks.applyFilters = ( hook, selector ) => wp.hooks.addFilter.mock.calls.reduce(
			( value, [ name, , filter ] ) => name === hook ? filter( value ) : value,
			selector,
		);
		const selector = getSubmitButtonSelector();
		expect( form.querySelector( selector ).name ).toBe( 'edd_login_submit' );
		form.querySelector( 'fieldset' ).remove();
		expect( form.querySelector( selector ).name ).toBe( 'edd-purchase' );
		form.id = 'other-form';
		expect( form.querySelector( selector ) ).toBe( form.firstElementChild );
	} );

	test( 'resets hCaptcha and refreshes FST after a checkout error', () => {
		$( document.body ).trigger( 'edd_checkout_error' );

		const form = document.getElementById( 'edd_purchase_form' );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( 'textarea[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( form.querySelector( 'textarea[name="g-recaptcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'gets a new response for the PayPal button of a purchase link', () => {
		document.body.innerHTML = `
			<form class="edd_download_purchase_form"><textarea name="h-captcha-response">token</textarea></form>
			<form class="edd_download_purchase_form"></form>`;

		$( document.body ).trigger( 'edd_checkout_error' );

		expect( document.querySelector( 'textarea' ).value ).toBe( '' );
		expect( window.hCaptchaReset.mock.calls ).toEqual( [ ...document.forms ].map( ( form ) => [ form ] ) );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'refreshes FST when the checkout form is no longer present', () => {
		document.body.innerHTML = '';

		$( document.body ).trigger( 'edd_checkout_error' );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'resets hCaptcha when FST is disabled', () => {
		delete window.hCaptchaFST;

		expect( () => {
			$( document.body ).trigger( 'edd_checkout_error' );
		} ).not.toThrow();
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [
		[ 'edds_prb_ajax_process_checkout', true ],
		[ 'edd_square_process_checkout_form', true ],
		[ 'edds_create_payment', false ],
	] )( 'gets a new response after the %s request: %s', ( action, isReset ) => {
		const form = document.getElementById( 'edd_purchase_form' );
		const response = form.querySelector( '[name="h-captcha-response"]' );

		$( document ).trigger( 'ajaxComplete', [ {}, { data: new FormData( form ) } ] );
		expect( response.value ).toBe( 'hcaptcha-token' );

		$( document ).trigger( 'ajaxComplete', [ {}, { data: `action=${ action }&form_data=test` } ] );
		expect( response.value ).toBe( isReset ? '' : 'hcaptcha-token' );
		expect( window.hCaptchaReset.mock.calls ).toEqual( isReset ? [ [ form ] ] : [] );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( isReset ? 1 : 0 );
	} );

	test.each( [
		[ 'checkout', true ],
		[ 'checkout', false ],
		[ 'download', true ],
		[ 'download', false ],
	] )( 'carries the %s wallet proof to finalization with FormData=%s after resetting the widget', ( context, multipart ) => {
		window.edd_scripts = { ajaxurl: '/wp-admin/admin-ajax.php' };
		const app = window.hCaptchaEasyDigitalDownloads;
		const proof = new URLSearchParams( {
			'hcaptcha-widget-id': 'signed-wallet-widget',
			hcaptcha_easy_digital_downloads_register_nonce: 'nonce',
			hcap_hp_sig: 'honeypot-signature',
			hcap_fst_token: 'timing-token',
			'h-captcha-response': 'wallet-response',
			edd_email: 'checkout@example.com',
		} );
		const initialization = new URLSearchParams( {
			action: 'edds_prb_ajax_process_checkout',
			context,
			email: 'wallet@example.com',
			[ context === 'checkout' ? 'form_data' : 'post_data' ]: proof.toString(),
		} );
		let initialized;
		app.stripeWalletPrefilter(
			{ url: window.edd_scripts.ajaxurl, data: initialization.toString() },
			{},
			{ done: ( callback ) => {
				initialized = callback;
			} },
		);
		initialized( { success: true, data: { intent: { id: 'pi_wallet' } } } );
		app.paymentHandler( null, {}, { data: initialization.toString() } );
		expect( document.querySelector( '[name="h-captcha-response"]' ).value ).toBe( '' );

		// Product-page wallets finalize without any checkout form in the document.
		if ( context === 'download' ) {
			document.body.innerHTML = '';
		}
		const createFinal = ( intentId = 'pi_wallet' ) => {
			const data = multipart ? new FormData() : new URLSearchParams();
			data.set( 'action', 'edds_create_payment' );
			data.set( 'intent[id]', intentId );
			if ( ! multipart ) {
				data.set( 'form_data', 'edd-process-checkout-nonce=edd-nonce' );
			}
			return { url: window.edd_scripts.ajaxurl, data: multipart ? data : data.toString() };
		};
		const unrelated = createFinal( 'pi_other' );
		app.stripeWalletPrefilter( unrelated, {}, {} );
		const final = createFinal();
		app.stripeWalletPrefilter( final, {}, {} );
		const data = multipart ? final.data : new URLSearchParams( new URLSearchParams( final.data ).get( 'form_data' ) );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'wallet-response' );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed-wallet-widget' );
		expect( data.get( 'hcap_fst_token' ) ).toBe( 'timing-token' );
		expect( data.get( 'hcap_hp_sig' ) ).toBe( 'honeypot-signature' );
		expect( data.get( 'hcaptcha_easy_digital_downloads_register_nonce' ) ).toBe( 'nonce' );
		expect( data.get( 'edd_email' ) ).toBe( context === 'download' ? 'wallet@example.com' : 'checkout@example.com' );
		const replay = createFinal();
		const before = replay.data;
		app.stripeWalletPrefilter( replay, {}, {} );
		expect( replay.data ).toBe( before );
		expect( app.walletProofs.size ).toBe( 0 );
		delete window.edd_scripts;
	} );

	test( 'does not retain wallet proof after a rejected initialization or send it to another endpoint', () => {
		window.edd_scripts = { ajaxurl: '/wp-admin/admin-ajax.php' };
		const app = window.hCaptchaEasyDigitalDownloads;
		let initialized;
		const request = {
			url: window.edd_scripts.ajaxurl,
			data: 'action=edds_prb_ajax_process_checkout&post_data=h-captcha-response%3Dtoken',
		};
		app.stripeWalletPrefilter( request, {}, { done: ( callback ) => {
			initialized = callback;
		} } );
		initialized( { success: false, data: { intent: { id: 'pi_failed' } } } );
		expect( app.walletProofs.size ).toBe( 0 );
		const foreign = { ...request, url: 'https://other.example/ajax' };
		const jqXHR = { done: jest.fn() };
		app.stripeWalletPrefilter( foreign, {}, jqXHR );
		expect( jqXHR.done ).not.toHaveBeenCalled();
		delete window.edd_scripts;
	} );

	test( 'keeps a wallet button inactive until its widget is solved', () => {
		jest.useFakeTimers();
		document.body.innerHTML = `
			<form class="edd_download_purchase_form">
				<h-captcha class="h-captcha"><textarea name="h-captcha-response"></textarea></h-captcha>
				<div class="edds-prb"><div class="edds-prb__button"></div></div>
			</form>
			<form class="edd_download_purchase_form">
				<div class="edds-prb"><div class="edds-prb__button"></div></div>
			</form>`;
		const [ button, unprotected ] = document.querySelectorAll( '.edds-prb__button' );
		const response = document.querySelector( 'textarea' );

		$( document.body ).trigger( 'edd_gateway_loaded', [ 'stripe-prb' ] );
		jest.runAllTimers();
		expect( button.hasAttribute( 'inert' ) ).toBe( true );
		expect( button.style.opacity ).toBe( '0.5' );
		expect( unprotected.hasAttribute( 'inert' ) ).toBe( false );

		// hCaptcha can fill in the response after the callback.
		document.dispatchEvent( new CustomEvent( 'hCaptchaSubmitted' ) );
		response.value = 'token';
		jest.runAllTimers();
		expect( button.hasAttribute( 'inert' ) ).toBe( false );
		expect( button.style.opacity ).toBe( '' );

		// The callback of an expired response.
		response.value = '';
		window.hCaptchaEasyDigitalDownloads.syncWallets();
		jest.runAllTimers();
		expect( button.hasAttribute( 'inert' ) ).toBe( true );

		response.value = 'token';
		window.hCaptchaEasyDigitalDownloads.resetCaptcha( button.closest( 'form' ) );
		jest.runAllTimers();
		expect( button.hasAttribute( 'inert' ) ).toBe( true );
	} );

	describe( 'with an invisible widget', () => {
		const checkoutWidget = '<div class="h-captcha" data-size="invisible"></div>';
		let clicks;
		let solve;

		const mount = ( checkout, login = '' ) => {
			document.body.innerHTML = `
				<form id="edd_purchase_form">
					<input type="submit" id="edd_next_button" name="gateway_submit">
					<fieldset id="edd_login_fields">
						<input type="submit" name="edd_login_submit">
						${ login }
					</fieldset>
					${ checkout }
					<input type="submit" id="edd-purchase-button" name="edd-purchase">
				</form>`;
			clicks = [];
			document.querySelector( 'form' ).addEventListener( 'click', ( event ) => {
				event.preventDefault();
				clicks.push( event.target.name );
			} );
			window.hCaptcha.bindEvents();
		};

		const click = ( name ) => document.querySelector( `[name="${ name }"]` ).click();

		beforeEach( () => {
			wp.hooks.applyFilters = ( hook, value, ...args ) => wp.hooks.addFilter.mock.calls.reduce(
				( result, [ name, , filter ] ) => name === hook ? filter( result, ...args ) : result,
				value,
			);
			window.hCaptchaFST.runWhenReady = ( form, callback ) => callback();
			global.HCaptchaMainObject = { params: '{"size":"invisible"}' };
			global.hcaptcha = {
				render: ( widget, { callback } ) => {
					solve = callback;
					return '0';
				},
				execute: jest.fn(),
			};
			window.hCaptcha = new HCaptcha();
			jest.spyOn( window.hCaptcha, 'observeDarkMode' ).mockImplementation( () => {} );
			jest.spyOn( window.hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {} );
		} );

		test( 'starts the challenge on both the purchase and login buttons', () => {
			mount( checkoutWidget );

			[ 'edd-purchase', 'edd_login_submit', 'edd-purchase' ].forEach( ( name, index ) => {
				click( name );
				expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( index + 1 );
				expect( clicks ).toHaveLength( index );

				solve( 'token' );
				expect( clicks[ index ] ).toBe( name );
				expect( clicks ).toHaveLength( index + 1 );
			} );

			click( 'gateway_submit' );
			expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 3 );
			expect( clicks[ 3 ] ).toBe( 'gateway_submit' );
		} );

		test( 'does not start the challenge of the login fields on a purchase', () => {
			mount( '', checkoutWidget );

			click( 'edd-purchase' );
			expect( global.hcaptcha.execute ).not.toHaveBeenCalled();
			expect( clicks ).toEqual( [ 'edd-purchase' ] );

			click( 'edd_login_submit' );
			expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		} );

		test.each( [
			[ 'invisible', 'data-size="invisible"', 0 ],
			[ 'forced', 'data-size="normal" data-force="true"', 0 ],
			[ 'visible', 'data-size="normal" data-force="false"', 1 ],
		] )( 'does not let a key press pay before the %s challenge', ( mode, attributes, count ) => {
			mount( `<div class="h-captcha" ${ attributes }></div>` );

			const button = document.getElementById( 'edd-purchase-button' );
			const pay = jest.fn();

			button.addEventListener( 'keydown', pay );
			expect( button.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true, cancelable: true } ) ) ).toBe( true );
			expect( pay ).toHaveBeenCalledTimes( count );
		} );
	} );

	test( 'adds checkout login proof to the EDD AJAX request', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<input name="hcap_fst_token" value="timing-token">
				<input name="hcap_hp_abc" value="">
				<fieldset id="edd_login_fields">
					<input name="hcaptcha-widget-id" value="signed-id">
					<input name="hcaptcha_easy_digital_downloads_login_nonce" value="nonce">
					<input name="hcap_hp_sig" value="honeypot-signature">
					<textarea name="h-captcha-response">captcha-token</textarea>
				</fieldset>
			</form>
		`;
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login&edd_user_login=test-user',
		};
		const jqXHR = { done: jest.fn() };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );

		const data = new URLSearchParams( options.data );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed-id' );
		expect( data.get( 'hcaptcha_easy_digital_downloads_login_nonce' ) ).toBe( 'nonce' );
		expect( data.get( 'hcap_hp_sig' ) ).toBe( 'honeypot-signature' );
		expect( data.get( 'hcap_hp_abc' ) ).toBe( '' );
		expect( data.get( 'hcap_fst_token' ) ).toBe( 'timing-token' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'captcha-token' );
		expect( jqXHR.done ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'resets the checkout login challenge after a rejected attempt', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = '<form id="edd_purchase_form"><fieldset id="edd_login_fields"><input name="hcaptcha-widget-id" value="signed-id"><textarea name="h-captcha-response">captcha-token</textarea></fieldset></form>';
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login',
		};
		let callback;
		const jqXHR = { done: jest.fn( ( handler ) => {
			callback = handler;
		} ) };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );
		callback( '<div class="edd_errors">Rejected</div>' );

		const form = document.getElementById( 'edd_purchase_form' );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( form.querySelector( 'textarea[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'uses the existing checkout challenge when checkout protection is enabled', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		document.body.innerHTML = `
			<form id="edd_purchase_form">
				<fieldset id="edd_login_fields"></fieldset>
				<input name="hcaptcha-widget-id" value="checkout-id">
				<textarea name="h-captcha-response">checkout-token</textarea>
			</form>
		`;
		const options = {
			url: '/wp-admin/admin-ajax.php',
			data: 'action=edd_process_checkout_login',
		};
		let callback;
		const jqXHR = { done: jest.fn( ( handler ) => {
			callback = handler;
		} ) };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );
		const data = new URLSearchParams( options.data );
		expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'checkout-id' );
		expect( data.get( 'h-captcha-response' ) ).toBe( 'checkout-token' );

		callback( '<div class="edd_errors">Rejected</div>' );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.getElementById( 'edd_purchase_form' ) );
	} );

	test( 'does not send checkout proof to another AJAX destination', () => {
		window.edd_global_vars = { ajaxurl: '/wp-admin/admin-ajax.php' };
		const options = {
			url: 'https://other.example/ajax',
			data: 'action=edd_process_checkout_login',
		};
		const jqXHR = { done: jest.fn() };

		window.hCaptchaEasyDigitalDownloads.checkoutLoginPrefilter( options, {}, jqXHR );

		expect( options.data ).toBe( 'action=edd_process_checkout_login' );
		expect( jqXHR.done ).not.toHaveBeenCalled();
	} );
} );
