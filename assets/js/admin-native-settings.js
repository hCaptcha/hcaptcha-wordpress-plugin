/* global HCaptchaNativeSettingsObject */

document.addEventListener( 'DOMContentLoaded', () => {
	const { integrations, noticeLabel, noticeDescription } = HCaptchaNativeSettingsObject;

	const makeNotice = () => {
		const notice = document.createElement( 'div' );
		const title = document.createElement( 'strong' );
		const description = document.createElement( 'p' );

		notice.className = 'notice notice-info inline hcaptcha-native-settings-notice';
		title.textContent = noticeLabel;
		description.innerHTML = noticeDescription;
		notice.append( title, description );

		return notice;
	};

	const showNotice = ( anchor ) => {
		if ( ! anchor || document.querySelector( '.hcaptcha-native-settings-notice' ) ) {
			return;
		}

		anchor.after( makeNotice() );
	};

	const hideNotice = () => {
		document.querySelector( '.hcaptcha-native-settings-notice' )?.remove();
	};

	const lockTextFields = ( selectors, locked, requireValue = false ) => {
		selectors.forEach( ( selector ) => {
			document.querySelectorAll( selector ).forEach( ( field ) => {
				// Some providers reject empty keys even when hCaptcha manages the integration.
				field.readOnly = locked && ( ! requireValue || !! field.value.trim() );
				field.style.opacity = field.readOnly ? '0.5' : '';
			} );
		} );
	};

	for ( const [ enabled, prefix ] of [
		[ integrations.customerReviews, 'cr_captcha_' ],
		[ integrations.customerReviewsQna, 'ivole_qna_captcha_' ],
	] ) {
		const provider = enabled && document.getElementById( prefix + 'type' );

		if ( provider ) {
			const update = () => {
				const locked = provider.value === 'hcaptcha';

				lockTextFields( [ '#' + prefix + 'site_key', '#' + prefix + 'secret_key' ], locked, true );

				if ( locked ) {
					showNotice( provider );
				} else {
					hideNotice();
				}
			};

			provider.addEventListener( 'change', update );
			update();
		}
	}

	if ( integrations.jobOpenings ) {
		const providers = document.querySelectorAll( 'input[name="awsm_jobs_enable_captcha"]' );

		if ( providers.length ) {
			const update = () => {
				const selected = document.querySelector( 'input[name="awsm_jobs_enable_captcha"]:checked' );
				const locked = selected?.value === 'hcaptcha';

				lockTextFields( [
					'[name="awsm_jobs_hcaptcha_site_key"]',
					'[name="awsm_jobs_hcaptcha_secret_key"]',
				], locked, true );
				lockTextFields( [ '[name="awsm_jobs_hcaptcha_fail_message"]' ], locked );

				if ( locked ) {
					showNotice( selected.closest( '.awsm-captcha-wrapper' ) );
				} else {
					hideNotice();
				}
			};

			providers.forEach( ( provider ) => provider.addEventListener( 'change', update ) );
			update();
		}
	}

	if ( integrations.passwordProtected ) {
		const settings = document.querySelector( '.allCaptchaTabsTable' );

		if ( settings ) {
			const provider = settings.querySelector( '.captcha-setting-field input[type="radio"][value="hcaptcha"]' );
			if ( provider ) {
				const update = () => {
					const locked = provider.checked;

					lockTextFields( [ '#pp_hcaptcha_site_key', '#pp_hcaptcha_secret_key' ], locked );

					if ( locked ) {
						settings.querySelectorAll( '#pp_hcaptcha_site_key, #pp_hcaptcha_secret_key' ).forEach( ( field ) => {
							field.required = false;
						} );
						showNotice( settings.querySelector( '.enableCaptchaHeading' ) );
					} else {
						hideNotice();
					}
				};

				settings.addEventListener( 'change', update );
				update();
			}
		}
	}

	if ( integrations.passster ) {
		const settings = document.getElementById( 'passster-settings' );

		if ( settings ) {
			const update = () => {
				const provider = settings.querySelector( '.components-radio-control input[type="radio"][value="hcaptcha"]' );

				if ( ! provider ) {
					return;
				}

				const locked = provider.checked;
				settings.querySelectorAll( '.passster-captcha-fields input' ).forEach( ( field ) => {
					field.disabled = locked;
				} );
				if ( locked ) {
					showNotice( provider.closest( '.components-radio-control' ) );
				} else {
					hideNotice();
				}
			};

			settings.addEventListener( 'change', update );
			new MutationObserver( update ).observe( settings, { childList: true, subtree: true } );
			update();
		}
	}
} );
