/**
 * Migration Wizard JavaScript.
 *
 * @package
 */

/**
 * @typedef  {Object}   HCaptchaMigrationWizardI18n
 * @property {string} providerRecaptcha  - Display name for reCAPTCHA provider.
 * @property {string} providerTurnstile  - Display name for Turnstile provider.
 * @property {string} providerMtCaptcha  - Display name for MTCaptcha provider.
 * @property {string} providerRsc        - Display name for Really Simple CAPTCHA provider.
 * @property {string} providerProcaptcha - Display name for ProCaptcha provider.
 * @property {string} confidenceHigh     - Display name for high confidence level.
 * @property {string} confidenceMedium   - Display name for medium confidence level.
 * @property {string} confidenceLow      - Display name for low confidence level.
 * @property {string} alreadyEnabled     - Message for already enabled surfaces.
 * @property {string} enabledFailed      - Message for failed surfaces.
 * @property {string} scanError          - Generic scan error message.
 * @property {string} applyError         - Generic apply error message.
 * @property {string} noSurfacesSelected - Message when no surfaces are selected.
 * @property {string} okBtnText          - Text for the OK button.
 */

/**
 * @typedef  {Object} HCaptchaMigrationWizardObject
 * @property {HCaptchaMigrationWizardI18n} i18n        - Internationalization strings.
 * @property {string}                      ajaxUrl     - WordPress AJAX URL.
 * @property {string}                      scanAction  - AJAX action name for scan.
 * @property {string}                      scanNonce   - Nonce for scan action.
 * @property {string}                      applyAction - AJAX action name for applying.
 * @property {string}                      applyNonce  - Nonce for apply action.
 */

/**
 * @typedef  {Object}  ScanResult
 * @property {string}  surface               - Surface identifier.
 * @property {string}  surface_label         - Display label for the surface.
 * @property {string}  provider              - Provider identifier (e.g., 'recaptcha', 'turnstile', 'mtcaptcha').
 * @property {string}  source_name           - Name of the source plugin/theme.
 * @property {string}  confidence            - Confidence level ('high', 'medium', 'low').
 * @property {boolean} is_migratable         - Whether the surface can be migrated.
 * @property {string}  hcaptcha_option_key   - Option key for hCaptcha setting.
 * @property {string}  hcaptcha_option_value - Option value for hCaptcha setting.
 * @property {string}  [notes]               - Additional notes about the surface.
 */

/**
 * @typedef  {Object}       ScanData
 * @property {ScanResult[]} results         - Array of scan results.
 * @property {string[]}     already_enabled - Array of surface identifiers already enabled.
 * @property {number}       migratable      - Count of migratable surfaces.
 * @property {boolean}      [has_keys]      - Current connection status for a fresh scan.
 */

/**
 * @typedef  {Object}   SavedState
 * @property {ScanData} scan_data - Saved scan data from previous session.
 */

/* global HCaptchaMigrationWizardObject, kaggDialog */

( function() {
	'use strict';

	const wizard = document.getElementById( 'hcaptcha-migration-wizard' );

	if ( new URLSearchParams( window.location.search ).get( 'hcap_review_migration' ) === '1' ) {
		try {
			sessionStorage.removeItem( 'hcapOnbAutoSetup' );
		} catch {
			// Storage may be disabled.
		}
	}

	if ( ! wizard ) {
		return;
	}

	const config = HCaptchaMigrationWizardObject;
	const i18n = config.i18n;
	let scanData = null;

	/**
	 * Show a specific wizard step and hide all others.
	 *
	 * @param {string} stepName Step name.
	 */
	const showStep = ( stepName ) => {
		const steps = wizard.querySelectorAll( '.wizard-step' );

		steps.forEach( ( step ) => {
			/** @type {HTMLElement} */
			const element = step;

			element.style.display = element.dataset.step === stepName ? '' : 'none';
		} );
	};

	/**
	 * Get provider display name.
	 *
	 * @param {string} provider Provider identifier.
	 * @return {string} Display name.
	 */
	const getProviderName = ( provider ) => {
		if ( provider === 'recaptcha' ) {
			return i18n.providerRecaptcha;
		}

		if ( provider === 'turnstile' ) {
			return i18n.providerTurnstile;
		}

		if ( provider === 'mtcaptcha' ) {
			return i18n.providerMtCaptcha;
		}

		if ( provider === 'really_simple_captcha' ) {
			return i18n.providerRsc;
		}
		if ( provider === 'procaptcha' ) {
			return i18n.providerProcaptcha;
		}

		return provider;
	};

	/**
	 * Get confidence display name.
	 *
	 * @param {string} confidence Confidence level.
	 * @return {string} Display name.
	 */
	const getConfidenceName = ( confidence ) => {
		const map = {
			high: i18n.confidenceHigh,
			medium: i18n.confidenceMedium,
			low: i18n.confidenceLow,
		};

		return map[ confidence ] || confidence;
	};

	/**
	 * Get confidence CSS class.
	 *
	 * @param {string} confidence Confidence level.
	 * @return {string} CSS class.
	 */
	const getConfidenceClass = ( confidence ) => {
		return 'confidence-' + confidence;
	};

	const showIncompleteWarning = ( container, incomplete ) => {
		container.querySelector( '.hcaptcha-scan-incomplete' )?.remove();

		if ( ! incomplete?.length ) {
			return;
		}

		const warning = document.createElement( 'p' );
		warning.className = 'notice notice-warning inline hcaptcha-scan-incomplete';
		warning.textContent = i18n.scanIncomplete + ' ' + incomplete.join( ', ' );
		container.append( warning );
	};

	/**
	 * Group detections that enable the same surface, keeping all provider names.
	 *
	 * @param {ScanResult[]} results Scan results.
	 * @return {ScanResult[]} One row per migratable surface.
	 */
	const groupSurfaces = ( results ) => {
		const groups = new Map();

		results.forEach( ( result ) => {
			if ( ! result.is_migratable ) {
				return;
			}

			const group = groups.get( result.surface ) || [];
			group.push( result );
			groups.set( result.surface, group );
		} );

		return Array.from( groups.values(), ( group ) => {
			const first = group.find( ( item ) => item.confidence !== 'low' ) || group[ 0 ];
			const unique = ( values ) => [ ...new Set( values.filter( Boolean ) ) ].join( ', ' );

			return {
				...first,
				provider: unique( group.map( ( item ) => getProviderName( item.provider ) ) ),
				source_name: unique( group.map( ( item ) => item.source_name ) ),
				notes: unique( group.map( ( item ) => item.notes ) ),
			};
		} );
	};

	/**
	 * Reflect the current selection, excluding integrations already enabled.
	 */
	const syncSelectAll = () => {
		if ( ! selectAll ) {
			return;
		}

		const enabled = wizard.querySelectorAll( '.wizard-surface-cb:not(:disabled)' ).length;
		const checked = wizard.querySelectorAll( '.wizard-surface-cb:checked:not(:disabled)' ).length;
		selectAll.disabled = ! enabled;
		selectAll.checked = enabled > 0 && checked === enabled;
		selectAll.indeterminate = checked > 0 && checked < enabled;
	};

	/**
	 * Build results UI from scan data.
	 *
	 * @param {ScanData} data Scan data from server.
	 */
	const buildResultsUI = ( data ) => {
		const noResults = document.getElementById( 'wizard-no-results' );
		const hasResults = document.getElementById( 'wizard-has-results' );
		const supportedSection = document.getElementById( 'wizard-supported-section' );
		const unsupportedSection = document.getElementById( 'wizard-unsupported-section' );
		const supportedBody = supportedSection.querySelector( 'tbody' );
		const unsupportedBody = unsupportedSection.querySelector( 'tbody' );

		// Hidden rows from the previous scan can still be selected for migration.
		supportedBody.replaceChildren();
		unsupportedBody.replaceChildren();

		const results = data.results || [];
		const alreadyEnabled = data.already_enabled || [];

		if ( results.length === 0 ) {
			syncSelectAll();
			noResults.style.display = '';
			hasResults.style.display = 'none';
			showIncompleteWarning( noResults, data.incomplete );

			const applySection = document.getElementById( 'wizard-apply-section' );

			applySection.style.display = '';

			if ( applyBtn ) {
				applyBtn.disabled = true;
			}

			return;
		}

		noResults.style.display = 'none';
		hasResults.style.display = '';

		const keysWarning = document.getElementById( 'wizard-keys-warning' );
		const applySection = document.getElementById( 'wizard-apply-section' );
		const summaryMessage = document.getElementById( 'wizard-summary-message' );

		// Summary message.
		const supported = groupSurfaces( results );
		const unsupported = results.filter( ( r ) => ! r.is_migratable );
		const total = supported.length + unsupported.length;
		const totalMsg = wp.i18n.sprintf(
			/* translators: %d: number of detected surfaces. */
			wp.i18n._n( 'We found existing CAPTCHA protection on %d surface.', 'We found existing CAPTCHA protection on %d surfaces.', total, 'hcaptcha-for-forms-and-more' ),
			total,
		);
		const available = supported.filter( ( result ) => ! alreadyEnabled.includes( result.surface ) ).length;
		const migratableMsg = wp.i18n.sprintf(
			/* translators: %d: number of migratable surfaces. */
			wp.i18n._n( '%d surface can be migrated to hCaptcha.', '%d surfaces can be migrated to hCaptcha.', available, 'hcaptcha-for-forms-and-more' ),
			available,
		);

		summaryMessage.innerHTML =
			'<p><strong>' + escapeHtml( totalMsg ) + '</strong></p>' +
			'<p>' + escapeHtml( migratableMsg ) + '</p>';

		showIncompleteWarning( summaryMessage, data.incomplete );

		// Supported results.
		if ( supported.length > 0 ) {
			supportedSection.style.display = '';

			supported.forEach( ( result, index ) => {
				const isAlready = alreadyEnabled.indexOf( result.surface ) !== -1;
				const isLowConfidence = result.confidence === 'low';
				const isChecked = ! isAlready && ! isLowConfidence;
				const notes = [];

				if ( result.notes ) {
					notes.push( escapeHtml( result.notes ) );
				}

				if ( isAlready ) {
					notes.push( '<strong>' + escapeHtml( i18n.alreadyEnabled ) + '</strong>' );
				}

				const tr = document.createElement( 'tr' );
				tr.innerHTML =
					'<td class="check-column">' +
					'<input type="checkbox" class="wizard-surface-cb" ' +
					'id="wizard-surface-' + index + '" ' +
					'aria-labelledby="wizard-label-' + index + ' wizard-provider-' + index + '" ' +
					'data-index="' + index + '" ' +
					'data-surface="' + escapeHtml( result.surface ) + '" ' +
					'data-option-key="' + escapeHtml( result.hcaptcha_option_key ) + '" ' +
					'data-option-value="' + escapeHtml( result.hcaptcha_option_value ) + '" ' +
					( isChecked ? 'checked' : '' ) +
					( isAlready ? ' disabled' : '' ) +
					'></td>' +
					'<td><label id="wizard-label-' + index + '" for="wizard-surface-' + index + '">' + escapeHtml( result.surface_label ) + '</label></td>' +
					'<td id="wizard-provider-' + index + '">' + escapeHtml( result.provider ) + '</td>' +
					'<td>' + escapeHtml( result.source_name ) + '</td>' +
					'<td><span class="confidence-badge ' + escapeHtml( getConfidenceClass( result.confidence ) ) + '">' +
					escapeHtml( getConfidenceName( result.confidence ) ) + '</span></td>' +
					'<td>' + notes.join( '<br>' ) + '</td>';

				supportedBody.appendChild( tr );
			} );
		} else {
			supportedSection.style.display = 'none';
		}

		// Unsupported results.
		if ( unsupported.length > 0 ) {
			unsupportedSection.style.display = '';

			unsupported.forEach( ( result ) => {
				const tr = document.createElement( 'tr' );
				tr.innerHTML =
					'<td>' + escapeHtml( result.surface_label ) + '</td>' +
					'<td>' + escapeHtml( getProviderName( result.provider ) ) + '</td>' +
					'<td>' + escapeHtml( result.source_name ) + '</td>' +
					'<td>' + escapeHtml( result.notes ) + '</td>';

				unsupportedBody.appendChild( tr );
			} );
		} else {
			unsupportedSection.style.display = 'none';
		}

		// Keys check.
		const hasKeys = data.has_keys ?? ( wizard.dataset.hasKeys === '1' );
		const hasEnabledCb = wizard.querySelectorAll( '.wizard-surface-cb:not(:disabled)' ).length > 0;

		keysWarning.style.display = hasKeys ? 'none' : '';
		applySection.style.display = '';

		// Disable select-all and apply button when no enabled checkboxes exist.
		syncSelectAll();

		if ( applyBtn ) {
			applyBtn.disabled = ! hasEnabledCb;
		}
	};

	/**
	 * Build completion summary.
	 *
	 * @param {Object} data Apply response data.
	 */
	const buildCompleteSummary = ( data ) => {
		const summary = document.getElementById( 'wizard-complete-summary' );
		let html = '';

		if ( data.enabled && data.enabled.length > 0 ) {
			html += '<div class="notice notice-success inline"><p>' +
				escapeHtml( data.message ) + '</p></div>';
		}

		if ( data.failed && data.failed.length > 0 ) {
			html += '<div class="notice notice-error inline"><p>' +
				escapeHtml( i18n.enabledFailed + ': ' + data.failed.join( ', ' ) ) + '</p></div>';
		}

		summary.innerHTML = html;
	};

	/**
	 * Perform AJAX scan.
	 */
	const doScan = () => {
		showStep( 'scanning' );

		const formData = new FormData();
		formData.append( 'action', config.scanAction );
		formData.append( 'nonce', config.scanNonce );

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData,
		} )
			.then( ( response ) => response.json() )
			.then( ( response ) => {
				if ( response.success ) {
					scanData = response.data;
					buildResultsUI( scanData );
					showStep( 'results' );
				} else {
					showStep( 'welcome' );
					kaggDialog.confirm( {
						title: response.data?.message || i18n.scanError,
						content: '',
						type: 'info',
						buttons: {
							ok: {
								text: i18n.okBtnText,
							},
						},
					} );
				}
			} )
			.catch( () => {
				showStep( 'welcome' );
				kaggDialog.confirm( {
					title: i18n.scanError,
					content: '',
					type: 'info',
					buttons: {
						ok: {
							text: i18n.okBtnText,
						},
					},
				} );
			} );
	};

	/**
	 * Perform AJAX apply.
	 */
	const doApply = () => {
		const checkboxes = wizard.querySelectorAll( '.wizard-surface-cb:checked:not(:disabled)' );

		if ( checkboxes.length === 0 ) {
			kaggDialog.confirm( {
				title: i18n.noSurfacesSelected,
				content: '',
				type: 'info',
				buttons: {
					ok: {
						text: i18n.okBtnText,
					},
				},
			} );

			return;
		}

		const surfaces = [];

		checkboxes.forEach( ( cb ) => {
			/** @type {HTMLInputElement} */
			const checkbox = cb;
			surfaces.push( {
				surface: checkbox.dataset.surface,
				hcaptcha_option_key: checkbox.dataset.optionKey,
				hcaptcha_option_value: checkbox.dataset.optionValue,
			} );
		} );

		showStep( 'applying' );

		const formData = new FormData();
		formData.append( 'action', config.applyAction );
		formData.append( 'nonce', config.applyNonce );
		formData.append( 'surfaces', JSON.stringify( surfaces ) );

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData,
		} )
			.then( ( response ) => response.json() )
			.then( ( response ) => {
				const failed = response.data?.failed;
				const noneApplied = failed?.length && ! response.data?.enabled?.length;
				if ( response.success && ! noneApplied ) {
					buildCompleteSummary( response.data );
					showStep( 'complete' );
				} else {
					showStep( 'results' );
					kaggDialog.confirm( {
						title: noneApplied ? i18n.applyError : response.data?.message || i18n.applyError,
						content: '',
						type: 'info',
						buttons: {
							ok: {
								text: i18n.okBtnText,
							},
						},
					} );
				}
			} )
			.catch( () => {
				showStep( 'results' );
				kaggDialog.confirm( {
					title: i18n.applyError,
					content: '',
					type: 'info',
					buttons: {
						ok: {
							text: i18n.okBtnText,
						},
					},
				} );
			} );
	};

	/**
	 * Escape a value for HTML text or a quoted attribute.
	 *
	 * Scan and apply responses carry plain text only.
	 *
	 * @param {string|number|null|undefined} value Input value.
	 * @return {string} Escaped string.
	 */
	const escapeHtml = ( value ) => {
		return String( value ?? '' )
			.replace( /&/g, '&amp;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' );
	};

	// Event listeners.
	const scanBtn = document.getElementById( 'wizard-scan-btn' );

	if ( scanBtn ) {
		scanBtn.addEventListener( 'click', doScan );
	}

	const applyBtn = document.getElementById( 'wizard-apply-btn' );

	if ( applyBtn ) {
		applyBtn.addEventListener( 'click', doApply );
	}

	const rescanBtn = document.getElementById( 'wizard-rescan-btn' );

	if ( rescanBtn ) {
		rescanBtn.addEventListener( 'click', doScan );
	}

	// Select all checkboxes.
	/** @type {HTMLInputElement|null} */
	const selectAll = document.getElementById( 'wizard-select-all' );

	if ( selectAll ) {
		let invert = false;

		selectAll.addEventListener( 'click', ( event ) => {
			invert = event.shiftKey;
		} );

		selectAll.addEventListener( 'change', () => {
			// WordPress common.js already inverted the rows on Shift-click.
			if ( invert ) {
				invert = false;
				syncSelectAll();

				return;
			}

			const checkboxes = wizard.querySelectorAll( '.wizard-surface-cb:not(:disabled)' );

			checkboxes.forEach( ( cb ) => {
				cb.checked = selectAll.checked;
			} );
			syncSelectAll();
		} );

		wizard.addEventListener( 'change', ( event ) => {
			if ( event.target.matches( '.wizard-surface-cb' ) ) {
				syncSelectAll();
			}
		} );
	}

	// Restore the saved state if available.
	const savedState = wizard.dataset.savedState;

	if ( savedState ) {
		try {
			/** @type {SavedState} */
			const state = JSON.parse( savedState );

			if ( state.scan_data ) {
				scanData = state.scan_data;
				buildResultsUI( scanData );
				showStep( 'results' );
			}
		} catch {
			showStep( 'welcome' );
		}
	} else {
		showStep( 'welcome' );
	}
}() );
