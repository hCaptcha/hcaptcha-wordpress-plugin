// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

const defaultOnboardingObject = {
	ajaxUrl: 'https://test.test/wp-admin/admin-ajax.php',
	updateAction: 'hcap_onboarding_update',
	updateNonce: 'nonce',
	nonceParam: 'hcaptcha_onboarding_nonce',
	autoSetupNonce: 'auto_setup_nonce',
	page: 'general',
	currentStep: 'step 3',
	generalUrl: 'https://test.test/wp-admin/admin.php?page=hcaptcha',
	antispamUrl: 'https://test.test/wp-admin/admin.php?page=hcaptcha-antispampage',
	integrationsUrl: 'https://test.test/wp-admin/admin.php?page=hcaptcha-integrations',
	stepParam: 'onboarding_step',
	stepNonce: 'step_nonce',
	autoSetupParam: 'auto-setup',
	iconAnimatedUrl: 'https://test.test/wp-content/plugins/hcaptcha/assets/images/icon.svg',
	videoUrl: 'https://youtu.be/khKYehgr8t0',
	ratingUrl: 'https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post',
	signupUrl: 'https://www.hcaptcha.com/signup-interstitial/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=sk',
	selectors: {
		general: {
			site_key: '#site_key',
			secret_key: '#secret_key',
			mode: 'select[name="hcaptcha_settings[mode]"]',
			check_config: '#check_config',
			force: '#force_1',
			honeypot: '#honeypot_1',
			set_min_submit_time: '#set_min_submit_time_1',
			antispam_check: '#antispam_1',
			antispam_provider: 'select[name="hcaptcha_settings[antispam_provider]"]',
			save: '#hcaptcha-options #submit',
		},
		antispam: {
			bot_detection: '.hcaptcha-section-bot-detection+table',
			save: '#hcaptcha-options #submit',
		},
		integrations: {
			integrations_list: '.hcaptcha-enabled-section+h3+table tr:first-child',
			save: '#hcaptcha-options #submit',
		},
	},
	steps: {
		1: 'Get your keys at hcaptcha.com',
		2: 'Switch Mode to Live',
		3: 'Enter keys, solve hCaptcha and Check Config',
		4: 'Enable Force (recommended)',
		5: 'Save settings',
		6: 'Review bot detection options',
		7: 'Save settings',
		8: 'Enable hCaptcha for installed plugins',
		9: 'Save settings',
	},
	i18n: {
		done: 'Done',
		unsavedChanges: 'You have unsaved changes.',
		goToSave: 'Go to Save settings',
		discardChanges: 'Leave without saving',
		cancel: 'Cancel',
		finishError: 'Could not finish setup. Please try again.',
		choiceTitle: 'How would you like to continue?',
		choiceBody: 'Your keys are configured and verified. We can now apply the recommended setup automatically, or you can continue step by step.',
		choiceAutoBody: 'Automatic setup will enable Force, Honeypot, and minimum submit time, apply available reCAPTCHA migrations, and save your settings.',
		choiceAutoCta: 'Apply recommended setup automatically',
		choiceManualCta: 'Continue step by step',
		close: 'Close',
		steps: 'Onboarding Steps',
		next: 'Next',
		welcomeTitle: 'Welcome to hCaptcha for WordPress',
		welcomeBody: 'Welcome body.',
		letsGo: 'Let\'s Go!',
		sub1: 'Save your secret key safely.',
		videoCta: 'Watch a quick setup video',
		videoTitle: 'Quick Setup Video',
		ratingTitle: 'Congrats — setup complete!',
		ratingBody: 'You have completed the onboarding wizard.',
		ratingCta: 'Rate hCaptcha on WordPress.org',
	},
};

// Track location changes via the setLocationHref hook on window.hCaptchaOnboarding.
let locationHref = 'http://localhost/';

function getGeneralDom() {
	return `
		<form id="hcaptcha-options">
			<div class="hcaptcha-section-antispam"></div>
			<table>
				<tbody>
					<tr><td><input id="site_key" type="text" value="site-key" /></td></tr>
					<tr><td><input id="secret_key" type="text" value="secret-key" /></td></tr>
					<tr><td><select name="hcaptcha_settings[mode]"><option value="live" selected>Live</option></select></td></tr>
					<tr><td><button id="check_config" type="button">Check Config</button></td></tr>
					<tr><td><input id="force_1" type="checkbox" name="hcaptcha_settings[force][]" value="on" /></td></tr>
					<tr><td><input id="honeypot_1" type="checkbox" name="hcaptcha_settings[honeypot][]" value="on" /></td></tr>
					<tr><td><input id="set_min_submit_time_1" type="checkbox" name="hcaptcha_settings[set_min_submit_time][]" value="on" /></td></tr>
					<tr><td><input id="antispam_1" type="checkbox" name="hcaptcha_settings[antispam][]" value="on" /></td></tr>
					<tr><td><select name="hcaptcha_settings[antispam_provider]"><option value="none">None</option><option value="akismet" selected>Akismet</option></select></td></tr>
				</tbody>
			</table>
			<input type="hidden" name="_wp_http_referer" value="https://test.test/wp-admin/admin.php?page=hcaptcha" />
			<input id="submit" type="submit" value="Save settings" />
		</form>
	`;
}

function getIntegrationsDom() {
	return `
		<form id="hcaptcha-options">
			<hr class="hcaptcha-enabled-section">
			<h3>Active plugins and themes</h3>
			<table>
				<tbody>
					<tr><td><input id="integration-enabled" type="checkbox" name="hcaptcha_settings[cf7_status][]" value="login" /></td></tr>
					<tr><td><input id="integration-disabled" type="checkbox" name="hcaptcha_settings[wpforms_status][]" value="register" disabled /></td></tr>
				</tbody>
			</table>
			<input id="submit" type="submit" value="Save settings" />
		</form>
	`;
}

function getAntiSpamDom() {
	return `
		<form id="hcaptcha-options">
			<h3 class="hcaptcha-section-bot-detection">Bot Detection</h3>
			<table><tbody><tr><td><input id="honeypot_1" type="checkbox" name="hcaptcha_settings[honeypot][]" value="on" /></td></tr></tbody></table>
			<input id="submit" type="submit" value="Save settings" />
		</form>
	`;
}

function bootOnboarding( overrides = {}, dom = getGeneralDom() ) {
	jest.resetModules();
	$( document ).off();
	$( window ).off();
	document.body.innerHTML = dom;
	window.HCaptchaOnboardingObject = {
		...defaultOnboardingObject,
		...overrides,
	};
	require( '../../../assets/js/onboarding-wizard.js' );
	window.hCaptchaOnboarding.setLocationHref = ( url ) => {
		locationHref = url;
	};
	window.hCaptchaOnboarding( $ );
	jest.runOnlyPendingTimers();
	return window.HCaptchaOnboardingObject;
}

describe( 'onboarding.js', () => {
	let postSpy;

	let originalRequestSubmit;
	let consoleErrorSpy;

	beforeEach( () => {
		locationHref = 'http://localhost/';
		jest.useFakeTimers();
		jest.clearAllMocks();
		sessionStorage.clear();
		consoleErrorSpy = jest.spyOn( console, 'error' ).mockImplementation( ( msg ) => {
			if ( msg && msg.message && msg.message.includes( 'Not implemented' ) ) {
				return;
			}
			// eslint-disable-next-line no-console
			console.warn( msg );
		} );
		window.HCaptchaGeneralObject = {
			configuredAntiSpamProviders: [ 'akismet' ],
		};
		Element.prototype.scrollIntoView = jest.fn();
		jest.spyOn( $.fn, 'offset' ).mockImplementation( () => ( { top: 0, left: 0 } ) );
		jest.spyOn( $.fn, 'outerWidth' ).mockImplementation( () => 100 );
		jest.spyOn( $.fn, 'outerHeight' ).mockImplementation( () => 50 );
		postSpy = jest.spyOn( $, 'post' ).mockImplementation( () => {
			const deferred = $.Deferred();
			deferred.resolve( { success: true } );
			return deferred;
		} );
		originalRequestSubmit = HTMLFormElement.prototype.requestSubmit;
		HTMLFormElement.prototype.requestSubmit = jest.fn();
	} );

	afterEach( () => {
		postSpy.mockRestore();
		$.fn.offset.mockRestore();
		$.fn.outerWidth.mockRestore();
		$.fn.outerHeight.mockRestore();
		jest.useRealTimers();
		HTMLFormElement.prototype.requestSubmit = originalRequestSubmit;
		consoleErrorSpy.mockRestore();
	} );

	// ─── existing tests ───────────────────────────────────────────────────────

	test( 'shows a choice modal after completing step 3 and continues step by step', () => {
		bootOnboarding();

		$( '.hcap-onb-done' ).trigger( 'click' );
		expect( document.body.textContent ).toContain( 'How would you like to continue?' );

		$( '.hcap-onb-manual-setup' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 4' } ),
		);
		expect( $( '.hcap-onb-tip-text' ).first().text() ).toBe( 'Enable Force (recommended)' );
		expect( $( '.hcap-onb-panel [data-step="4"]' ).hasClass( 'current' ) ).toBe( true );
	} );

	test( 'automatic setup submits General settings through the auto-setup URL', () => {
		bootOnboarding();
		const form = document.getElementById( 'hcaptcha-options' );

		form.submit = jest.fn();

		$( '.hcap-onb-done' ).trigger( 'click' );
		$( '.hcap-onb-auto-setup' ).trigger( 'click' );

		expect( form.submit ).toHaveBeenCalledTimes( 1 );
		expect( sessionStorage.getItem( 'hcapOnbAutoSetup' ) ).toBe( '1' );
		expect( $( '[name="_wp_http_referer"]' ).val() ).toBe(
			'https://test.test/wp-admin/admin.php?page=hcaptcha&auto-setup=1&hcaptcha_onboarding_nonce=auto_setup_nonce',
		);
	} );

	test( 'automatic setup completion on General clears its session flag and shows congrats', () => {
		sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
		bootOnboarding(
			{
				page: 'general',
				currentStep: 'step 9',
			},
			getGeneralDom(),
		);

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'completed' } ),
		);
		expect( document.body.textContent ).toContain( 'Congrats — setup complete!' );
		expect( sessionStorage.getItem( 'hcapOnbAutoSetup' ) ).toBeNull();
	} );

	// ─── welcome modal ────────────────────────────────────────────────────────

	test( 'step 1 on general page shows welcome modal; Let\'s Go builds panel and step-1 tooltip', () => {
		bootOnboarding( { currentStep: 'step 1' } );

		expect( document.body.textContent ).toContain( 'Welcome to hCaptcha for WordPress' );
		expect( $( '.hcap-onb-panel' ).length ).toBe( 0 );

		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers(); // 180 ms positioning timer

		expect( $( '.hcap-onb-panel' ).length ).toBe( 1 );
		expect( $( '.hcap-onb-tip-text' ).first().text() ).toBe( 'Get your keys at hcaptcha.com' );

		const $signupLinks = $( '.hcap-onb-signup-link' );

		expect( $signupLinks ).toHaveLength( 2 );
		$signupLinks.each( function() {
			expect( $( this ).text() ).toBe( 'Get your keys at hcaptcha.com' );
			expect( $( this ).attr( 'href' ) ).toBe( defaultOnboardingObject.signupUrl );
			expect( $( this ).attr( 'target' ) ).toBe( '_blank' );
			expect( $( this ).attr( 'rel' ) ).toBe( 'noopener noreferrer' );
		} );
	} );

	test( 'clicking the welcome overlay also dismisses and proceeds', () => {
		bootOnboarding( { currentStep: 'step 1' } );

		$( '.hcap-onb-modal-overlay' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		expect( $( '.hcap-onb-panel' ).length ).toBe( 1 );
		expect( $( '.hcap-onb-modal-overlay' ).length ).toBe( 0 );
	} );

	test( 'welcome modal is built without the animated icon when iconAnimatedUrl is empty', () => {
		bootOnboarding( { currentStep: 'step 1', iconAnimatedUrl: '' } );

		expect( $( '.hcap-onb-modal .hcap-onb-icon' ).length ).toBe( 0 );
		expect( document.body.textContent ).toContain( 'Welcome to hCaptcha for WordPress' );
	} );

	// ─── step-1 tooltip: video link ───────────────────────────────────────────

	test( 'step-1 tooltip has a video link that opens the video modal on click', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		expect( $( '.hcap-onb-video-link' ).length ).toBe( 1 );

		$( '.hcap-onb-video-link' ).trigger( 'click' );

		expect( document.body.textContent ).toContain( 'Quick Setup Video' );
	} );

	test( 'video link keydown Enter opens the video modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		$( '.hcap-onb-video-link' ).trigger( $.Event( 'keydown', { key: 'Enter' } ) );

		expect( document.body.textContent ).toContain( 'Quick Setup Video' );
	} );

	test( 'video link keydown Space opens the video modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		$( '.hcap-onb-video-link' ).trigger( $.Event( 'keydown', { key: ' ' } ) );

		expect( document.body.textContent ).toContain( 'Quick Setup Video' );
	} );

	test( 'video link keydown Spacebar opens the video modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		$( '.hcap-onb-video-link' ).trigger( $.Event( 'keydown', { key: 'Spacebar' } ) );

		expect( document.body.textContent ).toContain( 'Quick Setup Video' );
	} );

	test( 'video link keydown non-trigger key does not open the video modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		$( '.hcap-onb-video-link' ).trigger( $.Event( 'keydown', { key: 'Tab' } ) );

		expect( $( '.hcap-onb-modal.video' ).length ).toBe( 0 );
	} );

	// ─── video modal ──────────────────────────────────────────────────────────

	test( 'video modal overlay click dismisses the modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		expect( $( '.hcap-onb-modal.video' ).length ).toBe( 1 );
		$( '.hcap-onb-modal-overlay' ).trigger( 'click' );

		expect( $( '.hcap-onb-modal.video' ).length ).toBe( 0 );
	} );

	test( 'video modal close button dismisses the modal', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		$( '.hcap-onb-video-close' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		expect( $( '.hcap-onb-modal.video' ).length ).toBe( 0 );
	} );

	test( 'toEmbedUrl converts watch?v= URL to embed format', () => {
		bootOnboarding( {
			currentStep: 'step 1',
			videoUrl: 'https://www.youtube.com/watch?v=abc123',
		} );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		const src = $( '.hcap-onb-modal.video iframe' ).attr( 'src' );

		expect( src ).toContain( 'embed/abc123' );
	} );

	test( 'toEmbedUrl returns original URL when no recognisable video ID is present', () => {
		bootOnboarding( {
			currentStep: 'step 1',
			videoUrl: 'https://example.com/some-video',
		} );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		const src = $( '.hcap-onb-modal.video iframe' ).attr( 'src' );

		expect( src ).toBe( 'https://example.com/some-video' );
	} );

	// ─── choice modal ─────────────────────────────────────────────────────────

	test( 'choice modal overlay click dismisses and goes to step 4', () => {
		bootOnboarding();

		$( '.hcap-onb-done' ).trigger( 'click' );
		$( '.hcap-onb-modal-overlay' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 4' } ),
		);
		expect( $( '.hcap-onb-modal-overlay' ).length ).toBe( 0 );
	} );

	test( 'choice modal is built without icon when iconAnimatedUrl is empty', () => {
		bootOnboarding( { iconAnimatedUrl: '' } );
		$( '.hcap-onb-done' ).trigger( 'click' );

		expect( $( '.hcap-onb-modal .hcap-onb-icon' ).length ).toBe( 0 );
		expect( document.body.textContent ).toContain( 'How would you like to continue?' );
	} );

	// ─── panel close button ───────────────────────────────────────────────────

	test( 'panel close button removes the panel and posts completed', () => {
		bootOnboarding();

		$( '.hcap-onb-close' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'completed' } ),
		);
		expect( $( '.hcap-onb-panel' ).length ).toBe( 0 );
	} );

	// ─── panel built without icon ─────────────────────────────────────────────

	test( 'panel is built without the animated icon when iconAnimatedUrl is empty', () => {
		bootOnboarding( { iconAnimatedUrl: '' } );

		expect( $( '.hcap-onb-panel .hcap-onb-icon' ).length ).toBe( 0 );
		expect( $( '.hcap-onb-panel' ).length ).toBe( 1 );
	} );

	// ─── panel navigation: click ──────────────────────────────────────────────

	test( 'clicking a general-page step in the panel navigates to the general URL', () => {
		bootOnboarding( { page: 'integrations', currentStep: 'step 8' }, getIntegrationsDom() );
		$( '.hcap-onb-list li[data-step="2"]' ).trigger( 'click' );

		expect( locationHref ).toContain( 'onboarding_step=2' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
		expect( locationHref ).toContain( 'page=hcaptcha' );
	} );

	test.each( [
		[ 'general', 4, 5, getGeneralDom, '#force_1', 'click' ],
		[ 'antispam', 6, 7, getAntiSpamDom, '#honeypot_1', 'Enter' ],
		[ 'integrations', 8, 9, getIntegrationsDom, '#integration-enabled', 'click' ],
		[ 'integrations', 8, 9, getIntegrationsDom, '#integration-enabled', 'Enter' ],
		[ 'integrations', 9, 8, getIntegrationsDom, '#integration-enabled', ' ' ],
	] )( '%s keeps edits when going from step %i to %i', ( page, from, to, dom, selector, key ) => {
		const cfg = bootOnboarding( { page, currentStep: 'step ' + from }, dom() );
		$( selector ).prop( 'checked', true );
		const event = key === 'click' ? 'click' : $.Event( 'keydown', { key } );
		$( '.hcap-onb-list li[data-step="' + to + '"]' ).trigger( event );
		expect( locationHref ).toBe( 'http://localhost/' );
		expect( cfg.currentStep ).toBe( 'step ' + to );
		expect( postSpy ).toHaveBeenCalledWith( cfg.ajaxUrl, expect.objectContaining( { value: cfg.currentStep } ) );
		expect( $( '.hcap-onb-step.current' ).data( 'step' ) ).toBe( to );
		expect( $( selector ).prop( 'checked' ) ).toBe( true );
		expect( $( '.hcap-onb-unsaved' ) ).toHaveLength( 0 );
	} );

	test.each( [
		[ 'general', 4, 5, 6, getGeneralDom, '#force_1' ],
		[ 'antispam', 6, 7, 8, getAntiSpamDom, '#honeypot_1' ],
		[ 'integrations', 8, 9, 2, getIntegrationsDom, '#integration-enabled' ],
	] )( '%s offers the local save step before leaving with changes', ( page, from, save, to, dom, selector ) => {
		const cfg = bootOnboarding( { page, currentStep: 'step ' + from }, dom() );
		$( selector ).prop( 'checked', true );
		$( '.hcap-onb-list li[data-step="' + to + '"]' ).trigger( $.Event( 'keydown', { key: 'Enter' } ) );
		expect( locationHref ).toBe( 'http://localhost/' );
		expect( postSpy ).not.toHaveBeenCalled();
		expect( $( '.hcap-onb-unsaved' ).text() ).toContain( cfg.i18n.unsavedChanges );
		$( '.hcap-onb-go-save' ).trigger( 'click' );
		expect( cfg.currentStep ).toBe( 'step ' + save );
		expect( $( selector ).prop( 'checked' ) ).toBe( true );
		expect( $( '.hcap-onb-unsaved' ) ).toHaveLength( 0 );
		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	test( 'only explicit discard leaves a changed page, and reverting edits removes the prompt', () => {
		const cfg = bootOnboarding( { page: 'integrations', currentStep: 'step 8' }, getIntegrationsDom() );
		const $destination = $( '.hcap-onb-step[data-step="6"]' );
		$( '#integration-enabled' ).prop( 'checked', true );
		$destination.trigger( 'click' );
		$( '.hcap-onb-cancel' ).trigger( 'click' );
		expect( $( '.hcap-onb-unsaved' ) ).toHaveLength( 0 );
		expect( cfg.currentStep ).toBe( 'step 8' );
		expect( locationHref ).toBe( 'http://localhost/' );
		$destination.trigger( 'click' );
		$( '.hcap-onb-discard' ).trigger( 'click' );
		expect( locationHref ).toContain( 'page=hcaptcha-antispampage' );
		expect( locationHref ).toContain( 'onboarding_step=6' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
		expect( postSpy ).not.toHaveBeenCalled();

		locationHref = 'http://localhost/';
		$( '#integration-enabled' ).prop( 'checked', false );
		$destination.trigger( 'click' );
		expect( locationHref ).toContain( 'onboarding_step=6' );
		expect( $( '.hcap-onb-unsaved' ) ).toHaveLength( 0 );
	} );

	test( 'clicking an integrations-page step in the panel navigates to the integrations URL', () => {
		bootOnboarding();
		$( '.hcap-onb-list li[data-step="8"]' ).trigger( 'click' );

		expect( locationHref ).toContain( 'onboarding_step=8' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
		expect( locationHref ).toContain( 'page=hcaptcha-integrations' );
	} );

	test( 'clicking an Anti-Spam step in the panel navigates to the Anti-Spam URL', () => {
		bootOnboarding();
		$( '.hcap-onb-list li[data-step="6"]' ).trigger( 'click' );

		expect( locationHref ).toContain( 'onboarding_step=6' );
		expect( locationHref ).toContain( 'page=hcaptcha-antispampage' );
	} );

	test( 'clicking the signup link does not navigate to a wizard step', () => {
		bootOnboarding();
		const event = $.Event( 'click' );
		event.preventDefault();
		$( '.hcap-onb-panel .hcap-onb-signup-link' ).trigger( event );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	test( 'clicking a list item with data-step=0 does not navigate', () => {
		bootOnboarding();
		// Manually inject an invalid step item
		$( '.hcap-onb-list' ).append( '<li class="hcap-onb-step" data-step="0">Bad</li>' );
		$( '.hcap-onb-list li[data-step="0"]' ).trigger( 'click' );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	// ─── panel navigation: keydown ────────────────────────────────────────────

	test( 'keydown Enter on panel step item navigates', () => {
		bootOnboarding( { page: 'antispam', currentStep: 'step 6' }, getAntiSpamDom() );
		$( '.hcap-onb-list li[data-step="2"]' ).trigger( $.Event( 'keydown', { key: 'Enter' } ) );

		expect( locationHref ).toContain( 'onboarding_step=2' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
	} );

	test( 'keydown Enter on the signup link does not navigate to a wizard step', () => {
		bootOnboarding();
		$( '.hcap-onb-panel .hcap-onb-signup-link' ).trigger( $.Event( 'keydown', { key: 'Enter' } ) );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	test( 'keydown Space on panel step item navigates', () => {
		bootOnboarding( { page: 'antispam', currentStep: 'step 6' }, getAntiSpamDom() );
		$( '.hcap-onb-list li[data-step="2"]' ).trigger( $.Event( 'keydown', { key: ' ' } ) );

		expect( locationHref ).toContain( 'onboarding_step=2' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
	} );

	test( 'keydown Spacebar on panel step item navigates', () => {
		bootOnboarding( { page: 'antispam', currentStep: 'step 6' }, getAntiSpamDom() );
		$( '.hcap-onb-list li[data-step="2"]' ).trigger( $.Event( 'keydown', { key: 'Spacebar' } ) );

		expect( locationHref ).toContain( 'onboarding_step=2' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=step_nonce' );
	} );

	test( 'keydown non-trigger key on panel step does not navigate', () => {
		bootOnboarding();
		$( '.hcap-onb-list li[data-step="2"]' ).trigger( $.Event( 'keydown', { key: 'Tab' } ) );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	test( 'keydown Enter on panel step item with n=0 does not navigate', () => {
		bootOnboarding();
		$( '.hcap-onb-list' ).append( '<li class="hcap-onb-step" data-step="0">Bad</li>' );
		$( '.hcap-onb-list li[data-step="0"]' ).trigger( $.Event( 'keydown', { key: 'Enter' } ) );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	// ─── Escape closes tooltip ────────────────────────────────────────────────

	test( 'Escape keydown removes the tooltip', () => {
		bootOnboarding();
		jest.runAllTimers();

		expect( $( '.hcap-onb-tip' ).length ).toBe( 1 );
		$( document ).trigger( $.Event( 'keydown', { key: 'Escape' } ) );

		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );

	test( 'Escape keydown when no tooltip is a no-op', () => {
		bootOnboarding( { currentStep: 'step 9' } ); // no tooltip rendered

		expect( () => {
			$( document ).trigger( $.Event( 'keydown', { key: 'Escape' } ) );
		} ).not.toThrow();
	} );

	// ─── showStep: target on wrong page ───────────────────────────────────────

	test( 'showStep returns early when target step belongs to another page', () => {
		// Step 7 belongs to Anti-Spam; General has no tooltip for it.
		bootOnboarding( { page: 'general', currentStep: 'step 7' } );
		jest.runAllTimers();

		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
		expect( $( '.hcap-onb-panel' ).length ).toBe( 0 );
	} );

	test( 'showStep returns early when the target element is not found in the DOM', () => {
		// selector for step 4 is #force_1; boot without that element
		bootOnboarding( {
			currentStep: 'step 4',
			selectors: {
				...defaultOnboardingObject.selectors,
				general: {
					...defaultOnboardingObject.selectors.general,
					force: '#nonexistent_element',
				},
			},
		} );
		jest.runAllTimers();

		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );

	// ─── showStep: closed section h3 ─────────────────────────────────────────

	test( 'showStep clicks a closed h3 to expand the settings section', () => {
		const triggerSpy = jest.spyOn( $.fn, 'trigger' );

		bootOnboarding( { currentStep: 'step 4' }, `
			<h3 class="closed">Section</h3>
			<table><tbody><tr><td><input id="force_1" type="checkbox" /></td></tr></tbody></table>
			<form id="hcaptcha-options"><input id="submit" type="submit" /></form>
		` );
		jest.runAllTimers();

		const clickedH3 = triggerSpy.mock.calls.some(
			( [ event ] ) => event === 'click' && triggerSpy.mock.instances.some(
				( el ) => el[ 0 ] && el[ 0 ].matches && el[ 0 ].matches( 'h3.closed' ),
			),
		);

		expect( clickedH3 ).toBe( true );
		triggerSpy.mockRestore();
	} );

	// ─── showStep: tooltip positioning clamps ─────────────────────────────────

	test( 'tooltip left is clamped when it would overflow the right edge of the viewport', () => {
		// outerWidth for the tooltip returns 100; window width is 50 → left will be clamped.
		jest.spyOn( $.fn, 'width' ).mockImplementation( function() {
			if ( this[ 0 ] === window ) {
				return 50;
			}
			return 100;
		} );
		jest.spyOn( $.fn, 'offset' ).mockRestore();
		jest.spyOn( $.fn, 'offset' ).mockImplementation( () => ( { top: 100, left: 0 } ) );

		bootOnboarding( { currentStep: 'step 4' } );
		jest.runAllTimers();

		const left = parseInt( $( '.hcap-onb-tip' ).css( 'left' ), 10 );

		expect( left ).toBeLessThanOrEqual( 50 );
		$.fn.width.mockRestore();
	} );

	test( 'tooltip top is clamped to 10 when it would go above the viewport', () => {
		jest.spyOn( $.fn, 'offset' ).mockRestore();
		// Target is at top:0, and tooltip height is 50 → top = 0 - 25 + 0 = -25 → clamped to 10
		jest.spyOn( $.fn, 'offset' ).mockImplementation( () => ( { top: 0, left: 0 } ) );
		jest.spyOn( $.fn, 'outerHeight' ).mockRestore();
		jest.spyOn( $.fn, 'outerHeight' ).mockImplementation( () => 50 );

		bootOnboarding( { currentStep: 'step 4' } );
		jest.runAllTimers();

		const top = parseInt( $( '.hcap-onb-tip' ).css( 'top' ), 10 );

		expect( top ).toBe( 10 );
		$.fn.outerHeight.mockRestore();
		jest.spyOn( $.fn, 'outerHeight' ).mockImplementation( () => 50 );
	} );

	test( 'positioning setTimeout is a no-op when tooltip is removed before it fires', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		// Remove tooltip before the 180 ms positioning timer fires.
		$( '.hcap-onb-tip' ).remove();
		window.hCaptchaOnboarding.__tooltip = null;

		expect( () => jest.runAllTimers() ).not.toThrow();
	} );

	// ─── resize handler ───────────────────────────────────────────────────────

	test( 'resize event repositions the tooltip when one is visible', () => {
		bootOnboarding();
		jest.runAllTimers();

		const tipBefore = $( '.hcap-onb-tip' ).length;

		$( window ).trigger( 'resize.hcapOnb' );
		jest.runAllTimers();

		expect( $( '.hcap-onb-tip' ).length ).toBe( tipBefore );
	} );

	test( 'resize event is a no-op when no tooltip is visible', () => {
		bootOnboarding( { currentStep: 'step 9' } ); // step 9 has no target → no tooltip

		expect( () => {
			$( window ).trigger( 'resize.hcapOnb' );
		} ).not.toThrow();
	} );

	test( 'resize handler does nothing when tooltip step belongs to another page', () => {
		// Boot on integrations at step 8, but artificially trigger resize
		bootOnboarding( { page: 'integrations', currentStep: 'step 8' }, getIntegrationsDom() );
		jest.runAllTimers();

		// Remove the tip to simulate a case where the tip was shown for a different page step.
		$( '.hcap-onb-tip' ).remove();
		// Override currentStep so that the step is for the general page.
		window.HCaptchaOnboardingObject.currentStep = 'step 3';

		expect( () => {
			$( window ).trigger( 'resize.hcapOnb' );
		} ).not.toThrow();
	} );

	// ─── step 5 done → save General ────────────────────────────────────────────

	test( 'done button on step 5 saves General and prepares Anti-Spam', () => {
		bootOnboarding( { currentStep: 'step 5' } );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();
		jest.runAllTimers();

		$( '.hcap-onb-done' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 6' } ),
		);
		expect( form.submit ).toHaveBeenCalledTimes( 1 );
		expect( sessionStorage.getItem( 'hcapOnbGoAntiSpam' ) ).toBe( '1' );
	} );

	test( 'Anti-Spam steps highlight bot detection and save before Integrations', () => {
		bootOnboarding( { page: 'antispam', currentStep: 'step 6' }, getAntiSpamDom() );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();

		expect( $( '.hcap-onb-tip-text' ).first().text() ).toBe( 'Review bot detection options' );
		$( '.hcap-onb-done' ).trigger( 'click' );
		expect( $( '.hcap-onb-tip-text' ).first().text() ).toBe( 'Save settings' );
		$( '.hcap-onb-done' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 8' } ),
		);
		expect( form.submit ).toHaveBeenCalledTimes( 1 );
		expect( sessionStorage.getItem( 'hcapOnbGoIntegrations' ) ).toBe( '1' );
	} );

	// ─── step 9 done → congrats modal ─────────────────────────────────────────

	test( 'step 9 saves first and only completes when the submitted selection is persisted', () => {
		const cfg = { page: 'integrations', currentStep: 'step 9' };
		bootOnboarding( cfg, getIntegrationsDom() );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();
		$( '#integration-enabled' ).prop( 'checked', true );
		$( '.hcap-onb-done' ).trigger( 'click' );
		expect( form.submit ).toHaveBeenCalledTimes( 1 );
		expect( postSpy ).not.toHaveBeenCalled();
		expect( document.body.textContent ).not.toContain( 'Congrats' );
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			const reloaded = bootOnboarding( cfg, getIntegrationsDom().replace( 'id="integration-enabled"', 'id="integration-enabled" checked' ) );
			expect( document.body.textContent ).toContain( 'Congrats — setup complete!' );
			expect( postSpy ).toHaveBeenCalledTimes( 1 );
			expect( postSpy ).toHaveBeenCalledWith( reloaded.ajaxUrl, expect.objectContaining( { value: 'completed' } ) );
			expect( sessionStorage.getItem( 'hcapOnbIntegrations' ) ).toBeNull();
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test.each( [ 'Close', 'Escape' ] )( '%s dismisses congratulations without a review or another save', ( action ) => {
		sessionStorage.setItem( 'hcapOnbIntegrations', '' );
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );
			const form = document.getElementById( 'hcaptcha-options' );
			form.submit = jest.fn();
			const close = $( '.hcap-onb-modal button' );
			expect( close.text() ).toBe( 'Close' );
			expect( document.activeElement ).toBe( close[ 0 ] );
			if ( action === 'Escape' ) {
				close.trigger( $.Event( 'keydown', { key: 'Escape' } ) );
			} else {
				close.trigger( 'click' );
			}
			expect( $( '.hcap-onb-modal, .hcap-onb-modal-overlay' ) ).toHaveLength( 0 );
			expect( form.submit ).not.toHaveBeenCalled();
			expect( postSpy ).toHaveBeenCalledTimes( 1 );
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test( 'a stale automatic setup flag cannot complete manual Integrations before saving', () => {
		sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
		bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );
		expect( postSpy ).not.toHaveBeenCalled();
		expect( sessionStorage.getItem( 'hcapOnbAutoSetup' ) ).toBeNull();
		expect( $( '.hcap-onb-done' ) ).toHaveLength( 1 );
	} );

	test.each( [ 'storage', 'network' ] )( 'step 9 stays available after a %s failure while marking completion', ( failure ) => {
		sessionStorage.setItem( 'hcapOnbIntegrations', '' );
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			const response = $.Deferred();
			postSpy.mockReturnValueOnce( response );
			const cfg = bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );
			if ( failure === 'storage' ) {
				response.resolve( { success: false } );
			} else {
				response.reject();
			}
			expect( $( '.hcap-onb-modal' ) ).toHaveLength( 0 );
			expect( $( '.hcap-onb-done' ) ).toHaveLength( 1 );
			expect( document.body.textContent ).toContain( cfg.i18n.finishError );
			expect( postSpy ).toHaveBeenCalledTimes( 1 );
			const form = document.getElementById( 'hcaptcha-options' );
			form.submit = jest.fn();
			$( '.hcap-onb-done' ).trigger( 'click' );
			expect( form.submit ).toHaveBeenCalledTimes( 1 );
			expect( postSpy ).toHaveBeenCalledTimes( 1 );
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test.each( [
		[ 'a missing form', '' ],
		[ 'a settings error', '<div class="settings-error notice-error"></div>' + getIntegrationsDom() ],
	] )( '%s blocks completion even when the selection is empty', ( reason, dom ) => {
		sessionStorage.setItem( 'hcapOnbIntegrations', '' );
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, dom );
			expect( postSpy ).not.toHaveBeenCalled();
			expect( $( '.hcap-onb-modal' ) ).toHaveLength( 0 );
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test( 'congrats modal rate button click schedules a dismiss via setTimeout', () => {
		sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
		bootOnboarding( { page: 'general', currentStep: 'step 9' } );

		expect( $( '.hcap-onb-modal' ).length ).toBe( 1 );

		$( '.hcap-onb-modal a.button' ).trigger( 'click' );
		jest.runAllTimers();

		expect( $( '.hcap-onb-modal' ).length ).toBe( 0 );
	} );

	test( 'clicking the overlay dismisses the automatic setup congratulations', () => {
		sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
		bootOnboarding( { page: 'general', currentStep: 'step 9' } );

		expect( document.body.textContent ).toContain( 'Congrats — setup complete!' );

		expect( () => $( '.hcap-onb-modal-overlay' ).trigger( 'click' ) ).not.toThrow();
		expect( $( '.hcap-onb-modal-overlay' ).length ).toBe( 0 );
	} );

	// ─── form submit: step 5 general ─────────────────────────────────────────

	test( 'form submit on step 5 (general) posts step 6 and sets sessionStorage flag', () => {
		bootOnboarding( { currentStep: 'step 5' } );

		document.getElementById( 'hcaptcha-options' ).submit = jest.fn();

		$( '#hcaptcha-options' ).trigger( 'submit' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 6' } ),
		);
		expect( sessionStorage.getItem( 'hcapOnbGoAntiSpam' ) ).toBe( '1' );
	} );

	test( 'form submit on other steps is a no-op for post', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		postSpy.mockClear();

		document.getElementById( 'hcaptcha-options' ).submit = jest.fn();

		$( '#hcaptcha-options' ).trigger( 'submit' );

		// postSpy may have been called via goToWizardStep but not via form submit handler.
		expect( postSpy ).not.toHaveBeenCalled();
	} );

	// ─── form submit: step 9 integrations ────────────────────────────────────

	test( 'does not congratulate when the saved form is missing a selected integration', () => {
		sessionStorage.setItem( 'hcapOnbIntegrations', 'expected' );
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );
			expect( document.body.textContent ).not.toContain( 'Congrats' );
			expect( postSpy ).not.toHaveBeenCalled();
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test( 'form submit on step 9 (integrations, second time) allows normal submit', () => {
		bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );

		const form = document.getElementById( 'hcaptcha-options' );

		form.submit = jest.fn();

		// The first submission records the selection before calling the native submit method.
		$( '#hcaptcha-options' ).trigger( 'submit' );
		jest.runAllTimers();

		// Second submit: hcapOnbSubmitting is true → just return, no new congrats modal.
		window.HCaptchaOnboardingObject.currentStep = 'step 9';
		const beforeCalls = postSpy.mock.calls.length;
		const event = $.Event( 'submit' );
		event.preventDefault = jest.fn();
		$( '#hcaptcha-options' ).trigger( event );

		expect( postSpy.mock.calls.length ).toBe( beforeCalls );
		expect( event.preventDefault ).not.toHaveBeenCalled();
		expect( document.body.textContent ).not.toContain( 'Congrats' );
	} );

	test( 'skips settings submission when the form disappears before the update completes', () => {
		bootOnboarding( { currentStep: 'step 5' } );
		const deferred = $.Deferred();
		postSpy.mockImplementationOnce( () => deferred );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();

		$( form ).trigger( 'submit' );
		form.remove();
		deferred.resolve( { success: true } );

		expect( form.submit ).not.toHaveBeenCalled();
		expect( sessionStorage.getItem( 'hcapOnbGoAntiSpam' ) ).toBe( '1' );
	} );

	test( 'form submit step 9: fallback trigger click when form.submit throws', () => {
		bootOnboarding( { page: 'integrations', currentStep: 'step 9' }, getIntegrationsDom() );

		const form = document.getElementById( 'hcaptcha-options' );

		form.submit = jest.fn( () => {
			throw new Error( 'submit blocked' );
		} );
		form.requestSubmit = jest.fn();

		const submitClickSpy = jest.fn();

		$( '#hcaptcha-options [type="submit"]' ).on( 'click', submitClickSpy );

		$( '#hcaptcha-options' ).trigger( 'submit' );
		$( '.hcap-onb-modal-overlay' ).trigger( 'click' );
		jest.runAllTimers();

		expect( submitClickSpy ).toHaveBeenCalledTimes( 1 );
	} );

	// ─── runAutomaticSetupOnGeneralPage: form.submit not a function ───────────

	test( 'automatic setup falls back to window.location.href when form has no submit method', () => {
		bootOnboarding();

		// Simulate a browser that cannot submit the form.
		const form = document.getElementById( 'hcaptcha-options' );

		form.submit = 'not-a-function';
		const submitSpy = jest.spyOn( HTMLFormElement.prototype, 'submit' ).mockImplementation( () => {
			throw new Error( 'submit blocked' );
		} );

		$( '.hcap-onb-done' ).trigger( 'click' );
		$( '.hcap-onb-auto-setup' ).trigger( 'click' );

		expect( locationHref ).toContain( 'auto-setup=1' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=auto_setup_nonce' );
		submitSpy.mockRestore();
	} );

	test( 'automatic setup falls back to window.location.href when form element is absent', () => {
		// Boot with step 3, but no #hcaptcha-options form in DOM → form is null → setLocationHref is called.
		bootOnboarding( { currentStep: 'step 3' }, `
			<div class="hcaptcha-section-antispam"></div>
			<table><tbody>
				<tr><td><input id="site_key" type="text" value="site-key" /></td></tr>
				<tr><td><input id="secret_key" type="text" value="secret-key" /></td></tr>
				<tr><td><select name="hcaptcha_settings[mode]"><option value="live" selected>Live</option></select></td></tr>
				<tr><td><button id="check_config" type="button">Check Config</button></td></tr>
			</tbody></table>
		` );
		jest.runAllTimers();

		$( '.hcap-onb-done' ).trigger( 'click' );
		$( '.hcap-onb-auto-setup' ).trigger( 'click' );

		expect( locationHref ).toContain( 'auto-setup=1' );
		expect( locationHref ).toContain( 'hcaptcha_onboarding_nonce=auto_setup_nonce' );
	} );

	// ─── sessionStorage catch in runAutomaticSetupOnGeneralPage ──────────────

	test( 'automatic setup handles sessionStorage.setItem throwing', () => {
		bootOnboarding();

		sessionStorage.setItem.bind( sessionStorage );

		jest.spyOn( Storage.prototype, 'setItem' ).mockImplementationOnce( () => {
			throw new Error( 'storage full' );
		} );

		const form = document.getElementById( 'hcaptcha-options' );

		form.submit = jest.fn();

		expect( () => {
			$( '.hcap-onb-done' ).trigger( 'click' );
			$( '.hcap-onb-auto-setup' ).trigger( 'click' );
		} ).not.toThrow();

		Storage.prototype.setItem.mockRestore();
	} );

	// ─── sessionStorage catch in form submit step 6 ───────────────────────────

	test( 'form submit step 6: handles sessionStorage.setItem throwing', () => {
		bootOnboarding( { currentStep: 'step 6' } );

		document.getElementById( 'hcaptcha-options' ).submit = jest.fn();

		jest.spyOn( Storage.prototype, 'setItem' ).mockImplementationOnce( () => {
			throw new Error( 'storage full' );
		} );

		expect( () => {
			$( '#hcaptcha-options' ).trigger( 'submit' );
		} ).not.toThrow();

		Storage.prototype.setItem.mockRestore();
	} );

	// ─── init: redirects after saving a settings page ─────────────────────────

	test( 'init redirects to Anti-Spam after saving General', () => {
		sessionStorage.setItem( 'hcapOnbGoAntiSpam', '1' );
		bootOnboarding( { page: 'general', currentStep: 'step 6' } );

		expect( locationHref ).toContain( 'page=hcaptcha-antispampage' );
		expect( sessionStorage.getItem( 'hcapOnbGoAntiSpam' ) ).toBeNull();
	} );

	test( 'init redirects to integrations when goIntegrations session flag is set at step 8', () => {
		sessionStorage.setItem( 'hcapOnbGoIntegrations', '1' );
		bootOnboarding( { page: 'antispam', currentStep: 'step 8' } );

		expect( locationHref ).toContain( 'page=hcaptcha-integrations' );
		expect( sessionStorage.getItem( 'hcapOnbGoIntegrations' ) ).toBeNull();
	} );

	test.each( [
		[ 'general', 'step 6', 'page=hcaptcha-antispampage' ],
		[ 'antispam', 'step 8', 'page=hcaptcha-integrations' ],
	] )( 'resumes %s when browser storage is blocked', ( page, currentStep, destination ) => {
		const blocked = jest.spyOn( Storage.prototype, 'getItem' ).mockImplementation( () => {
			throw new Error( 'Storage unavailable' );
		} );

		try {
			bootOnboarding( { page, currentStep } );
			expect( locationHref ).toContain( destination );
		} finally {
			blocked.mockRestore();
		}
	} );

	test( 'a successful WordPress save can resume without a stored flag', () => {
		window.history.replaceState( {}, '', '/?settings-updated=true' );
		try {
			bootOnboarding( { page: 'general', currentStep: 'step 6' } );
			expect( locationHref ).toContain( 'page=hcaptcha-antispampage' );
		} finally {
			window.history.replaceState( {}, '', '/' );
		}
	} );

	test( 'init does not redirect when goIntegrations flag is absent at step 8', () => {
		bootOnboarding( { page: 'antispam', currentStep: 'step 8' } );

		expect( locationHref ).toBe( 'http://localhost/' );
	} );

	// ─── init: early return when step belongs to the other page ───────────────

	test( 'init returns early without panel when current step belongs to the other page', () => {
		// General page at step 7 (integration step) → early return after goIntegrations check.
		bootOnboarding( { page: 'general', currentStep: 'step 7' } );

		expect( $( '.hcap-onb-panel' ).length ).toBe( 0 );
	} );

	// ─── stepNumber: no match returns 1 ──────────────────────────────────────

	test( 'stepNumber falls back to 1 when currentStep has no numeric part', () => {
		// 'completed' has no "step N" → stepNumber returns 1 → num=1 on general → welcome modal.
		bootOnboarding( { currentStep: 'completed' } );

		expect( document.body.textContent ).toContain( 'Welcome to hCaptcha for WordPress' );
	} );

	// ─── focus-trigger catch blocks in modal setTimeout ───────────────────────

	test( 'welcome modal setTimeout focus catch does not propagate', () => {
		const origTrigger = $.fn.trigger;

		jest.spyOn( $.fn, 'trigger' ).mockImplementation( function( event ) {
			if ( event === 'focus' ) {
				throw new Error( 'focus blocked' );
			}
			return origTrigger.apply( this, arguments );
		} );

		expect( () => bootOnboarding( { currentStep: 'step 1' } ) ).not.toThrow();
		$.fn.trigger.mockRestore();
	} );

	test( 'choice modal setTimeout focus catch does not propagate', () => {
		const origTrigger = $.fn.trigger;

		jest.spyOn( $.fn, 'trigger' ).mockImplementation( function( event ) {
			if ( event === 'focus' ) {
				throw new Error( 'focus blocked' );
			}
			return origTrigger.apply( this, arguments );
		} );

		expect( () => bootOnboarding() ).not.toThrow();

		// Open choice modal.
		$( '.hcap-onb-done' ).trigger( 'click' );
		expect( () => jest.runOnlyPendingTimers() ).not.toThrow();

		$.fn.trigger.mockRestore();
	} );

	test( 'video modal setTimeout focus catch does not propagate', () => {
		bootOnboarding( { currentStep: 'step 1' } );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		const origTrigger = $.fn.trigger;

		jest.spyOn( $.fn, 'trigger' ).mockImplementation( function( event ) {
			if ( event === 'focus' ) {
				throw new Error( 'focus blocked' );
			}
			return origTrigger.apply( this, arguments );
		} );

		$( '.hcap-onb-video-link' ).trigger( 'click' );

		expect( () => jest.runOnlyPendingTimers() ).not.toThrow();
		$.fn.trigger.mockRestore();
	} );

	test( 'congrats modal setTimeout focus catch does not propagate', () => {
		sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
		const origTrigger = $.fn.trigger;

		jest.spyOn( $.fn, 'trigger' ).mockImplementation( function( event ) {
			if ( event === 'focus' ) {
				throw new Error( 'focus blocked' );
			}
			return origTrigger.apply( this, arguments );
		} );

		try {
			expect( () => bootOnboarding( { page: 'general', currentStep: 'step 9' } ) ).not.toThrow();
			expect( $.fn.trigger ).toHaveBeenCalledWith( 'focus' );
			expect( $( '.hcap-onb-modal button' ).text() ).toBe( 'Close' );
		} finally {
			$.fn.trigger.mockRestore();
		}
	} );

	// ─── scrollIntoView catch ─────────────────────────────────────────────────

	test( 'showStep handles scrollIntoView throwing without propagating', () => {
		Element.prototype.scrollIntoView = jest.fn( () => {
			throw new Error( 'scroll blocked' );
		} );

		expect( () => {
			bootOnboarding( { currentStep: 'step 4' } );
			jest.runAllTimers();
		} ).not.toThrow();
	} );

	// ─── init try/catch for goIntegrations storage ────────────────────────────

	test( 'init catch for sessionStorage access does not propagate', () => {
		sessionStorage.setItem( 'hcapOnbGoIntegrations', '1' );

		jest.spyOn( Storage.prototype, 'getItem' ).mockImplementationOnce( () => {
			throw new Error( 'storage blocked' );
		} );

		expect( () => bootOnboarding( { page: 'general', currentStep: 'step 7' } ) ).not.toThrow();

		Storage.prototype.getItem.mockRestore();
	} );
	test( 'welcome proceed uses step 1 when currentStep is empty', () => {
		bootOnboarding( { currentStep: '' } );

		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();

		expect( $( '.hcap-onb-panel [data-step="1"]' ).hasClass( 'current' ) ).toBe( true );
	} );

	test( 'panel navigation builds URLs without empty params', () => {
		bootOnboarding( {
			page: 'integrations',
			currentStep: 'step 8',
			stepNonce: '',
		}, getIntegrationsDom() );

		$( '.hcap-onb-list li[data-step="2"]' ).trigger( 'click' );

		expect( locationHref ).toContain( 'onboarding_step=2' );
		expect( locationHref ).not.toContain( 'hcaptcha_onboarding_nonce=' );
	} );

	test( 'panel navigation falls back to window.location.href when no test setter is installed', () => {
		jest.resetModules();
		$( document ).off();
		$( window ).off();
		document.body.innerHTML = getGeneralDom();
		window.HCaptchaOnboardingObject = {
			...defaultOnboardingObject,
			currentStep: 'step 3',
		};
		require( '../../../assets/js/onboarding-wizard.js' );
		window.hCaptchaOnboarding( $ );
		jest.runOnlyPendingTimers();
		delete window.hCaptchaOnboarding.setLocationHref;

		expect( () => {
			$( '.hcap-onb-list li[data-step="6"]' ).trigger( 'click' );
		} ).not.toThrow();
	} );

	test( 'video URL conversion handles embed encoding errors', () => {
		const badUrl = 'https://youtu.be/\uD800';

		bootOnboarding( {
			currentStep: 'step 1',
			videoUrl: badUrl,
		} );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		expect( $( '.hcap-onb-modal.video iframe' ).attr( 'src' ) ).toBe( badUrl );
	} );

	test( 'done on a step for a now-different page leaves only the panel visible', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		window.HCaptchaOnboardingObject.page = 'integrations';

		$( '.hcap-onb-done' ).trigger( 'click' );

		expect( $( '.hcap-onb-panel' ).length ).toBe( 1 );
		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );

	test( 'done on step 4 advances to step 5', () => {
		bootOnboarding( { currentStep: 'step 4' } );

		$( '.hcap-onb-done' ).trigger( 'click' );

		expect( postSpy ).toHaveBeenCalledWith(
			'https://test.test/wp-admin/admin-ajax.php',
			expect.objectContaining( { value: 'step 5' } ),
		);
		expect( $( '.hcap-onb-panel [data-step="5"]' ).hasClass( 'current' ) ).toBe( true );
	} );

	test( 'showStep skips scrollIntoView when it is unavailable', () => {
		Element.prototype.scrollIntoView = undefined;

		expect( () => {
			bootOnboarding( { currentStep: 'step 4' } );
			jest.runAllTimers();
		} ).not.toThrow();
	} );

	test( 'positioning timer returns when Escape removes tooltip first', () => {
		bootOnboarding( { currentStep: 'step 4' } );

		$( document ).trigger( $.Event( 'keydown', { key: 'Escape' } ) );

		expect( () => jest.runAllTimers() ).not.toThrow();
		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );

	test( 'resize uses step 1 fallback when currentStep is empty', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		window.HCaptchaOnboardingObject.currentStep = '';

		$( window ).trigger( 'resize.hcapOnb' );
		jest.runAllTimers();

		expect( $( '.hcap-onb-tip-text' ).first().text() ).toBe( 'Get your keys at hcaptcha.com' );
	} );

	test( 'automatic setup continues when sessionStorage is unavailable', () => {
		bootOnboarding();
		const descriptor = Object.getOwnPropertyDescriptor( window, 'sessionStorage' );
		Object.defineProperty( window, 'sessionStorage', {
			configurable: true,
			value: undefined,
		} );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();

		$( '.hcap-onb-done' ).trigger( 'click' );
		$( '.hcap-onb-auto-setup' ).trigger( 'click' );

		expect( form.submit ).toHaveBeenCalledTimes( 1 );
		Object.defineProperty( window, 'sessionStorage', descriptor );
	} );

	test( 'form submit step 5 continues when sessionStorage is unavailable', () => {
		bootOnboarding( { currentStep: 'step 5' } );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();
		const descriptor = Object.getOwnPropertyDescriptor( window, 'sessionStorage' );
		Object.defineProperty( window, 'sessionStorage', {
			configurable: true,
			value: undefined,
		} );

		expect( () => {
			$( '#hcaptcha-options' ).trigger( 'submit' );
		} ).not.toThrow();
		expect( form.submit ).toHaveBeenCalledTimes( 1 );

		Object.defineProperty( window, 'sessionStorage', descriptor );
	} );

	test( 'form submit step 8 returns immediately after submitting flag is set', () => {
		bootOnboarding( { page: 'integrations', currentStep: 'step 8' }, getIntegrationsDom() );
		const form = document.getElementById( 'hcaptcha-options' );
		form.submit = jest.fn();

		$( '#hcaptcha-options' ).trigger( 'submit' );
		$( '.hcap-onb-modal-overlay' ).trigger( 'click' );
		jest.runAllTimers();
		window.HCaptchaOnboardingObject.currentStep = 'step 8';
		const event = $.Event( 'submit' );
		event.preventDefault = jest.fn();

		$( '#hcaptcha-options' ).trigger( event );

		expect( event.preventDefault ).not.toHaveBeenCalled();
	} );
	test( 'video URL conversion handles empty URL fallback', () => {
		bootOnboarding( {
			currentStep: 'step 1',
			videoUrl: '',
		} );
		$( '.hcap-onb-go' ).trigger( 'click' );
		jest.runOnlyPendingTimers();
		$( '.hcap-onb-video-link' ).trigger( 'click' );

		expect( $( '.hcap-onb-modal.video iframe' ).attr( 'src' ) ).toBe( '' );
	} );

	test( 'positioning timer returns when tooltip is removed before it runs', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		$( document ).trigger( $.Event( 'keydown', { key: 'Escape' } ) );

		expect( () => jest.advanceTimersByTime( 180 ) ).not.toThrow();
		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );

	test( 'tooltip positioning keeps left value when it fits viewport', () => {
		const widthSpy = jest.spyOn( $.fn, 'width' ).mockImplementation( function() {
			if ( this.get( 0 ) === window ) {
				return 1000;
			}

			return 100;
		} );

		bootOnboarding( { currentStep: 'step 4' } );
		jest.runOnlyPendingTimers();

		expect( parseInt( $( '.hcap-onb-tip' ).css( 'left' ), 10 ) ).toBeGreaterThan( 0 );
		widthSpy.mockRestore();
	} );

	test( 'form submit uses step 1 fallback when currentStep is empty', () => {
		bootOnboarding( { currentStep: 'step 4' } );
		window.HCaptchaOnboardingObject.currentStep = '';
		postSpy.mockClear();

		$( '#hcaptcha-options' ).trigger( 'submit' );

		expect( postSpy ).not.toHaveBeenCalled();
	} );
	test( 'positioning timer exits when tooltip is removed before first positioning tick', () => {
		jest.resetModules();
		$( document ).off();
		$( window ).off();
		document.body.innerHTML = getGeneralDom();
		window.HCaptchaOnboardingObject = {
			...defaultOnboardingObject,
			currentStep: 'step 4',
		};
		require( '../../../assets/js/onboarding-wizard.js' );
		window.hCaptchaOnboarding.setLocationHref = ( url ) => {
			locationHref = url;
		};
		window.hCaptchaOnboarding( $ );

		$( document ).trigger( $.Event( 'keydown', { key: 'Escape' } ) );
		expect( () => jest.advanceTimersByTime( 180 ) ).not.toThrow();
		expect( $( '.hcap-onb-tip' ).length ).toBe( 0 );
	} );
} );
