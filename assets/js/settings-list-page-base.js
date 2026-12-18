/* global HCaptchaListPageBaseObject, flatpickr */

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

		// Remove the popover from the view.
		// When the dropdown is closed, aria-expended="false".
		hideElement( filterBtn.nextElementSibling );

		const currentUrl = new URL( window.location.href );

		/**
		 * @type {URLSearchParams}
		 */
		const searchParams = currentUrl.searchParams;

		// Set date URL arg.
		searchParams.delete( 'date' );

		if ( datepicker.value ) {
			searchParams.append( 'date', datepicker.value );
		}
		window.location.href = currentUrl.toString();
	}

	function hideElement( el ) {
		el.setAttribute( 'aria-expanded', 'false' );
		el.style.display = 'none';
	}

	function onToggle( event ) {
		event.preventDefault();
		event.stopPropagation();

		if ( popover.style.display === 'block' ) {
			discardDateChanges();
			return;
		}

		popover.style.display = 'block';
		popover.setAttribute( 'aria-expanded', 'true' );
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
	}

	function discardDateChanges() {
		hideElement( popover );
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
				// Localized per-instance, if applicable.
				...flatpickr.l10ns[ locale ] || {},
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
