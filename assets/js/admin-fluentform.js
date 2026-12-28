/* global jQuery, HCaptchaFluentFormObject */

/**
 * @param HCaptchaFluentFormObject.noticeLabel
 * @param HCaptchaFluentFormObject.noticeDescription
 */

const fluentForm = window.hCaptchaFluentForm || ( function( document, window, $ ) {
	/**
	 * Public functions and properties.
	 *
	 * @type {Object}
	 */
	const app = {
		// Init app.
		init() {
			$( app.ready );
		},

		ready() {
			if ( ! app.getLocationHref().includes( 'page=fluent_forms_settings' ) ) {
				return;
			}

			const container = document.querySelector( '#ff_global_settings_option_app, #fluentform_modern_mount' );

			if ( ! container ) {
				return;
			}

			const selector = '.ff_hcaptcha_wrap, [data-ff-section="hCaptcha"]';
			const updateHCaptchaWrap = () => {
				const $hCaptchaWrap = $( container ).find( selector );

				if ( $hCaptchaWrap.length === 0 ) {
					return;
				}

				const modern = $hCaptchaWrap.is( '[data-ff-section]' );
				const $label = $hCaptchaWrap.find( modern ? 'img + span' : '.ff_card_head h5' ).first();
				const $description = $hCaptchaWrap.find( modern ? 'p' : '.ff_card_head p' ).first();

				if ( ! $label.data( 'hcaptchaNotice' ) ) {
					$label.html( HCaptchaFluentFormObject.noticeLabel );
					$label.data( 'hcaptchaNotice', true );
				}

				$label.css( 'display', 'block' );

				if ( ! $description.data( 'hcaptchaNotice' ) ) {
					$description.html( HCaptchaFluentFormObject.noticeDescription );
					$description.data( 'hcaptchaNotice', true );
				}

				$description.css( 'display', 'block' );

				$hCaptchaWrap.find( 'input:enabled, button:enabled' ).prop( 'disabled', true );
			};

			const observeHCaptchaWrap = ( mutationList ) => {
				for ( const mutation of mutationList ) {
					// Vue can replace a provider row or re-enable its controls after loading.
					if ( mutation.target.closest?.( selector ) || [ ...mutation.addedNodes ].some( ( node ) =>
						node.matches?.( selector ) || node.querySelector?.( selector ),
					) ) {
						updateHCaptchaWrap();
						return;
					}
				}
			};

			const config = {
				childList: true,
				subtree: true,
				attributeFilter: [ 'disabled' ],
			};
			const observer = new MutationObserver( observeHCaptchaWrap );

			updateHCaptchaWrap();
			observer.observe( container, config );
		},

		getLocationHref() {
			return window.location.href;
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaFluentForm = fluentForm;

fluentForm.init();
