/* global jQuery, hCaptchaBindEvents */

import { helper } from './hcaptcha-helper.js';
import { protectUpload } from './hcaptcha-upload.js';

const customerReviews = window.hCaptchaCustomerReviews || ( function( document, window, $ ) {
	/**
	 * Public functions and properties.
	 *
	 * @type {Object}
	 */
	const app = {
		init() {
			wp.hooks.addFilter(
				'hcaptcha.formSelector',
				'hcaptcha',
				( formSelector, forInteraction ) => {
					const reviews = forInteraction ? ', div#review_form' : ', div#tab-reviews, div#tab-cr_qna';

					return formSelector + reviews + ', div.cr-review-form-wrap, div.cr-qna-list-inl-answ, div.cr-qna-new-q-form';
				},
			);

			wp.hooks.addFilter(
				'hcaptcha.submitButtonSelector',
				'hcaptcha',
				( submitButtonSelector ) => {
					return submitButtonSelector + ', button.cr-review-form-submit';
				},
			);

			$( app.ready );
		},

		bindPendingWidgets() {
			if ( ! window.hcaptcha?.render ) {
				return;
			}

			const containers = '.cr-review-form-wrap, .cr-qna-list-inl-answ, .cr-qna-new-q-form, #tab-reviews, #tab-cr_qna';
			document.querySelectorAll( '.h-captcha:not(.hcaptcha-widget-id)' ).forEach( ( widget ) => {
				const container = widget.closest( containers );
				if ( container && ! container.dataset.hCaptchaId && ! window.hCaptchaGetWidgetId?.( widget ) ) {
					hCaptchaBindEvents( widget );
				}
			} );
		},

		ready() {
			// A visibility trigger can finish SDK startup before the selector filters above are installed.
			app.bindPendingWidgets();

			$( document ).on( 'ajaxComplete', app.ajaxComplete );

			// A page-wide rebind on tab changes would discard responses in other forms.
			$( document ).on( 'click', '#tab-title-reviews a, #tab-title-cr_qna a', app.bindPendingWidgets );

			$( document ).on(
				'click',
				'button.cr-review-form-continue.cr-review-form-error, ' +
				'button.cr-qna-ask-button',
				function() {
					hCaptchaBindEvents();
				},
			);

			$.ajaxPrefilter( function( options, original, request ) {
				const data = options.data ?? '';

				if ( data instanceof FormData && [ 'cr_upload_media', 'cr_upload_local_images_frontend' ].includes( data.get( 'action' ) ) ) {
					const root = options.context?.closest?.( '.cr-review-form-wrap' ) ||
						document.querySelector( '#cr_review_image' )?.form || document.querySelector( '#review_form' );
					const nonce = root?.querySelector( '[name="hcaptcha_customer_reviews_nonce"], [name="hcaptcha_comment_nonce"], [name="hcaptcha_blocksy_product_review_nonce"]' );
					if ( nonce ) {
						protectUpload( options, request, root, nonce.name );
					}
					return;
				}

				if ( typeof data !== 'string' ) {
					return;
				}

				const urlParams = new URLSearchParams( data );
				const action = urlParams.get( 'action' );
				let $node;
				let $fstNode;

				switch ( action ) {
					case 'cr_submit_review':
						$node = $( options.context ).closest( '.cr-review-form-wrap' );
						$fstNode = $node;
						if ( ! $node.length ) {
							$node = $( '#review_form' );
							$fstNode = $( '#tab-reviews' );
						}
						break;
					case 'cr_new_qna':
						const questionID = urlParams.get( 'questionID' );

						$node = $( options.context ).closest( '.cr-qna-new-q-form, .cr-qna-list-inl-answ' );
						$fstNode = $node;
						if ( ! $node.length ) {
							$node = questionID ? $( `[data-question="${ questionID }"]` ) : $( '#cr_qna' );
							$fstNode = $( '#tab-cr_qna' );
						}
						break;
					default:
						return;
				}

				helper.addHCaptchaData(
					options,
					action,
					'hcaptcha_customer_reviews_nonce',
					$node,
				);

				const fstToken = $fstNode.find( '[name="hcap_fst_token"]' ).val();

				if ( typeof fstToken === 'string' ) {
					const params = new URLSearchParams( options.data );

					params.set( 'hcap_fst_token', fstToken );
					options.data = params.toString();
				}
			} );
		},

		/**
		 * Refresh hCaptcha data after a protected Customer Reviews AJAX request.
		 *
		 * @param {Object} event    The event object.
		 * @param {Object} xhr      The XMLHttpRequest object.
		 * @param {Object} settings The AJAX settings object.
		 *
		 * @return {void}
		 */
		ajaxComplete( event, xhr, settings ) {
			const action = helper.getAction( settings, 'action' );
			if ( action === 'cr_show_more_qna' ) {
				const template = document.getElementById( 'hcaptcha-cr-answer' );
				if ( template ) {
					document.querySelectorAll( '.cr-qna-list-inl-answ' ).forEach( ( form ) => {
						if ( ! form.querySelector( '.hcaptcha-widget-id, h-captcha' ) ) {
							form.querySelector( '.cr-review-form-buttons' )?.before( template.content.cloneNode( true ) );
						}
					} );
				}
				return;
			}

			if ( ! [ 'cr_submit_review', 'cr_new_qna' ].includes( action ) ) {
				return;
			}

			hCaptchaBindEvents();

			if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
				window.hCaptchaFST.getToken();
			}
		},
	};

	return app;
}( document, window, jQuery ) );

window.hCaptchaCustomerReviews = customerReviews;

customerReviews.init();
