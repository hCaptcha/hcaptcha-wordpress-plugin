/* global HCaptchaGiveWPDonorDashboard */

const dashboard = document.getElementById( 'give-donor-dashboard' );

if ( dashboard && window.wp?.apiFetch ) {
	const getForm = () => {
		if ( ! window.giveDonorDashboardData?.emailAccessEnabled ) {
			return null;
		}

		return dashboard.querySelector( 'form.give-donor-dashboard__auth-modal-form' );
	};

	const mount = () => {
		const form = getForm();

		if ( ! form || form.querySelector( '.hcaptcha-givewp-donor-dashboard' ) ) {
			return;
		}

		const wrapper = document.createElement( 'div' );
		wrapper.className = 'hcaptcha-givewp-donor-dashboard';
		wrapper.innerHTML = HCaptchaGiveWPDonorDashboard.widget;
		form.querySelector( '.give-donor-dashboard__auth-modal-row' )?.before( wrapper );
		const widget = wrapper.querySelector( '.h-captcha:not(h-captcha):not(.hcaptcha-widget-id)' );
		if ( widget && widget.isConnected ) {
			window.hCaptchaBindEvents?.( widget );
		}
	};

	new MutationObserver( mount ).observe( dashboard, { childList: true, subtree: true } );
	mount();

	window.wp.apiFetch.use( ( options, next ) => {
		if ( '/give-api/v2/donor-dashboard/verify-email' !== options.path ) {
			return next( options );
		}

		const form = getForm();

		if ( ! form ) {
			return next( options );
		}

		const data = { ...options.data };

		for ( const [ key, value ] of new FormData( form ) ) {
			if ( 'email' !== key && 'g-recaptcha-response' !== key ) {
				data[ key ] = value;
			}
		}

		return next( { ...options, data } ).finally( () => {
			window.hCaptchaReset?.( form );
			window.hCaptchaFST?.getToken?.();
		} );
	} );
}
