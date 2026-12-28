import HCaptcha from '../../../src/js/hcaptcha/hcaptcha';

describe( 'Submission after a challenge', () => {
	let app;
	let callbacks;
	let renderParams;

	beforeEach( () => {
		app = new HCaptcha();
		callbacks = [];
		global.wp = { hooks: { applyFilters: ( hook, value ) => value } };
		global.HCaptchaMainObject = { params: '{"size":"invisible"}' };
		global.hcaptcha = {
			render: ( widget, params ) => {
				renderParams = params;

				return String( callbacks.push( params.callback ) );
			},
			execute: jest.fn(),
		};
		jest.spyOn( app, 'observeDarkMode' ).mockImplementation( () => {} );
		jest.spyOn( app, 'observePasswordManagers' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
		delete global.wp;
		delete global.HCaptchaMainObject;
		delete global.hcaptcha;
		jest.restoreAllMocks();
	} );

	const mount = ( size = 'invisible', force = false ) => {
		const form = document.createElement( 'form' );
		form.innerHTML = `
			<div class="h-captcha" data-size="${ size }" data-force="${ force }"></div>
			<button type="submit">Submit</button>`;
		document.body.append( form );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		form.addEventListener( 'submit', submit );
		const widget = form.querySelector( '.h-captcha' );
		app.bindEvents( widget );
		return { form, widget, button: form.querySelector( 'button' ), submit, solve: callbacks.at( -1 ) };
	};

	test.each( [ 'normal', 'compact' ] )( 'submits a locally invisible widget with a %s site default', ( size ) => {
		global.HCaptchaMainObject.params = JSON.stringify( { size } );
		const { button, submit, solve } = mount();
		button.click();
		solve( 'token' );
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'a cancelled native submission leaves the button available for retry', () => {
		const { button, submit, solve } = mount();
		button.click();
		solve( 'first' );
		expect( button.disabled ).toBe( false );
		button.click();
		solve( 'second' );
		expect( submit ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'solving a Force widget manually after an AJAX failure does not resubmit', () => {
		global.HCaptchaMainObject.params = '{"size":"normal"}';
		const { button, submit, solve } = mount( 'normal', true );
		button.click();
		solve( 'initial' );
		solve( 'manual' );
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [
		[ 'close-callback', 'invisible', false ],
		[ 'chalexpired-callback', 'invisible', false ],
		[ 'close-callback', 'normal', true ],
	] )( 'a challenge left with %s cancels the submission of a form with %s size', ( callback, size, force ) => {
		const { button, submit, solve } = mount( size, force );
		button.click();
		renderParams[ callback ]?.();
		// Another action, for example, an upload, gets a response of the same widget.
		solve( 'upload' );
		expect( submit ).not.toHaveBeenCalled();
		button.click();
		solve( 'token' );
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [ true, false ] )( 'honors a disabled submitter, disabled via fieldset %s', ( viaFieldset ) => {
		const { form, button, submit, solve } = mount();
		const fieldset = document.createElement( 'fieldset' );
		form.append( fieldset );
		fieldset.append( button );
		button.click();
		( viaFieldset ? fieldset : button ).disabled = true;
		solve( 'token' );
		expect( submit ).not.toHaveBeenCalled();
	} );

	test.each( [
		[ 0, 'sends', 1 ],
		[ 1000, 'does not send', 0 ],
	] )( 'a button disabled %i ms after the click %s the form', ( delay, result, times ) => {
		jest.useFakeTimers();
		const { form, button, submit, solve } = mount();
		form.addEventListener( 'click', () => setTimeout( () => {
			button.disabled = true;
		}, delay ), true );
		button.click();
		jest.advanceTimersByTime( 2000 );
		expect( button.disabled ).toBe( true );
		solve( 'token' );
		jest.useRealTimers();
		expect( submit ).toHaveBeenCalledTimes( times );
	} );

	test( 'returns a reused Force button to native submission after switching to normal', () => {
		const { widget, button, submit } = mount( 'normal', true );
		widget.dataset.force = 'false';
		app.bindEvents( widget );
		button.click();
		expect( submit ).toHaveBeenCalledTimes( 1 );
		expect( global.hcaptcha.execute ).not.toHaveBeenCalled();
	} );

	test( 'a second scripted activation of an untyped button sends corrected data', () => {
		const { form, widget, button, solve, submit } = mount();
		button.removeAttribute( 'type' );
		const required = document.createElement( 'input' );
		required.required = true;
		form.prepend( required );
		button.click();
		widget.innerHTML = '<textarea name="h-captcha-response">token</textarea>';
		solve( 'token' );
		expect( submit ).not.toHaveBeenCalled();
		required.value = 'valid';
		button.click();
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'an explicit form owner takes priority over an enclosing form', () => {
		const first = mount();
		const second = mount();
		first.form.id = 'owner';
		first.button.setAttribute( 'form', first.form.id );
		second.form.prepend( first.button );
		app.bindEvents();
		first.button.click();
		callbacks[ 2 ]( 'token' );
		expect( first.submit ).toHaveBeenCalledTimes( 1 );
		expect( second.submit ).not.toHaveBeenCalled();
	} );

	test( 'finds the form of a button that the HTML parser placed outside of it', () => {
		const { form, button, solve } = mount();
		const clicked = jest.fn();
		document.body.append( button );
		button.addEventListener( 'click', clicked );
		// JSDOM does not keep the owner set by the parser.
		Object.defineProperty( button, 'form', { value: form } );
		Object.defineProperty( form, 'elements', { value: [ button ] } );
		app.bindEvents();
		button.click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( clicked ).not.toHaveBeenCalled();
		( callbacks.at( -1 ) ?? solve )( 'token' );
		expect( clicked ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'an unknown form owner does not detach a button from the enclosing form', () => {
		const { form, button } = mount();
		const clicked = jest.fn();
		button.type = 'button';
		button.className = 'ff-btn';
		button.setAttribute( 'form', 'missing' );
		button.addEventListener( 'click', clicked );
		app.bindEvents( form.querySelector( '.h-captcha' ) );
		button.click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( clicked ).not.toHaveBeenCalled();
		callbacks.at( -1 )( 'token' );
		expect( clicked ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'a button moved out of the form does not send it', () => {
		const { button, solve } = mount();
		const clicked = jest.fn();
		button.addEventListener( 'click', clicked );
		button.click();
		document.body.append( button );
		solve( 'token' );
		expect( clicked ).not.toHaveBeenCalled();
	} );

	test( 'a solved Force widget submits an HTML dialog on its first scripted click', () => {
		const { form, widget, submit, button } = mount( 'normal', true );
		form.method = 'dialog';
		button.removeAttribute( 'type' );
		widget.innerHTML = '<textarea name="h-captcha-response">token</textarea>';
		button.click();
		expect( submit ).toHaveBeenCalledTimes( 1 );
		expect( submit.mock.calls[ 0 ][ 0 ].submitter ).toBe( button );
	} );

	test.each( [
		[ 'icon', 'button' ],
		[ 'button', 'input' ],
		[ 'link', 'a' ],
	] )( 'Forminator repeater %s controls leave Invisible attached to the submit button', ( type, tag ) => {
		const form = document.createElement( 'form' );
		form.className = 'forminator-custom-form';
		form.innerHTML = `
			<div class="h-captcha" data-size="invisible"></div>
			<button class="forminator-button forminator-button-submit">Send</button>`;
		const controls = [ 'add', 'remove' ].map( ( action ) => {
			const control = document.createElement( tag );
			control.className = `forminator-repeater-action-${ type } forminator-repeater-${ action }`;
			if ( tag === 'input' ) {
				control.type = 'button';
			} else if ( tag === 'a' ) {
				control.href = '#';
			}
			return control;
		} );
		form.prepend( ...controls );
		document.body.append( form );

		// Forminator delegates repeater clicks to the form.
		const received = [];
		form.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			received.push( event.target );
		} );
		app.bindEvents( form.querySelector( '.h-captcha' ) );
		for ( const control of controls ) {
			control.click();
			expect( global.hcaptcha.execute ).not.toHaveBeenCalled();
		}
		expect( received ).toEqual( controls );
		form.querySelector( '.forminator-button-submit' ).click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'an image submitter opens Invisible and submits after the callback', () => {
		const { form, widget, button, submit } = mount();
		button.outerHTML = '<input type="image" class="em-booking-submit" alt="Book">';
		app.bindEvents( widget );
		const image = form.querySelector( 'input[type="image"]' );
		image.click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( submit ).not.toHaveBeenCalled();
		callbacks.at( -1 )( 'token' );
		expect( submit ).toHaveBeenCalledTimes( 1 );
		expect( submit.mock.calls[ 0 ][ 0 ].submitter ).toBe( image );
	} );

	test( 'a Contact Form 7 acceptance label still toggles its checkbox after moving the honeypot', () => {
		const { form } = mount();
		form.innerHTML = '<label><span><input type="checkbox"></span>Agree</label><input id="hcap_hp_demo">';
		delete form.dataset.hpMoved;
		app.moveHP( form );
		const label = form.querySelector( 'label' );
		const consent = form.querySelector( '[type="checkbox"]' );
		expect( label.control ).toBe( consent );
		label.click();
		expect( consent.checked ).toBe( true );
	} );

	test.each( [ 'invisible', 'normal' ] )( 'runs direct and delegated click handlers once for %s', ( size ) => {
		const { form, button, submit, solve } = mount( size, size === 'normal' );
		const direct = jest.fn( () => {
			form.dataset.plan = 'annual';
		} );
		const delegated = jest.fn();
		button.addEventListener( 'click', direct );
		form.addEventListener( 'click', delegated );
		submit.mockImplementation( ( event ) => {
			event.preventDefault();
			expect( form.dataset.plan ).toBe( 'annual' );
		} );
		button.click();
		expect( direct ).not.toHaveBeenCalled();
		solve( 'token' );
		expect( direct ).toHaveBeenCalledTimes( 1 );
		expect( delegated ).toHaveBeenCalledTimes( 1 );
		expect( submit ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'a click handler can cancel the resumed submission', () => {
		const { button, submit, solve } = mount();
		button.addEventListener( 'click', ( event ) => event.preventDefault() );
		button.click();
		solve( 'token' );
		expect( submit ).not.toHaveBeenCalled();
		expect( button.disabled ).toBe( false );
	} );

	test.each( [ true, false ] )( 'resumes on an identical replacement, external %s', ( external ) => {
		const { form, button, submit, solve } = mount();
		if ( external ) {
			form.id = 'order';
			button.setAttribute( 'form', form.id );
			document.body.append( button );
		}
		button.click();
		const copy = button.cloneNode( true );
		button.replaceWith( copy );
		solve( 'token' );
		expect( submit ).toHaveBeenCalledTimes( 1 );
		expect( submit.mock.calls[ 0 ][ 0 ].submitter ).toBe( copy );
		copy.click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'does not guess between two replacement actions', () => {
		const { button, submit, solve } = mount();
		button.click();
		button.replaceWith( button.cloneNode( true ), button.cloneNode( true ) );
		solve( 'token' );
		expect( submit ).not.toHaveBeenCalled();
	} );

	test( 'a pagination button only activates hCaptcha on the last step', () => {
		const { form, widget, button } = mount();
		button.type = 'button';
		for ( const last of [ true, false, true ] ) {
			app.bindSubmitButton( form, last ? button : null, widget );
			button.click();
		}
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 2 );
		expect( callbacks ).toHaveLength( 1 );
	} );

	test( 'the SDM terms form owns the only widget inside a download item', () => {
		document.body.innerHTML = '<div class="sdm_download_item"><form class="sdm-download-form">' +
			'<div class="h-captcha" data-size="invisible"></div><a class="sdm_download sdm_download_with_condition"></a></form></div>';
		app.bindEvents();
		expect( callbacks ).toHaveLength( 1 );
		expect( document.querySelector( 'form' ).dataset.hCaptchaId ).toBeTruthy();
	} );

	test( 'binds an invisible widget to the Fancy 2 download link', () => {
		document.body.innerHTML = '<div class="sdm_fancy2_download_link"><div class="h-captcha" data-size="invisible"></div>' +
			'<a class="sdm_fancy2_download_dl_link" href="#">Download</a></div>';
		app.bindEvents();
		document.querySelector( '.sdm_fancy2_download_dl_link' ).click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledWith( '1', { async: false } );
	} );

	test( 'nested downloads each bind their own challenge once', () => {
		const link = '<div class="sdm_download_link"><div class="h-captcha" data-size="invisible"></div><a class="sdm_download"></a></div>';
		document.body.innerHTML = '<div class="sdm_download_item"><div class="sdm_download_button_box_default">' + link + '</div>' + link + '</div>';
		app.bindEvents();
		expect( callbacks ).toHaveLength( 2 );
		const links = document.querySelectorAll( '.sdm_download' );
		links[ 1 ].click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledWith( '2', { async: false } );
	} );

	test.each( [ 'normal', 'compact' ] )( 'replays the prepared Classified Listing click once in %s size', ( size ) => {
		global.wp.hooks.applyFilters = ( hook, value ) => hook === 'hcaptcha.ajaxSubmitButton' || value;
		const { form, widget, button } = mount( size, true );
		form.id = 'rtcl-post-form';
		widget.innerHTML = '<textarea name="h-captcha-response">token</textarea>';
		const save = jest.fn( ( event ) => event.preventDefault() );
		form.addEventListener( 'click', save );
		button.click();
		expect( save ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [ true, false ] )( 'routes overlapping callbacks to their own forms, reverse order %s', ( reverse ) => {
		const a = mount();
		const b = mount();
		a.button.click();
		b.button.click();
		const [ first, second ] = reverse ? [ b, a ] : [ a, b ];
		first.solve( 'first' );
		expect( first.submit ).toHaveBeenCalledTimes( 1 );
		expect( second.submit ).not.toHaveBeenCalled();
		second.solve( 'second' );
		expect( second.submit ).toHaveBeenCalledTimes( 1 );
		expect( first.submit ).toHaveBeenCalledTimes( 1 );
	} );
} );
