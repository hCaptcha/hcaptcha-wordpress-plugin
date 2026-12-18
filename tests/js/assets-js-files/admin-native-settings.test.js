// noinspection JSUnresolvedReference

describe( 'admin native hCaptcha settings', () => {
	const run = ( integrations, html, noticeLabel = 'hCaptcha plugin is active' ) => {
		document.body.innerHTML = html;
		global.HCaptchaNativeSettingsObject = {
			integrations,
			noticeLabel,
			noticeDescription: 'Use the <a href="/hcaptcha">General settings page</a>.',
		};
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	};

	beforeAll( () => {
		require( '../../../assets/js/admin-native-settings.js' );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
		delete global.HCaptchaNativeSettingsObject;
	} );

	test( 'locks Customer Reviews keys only for its hCaptcha provider', () => {
		run( { customerReviews: true }, `
			<table><tbody>
				<tr><td><select id="cr_captcha_type"><option value="hcaptcha" selected>hCaptcha</option><option value="recaptcha">reCAPTCHA</option></select></td></tr>
				<tr><td><input id="cr_captcha_site_key" value="site"></td></tr>
				<tr><td><input id="cr_captcha_secret_key" value="secret"></td></tr>
			</tbody></table>
		` );

		expect( document.getElementById( 'cr_captcha_site_key' ).readOnly ).toBe( true );
		expect( document.getElementById( 'cr_captcha_secret_key' ).readOnly ).toBe( true );
		expect( document.querySelector( '.hcaptcha-native-settings-notice a' ).getAttribute( 'href' ) ).toBe( '/hcaptcha' );

		const provider = document.getElementById( 'cr_captcha_type' );
		provider.value = 'recaptcha';
		provider.dispatchEvent( new Event( 'change' ) );

		expect( document.getElementById( 'cr_captcha_site_key' ).readOnly ).toBe( false );
		expect( document.querySelector( '.hcaptcha-native-settings-notice' ) ).toBeNull();
	} );

	test( 'shows the notice label as text', () => {
		const label = 'hCaptcha <img src="x"> & "Plugin"';

		run( { customerReviews: true }, `
			<table><tbody>
				<tr><td><select id="cr_captcha_type"><option value="hcaptcha" selected>hCaptcha</option></select></td></tr>
				<tr><td><input id="cr_captcha_site_key" value="site"></td></tr>
			</tbody></table>
		`, label );

		const notice = document.querySelector( '.hcaptcha-native-settings-notice' );

		expect( notice.querySelector( 'img' ) ).toBeNull();
		expect( notice.firstElementChild.textContent ).toBe( label );
	} );

	test( 'locks Job Openings hCaptcha keys and failure message', () => {
		run( { jobOpenings: true }, `
			<table><tbody><tr><td><div class="awsm-captcha-wrapper">
				<input type="radio" name="awsm_jobs_enable_captcha" value="hcaptcha" checked>
				<input type="radio" name="awsm_jobs_enable_captcha" value="recaptcha">
			</div></td></tr></tbody></table>
			<input name="awsm_jobs_hcaptcha_site_key">
			<input name="awsm_jobs_hcaptcha_secret_key">
			<input name="awsm_jobs_hcaptcha_fail_message">
		` );

		expect( document.querySelector( '[name="awsm_jobs_hcaptcha_site_key"]' ).readOnly ).toBe( true );
		expect( document.querySelector( '[name="awsm_jobs_hcaptcha_secret_key"]' ).readOnly ).toBe( true );
		expect( document.querySelector( '[name="awsm_jobs_hcaptcha_fail_message"]' ).readOnly ).toBe( true );
		expect( document.querySelectorAll( '.hcaptcha-native-settings-notice' ) ).toHaveLength( 1 );
	} );

	test( 'shows the notice and locks Password Protected native controls', () => {
		run( { passwordProtected: true }, `
			<div class="allCaptchaTabsTable">
				<h1 class="enableCaptchaHeading">Enable Captcha</h1>
				<span class="captcha-setting-field"><input type="radio" value="hcaptcha" checked></span>
				<input id="pp_hcaptcha_site_key" required>
				<input id="pp_hcaptcha_secret_key" required>
			</div>
		` );

		expect( document.querySelector( '.hcaptcha-native-settings-notice' ) ).not.toBeNull();
		expect( document.querySelector( 'input[value="hcaptcha"]' ).disabled ).toBe( false );
		expect( document.getElementById( 'pp_hcaptcha_site_key' ).readOnly ).toBe( true );
		expect( document.getElementById( 'pp_hcaptcha_site_key' ).required ).toBe( false );
	} );

	test( 'finds the Passster hCaptcha radio and locks its keys', () => {
		run( { passster: true }, `
			<div id="passster-settings">
				<div class="components-base-control">
					<div class="components-radio-control">
						<input type="radio" name="captcha" value="recaptcha">
						<input type="radio" name="captcha" value="hcaptcha" checked>
					</div>
				</div>
				<div class="passster-captcha-fields"><input aria-label="hCaptcha Site Key"><input aria-label="hCaptcha Secret Key"></div>
			</div>
		` );

		expect( document.querySelectorAll( '.passster-captcha-fields input:disabled' ) ).toHaveLength( 2 );
		expect( document.querySelector( '.hcaptcha-native-settings-notice' ) ).not.toBeNull();
	} );
} );
