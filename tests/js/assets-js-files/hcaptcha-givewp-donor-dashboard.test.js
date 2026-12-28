// noinspection JSUnresolvedReference

describe( 'GiveWP donor dashboard', () => {
	beforeEach( () => {
		jest.resetModules();
	} );

	test( 'adds signed hCaptcha fields to the email access request', async () => {
		window.wp = { apiFetch: { use: jest.fn() } };
		window.giveDonorDashboardData = { emailAccessEnabled: true };
		window.HCaptchaGiveWPDonorDashboard = {
			widget: '<div class="h-captcha"><input name="hcaptcha_give_wp_donor_dashboard_nonce" value="signed-nonce"></div>',
		};
		window.hCaptchaBindEvents = jest.fn();
		window.hCaptchaReset = jest.fn();
		document.body.innerHTML = '<div id="give-donor-dashboard"><form class="give-donor-dashboard__auth-modal-form"><div class="give-donor-dashboard__auth-modal-row"></div></form></div>';

		require( '../../../assets/js/hcaptcha-givewp-donor-dashboard.js' );

		const form = document.querySelector( 'form.give-donor-dashboard__auth-modal-form' );
		const middleware = window.wp.apiFetch.use.mock.calls[ 0 ][ 0 ];
		const next = jest.fn().mockResolvedValue( { status: 200 } );

		await middleware( {
			path: '/give-api/v2/donor-dashboard/verify-email',
			data: { email: 'reader@example.com' },
		}, next );

		expect( form.querySelector( '.h-captcha' ) ).not.toBeNull();
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledWith( form.querySelector( '.h-captcha' ) );
		expect( next ).toHaveBeenCalledWith( expect.objectContaining( {
			data: expect.objectContaining( {
				email: 'reader@example.com',
				hcaptcha_give_wp_donor_dashboard_nonce: 'signed-nonce',
			} ),
		} ) );
		expect( window.hCaptchaReset ).toHaveBeenCalledWith( form );
	} );

	test( 'mounts an exempt widget only once', async () => {
		window.wp = { apiFetch: { use: jest.fn() } };
		window.giveDonorDashboardData = { emailAccessEnabled: true };
		window.HCaptchaGiveWPDonorDashboard = {
			widget: '<input name="hcaptcha-widget-id" value="exempt-id">',
		};
		window.hCaptchaBindEvents = jest.fn();
		document.body.innerHTML = '<div id="give-donor-dashboard"><form class="give-donor-dashboard__auth-modal-form"><div class="give-donor-dashboard__auth-modal-row"></div></form></div>';

		require( '../../../assets/js/hcaptcha-givewp-donor-dashboard.js' );
		await Promise.resolve();

		const form = document.querySelector( 'form.give-donor-dashboard__auth-modal-form' );
		expect( form.querySelectorAll( '.hcaptcha-givewp-donor-dashboard' ) ).toHaveLength( 1 );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
	} );
} );
