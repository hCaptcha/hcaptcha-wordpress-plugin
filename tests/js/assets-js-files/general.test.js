/* global HCaptchaGeneralObject, kaggDialog */
// noinspection JSUnresolvedReference, JSUnresolvedFunction, JSUnresolvedVariable

/* eslint-disable no-console */
import $ from 'jquery';

global.jQuery = $;
global.$ = $;

// Mock settings base minimal API used by general.js messages
global.hCaptchaSettingsBase = {
	getStickyHeight: () => 50,
	highlightElement: jest.fn(),
};

// Minimal hCaptcha mock used by general.js
const hCaptchaMockParams = { theme: 'light' };
const hCaptcha = {
	getParams: jest.fn( () => ( { ...hCaptchaMockParams } ) ),
	setParams: jest.fn(),
	bindEvents: jest.fn(),
};

global.hCaptcha = hCaptcha;
global.hcaptcha = {};

// General object defaults
const defaultGeneralObject = {
	activeState: 'Active',
	ajaxUrl: 'https://test.test/wp-admin/admin-ajax.php',
	badJSONError: 'Bad JSON',
	checkConfigAction: 'hcap_check_config',
	checkConfigNonce: 'nonce1',
	checkConfigNotice: 'Please re-check configuration',
	checkingConfigMsg: 'Checking...',
	completeHCaptchaContent: 'Please solve hCaptcha',
	completeHCaptchaTitle: 'hCaptcha needed',
	configMustBeObject: 'Config Params must be a JSON object.',
	detailsState: 'Details',
	disabledState: 'Disabled',
	errorState: 'Error',
	focusState: 'Focus',
	hexValue: 'hex value',
	hoverState: 'Hover',
	invalidJSON: 'Invalid JSON',
	lastValidPreview: 'Showing the last valid config.',
	mainState: 'Main',
	modeLive: 'live',
	modeTestEnterpriseBotDetected: 'test_ent_bot',
	modeTestEnterpriseBotDetectedSiteKey: 'ent-bot-key',
	modeTestEnterpriseSafeEndUser: 'test_ent_safe',
	modeTestEnterpriseSafeEndUserSiteKey: 'ent-safe-key',
	modeTestPublisher: 'test_pub',
	modeTestPublisherSiteKey: 'pub-key',
	reportState: 'Report',
	selectedState: 'Selected',
	siteKey: 'live-key',
	unsavedChanges: 'Unsaved changes',
	validJSON: 'Valid JSON',
	OKBtnText: 'OK',
	CancelBtnText: 'Cancel',
};

global.HCaptchaGeneralObject = { ...defaultGeneralObject };

// WP core runs _.noConflict(), so lodash is available as window.lodash, not _.
global.lodash = {
	debounce: ( func ) => func,
};

let consoleLogSpy;
let consoleWarnSpy;
let consoleInfoSpy;
let consoleErrorSpy;
let consoleClearSpy;

// kaggDialog mock
beforeEach( () => {
	jest.useFakeTimers();
	window.hcaptcha = window.hcaptcha || {};
	consoleLogSpy = jest.spyOn( console, 'log' ).mockImplementation( () => {} );
	consoleWarnSpy = jest.spyOn( console, 'warn' ).mockImplementation( () => {} );
	consoleInfoSpy = jest.spyOn( console, 'info' ).mockImplementation( () => {} );
	consoleErrorSpy = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
	consoleClearSpy = jest.spyOn( console, 'clear' ).mockImplementation( () => {} );
	global.kaggDialog = { confirm: jest.fn( ( cfg ) => cfg?.onAction?.( true ) ) };
	window.hCaptchaBindEvents = jest.fn();
	// Mock scrollIntoView for jsdom.
	Element.prototype.scrollIntoView = jest.fn();
} );

afterEach( () => {
	consoleLogSpy?.mockRestore();
	consoleWarnSpy?.mockRestore();
	consoleInfoSpy?.mockRestore();
	consoleErrorSpy?.mockRestore();
	consoleClearSpy?.mockRestore();
	$( document ).off( '.hcaptchaHelper .hcaptchaThemeEditor .hcaptchaThemeEditorDrag' );
	$( window ).off( '.hcaptchaThemeEditor' );
	jest.useRealTimers();
} );

function getDom() {
	// noinspection JSUnresolvedLibraryURL
	return `
<html lang="en">
<body>
<div id="wpwrap">
	<div class="hcaptcha-header-bar"></div>
	<div id="hcaptcha-options">
		<div class="h-captcha"><iframe></iframe></div>
		<textarea name="h-captcha-response"></textarea>
		<input type="hidden" name="hcaptcha-widget-id" value="wid-1" />
	</div>
	<div id="hcaptcha-admin-notices"></div>
	<div id="hcaptcha-message"></div>
	<div class="hcaptcha-general-sample-hcaptcha">
		<textarea name="h-captcha-response"></textarea>
	</div>
	<form class="hcaptcha-general">
		<input id="submit" type="submit" />
		<input id="check_config" type="button" />
		<input id="reset_notifications" type="button" />
		<select name="hcaptcha_settings[mode]">
			<option value="live">live</option>
			<option value="test_pub">test_pub</option>
			<option value="test_ent_safe">test_ent_safe</option>
		</select>
		<span class="key-wrap"><input id="site_key" name="hcaptcha_settings[site_key]" value="live-key" /><span class="helper" style="display:none"></span><span class="helper-content" style="display:none"></span></span>
		<span class="key-wrap"><input id="secret_key" name="hcaptcha_settings[secret_key]" value="secret" /><span class="helper" style="display:none"></span><span class="helper-content" style="display:none"></span></span>
		<select name="hcaptcha_settings[theme]"><option value="light">light</option><option value="dark">dark</option></select>
		<select name="hcaptcha_settings[size]" id="size-select"><option value="normal">normal</option><option value="invisible">invisible</option></select>
		<div id="hcaptcha-invisible-notice" style="display:none"></div>
		<select name="hcaptcha_settings[language]"><option value="en">en</option></select>
		<label><input type="checkbox" name="hcaptcha_settings[custom_themes][]" /></label>
		<div class="hcaptcha-theme-editor-launcher">
			<button type="button" data-theme-editor-open aria-expanded="false">Open</button>
			<span class="hcaptcha-theme-editor-dirty" hidden></span>
			<span data-theme-editor-recovery hidden><button type="button" data-theme-editor-restore>Restore</button></span>
		</div>
		<div class="hcaptcha-theme-editor" hidden data-theme-editor-preview-only="false" data-default-theme='{"palette":{"mode":"light","grey":{"100":"#fafafa"},"primary":{"main":"#00838f"},"warn":{"main":"#eb5757"},"text":{"heading":"#555555","body":"#555555"}},"component":{"checkbox":{"main":{"fill":"#fafafa","border":"#e0e0e0"},"hover":{"fill":"#f5f5f5"}},"button":{"main":{"fill":"#ffffff","text":"#555555"}},"field":{"label":"#222222","input":{"main":{"border":"#d7d7d7","fill":"#ffffff","text":"#14191f"},"error":{"border":"#bf1722","text":"#bf1722"}}},"task":{"selected":{"badge":"#00838f","outline":"#00838f"},"details":{"heading":"#222222","text":"#222222"}},"verifyButton":{"disabled":{"fill":"#919191","border":"#919191","text":"#ffffff"}},"mfaButton":{"main":{"fill":"#00838f","border":"#00838f","text":"#ffffff"}},"textarea":{"disabled":{"fill":"#919191"}}}}'>
			<div data-theme-editor-drag-handle>
				<span class="hcaptcha-theme-editor-dirty" hidden></span>
				<button type="button" data-theme-editor-close>Close</button>
			</div>
			<button type="button" data-theme-editor-tab="visual" class="is-active" aria-selected="true"></button>
			<button type="button" data-theme-editor-tab="json" aria-selected="false"></button>
			<div data-theme-editor-pane="visual" class="is-active">
				<nav>
					<button type="button" class="hcaptcha-theme-editor-nav-button is-active" data-theme-group="palette">Palette</button>
					<span data-theme-editor-component-nav></span>
				</nav>
				<span data-theme-editor-group-title></span>
				<span data-theme-editor-group-description></span>
				<label data-theme-editor-mode-field><select data-theme-editor-mode><option value="light">light</option><option value="dark">dark</option></select></label>
				<div data-theme-editor-fields></div>
				<button type="button" data-theme-editor-reset-section>Reset section</button>
			</div>
			<div data-theme-editor-pane="json" hidden>
				<span class="hcaptcha-theme-editor-json-status is-valid"></span>
				<button type="button" data-theme-editor-format>Format</button>
				<textarea name="hcaptcha_settings[config_params]">{}</textarea>
				<p class="hcaptcha-theme-editor-json-error"></p>
			</div>
			<div data-theme-editor-preview-stage>
				<div data-theme-preview-pane="widget">
					<img data-theme-mock-logo="light">
					<img data-theme-mock-logo="dark" hidden>
				</div>
				<div data-theme-preview-pane="challenge" hidden></div>
			</div>
			<button type="button" class="is-active" data-theme-preview-view="widget" aria-selected="true">Widget</button>
			<button type="button" data-theme-preview-view="challenge" aria-selected="false">Challenge</button>
			<button type="button" class="is-active" data-theme-preview-background="light">Light</button>
			<button type="button" data-theme-preview-background="dark">Dark</button>
			<p data-theme-editor-preview-note>Approximate challenge preview.<br><span data-theme-editor-preview-behavior data-preview-only-text="Changes are shown in this preview only." data-live-text="The real widget in Keys also updates live.">The real widget in Keys also updates live.</span><span data-theme-editor-custom-themes-warning hidden><br>Enable Custom Themes for live preview.</span></p>
			<button type="button" data-theme-editor-show-sample>Show real hCaptcha</button>
			<button type="button" data-theme-editor-reset-theme>Reset theme</button>
		</div>
		<!-- Section toggle target -->
		<h3 class="togglable hcaptcha-section-keys closed"></h3>

	</form>
</div>
<!-- Existing API script -->
<script id="hcaptcha-api" src="https://js.hcaptcha.com/1/api.js"></script>
</body>
</html>
	`;
}

// Load modules after DOM is set in each test
function bootGeneral( domOverrides = {}, hCaptchaReady = true, initialState = {}, mutateDom = () => {} ) {
	jest.resetModules();
	document.body.innerHTML = getDom();

	if ( Object.prototype.hasOwnProperty.call( initialState, 'customThemes' ) ) {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', initialState.customThemes );
	}

	if ( Object.prototype.hasOwnProperty.call( initialState, 'configParams' ) ) {
		$( "textarea[name='hcaptcha_settings[config_params]']" ).val( initialState.configParams );
	}

	if ( Object.prototype.hasOwnProperty.call( initialState, 'previewOnly' ) ) {
		$( '.hcaptcha-theme-editor' ).attr( 'data-theme-editor-preview-only', initialState.previewOnly ? 'true' : 'false' );
	}

	mutateDom();

	Object.assign( window.HCaptchaGeneralObject, defaultGeneralObject, domOverrides );
	require( '../../../assets/js/settings-base.js' );
	require( '../../../assets/js/general.js' );
	// Trigger jQuery ready
	window.hCaptchaGeneral( $ );

	if ( hCaptchaReady ) {
		document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded' ) );
	}
}

describe( 'general.js basics', () => {
	let postSpy;

	beforeEach( () => {
		jest.clearAllMocks();
		// Default $.post mock: call the beforehand method, then resolve success
		postSpy = jest.spyOn( $, 'post' ).mockImplementation( ( opts ) => {
			const d = $.Deferred();
			if ( opts && typeof opts.beforeSend === 'function' ) {
				try {
					opts.beforeSend();
				} catch {
					// ignore
				}
			}
			// emulate async
			setTimeout( () => d.resolve( { success: true, data: 'OK' } ), 0 );
			return d;
		} );
	} );

	afterEach( () => {
		postSpy.mockRestore();
	} );

	test( 'showMessage plumbing via checkConfig beforeSend: sets success class and animates', async () => {
		bootGeneral();
		// provide a solved hcaptcha so it does not open the dialog
		$( 'textarea[name="h-captcha-response"]' ).val( 'token' );
		const animSpy = jest.spyOn( $.fn, 'animate' ).mockImplementation( () => $.fn );
		const offsetSpy = jest.spyOn( $.fn, 'offset' ).mockReturnValue( { top: 0, left: 0 } );

		$( '#check_config' ).trigger( 'click' );
		await Promise.resolve();
		jest.runAllTimers();
		await Promise.resolve();

		// Re-query the last #hcaptcha-message after clearMessage() may create a new one.
		const allMsgEls = document.querySelectorAll( '#hcaptcha-message' );
		const lastMsg = allMsgEls[ allMsgEls.length - 1 ];
		expect( lastMsg.className ).toContain( 'notice-success' );
		expect( animSpy ).toHaveBeenCalled();
		animSpy.mockRestore();
		offsetSpy.mockRestore();
	} );

	test( 'size change toggles invisible notice and calls hCaptchaUpdate', () => {
		bootGeneral();
		const notice = document.getElementById( 'hcaptcha-invisible-notice' );
		expect( notice.style.display ).toBe( 'none' );
		$( '#size-select' ).val( 'invisible' ).trigger( 'change' );
		expect( $( notice ).css( 'display' ) ).not.toBe( 'none' );
		expect( hCaptcha.setParams ).toHaveBeenCalled();
	} );

	test( 'mode change disables/enables key fields and updates sitekey', () => {
		bootGeneral();
		const $mode = $( "select[name='hcaptcha_settings[mode]']" );
		const $site = $( "[name='hcaptcha_settings[site_key]']" );
		const $secret = $( "[name='hcaptcha_settings[secret_key]']" );

		$mode.val( 'test_pub' ).trigger( 'change' );
		expect( $site.attr( 'readonly' ) ).toBe( 'readonly' );
		expect( $secret.attr( 'readonly' ) ).toBe( 'readonly' );
		expect( hCaptcha.setParams ).toHaveBeenCalled();

		$mode.val( 'live' ).trigger( 'change' );
		expect( $site.attr( 'readonly' ) ).toBeUndefined();
		expect( $secret.attr( 'readonly' ) ).toBeUndefined();
	} );

	test( 'applyCustomThemes: bad JSON disables submit and shows error', () => {
		bootGeneral();
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		const updateCount = hCaptcha.setParams.mock.calls.length;

		$cfg.val( '{bad json' ).trigger( 'input' );
		const submit = document.getElementById( 'submit' );

		expect( submit.disabled ).toBe( true );
		expect( $cfg.attr( 'aria-invalid' ) ).toBe( 'true' );
		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-invalid' ) ).toBe( true );
		expect( $( '.hcaptcha-theme-editor-json-error' ).text() ).toContain( 'Bad JSON' );
		expect( hCaptcha.setParams ).toHaveBeenCalledTimes( updateCount );
	} );

	test( 'applyCustomThemes: disabled Custom Themes changes only the editor preview', () => {
		bootGeneral();
		const $custom = $( "input[name='hcaptcha_settings[custom_themes][]']" );
		$custom.prop( 'checked', false );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		hCaptcha.setParams.mockClear();
		$cfg.val( '{"theme":{"palette":{"primary":{"main":"#123456"}}}}' ).trigger( 'input' );

		expect( hCaptcha.setParams ).not.toHaveBeenCalled();
		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-valid' ) ).toBe( true );
	} );

	test( 'credentials change does not disable submit and checkConfig success re-enables', async () => {
		// Post resolves success
		postSpy.mockImplementation( ( opts ) => {
			const d = $.Deferred();
			opts?.beforeSend?.();
			setTimeout( () => d.resolve( { success: true, data: 'OK' } ), 0 );
			return d;
		} );
		bootGeneral();
		const $site = $( "[name='hcaptcha_settings[site_key]']" );
		const submit = document.getElementById( 'submit' );
		$site.val( 'other-key' ).trigger( 'change' );
		expect( submit.getAttribute( 'disabled' ) ).toBe( null );
		// provide response token to avoid dialog
		$( 'textarea[name="h-captcha-response"]' ).val( 'token' );
		$( '#check_config' ).trigger( 'click' );
		await Promise.resolve();
		jest.runAllTimers();
		expect( submit.getAttribute( 'disabled' ) ).toBe( null );
	} );
} );

describe( 'showMessage early return on empty message', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
		window.__generalTest.interceptConsoleLogs();
	} );

	test( 'returns early when message and console logs are both empty', () => {
		const $msg = $( '#hcaptcha-message' );

		// Ensure a message element has no classes initially.
		$msg.removeClass();

		window.__generalTest.showMessage( '', '' );

		// Should not have added any notice class because it returned early.
		expect( $msg.hasClass( 'notice' ) ).toBe( false );
	} );
} );

describe( 'hCaptchaUpdate branches', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'sets data-theme to custom when custom themes checked and mode is live', () => {
		const $custom = $( "input[name='hcaptcha_settings[custom_themes][]']" );
		const $modeSelect = $( "select[name='hcaptcha_settings[mode]']" );
		const $sample = $( '#hcaptcha-options .h-captcha' );

		$modeSelect.val( 'live' );
		$custom.prop( 'checked', true );

		window.__generalTest.hCaptchaUpdate( { theme: { palette: {} } } );

		expect( $sample.attr( 'data-theme' ) ).toBe( 'custom' );
	} );

	test( 'uses hCaptcha.getParams().theme when custom themes ON and params.theme is not object', () => {
		const $custom = $( "input[name='hcaptcha_settings[custom_themes][]']" );
		const $modeSelect = $( "select[name='hcaptcha_settings[mode]']" );

		$modeSelect.val( 'live' );
		$custom.prop( 'checked', true );

		// params.theme is a string, not an object — so globalParams.theme should come from getParams()
		hCaptcha.getParams.mockReturnValue( { theme: 'dark' } );

		window.__generalTest.hCaptchaUpdate( { theme: 'light' } );

		// setParams should have been called with theme from getParams() = 'dark'
		const lastCall = hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ];
		expect( lastCall.theme ).toBe( 'dark' );
	} );

	test( 'skips object params when setting data attributes', () => {
		const $sample = $( '#hcaptcha-options .h-captcha' );

		window.__generalTest.hCaptchaUpdate( { size: 'normal', theme: { palette: {} } } );

		// 'size' (string) should be set as a data attribute.
		expect( $sample.attr( 'data-size' ) ).toBe( 'normal' );
		// 'theme' (object) should NOT be set as a data attribute.
		expect( $sample.attr( 'data-theme' ) ).not.toBe( '[object Object]' );
	} );

	test( 'updates the server-rendered placeholder with the next checkbox fill', () => {
		const $sample = $( '#hcaptcha-options .h-captcha' );

		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true );

		window.__generalTest.hCaptchaUpdate( {
			theme: {
				component: {
					checkbox: {
						main: {
							fill: '#123456',
						},
					},
				},
			},
		} );

		expect( $sample[ 0 ].style.getPropertyValue( '--hcaptcha-theme-editor-background' ) ).toBe( '#123456' );
	} );
} );

describe( 'deepMerge', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'returns source when target is not an object', () => {
		const result = window.__generalTest.deepMerge( null, { a: 1 } );
		expect( result ).toEqual( { a: 1 } );
	} );

	test( 'returns source when source is not an object', () => {
		const result = window.__generalTest.deepMerge( { a: 1 }, 'string' );
		expect( result ).toBe( 'string' );
	} );

	test( 'merges nested objects deeply', () => {
		const target = { a: { b: 1, c: 2 }, d: 3 };
		const source = { a: { b: 10, e: 5 }, f: 6 };
		const result = window.__generalTest.deepMerge( target, source );

		expect( result ).toEqual( { a: { b: 10, c: 2, e: 5 }, d: 3, f: 6 } );
	} );

	test( 'concatenates arrays', () => {
		const target = { items: [ 1, 2 ] };
		const source = { items: [ 3, 4 ] };
		const result = window.__generalTest.deepMerge( target, source );

		expect( result.items ).toEqual( [ 1, 2, 3, 4 ] );
	} );

	test( 'overwrites primitive values', () => {
		const target = { a: 1, b: 'old' };
		const source = { a: 2, b: 'new' };
		const result = window.__generalTest.deepMerge( target, source );

		expect( result ).toEqual( { a: 2, b: 'new' } );
	} );
} );

describe( 'checkConfig done/fail branches', () => {
	let postSpy;

	beforeEach( () => {
		jest.clearAllMocks();
		postSpy = jest.spyOn( $, 'post' );
	} );

	afterEach( () => {
		postSpy.mockRestore();
	} );

	test( 'checkConfig .done with success=false shows error', async () => {
		postSpy.mockImplementation( ( opts ) => {
			const d = $.Deferred();
			opts?.beforeSend?.();
			setTimeout( () => d.resolve( { success: false, data: 'Invalid config' } ), 0 );
			return d;
		} );
		bootGeneral();
		$( 'textarea[name="h-captcha-response"]' ).val( 'token' );
		$( '#check_config' ).trigger( 'click' );
		jest.runAllTimers();
		await Promise.resolve();

		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( true );
	} );

	test( 'ignores repeated checks until the pending request fails and permits a retry', () => {
		const request = $.Deferred();
		postSpy.mockReturnValue( request );
		bootGeneral();
		$( 'textarea[name="h-captcha-response"]' ).val( 'token' );
		$( '#check_config' ).trigger( 'click' ).trigger( 'click' );
		expect( postSpy ).toHaveBeenCalledTimes( 1 );
		request.reject( { statusText: 'Network error' } );
		expect( $( '#submit' ).prop( 'disabled' ) ).toBe( false );
		$( '#check_config' ).trigger( 'click' );
		expect( postSpy ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'checkConfig .fail shows error with statusText', async () => {
		postSpy.mockImplementation( ( opts ) => {
			const d = $.Deferred();
			opts?.beforeSend?.();
			setTimeout( () => d.reject( { statusText: 'Network error' } ), 0 );
			return d;
		} );
		bootGeneral();
		$( 'textarea[name="h-captcha-response"]' ).val( 'token' );
		$( '#check_config' ).trigger( 'click' );
		jest.runAllTimers();
		await Promise.resolve();

		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( true );
	} );
} );

describe( 'checkChangeCredentials revert to initial', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'reverts credentialsChanged state when credentials return to initial values', () => {
		const $site = $( "[name='hcaptcha_settings[site_key]']" );
		const $submit = $( '#submit' );

		// Change credentials to trigger credentialsChanged.
		$site.val( 'changed-key' ).trigger( 'change' );
		expect( $submit.attr( 'disabled' ) ).toBeUndefined();

		// Revert to initial value.
		$site.val( 'live-key' ).trigger( 'change' );
		expect( $submit.attr( 'disabled' ) ).toBeUndefined();
	} );
} );

describe( 'initDisabledKeyInputs helper show/hide', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'shows helper on click when input is readonly, hides on mousedown', () => {
		// Switch to test mode to make keys readonly.
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'test_pub' ).trigger( 'change' );

		const $siteKey = $( '#site_key' );
		const $helper = $siteKey.parent().find( 'span.helper' );
		const $helperContent = $siteKey.parent().find( 'span.helper-content' );

		// Click on readonly input.
		$siteKey.trigger( 'click' );
		expect( $helper.css( 'display' ) ).toBe( 'block' );
		expect( $helperContent.css( 'display' ) ).toBe( 'block' );

		// Mousedown on document hides helper.
		$( document ).trigger( 'mousedown' );
		expect( $helper.css( 'display' ) ).toBe( 'none' );
		expect( $helperContent.css( 'display' ) ).toBe( 'none' );
	} );

	test( 'does not show helper when input is not readonly', () => {
		// In live mode, keys are not readonly.
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'live' ).trigger( 'change' );

		const $siteKey = $( '#site_key' );
		const $helper = $siteKey.parent().find( 'span.helper' );

		$siteKey.trigger( 'click' );
		expect( $helper.css( 'display' ) ).toBe( 'none' );
	} );

	test.each( [ true, false ] )( 'allows Tab through test keys with shift %s', ( shiftKey ) => {
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'test_pub' ).trigger( 'change' );
		for ( const id of [ '#site_key', '#secret_key' ] ) {
			const event = $.Event( 'keydown', { key: 'Tab', shiftKey } );
			$( id ).trigger( event );
			expect( event.isDefaultPrevented() ).toBe( false );
		}
	} );

	test( 'keydown is prevented on readonly input', () => {
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'test_pub' ).trigger( 'change' );

		const $siteKey = $( '#site_key' );
		const event = $.Event( 'keydown.hcaptchaHelper' );

		$siteKey.trigger( event );
		expect( event.isDefaultPrevented() ).toBe( true );
	} );
} );

describe( 'syncKeysWithMode unknown mode', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'returns early for unknown mode without calling hCaptchaUpdate', () => {
		hCaptcha.setParams.mockClear();
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'unknown_mode' ).trigger( 'change' );
		// setParams should not have been called for the unknown mode change.
		expect( hCaptcha.setParams ).not.toHaveBeenCalled();
	} );
} );

describe( 'hCaptchaLoaded event', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'dispatching hCaptchaLoaded calls showErrorMessage', () => {
		// Generate a console error so showErrorMessage has content to display.
		window.__generalTest.interceptConsoleLogs();
		console.error( 'test error from hCaptchaLoaded' );

		document.dispatchEvent( new Event( 'hCaptchaLoaded' ) );

		// Re-query after clearMessage() replaces the element.
		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( true );
	} );

	test.each( [ 'log', 'info', 'warn', 'error' ] )( 'ignores unrelated console.%s on widget load', ( method ) => {
		window.__generalTest.interceptConsoleLogs();
		console[ method ]( 'Editor ready' );
		document.dispatchEvent( new Event( 'hCaptchaLoaded' ) );

		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( false );
	} );

	test( 'does not show JQMIGRATE warnings as hCaptcha errors', () => {
		window.__generalTest.interceptConsoleLogs();
		console.warn( "JQMIGRATE: Boolean attribute 'readonly' is not set to its lowercased name" );

		document.dispatchEvent( new Event( 'hCaptchaLoaded' ) );

		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( false );
	} );
} );

describe( 'checkConfig click without solved captcha', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'opens kaggDialog when h-captcha-response is empty', () => {
		// Prevent onAction from calling hCaptchaBindEvents.
		kaggDialog.confirm = jest.fn();

		// Ensure the sample textarea is empty.
		$( '.hcaptcha-general-sample-hcaptcha textarea[name="h-captcha-response"]' ).val( '' );

		$( '#check_config' ).trigger( 'click' );

		expect( kaggDialog.confirm ).toHaveBeenCalledWith(
			expect.objectContaining( {
				title: HCaptchaGeneralObject.completeHCaptchaTitle,
				content: HCaptchaGeneralObject.completeHCaptchaContent,
			} ),
		);
	} );
} );

describe( 'event handlers: secretKey, theme, language, size non-invisible', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'secretKey change triggers checkChangeCredentials', () => {
		const $secret = $( "[name='hcaptcha_settings[secret_key]']" );
		const $submit = $( '#submit' );

		$secret.val( 'new-secret' ).trigger( 'change' );
		// credentialsChanged should NOT disable the submitting anymore.
		expect( $submit.attr( 'disabled' ) ).toBeUndefined();
	} );

	test( 'theme change calls hCaptchaUpdate', () => {
		hCaptcha.setParams.mockClear();
		$( "[name='hcaptcha_settings[theme]']" ).val( 'dark' ).trigger( 'change' );
		expect( hCaptcha.setParams ).toHaveBeenCalled();
		const lastCall = hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ];
		expect( lastCall.theme ).toBe( 'dark' );
	} );

	test( 'language change calls hCaptchaUpdate', () => {
		hCaptcha.setParams.mockClear();
		$( "[name='hcaptcha_settings[language]']" ).val( 'en' ).trigger( 'change' );
		expect( hCaptcha.setParams ).toHaveBeenCalled();
	} );

	test( 'size change to normal hides invisible notice', () => {
		const $notice = $( '#hcaptcha-invisible-notice' );
		// First show it.
		const $size = $( '#size-select' );

		$size.val( 'invisible' ).trigger( 'change' );
		expect( $notice.css( 'display' ) ).not.toBe( 'none' );

		// Then hide it.
		$size.val( 'normal' ).trigger( 'change' );
		expect( $notice.css( 'display' ) ).toBe( 'none' );
	} );
} );

describe( 'advanced theme editor controls', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	test( 'editor remains available when Custom Themes is disabled', () => {
		const $custom = $( "input[name='hcaptcha_settings[custom_themes][]']" );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		const $editor = $( '.hcaptcha-theme-editor' );
		const $launcher = $( '.hcaptcha-theme-editor-launcher' );
		const $open = $( '[data-theme-editor-open]' );
		const $previewBehavior = $( '[data-theme-editor-preview-behavior]' );
		const $customThemesWarning = $( '[data-theme-editor-custom-themes-warning]' );

		// Initially, unchecked — the editor stays available in preview-only mode.
		expect( $cfg.prop( 'disabled' ) ).toBe( false );
		expect( $launcher.hasClass( 'is-disabled' ) ).toBe( false );
		expect( $open.prop( 'disabled' ) ).toBe( false );
		expect( $editor.attr( 'aria-disabled' ) ).toBe( 'false' );
		expect( $previewBehavior.text() ).toBe( 'Changes are shown in this preview only.' );
		expect( $customThemesWarning.prop( 'hidden' ) ).toBe( false );

		$open.trigger( 'click' );
		expect( $editor.prop( 'hidden' ) ).toBe( false );

		hCaptcha.setParams.mockClear();
		$( '[data-theme-path="theme.palette.primary.main"]' ).val( '#123456' ).trigger( 'change' );
		expect( hCaptcha.setParams ).not.toHaveBeenCalled();

		// Enabling Custom Themes restores live updates without closing the editor.
		$custom.prop( 'checked', true ).trigger( 'change' );
		expect( $cfg.prop( 'disabled' ) ).toBe( false );
		expect( $launcher.hasClass( 'is-disabled' ) ).toBe( false );
		expect( $open.prop( 'disabled' ) ).toBe( false );
		expect( $editor.prop( 'hidden' ) ).toBe( false );
		expect( $previewBehavior.text() ).toBe( 'The real widget in Keys also updates live.' );
		expect( $customThemesWarning.prop( 'hidden' ) ).toBe( true );
		expect( hCaptcha.setParams ).toHaveBeenCalled();
	} );

	test( 'initializes editor controls before the hCaptcha API is ready', () => {
		const api = window.hcaptcha;

		delete window.hcaptcha;
		expect( () => bootGeneral( {}, false ) ).not.toThrow();

		const $custom = $( "input[name='hcaptcha_settings[custom_themes][]']" );

		$custom.prop( 'checked', true ).trigger( 'change' );
		expect( $( '[data-theme-editor-open]' ).prop( 'disabled' ) ).toBe( false );

		window.hcaptcha = api;
		hCaptcha.setParams.mockClear();
		document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded' ) );
		expect( hCaptcha.setParams ).toHaveBeenCalled();
	} );

	test( 'launcher opens a floating editor, expands Keys, and closes it', () => {
		const $editor = $( '.hcaptcha-theme-editor' );
		const $open = $( '[data-theme-editor-open]' );

		$open.trigger( 'click' );

		expect( $editor.parent().is( 'form.hcaptcha-general' ) ).toBe( true );
		expect( $editor.find( 'textarea' ).attr( 'name' ) ).toBe( 'hcaptcha_settings[config_params]' );
		expect( $editor.prop( 'hidden' ) ).toBe( false );
		expect( $open.attr( 'aria-expanded' ) ).toBe( 'true' );
		expect( $( '.hcaptcha-section-keys' ).hasClass( 'closed' ) ).toBe( false );

		$( '[data-theme-editor-close]' ).trigger( 'click' );
		expect( $editor.prop( 'hidden' ) ).toBe( true );
		expect( $open.attr( 'aria-expanded' ) ).toBe( 'false' );
	} );

	test( 'floating editor can be dragged by its title bar', () => {
		const $editor = $( '.hcaptcha-theme-editor' );
		const $handle = $( '[data-theme-editor-drag-handle]' );
		const widthSpy = jest.spyOn( $.fn, 'outerWidth' ).mockReturnValue( 860 );
		const heightSpy = jest.spyOn( $.fn, 'outerHeight' ).mockReturnValue( 600 );

		$editor[ 0 ].getBoundingClientRect = jest.fn( () => ( {
			height: 600,
			left: 100,
			top: 80,
			width: 860,
		} ) );
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		$( '[data-theme-editor-open]' ).trigger( 'click' );

		$handle.trigger( $.Event( 'pointerdown', { clientX: 120, clientY: 100 } ) );
		$( document ).trigger( $.Event( 'pointermove', { clientX: 220, clientY: 180 } ) );
		$( document ).trigger( 'pointerup' );

		expect( $editor.css( 'left' ) ).toBe( '156px' );
		expect( $editor.css( 'top' ) ).toBe( '160px' );

		widthSpy.mockRestore();
		heightSpy.mockRestore();
	} );

	test( 'reads the textarea before a debounced JSON change reaches Visual', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		$( '[data-theme-editor-tab="json"]' ).trigger( 'click' );
		$cfg.val( '{"hl":"de","theme":{"palette":{"mode":"light"}}}' );
		$( '[data-theme-editor-tab="visual"]' ).trigger( 'click' );
		$( '[data-theme-color-path="palette--primary--main"]' ).val( '#123456' ).trigger( 'input' );
		expect( JSON.parse( $cfg.val() ) ).toMatchObject( { hl: 'de', theme: { palette: { mode: 'light', primary: { main: '#123456' } } } } );
	} );

	test.each( [ 'data-theme-editor-tab', 'data-theme-preview-view' ] )( 'navigates the %s tablist with the keyboard', ( attribute ) => {
		const tabs = $( `[${ attribute }]` ).attr( 'role', 'tab' );
		tabs.wrapAll( '<div role="tablist"></div>' );
		tabs.first().trigger( 'focus' );

		for ( const key of [ 'ArrowRight', 'ArrowRight', 'ArrowLeft', 'Home', 'End' ] ) {
			const next = document.activeElement === tabs.first()[ 0 ] ? 1 : 0;
			$( document.activeElement ).trigger( $.Event( 'keydown', { key } ) );

			expect( document.activeElement ).toBe( tabs[ next ] );
			expect( tabs.eq( next ).attr( 'aria-selected' ) ).toBe( 'true' );
			expect( tabs.eq( next ).prop( 'tabIndex' ) ).toBe( 0 );
			expect( tabs.eq( 1 - next ).prop( 'tabIndex' ) ).toBe( -1 );
		}
	} );

	test( 'tabs switch between visual and JSON panes', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		$( '[data-theme-editor-tab="json"]' ).trigger( 'click' );

		expect( $( '[data-theme-editor-pane="visual"]' ).prop( 'hidden' ) ).toBe( true );
		expect( $( '[data-theme-editor-pane="json"]' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '[data-theme-editor-tab="json"]' ).attr( 'aria-selected' ) ).toBe( 'true' );
	} );

	test( 'component navigation renders grouped fields', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $checkboxButton = $( '[data-theme-group="component--checkbox"]' );

		expect( $checkboxButton.length ).toBe( 1 );
		$checkboxButton.trigger( 'click' );

		expect( $( '[data-theme-editor-group-title]' ).text() ).toBe( 'Checkbox' );
		expect( $( '[data-theme-editor-fields] .hcaptcha-theme-editor-color-row' ).length ).toBe( 3 );
		expect( $( '[data-theme-preview-pane="widget"]' ).prop( 'hidden' ) ).toBe( false );
	} );

	test( 'visual field labels preserve the complete property hierarchy', () => {
		const getLabels = () => $( '[data-theme-editor-fields] .hcaptcha-theme-editor-color-label' )
			.map( ( index, element ) => $( element ).text() )
			.get();

		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );

		expect( getLabels() ).toEqual( expect.arrayContaining( [
			'Grey - 100',
			'Primary - Main',
			'Warn - Main',
			'Text - Heading',
		] ) );

		$( '[data-theme-group="component--checkbox"]' ).trigger( 'click' );

		expect( getLabels() ).toEqual( expect.arrayContaining( [
			'Main - Fill',
			'Main - Border',
			'Hover - Fill',
		] ) );
	} );

	test( 'renders controls for the complete current custom-theme schema', () => {
		const getLabels = () => $( '[data-theme-editor-fields] .hcaptcha-theme-editor-color-label' )
			.map( ( index, element ) => $( element ).text() )
			.get();

		expect( $( '[data-theme-group="component--field"]' ).length ).toBe( 1 );
		expect( $( '[data-theme-group="component--mfaButton"]' ).text() ).toBe( 'MFA Button' );
		expect( $( '[data-theme-group="component--textarea"]' ).length ).toBe( 1 );
		expect( $( '[data-theme-group="component--expandButton"]' ).length ).toBe( 0 );

		$( '[data-theme-group="component--field"]' ).trigger( 'click' );

		expect( getLabels() ).toEqual( expect.arrayContaining( [
			'Label',
			'Input - Main - Border',
			'Input - Error - Text',
		] ) );
		$( '[data-theme-color-path="component--field--input--error--text"]' )
			.val( '#aa0000' )
			.trigger( 'input' );

		let config = JSON.parse( $( "textarea[name='hcaptcha_settings[config_params]']" ).val() );

		expect( config.theme.component.field.input.error.text ).toBe( '#AA0000' );

		$( '[data-theme-group="component--task"]' ).trigger( 'click' );

		expect( getLabels() ).toEqual( expect.arrayContaining( [
			'Selected - Badge',
			'Selected - Outline',
			'Details - Heading',
		] ) );
		$( '[data-theme-color-path="component--task--selected--outline"]' )
			.val( '#123456' )
			.trigger( 'input' );

		config = JSON.parse( $( "textarea[name='hcaptcha_settings[config_params]']" ).val() );

		expect( config.theme.component.task.selected.outline ).toBe( '#123456' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-task-selected' ) ).toBe( '#123456' );

		$( '[data-theme-group="component--verifyButton"]' ).trigger( 'click' );

		expect( getLabels() ).toEqual( expect.arrayContaining( [
			'Disabled - Fill',
			'Disabled - Border',
			'Disabled - Text',
		] ) );
	} );

	test( 'visual color change updates JSON and live preview', () => {
		const $status = $( '.hcaptcha-theme-editor-dirty' ).first();

		expect( $status.prop( 'hidden' ) ).toBe( true );
		expect( $status.text() ).toBe( '' );

		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		hCaptcha.setParams.mockClear();

		$( '[data-theme-color-path="palette--primary--main"]' ).val( '#123456' ).trigger( 'input' );

		const config = JSON.parse( $( "textarea[name='hcaptcha_settings[config_params]']" ).val() );
		const previewParams = hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ];

		expect( config.theme.palette.primary.main ).toBe( '#123456' );
		expect( previewParams.theme.palette.primary.main ).toBe( '#123456' );
		expect( $status.text() ).toBe( 'Unsaved changes' );
		expect( $status.prop( 'hidden' ) ).toBe( false );
		expect( $status.hasClass( 'is-dirty' ) ).toBe( true );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-palette-primary' ) ).toBe( '#123456' );
	} );

	test( 'round trips explicit checkbox colors even when equal to the other palette defaults', () => {
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		$cfg.val( '{"theme":{"palette":{"mode":"dark"},"component":{"checkbox":{"main":{"fill":"#FAFAFA"}}}}}' ).trigger( 'input' );
		$( '[data-theme-editor-mode]' ).val( 'light' ).trigger( 'change' );
		$( '[data-theme-editor-mode]' ).val( 'dark' ).trigger( 'change' );
		expect( JSON.parse( $cfg.val() ).theme.component.checkbox.main.fill ).toBe( '#FAFAFA' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-checkbox-fill' ) ).toBe( '#FAFAFA' );
	} );

	test( 'palette mode change uses sparse dark defaults in both previews', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( JSON.stringify( {
			foo: 1,
			theme: {
				palette: {
					mode: 'light',
				},
				component: {
					checkbox: {
						main: {
							fill: '#123456',
						},
					},
				},
			},
		} ) ).trigger( 'input' );
		hCaptcha.setParams.mockClear();

		$( '[data-theme-editor-mode]' ).val( 'dark' ).trigger( 'change' );

		const config = JSON.parse( $cfg.val() );
		const previewParams = hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ];

		expect( config.foo ).toBe( 1 );
		expect( config.theme.palette ).toEqual( { mode: 'dark' } );
		expect( config.theme.component.checkbox.main ).toEqual( { fill: '#123456' } );
		expect( previewParams.theme ).toEqual( config.theme );
		expect( $( '[data-theme-editor-preview-stage]' ).attr( 'data-theme-preview-mode' ) ).toBe( 'dark' );
		expect( $( '[data-theme-editor-preview-stage]' ).attr( 'data-theme-preview-logo-mode' ) ).toBe( 'dark' );
		expect( $( '[data-theme-mock-logo="light"]' ).prop( 'hidden' ) ).toBe( true );
		expect( $( '[data-theme-mock-logo="dark"]' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-checkbox-fill' ) ).toBe( '#123456' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-widget-checkbox-fill' ) ).toBe( '#FAFAFA' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-widget-checkbox-border' ) ).toBe( '#F5F5F5' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-widget-label' ) ).toBe( '#F5F5F5' );
		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-modal-fill' ) ).toBe( '#333333' );
		expect( $( '[data-theme-editor-mode]' ).val() ).toBe( 'dark' );
	} );

	test( 'keeps a custom widget label color in dark mode', () => {
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		$cfg.val( '{"theme":{"palette":{"mode":"dark","text":{"body":"#FFFFFF"}}}}' ).trigger( 'input' );

		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-widget-label' ) ).toBe( '#FFFFFF' );
	} );

	test( 'legacy config without palette mode uses the same white logo as hCaptcha', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( '{"theme":{"mode":"light"}}' ).trigger( 'input' );

		expect( $( '[data-theme-editor-preview-stage]' ).attr( 'data-theme-preview-mode' ) ).toBe( 'light' );
		expect( $( '[data-theme-editor-preview-stage]' ).attr( 'data-theme-preview-logo-mode' ) ).toBe( 'dark' );
		expect( $( '[data-theme-mock-logo="light"]' ).prop( 'hidden' ) ).toBe( true );
		expect( $( '[data-theme-mock-logo="dark"]' ).prop( 'hidden' ) ).toBe( false );
	} );

	test( 'challenge components select the synthetic challenge preview', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		$( '[data-theme-group="component--button"]' ).trigger( 'click' );

		expect( $( '[data-theme-preview-pane="widget"]' ).prop( 'hidden' ) ).toBe( true );
		expect( $( '[data-theme-preview-pane="challenge"]' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '[data-theme-preview-view="challenge"]' ).attr( 'aria-selected' ) ).toBe( 'true' );
	} );

	test( 'valid JSON updates visual controls and preserves unknown params', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( '{"foo":1,"theme":{"palette":{"mode":"dark","primary":{"main":"#112233"}}}}' ).trigger( 'input' );

		expect( $( '[data-theme-editor-mode]' ).val() ).toBe( 'dark' );
		expect( $( '[data-theme-hex-path="palette--primary--main"]' ).val() ).toBe( '#112233' );
		expect( JSON.parse( $cfg.val() ).foo ).toBe( 1 );
	} );

	test( 'valid JSON restores the preview note line break', () => {
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		const $note = $( '[data-theme-editor-preview-note]' );

		expect( $note.children( 'br' ) ).toHaveLength( 1 );

		$cfg.val( '{bad json' ).trigger( 'input' );

		expect( $note.text() ).toBe( 'Showing the last valid config.' );
		expect( $note.children( 'br' ) ).toHaveLength( 0 );

		$cfg.val( '{}' ).trigger( 'input' );

		expect( $note.children( 'br' ) ).toHaveLength( 1 );
	} );
} );

describe( 'advanced theme editor preview-only mode', () => {
	test.each( [ false, true ] )( 'allows previewing without updating or submitting the edited config when Custom Themes is %s', ( customThemes ) => {
		const originalConfig = '{"theme":{"palette":{"primary":{"main":"#123456"}}}}';

		jest.clearAllMocks();
		bootGeneral( {}, true, {
			configParams: originalConfig,
			customThemes,
			previewOnly: true,
		} );

		const $editor = $( '.hcaptcha-theme-editor' );
		const $configParams = $editor.find( 'textarea' );
		const $preservedConfig = $( '[data-theme-editor-original-config]' );

		expect( $editor.parent().is( 'form.hcaptcha-general' ) ).toBe( true );
		expect( $editor.attr( 'aria-disabled' ) ).toBe( 'false' );
		expect( $( '[data-theme-editor-open]' ).prop( 'disabled' ) ).toBe( false );
		expect( $configParams.prop( 'disabled' ) ).toBe( false );
		expect( $configParams.attr( 'name' ) ).toBeUndefined();
		expect( $preservedConfig.attr( 'name' ) ).toBe( 'hcaptcha_settings[config_params]' );
		expect( $preservedConfig.val() ).toBe( originalConfig );

		$( '[data-theme-editor-open]' ).trigger( 'click' );
		expect( $editor.prop( 'hidden' ) ).toBe( false );

		hCaptcha.setParams.mockClear();
		$( '[data-theme-color-path="palette--primary--main"]' ).val( '#654321' ).trigger( 'input' );

		expect( $( '[data-theme-editor-preview-stage]' ).css( '--hcap-palette-primary' ) ).toBe( '#654321' );
		expect( $preservedConfig.val() ).toBe( originalConfig );
		expect( hCaptcha.setParams ).not.toHaveBeenCalled();
		expect( $( '.hcaptcha-theme-editor-dirty' ).first().prop( 'hidden' ) ).toBe( true );
	} );
} );

describe( 'remaining branch coverage', () => {
	let postSpy;

	beforeEach( () => {
		jest.clearAllMocks();
		postSpy = jest.spyOn( $, 'post' ).mockImplementation( ( opts ) => {
			const d = $.Deferred();
			opts?.beforeSend?.();
			setTimeout( () => d.resolve( { success: true } ), 0 );
			return d;
		} );
	} );

	afterEach( () => {
		postSpy.mockRestore();
	} );

	test( 'showMessage with undefined message', () => {
		bootGeneral();
		window.__generalTest.interceptConsoleLogs();
		console.error( 'hCaptcha: some error' );
		window.__generalTest.showMessage( undefined, 'notice-error' );
		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( true );
	} );

	test( 'showErrorMessage with no args calls showMessage with defaults', () => {
		bootGeneral();
		window.__generalTest.interceptConsoleLogs();
		console.error( 'hCaptcha: err' );
		window.__generalTest.showErrorMessage();
		expect( $( '#hcaptcha-message' ).hasClass( 'notice-error' ) ).toBe( true );
	} );

	test.each( [ true, false ] )( 'reset checkbox inherits the dark theme (edited: %s)', ( edited ) => {
		const config = { theme: { palette: { mode: 'dark' } } };

		bootGeneral( {}, true, { configParams: JSON.stringify( config ), customThemes: true } );
		$( '[data-theme-group="component--checkbox"]' ).trigger( 'click' );

		const hex = '[data-theme-hex-path="component--checkbox--main--fill"]';

		if ( edited ) {
			$( hex ).val( '#ABCDEF' ).trigger( 'change' );
			expect( $( hex ).val() ).toBe( '#ABCDEF' );
		}

		$( '[data-theme-editor-reset-section]' ).trigger( 'click' );

		expect( $( hex ).val() ).toBe( '#333333' );
		expect( JSON.parse( $( "textarea[name='hcaptcha_settings[config_params]']" ).val() ) ).toEqual( config );
		expect( $( '.hcaptcha-theme-editor-dirty' ).first().prop( 'hidden' ) ).toBe( true );
	} );

	test( 'reset section removes its overrides and preserves other params', () => {
		bootGeneral();
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( '{"foo":1,"theme":{"palette":{"mode":"dark"}}}' ).trigger( 'input' );
		$( '[data-theme-editor-reset-section]' ).trigger( 'click' );

		const config = JSON.parse( $cfg.val() );

		expect( config.foo ).toBe( 1 );
		expect( config.theme.palette.mode ).toBe( 'light' );
		expect( config.theme.palette.primary.main ).toBe( '#00838f' );
	} );

	test.each( [
		[ 'section', '[data-theme-editor-reset-section]' ],
		[ 'theme', '[data-theme-editor-reset-theme]' ],
	] )( 'reset %s clears the dirty status after restoring initial defaults', ( type, resetSelector ) => {
		bootGeneral( {}, true, { customThemes: true } );
		const $status = $( '.hcaptcha-theme-editor-dirty' ).first();

		$( '[data-theme-color-path="palette--primary--main"]' ).val( '#123456' ).trigger( 'input' );

		expect( $status.text() ).toBe( 'Unsaved changes' );
		expect( $status.prop( 'hidden' ) ).toBe( false );

		$( resetSelector ).trigger( 'click' );

		expect( $status.text() ).toBe( '' );
		expect( $status.prop( 'hidden' ) ).toBe( true );
	} );

	test( 'an explicit fill overrides the custom fallback shade', () => {
		bootGeneral( {}, true, { configParams: '{"theme":{"palette":{"grey":{"100":"#123456"}}}}', customThemes: true } );
		$( "textarea[name='hcaptcha_settings[config_params]']" ).val(
			'{"theme":{"palette":{"grey":{"100":"#123456"}},"component":{"checkbox":{"main":{"fill":"#FAFAFA"}}}}}',
		).trigger( 'input' );
		expect( $( '.hcaptcha-theme-editor-dirty' ).first().prop( 'hidden' ) ).toBe( false );
	} );

	test( 'dirty comparison normalizes JSON order, formatting, hex case, and explicit defaults', () => {
		bootGeneral( {}, true, {
			configParams: '{"z":1,"a":{"second":2,"first":1}}',
			customThemes: true,
		} );
		const $status = $( '.hcaptcha-theme-editor-dirty' ).first();
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( JSON.stringify( {
			theme: {
				palette: {
					primary: {
						main: '#00838F',
					},
				},
			},
			a: {
				first: 1,
				second: 2,
			},
			z: 1,
		}, null, 2 ) ).trigger( 'input' );

		expect( $status.text() ).toBe( '' );
		expect( $status.prop( 'hidden' ) ).toBe( true );
	} );

	test( 'applyCustomThemes accepts empty Config Params as an object', () => {
		bootGeneral();
		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );

		$cfg.val( '' ).trigger( 'input' );

		expect( hCaptcha.setParams ).toHaveBeenCalled();
		expect( hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ].theme ).toEqual( {} );
	} );

	test( 'credentials changed twice does not re-show notice', () => {
		bootGeneral();
		const $site = $( "[name='hcaptcha_settings[site_key]']" );
		const $submit = $( '#submit' );

		// The first change — triggers credentialsChanged.
		$site.val( 'key1' ).trigger( 'change' );
		expect( $submit.attr( 'disabled' ) ).toBeUndefined();

		// Second change — credentialsChanged already true, else-if skipped.
		$site.val( 'key2' ).trigger( 'change' );
		expect( $submit.attr( 'disabled' ) ).toBeUndefined();
	} );

	test( 'keydown on non-readonly input is not prevented', () => {
		bootGeneral();
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'live' ).trigger( 'change' );
		const $siteKey = $( '#site_key' );
		const event = $.Event( 'keydown.hcaptchaHelper' );
		$siteKey.trigger( event );
		expect( event.isDefaultPrevented() ).toBe( false );
	} );
	test( 'double Save starts one scroll and waits for dialog dismissal before retrying', () => {
		bootGeneral();
		$( '#site_key' ).val( 'changed' ).trigger( 'change' );
		$( '.hcaptcha-general-sample-hcaptcha textarea' ).val( '' );
		const dialog = jest.spyOn( kaggDialog, 'confirm' ).mockImplementation( () => {} );
		const scroll = $.Deferred();
		const animate = jest.spyOn( $.fn, 'animate' ).mockReturnValue( { promise: () => scroll } );
		try {
			$( '#submit' ).trigger( 'click' ).trigger( 'click' );
			expect( animate ).toHaveBeenCalledTimes( 1 );
			scroll.resolve();
			$( '#submit' ).trigger( 'click' );
			expect( dialog ).toHaveBeenCalledTimes( 1 );
			dialog.mock.calls[ 0 ][ 0 ].onAction();
			$( '#submit' ).trigger( 'click' );
			expect( dialog ).toHaveBeenCalledTimes( 2 );
		} finally {
			animate.mockRestore();
			dialog.mockRestore();
		}
	} );

	test( 'clicking the bottom Save button with changed credentials triggers checkConfig and scrolls', async () => {
		bootGeneral();
		const $site = $( "[name='hcaptcha_settings[site_key]']" );
		const $submit = $( '#submit' );
		const $check = $( '#check_config' );
		// Mock animation like jQuery: a complete callback runs once per animated element.
		const animSpy = jest.spyOn( $.fn, 'animate' ).mockImplementation( function( params, duration, callback ) {
			this.each( () => {
				if ( typeof callback === 'function' ) {
					callback();
				}
			} );
			return this;
		} );
		const offsetSpy = jest.spyOn( $.fn, 'offset' ).mockReturnValue( { top: 123, left: 0 } );
		// Mock check button handler
		const checkClickSpy = jest.fn();
		$check.on( 'click', checkClickSpy );
		// Change credentials
		$site.val( 'new-key' ).trigger( 'change' );
		const event = $.Event( 'click' );
		$submit.trigger( event );
		expect( event.isDefaultPrevented() ).toBe( true );
		expect( animSpy ).toHaveBeenCalled();
		// One check per Save: a second check would spend the same single-use token.
		expect( checkClickSpy ).toHaveBeenCalledTimes( 1 );
		animSpy.mockRestore();
		offsetSpy.mockRestore();
	} );

	test( 'checkConfig click with solved captcha calls onAction which invokes hCaptchaBindEvents', () => {
		// Use the default kaggDialog mock that calls onAction.
		bootGeneral();
		$( '.hcaptcha-general-sample-hcaptcha textarea[name="h-captcha-response"]' ).val( '' );
		$( '#check_config' ).trigger( 'click' );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalled();
	} );
} );

// Isolated tests merged from general-console.test.js
describe( 'getCleanConsoleLogs (isolated)', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		// Boot full general to ensure hooks and test exposure are present
		bootGeneral();
		// Re-initialize the console intercept explicitly to ensure a clean buffer
		window.__generalTest.interceptConsoleLogs();
	} );

	test( 'keeps only widget errors and clears the buffer after reading', () => {
		// Emit mixed console messages
		console.log( 'hello', { foo: 1 }, 'recaptchacompat disabled', 123 );
		console.warn( 'warn-msg', [ 1, 2, 3 ] );
		console.warn( "JQMIGRATE: Boolean attribute 'readonly' is not set to its lowercased name" );
		console.info( 'info-msg' );
		console.error( 'Editor error', null, { foo: 1 } );
		console.error( 'hCaptcha: invalid value', 'Missing sitekey - https://docs.hcaptcha.com/configuration#javascript-api', 'Invalid sitekey' );

		expect( window.__generalTest.getCleanConsoleLogs() ).toBe( 'Console error: hCaptcha: invalid value\nConsole error: Invalid sitekey' );

		// Later call must return empty because the buffer is cleared
		const out2 = window.__generalTest.getCleanConsoleLogs();
		expect( out2 ).toBe( '' );
	} );

	test( 'console.clear empties the internal buffer used by getCleanConsoleLogs', () => {
		console.error( 'hCaptcha: to-be-cleared' );
		// clear should reset the internal array and call through
		console.clear();
		const out = window.__generalTest.getCleanConsoleLogs();
		expect( out ).toBe( '' );
	} );
} );

describe( 'additional general coverage', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		bootGeneral();
	} );

	afterEach( () => {
		$( document ).off( 'mousedown.hcaptchaHelper' );
	} );

	test( 'showMessage can be called with default arguments', () => {
		window.__generalTest.showMessage();

		expect( $( '#hcaptcha-message' ).hasClass( 'notice' ) ).toBe( false );
	} );

	test( 'disabled key helper blocks aria-disabled events and allows editable events', () => {
		const siteKey = document.getElementById( 'site_key' );
		const ariaEvent = $.Event( 'keydown', { currentTarget: siteKey } );
		ariaEvent.preventDefault = jest.fn();
		siteKey.setAttribute( 'aria-disabled', 'true' );

		$( siteKey ).trigger( ariaEvent );
		expect( ariaEvent.preventDefault ).toHaveBeenCalled();

		siteKey.removeAttribute( 'aria-disabled' );
		const editableEvent = $.Event( 'keydown', { currentTarget: siteKey } );
		editableEvent.preventDefault = jest.fn();
		$( siteKey ).trigger( editableEvent );

		expect( editableEvent.preventDefault ).not.toHaveBeenCalled();
	} );

	test( 'submit click returns when credentials are unchanged', () => {
		const event = $.Event( 'click' );
		event.preventDefault = jest.fn();

		$( '#submit' ).trigger( event );

		expect( event.preventDefault ).not.toHaveBeenCalled();
	} );

	test( 'mode-only change can be saved without checking hCaptcha', () => {
		$( "select[name='hcaptcha_settings[mode]']" ).val( 'test_ent_safe' ).trigger( 'change' );

		const event = $.Event( 'click' );
		event.preventDefault = jest.fn();

		$( '#submit' ).trigger( event );

		expect( event.preventDefault ).not.toHaveBeenCalled();
	} );
} );

describe( 'theme editor edge cases', () => {
	let originalWidth;

	beforeEach( () => {
		jest.clearAllMocks();
		originalWidth = window.innerWidth;
	} );

	afterEach( () => {
		window.innerWidth = originalWidth;
		jest.restoreAllMocks();
		$( document ).off( '.hcaptchaThemeEditor' );
		$( window ).off( '.hcaptchaThemeEditor' );
	} );

	test( 'initial invalid defaults and non-object config show a validation error', () => {
		bootGeneral( {}, true, { configParams: '[]' }, () => {
			$( '.hcaptcha-theme-editor' ).attr( 'data-default-theme', '{bad json' );
		} );

		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-invalid' ) ).toBe( true );
		expect( $( '.hcaptcha-theme-editor-json-error' ).text() ).toContain( 'Config Params must be a JSON object' );
	} );

	test.each( [ '', '{"saved":true}' ] )( 'recovers the saved theme JSON %s after closing the editor', ( saved ) => {
		bootGeneral( {}, true, { customThemes: true, configParams: saved } );
		const $cfg = $( "textarea[name='hcaptcha_settings[config_params]']" );
		const $enabled = $( "input[name='hcaptcha_settings[custom_themes][]']" );

		$( '[data-theme-editor-open]' ).trigger( 'click' );
		$cfg.val( '{"unsaved":1}' ).trigger( 'input' );
		$cfg.val( '{bad' ).trigger( 'input' );
		$( '[data-theme-editor-close]' ).trigger( 'click' );
		$enabled.prop( 'checked', false ).trigger( 'change' );

		expect( $( '#submit' ).prop( 'disabled' ) ).toBe( true );
		expect( $( '[data-theme-editor-recovery]' ).prop( 'hidden' ) ).toBe( false );
		$( '[data-theme-editor-restore]' ).trigger( 'click' );
		expect( $cfg.val() ).toBe( saved );
		expect( $enabled.prop( 'checked' ) ).toBe( false );
		expect( $( '#submit' ).prop( 'disabled' ) ).toBe( false );
		expect( $( '[data-theme-editor-recovery]' ).prop( 'hidden' ) ).toBe( true );
	} );

	test( 'dirty comparison detects invalid JSON after a valid initial config', () => {
		bootGeneral( {}, true, { customThemes: true } );
		$( "textarea[name='hcaptcha_settings[config_params]']" ).val( '{bad json' ).trigger( 'input' );

		expect( $( '.hcaptcha-theme-editor-dirty' ).first().text() ).toBe( 'Unsaved changes' );
		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-invalid' ) ).toBe( true );
	} );

	test( 'normalization handles arrays, numeric values and a nondefault palette mode', () => {
		bootGeneral( {}, true, {
			configParams: JSON.stringify( {
				colors: [ '#111111', '#222222' ],
				theme: { palette: { mode: 'dark', primary: { main: 1 } } },
			} ),
		} );

		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-valid' ) ).toBe( true );
		expect( $( '[data-theme-editor-mode]' ).val() ).toBe( 'dark' );
	} );

	test( 'missing editor and preview stage leave theme toggling functional', () => {
		bootGeneral( {}, true, {}, () => {
			const config = $( "textarea[name='hcaptcha_settings[config_params]']" ).detach();
			$( '.hcaptcha-theme-editor' ).remove();
			$( 'form.hcaptcha-general' ).append( config );
		} );

		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', true ).trigger( 'change' );

		expect( hCaptcha.setParams ).toHaveBeenCalled();
	} );

	test( 'missing sample widget and form still allow editor initialization', () => {
		bootGeneral( {}, true, {}, () => {
			const editor = $( '.hcaptcha-theme-editor' ).detach();
			$( 'form.hcaptcha-general' ).remove();
			$( 'body' ).append( editor );
			$( '#hcaptcha-options .h-captcha' ).remove();
		} );

		expect( $( '.hcaptcha-theme-editor' ).parent()[ 0 ] ).toBe( document.body );
		expect( () => window.__generalTest.hCaptchaUpdate( { theme: 'light' } ) ).not.toThrow();
	} );

	test( 'unknown groups and invalid colors use safe fallback controls', () => {
		bootGeneral( {}, true, {}, () => {
			$( '.hcaptcha-theme-editor' ).attr( 'data-default-theme', JSON.stringify( {
				palette: { primary: { main: 'invalid-color' } },
			} ) );
		} );

		expect( $( '[data-theme-color-path="palette--primary--main"]' ).val() ).toBe( '#000000' );
		$( '.hcaptcha-theme-editor-nav-button[data-theme-group="palette"]' )
			.attr( 'data-theme-group', 'component--unknown' )
			.trigger( 'click' );
		expect( $( '[data-theme-editor-fields]' ).children() ).toHaveLength( 0 );
	} );

	test( 'hex editor validates input and updates the matching color control', () => {
		bootGeneral( {}, true, { customThemes: true } );
		const hex = $( '[data-theme-hex-path="palette--primary--main"]' );

		hex.val( 'bad' ).trigger( 'input' );
		expect( hex.attr( 'aria-invalid' ) ).toBe( 'true' );
		expect( hex[ 0 ].form.checkValidity() ).toBe( false );
		expect( hex[ 0 ].validationMessage ).toContain( '#RRGGBB' );

		hex.val( ' #123abc ' ).trigger( 'input' );
		expect( hex.attr( 'aria-invalid' ) ).toBe( 'false' );
		expect( hex[ 0 ].form.checkValidity() ).toBe( true );
		expect( $( '[data-theme-color-path="palette--primary--main"]' ).val() ).toBe( '#123abc' );
		expect( JSON.parse( $( "textarea[name='hcaptcha_settings[config_params]']" ).val() ).theme.palette.primary.main )
			.toBe( '#123ABC' );
	} );

	test( 'invalid HEX cannot be saved or discarded by switching groups', () => {
		bootGeneral( {}, true, { customThemes: true } );
		const hex = $( '[data-theme-hex-path="palette--primary--main"]' );
		const click = $.Event( 'click' );

		hex.val( '#11223380' ).trigger( 'input' );
		$( '#submit' ).trigger( click );
		expect( click.isDefaultPrevented() ).toBe( true );
		$( '[data-theme-group="component--checkbox"]' ).trigger( 'click' );
		expect( hex[ 0 ].isConnected ).toBe( true );

		$( '[data-theme-color-path="palette--primary--main"]' ).val( '#ABCDEF' ).trigger( 'input' );
		expect( hex[ 0 ].form.checkValidity() ).toBe( true );
	} );

	test( 'format, background and view buttons update the preview', () => {
		bootGeneral();
		$( '[data-theme-editor-format]' ).trigger( 'click' );
		$( '[data-theme-preview-background="dark"]' ).trigger( 'click' );
		expect( $( '[data-theme-editor-preview-stage]' ).hasClass( 'is-dark' ) ).toBe( true );
		$( '[data-theme-preview-view="challenge"]' ).trigger( 'click' );
		expect( $( '[data-theme-preview-pane="challenge"]' ).prop( 'hidden' ) ).toBe( false );
	} );

	test.each( [ 100, 500 ] )( 'shows the real sample with the editor at %i px', ( left ) => {
		bootGeneral();
		const editor = document.querySelector( '.hcaptcha-theme-editor' );
		const sample = document.querySelector( '.hcaptcha-general-sample-hcaptcha' );
		const animate = jest.spyOn( $.fn, 'animate' ).mockReturnThis();

		$( '[data-theme-editor-open]' ).trigger( 'click' );
		editor.getBoundingClientRect = () => ( { left, right: left + 600, top: 50, bottom: 700 } );
		sample.getBoundingClientRect = () => ( { left: 80, right: 383, top: 70, bottom: 148 } );

		$( '[data-theme-editor-show-sample]' ).trigger( 'click' );

		expect( editor.hidden ).toBe( left === 100 );
		expect( document.activeElement === sample ).toBe( left === 100 );
		animate.mockRestore();
	} );

	test( 'sample button expands keys and scrolls when the sample is present', () => {
		bootGeneral();
		const animate = jest.spyOn( $.fn, 'animate' ).mockImplementation( function() {
			return this;
		} );

		$( '[data-theme-editor-show-sample]' ).trigger( 'click' );

		expect( $( '.hcaptcha-section-keys' ).hasClass( 'closed' ) ).toBe( false );
		expect( animate ).toHaveBeenCalled();
	} );

	test( 'sample button tolerates a removed sample and an open keys section', () => {
		bootGeneral();
		$( '.hcaptcha-section-keys' ).removeClass( 'closed' );
		$( '.hcaptcha-general-sample-hcaptcha' ).remove();

		expect( () => $( '[data-theme-editor-show-sample]' ).trigger( 'click' ) ).not.toThrow();
	} );

	test( 'open, Escape and resize keep the floating editor within the viewport', () => {
		bootGeneral();
		const originalIs = $.fn.is;
		jest.spyOn( $.fn, 'is' ).mockImplementation( function( selector ) {
			if ( selector === ':visible' && this.hasClass( 'hcaptcha-theme-editor' ) ) {
				return ! this.prop( 'hidden' );
			}
			return originalIs.call( this, selector );
		} );
		window.innerWidth = 1024;
		$( '[data-theme-editor-open]' ).trigger( 'click' );
		expect( $( '.hcaptcha-theme-editor' ).css( 'left' ) ).toBe( '8px' );

		window.innerWidth = 700;
		$( window ).trigger( 'resize.hcaptchaThemeEditor' );
		expect( $( '.hcaptcha-theme-editor' ).css( 'left' ) ).toBe( '' );

		window.innerWidth = 1024;
		$( window ).trigger( 'resize.hcaptchaThemeEditor' );
		$( document ).trigger( $.Event( 'keydown.hcaptchaThemeEditor', { key: 'Escape' } ) );
		expect( $( '.hcaptcha-theme-editor' ).prop( 'hidden' ) ).toBe( true );
	} );

	test( 'disabled launcher and narrow viewport ignore open and drag gestures', () => {
		bootGeneral();
		$( '[data-theme-editor-open]' ).prop( 'disabled', true ).trigger( 'click' );
		expect( $( '.hcaptcha-theme-editor' ).prop( 'hidden' ) ).toBe( true );

		window.innerWidth = 700;
		const down = $.Event( 'pointerdown', { target: $( '[data-theme-editor-drag-handle]' )[ 0 ] } );
		down.preventDefault = jest.fn();
		$( '[data-theme-editor-drag-handle]' ).trigger( down );
		expect( down.preventDefault ).not.toHaveBeenCalled();
	} );

	test( 'non-object theme is replaced before mode and section changes', () => {
		bootGeneral();
		const config = $( "textarea[name='hcaptcha_settings[config_params]']" );
		config.val( '{"theme":"light"}' ).trigger( 'input' );

		$( '[data-theme-editor-mode]' ).val( 'dark' ).trigger( 'change' );
		expect( JSON.parse( config.val() ).theme.palette.mode ).toBe( 'dark' );

		config.val( '{"theme":"light"}' ).trigger( 'input' );
		$( '[data-theme-editor-reset-section]' ).trigger( 'click' );
		expect( JSON.parse( config.val() ).theme.palette.mode ).toBe( 'light' );
	} );

	test( 'numeric messages and missing checking text are rendered safely', () => {
		bootGeneral( { checkingConfigMsg: undefined } );
		window.__generalTest.showMessage( 42, 'notice-success' );
		expect( $( '#hcaptcha-message' ).text() ).toContain( '42' );

		const deferred = $.Deferred();
		jest.spyOn( $, 'post' ).mockImplementation( ( options ) => {
			options.beforeSend();
			return deferred;
		} );
		$( '.hcaptcha-general-sample-hcaptcha textarea' ).val( 'token' );
		$( '#check_config' ).trigger( 'click' );
		deferred.resolve( { success: true, data: 'Configured' } );
		expect( $( '#hcaptcha-message' ).text() ).toContain( 'Configured' );
	} );

	test.each( [
		[ 'escaped text', 'L&#039;h&ocirc;te &amp; la cl&eacute; &lt;b&gt;secr&egrave;te&lt;/b&gt;', 'L\'hôte & la clé <b>secrète</b>' ],
		[ 'entity in the text', '&amp;lt;', '&lt;' ],
		[ 'plain text', 'Internal Server Error', 'Internal Server Error' ],
		[ 'markup', '</textarea><img src="x">', '</textarea><img src="x">' ],
	] )( 'shows a message of the server as text: %s', ( name, message, expected ) => {
		const systemError = jest.spyOn( console, 'error' ).mockImplementation( () => {} );

		bootGeneral();
		console.error( 'hCaptcha &lt;log&gt;' );
		window.__generalTest.showErrorMessage( message + '\nSecond line' );

		const $lines = $( '#hcaptcha-message p' );

		expect( $lines.toArray().map( ( line ) => line.textContent ) ).toEqual(
			[ expected, 'Second line', 'Console error: hCaptcha &lt;log&gt;' ],
		);
		expect( $lines.children() ).toHaveLength( 0 );

		systemError.mockRestore();
	} );

	test( 'normalization falls back to light when defaults lack a palette mode', () => {
		bootGeneral( {}, true, { configParams: '{"theme":{"custom":"value"}}' }, () => {
			$( '.hcaptcha-theme-editor' ).attr( 'data-default-theme', '{}' );
		} );

		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-valid' ) ).toBe( true );
	} );

	test.each( [ true, false ] )( 'removing JSON keys resets preview parameters and attributes (ready: %s)', ( ready ) => {
		bootGeneral( {}, ready, { customThemes: true } );
		const $json = $( "textarea[name='hcaptcha_settings[config_params]']" );
		const $sample = $( '#hcaptcha-options .h-captcha' );
		$json.val( '{"orientation":"portrait","hl":"de","size":"compact"}' );
		$( '[data-theme-editor-format]' ).trigger( 'click' );
		if ( ready ) {
			expect( $sample.attr( 'data-orientation' ) ).toBe( 'portrait' );
		}

		$json.val( '{}' );
		$( '[data-theme-editor-format]' ).trigger( 'click' );
		if ( ! ready ) {
			document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded' ) );
		}

		const params = hCaptcha.setParams.mock.calls.slice( -1 )[ 0 ][ 0 ];
		expect( params ).toMatchObject( { hl: 'en', size: 'normal' } );
		expect( params ).not.toHaveProperty( 'orientation' );
		expect( $sample.attr( 'data-orientation' ) ).toBeUndefined();
		expect( $sample.attr( 'data-hl' ) ).toBe( 'en' );
		expect( $sample.attr( 'data-size' ) ).toBe( 'normal' );
	} );

	test( 'turning Custom Themes off restores the standard preview params', () => {
		bootGeneral( {}, true, { customThemes: true } );
		hCaptcha.setParams.mockClear();

		$( "input[name='hcaptcha_settings[custom_themes][]']" ).prop( 'checked', false ).trigger( 'change' );

		expect( hCaptcha.setParams ).toHaveBeenCalledWith(
			expect.objectContaining( { theme: 'light', sitekey: 'live-key' } ),
		);
	} );

	test( 'closing a hidden editor does not move focus', () => {
		bootGeneral();
		const focus = jest.spyOn( $.fn, 'trigger' );

		$( '[data-theme-editor-close]' ).trigger( 'click' );

		expect( $( '.hcaptcha-theme-editor' ).prop( 'hidden' ) ).toBe( true );
		expect( focus ).not.toHaveBeenCalledWith( 'focus' );
	} );

	test( 'preview-only editor without a config field name does not add a hidden mirror', () => {
		bootGeneral( {}, true, { previewOnly: true }, () => {
			$( "textarea[name='hcaptcha_settings[config_params]']" ).removeAttr( 'name' );
		} );

		expect( $( '[data-theme-editor-original-config]' ) ).toHaveLength( 0 );
	} );

	test( 'missing default theme data uses an empty fallback', () => {
		bootGeneral( {}, true, {}, () => {
			$( '.hcaptcha-theme-editor' ).removeAttr( 'data-default-theme' );
		} );

		expect( $( '.hcaptcha-theme-editor-json-status' ).hasClass( 'is-valid' ) ).toBe( true );
	} );

	test( 'palette navigation keeps the widget preview selected', () => {
		bootGeneral();
		$( '[data-theme-group="palette"]' ).trigger( 'click' );

		expect( $( '[data-theme-preview-view="widget"]' ).hasClass( 'is-active' ) ).toBe( true );
	} );

	test( 'runs without installing test helpers when test mode is disabled', () => {
		bootGeneral();
		const exposed = window.__generalTest;

		try {
			window.__hCaptchaTestMode = false;
			window.hCaptchaGeneral( $ );
		} finally {
			window.__hCaptchaTestMode = true;
		}

		expect( window.__generalTest ).toBe( exposed );
	} );
} );
