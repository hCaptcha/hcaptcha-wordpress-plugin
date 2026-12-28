// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';
import { createHooks } from '@wordpress/hooks';
import HCaptcha from '../../../src/js/hcaptcha/hcaptcha.js';

global.jQuery = $;
global.$ = $;

beforeEach( () => {
	global.wp = { hooks: createHooks() };
} );

afterEach( () => {
	delete global.wp;
	delete global.hcaptcha;
	delete window.hCaptchaGetWidgetId;
	delete window.gform;
	document.body.innerHTML = '';
} );

describe( 'hCaptcha Gravity Forms frontend', () => {
	beforeEach( () => {
		jest.resetModules();
		window.hCaptchaBindEvents = jest.fn();

		require( '../../../assets/js/hcaptcha-gravity-forms.js' );
	} );

	afterEach( () => {
		$( document ).off( 'gform_post_render' );
		delete window.hCaptchaBindEvents;
		jest.restoreAllMocks();
	} );

	test( 'rebinds hCaptcha only for ajax-rendered Gravity Forms', () => {
		document.body.innerHTML = `
			<form id="gform_1"></form>
			<form id="gform_2" target="gform_ajax_frame_2"></form>
		`;

		$( document ).trigger( 'gform_post_render', [ 1 ] );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();

		$( document ).trigger( 'gform_post_render', [ 2 ] );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );

	test.each( [ 'normal', 'compact', 'invisible', 'force' ] )( 'saves a draft from the first page with a %s widget', async ( mode ) => {
		document.body.innerHTML = `
			<form id="gform_5">
				<h-captcha class="h-captcha" data-size="${ mode === 'force' ? 'normal' : mode }" data-force="${ mode === 'force' }"></h-captcha>
				<div class="gform_page"><button type="button" class="gform_save_link">Save</button></div>
				<div class="gform_page" style="display:none">
					<button type="submit" class="gform_previous_button">Previous</button>
					<button type="submit" id="gform_submit_button_5">Submit</button>
				</div>
			</form>`;
		const widget = document.querySelector( 'h-captcha' );
		const save = document.querySelector( '.gform_save_link' );
		const handler = jest.fn();
		save.addEventListener( 'click', handler );
		widget.scrollIntoView = jest.fn();
		const app = new HCaptcha();
		jest.spyOn( app, 'render' ).mockImplementation( () => {
			widget.innerHTML = '<textarea name="h-captcha-response"></textarea>';
			return 'draft';
		} );
		app.bindEvents();
		expect( save.matches( app.submitButtonSelector ) ).toBe( true );
		window.hCaptchaGetWidgetId = ( element ) => app.getWidgetId( element );
		window.hcaptcha = { execute: jest.fn().mockResolvedValue( {} ) };
		save.click();
		expect( handler ).not.toHaveBeenCalled();
		widget.querySelector( 'textarea' ).value = 'solved';
		if ( mode === 'invisible' || mode === 'force' ) {
			expect( window.hcaptcha.execute ).toHaveBeenCalledWith( 'draft', { async: true } );
			await Promise.resolve();
		} else {
			expect( widget.scrollIntoView ).toHaveBeenCalled();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
			save.click();
		}
		expect( handler ).toHaveBeenCalledTimes( 1 );
	} );

	/**
	 * Render a two-page form with a file on its first page.
	 *
	 * @param {string} mode Widget size or 'force'.
	 * @param {string} name Name of the file input.
	 * @return {Object} Elements of the form.
	 */
	const renderFileForm = ( mode, name = 'input_1' ) => {
		document.body.innerHTML = `
			<form id="gform_6">
				<h-captcha class="h-captcha" data-size="${ mode === 'force' ? 'normal' : mode }" data-force="${ mode === 'force' }"></h-captcha>
				<div class="gform_page">
					<input type="file" ${ name ? `name="${ name }"` : '' }>
					<button type="button" class="gform_next_button">Next</button>
				</div>
				<div class="gform_page" style="display:none">
					<button type="submit" class="gform_previous_button">Previous</button>
					<button type="submit" id="gform_submit_button_6">Submit</button>
				</div>
			</form>`;
		const widget = document.querySelector( 'h-captcha' );
		const input = document.querySelector( '[type="file"]' );
		const next = document.querySelector( '.gform_next_button' );
		const handler = jest.fn();
		next.addEventListener( 'click', handler );
		widget.scrollIntoView = jest.fn();
		const app = new HCaptcha();
		jest.spyOn( app, 'render' ).mockImplementation( () => {
			widget.innerHTML = '<textarea name="h-captcha-response"></textarea>';
			return 'page';
		} );
		app.bindEvents();
		window.hCaptchaGetWidgetId = ( element ) => app.getWidgetId( element );
		window.hcaptcha = { execute: jest.fn().mockResolvedValue( {} ) };
		const select = ( ...files ) => {
			Object.defineProperty( input, 'files', { configurable: true, value: files } );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		};

		return { app, widget, next, handler, select };
	};

	test.each( [ 'normal', 'compact', 'invisible', 'force' ] )( 'sends a new file with the next page after a %s challenge', async ( mode ) => {
		const { app, widget, next, handler, select } = renderFileForm( mode );

		expect( app.getFoundFormById( document.forms[ 0 ].dataset.hCaptchaId ).submitButtonElement.id ).toBe( 'gform_submit_button_6' );
		select( new File( [ 'text' ], 'test.txt' ) );
		// Deferred API loading and timing checks hold this button too.
		expect( next.matches( app.submitButtonSelector ) ).toBe( true );

		next.click();
		expect( handler ).not.toHaveBeenCalled();
		widget.querySelector( 'textarea' ).value = 'solved';

		if ( mode === 'invisible' || mode === 'force' ) {
			expect( window.hcaptcha.execute ).toHaveBeenCalledWith( 'page', { async: true } );
			await Promise.resolve();
		} else {
			expect( widget.scrollIntoView ).toHaveBeenCalled();
			expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
			next.click();
		}

		expect( handler ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'changes a page without a new file at once', () => {
		const { app, next, handler, select } = renderFileForm( 'invisible' );

		next.click();
		expect( handler ).toHaveBeenCalledTimes( 1 );

		select( new File( [ 'text' ], 'test.txt' ) );
		select();
		expect( next.matches( app.submitButtonSelector ) ).toBe( false );
		next.click();
		expect( handler ).toHaveBeenCalledTimes( 2 );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
	} );

	test( 'does not count files of the multi-file uploader', () => {
		const { next, handler, select } = renderFileForm( 'invisible', '' );

		select( new File( [ 'text' ], 'test.txt' ) );
		next.click();

		expect( handler ).toHaveBeenCalledTimes( 1 );
		expect( window.hcaptcha.execute ).not.toHaveBeenCalled();
	} );

	test( 'renews the widget that stays on the page after the file is sent', () => {
		const { widget, select } = renderFileForm( 'invisible' );

		$( document ).trigger( 'gform_post_render', [ 6, 1 ] );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();

		select( new File( [ 'text' ], 'test.txt' ) );
		// Gravity Forms clears the input without an event.
		Object.defineProperty( document.querySelector( '[type="file"]' ), 'files', { configurable: true, value: [] } );
		$( document ).trigger( 'gform_post_render', [ 6, 2 ] );
		$( document ).trigger( 'gform_post_render', [ 6, 1 ] );

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledWith( widget );
	} );

	test.each( [
		[ 'input', 'invisible', '' ],
		[ 'button', 'invisible', 'gform_ajax_frame_40' ],
		[ 'input', 'normal', 'gform_ajax_frame_40' ],
		[ 'button', 'normal', '' ],
	] )( 'runs Gravity Forms and custom onclick handlers after %s verification (%s, target=%s)', ( tag, size, target ) => {
		document.body.innerHTML = `
			<div class="gform_wrapper">
				<form id="gform_40" target="${ target }">
					<div class="h-captcha" data-size="${ size }" data-force="${ size === 'normal' }"></div>
				</form>
			</div>
		`;
		const form = document.getElementById( 'gform_40' );
		const button = document.createElement( tag );
		button.type = 'submit';
		button.id = 'gform_submit_button_40';
		button.setAttribute( 'onclick', `
			window.gform.submission.handleButtonClick(this);
			var formEl = this.closest('.gform_wrapper');
			let div = document.createElement('div');
			div.classList.add('gform_yelp_spinner');
			formEl.append(div);
			formEl.classList.add('submitting');
		` );
		form.appendChild( button );
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );
		const requestSubmit = jest.spyOn( form, 'requestSubmit' );
		const handleButtonClick = jest.fn();
		window.gform = { submission: { handleButtonClick } };
		global.hcaptcha = { execute: jest.fn() };
		const hCaptcha = new HCaptcha();
		hCaptcha.setParams( { size } );
		jest.spyOn( hCaptcha, 'render' ).mockImplementation( ( element ) => {
			element.innerHTML = '<textarea name="h-captcha-response"></textarea>';
			return 'widget-40';
		} );
		hCaptcha.bindEvents();

		button.click();

		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( handleButtonClick ).not.toHaveBeenCalled();
		expect( document.querySelector( '.gform_yelp_spinner' ) ).toBeNull();

		form.querySelector( '[name="h-captcha-response"]' ).value = 'verified-token';
		hCaptcha.callback( 'verified-token' );

		expect( handleButtonClick ).toHaveBeenCalledTimes( 1 );
		expect( handleButtonClick ).toHaveBeenCalledWith( button );
		expect( document.querySelectorAll( '.gform_yelp_spinner' ) ).toHaveLength( 1 );
		expect( form.parentElement.classList.contains( 'submitting' ) ).toBe( true );
		expect( global.hcaptcha.execute ).toHaveBeenCalledTimes( 1 );
		expect( requestSubmit ).not.toHaveBeenCalled();
		expect( button.disabled ).toBe( false );
	} );

	test.each( [ false, true ] )( 'preserves other forms ajax submit status (%s)', ( isAjaxSubmitButton ) => {
		const button = document.createElement( 'button' );
		button.type = 'submit';
		button.id = 'other_submit_button_40';

		expect( wp.hooks.applyFilters( 'hcaptcha.ajaxSubmitButton', isAjaxSubmitButton, button ) )
			.toBe( isAjaxSubmitButton );
	} );
} );

describe( 'hCaptcha Gravity Forms null form branch', () => {
	afterEach( () => {
		global.jQuery = $;
		window.jQuery = $;
		delete window.hCaptchaBindEvents;
		jest.restoreAllMocks();
	} );

	test( 'returns when the form lookup fails', () => {
		jest.resetModules();
		const onMock = jest.fn();
		const jQueryStub = jest.fn( ( selector ) => {
			if ( selector === document ) {
				return {
					on: onMock,
				};
			}

			return null;
		} );

		global.jQuery = jQueryStub;
		window.jQuery = jQueryStub;
		window.hCaptchaBindEvents = jest.fn();

		require( '../../../assets/js/hcaptcha-gravity-forms.js' );

		const handler = onMock.mock.calls[ 0 ][ 1 ];

		expect( () => handler( {}, 10 ) ).not.toThrow();
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
	} );
} );
