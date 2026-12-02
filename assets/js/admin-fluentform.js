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

			const updateHCaptchaWrap = () => {
				const $hCaptchaWrap = $( '.ff_hcaptcha_wrap' );

				if ( $hCaptchaWrap.length === 0 ) {
					return;
				}

				const $label = $hCaptchaWrap.find( '.ff_card_head h5' );
				const $description = $hCaptchaWrap.find( '.ff_card_head p' ).first();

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

				$hCaptchaWrap.find( 'input, button' ).prop( 'disabled', true );
			};

			const observeHCaptchaWrap = ( mutationList ) => {
				for ( const mutation of mutationList ) {
					if ( [ ...mutation.addedNodes ].some( ( node ) =>
						node.matches?.( '.ff_hcaptcha_wrap, .ff_hcaptcha_wrap input, .ff_hcaptcha_wrap button' ) ||
							node.querySelector?.( '.ff_hcaptcha_wrap, .ff_hcaptcha_wrap input, .ff_hcaptcha_wrap button' ),
					) ) {
						updateHCaptchaWrap();
						return;
					}
				}
			};

			const config = {
				childList: true,
				subtree: true,
			};
			const observer = new MutationObserver( observeHCaptchaWrap );

			updateHCaptchaWrap();
			observer.observe( document.querySelector( '#ff_global_settings_option_app' ), config );
		},

		getLocationHref() {
			return window.location.href;
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaFluentForm = fluentForm;

fluentForm.init();
