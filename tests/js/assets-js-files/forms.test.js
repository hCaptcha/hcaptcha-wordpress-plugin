/* global HCaptchaListPageBaseObject */
// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

// Mocks for base and list page objects used by forms.js
const baseMock = {
	showSuccessMessage: jest.fn(),
	showErrorMessage: jest.fn(),
};

global.hCaptchaSettingsBase = baseMock;

global.HCaptchaListPageBaseObject = {
	noAction: 'No action selected',
	noItems: 'No items selected',
	DoingBulk: 'Doing bulk...',
	bulkError: 'Unknown result.',
};

// Default forms object
const defaultFormsObject = {
	ajaxUrl: 'https://test.test/wp-admin/admin-ajax.php',
	bulkAction: 'hcap_forms_bulk',
	bulkNonce: 'nonce-forms',
	bulkMessage: 'You can perform bulk actions on forms',
	missingDate: 'Please apply a date filter before performing a bulk action.',
	servedLabel: 'Served',
	served: [ { x: Date.now(), y: 5 } ],
	unit: 'day',
};

global.HCaptchaFormsObject = { ...defaultFormsObject };
require( '../../../assets/js/settings-list-page-base.js' );
window.hCaptchaBulkNotice = { save: jest.fn(), take: jest.fn( () => defaultFormsObject.bulkMessage ) };

// Chart mock (constructor spy)
const ChartMock = jest.fn();

global.Chart = ChartMock;

function getDom( { withButton = true, withDatepicker = true } = {} ) {
	return `
<html lang="en">
<body>
<div id="wpwrap">
	<div class="hcaptcha-header-bar"></div>
	<canvas id="formsChart"></canvas>
	<form id="forms-form">
		<select name="action">
			<option value="-1" selected>— Bulk actions —</option>
			<option value="export">Export</option>
		</select>
		<table class="wp-list-table widefat fixed striped table-view-list">
			<tbody>
				<tr>
					<th scope="row" class="check-column">
						<label>
							<input type="checkbox" name="bulk-checkbox[]" value="101" data-form-identity='{"source":"gravityforms","formId":"12"}' />
						</label>
					</th>
					<td class="name"><span class="hcaptcha-excerpt" data-source="gravityforms"></span></td>
					<td class="form_id">12</td>
				</tr>
				<tr>
					<th scope="row" class="check-column">
						<label>
							<input type="checkbox" name="bulk-checkbox[]" value="202" data-form-identity='{"source":"wpforms","formId":"34"}' />
						</label>
					</th>
					<th scope="row" class="name column-name column-primary"><span class="hcaptcha-excerpt" data-source="wpforms"></span></th>
					<td class="form_id">34</td>
				</tr>
			</tbody>
		</table>
		${ withButton ? '<button id="doaction" type="button">Apply</button>' : '' }
		${ withDatepicker ? '<input type="text" id="hcaptcha-datepicker" data-applied-date="2025-11-01" value="2025-11-01" />' : '' }
	</form>
	<div id="hcaptcha-message"></div>
</div>
</body>
</html>
	`;
}

function bootForms( domOverrides = {} ) {
	document.body.innerHTML = getDom( domOverrides );
	Object.assign( window.HCaptchaFormsObject, defaultFormsObject );
	// (Re)require the module only once; it attaches window.hCaptchaForms
	try {
		require( '../../../assets/js/forms.js' );
	} catch {
		// module may already be loaded in Jest cache; ignore
	}
	// Trigger jQuery ready by calling the exported function directly
	window.hCaptchaForms( $ );
}

describe( 'forms.js', () => {
	let postSpy;
	const originalInnerWidth = window.innerWidth;

	beforeEach( () => {
		jest.clearAllMocks();
		ChartMock.mockClear();
		postSpy = jest.spyOn( $, 'post' );
	} );

	afterEach( () => {
		postSpy.mockRestore();
		Object.defineProperty( window, 'innerWidth', { value: originalInnerWidth, configurable: true } );
	} );

	test( 'initChart constructs Chart with label/data and correct aspect ratio (wide)', () => {
		Object.defineProperty( window, 'innerWidth', { value: 1024, configurable: true } );
		bootForms();
		expect( ChartMock ).toHaveBeenCalledTimes( 1 );
		const cfg = ChartMock.mock.calls[ 0 ][ 1 ];
		expect( cfg.type ).toBe( 'bar' );
		expect( cfg.data.datasets[ 0 ].label ).toBe( defaultFormsObject.servedLabel );
		expect( cfg.data.datasets[ 0 ].data ).toEqual( defaultFormsObject.served );
		expect( cfg.options.aspectRatio ).toBe( 3 );
		expect( cfg.options.scales.x.time.unit ).toBe( defaultFormsObject.unit );
	} );

	test.each( [
		[ 'second', 'dd.MM.yyyy HH:mm:ss' ],
		[ 'minute', 'dd.MM.yyyy HH:mm' ],
	] )( 'chart tooltips show the precision of the %s scale', ( unit, expected ) => {
		const previous = defaultFormsObject.unit;
		try {
			defaultFormsObject.unit = unit;
			bootForms();
			expect( ChartMock.mock.calls[ 0 ][ 1 ].options.scales.x.time.tooltipFormat ).toBe( expected );
		} finally {
			defaultFormsObject.unit = previous;
		}
	} );

	test.each( [ true, false ] )( 'Apply blocks duplicate submissions and allows retry after an error (network: %s)', ( network ) => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		$( 'input[name="bulk-checkbox[]"]' ).first().prop( 'checked', true );
		const button = document.getElementById( 'doaction' );
		const pending = $.Deferred();
		postSpy.mockReturnValueOnce( pending ).mockReturnValue( $.Deferred() );

		button.click();
		button.dispatchEvent( new MouseEvent( 'click' ) );
		expect( button.disabled ).toBe( true );
		expect( postSpy ).toHaveBeenCalledTimes( 1 );

		if ( network ) {
			pending.reject( { statusText: 'Offline' } );
		} else {
			pending.resolve( { success: false, data: 'Failed' } );
		}

		expect( button.disabled ).toBe( false );
		button.click();
		expect( postSpy ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'initChart sets aspect ratio 2 on small screens', () => {
		Object.defineProperty( window, 'innerWidth', { value: 480, configurable: true } );
		bootForms();
		const cfg = ChartMock.mock.calls[ 0 ][ 1 ];
		expect( cfg.options.aspectRatio ).toBe( 2 );
	} );

	test( 'on ready shows bulk message and attaches click handler when #doaction exists', () => {
		bootForms();
		expect( baseMock.showSuccessMessage ).toHaveBeenCalledWith( defaultFormsObject.bulkMessage );
		// Simulate click to ensure a handler is attached (will trigger early noAction branch by default)
		$( '#doaction' ).trigger( 'click' );
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.noAction );
	} );

	test( 'gracefully handles missing #doaction (no listener) but still shows message', () => {
		bootForms( { withButton: false } );
		expect( baseMock.showSuccessMessage ).toHaveBeenCalledWith( defaultFormsObject.bulkMessage );
		// No button means anything to click. Ensure no exception and Chart was created
		expect( ChartMock ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'bulk action early return when action == -1 shows noAction and does not post', () => {
		bootForms();
		postSpy.mockImplementation( () => $.Deferred() );
		$( '#doaction' ).trigger( 'click' );
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.noAction );
		expect( postSpy ).not.toHaveBeenCalled();
	} );

	test( 'bulk action with no ids shows noItems and does not post', () => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		// Ensure all checkboxes are unchecked
		$( 'input[name="bulk-checkbox[]"]' ).prop( 'checked', false );
		postSpy.mockImplementation( () => $.Deferred() );
		$( '#doaction' ).trigger( 'click' );
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.noItems );
		expect( postSpy ).not.toHaveBeenCalled();
	} );

	test( 'payload includes mapped ids [{source, formId}] and datepicker value; success:true reloads', async () => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		const $checks = $( 'input[name="bulk-checkbox[]"]' );
		$checks.eq( 0 ).prop( 'checked', true );
		$checks.eq( 1 ).prop( 'checked', true );

		let captured;
		const d = $.Deferred();
		postSpy.mockImplementation( ( opts ) => {
			captured = opts;
			opts?.beforeSend?.();
			return d;
		} );

		// Spy on console.error to observe jsdom navigation error produced by reload()
		const consoleSpy = jest.spyOn( console, 'error' ).mockImplementation( () => {} );

		$( '#doaction' ).trigger( 'click' );
		d.resolve( { success: true, data: 'Done' } );
		await Promise.resolve();

		// Reload in jsdom triggers a navigation not implemented error; treat it as a proxy for a reload attempt
		expect( consoleSpy ).toHaveBeenCalled();
		expect( window.hCaptchaBulkNotice.save ).toHaveBeenCalledWith( defaultFormsObject.bulkAction, 'Done' );
		expect( captured ).toBeTruthy();
		expect( captured.url ).toBe( defaultFormsObject.ajaxUrl );
		expect( captured.data.action ).toBe( defaultFormsObject.bulkAction );
		expect( captured.data.nonce ).toBe( defaultFormsObject.bulkNonce );
		expect( captured.data.bulk ).toBe( 'export' );
		// Datepicker present in default DOM with a value
		expect( captured.data.date ).toBe( '2025-11-01' );
		const ids = JSON.parse( captured.data.ids );
		expect( ids ).toEqual( [
			{ source: 'gravityforms', formId: '12' },
			{ source: 'wpforms', formId: '34' },
		] );
		consoleSpy.mockRestore();
	} );

	test.each( [ 'form&amp;name', 'form&#38;name', 'form&#x26;name' ] )( 'bulk selection preserves the stored identity %s', ( formId ) => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		const check = document.querySelectorAll( 'input[name="bulk-checkbox[]"]' )[ 1 ];
		check.checked = true;
		check.dataset.formIdentity = JSON.stringify( { source: 'gravityforms', formId } );
		const row = check.closest( 'tr' );
		row.querySelector( '.hcaptcha-excerpt' ).dataset.source = 'gravityforms';
		row.querySelector( '.form_id' ).innerHTML = formId;
		postSpy.mockImplementation( () => $.Deferred() );

		document.getElementById( 'doaction' ).click();

		expect( JSON.parse( postSpy.mock.calls[ 0 ][ 0 ].data.ids ) ).toEqual( [ { source: 'gravityforms', formId } ] );
	} );

	test( 'bulk action rejects a missing raw identity', () => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		const check = document.querySelector( 'input[name="bulk-checkbox[]"]' );
		check.checked = true;
		delete check.dataset.formIdentity;
		postSpy.mockImplementation( () => $.Deferred() );

		document.getElementById( 'doaction' ).click();

		expect( postSpy ).not.toHaveBeenCalled();
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.bulkError );
	} );

	test.each( [ 'trash', 'restore', 'delete' ] )( '%s uses the applied period even while editing dates', ( action ) => {
		bootForms();
		document.querySelector( 'select[name="action"]' ).add( new Option( action, action, true, true ) );
		$( 'input[name="bulk-checkbox[]"]' ).prop( 'checked', true );
		document.getElementById( 'hcaptcha-datepicker' ).value = '2025-10-01 - 2025-11-01';
		postSpy.mockImplementation( () => $.Deferred() );

		document.getElementById( 'doaction' ).click();

		expect( postSpy ).toHaveBeenCalledTimes( 1 );
		expect( postSpy.mock.calls[ 0 ][ 0 ].data ).toMatchObject( { bulk: action, date: '2025-11-01' } );
		expect( JSON.parse( postSpy.mock.calls[ 0 ][ 0 ].data.ids ) ).toEqual( [
			{ source: 'gravityforms', formId: '12' },
			{ source: 'wpforms', formId: '34' },
		] );
	} );

	test.each( [ true, false ] )( 'does not post without an applied period (picker present: %s)', ( withDatepicker ) => {
		bootForms( { withDatepicker } );
		$( '#hcaptcha-datepicker' ).removeAttr( 'data-applied-date' );
		$( 'select[name="action"]' ).val( 'export' );
		$( 'input[name="bulk-checkbox[]"]' ).first().prop( 'checked', true );
		postSpy.mockImplementation( () => $.Deferred() );

		$( '#doaction' ).trigger( 'click' );

		expect( postSpy ).not.toHaveBeenCalled();
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( defaultFormsObject.missingDate );
	} );

	test( 'beforeSend shows DoingBulk; success:false shows error and no reload', async () => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		$( 'input[name="bulk-checkbox[]"]' ).first().prop( 'checked', true );

		const d = $.Deferred();
		postSpy.mockImplementation( ( opts ) => {
			// Call beforeSend immediately
			opts?.beforeSend?.();
			return d;
		} );

		const consoleSpy = jest.spyOn( console, 'error' ).mockImplementation( () => {} );

		$( '#doaction' ).trigger( 'click' );
		// Resolve with failure
		d.resolve( { success: false, data: 'Bad request' } );
		await Promise.resolve();

		expect( baseMock.showSuccessMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.DoingBulk );
		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( 'Bad request' );
		// No reload attempt expected on failure
		expect( consoleSpy ).not.toHaveBeenCalled();

		consoleSpy.mockRestore();
	} );

	test.each( [ null, undefined, '0', '<html>', { success: false } ] )( 'reports a missing bulk result for %p', ( response ) => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		$( 'input[name="bulk-checkbox[]"]' ).first().prop( 'checked', true );

		const d = $.Deferred();
		postSpy.mockImplementation( () => d );
		$( '#doaction' ).trigger( 'click' );
		d.resolve( response );

		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( HCaptchaListPageBaseObject.bulkError );
		expect( $( '#doaction' ).prop( 'disabled' ) ).toBe( false );
	} );

	test( 'fail path shows error message statusText', async () => {
		bootForms();
		$( 'select[name="action"]' ).val( 'export' );
		$( 'input[name="bulk-checkbox[]"]' ).first().prop( 'checked', true );

		const d = $.Deferred();
		postSpy.mockImplementation( () => d );

		$( '#doaction' ).trigger( 'click' );
		d.reject( { statusText: 'Boom' } );
		await Promise.resolve();

		expect( baseMock.showErrorMessage ).toHaveBeenCalledWith( 'Boom' );
	} );
} );
