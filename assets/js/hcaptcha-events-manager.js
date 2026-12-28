/**
 * Events Manager script file.
 */

/* global jQuery */

/**
 * Events Manager can hold the selected spaces while the visitor fills in the booking form.
 *
 * The server holds them for a visitor who has passed hCaptcha. After that, the visitor can change the tickets
 * and book the held spaces with the same response.
 *
 * @param {jQuery} $ jQuery.
 */
( function( $ ) {
	const formSelector = 'form.em-booking-form';

	// Forms whose spaces are not held until the visitor passes hCaptcha.
	const waiting = new WeakSet();

	// Forms for which this script has repeated the request with a response.
	const repeated = new WeakSet();

	// Forms that have to open a challenge, but their widget is not rendered yet.
	const unrendered = new WeakSet();

	// Forms to be submitted after the server answers. The value is true when the form goes to the server.
	const submissions = new WeakMap();

	/**
	 * Get the hCaptcha response of the form.
	 *
	 * @param {HTMLFormElement} form Booking form.
	 * @return {string} Response.
	 */
	const getResponse = ( form ) => form.querySelector( '[name="h-captcha-response"]' )?.value ?? '';

	/**
	 * Ask the server to hold the spaces of the visitor who has just passed hCaptcha.
	 *
	 * @param {HTMLFormElement} form Booking form.
	 */
	const requestHold = ( form ) => {
		if ( ! waiting.has( form ) || ! getResponse( form ) ) {
			return;
		}

		waiting.delete( form );
		repeated.add( form );
		form.dispatchEvent( new CustomEvent( 'em_booking_form_updated' ) );
	};

	/**
	 * Open a challenge if the visitor is not expected to click the widget.
	 *
	 * @param {HTMLFormElement} form Booking form.
	 */
	const openChallenge = ( form ) => {
		const widget = form.querySelector( '.h-captcha' );

		unrendered.delete( form );

		if ( widget?.dataset.size !== 'invisible' && widget?.dataset.force !== 'true' ) {
			return;
		}

		const id = window.hCaptchaGetWidgetId?.( widget );

		if ( ! id ) {
			unrendered.add( form );

			return;
		}

		window.hcaptcha.execute( id, { async: true } )
			.then( () => requestHold( form ) )
			// The visitor has closed the challenge. The spaces can be booked without a hold.
			.catch( () => {} );
	};

	/**
	 * Continue after the server has checked whether the visitor has passed hCaptcha.
	 *
	 * @param {HTMLFormElement} form       Booking form.
	 * @param {string}          status     How the check has ended: 'required', 'refused' or 'verified'.
	 * @param {boolean}         isRepeated Whether this script has repeated the request with a response.
	 */
	const handleStatus = ( form, status, isRepeated ) => {
		if ( status === 'refused' ) {
			window.hCaptchaReset?.( form );
		}

		if ( status !== 'required' ) {
			// The server has used the timing token.
			window.hCaptchaFST?.getToken?.();
		}

		if ( status === 'verified' ) {
			return;
		}

		waiting.add( form );

		// Another response could be refused again and again. The submission asks for a response itself.
		if ( isRepeated || submissions.has( form ) ) {
			return;
		}

		// The visitor could have passed hCaptcha during the request.
		if ( getResponse( form ) ) {
			requestHold( form );
		} else {
			openChallenge( form );
		}
	};

	/**
	 * Handle the answer of the server to the selection of tickets.
	 *
	 * @param {CustomEvent} event Event.
	 */
	const onSummaryUpdated = ( event ) => {
		const form = event.target;

		if ( ! form.matches( formSelector ) ) {
			return;
		}

		const status = event.detail?.response?.querySelector( '.hcaptcha-events-manager-hold' )?.value;
		const isRepeated = repeated.delete( form );

		waiting.delete( form );
		unrendered.delete( form );

		// There is no status if the spaces are already held, nothing is selected, or spaces are never held.
		if ( status ) {
			handleStatus( form, status, isRepeated );
		}
	};

	/**
	 * Stop waiting for a hold when the visitor books the spaces.
	 *
	 * @param {MouseEvent} event Event.
	 */
	const onClick = ( event ) => {
		const button = event.target instanceof Element ? event.target.closest( 'button, input' ) : null;

		if ( button?.type === 'submit' && button.form ) {
			waiting.delete( button.form );
		}
	};

	/**
	 * Submit the form after the server answers about the hold.
	 *
	 * Otherwise, both requests use the same response, and the booking does not take the held spaces.
	 *
	 * @param {SubmitEvent} event Event.
	 */
	const onSubmit = async ( event ) => {
		const form = event.target;

		if ( ! form.matches( formSelector ) || ! form.em_summary_running || submissions.get( form ) ) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		if ( submissions.has( form ) ) {
			return;
		}

		submissions.set( form, false );

		const submitter = event.submitter ?? form.querySelector( '.em-form-submit' );

		// Events Manager sends one more request if the tickets have changed during this one.
		for ( let i = 0; form.em_summary_running && i < 3; i++ ) {
			await Promise.resolve( form.em_summary_running ).catch( () => {} );
		}

		submissions.set( form, true );
		submitter?.click();
		submissions.delete( form );
	};

	window.addEventListener( 'click', onClick, true );
	window.addEventListener( 'submit', onSubmit, true );
	document.addEventListener( 'em_booking_summary_updated', onSummaryUpdated );
	document.addEventListener( 'hCaptchaSubmitted', () => {
		document.querySelectorAll( formSelector ).forEach( requestHold );
	} );
	document.addEventListener( 'hCaptchaAfterBindEvents', () => {
		[ ...document.querySelectorAll( formSelector ) ].filter( ( form ) => unrendered.has( form ) ).forEach( openChallenge );
	} );

	$( document ).on( 'em_booking_ajax_complete', function( event, response, status, bookingForm ) {
		if ( ! bookingForm?.matches( formSelector ) ) {
			return;
		}

		window.hCaptchaBindEvents();

		if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
			window.hCaptchaFST.getToken();
		}
	} );
}( jQuery ) );
