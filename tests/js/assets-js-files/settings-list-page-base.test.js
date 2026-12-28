// noinspection JSUnresolvedFunction,JSUnresolvedVariable

/* eslint-disable import/no-extraneous-dependencies */

// whatwg-url serializer — same registry as jsdom since it's a plain Node module.
const whatwgURL = require( 'whatwg-url' );

/**
 * Return the LocationImpl instance backing window.location by inspecting its
 * own Symbol-keyed properties for the one that owns _locationObjectSetterNavigate.
 *
 * @return {Object} The actual LocationImpl instance used by jsdom.
 */
function getLocationImplInstance() {
	for ( const sym of Object.getOwnPropertySymbols( window.location ) ) {
		const val = window.location[ sym ];

		if ( val && typeof val._locationObjectSetterNavigate === 'function' ) {
			return val;
		}
	}

	throw new Error( 'LocationImpl instance not found on window.location' );
}

const defaultListPageBaseObject = {
	delimiter: ' to ',
	locale: 'en',
	noAction: 'No action selected',
	noItems: 'No items selected',
	DoingBulk: 'Doing bulk...',
};

global.HCaptchaListPageBaseObject = { ...defaultListPageBaseObject };

// flatpickr mock.
const flatpickrInstance = {
	setDate: jest.fn(),
	clear: jest.fn(),
	altInput: { value: '2024-01-01 to 2024-01-31' },
};

const flatpickrMock = jest.fn( ( _el, opts ) => {
	flatpickrInstance._opts = opts;
	return flatpickrInstance;
} );

flatpickrMock.l10ns = { en: {} };
global.flatpickr = flatpickrMock;

function getDom( { withDatepicker = true, customChecked = false, radioValue = '7days' } = {} ) {
	const datepickerEl = withDatepicker ? '<input id="hcaptcha-datepicker" type="text" value="" />' : '';
	const customCheckedAttr = customChecked ? 'checked' : '';

	return `
<html lang="en">
<body>
<form id="hcaptcha-options">
	<div class="hcaptcha-filter">
		<label>
			<input type="radio" name="date_range" value="7days" data-default ${ radioValue === '7days' ? 'checked' : '' } />
			Last 7 days
		</label>
		<label>
			<input type="radio" name="date_range" value="30days" ${ radioValue === '30days' ? 'checked' : '' } />
			Last 30 days
		</label>
		<label>
			<input type="radio" name="date_range" value="custom" ${ customChecked ? customCheckedAttr : '' } />
			Custom
		</label>
		${ datepickerEl }
		<input type="hidden" value="custom" />
	</div>
	<button id="hcaptcha-datepicker-popover-button" type="button">Filter</button>
	<div class="hcaptcha-datepicker-popover" style="display:none">
		<div>Popover content</div>
	</div>
	<input type="reset" value="Reset" />
	<input id="current-page-selector" type="number" value="1" />
	<button type="submit">Apply</button>
</form>
</body>
</html>
	`.trim();
}

function bootModule( domOptions = {}, objectOverrides = {} ) {
	jest.resetModules();
	document.body.innerHTML = getDom( domOptions );
	if ( domOptions.empty ) {
		document.getElementById( 'current-page-selector' ).remove();
	}
	global.HCaptchaListPageBaseObject = { ...defaultListPageBaseObject, ...objectOverrides };
	flatpickrMock.mockClear();
	flatpickrInstance.setDate.mockClear();
	flatpickrInstance.clear.mockClear();

	require( '../../../assets/js/settings-list-page-base.js' );
	window.hCaptchaSettingsListPagePage();
}

/**
 * Spy on the real LocationImpl prototype's href getter to control window.location.href.
 *
 * @param {string} url URL to return from window.location.href.
 * @return {jest.SpyInstance} Active spy instance.
 */
function setCurrentUrl( url ) {
	const proto = Object.getPrototypeOf( getLocationImplInstance() );

	return jest.spyOn( proto, 'href', 'get' ).mockReturnValue( url );
}

/**
 * Return the URL that was navigated to via the navigation spy.
 *
 * @param {jest.SpyInstance} navSpy Active spy on _locationObjectSetterNavigate.
 * @return {string|undefined} Serialized URL, or undefined if not called.
 */
function getNavUrl( navSpy ) {
	if ( ! navSpy.mock.calls.length ) {
		return undefined;
	}
	return whatwgURL.serializeURL( navSpy.mock.calls[ 0 ][ 0 ] );
}

describe( 'settings-list-page-base.js', () => {
	test( 'only the current report column request uses the tab-specific page', () => {
		const previous = window.jQuery;
		const settings = global.HCaptchaListPageBaseObject;
		const page = 'settings_page_hcaptcha';
		const savedPage = window.pagenow;
		const ajaxPrefilter = jest.fn();
		window.jQuery = { ajaxPrefilter };
		window.pagenow = page;

		try {
			bootModule( {}, { columnPage: page + '-forms' } );
			const filter = ajaxPrefilter.mock.calls[ 0 ][ 0 ];
			const options = { data: 'action=hidden-columns&page=settings_page_hcaptcha&hidden=served&screenoptionnonce=demo' };
			const original = options.data;

			filter( options, { data: { action: 'other', page } } );
			filter( options, { data: { action: 'hidden-columns', page: 'other' } } );
			expect( options.data ).toBe( original );

			filter( options, { data: { action: 'hidden-columns', page } } );
			expect( options.data ).toBe( original.replace( page, page + '-forms' ) );
		} finally {
			window.jQuery = previous;
			global.HCaptchaListPageBaseObject = settings;
			window.pagenow = savedPage;
		}
	} );

	test( 'chart ticks and tooltips distinguish both occurrences of a repeated hour', () => {
		bootModule();
		const data = { '2026-10-25T03:30+03:00': 1, '2026-10-25T03:30+02:00': 1 };
		const { ticks, plugins } = window.hCaptchaChartLabels( data );
		for ( const date of Object.keys( data ) ) {
			const x = Date.parse( date );
			expect( ticks.callback( x ) ).toBe( date.slice( 11 ) );
			expect( plugins.tooltip.callbacks.title( [ { parsed: { x } } ] ) ).toBe( date.replace( 'T', ' ' ) );
		}

		expect( window.hCaptchaChartLabels( { '2026-10-24 03:30': 1 } ) ).toEqual( {} );
	} );

	test( 'a bulk notice belongs to one report and is consumed only once', () => {
		bootModule();
		window.history.replaceState( { unrelated: 'keep' }, '' );
		const notices = window.hCaptchaBulkNotice;
		notices.save( 'events', 'Restored <one>' );
		expect( notices.take( 'forms' ) ).toBe( '' );
		expect( notices.take( 'events' ) ).toBe( 'Restored &lt;one&gt;' );
		expect( notices.take( 'events' ) ).toBe( '' );
		expect( window.history.state ).toEqual( { unrelated: 'keep' } );
	} );

	test.each( [ 'forms', 'events' ] )( 'initializing a %s tab twice preserves the pending restore notice', ( report ) => {
		const action = 'hcaptcha-' + report + '-bulk';
		bootModule();
		window.hCaptchaBulkNotice.save( action, 'Restored' );

		bootModule();
		bootModule();

		expect( window.hCaptchaBulkNotice.take( action ) ).toBe( 'Restored' );
		expect( window.hCaptchaBulkNotice.take( action ) ).toBe( '' );
	} );

	test( 'expired notices are discarded', () => {
		bootModule();
		const notices = window.hCaptchaBulkNotice;
		jest.spyOn( Date, 'now' ).mockReturnValueOnce( 1 );
		notices.save( 'forms', 'Restored' );
		expect( notices.take( 'forms' ) ).toBe( '' );
		expect( window.history.state.hCaptchaBulkNotice ).toBeUndefined();
	} );

	let navSpy;
	let hrefGetterSpy;

	beforeEach( () => {
		// Suppress "Not implemented: navigation" and capture the target URL.
		const proto = Object.getPrototypeOf( getLocationImplInstance() );

		navSpy = jest.spyOn( proto, '_locationObjectSetterNavigate' )
			.mockImplementation( () => {} );
		hrefGetterSpy = null;
	} );

	afterEach( () => {
		jest.resetModules();
		navSpy.mockRestore();

		if ( hrefGetterSpy ) {
			hrefGetterSpy.mockRestore();
			hrefGetterSpy = null;
		}
	} );

	// ── Early return ──────────────────────────────────────────────────────────

	test( 'returns early when #hcaptcha-datepicker is absent', () => {
		jest.resetModules();
		document.body.innerHTML = getDom( { withDatepicker: false } );
		require( '../../../assets/js/settings-list-page-base.js' );
		window.hCaptchaSettingsListPagePage();
		expect( flatpickrMock ).not.toHaveBeenCalled();
	} );

	// ── onToggle ──────────────────────────────────────────────────────────────

	test( 'onToggle: opens popover (display:none → block) and sets aria-expanded="true"', () => {
		bootModule();
		const btn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		popover.style.display = 'none';

		btn.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

		expect( popover.style.display ).toBe( 'block' );
		expect( document.getElementById( 'hcaptcha-datepicker-popover-button' ).getAttribute( 'aria-expanded' ) ).toBe( 'true' );
	} );

	test( 'onToggle: closes popover (display:block → none) and sets aria-expanded="false"', () => {
		bootModule();
		const btn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		popover.style.display = 'block';

		btn.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

		expect( popover.style.display ).toBe( 'none' );
		expect( document.getElementById( 'hcaptcha-datepicker-popover-button' ).getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	test( 'Escape dismisses the date choices and focuses the toggle', () => {
		bootModule();
		const btn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		const choice = document.querySelector( '.hcaptcha-filter input[type="radio"]' );
		btn.click();
		choice.focus();
		choice.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );

		expect( document.activeElement ).toBe( btn );
		expect( btn.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	test( 'onToggle: opens popover when display is empty string', () => {
		bootModule();
		const btn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		popover.style.display = '';

		btn.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

		expect( popover.style.display ).toBe( 'block' );
	} );

	// ── onClickOutside ────────────────────────────────────────────────────────

	test( 'onClickOutside: hides popover when clicking outside it', () => {
		bootModule();
		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		popover.style.display = 'block';

		document.body.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

		expect( popover.style.display ).toBe( 'none' );
		expect( document.getElementById( 'hcaptcha-datepicker-popover-button' ).getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( popover.hasAttribute( 'aria-expanded' ) ).toBe( false );
	} );

	test( 'onClickOutside: does NOT hide popover when clicking inside it', () => {
		bootModule();
		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		popover.style.display = 'block';

		const inner = popover.querySelector( 'div' );
		inner.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

		expect( popover.style.display ).toBe( 'block' );
	} );

	// ── onSubmitDatepicker ────────────────────────────────────────────────────

	test( 'onSubmitDatepicker: clears radio names, hides popover, navigates with date when datepicker has value', () => {
		hrefGetterSpy = setCurrentUrl( 'http://localhost/?page=hcaptcha-forms&paged=3&order=asc' );
		bootModule();
		const form = document.getElementById( 'hcaptcha-options' );
		const datepicker = document.getElementById( 'hcaptcha-datepicker' );
		datepicker.value = '2024-01-01 to 2024-01-31';

		form.dispatchEvent( new Event( 'submit', { bubbles: true } ) );

		form.querySelectorAll( 'input[type="radio"]' ).forEach( ( r ) => {
			expect( r.name ).toBe( '' );
		} );

		const popover = document.querySelector( '.hcaptcha-datepicker-popover' );
		expect( popover.style.display ).toBe( 'none' );
		expect( document.getElementById( 'hcaptcha-datepicker-popover-button' ).getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( navSpy ).toHaveBeenCalled();
		expect( getNavUrl( navSpy ) ).toContain( 'date=' );
		expect( getNavUrl( navSpy ) ).not.toContain( 'paged=' );
		expect( getNavUrl( navSpy ) ).toContain( 'order=asc' );
	} );

	test( 'onSubmitDatepicker: navigates without date param when datepicker is empty', () => {
		bootModule();
		hrefGetterSpy = setCurrentUrl( 'http://localhost/?page=hcaptcha-events&date=2024-01-01&paged=3' );
		const form = document.getElementById( 'hcaptcha-options' );
		const datepicker = document.getElementById( 'hcaptcha-datepicker' );
		datepicker.value = '';

		form.dispatchEvent( new Event( 'submit', { bubbles: true } ) );

		expect( navSpy ).toHaveBeenCalled();
		expect( getNavUrl( navSpy ) ).not.toContain( 'date=' );
		expect( getNavUrl( navSpy ) ).not.toContain( 'paged=' );
	} );

	// ── onPageNumberEnter ─────────────────────────────────────────────────────

	test( 'onPageNumberEnter: ignores non-Enter keys', () => {
		bootModule();
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = '2';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true } ) );

		expect( navSpy ).not.toHaveBeenCalled();
	} );

	test( 'onPageNumberEnter: does not navigate when newPaged is invalid (NaN)', () => {
		bootModule();
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = 'abc';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );

		expect( navSpy ).not.toHaveBeenCalled();
	} );

	test( 'onPageNumberEnter: does not navigate when newPaged < 1', () => {
		bootModule();
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = '0';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );

		expect( navSpy ).not.toHaveBeenCalled();
	} );

	test( 'onPageNumberEnter: does not navigate when newPaged equals current paged', () => {
		bootModule();
		// Set a valid paged=3 in URL: covers false branch of line 105 (paged >= 1).
		// Input=3 equals paged=3: covers the false branch of line 115 (newPaged === paged).
		hrefGetterSpy = setCurrentUrl( 'http://localhost/?paged=3' );
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = '3';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );

		expect( navSpy ).not.toHaveBeenCalled();
	} );

	test( 'onPageNumberEnter: navigates to new page when newPaged differs from current paged', () => {
		bootModule();
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = '5';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );

		expect( navSpy ).toHaveBeenCalled();
		expect( getNavUrl( navSpy ) ).toContain( 'paged=5' );
	} );

	test( 'onPageNumberEnter: treats missing paged param as page 1, navigates when newPaged differs', () => {
		bootModule();
		const pageSelector = document.getElementById( 'current-page-selector' );

		pageSelector.value = '2';
		pageSelector.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );

		expect( navSpy ).toHaveBeenCalled();
		expect( getNavUrl( navSpy ) ).toContain( 'paged=2' );
	} );

	// ── onResetDatepicker ─────────────────────────────────────────────────────

	test.each( [ 'cancel', 'outside', 'toggle' ] )( 'restores the applied choice, dates and label on %s', ( close ) => {
		jest.resetModules();
		document.body.innerHTML = getDom( { customChecked: true } );
		const picker = document.getElementById( 'hcaptcha-datepicker' );
		const applied = '2024-01-02 to 2024-01-03';
		picker.value = applied;
		require( '../../../assets/js/settings-list-page-base.js' );
		window.hCaptchaSettingsListPagePage();
		const toggle = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		const label = toggle.textContent;
		toggle.click();
		picker.value = '2024-01-01 to 2024-01-31';
		const preset = document.querySelector( '[data-default]' );
		preset.checked = true;
		preset.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		flatpickrInstance.setDate.mockClear();
		const target = { cancel: document.querySelector( '[type="reset"]' ), outside: document.body, toggle };
		target[ close ].click();

		expect( picker.dataset.appliedDate ).toBe( applied );
		expect( flatpickrInstance.setDate ).toHaveBeenCalledWith( applied );
		expect( document.querySelector( 'input[value="custom"]' ).checked ).toBe( true );
		expect( toggle.textContent ).toBe( label );
		expect( toggle.nextElementSibling.style.display ).toBe( 'none' );
	} );

	// ── onUpdateDatepicker ────────────────────────────────────────────────────

	test( 'keeps the calendar active when WordPress omits empty pagination', () => {
		bootModule( { empty: true } );
		const period = document.querySelector( 'input[value="30days"]' );
		period.value = '2024-05-01 to 2024-05-30';
		period.checked = true;
		period.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( flatpickrMock ).toHaveBeenCalledTimes( 1 );
		expect( flatpickrInstance.setDate ).toHaveBeenCalledWith( [ '2024-05-01', '2024-05-30' ] );
	} );

	test( 'onUpdateDatepicker: calls setDate when value contains two parts separated by delimiter', () => {
		bootModule();
		const defaultRadio = document.querySelector( 'input[type="radio"][data-default]' );
		defaultRadio.value = '2024-01-01 to 2024-01-31';
		defaultRadio.checked = true;

		defaultRadio.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( flatpickrInstance.setDate ).toHaveBeenCalledWith( [ '2024-01-01', '2024-01-31' ] );
	} );

	test( 'onUpdateDatepicker: calls clear when value does not contain delimiter', () => {
		bootModule();
		const defaultRadio = document.querySelector( 'input[type="radio"][data-default]' );
		defaultRadio.value = 'all';
		defaultRadio.checked = true;

		flatpickrInstance.clear.mockClear();
		defaultRadio.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( flatpickrInstance.clear ).toHaveBeenCalled();
	} );

	test( 'onUpdateDatepicker: uses datepicker value and sets filterBtn text via flatpickr onChange with dateStr', () => {
		bootModule();
		const datepicker = document.getElementById( 'hcaptcha-datepicker' );
		datepicker.value = '2024-03-01 to 2024-03-15';

		const opts = flatpickrInstance._opts;
		opts.onChange( [ new Date(), new Date() ], '2024-03-01 to 2024-03-15', flatpickrInstance );

		const filterBtn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
		expect( filterBtn.textContent ).toBe( flatpickrInstance.altInput.value );
	} );

	test( 'onUpdateDatepicker: does NOT update filterBtn when dateStr is empty in onChange', () => {
		bootModule();
		const filterBtn = document.getElementById( 'hcaptcha-datepicker-popover-button' );

		const opts = flatpickrInstance._opts;
		opts.onChange( [], '', flatpickrInstance );

		expect( filterBtn.textContent ).not.toBe( flatpickrInstance.altInput.value );
	} );

	// ── initFlatPicker ────────────────────────────────────────────────────────

	test( 'initFlatPicker: calls flatpickr with correct options', () => {
		bootModule();
		expect( flatpickrMock ).toHaveBeenCalledTimes( 1 );
		const opts = flatpickrMock.mock.calls[ 0 ][ 1 ];
		expect( opts.mode ).toBe( 'range' );
		expect( opts.inline ).toBe( true );
		expect( opts.dateFormat ).toBe( 'Y-m-d' );
		expect( opts.locale.rangeSeparator ).toBe( defaultListPageBaseObject.delimiter );
	} );

	test( 'localizes weekdays and months without changing the report date format', () => {
		bootModule( {}, { locale: 'ru' } );
		expect( flatpickrMock ).toHaveBeenCalledTimes( 1 );
		const opts = flatpickrMock.mock.calls[ 0 ][ 1 ];
		expect( opts.locale.weekdays.shorthand ).toHaveLength( 7 );
		expect( opts.locale.weekdays.longhand[ 0 ] ).toBe( 'воскресенье' );
		expect( opts.locale.months.shorthand ).toHaveLength( 12 );
		expect( opts.locale.months.longhand[ 0 ] ).toBe( 'январь' );
		expect( opts.dateFormat ).toBe( 'Y-m-d' );
		expect( opts.locale.rangeSeparator ).toBe( defaultListPageBaseObject.delimiter );
	} );

	test( 'falls back to the Flatpickr defaults for malformed locales', () => {
		bootModule( {}, { locale: 'invalid_locale' } );
		expect( flatpickrInstance._opts.locale ).toEqual( { rangeSeparator: defaultListPageBaseObject.delimiter } );
	} );

	test( 'keeps a past custom day when Flatpickr collapses identical endpoints', () => {
		jest.resetModules();
		document.body.innerHTML = getDom( { customChecked: true } );
		const picker = document.getElementById( 'hcaptcha-datepicker' );
		picker.value = '2024-01-02 to 2024-01-02';
		global.flatpickr = require( '../../../assets/lib/flatpickr/flatpickr.min.js' );

		try {
			require( '../../../assets/js/settings-list-page-base.js' );
			window.hCaptchaSettingsListPagePage();
			expect( picker.value ).toBe( '2024-01-02' );
			expect( picker.dataset.appliedDate ).toBe( '2024-01-02' );
		} finally {
			picker._flatpickr?.destroy();
			global.flatpickr = flatpickrMock;
		}
	} );

	test( 'initFlatPicker: calls onUpdateDatepicker with isCustomDates=true when custom radio is checked', () => {
		jest.resetModules();
		document.body.innerHTML = getDom( { customChecked: true } );
		global.HCaptchaListPageBaseObject = { ...defaultListPageBaseObject };
		flatpickrMock.mockClear();
		flatpickrInstance.setDate.mockClear();
		flatpickrInstance.clear.mockClear();

		const datepicker = document.getElementById( 'hcaptcha-datepicker' );
		datepicker.value = '2024-05-01 to 2024-05-31';

		require( '../../../assets/js/settings-list-page-base.js' );
		window.hCaptchaSettingsListPagePage();

		expect( flatpickrInstance.setDate ).toHaveBeenCalledWith( [ '2024-05-01', '2024-05-31' ] );
	} );

	// ── selectDatepickerChoice ────────────────────────────────────────────────

	test( 'selectDatepickerChoice: removes selected class from all labels and adds to parent of chosen input', () => {
		bootModule();
		const labels = document.querySelectorAll( '.hcaptcha-filter label' );

		labels.forEach( ( l ) => l.classList.add( 'hcaptcha-is-selected' ) );

		const radio = document.querySelectorAll( 'input[type="radio"]' )[ 1 ];
		radio.checked = true;
		radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		let selectedCount = 0;
		labels.forEach( ( l ) => {
			if ( l.classList.contains( 'hcaptcha-is-selected' ) ) {
				selectedCount++;
			}
		} );

		expect( selectedCount ).toBe( 1 );
		expect( radio.parentElement.classList.contains( 'hcaptcha-is-selected' ) ).toBe( true );
	} );
} );
