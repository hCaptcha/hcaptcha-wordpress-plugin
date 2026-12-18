// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

describe( 'SupportCandy ticket form', () => {
	beforeEach( () => {
		jest.resetModules();

		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		window.hCaptchaFST = {
			getToken: jest.fn(),
		};

		require( '../../../assets/js/hcaptcha-support-candy.js' );
	} );

	afterEach( () => {
		$( document ).off( 'ajaxSuccess ajaxComplete' );
		document.body.innerHTML = '';
		delete window.hCaptchaFST;
	} );

	test( 'FST token is refreshed after a ticket submission completes', () => {
		const data = new FormData();

		data.set( 'action', 'wpsc_set_ticket_form' );
		$( document ).trigger( 'ajaxComplete', [ {}, { data } ] );

		expect( window.hCaptchaFST.getToken ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'FST token is not refreshed after an unrelated request', () => {
		$( document ).trigger( 'ajaxComplete', [ {}, { data: { action: 'other_action' } } ] );

		expect( window.hCaptchaFST.getToken ).not.toHaveBeenCalled();
	} );
} );
