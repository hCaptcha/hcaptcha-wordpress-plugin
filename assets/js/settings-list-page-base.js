/* global HCaptchaListPageBaseObject, flatpickr */

// WordPress uses one screen ID for both reports in tabbed settings.
if ( window.HCaptchaListPageBaseObject?.columnPage ) {
	window.jQuery.ajaxPrefilter( ( options, original ) => {
		if ( original.data?.action !== 'hidden-columns' || original.data.page !== window.pagenow ) {
			return;
		}

		const data = new URLSearchParams( options.data );
		data.set( 'page', HCaptchaListPageBaseObject.columnPage );
		options.data = data.toString();
	} );
}

// A reload keeps the current history entry. Other tabs and reports must not consume its notice.
window.hCaptchaBulkNotice = {
	save( action, message ) {
		try {
			const notice = { action, message, expires: Date.now() + 60000 };
			window.history.replaceState( { ...window.history.state, hCaptchaBulkNotice: notice }, '' );
		} catch {
			// A browser restriction must not prevent the report from reloading.
		}
	},

	take( action ) {
		const { hCaptchaBulkNotice: notice, ...state } = window.history.state || {};
		if ( notice?.action !== action ) {
			return '';
		}

		try {
			window.history.replaceState( state, '' );
		} catch {
			return '';
		}

		if ( ! ( notice.expires > Date.now() ) || typeof notice.message !== 'string' ) {
			return '';
		}

		// The settings notice renderer accepts HTML, while history contains plain text.
		const text = document.createElement( 'span' );
		text.textContent = notice.message;
		return text.innerHTML;
	},
};

// Preserve the site's local time and offset on charts spanning a clock change.
window.hCaptchaChartLabels = function( data ) {
	const dates = Object.keys( data );
	if ( ! dates[ 0 ]?.includes( 'T' ) ) {
		return {};
	}

	const labels = new Map( dates.map( ( date ) => [ Date.parse( date ), date.replace( 'T', ' ' ) ] ) );

	return {
		ticks: {
			source: 'data',
			callback: ( value ) => labels.get( value )?.slice( 11 ),
		},
		plugins: {
			tooltip: {
				callbacks: {
					title: ( items ) => labels.get( items[ 0 ].parsed.x ),
				},
			},
		},
	};
};

const settingsListPagePage = ( function() {
	/**
	 * @param flatpickr.l10ns
	 */

	/**
	 * @type {HTMLInputElement}
	 */
	const datepicker = document.getElementById( 'hcaptcha-datepicker' );

	if ( ! datepicker ) {
		return;
	}

	const classNames = {
		hide: 'hcaptcha-hide',
		selected: 'hcaptcha-is-selected',
	};
	const delimiter = HCaptchaListPageBaseObject.delimiter;
	const locale = HCaptchaListPageBaseObject.locale;
	let flatPickerObj;

	const wrapper = document.getElementById( 'hcaptcha-options' );
	const filterForm = document.querySelector( '.hcaptcha-filter' );
	const filterBtn = document.getElementById( 'hcaptcha-datepicker-popover-button' );
	const popover = filterBtn.nextElementSibling;
	const appliedChoice = filterForm.querySelector( 'input[type="radio"]:checked' );
	let appliedLabel;

	function bindEvents() {
		document.addEventListener( 'click', onClickOutside );
		filterForm.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && popover.style.display === 'block' ) {
				event.stopPropagation();
				onResetDatepicker( event );
			}
		} );
		wrapper.querySelector( '#hcaptcha-datepicker-popover-button' ).addEventListener( 'click', onToggle );
		wrapper.querySelectorAll( '[type="radio"]' ).forEach( function( input ) {
			input.addEventListener( 'change', onUpdateDatepicker );
		} );
		wrapper.querySelector( '[type="reset"]' ).addEventListener( 'click', onResetDatepicker );
		wrapper.addEventListener( 'submit', onSubmitDatepicker );
		wrapper.querySelector( '#current-page-selector' )?.addEventListener( 'keydown', onPageNumberEnter );
	}

	function onSubmitDatepicker( event ) {
		event.preventDefault();

		// Exclude radio inputs from the form submission.
		this.querySelectorAll( 'input[type="radio"]' ).forEach( function( input ) {
			input.name = '';
		} );

		hidePopover();

		const currentUrl = new URL( window.location.href );

		/**
		 * @type {URLSearchParams}
		 */
		const searchParams = currentUrl.searchParams;

		// Start at the first page of the new date range.
		searchParams.delete( 'paged' );
		searchParams.delete( 'date' );

		if ( datepicker.value ) {
			searchParams.append( 'date', datepicker.value );
		}
		window.location.href = currentUrl.toString();
	}

	function hidePopover() {
		filterBtn.setAttribute( 'aria-expanded', 'false' );
		popover.style.display = 'none';
	}

	function onToggle( event ) {
		event.preventDefault();
		event.stopPropagation();

		if ( popover.style.display === 'block' ) {
			discardDateChanges();
			return;
		}

		popover.style.display = 'block';
		filterBtn.setAttribute( 'aria-expanded', 'true' );
	}

	function onPageNumberEnter( event ) {
		if ( event.key !== 'Enter' ) {
			return;
		}

		event.preventDefault();

		const currentUrl = new URL( window.location.href );
		let paged = parseInt( currentUrl.searchParams.get( 'paged' ) );
		const newPaged = parseInt( event.target.value );

		if ( isNaN( paged ) || paged < 1 ) {
			paged = 1;
		}

		if ( isNaN( newPaged ) || newPaged < 1 ) {
			return;
		}

		currentUrl.searchParams.delete( 'paged' );

		if ( newPaged !== paged ) {
			currentUrl.searchParams.set( 'paged', newPaged.toString() );
			window.location.href = currentUrl.href;
		}
	}

	function onClickOutside( event ) {
		if ( popover.style.display === 'block' && ! popover.contains( event.target ) ) {
			discardDateChanges();
		}
	}

	function selectDatepickerChoice( element ) {
		filterForm.querySelectorAll( 'label' ).forEach( function( label ) {
			label.classList.remove( classNames.selected );
		} );

		element.classList.add( classNames.selected );
	}

	function onResetDatepicker( event ) {
		event.preventDefault();
		discardDateChanges();
		filterBtn.focus();
	}

	function discardDateChanges() {
		hidePopover();
		appliedChoice.checked = true;
		selectDatepickerChoice( appliedChoice.parentElement );
		flatPickerObj.setDate( datepicker.dataset.appliedDate );
		filterBtn.textContent = appliedLabel;
	}

	// eslint-disable-next-line no-unused-vars
	function onUpdateDatepicker( event = {}, isCustomDates = false ) {
		/**
		 * @type {HTMLInputElement}
		 */
		const selected = filterForm.querySelector( 'input:checked' );
		const parent = selected.parentElement;

		/**
		 * @type {HTMLInputElement}
		 */
		const target = isCustomDates ? datepicker : selected;
		const dates = target.value.split( delimiter );

		/**
		 * @type {HTMLInputElement} target
		 */
		const nextElementSibling = target.nextElementSibling;

		filterBtn.textContent = isCustomDates ? nextElementSibling.value : parent.textContent;

		selectDatepickerChoice( parent );

		// Flatpickr collapses a range with identical endpoints to one date.
		if ( dates.length === 2 || ( isCustomDates && dates.length === 1 && dates[ 0 ] ) ) {
			// Sets the current selected date(s).
			flatPickerObj.setDate( dates );

			return;
		}

		flatPickerObj.clear(); // Reset the datepicker.
	}

	// Flatpickr core only includes English. Use the profile language for other calendars.
	function getCalendarLocale() {
		if ( flatpickr.l10ns[ locale ] ) {
			return flatpickr.l10ns[ locale ];
		}

		// Flatpickr indexes weekdays from Sunday. January 1, 2023 was a Sunday.
		const names = ( unit, width ) => {
			const format = new Intl.DateTimeFormat( locale, { [ unit ]: width, calendar: 'gregory' } );
			const weekdays = unit === 'weekday';

			return Array.from( { length: weekdays ? 7 : 12 }, ( _, index ) =>
				format.format( weekdays ? new Date( 2023, 0, index + 1 ) : new Date( 2023, index, 1 ) ),
			);
		};

		try {
			return {
				weekdays: { shorthand: names( 'weekday', 'short' ), longhand: names( 'weekday', 'long' ) },
				months: { shorthand: names( 'month', 'short' ), longhand: names( 'month', 'long' ) },
			};
		} catch {
			return {};
		}
	}

	function initFlatPicker() {
		/**
		 * @type {HTMLInputElement} target
		 */
		const customInput = filterForm.querySelector( 'input[value="custom"]' );

		flatPickerObj = flatpickr( datepicker, {
			mode: 'range',
			inline: true,
			allowInput: false,
			enableTime: false,
			clickOpens: false,
			altInput: true,
			altFormat: 'M j, Y',
			dateFormat: 'Y-m-d',
			locale: {
				...getCalendarLocale(),
				rangeSeparator: delimiter,
			},
			onChange( selectedDates, dateStr, instance ) {
				// Immediately after a user interacts with the datepicker, ensure that the "Custom" option is chosen.
				customInput.checked = true;
				selectDatepickerChoice( customInput.parentElement );

				if ( dateStr ) {
					// Update filter button label when date range specified.
					filterBtn.textContent = instance.altInput.value;
				}
			},
		} );

		// Determine if a custom date range was provided or selected.
		onUpdateDatepicker( {}, customInput.checked );
		// The displayed table keeps this period until Apply navigates to a new report.
		datepicker.dataset.appliedDate = datepicker.value;
		appliedLabel = filterBtn.textContent;
	}

	/**
	 * Public properties and functions.
	 */
	const app = {};

	bindEvents();
	initFlatPicker();

	return app;
} );

window.hCaptchaSettingsListPagePage = settingsListPagePage;

document.addEventListener( 'DOMContentLoaded', settingsListPagePage );
