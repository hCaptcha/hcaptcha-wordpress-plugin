/* global jQuery */

/**
 * Easy Digital Downloads script file.
 */

const easyDigitalDownloads = window.hCaptchaEasyDigitalDownloads || ( function( document, window, $ ) {
	const app = {
		walletProofs: new Map(),

		init() {
			// Login uses its own delegated click handler inside the purchase form.
			wp.hooks.addFilter(
				'hcaptcha.ajaxSubmitButton',
				'hcaptcha/edd-login',
				( isAjax, button ) => isAjax || button.matches( '#edd_login_fields [name="edd_login_submit"]' ),
			);
			// Applying a discount or selecting a gateway does not submit the checkout or login form.
			wp.hooks.addFilter(
				'hcaptcha.submitButtonSelector',
				'hcaptcha/edd-checkout',
				( selector ) => `:is(${ selector }):not(#edd_purchase_form .edd-apply-discount, #edd_next_button)`,
			);
			$( document.body ).on( 'edd_checkout_error', app.checkoutErrorHandler );
			$( document.body ).on( 'edd_gateway_loaded', app.syncWallets );
			$( document ).on( 'ajaxComplete', app.paymentHandler );
			$.ajaxPrefilter( app.checkoutLoginPrefilter );
			$.ajaxPrefilter( app.stripeWalletPrefilter );
			document.addEventListener( 'hCaptchaSubmitted', app.syncWallets );
			document.addEventListener( 'click', app.bindClickedButton, true );
			document.addEventListener( 'keydown', app.purchaseKeyHandler, true );
			app.syncWallets();
		},

		/**
		 * Get the widget protecting a button of the checkout form.
		 *
		 * @param {HTMLInputElement|null} button Button.
		 *
		 * @return {HTMLElement|null} Widget.
		 */
		getButtonWidget( button ) {
			const widget = button?.form?.querySelector( '.h-captcha' ) ?? null;

			// The login fields have their own widget when the checkout is not protected.
			return widget?.closest( '#edd_login_fields' )?.contains( button ) === false ? null : widget;
		},

		/**
		 * Bind hCaptcha to the clicked button, as it binds to the first button of a form only.
		 *
		 * @param {MouseEvent} event Event.
		 */
		bindClickedButton( event ) {
			const button = event.target.closest?.( '#edd-purchase-button, #edd_login_fields [name="edd_login_submit"]' );
			const widget = app.getButtonWidget( button );
			const binding = widget && window.hCaptcha?.formBindings?.get( button.form );

			if ( binding && binding.submitButtonElement !== button ) {
				window.hCaptcha.bindSubmitButton( button.form, button, widget );
			}
		},

		/**
		 * Let the browser turn a key press into a click, which starts the challenge.
		 *
		 * Stripe and Square pay right on the key press.
		 *
		 * @param {KeyboardEvent} event Event.
		 */
		purchaseKeyHandler( event ) {
			const data = event.target.id === 'edd-purchase-button' ? app.getButtonWidget( event.target )?.dataset : null;

			if ( data?.size === 'invisible' || data?.force === 'true' ) {
				event.stopPropagation();
			}
		},

		checkoutErrorHandler() {
			app.resetCaptcha( ...app.getPaymentForms() );
		},

		/**
		 * Get the checkout form and the purchase links, which can pay for a download right on its page.
		 *
		 * @return {NodeList} Forms.
		 */
		getPaymentForms() {
			return document.querySelectorAll( '#edd_purchase_form, .edd_download_purchase_form' );
		},

		/**
		 * A wallet or Square payment spends the response, but EDD does not trigger an event when the payment fails later.
		 *
		 * @param {Event}  event   Event.
		 * @param {Object} jqXHR   Request.
		 * @param {Object} options Request options.
		 */
		paymentHandler( event, jqXHR, options ) {
			const action = typeof options.data === 'string' ? new URLSearchParams( options.data ).get( 'action' ) : '';

			if ( [ 'edds_prb_ajax_process_checkout', 'edd_square_process_checkout_form' ].includes( action ) ) {
				app.resetCaptcha( ...app.getPaymentForms() );
			}
		},

		/**
		 * Carry the verified wallet widget through Stripe confirmation, including purchases without a checkout form.
		 *
		 * @param {Object} options         Request options.
		 * @param {Object} originalOptions Original options.
		 * @param {Object} jqXHR           Request.
		 */
		stripeWalletPrefilter( options, originalOptions, jqXHR ) {
			const ajaxUrl = window.edd_scripts?.ajaxurl || window.ajaxurl || window.edd_global_vars?.ajaxurl;
			if ( ! ajaxUrl || options.url !== ajaxUrl ||
				( typeof options.data !== 'string' && ! ( options.data instanceof FormData ) ) ) {
				return;
			}

			const data = options.data instanceof FormData ? options.data : new URLSearchParams( options.data );
			const action = data.get( 'action' );

			if ( action === 'edds_prb_ajax_process_checkout' ) {
				const fields = new URLSearchParams( data.get( 'form_data' ) || data.get( 'post_data' ) || '' );
				data.forEach( ( value, name ) => fields.set( name, value ) );
				const proof = new URLSearchParams();
				fields.forEach( ( value, name ) => {
					if ( name.startsWith( 'hcap_' ) || name.startsWith( 'hcaptcha_' ) ||
						[ 'hcaptcha-widget-id', 'h-captcha-response', 'g-recaptcha-response' ].includes( name ) ) {
						proof.set( name, value );
					}
				} );
				if ( ! proof.get( 'h-captcha-response' ) ) {
					return;
				}

				proof.set( 'edd_email', data.get( 'context' ) === 'download' ? data.get( 'email' ) || '' : fields.get( 'edd_email' ) || '' );
				jqXHR.done( ( response ) => {
					const intentId = response?.success === true && response.data?.intent?.id;
					if ( intentId ) {
						app.walletProofs.set( intentId, proof );
					}
				} );
				return;
			}

			const intentId = data.get( 'intent[id]' );
			const proof = action === 'edds_create_payment' && app.walletProofs.get( intentId );
			if ( ! proof ) {
				return;
			}

			app.walletProofs.delete( intentId );
			const fields = data.has( 'form_data' ) ? new URLSearchParams( data.get( 'form_data' ) ) : data;
			proof.forEach( ( value, name ) => fields.set( name, value ) );
			if ( fields !== data ) {
				data.set( 'form_data', fields.toString() );
			}
			options.data = options.data instanceof FormData ? data : data.toString();
		},

		checkoutLoginPrefilter( options, originalOptions, jqXHR ) {
			if ( options.url !== window.edd_global_vars?.ajaxurl ||
				typeof options.data !== 'string' ||
				new URLSearchParams( options.data ).get( 'action' ) !== 'edd_process_checkout_login' ) {
				return;
			}

			const loginFields = document.getElementById( 'edd_login_fields' );
			const proofForm = loginFields?.closest( 'form' ) || document.getElementById( 'edd_purchase_form' );
			const proof = $( proofForm ).find(
				'input[name^="hcap_"], input[name^="hcaptcha_"], input[name="hcaptcha-widget-id"], ' +
				'textarea[name="h-captcha-response"], textarea[name="g-recaptcha-response"]',
			).serialize();
			if ( proof ) {
				options.data += '&' + proof;
			}

			jqXHR.done( ( response ) => {
				if ( typeof response !== 'string' || response.trim() !== 'success' ) {
					app.resetCaptcha( proofForm );
				}
			} );
		},

		/**
		 * Keep the wallet button inactive until its widget is solved, as the payment sheet does not let the buyer do it later.
		 */
		syncWallets() {
			// hCaptcha can call back before it updates the response field.
			setTimeout( () => {
				document.querySelectorAll( '.edds-prb__button' ).forEach( ( button ) => {
					const form = button.closest( 'form' );
					const isBlocked = !! form?.querySelector( 'h-captcha.h-captcha' ) &&
						! form.querySelector( '[name="h-captcha-response"]' )?.value;

					button.toggleAttribute( 'inert', isBlocked );
					button.style.opacity = isBlocked ? '0.5' : '';
				} );
			} );
		},

		/**
		 * Get new responses, as the request has spent the previous ones.
		 *
		 * @param {...HTMLElement|null} forms Forms.
		 */
		resetCaptcha( ...forms ) {
			forms.filter( Boolean ).forEach( ( form ) => {
				if ( typeof window.hCaptchaReset === 'function' ) {
					window.hCaptchaReset( form );
				}

				form.querySelectorAll( 'textarea[name="h-captcha-response"], textarea[name="g-recaptcha-response"]' )
					.forEach( ( response ) => {
						response.value = '';
					} );
			} );

			if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
				window.hCaptchaFST.getToken();
			}

			app.syncWallets();
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaEasyDigitalDownloads = easyDigitalDownloads;

easyDigitalDownloads.init();
