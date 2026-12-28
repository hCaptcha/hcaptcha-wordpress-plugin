// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

describe( 'hCaptcha Customer Reviews', () => {
	let helperMock;
	let prefilterCallbacks;
	let originalAjaxPrefilter;
	let originalJQuery;
	let jQueryProxy;

	function installJQueryProxy() {
		originalJQuery = global.jQuery;
		prefilterCallbacks = [];
		jQueryProxy = ( selector, context ) => {
			if ( typeof selector === 'function' ) {
				jQueryProxy.readyCallback = selector;

				return $( document );
			}

			return $( selector, context );
		};
		Object.assign( jQueryProxy, $ );
		jQueryProxy.fn = $.fn;
		originalAjaxPrefilter = $.ajaxPrefilter;
		jQueryProxy.ajaxPrefilter = jest.fn( ( callback ) => {
			prefilterCallbacks.push( callback );
		} );
		global.jQuery = jQueryProxy;
		global.$ = jQueryProxy;
		window.jQuery = jQueryProxy;
		window.$ = jQueryProxy;
	}

	function loadCustomerReviews() {
		jest.resetModules();
		helperMock = {
			getAction: jest.fn( ( options ) => new URLSearchParams( options.data ).get( 'action' ) ?? '' ),
			addHCaptchaData: jest.fn( ( options ) => {
				options.data += '&hcap_fst_token=';
			} ),
		};
		jest.doMock( '../../../assets/js/hcaptcha-helper.js', () => ( {
			helper: helperMock,
		} ) );

		installJQueryProxy();
		window.wp = {
			hooks: {
				addFilter: jest.fn(),
			},
		};
		global.wp = window.wp;
		window.hCaptchaBindEvents = jest.fn();
		global.hCaptchaBindEvents = window.hCaptchaBindEvents;
		window.hCaptchaFST = {
			getToken: jest.fn(),
		};
		delete window.hCaptchaCustomerReviews;

		require( '../../../assets/js/hcaptcha-customer-reviews.js' );
	}

	function runReady() {
		$( document ).off( 'click' );
		prefilterCallbacks = [];
		window.hCaptchaCustomerReviews.ready();

		return prefilterCallbacks[ prefilterCallbacks.length - 1 ];
	}

	beforeEach( () => {
		document.body.innerHTML = `
			<div id="tab-reviews">
				<form id="review_form"></form>
				<input name="hcap_fst_token" value="review-token">
			</div>
			<div id="tab-cr_qna">
				<div id="cr_qna"></div>
				<div data-question="question-1"></div>
				<input name="hcap_fst_token" value="qna-token">
			</div>
			<div id="tab-title-reviews"><a href="#reviews">Reviews</a></div>
		`;
		loadCustomerReviews();
	} );

	afterEach( () => {
		$( document ).off();
		$.ajaxPrefilter = originalAjaxPrefilter;
		global.jQuery = originalJQuery || $;
		global.$ = originalJQuery || $;
		window.jQuery = originalJQuery || $;
		window.$ = originalJQuery || $;
		jest.dontMock( '../../../assets/js/hcaptcha-helper.js' );
		delete window.hCaptchaCustomerReviews;
		delete window.hCaptchaBindEvents;
		delete window.hcaptcha;
		delete global.hCaptchaBindEvents;
		delete window.hCaptchaFST;
		delete window.wp;
		delete global.wp;
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'registers Customer Reviews selectors', () => {
		const formFilter = window.wp.hooks.addFilter.mock.calls[ 0 ][ 2 ];
		const buttonFilter = window.wp.hooks.addFilter.mock.calls[ 1 ][ 2 ];

		expect( formFilter( 'form' ) ).toBe(
			'form, div#tab-reviews, div#tab-cr_qna, div.cr-review-form-wrap, div.cr-qna-list-inl-answ, div.cr-qna-new-q-form',
		);
		expect( formFilter( 'form', true ) ).toBe(
			'form, div#review_form, div.cr-review-form-wrap, div.cr-qna-list-inl-answ, div.cr-qna-new-q-form',
		);
		expect( buttonFilter( 'button[type="submit"]' ) ).toBe(
			'button[type="submit"], button.cr-review-form-submit',
		);
	} );

	test.each( [ 'reviews', 'cr_qna' ] )( 'opening %s binds a missing widget without resetting existing responses', ( tab ) => {
		document.body.innerHTML = '<form><div class="h-captcha"></div></form>' +
			`<div id="tab-title-${ tab }"><a href="#tab-${ tab }">Open</a></div>` +
			`<div id="tab-${ tab }"><div class="h-captcha"></div></div>`;
		const link = $( `#tab-title-${ tab } a` );
		const container = document.getElementById( 'tab-' + tab );
		runReady();
		link.trigger( 'click' );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();

		window.hcaptcha = { render: jest.fn() };
		link.trigger( 'click' );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledWith( container.querySelector( '.h-captcha' ) );

		container.dataset.hCaptchaId = 'bound';
		link.trigger( 'click' );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'binds only unrendered review widgets when the SDK won the race', () => {
		document.body.innerHTML = '<form><div class="h-captcha"></div></form>' +
			'<div id="tab-reviews"><div class="h-captcha"></div></div>' +
			'<div class="cr-review-form-wrap" data-h-captcha-id="bound"><div class="h-captcha"></div></div>';
		window.hcaptcha = { render: jest.fn() };
		runReady();
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledWith( document.querySelector( '#tab-reviews .h-captcha' ) );
	} );

	test( 'ignores ajax data that cannot contain Customer Reviews actions', () => {
		const prefilterCallback = runReady();

		prefilterCallback( {} );
		prefilterCallback( { data: { action: 'cr_submit_review' } } );
		prefilterCallback( { data: 'action=other_action' } );

		expect( helperMock.addHCaptchaData ).not.toHaveBeenCalled();
	} );

	test.each( [ 'cr_upload_media', 'cr_upload_local_images_frontend' ] )( 'sends a fresh proof with %s', async ( action ) => {
		const prefilter = runReady();
		const form = document.querySelector( '#review_form' );
		form.innerHTML = '<input name="hcaptcha_customer_reviews_nonce" value="nonce"><input name="hcaptcha-widget-id" value="signed">' +
			'<div class="h-captcha"><textarea name="h-captcha-response">form-response</textarea></div>';
		helperMock.getHCaptchaData = jest.fn( () => ( { 'h-captcha-response': 'form-response', 'hcaptcha-widget-id': 'signed' } ) );
		window.wp.hooks.removeFilter = jest.fn();
		window.hCaptcha = { render: jest.fn( () => 'file-widget' ) };
		window.hcaptcha = {
			render: jest.fn(),
			execute: jest.fn().mockResolvedValue( { response: 'file-response' } ),
			remove: jest.fn(),
		};
		const send = jest.fn();
		const request = $.Deferred();
		const data = new FormData();
		data.set( 'action', action );
		const options = { data, xhr: () => ( { send } ) };
		prefilter( options, {}, request );
		options.xhr().send( data );
		await new Promise( ( resolve ) => window.setTimeout( resolve ) );
		delete window.hCaptcha;
		const body = send.mock.calls[ 0 ][ 0 ];
		expect( body.get( 'action' ) ).toBe( action );
		expect( body.get( 'h-captcha-response' ) ).toBe( 'file-response' );
		expect( body.get( 'hcaptcha-widget-id' ) ).toBe( 'signed' );
		request.resolve();
		await Promise.resolve();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );

	test( 'uses the review shortcode wrapper without a product tab', () => {
		document.body.innerHTML = '<div class="cr-review-form-wrap"><input name="hcap_fst_token" value="grid"><button>Review</button></div>';
		const options = { data: 'action=cr_submit_review', context: $( 'button' ) };
		runReady()( options );
		expect( helperMock.addHCaptchaData.mock.calls[ 0 ][ 3 ][ 0 ] ).toBe( document.body.firstElementChild );
		expect( new URLSearchParams( options.data ).get( 'hcap_fst_token' ) ).toBe( 'grid' );
	} );

	test( 'adds hCaptcha data to review submissions', () => {
		const prefilterCallback = runReady();
		const options = {
			data: 'action=cr_submit_review',
		};

		prefilterCallback( options );

		expect( helperMock.addHCaptchaData ).toHaveBeenCalledWith(
			options,
			'cr_submit_review',
			'hcaptcha_customer_reviews_nonce',
			expect.objectContaining( {
				0: document.getElementById( 'review_form' ),
				length: 1,
			} ),
		);
		expect( new URLSearchParams( options.data ).get( 'hcap_fst_token' ) ).toBe( 'review-token' );
	} );

	test( 'adds hCaptcha data to Q&A submissions with and without question id', () => {
		const prefilterCallback = runReady();
		const questionOptions = {
			data: 'action=cr_new_qna&questionID=question-1',
		};
		const newQuestionOptions = {
			data: 'action=cr_new_qna',
		};

		prefilterCallback( questionOptions );
		prefilterCallback( newQuestionOptions );

		expect( helperMock.addHCaptchaData ).toHaveBeenNthCalledWith(
			1,
			questionOptions,
			'cr_new_qna',
			'hcaptcha_customer_reviews_nonce',
			expect.objectContaining( {
				0: document.querySelector( '[data-question="question-1"]' ),
				length: 1,
			} ),
		);
		expect( helperMock.addHCaptchaData ).toHaveBeenNthCalledWith(
			2,
			newQuestionOptions,
			'cr_new_qna',
			'hcaptcha_customer_reviews_nonce',
			expect.objectContaining( {
				0: document.getElementById( 'cr_qna' ),
				length: 1,
			} ),
		);
		expect( new URLSearchParams( questionOptions.data ).get( 'hcap_fst_token' ) ).toBe( 'qna-token' );
		expect( new URLSearchParams( newQuestionOptions.data ).get( 'hcap_fst_token' ) ).toBe( 'qna-token' );
	} );

	test( 'fills only new answer forms after pagination and search', () => {
		const answer = '<div class="cr-qna-list-inl-answ"><div class="cr-review-form-buttons"></div></div>';
		document.body.innerHTML = '<template id="hcaptcha-cr-answer"><h-captcha></h-captcha></template>' + answer;
		const refresh = () => window.hCaptchaCustomerReviews.ajaxComplete( null, null, { data: 'action=cr_show_more_qna' } );
		refresh();
		document.body.insertAdjacentHTML( 'beforeend', answer );
		refresh();
		expect( document.querySelectorAll( '.cr-qna-list-inl-answ h-captcha' ) ).toHaveLength( 2 );
		document.querySelector( '.cr-qna-list-inl-answ' ).replaceWith( document.createElement( 'div' ) );
		refresh();
		expect( document.querySelectorAll( '.cr-qna-list-inl-answ h-captcha' ) ).toHaveLength( 1 );
	} );

	test( 'refreshes hCaptcha and FST after protected AJAX requests only', () => {
		runReady();

		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=other_action' } ] );
		expect( window.hCaptchaBindEvents ).not.toHaveBeenCalled();
		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();

		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=cr_submit_review' } ] );
		$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=cr_new_qna' } ] );

		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 2 );
		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'refreshes hCaptcha when FST is disabled', () => {
		runReady();
		delete window.hCaptchaFST;

		expect( () => {
			$( document ).trigger( 'ajaxComplete', [ {}, { data: 'action=cr_submit_review' } ] );
		} ).not.toThrow();
		expect( window.hCaptchaBindEvents ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'reuses existing app object', () => {
		jest.resetModules();
		const existingApp = {
			init: jest.fn(),
		};

		window.hCaptchaCustomerReviews = existingApp;

		require( '../../../assets/js/hcaptcha-customer-reviews.js' );

		expect( window.hCaptchaCustomerReviews ).toBe( existingApp );
		expect( existingApp.init ).toHaveBeenCalledTimes( 1 );
	} );
} );
