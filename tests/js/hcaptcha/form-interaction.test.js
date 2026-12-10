// noinspection JSUnresolvedReference

import FormInteraction from '../../../src/js/hcaptcha/form-interaction';

describe( 'FormInteraction', () => {
	const eventName = 'hCaptchaFormInteraction';
	let app;
	let listener;

	beforeEach( () => {
		global.wp = {
			hooks: {
				applyFilters: jest.fn( ( hook, selector ) => selector ),
			},
		};

		document.body.innerHTML = `
			<form id="loginform">
				<input id="user_login">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="lostpasswordform">
				<input>
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="registerform">
				<input>
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="comment-form">
				<textarea></textarea>
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="contact-form">
				<input>
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="wp-block-jetpack-contact-form">
				<button type="submit">Submit</button>
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="wpcf7-form">
				<input name="your-name">
				<span class="wpcf7-form-control h-captcha hcaptcha-api-delayed"></span>
			</form>
			<form class="elementor-form">
				<input name="form_fields[name]">
				<div class="elementor-hcaptcha">
					<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
				</div>
			</form>
			<form class="checkout woocommerce-checkout">
				<input id="billing_first_name">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="tutor-login-form">
				<input name="log">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="tutor-registration-form">
				<input name="email">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="tutor-forgot-password-form">
				<input name="user_login">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="tutor-checkout-form">
				<input name="billing_email">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="wpforms-form">
				<input name="wpforms[fields][1]">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="et_pb_contact_form">
				<input name="et_pb_contact_name_0">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="eael-login-form">
				<input name="log">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="eael-register-form">
				<input name="user_login">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="mc4wp-form">
				<input name="EMAIL">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="uael-form uael-login-form">
				<input class="uael-login-form-username">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<div class="uael-registration-form">
				<form class="elementor-form">
					<input name="user_login">
					<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
				</form>
			</div>
			<form class="fusion-form fusion-form-1">
				<input class="fusion-form-input">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form id="login-form" class="login-form">
				<input name="log">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<form class="uagb-forms-main-form">
				<input class="uagb-forms-input">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</form>
			<div class="fl-login-form">
				<input name="fl-login-form-name">
				<h-captcha class="h-captcha hcaptcha-api-delayed"></h-captcha>
			</div>
			<form id="unprotected-form">
				<input>
			</form>
		`;

		app = new FormInteraction( eventName );
		listener = jest.fn();
		document.addEventListener( eventName, listener );
	} );

	afterEach( () => {
		app.destroy();
		document.removeEventListener( eventName, listener );
		delete global.wp;
	} );

	test.each( [
		'#loginform input',
		'#lostpasswordform input',
		'#registerform input',
		'.comment-form textarea',
		'.contact-form input',
		'.wp-block-jetpack-contact-form button',
		'.wpcf7-form input',
		'.elementor-form input',
		'.woocommerce-checkout input',
		'#tutor-login-form input',
		'#tutor-registration-form input',
		'.tutor-forgot-password-form input',
		'#tutor-checkout-form input',
		'.wpforms-form input',
		'.et_pb_contact_form input',
		'#eael-login-form input',
		'#eael-register-form input',
		'.mc4wp-form input',
		'.uael-login-form input',
		'.uael-registration-form input',
		'.fusion-form input',
		'#login-form input',
		'.uagb-forms-main-form input',
	] )( 'dispatches the event on pointer interaction with %s', ( selector ) => {
		app.init();

		document.querySelector( selector ).dispatchEvent(
			new Event( 'pointerdown', { bubbles: true } ),
		);

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'dispatches the event on keyboard interaction inside a protected form', () => {
		app.init();

		document.querySelector( '#loginform input' ).dispatchEvent(
			new KeyboardEvent( 'keydown', { bubbles: true, key: 'a' } ),
		);

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'loads on interaction with a button that belongs to a protected form', () => {
		const button = document.createElement( 'button' );
		button.setAttribute( 'form', 'loginform' );
		document.body.append( button );
		app.init();

		button.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'loads on the first key press inside an existing editor iframe', () => {
		const frame = document.createElement( 'iframe' );
		document.getElementById( 'loginform' ).append( frame );
		app.init();

		expect( listener ).not.toHaveBeenCalled();

		frame.contentDocument.body.dispatchEvent( new KeyboardEvent( 'keydown', { bubbles: true, key: 'a' } ) );

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'observes dynamically loaded editor iframes and ignores editors in unprotected forms', () => {
		app.init();

		const unprotected = document.createElement( 'iframe' );
		document.getElementById( 'unprotected-form' ).append( unprotected );
		unprotected.dispatchEvent( new Event( 'load' ) );
		unprotected.contentDocument.body.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

		const protectedFrame = document.createElement( 'iframe' );
		document.getElementById( 'loginform' ).append( protectedFrame );
		protectedFrame.dispatchEvent( new Event( 'load' ) );
		protectedFrame.contentDocument.body.focus();
		expect( listener ).not.toHaveBeenCalled();

		protectedFrame.contentDocument.body.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		protectedFrame.contentDocument.body.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'uses a filtered form selector for Beaver Builder Login', () => {
		wp.hooks.applyFilters.mockImplementation( ( hook, selector ) => `${ selector }, div.fl-login-form` );
		app.init();

		document.querySelector( '.fl-login-form input' ).dispatchEvent(
			new Event( 'pointerdown', { bubbles: true } ),
		);

		expect( wp.hooks.applyFilters ).toHaveBeenCalledWith(
			'hcaptcha.formSelector',
			expect.stringContaining( 'form, section.cwginstock-subscribe-form, div.sdm_download_item' ),
			true,
		);
		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [
		[ 'Back In Stock Notifier', '<section class="cwginstock-subscribe-form"><input type="email">WIDGET</section>', '' ],
		[ 'Simple Download Monitor', '<div class="sdm_download_item"><a class="sdm_download" href="#">Download</a>WIDGET</div>', '' ],
		[ 'Customer Reviews', '<div class="cr-qna-new-q-form"><textarea></textarea>WIDGET</div>', ', div.cr-qna-new-q-form' ],
		[ 'SupportCandy', '<div class="wpsc-body"><input type="file">WIDGET</div>', ', div.wpsc-body' ],
	] )( 'loads for %s controls added after initialization', ( name, markup, extraSelector ) => {
		wp.hooks.applyFilters.mockImplementation( ( hook, selector ) => selector + extraSelector );
		app.init();

		document.body.innerHTML = markup.replace( 'WIDGET', '<h-captcha class="h-captcha"></h-captcha>' );
		expect( listener ).not.toHaveBeenCalled();

		document.querySelector( 'input, a, textarea' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'ignores programmatic clicks inside a protected form', () => {
		app.init();

		document.querySelector( '#loginform input' ).click();

		expect( listener ).not.toHaveBeenCalled();
	} );

	test( 'ignores controls surrounding a protected stock alert within an add-to-cart form', () => {
		app.init();
		document.body.innerHTML = `
			<form class="cart">
				<input name="quantity">
				<section class="cwginstock-subscribe-form">
					<input name="email">
					<h-captcha class="h-captcha"></h-captcha>
				</section>
			</form>
		`;

		document.querySelector( '[name="quantity"]' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		expect( listener ).not.toHaveBeenCalled();

		document.querySelector( '[name="email"]' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'loads for an accessible activation without a preceding pointer event', () => {
		app.init();
		app.handleActivation( {
			type: 'click',
			isTrusted: true,
			target: document.querySelector( '.wp-block-jetpack-contact-form button' ),
		} );

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'replays the first submit button activation after widget binding', async () => {
		const form = document.getElementById( 'loginform' );
		const button = document.createElement( 'button' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		button.type = 'submit';
		button.name = 'wp-submit';
		form.append( button );
		form.addEventListener( 'submit', submit );
		app.init();

		button.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		button.click();
		button.click();

		expect( listener ).toHaveBeenCalledTimes( 1 );
		expect( submit ).not.toHaveBeenCalled();

		document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded' ) );
		await Promise.resolve();

		expect( submit ).toHaveBeenCalledTimes( 1 );
		expect( submit.mock.calls[ 0 ][ 0 ].submitter ).toBe( button );
	} );

	test( 'replays a held submission when the API script fails', async () => {
		const form = document.getElementById( 'loginform' );
		const button = document.createElement( 'button' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		const script = document.createElement( 'script' );
		button.type = 'submit';
		form.append( button );
		form.addEventListener( 'submit', submit );
		app.init();

		button.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		button.click();

		expect( submit ).not.toHaveBeenCalled();

		script.src = 'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit';
		document.head.append( script );
		script.dispatchEvent( new Event( 'error' ) );
		await Promise.resolve();

		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'drops a held submission and releases the form when the API is too slow', async () => {
		jest.useFakeTimers( { doNotFake: [ 'queueMicrotask' ] } );

		const form = document.getElementById( 'loginform' );
		const button = document.createElement( 'button' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		button.type = 'submit';
		form.append( button );
		form.addEventListener( 'submit', submit );

		try {
			app.init();

			button.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
			button.click();
			jest.advanceTimersByTime( 10000 );
			await Promise.resolve();

			// Sending it now would reach the server without a token.
			expect( submit ).not.toHaveBeenCalled();

			// A late API load does not replay it either.
			document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded' ) );
			await Promise.resolve();

			expect( submit ).not.toHaveBeenCalled();

			// The next activation is no longer held.
			button.click();

			expect( submit ).toHaveBeenCalledTimes( 1 );
			expect( listener ).toHaveBeenCalledTimes( 1 );
		} finally {
			jest.useRealTimers();
		}
	} );

	test( 'removes its listeners without relying on AbortSignal', () => {
		const add = jest.spyOn( document, 'addEventListener' );
		const remove = jest.spyOn( document, 'removeEventListener' );

		try {
			app.init();

			const added = add.mock.calls.slice();

			app.destroy();

			expect( added.length ).toBeGreaterThan( 0 );
			expect( added.some( ( call ) => call[ 2 ]?.signal ) ).toBe( false );
			expect( remove ).toHaveBeenCalledTimes( added.length );
			added.forEach( ( [ type, handler, options ] ) => {
				expect( remove ).toHaveBeenCalledWith( type, handler, options );
			} );
		} finally {
			add.mockRestore();
			remove.mockRestore();
		}
	} );

	test( 'stops holding submissions after destroy, even if a listener stays attached', () => {
		const form = document.getElementById( 'loginform' );
		const button = document.createElement( 'button' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		const remove = jest.spyOn( document, 'removeEventListener' ).mockImplementation( () => {} );
		button.type = 'submit';
		form.append( button );
		form.addEventListener( 'submit', submit );

		try {
			app.init();
			app.destroy();
			button.click();

			expect( submit ).toHaveBeenCalledTimes( 1 );
			expect( listener ).not.toHaveBeenCalled();
		} finally {
			remove.mockRestore();
			app.init();
			app.destroy();
		}
	} );

	test( 'ignores errors of other scripts while the API loads', async () => {
		const form = document.getElementById( 'loginform' );
		const button = document.createElement( 'button' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		const script = document.createElement( 'script' );
		button.type = 'submit';
		form.append( button );
		form.addEventListener( 'submit', submit );
		script.src = 'https://example.com/other.js';
		document.head.append( script );
		app.init();

		button.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		button.click();
		script.dispatchEvent( new Event( 'error' ) );
		await Promise.resolve();

		expect( submit ).not.toHaveBeenCalled();
	} );

	test( 'loads when the page itself is shown in a same-origin iframe', () => {
		const parentFrame = document.implementation.createHTMLDocument( 'parent' ).createElement( 'iframe' );

		Object.defineProperty( window, 'frameElement', { value: parentFrame, configurable: true } );

		try {
			app.init();

			document.querySelector( '#loginform input' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

			expect( listener ).toHaveBeenCalledTimes( 1 );
		} finally {
			delete window.frameElement;
		}
	} );

	test( 'ignores a form with only a widget identity field', () => {
		app.init();
		document.body.innerHTML = '<form><input name="email"><input type="hidden" class="h-captcha hcaptcha-widget-id"></form>';

		document.querySelector( 'input' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

		expect( listener ).not.toHaveBeenCalled();
	} );

	test( 'dispatches the event when Tab moves focus into a protected form', () => {
		app.init();

		document.body.dispatchEvent(
			new KeyboardEvent( 'keydown', { bubbles: true, key: 'Tab' } ),
		);
		document.querySelector( '#loginform input' ).focus();

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'ignores programmatic focus without keyboard navigation', () => {
		app.init();

		document.querySelector( '#loginform input' ).focus();

		expect( listener ).not.toHaveBeenCalled();
	} );

	test( 'ignores interaction with an unprotected form', () => {
		app.init();

		document.querySelector( '#unprotected-form input' ).dispatchEvent(
			new Event( 'pointerdown', { bubbles: true } ),
		);

		expect( listener ).not.toHaveBeenCalled();
	} );

	test( 'dispatches the event only once', () => {
		app.init();

		const input = document.querySelector( '#loginform input' );

		input.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );

		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'does not listen when the event name is empty', () => {
		app = new FormInteraction( '' );
		app.init();

		document.querySelector( '#loginform input' ).dispatchEvent(
			new Event( 'pointerdown', { bubbles: true } ),
		);

		expect( listener ).not.toHaveBeenCalled();
	} );

	test( 'Tab keyup clears keyboard navigation, while other keys leave it intact', () => {
		app.keyboardNavigation = true;
		app.handleKeyUp( { key: 'Shift' } );
		expect( app.keyboardNavigation ).toBe( true );

		app.handleKeyUp( { key: 'Tab' } );
		expect( app.keyboardNavigation ).toBe( false );
	} );

	test( 'ignores a target that is not an element', () => {
		app.init();
		app.loadForEvent( { target: document } );

		expect( listener ).not.toHaveBeenCalled();
		expect( wp.hooks.applyFilters ).not.toHaveBeenCalled();
	} );
} );
