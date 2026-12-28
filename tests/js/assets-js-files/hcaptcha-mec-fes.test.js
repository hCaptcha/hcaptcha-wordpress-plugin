// noinspection JSUnresolvedReference

describe( 'hcaptcha-mec-fes.js', () => {
	beforeEach( () => {
		jest.spyOn( document, 'addEventListener' );
		window.wp = { hooks: { addFilter: jest.fn() } };
	} );

	afterEach( () => {
		for ( const args of document.addEventListener.mock.calls ) {
			document.removeEventListener( ...args );
		}
		jest.restoreAllMocks();
		delete window.wp;
		delete window.hCaptchaFST;
	} );

	test( 'keeps the event submit button available for a retry with a new response', () => {
		const jquery = window.jQuery;
		window.jQuery = { ajaxPrefilter: jest.fn() };
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = { getToken: jest.fn() };
		document.body.innerHTML = `
			<form id="mec_fes_form">
				<div class="hcaptcha-mec-fes"></div>
				<button type="submit" class="mec-fes-sub-button">Send</button>
			</form>`;
		jest.resetModules();
		require( '../../../assets/js/hcaptcha-mec-fes.js' );
		const [ hook, , isAjax ] = wp.hooks.addFilter.mock.calls[ 0 ];
		expect( hook ).toBe( 'hcaptcha.ajaxSubmitButton' );
		expect( isAjax( false, document.querySelector( 'button' ) ) ).toBe( true );
		expect( isAjax( false, document.createElement( 'button' ) ) ).toBe( false );
		const prefilter = window.jQuery.ajaxPrefilter.mock.calls[ 0 ][ 0 ];
		const xhr = { always: jest.fn() };
		prefilter( { data: 'action=mec_fes_form&title=Event' }, {}, xhr );
		xhr.always.mock.calls[ 0 ][ 0 ]();
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( document.querySelector( 'form' ) );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
		window.jQuery = jquery;
		delete window.hCaptchaReset;
	} );

	test( 'waits for a challenge and attaches only the upload proof to both MEC image requests', () => {
		jest.useFakeTimers();
		const jquery = window.jQuery;
		const reset = window.hCaptchaReset;
		window.jQuery = { ajaxPrefilter: jest.fn() };
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = { getToken: jest.fn() };
		document.body.innerHTML = `
			<form id="mec_fes_form">
				<input type="file" id="mec_featured_image_file">
				<input name="private" value="unrelated">
				<div class="hcaptcha-mec-fes">
					<div class="h-captcha"></div><textarea name="h-captcha-response"></textarea>
					<input name="hcaptcha-widget-id" value="signed">
					<input name="hcaptcha_mec_fes_nonce" value="nonce">
				</div>
			</form>`;
		jest.resetModules();
		require( '../../../assets/js/hcaptcha-mec-fes.js' );
		const prefilter = window.jQuery.ajaxPrefilter.mock.calls[ 0 ][ 0 ];
		const input = document.querySelector( '#mec_featured_image_file' );
		const nativeUpload = jest.fn();
		input.addEventListener( 'change', nativeUpload );
		Object.defineProperty( input, 'files', { value: [ new File( [], 'image.jpg' ) ] } );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		jest.advanceTimersByTime( 250 );
		expect( nativeUpload ).not.toHaveBeenCalled();
		document.querySelector( 'textarea' ).value = 'solved';
		jest.advanceTimersByTime( 250 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 1 );
		for ( const action of [ 'mec_fes_upload_featured_image', 'mec_event_gallery_image_upload' ] ) {
			const data = new FormData();
			data.set( 'action', action );
			const xhr = { always: jest.fn() };
			prefilter( { data }, {}, xhr );
			expect( data.get( 'h-captcha-response' ) ).toBe( 'solved' );
			expect( data.get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
			expect( data.get( 'hcaptcha_mec_fes_nonce' ) ).toBe( 'nonce' );
			expect( data.has( 'private' ) ).toBe( false );
			xhr.always.mock.calls[ 0 ][ 0 ]();
		}
		expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 2 );
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
		window.jQuery = jquery;
		window.hCaptchaReset = reset;
		jest.useRealTimers();
	} );

	test.each( [
		[ 'an unsolved challenge', 'normal' ],
		[ 'a closed challenge', 'invisible' ],
	] )( 'lets MEC show the refusal of an image after %s', async ( name, size ) => {
		jest.useFakeTimers();
		window.hCaptchaGetWidgetId = () => 'widget';
		window.hCaptchaReset = jest.fn();
		let close;
		window.hcaptcha = {
			execute: jest.fn( () => new Promise( ( resolve, reject ) => {
				close = reject;
			} ) ),
		};
		document.body.innerHTML = `
			<form id="mec_fes_form">
				<input type="file" id="mec_featured_image_file">
				<div class="hcaptcha-mec-fes">
					<div class="h-captcha" data-size="${ size }"></div><textarea name="h-captcha-response"></textarea>
				</div>
			</form>`;
		jest.resetModules();
		require( '../../../assets/js/hcaptcha-mec-fes.js' );
		const input = document.querySelector( '#mec_featured_image_file' );
		const nativeUpload = jest.fn();
		input.addEventListener( 'change', nativeUpload );
		Object.defineProperty( input, 'files', { value: [ new File( [], 'image.jpg' ) ] } );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		jest.advanceTimersByTime( 119000 );
		expect( nativeUpload ).not.toHaveBeenCalled();
		jest.advanceTimersByTime( 2000 );

		if ( 'invisible' === size ) {
			// The challenge is still open.
			expect( nativeUpload ).not.toHaveBeenCalled();
			close( 'challenge-closed' );
			await Promise.resolve();
			await Promise.resolve();
			expect( window.hCaptchaReset ).toHaveBeenCalledTimes( 1 );
		}

		jest.advanceTimersByTime( 2000 );
		expect( nativeUpload ).toHaveBeenCalledTimes( 1 );
		delete window.hcaptcha;
		delete window.hCaptchaGetWidgetId;
		delete window.hCaptchaReset;
		jest.useRealTimers();
	} );

	test( 'places the widget and nonce inside the matching submission form', () => {
		document.body.innerHTML = `
			<div class="mec-fes-form">
				<form id="mec_fes_form">
					<div class="mec-fes-submit-wide"><button class="mec-fes-sub-button">Submit</button></div>
				</form>
			</div>
			<div class="other-footer-content"></div>
			<div class="hcaptcha-mec-fes"><h-captcha></h-captcha><input name="hcaptcha_mec_fes_nonce"></div>
		`;

		jest.resetModules();
		require( '../../../assets/js/hcaptcha-mec-fes.js' );
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );

		const form = document.querySelector( '#mec_fes_form' );
		const widget = form.querySelector( '.hcaptcha-mec-fes' );

		expect( widget ).not.toBeNull();
		expect( widget.querySelector( 'h-captcha' ) ).not.toBeNull();
		expect( form.querySelector( '[name="hcaptcha_mec_fes_nonce"]' ) ).not.toBeNull();
		expect( widget.nextElementSibling.classList.contains( 'mec-fes-sub-button' ) ).toBe( true );
	} );
} );
