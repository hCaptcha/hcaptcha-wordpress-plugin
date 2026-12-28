// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';
import FormInteraction from '../../../src/js/hcaptcha/form-interaction';

global.jQuery = $;
global.$ = $;

describe( 'hCaptcha Simple Download Monitor', () => {
	let getDownloadUrl;
	let pageshowHandler;

	beforeEach( () => {
		jest.resetModules();
		window.history.pushState( {}, '', '/' );
		document.body.innerHTML = `
			<form class="hcaptcha-sdm-direct-download">
				<div class="h-captcha"></div>
				<textarea name="h-captcha-response"></textarea>
				<button type="submit">Download</button>
			</form>
			<div class="sdm_download_item">
				<input id="hcaptcha_simple_download_monitor_nonce" name="hcaptcha_simple_download_monitor_nonce" value="nonce-value">
				<textarea name="h-captcha-response">response-token</textarea>
				<input name="hcaptcha-widget-id" value="widget-id">
				<input id="hcap_hp_dynamic" name="hcap_hp_dynamic" value="">
				<input name="hcap_hp_sig" value="honeypot-signature">
				<input name="hcap_fst_token" value="fst-token">
				<a class="sdm_download" href="/?sdm_process_download=1#download"><span>Download</span></a>
			</div>
			<div class="sdm_fancy2_download_link">
				<div class="h-captcha"></div>
				<textarea name="h-captcha-response">fancy-token</textarea>
				<a class="sdm_fancy2_download_dl_link" href="/?sdm_process_download=1" target="_blank">Download</a>
			</div>
			<div class="sdm_download_button_box_default"><form class="sdm-download-form">
				<div class="h-captcha"></div><a class="sdm_download sdm_download_with_condition">Terms</a>
			</form></div>
		`;
		window.hCaptchaReset = jest.fn();
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		( { getDownloadUrl, pageshowHandler } = require( '../../../assets/js/hcaptcha-simple-download-monitor.js' ) );
	} );

	afterEach( () => {
		window.removeEventListener( 'pageshow', pageshowHandler );
		delete window.hCaptchaReset;
		delete window.hCaptchaFST;
		delete window.HCaptchaMainObject;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test.each( [
		[ 'click', { ctrlKey: true } ],
		[ 'click', { shiftKey: true } ],
		[ 'auxclick', { button: 1 } ],
	] )( 'leaves target and native %s navigation intact for %j', async ( type, options ) => {
		const link = document.querySelector( 'a.sdm_download' );
		const original = link.getAttribute( 'href' );
		link.target = '_blank';
		link.parentElement.insertAdjacentHTML( 'afterbegin', '<div class="h-captcha"></div>' );
		const event = $.Event( type, options );

		$( link ).triggerHandler( event );
		expect( event.isDefaultPrevented() ).toBe( false );
		expect( link.target ).toBe( '_blank' );
		expect( new URL( link.href ).searchParams.get( 'h-captcha-response' ) ).toBe( 'response-token' );
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		expect( link.getAttribute( 'href' ) ).toBe( original );
	} );

	test( 'leaves native terms links to Simple Download Monitor', () => {
		const link = document.querySelector( '.sdm_download_with_condition' );
		const event = $.Event( 'click' );
		$( link ).triggerHandler( event );
		expect( event.isDefaultPrevented() ).toBe( false );
	} );

	test( 'adds all hCaptcha fields to the download URL query', () => {
		const href = getDownloadUrl(
			$( '.sdm_download_item' ),
			document.querySelector( 'a.sdm_download' ).href,
		);
		const url = new URL( href );

		expect( url.hash ).toBe( '#download' );
		expect( url.searchParams.get( 'sdm_process_download' ) ).toBe( '1' );
		expect( url.searchParams.get( 'hcaptcha_simple_download_monitor_nonce' ) ).toBe( 'nonce-value' );
		expect( url.searchParams.get( 'h-captcha-response' ) ).toBe( 'response-token' );
		expect( url.searchParams.get( 'hcaptcha-widget-id' ) ).toBe( 'widget-id' );
		expect( url.searchParams.get( 'hcap_hp_dynamic' ) ).toBe( '' );
		expect( url.searchParams.get( 'hcap_hp_sig' ) ).toBe( 'honeypot-signature' );
		expect( url.searchParams.get( 'hcap_fst_token' ) ).toBe( 'fst-token' );
	} );

	test( 'attaches the Fancy 2 response to its own download', () => {
		const link = document.querySelector( '.sdm_fancy2_download_dl_link' );
		$( link ).triggerHandler( 'click' );
		expect( new URL( link.href ).searchParams.get( 'h-captcha-response' ) ).toBe( 'fancy-token' );
		expect( link.target ).toBe( '_blank' );
	} );

	test( 'refreshes hCaptcha and FST after returning from the browser cache', () => {
		const event = new Event( 'pageshow' );
		Object.defineProperty( event, 'persisted', { value: true } );

		window.dispatchEvent( event );

		const item = document.querySelector( '.sdm_download_item' );

		expect( window.hCaptchaReset ).toHaveBeenCalledWith( item );
		expect( item.querySelector( 'textarea[name="h-captcha-response"]' ).value ).toBe( '' );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'does not refresh tokens on the initial page load', () => {
		window.dispatchEvent( new Event( 'pageshow' ) );

		expect( window.hCaptchaReset ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'waits for a visible challenge after the delayed direct download click is replayed', async () => {
		window.wp = { hooks: { applyFilters: ( hook, value ) => value } };
		window.HCaptchaMainObject = { formInteractionEvent: 'hCaptchaFormInteraction' };
		const interaction = new FormInteraction( window.HCaptchaMainObject.formInteractionEvent );
		interaction.init();
		const form = document.querySelector( 'form' );
		const submit = jest.fn( ( event ) => event.preventDefault() );
		form.addEventListener( 'submit', submit );
		form.querySelector( 'button' ).click();
		form.dataset.hCaptchaId = 'bound';
		document.dispatchEvent( new Event( 'hCaptchaLoaded' ) );
		await Promise.resolve();
		expect( submit ).not.toHaveBeenCalled();
		form.querySelector( 'textarea' ).value = 'solved';
		form.querySelector( 'button' ).click();
		expect( submit ).toHaveBeenCalledTimes( 1 );
		interaction.destroy();
		delete window.wp;
	} );

	test( 'resumes the first invisible download click once its widget is bound', () => {
		window.HCaptchaMainObject = { formInteractionEvent: 'hCaptchaFormInteraction' };
		const item = document.querySelector( '.sdm_download_item' );
		const link = item.querySelector( 'a.sdm_download' );
		const click = jest.spyOn( link, 'click' ).mockImplementation( () => {} );
		item.insertAdjacentHTML( 'afterbegin', '<h-captcha class="h-captcha" data-size="invisible"></h-captcha>' );

		$( link ).triggerHandler( 'click' );
		$( link ).triggerHandler( 'click' );
		document.dispatchEvent( new Event( 'hCaptchaAfterBindEvents' ) );
		expect( click ).not.toHaveBeenCalled();

		item.dataset.hCaptchaId = 'bound';
		document.dispatchEvent( new Event( 'hCaptchaAfterBindEvents' ) );
		document.dispatchEvent( new Event( 'hCaptchaAfterBindEvents' ) );

		expect( click ).toHaveBeenCalledTimes( 1 );
	} );
} );
