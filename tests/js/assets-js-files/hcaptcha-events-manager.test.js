// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

describe( 'hCaptcha Events Manager', () => {
	let listeners;

	beforeEach( () => {
		jest.resetModules();
		document.body.innerHTML = '<form class="em-booking-form"></form><form class="other-form"></form>';
		global.jQuery = $;
		window.hCaptchaBindEvents = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		listeners = [];

		for ( const target of [ window, document ] ) {
			const addEventListener = target.addEventListener;

			jest.spyOn( target, 'addEventListener' ).mockImplementation( ( ...args ) => {
				listeners.push( [ target, args ] );
				addEventListener.apply( target, args );
			} );
		}

		require( '../../../assets/js/hcaptcha-events-manager.js' );

		window.addEventListener.mockRestore();
		document.addEventListener.mockRestore();
	} );

	afterEach( () => {
		listeners.forEach( ( [ target, args ] ) => target.removeEventListener( ...args ) );
		$( document ).off( 'em_booking_ajax_complete' );
		delete window.hcaptcha;
		delete window.hCaptchaGetWidgetId;
		delete window.hCaptchaReset;
		delete window.hCaptchaBindEvents;
		delete window.hCaptchaFST;
		delete global.jQuery;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'refreshes hCaptcha and FST after a booking AJAX request', () => {
		const bookingForm = document.querySelector( '.em-booking-form' );

		$( document ).trigger( 'em_booking_ajax_complete', [ null, null, bookingForm ] );

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	/**
	 * Create a booking form with a widget.
	 *
	 * @param {Object} data Data attributes of the widget.
	 * @return {{form: HTMLFormElement, response: HTMLTextAreaElement, button: HTMLInputElement, requests: string[]}} Form and responses sent with the selection of tickets.
	 */
	const createForm = ( data = {} ) => {
		const form = document.querySelector( '.em-booking-form' );

		form.innerHTML = '<div class="h-captcha"><textarea name="h-captcha-response"></textarea></div>' +
			'<input type="submit" class="em-form-submit" value="Book">';
		Object.assign( form.querySelector( '.h-captcha' ).dataset, data );

		const response = form.querySelector( 'textarea' );
		const requests = [];

		// The native script sends the form to the server.
		form.addEventListener( 'em_booking_form_updated', () => requests.push( response.value ) );
		window.hCaptchaReset = jest.fn( () => {
			response.value = '';
		} );

		return { form, response, button: form.querySelector( '.em-form-submit' ), requests };
	};

	/**
	 * Imitate the answer of the server to the selection of tickets.
	 *
	 * @param {HTMLFormElement} form   Booking form.
	 * @param {string}          status Status of the hCaptcha check. Empty if there was no check.
	 */
	const answer = ( form, status ) => {
		const html = status ? `<input type="hidden" class="hcaptcha-events-manager-hold" value="${ status }">` : '';

		form.dispatchEvent( new CustomEvent( 'em_booking_summary_updated', {
			bubbles: true,
			detail: { response: new DOMParser().parseFromString( `<main>${ html }</main>`, 'text/html' ) },
		} ) );
	};

	const solve = ( response, token = 'token' ) => {
		response.value = token;
		document.dispatchEvent( new CustomEvent( 'hCaptchaSubmitted', { detail: { token } } ) );
	};

	const flush = async () => {
		for ( let i = 0; i < 10; i++ ) {
			await Promise.resolve();
		}
	};

	test( 'requests a hold after the visitor solves a visible widget', () => {
		const { form, response, requests } = createForm();

		// Nothing waits for a hold.
		solve( response, 'early' );
		answer( form, '' );
		expect( requests ).toEqual( [] );

		response.value = '';
		answer( form, 'required' );
		expect( requests ).toEqual( [] );
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();

		solve( response );
		expect( requests ).toEqual( [ 'token' ] );

		// The response stays in the form for the booking. The timing token is used.
		answer( form, 'verified' );
		expect( response.value ).toBe( 'token' );
		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );

		// The visitor changes the held tickets, and solves the widget again when the response expires.
		answer( form, '' );
		solve( response, 'another' );
		expect( requests ).toEqual( [ 'token' ] );
	} );

	test( 'requests a hold at once if the widget was solved during the request', () => {
		const { form, response, requests } = createForm();

		solve( response );
		answer( form, 'required' );
		expect( requests ).toEqual( [ 'token' ] );

		// Do not repeat it endlessly.
		answer( form, 'required' );
		expect( requests ).toEqual( [ 'token' ] );
	} );

	test.each( [
		[ 'Invisible', { size: 'invisible' } ],
		[ 'Force', { size: 'normal', force: 'true' } ],
	] )( 'opens a challenge for a hold with %s', async ( name, data ) => {
		const { form, response, requests } = createForm( data );
		let id = '';

		window.hCaptchaGetWidgetId = jest.fn( () => id );
		window.hcaptcha = {
			execute: jest.fn( async () => {
				solve( response );

				return { response: 'token' };
			} ),
		};

		// The hCaptcha API is not loaded yet.
		answer( form, 'required' );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();

		id = 'widget';
		document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );
		document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );
		await flush();
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledWith( 'widget', { async: true } );
		expect( requests ).toEqual( [ 'token' ] );

		// A refused response is not replaced with another one until the visitor changes the tickets.
		answer( form, 'refused' );
		await flush();
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );

		answer( form, 'required' );
		await flush();
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 2 );
		expect( requests ).toEqual( [ 'token', 'token' ] );
	} );

	test( 'does not hold spaces if the visitor closes the challenge', async () => {
		const { form, response, button, requests } = createForm( { size: 'invisible' } );

		window.hCaptchaGetWidgetId = () => 'widget';
		window.hcaptcha = { execute: jest.fn( () => Promise.reject( new Error( 'challenge-closed' ) ) ) };

		answer( form, 'required' );
		await flush();
		expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( requests ).toEqual( [] );

		// The response of the submission is for the booking.
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );
		button.click();
		solve( response );
		expect( requests ).toEqual( [] );
	} );

	test( 'submits the form after the answer about the hold', async () => {
		const { form, response, button, requests } = createForm();
		const submit = jest.fn( ( event ) => event.preventDefault() );
		const finish = [];
		const startRequest = () => new Promise( ( resolve ) => {
			finish.push( resolve );
		} );

		form.addEventListener( 'submit', submit );
		response.value = 'token';
		form.em_summary_running = startRequest();

		button.click();
		button.click();
		await flush();
		expect( submit ).not.toHaveBeenCalled();

		// Tickets have changed during the first request.
		form.em_summary_running = startRequest();
		finish[ 0 ]();
		await flush();
		expect( submit ).not.toHaveBeenCalled();

		answer( form, 'refused' );
		form.em_summary_running = null;
		finish[ 1 ]();
		await flush();
		expect( submit ).toHaveBeenCalledTimes( 1 );

		// The submission gets the next response itself.
		solve( response );
		expect( requests ).toEqual( [] );

		button.click();
		expect( submit ).toHaveBeenCalledTimes( 2 );
	} );

	test.each( [
		[ 'a request that never ends', () => Promise.resolve() ],
		[ 'a failed request', () => Promise.reject( new Error( 'network' ) ) ],
	] )( 'submits the form in spite of %s', async ( name, startRequest ) => {
		const { form, button } = createForm();
		const submit = jest.fn( ( event ) => event.preventDefault() );

		form.addEventListener( 'submit', submit );
		form.em_summary_running = startRequest();
		button.click();
		await flush();
		await flush();
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'ignores other forms', () => {
		const otherForm = document.querySelector( '.other-form' );
		const submit = jest.fn( ( event ) => event.preventDefault() );

		otherForm.innerHTML = '<textarea name="h-captcha-response">token</textarea><button>Send</button>';
		otherForm.em_summary_running = Promise.resolve();
		otherForm.addEventListener( 'submit', submit );
		otherForm.addEventListener( 'em_booking_form_updated', submit );
		answer( otherForm, 'required' );
		otherForm.querySelector( 'button' ).click();
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'ignores unrelated AJAX events', () => {
		const otherForm = document.querySelector( '.other-form' );

		$( document ).trigger( 'em_booking_ajax_complete', [ null, null, otherForm ] );
		$( document ).trigger( 'em_booking_ajax_complete', [ null, null, null ] );

		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'refreshes hCaptcha when FST is disabled', () => {
		const bookingForm = document.querySelector( '.em-booking-form' );

		delete window.hCaptchaFST;

		expect( () => {
			$( document ).trigger( 'em_booking_ajax_complete', [ null, null, bookingForm ] );
		} ).not.toThrow();
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );
} );
