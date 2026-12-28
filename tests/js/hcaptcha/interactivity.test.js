// noinspection JSUnresolvedReference

const mockGetElement = jest.fn();
const mockStore = jest.fn();

jest.mock( '@wordpress/interactivity', () => ( {
	getElement: mockGetElement,
	store: mockStore,
} ), { virtual: true } );

describe( 'Interactivity API widget binding', () => {
	let init;

	beforeAll( () => {
		window.wp = { hooks: { applyFilters: ( hook, value ) => value } };
		window.hcaptcha = { render: jest.fn( () => 'widget-id' ) };
		require( '../../../assets/js/modules/hcaptcha-interactivity.js' );
		require( '../../../src/js/hcaptcha/app.js' );

		expect( mockStore ).toHaveBeenCalledWith( 'hcaptcha', expect.any( Object ) );
		init = mockStore.mock.calls[ 0 ][ 1 ].callbacks.init;
		jest.spyOn( window.hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {} );
	} );

	beforeEach( () => {
		jest.useFakeTimers();
		window.hcaptcha.render.mockClear();
	} );

	function mountForm() {
		document.body.innerHTML = `
			<div data-wp-interactive="jetpack/form">
				<form class="contact-form">
					<div><label for="name">Full Name</label><input id="name" name="name" required></div>
					<div class="grunion-field-hcaptcha-wrap">
						<h-captcha class="h-captcha" data-wp-init---hcaptcha="hcaptcha::callbacks.init"></h-captcha>
						<input type="text" name="hcap_hp_test" id="hcap_hp_test" readonly>
					</div>
					<button type="submit">Send</button>
					<input type="hidden" name="contact-form-hash" value="hash">
				</form>
			</div>`;
		mockGetElement.mockReturnValue( { ref: document.querySelector( 'h-captcha' ) } );
	}

	afterEach( () => {
		document.body.innerHTML = '';
		jest.useRealTimers();
	} );

	afterAll( () => {
		jest.restoreAllMocks();
		delete window.hcaptcha;
		delete window.wp;
	} );

	test.each( [ true, false ] )( 'preserves the form until wp-init with honeypot %s', async ( honeypot ) => {
		mountForm();
		const form = document.querySelector( 'form' );
		const widget = form.querySelector( 'h-captcha' );
		const name = form.querySelector( '#name' );
		const hp = form.querySelector( '#hcap_hp_test' );

		if ( ! honeypot ) {
			hp.remove();
		}

		const snapshot = form.innerHTML;
		window.hCaptchaBindEvents( widget );
		window.hCaptchaBindEvents();
		await Promise.resolve();

		expect( form.innerHTML ).toBe( snapshot );
		expect( form.dataset.hCaptchaId ).toBeUndefined();
		expect( window.hcaptcha.render ).not.toHaveBeenCalled();

		init();
		await Promise.resolve();
		jest.runOnlyPendingTimers();
		await Promise.resolve();

		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
		expect( form.querySelector( '#name' ) ).toBe( name );
		expect( new FormData( form ).get( 'contact-form-hash' ) ).toBe( 'hash' );
		expect( form.querySelectorAll( '[name="hcap_fst_token"]' ) ).toHaveLength( 1 );

		if ( honeypot ) {
			expect( name.previousElementSibling ).toBe( hp );
		}

		// Jetpack rebinds after an AJAX response.
		window.hCaptchaBindEvents();
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 2 );
		expect( form.querySelectorAll( '[name="hcap_fst_token"]' ) ).toHaveLength( 1 );
	} );

	test( 'binds immediately when WordPress initializes before the SDK is ready', async () => {
		mountForm();
		init();
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'binds a legacy form without an init directive and ordinary forms in the same block', async () => {
		mountForm();
		document.querySelector( 'h-captcha' ).removeAttribute( 'data-wp-init---hcaptcha' );
		document.body.insertAdjacentHTML( 'beforeend', `
			<form><h-captcha class="h-captcha" data-wp-init---hcaptcha="hcaptcha::callbacks.init"></h-captcha></form>` );
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'does not block a sibling form while waiting for a missing module', async () => {
		mountForm();
		document.body.insertAdjacentHTML( 'beforeend', '<form><h-captcha class="h-captcha"></h-captcha></form>' );
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
		expect( window.hcaptcha.render.mock.calls[ 0 ][ 0 ] ).toBe( document.forms[ 1 ].querySelector( 'h-captcha' ) );

		jest.advanceTimersByTime( 5000 );
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 2 );

		init();
		await Promise.resolve();
		expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'does not rebind a detached widget', async () => {
		mountForm();
		await Promise.resolve();
		document.querySelector( 'form' ).remove();
		init();
		await Promise.resolve();
		expect( window.hcaptcha.render ).not.toHaveBeenCalled();
	} );
} );
