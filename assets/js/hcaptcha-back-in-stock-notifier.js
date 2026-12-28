/* global jQuery */

import { helper } from './hcaptcha-helper.js';

function findStockForm( productId, variationId ) {
	return Array.from( document.querySelectorAll( '.cwginstock-subscribe-form' ) ).find( ( form ) => {
		const product = form.querySelector( '.cwg-product-id' )?.value;
		const variation = form.querySelector( '.cwg-variation-id' )?.value;

		return product === String( productId ) && ( variation || '0' ) === String( variationId || '0' );
	} );
}

( function( $ ) {
	// noinspection JSCheckFunctionSignatures
	$.ajaxPrefilter( function( options ) {
		const params = new URLSearchParams( options.data );
		if ( params.get( 'action' ) !== 'cwginstock_product_subscribe' ) {
			return;
		}

		const form = findStockForm( params.get( 'product_id' ), params.get( 'variation_id' ) );
		if ( ! form ) {
			return;
		}

		helper.addHCaptchaData(
			options,
			'cwginstock_product_subscribe',
			'hcaptcha_back_in_stock_notifier_nonce',
			$( form ),
		);
	} );
}( jQuery ) );

jQuery( document ).on( 'ajaxSuccess', function( event, xhr, settings ) {
	const params = new URLSearchParams( settings.data );

	if ( params.get( 'action' ) !== 'cwg_trigger_popup_ajax' ) {
		return;
	}

	const input = document.querySelector( 'input[name="cwg-product-id"][value="' + params.get( 'product_id' ) + '"]' );

	if ( ! input ) {
		return;
	}

	window.hCaptchaBindEvents();
} );

jQuery( document ).on( 'cwginstock_success_ajax cwginstock_error_ajax', function( event, data ) {
	if ( ! data?.product_id ) {
		return;
	}

	const form = findStockForm( data.product_id, data.variation_id );

	if ( ! form ) {
		return;
	}

	if ( typeof window.hCaptchaReset === 'function' ) {
		window.hCaptchaReset( form );
	}

	form.querySelectorAll( '[name="h-captcha-response"], [name="g-recaptcha-response"]' ).forEach( ( response ) => {
		response.value = '';
	} );

	if ( window.hCaptchaFST ) {
		window.hCaptchaFST.getToken();
	}
} );
