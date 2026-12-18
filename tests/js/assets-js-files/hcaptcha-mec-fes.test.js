// noinspection JSUnresolvedReference

describe( 'hcaptcha-mec-fes.js', () => {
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
