import { createHooks } from '@wordpress/hooks';
import $ from 'jquery';
import HCaptcha from '../../../src/js/hcaptcha/hcaptcha';

describe( 'form uploads', () => {
	let prefilter;
	const { open, send: originalSend } = XMLHttpRequest.prototype;
	const originalFetch = window.fetch;
	let sent;
	let fetched;

	// The request body as the browser gets it.
	const getBody = ( transport, call = 0 ) => transport.mock.calls[ call ][ 0 ];

	// Wait until an upload has nothing more to do.
	const flush = () => new Promise( ( resolve ) => window.setTimeout( resolve ) );

	beforeEach( () => {
		jest.resetModules();
		global.jQuery = $;
		window.wp = { hooks: createHooks() };
		window.hCaptcha = new HCaptcha();
		window.hcaptcha = {
			render: jest.fn( () => 'file-widget' ),
			execute: jest.fn().mockResolvedValue( { response: 'file-response' } ),
			remove: jest.fn(),
		};
		sent = jest.fn();
		fetched = jest.fn().mockResolvedValue( { status: 200 } );
		window.fetch = fetched;
		XMLHttpRequest.prototype.send = sent;
		jest.spyOn( $, 'ajaxPrefilter' ).mockImplementation( ( callback ) => {
			prefilter = callback;
		} );
		require( '../../../assets/js/hcaptcha-form-upload.js' );
	} );

	afterEach( () => {
		jest.restoreAllMocks();
		XMLHttpRequest.prototype.open = open;
		XMLHttpRequest.prototype.send = originalSend;
		window.fetch = originalFetch;
		$( document ).off( 'submit' );
		document.body.innerHTML = '';
		delete global.jQuery;
		delete window.hCaptcha;
		delete window.hCaptchaFST;
		delete window.hcaptcha;
		delete window.wp;
	} );

	test( 'opens the challenge only for chatbot ticket creation and preserves the ticket data', async () => {
		document.body.innerHTML = '<form id="hcaptcha-wpsc-chatbot" hidden><input name="hcaptcha_support_candy_new_topic_nonce" value="proof"><button></button></form>';
		const form = document.querySelector( 'form' );
		const request = $.Deferred();
		const options = { xhr: () => ( { send: sent } ) };
		window.hCaptchaFST = { getToken: jest.fn() };
		prefilter( options, { data: { action: 'wpsc_chatbot_create_ticket' } }, request );
		options.xhr().send( 'user_name=Joe&action=wpsc_chatbot_create_ticket' );
		await flush();
		expect( form.hidden ).toBe( false );
		const body = new URLSearchParams( sent.mock.calls[ 0 ][ 0 ] );
		expect( body.get( 'hcaptcha_support_candy_new_topic_nonce' ) ).toBe( 'proof' );
		expect( body.get( 'user_name' ) ).toBe( 'Joe' );
		request.resolve();
		expect( form.hidden ).toBe( true );
		await flush();
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	describe( 'messages of the chatbot', () => {
		const message = 'action=wpsc_chatbot_send_message&message=Yes';
		let dialog;
		let request;
		let options;

		// Send a message as the chatbot does.
		const sendMessage = ( overrides = {} ) => {
			request = $.Deferred();
			request.abort = jest.fn( () => request.reject() );
			options = { timeout: 45000, xhr: () => ( { send: sent } ), ...overrides };
			prefilter( options, { data: { action: 'wpsc_chatbot_send_message' } }, request );
			options.xhr().send( message );
		};

		const solve = () => {
			dialog.querySelector( 'textarea' ).value = 'chat-response';
		};

		beforeEach( () => {
			jest.useFakeTimers();
			document.body.innerHTML = `
				<form id="hcaptcha-wpsc-chatbot" hidden>
					<h-captcha class="h-captcha"><textarea name="h-captcha-response"></textarea></h-captcha>
					<input name="hcaptcha-widget-id" value="signed">
					<input name="hcaptcha_support_candy_new_topic_nonce" value="proof">
					<button type="button"></button>
				</form>`;
			dialog = document.querySelector( 'form' );
			document.cookie = 'hcaptcha_support_candy_chat=1';
		} );

		afterEach( () => {
			jest.useRealTimers();
			document.cookie = 'hcaptcha_support_candy_chat=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
		} );

		test( 'opens the challenge when the chatbot has offered a ticket', async () => {
			sendMessage();
			await jest.advanceTimersByTimeAsync( 1000 );
			expect( dialog.hidden ).toBe( false );
			expect( sent ).not.toHaveBeenCalled();
			// The visitor needs time for the challenge.
			expect( options.timeout ).toBeGreaterThan( 120000 );

			solve();
			await jest.advanceTimersByTimeAsync( 1000 );
			expect( dialog.hidden ).toBe( true );
			expect( sent ).toHaveBeenCalledTimes( 1 );
			expect( Object.fromEntries( new URLSearchParams( getBody( sent ) ) ) ).toMatchObject( {
				action: 'wpsc_chatbot_send_message',
				message: 'Yes',
				'h-captcha-response': 'chat-response',
				'hcaptcha-widget-id': 'signed',
				hcaptcha_support_candy_new_topic_nonce: 'proof',
			} );
			expect( request.abort ).not.toHaveBeenCalled();
		} );

		test.each( [
			[ 'the visitor cancels the challenge', () => dialog.querySelector( 'button' ).click() ],
			[ 'the visitor does nothing', () => jest.setSystemTime( Date.now() + 121000 ) ],
		] )( 'sends the message without a response when %s', async ( reason, act ) => {
			sendMessage();
			await jest.advanceTimersByTimeAsync( 1000 );
			act();
			await jest.advanceTimersByTimeAsync( 1000 );
			expect( dialog.hidden ).toBe( true );
			expect( sent.mock.calls ).toEqual( [ [ message ] ] );
			expect( request.abort ).not.toHaveBeenCalled();

			// The next message opens the challenge again.
			request.resolve();
			sendMessage();
			await jest.advanceTimersByTimeAsync( 1000 );
			expect( dialog.hidden ).toBe( false );
		} );

		test.each( [
			[ 'there is no offer', () => {
				document.cookie = 'hcaptcha_support_candy_chat=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
			}, {} ],
			[ 'the form is not protected', () => dialog.remove(), {} ],
			[ 'the request goes to another site', () => {}, { crossDomain: true } ],
		] )( 'does not touch the message when %s', ( reason, prepare, overrides ) => {
			prepare();
			sendMessage( overrides );
			expect( dialog.hidden ).toBe( true );
			expect( sent.mock.calls ).toEqual( [ [ message ] ] );
			expect( options.timeout ).toBe( 45000 );
		} );

		test( 'does not send a message after its time is over', async () => {
			sendMessage();
			await jest.advanceTimersByTimeAsync( 1000 );
			request.abort();
			solve();
			await jest.advanceTimersByTimeAsync( 1000 );
			expect( dialog.hidden ).toBe( true );
			expect( sent ).not.toHaveBeenCalled();
		} );
	} );

	test( 'aborts a ticket of the chatbot when the visitor cancels the challenge', async () => {
		document.body.innerHTML = `
			<form id="hcaptcha-wpsc-chatbot" hidden>
				<h-captcha class="h-captcha"><textarea name="h-captcha-response"></textarea></h-captcha>
				<button type="button"></button>
			</form>`;
		const dialog = document.querySelector( 'form' );
		const request = $.Deferred();
		request.abort = jest.fn( () => request.reject() );
		const options = { timeout: 45000, xhr: () => ( { send: sent } ) };
		prefilter( options, { data: { action: 'wpsc_chatbot_create_ticket' } }, request );
		options.xhr().send( 'action=wpsc_chatbot_create_ticket' );
		await flush();
		expect( dialog.hidden ).toBe( false );
		dialog.querySelector( 'button' ).click();
		expect( request.abort ).toHaveBeenCalledTimes( 1 );
		expect( dialog.hidden ).toBe( true );
		expect( options.timeout ).toBe( 45000 );
		expect( sent ).not.toHaveBeenCalled();
	} );

	test.each( [
		[ 'action=wpforms_upload_chunk_init&form_id=6' ],
		[ Object.entries( { action: 'upload-attachment', post_id: 'wpforms-6-field-9' } ) ],
	] )( 'leaves the timing token to the form after a file: %s', async ( fields ) => {
		document.body.innerHTML = '<form id="wpforms-form-6"><h-captcha class="h-captcha"></h-captcha><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_wpforms_nonce" value="proof"><input name="hcap_fst_token" value="timing"></form>';
		window.hCaptchaFST = { getToken: jest.fn(), runWhenReady: jest.fn().mockResolvedValue( true ) };
		let data = fields;
		if ( Array.isArray( fields ) ) {
			data = new FormData();
			fields.forEach( ( [ name, value ] ) => data.set( name, value ) );
		}
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', Array.isArray( fields ) ? '/wp-admin/async-upload.php' : '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		await flush();
		expect( new URLSearchParams( getBody( sent ) ).get( 'hcap_fst_token' ) ).toBe( 'timing' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
		await flush();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'uses the Fluent Forms upload form identity', async () => {
		document.body.innerHTML = '<form class="frm-fluent-form" data-form_id="2"><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_fluentform_nonce" value="proof"><h-captcha class="h-captcha"><textarea name="h-captcha-response">form-response</textarea></h-captcha></form>';
		// Fluent Forms adds all fields of the form to its upload.
		const data = new FormData( document.querySelector( 'form' ) );
		data.set( 'action', 'fluentform_file_upload' );
		data.set( 'formId', '2' );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		await flush();
		expect( getBody( sent ).get( 'hcaptcha_fluentform_nonce' ) ).toBe( 'proof' );
		expect( getBody( sent ).getAll( 'h-captcha-response' ) ).toEqual( [ 'file-response' ] );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );

	test.each( [ 'create_order', 'create_subscription', 'subscription_processor_create' ] )( 'gives native WPForms PayPal %s its own proof', async ( action ) => {
		document.body.innerHTML = '<form id="wpforms-form-6"><h-captcha class="h-captcha"><textarea name="h-captcha-response">final-form-response</textarea></h-captcha><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_wpforms_nonce" value="proof"><input name="hcap_fst_token" value="timing"><input name="wpforms[id]" value="6"></form>';
		const body = new FormData( document.querySelector( 'form' ) );
		body.set( 'nonce', 'native-payment-nonce' );
		body.set( 'total', '10.00' );
		const result = window.fetch( '/wp-admin/admin-ajax.php?action=wpforms_paypal_commerce_' + action, { method: 'POST', body } );
		expect( fetched ).not.toHaveBeenCalled();
		expect( await result ).toEqual( { status: 200 } );
		const sentBody = fetched.mock.calls[ 0 ][ 1 ].body;
		expect( sentBody.get( 'h-captcha-response' ) ).toBe( 'file-response' );
		expect( sentBody.get( 'nonce' ) ).toBe( 'native-payment-nonce' );
		expect( sentBody.get( 'hcap_fst_token' ) ).toBe( 'timing' );
		expect( sentBody.get( 'wpforms[id]' ) ).toBe( '6' );
		expect( body.get( 'h-captcha-response' ) ).toBe( 'final-form-response' );
		expect( document.querySelector( 'textarea' ).value ).toBe( 'final-form-response' );
	} );

	test( 'leaves exempt and cross-origin WPForms payments to their native fetch', async () => {
		document.body.innerHTML = '<form id="wpforms-form-6"><input name="hcaptcha-widget-id" value="signed"><input name="wpforms[id]" value="6"></form>';
		const body = new FormData( document.querySelector( 'form' ) );
		await window.fetch( '/wp-admin/admin-ajax.php?action=wpforms_paypal_commerce_create_order', { method: 'POST', body } );
		await window.fetch( 'https://other.example/wp-admin/admin-ajax.php?action=wpforms_paypal_commerce_create_order', { method: 'POST', body } );
		expect( fetched ).toHaveBeenCalledTimes( 2 );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
	} );

	test( 'cancels a WPForms PayPal request while its independent challenge is pending', async () => {
		document.body.innerHTML = '<form id="wpforms-form-6"><h-captcha class="h-captcha"></h-captcha><input name="hcaptcha-widget-id" value="signed"><input name="wpforms[id]" value="6"></form>';
		window.hcaptcha.execute.mockReturnValue( new Promise( () => {} ) );
		const controller = new AbortController();
		const result = window.fetch( '/wp-admin/admin-ajax.php?action=wpforms_paypal_commerce_create_order', { method: 'POST', body: new FormData( document.querySelector( 'form' ) ), signal: controller.signal } );
		controller.abort();
		await expect( result ).rejects.toHaveProperty( 'name', 'AbortError' );
		expect( fetched ).not.toHaveBeenCalled();
	} );

	test( 'includes the owning WPForms proof on Rich Text uploads', async () => {
		document.body.innerHTML = '<form id="wpforms-form-6"><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_wpforms_nonce" value="proof"></form>';
		const data = new FormData();
		data.set( 'action', 'upload-attachment' );
		data.set( 'post_id', 'wpforms-6-field-9' );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/async-upload.php' );
		xhr.send( data );
		await flush();
		expect( getBody( sent ).get( 'hcaptcha_wpforms_nonce' ) ).toBe( 'proof' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );
	test( 'sends proof on WPForms initialization only', async () => {
		document.body.innerHTML = '<form id="wpforms-form-6"><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_wpforms_nonce" value="proof"></form>';
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( 'action=wpforms_upload_chunk_init&form_id=6&dzuuid=example' );
		await flush();
		const params = new URLSearchParams( sent.mock.calls[ 0 ][ 0 ] );
		expect( params.get( 'hcaptcha_wpforms_nonce' ) ).toBe( 'proof' );
		expect( params.get( 'dzuuid' ) ).toBe( 'example' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );

	test( 'uses the selected Gravity Form for a Plupload request', async () => {
		document.body.innerHTML = `
			<form id="gform_5">
				<input name="hcaptcha-widget-id" value="signed">
				<h-captcha class="h-captcha"><textarea name="h-captcha-response"></textarea></h-captcha>
				<input name="gravity_forms_nonce" value="proof">
				<div class="gform_page"><input type="file" required></div>
				<div class="gform_page" style="display:none"><button type="submit">Submit</button></div>
			</form>`;
		const data = new FormData();
		data.set( 'form_id', '5' );
		data.set( 'field_id', '12' );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/?gf_page=upload_slug' );
		xhr.send( data );
		await flush();
		expect( getBody( sent ).get( 'gravity_forms_nonce' ) ).toBe( 'proof' );
		expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( getBody( sent ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );

	test.each( [ '18', '19' ] )( 'locates the Formidable owner for a Dropzone upload from %s', async ( formId ) => {
		document.body.innerHTML = `
			<form class="frm-show-form"><input name="form_id" value="17"><input name="hcaptcha_formidable_forms_nonce" value="other"></form>
			<form class="frm-show-form">
				<input name="form_id" value="18">
				<input name="hcaptcha-widget-id" value="signed">
				<input name="hcaptcha_formidable_forms_nonce" value="nonce">
				<h-captcha class="h-captcha"><textarea name="h-captcha-response"></textarea></h-captcha>
			</form>`;
		const data = new FormData();
		window.__frmDropzone = { upload: { formID: 19, fieldID: 4, parentFormID: 18 } };
		data.set( 'form_id', formId );
		data.set( 'field_id', '4' );
		data.set( 'action', 'frm_submit_dropzone' );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		await flush();
		delete window.__frmDropzone;
		expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( getBody( sent ).get( 'hcaptcha_formidable_forms_nonce' ) ).toBe( 'nonce' );
		expect( getBody( sent ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );

	describe( 'the same form twice on a page', () => {
		const copy = ( attributes, name ) => `
			<form ${ attributes }>
				<input name="form_id" value="12">
				<button type="button">Choose</button>
				<input type="file">
				<input name="hcaptcha-widget-id" value="signed">
				<h-captcha class="h-captcha"></h-captcha>
				<input id="hcap_hp_${ name }" name="hcap_hp_${ name }" value="">
				<input name="hcap_hp_sig" value="${ name }">
			</form>`;
		const ajax = '/wp-admin/admin-ajax.php';
		const plugins = [
			[ 'Fluent Forms', 'class="frm-fluent-form" data-form_id="12"', ajax, { action: 'fluentform_file_upload', formId: '12' } ],
			[ 'Forminator', 'id="forminator-module-12"', ajax, { action: 'forminator_multiple_file_upload', form_id: '12' } ],
			[ 'Formidable Forms', 'class="frm-show-form"', ajax, { action: 'frm_submit_dropzone', form_id: '12' } ],
			[ 'WPForms', 'id="wpforms-form-12"', '/wp-admin/async-upload.php', { action: 'upload-attachment', post_id: 'wpforms-12-field-3' } ],
			[ 'Gravity Forms', 'id="gform_12"', '/?gf_page=0123456789', { form_id: '12', field_id: '3' } ],
		];

		// Get the honeypot fields that go to the server with a file.
		const uploadFile = async ( form, url, fields ) => {
			// Fluent Forms sends all fields of the form with a file.
			const data = fields.formId ? new FormData( form ) : new FormData();
			Object.entries( fields ).forEach( ( [ name, value ] ) => data.set( name, value ) );
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', url );
			xhr.send( data );
			await flush();
			return Array.from( getBody( sent ) ).filter( ( [ name ] ) => name.startsWith( 'hcap_hp_' ) );
		};

		test.each( plugins )( 'sends the fields of the copy with the file in %s', async ( name, attributes, url, fields ) => {
			document.body.innerHTML = copy( attributes, 'first' ) + copy( attributes, 'second' ) + '<div class="dialog"><button type="button">Crop</button></div>';
			const [ first, second ] = document.forms;
			first.querySelector( 'button' ).click();
			second.querySelector( '[type="file"]' ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
			document.querySelector( '.dialog button' ).click();
			expect( await uploadFile( second, url, fields ) ).toEqual( [ [ 'hcap_hp_second', '' ], [ 'hcap_hp_sig', 'second' ] ] );
		} );

		test.each( [ 'click', 'change', 'drop' ] )( 'follows a %s in a copy', async ( type ) => {
			const [ , attributes, url, fields ] = plugins[ 0 ];
			document.body.innerHTML = copy( attributes, 'first' ) + copy( attributes, 'second' );
			const [ first, second ] = document.forms;
			first.querySelector( 'button' ).click();
			second.querySelector( 'button' ).dispatchEvent( new Event( type, { bubbles: true } ) );
			expect( await uploadFile( second, url, fields ) ).toEqual( [ [ 'hcap_hp_second', '' ], [ 'hcap_hp_sig', 'second' ] ] );
		} );

		test( 'uses the first copy when the visitor has not used any', async () => {
			const [ , attributes, url, fields ] = plugins[ 1 ];
			document.body.innerHTML = '<form><button type="button"></button></form>' + copy( attributes, 'first' ) + copy( attributes, 'second' );
			document.querySelector( 'button' ).click();
			expect( await uploadFile( null, url, fields ) ).toEqual( [ [ 'hcap_hp_first', '' ], [ 'hcap_hp_sig', 'first' ] ] );
		} );
	} );

	test( 'attaches Quform proof before the upload request', async () => {
		document.body.innerHTML = `
			<form id="quform-form-first"><input name="quform_form_id" value="9"><input name="hcaptcha-widget-id" value="other"></form>
			<form id="quform-form-second">
				<input name="quform_form_id" value="9">
				<input name="hcaptcha-widget-id" value="signed">
				<input name="hcaptcha_quform_nonce" value="nonce">
				<h-captcha class="h-captcha"><textarea name="h-captcha-response">form-response</textarea></h-captcha>
			</form>`;
		const data = new FormData();
		data.set( 'quform_ajax_uploading', '1' );
		data.set( 'quform_form_id', '9' );
		data.set( 'quform_form_uid', 'second' );
		const request = $.Deferred();
		const send = jest.fn();
		const options = { processData: false, data, xhr: () => ( { send } ) };
		prefilter( options );
		options.beforeSend( request, options );
		options.xhr().send( data );
		await flush();
		expect( getBody( send ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( getBody( send ).get( 'hcaptcha_quform_nonce' ) ).toBe( 'nonce' );
		expect( getBody( send ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		request.resolve();
	} );

	describe( 'page change of a Quform form without AJAX', () => {
		let form;
		let submissions;

		// Record a submission as the server gets it.
		const onSubmit = ( event ) => {
			if ( ! event.defaultPrevented ) {
				const data = new FormData( form, event.submitter );
				submissions.push( [ data.get( 'quform_submit' ), data.getAll( 'h-captcha-response' ).pop() ] );
			}
			event.preventDefault();
		};

		const chooseFile = () => {
			Object.defineProperty( form.querySelector( '[type="file"]' ), 'files', { value: [ new File( [ 'a' ], 'a.txt' ) ] } );
		};

		const openLastPage = () => {
			form.querySelectorAll( '.quform-element-page' ).forEach( ( page ) => page.classList.toggle( 'quform-current-page' ) );
		};

		const press = ( button ) => form.querySelector( '.quform-' + button ).click();

		beforeEach( () => {
			document.body.innerHTML = `
				<form class="quform-form">
					<div class="quform-element-page quform-first-page quform-current-page">
						<input type="file" name="quform_9_1[]">
						<button class="quform-next" name="quform_submit" value="submit"></button>
					</div>
					<div class="quform-element-page quform-last-page">
						<h-captcha class="h-captcha"><textarea name="h-captcha-response">form-response</textarea></h-captcha>
						<button class="quform-back" name="quform_submit" value="back"></button>
						<button class="quform-submit" name="quform_submit" value="submit"></button>
					</div>
				</form>`;
			form = document.querySelector( 'form' );
			submissions = [];
			window.addEventListener( 'submit', onSubmit );
		} );

		afterEach( () => {
			window.removeEventListener( 'submit', onSubmit );
		} );

		test.each( [
			[ 'next', 'submit', true ],
			[ 'back', 'back', true ],
			[ 'back', 'back', false ],
		] )( 'gives the files a response of their own: %s, %s, requestSubmit %s', async ( button, action, isSupported ) => {
			if ( ! isSupported ) {
				form.requestSubmit = undefined;
			}
			if ( button === 'back' ) {
				openLastPage();
			}
			chooseFile();
			press( button );
			expect( submissions ).toEqual( [] );
			await flush();
			expect( submissions ).toEqual( [ [ action, 'file-response' ] ] );
			// The visitor can return to this page and submit the form.
			await flush();
			expect( new FormData( form ).getAll( 'h-captcha-response' ) ).toEqual( [ 'form-response' ] );
			expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		} );

		test( 'gives the files a response when a choice changes the page', async () => {
			chooseFile();
			$( form ).trigger( 'submit' );
			await flush();
			expect( submissions ).toEqual( [ [ null, 'file-response' ] ] );
		} );

		test.each( [
			[ 'no file', () => {}, 'next' ],
			[ 'the last page', () => {
				openLastPage();
				chooseFile();
			}, 'submit' ],
			[ 'an exempt form', () => {
				chooseFile();
				form.querySelector( 'h-captcha' ).outerHTML = '<input name="h-captcha-response" value="form-response">';
			}, 'next' ],
		] )( 'does not open a challenge for %s', async ( reason, prepare, button ) => {
			prepare();
			press( button );
			expect( submissions ).toEqual( [ [ 'submit', 'form-response' ] ] );
			await flush();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
		} );

		test( 'leaves a form with AJAX to Quform', async () => {
			$( form ).on( 'submit', ( event ) => event.preventDefault() );
			chooseFile();
			press( 'next' );
			await flush();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
			expect( submissions ).toEqual( [] );
		} );

		test( 'keeps the page when the visitor closes the challenge', async () => {
			window.hcaptcha.execute.mockRejectedValueOnce( 'challenge-closed' );
			chooseFile();
			press( 'next' );
			await flush();
			expect( submissions ).toEqual( [] );
			press( 'next' );
			await flush();
			expect( submissions ).toEqual( [ [ 'submit', 'file-response' ] ] );
		} );

		test( 'lets the server answer when hCaptcha fails', async () => {
			window.hcaptcha.execute.mockRejectedValueOnce( 'network-error' );
			chooseFile();
			press( 'next' );
			await flush();
			expect( submissions ).toEqual( [ [ 'submit', '' ] ] );
		} );

		test( 'opens one challenge for a double click', async () => {
			let answer;
			window.hcaptcha.execute.mockReturnValueOnce( new Promise( ( resolve ) => {
				answer = resolve;
			} ) );
			chooseFile();
			press( 'next' );
			await flush();
			press( 'next' );
			await flush();
			expect( submissions ).toEqual( [] );
			answer( { response: 'file-response' } );
			await flush();
			expect( submissions ).toEqual( [ [ 'submit', 'file-response' ] ] );
			expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	test( 'selects the Forminator module that owns the upload', async () => {
		document.body.innerHTML = '<form id="forminator-module-12"><input name="hcaptcha-widget-id" value="signed"></form>';
		const data = new FormData();
		data.set( 'form_id', '12' );
		data.set( 'action', 'forminator_multiple_file_upload' );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		await flush();
		expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );
	test( 'uses an independent response for Forminator Stripe initialization without its validation hint', async () => {
		document.body.innerHTML = '<form id="forminator-module-12"><h-captcha class="h-captcha"></h-captcha><input name="hcaptcha-widget-id" value="signed"><input name="hcaptcha_forminator_nonce" value="nonce"><textarea name="h-captcha-response">final-form-response</textarea></form>';
		const data = new FormData();
		data.set( 'form_id', '12' );
		data.set( 'action', 'forminator_update_payment_amount' );
		data.set( 'stripe_validate_submission', '0' );
		data.set( 'postdata-1-post-image', new File( [ 'image' ], 'image.jpg' ) );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		expect( sent ).not.toHaveBeenCalled();
		await flush();
		expect( getBody( sent ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( getBody( sent ).has( 'postdata-1-post-image' ) ).toBe( false );
		expect( document.querySelector( 'textarea' ).value ).toBe( 'final-form-response' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );
	test.each( [ '', '<input name="hcaptcha-widget-id" value="signed">' ] )( 'preserves native payment files for an unprotected Forminator form: %s', async ( widget ) => {
		document.body.innerHTML = `<form id="forminator-module-12">${ widget }</form>`;
		const data = new FormData();
		data.set( 'form_id', '12' );
		data.set( 'action', 'forminator_update_payment_amount' );
		data.set( 'amount', '10' );
		data.set( 'postdata-1-post-image', new File( [ 'image' ], 'image.jpg' ) );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		expect( getBody( sent ).has( 'postdata-1-post-image' ) ).toBe( true );
		expect( getBody( sent ).get( 'amount' ) ).toBe( '10' );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
	} );
	test( 'waits for interaction before starting Forminator payment initialization', async () => {
		jest.useFakeTimers();
		try {
			document.body.innerHTML = '<form id="forminator-module-12"><input name="email"><h-captcha class="h-captcha"></h-captcha><input name="hcaptcha-widget-id" value="signed"></form>';
			const data = new FormData();
			data.set( 'form_id', '12' );
			data.set( 'action', 'forminator_update_payment_amount' );
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
			xhr.send( data );
			await jest.advanceTimersByTimeAsync( 400 );
			expect( sent ).not.toHaveBeenCalled();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
			document.querySelector( '[name="email"]' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
			await jest.advanceTimersByTimeAsync( 200 );
			expect( getBody( sent ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		} finally {
			jest.useRealTimers();
		}
	} );

	describe( 'Forminator payment initialization with duplicate embeds', () => {
		const startPayment = ( form, renderId = form.dataset.forminatorRender ) => {
			const data = new FormData( form );
			data.set( 'action', 'forminator_update_payment_amount' );
			if ( renderId === null ) {
				data.delete( 'render_id' );
			} else {
				data.set( 'render_id', renderId );
			}
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
			xhr.send( data );
			return data;
		};
		const interact = ( form ) => form.querySelector( '[name="email"]' ).dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
		let forms;

		beforeEach( () => {
			jest.useFakeTimers();
			document.body.innerHTML = [ 0, 1 ].map( ( renderId ) => `
				<form id="forminator-module-12" data-forminator-render="${ renderId }">
					<input name="form_id" value="12"><input name="render_id" value="${ renderId }">
					<input name="email"><h-captcha class="h-captcha"></h-captcha>
					<input name="hcaptcha-widget-id" value="signed-${ renderId }">
					<input name="hcaptcha_forminator_nonce" value="nonce-${ renderId }">
				</form>` ).join( '' );
			forms = Array.from( document.querySelectorAll( 'form' ) );
		} );

		afterEach( () => jest.useRealTimers() );

		test( 'initializes the second embed independently before the first one is used', async () => {
			forms.forEach( ( form ) => startPayment( form ) );
			await jest.advanceTimersByTimeAsync( 400 );
			expect( sent ).not.toHaveBeenCalled();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();

			interact( forms[ 1 ] );
			await jest.advanceTimersByTimeAsync( 200 );
			expect( sent ).toHaveBeenCalledTimes( 1 );
			expect( Object.fromEntries( getBody( sent ) ) ).toMatchObject( {
				render_id: '1',
				'hcaptcha-widget-id': 'signed-1',
				hcaptcha_forminator_nonce: 'nonce-1',
				'h-captcha-response': 'file-response',
			} );

			interact( forms[ 0 ] );
			await jest.advanceTimersByTimeAsync( 200 );
			expect( sent ).toHaveBeenCalledTimes( 2 );
			expect( Object.fromEntries( getBody( sent, 1 ) ) ).toMatchObject( {
				render_id: '0',
				'hcaptcha-widget-id': 'signed-0',
				hcaptcha_forminator_nonce: 'nonce-0',
			} );
		} );

		test( 'uses the requested render instead of the form used last', async () => {
			interact( forms[ 0 ] );
			startPayment( forms[ 1 ] );
			await jest.advanceTimersByTimeAsync( 400 );
			expect( sent ).not.toHaveBeenCalled();

			interact( forms[ 1 ] );
			await jest.advanceTimersByTimeAsync( 200 );
			expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed-1' );
		} );

		test.each( [ null, '2', '1\"][id="forminator-module-12' ] )( 'does not bind an unresolved render %s to another embed', ( renderId ) => {
			const body = startPayment( forms[ 1 ], renderId );
			expect( getBody( sent ) ).toBe( body );
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
		} );

		test( 'uses the interacted embed when a legacy request omits its render ID', async () => {
			interact( forms[ 1 ] );
			startPayment( forms[ 1 ], null );
			await jest.advanceTimersByTimeAsync( 200 );
			expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed-1' );
		} );
	} );

	test( 'sends every file of a Forminator selection', async () => {
		document.body.innerHTML = '<form id="forminator-module-12"><h-captcha class="h-captcha"></h-captcha><input name="hcaptcha-widget-id" value="signed"></form>';
		const files = [ new File( [ 'a' ], 'first.txt' ), new File( [ 'b' ], 'second.txt' ) ];
		const data = new FormData();
		data.append( 'action', 'forminator_multiple_file_upload' );
		data.append( 'form_id', '12' );

		// Forminator replaces the file in the same body for each request.
		files.forEach( ( file ) => {
			data.delete( 'upload-1' );
			data.append( 'upload-1', file );
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
			xhr.send( data );
		} );
		await flush();

		expect( sent ).toHaveBeenCalledTimes( files.length );
		files.forEach( ( file, i ) => {
			const body = getBody( sent, i );

			expect( body.getAll( 'upload-1' ) ).toHaveLength( 1 );
			expect( body.get( 'upload-1' ) ).toBe( file );
			expect( body.get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		} );

		// The body of the uploader stays its own.
		expect( data.has( 'hcaptcha-widget-id' ) ).toBe( false );
	} );

	describe( 'Ninja Forms', () => {
		const field = ( id ) => `<form><input name="hcaptcha-widget-id" value="signed-${ id }"><h-captcha class="h-captcha"></h-captcha></form>`;
		const uploadFile = ( id, headers = {} ) => {
			const data = new FormData();
			data.set( 'form_id', id );
			const request = $.Deferred();
			const send = jest.fn();
			const options = {
				url: '/wp-admin/admin-ajax.php?action=nf_fu_upload',
				processData: false,
				headers,
				data,
				xhr: () => ( { send } ),
			};
			prefilter( options );
			options.beforeSend( request, options );
			options.xhr().send( data );
			return send;
		};

		test.each( [
			[ 'the first form', '6', 'signed-6' ],
			[ 'the same form again', '6_1', 'signed-6_1' ],
			[ 'the part without the widget', '7', 'signed-template' ],
			[ 'the same form again without the widget', '7_1', 'signed-template' ],
		] )( 'uses %s', async ( name, id, expected ) => {
			document.body.innerHTML = `
				<div id="nf-form-6-cont">${ field( '6' ) }</div>
				<div id="nf-form-6_1-cont">${ field( '6_1' ) }</div>
				<div id="nf-form-7-cont"><form></form></div>
				<div id="nf-form-7_1-cont"><form></form></div>
				<div id="hcaptcha-nf-upload-6">${ field( 'other' ) }</div>
				<div id="hcaptcha-nf-upload-7">${ field( 'template' ) }</div>`;
			const send = uploadFile( id );
			await flush();
			expect( getBody( send ).get( 'hcaptcha-widget-id' ) ).toBe( expected );
			expect( getBody( send ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		} );

		test( 'asks for one challenge for all chunks of a file', async () => {
			document.body.innerHTML = `<div id="nf-form-6-cont">${ field( '6' ) }</div>`;
			window.hcaptcha.execute.mockReturnValue( new Promise( () => {} ) );
			const first = uploadFile( '6', { 'Content-Range': 'bytes 0-99/250' } );
			const second = uploadFile( '6', { 'Content-Range': 'bytes 100-199/250' } );
			const last = uploadFile( '6', { 'Content-Range': 'bytes 200-249/250' } );
			await flush();
			expect( first ).not.toHaveBeenCalled();
			expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
			[ second, last ].forEach( ( send ) => {
				expect( getBody( send ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed-6' );
				expect( getBody( send ).get( 'h-captcha-response' ) ).toBe( '' );
			} );
		} );
	} );

	test.each( [ 'rtcl_gallery_upload', 'rtcl_fb_gallery_image_upload', 'rtcl_fb_file_upload' ] )( 'adds a proof to %s', async ( action ) => {
		const id = action === 'rtcl_gallery_upload' ? 'rtcl-post-form' : 'rtcl-fb-extra-form';
		document.body.innerHTML = '<form id="' + id + '"><input name="hcaptcha-widget-id" value="signed"></form>';
		const data = new FormData();
		data.set( 'action', action );
		const xhr = new XMLHttpRequest();
		xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
		xhr.send( data );
		await flush();
		expect( getBody( sent ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		xhr.dispatchEvent( new Event( 'loadend' ) );
	} );

	test.each( [
		[ 'wpsc_tinymce_upload_file', 'hcaptcha_support_candy_upload_nonce' ],
		[ 'wppb_ajax_simple_avatar', 'hcaptcha_profile_builder_register_nonce' ],
		[ 'um_imageupload', 'hcaptcha_um_register_nonce' ],
		[ 'um_fileupload', 'hcaptcha_um_register_nonce' ],
		// The fields of Profile Builder can be in the checkout form of WooCommerce.
		[ 'wppb_ajax_simple_avatar', 'hcaptcha_profile_builder_register_nonce', 'div', 'hcaptcha-profile-builder-upload' ],
	] )( 'binds %s to the registration widget %s', async ( action, nonce, tag = 'form', id = '' ) => {
		document.body.innerHTML = `
			<div class="um-register um-42 hcaptcha-support-candy-upload">
				<${ tag } id="${ id }">
					<input name="hcaptcha-widget-id" value="signed"><input name="${ nonce }" value="nonce">
					<h-captcha class="h-captcha"></h-captcha>
				</${ tag }>
			</div>`;
		const data = new FormData();
		data.set( 'action', action );
		data.set( 'set_id', '42' );
		const request = $.Deferred();
		const send = jest.fn();
		const options = {
			processData: false,
			xhr: () => ( { send } ),
			beforeSend: ( xhr, settings ) => {
				settings.data = data;
			},
		};
		prefilter( options );
		options.beforeSend( request, options );
		options.xhr().send( data );
		await flush();
		expect( getBody( send ).get( nonce ) ).toBe( 'nonce' );
		expect( getBody( send ).get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		expect( getBody( send ).get( 'h-captcha-response' ) ).toBe( 'file-response' );
		request.resolve();
	} );

	describe( 'the challenge for a file', () => {
		const uploadFile = ( name = 'file' ) => {
			const data = new FormData();
			data.set( 'action', 'forminator_multiple_file_upload' );
			data.set( 'form_id', '12' );
			data.set( 'name', name );
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
			xhr.send( data );
			return xhr;
		};
		const getResponses = () => sent.mock.calls.map( ( [ body ] ) => [ body.get( 'name' ), body.get( 'h-captcha-response' ) ] );

		beforeEach( () => {
			// The visitor has not opened the last page of the form yet.
			document.body.innerHTML = `
				<form id="forminator-module-12">
					<div><input type="file"></div>
					<div hidden>
						<input name="hcaptcha-widget-id" value="signed">
						<h-captcha class="h-captcha" data-sitekey="form-key" data-theme="dark" data-size="normal" data-callback="submitForm">
							<textarea name="h-captcha-response">form-response</textarea>
						</h-captcha>
						<input name="hcap_fst_token" value="">
					</div>
				</form>`;
		} );

		test( 'opens over the page and leaves the response of the form', async () => {
			let box;
			window.hcaptcha.render.mockImplementation( ( element, params ) => {
				box = element;
				expect( box.parentElement ).toBe( document.body );
				expect( box.hidden ).toBe( true );
				expect( params ).toMatchObject( { sitekey: 'form-key', theme: 'dark', size: 'invisible', callback: undefined } );
				return 'file-widget';
			} );
			uploadFile();
			await flush();
			expect( window.hcaptcha.execute ).toHaveBeenCalledWith( 'file-widget', { async: true } );
			expect( getResponses() ).toEqual( [ [ 'file', 'file-response' ] ] );
			expect( document.querySelector( 'textarea' ).value ).toBe( 'form-response' );
			expect( window.hcaptcha.remove ).toHaveBeenCalledWith( 'file-widget' );
			expect( box.isConnected ).toBe( false );
			// Other widgets keep the common callback.
			expect( window.wp.hooks.applyFilters( 'hcaptcha.renderParams', { callback: 'common' } ).callback ).toBe( 'common' );
		} );

		test( 'lets the server answer when the visitor closes it', async () => {
			window.hcaptcha.execute.mockRejectedValueOnce( 'challenge-closed' );
			uploadFile( 'first' );
			uploadFile( 'second' );
			await flush();
			expect( getResponses() ).toEqual( [ [ 'first', '' ], [ 'second', 'file-response' ] ] );
			expect( window.hcaptcha.remove ).toHaveBeenCalledTimes( 2 );
		} );

		test( 'waits for the previous challenge, but not for the previous file', async () => {
			const answers = [];
			window.hcaptcha.execute.mockImplementation( () => new Promise( ( resolve ) => answers.push( resolve ) ) );
			uploadFile( 'first' );
			uploadFile( 'second' );
			await flush();
			expect( answers ).toHaveLength( 1 );
			answers[ 0 ]( { response: 'one' } );
			await flush();
			expect( getResponses() ).toEqual( [ [ 'first', 'one' ] ] );
			expect( answers ).toHaveLength( 2 );
			answers[ 1 ]( { response: 'two' } );
			await flush();
			expect( getResponses() ).toEqual( [ [ 'first', 'one' ], [ 'second', 'two' ] ] );
		} );

		test( 'ends when the visitor removes the file', async () => {
			window.hcaptcha.execute.mockReturnValueOnce( new Promise( () => {} ) );
			const removed = uploadFile( 'removed' );
			const queued = uploadFile( 'queued' );
			uploadFile( 'next' );
			await flush();
			queued.abort();
			removed.abort();
			await flush();
			expect( getResponses() ).toEqual( [ [ 'next', 'file-response' ] ] );
			expect( window.hcaptcha.execute ).toHaveBeenCalledTimes( 2 );
			expect( window.hcaptcha.remove ).toHaveBeenCalledTimes( 2 );
		} );

		test( 'loads a delayed API', async () => {
			const api = window.hcaptcha;
			delete window.hcaptcha;
			window.HCaptchaMainObject = { formInteractionEvent: 'loadAPI' };
			document.addEventListener( 'loadAPI', () => {
				window.hcaptcha = api;
			}, { once: true } );
			uploadFile();
			await flush();
			delete window.HCaptchaMainObject;
			expect( getResponses() ).toEqual( [ [ 'file', 'file-response' ] ] );
		} );

		test.each( [ 'the API does not load', 'the challenge does not open' ] )( 'does not hold the files when %s', async ( reason ) => {
			if ( reason === 'the API does not load' ) {
				delete window.hcaptcha;
			} else {
				window.hcaptcha.execute.mockReturnValueOnce( new Promise( () => {} ) );
			}
			jest.useFakeTimers();
			uploadFile();
			await jest.advanceTimersByTimeAsync( 20000 );
			expect( sent ).not.toHaveBeenCalled();
			await jest.advanceTimersByTimeAsync( 180000 );
			jest.useRealTimers();
			expect( getResponses() ).toEqual( [ [ 'file', '' ] ] );
		} );

		test( 'sends the timing token issued during the challenge', async () => {
			const field = document.querySelector( '[name="hcap_fst_token"]' );
			window.hCaptchaFST = {
				getToken: jest.fn(),
				runWhenReady: jest.fn( async () => {
					field.value = 'token-' + window.hCaptchaFST.runWhenReady.mock.calls.length;
					return true;
				} ),
			};
			uploadFile();
			await flush();
			expect( window.hCaptchaFST.runWhenReady ).toHaveBeenCalledWith( document.querySelector( 'form' ), expect.any( Function ) );
			expect( getBody( sent ).get( 'hcap_fst_token' ) ).toBe( 'token-2' );
			expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
		} );

		test( 'uses the widget that a conversational form shows at the last question', async () => {
			document.body.innerHTML = `
				<div class="ffc_conv_form"></div>
				<div class="h-captcha-hidden" data-form-id="3"><input name="hcaptcha-widget-id" value="other"></div>
				<div class="h-captcha-hidden" data-form-id="2">
					<input name="hcaptcha-widget-id" value="signed">
					<h-captcha class="" data-sitekey="form-key"></h-captcha>
					<input name="hcaptcha_fluentform_nonce" value="proof">
					<input name="hcap_fst_token" value="timing">
				</div>`;
			const page = document.body.innerHTML;
			const data = new FormData();
			data.set( 'action', 'fluentform_file_upload' );
			data.set( 'formId', '2' );
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', '/wp-admin/admin-ajax.php' );
			xhr.send( data );
			await flush();
			expect( Object.fromEntries( getBody( sent ) ) ).toMatchObject( {
				'hcaptcha-widget-id': 'signed',
				'h-captcha-response': 'file-response',
				hcaptcha_fluentform_nonce: 'proof',
				hcap_fst_token: 'timing',
			} );
			expect( document.body.innerHTML ).toBe( page );
		} );
	} );
} );
