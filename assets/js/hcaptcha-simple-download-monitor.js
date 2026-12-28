/* global jQuery */

import { helper } from './hcaptcha-helper.js';

const downloadContainer = 'div.sdm_download_link, div.sdm_fancy2_download_link, div.sdm_download_item, div.sdm_download_button_box_default';

/**
 * Add hCaptcha fields to a download URL.
 *
 * @param {jQuery} $item Download item.
 * @param {string} href  Download URL.
 *
 * @return {string} Download URL with hCaptcha fields.
 */
export function getDownloadUrl( $item, href ) {
	const location = new URL( href, window.location.href );
	const nonceName = 'hcaptcha_simple_download_monitor_nonce';
	const hCaptchaData = helper.getHCaptchaData( $item, nonceName );

	for ( const [ name, value ] of Object.entries( hCaptchaData ) ) {
		location.searchParams.set( name, value );
	}

	return location.toString();
}

/**
 * Refresh form tokens after returning from a failed download request.
 *
 * @param {PageTransitionEvent} event Page transition event.
 */
export function pageshowHandler( event ) {
	if ( ! event.persisted ) {
		return;
	}

	document.querySelectorAll( downloadContainer ).forEach( ( item ) => {
		if ( typeof window.hCaptchaReset === 'function' ) {
			window.hCaptchaReset( item );
		}

		item.querySelectorAll( 'textarea[name="h-captcha-response"], textarea[name="g-recaptcha-response"]' )
			.forEach( ( response ) => {
				response.value = '';
			} );
	} );

	if ( typeof window.hCaptchaFST?.getToken === 'function' ) {
		window.hCaptchaFST.getToken();
	}
}

( function( $ ) {
	const pendingDownloads = new WeakSet();

	const deferDownload = ( button, container ) => {
		const widget = container?.querySelector( '.h-captcha:not(.hcaptcha-widget-id)' );

		if ( ! window.HCaptchaMainObject?.formInteractionEvent || ! widget ) {
			return false;
		}

		const automatic = 'invisible' === widget.dataset.size || 'true' === widget.dataset.force;
		if ( container.dataset.hCaptchaId ) {
			// A replayed click can arrive just after the visible widget was rendered.
			return ! automatic && ! container.querySelector( '[name="h-captcha-response"]' )?.value;
		}

		// Visible challenges need the visitor to solve them before clicking Download again.
		if ( automatic && ! pendingDownloads.has( button ) ) {
			pendingDownloads.add( button );

			const resumeDownload = () => {
				if ( button.isConnected && ! container.dataset.hCaptchaId ) {
					return;
				}

				document.removeEventListener( 'hCaptchaAfterBindEvents', resumeDownload );
				pendingDownloads.delete( button );

				if ( button.isConnected ) {
					button.click();
				}
			};

			document.addEventListener( 'hCaptchaAfterBindEvents', resumeDownload );
		}

		return true;
	};

	window.addEventListener( 'pageshow', pageshowHandler );

	$( '.hcaptcha-sdm-direct-download button[type="submit"]' ).on( 'click', function( event ) {
		if ( deferDownload( this, this.form ) ) {
			event.preventDefault();
		}
	} );

	$( 'a.sdm_download, a.sdm_fancy2_download_dl_link' ).not( '.sdm_download_with_condition' ).on( 'click auxclick', function( event ) {
		if ( event.type === 'auxclick' && event.button !== 1 ) {
			return;
		}

		const link = event.currentTarget;
		const item = link.closest( downloadContainer );

		if ( ! link.hasAttribute( 'href' ) || ! item?.querySelector( '.h-captcha, .hcaptcha-widget-id' ) ) {
			return;
		}

		if ( deferDownload( link, item ) ) {
			event.preventDefault();
			return;
		}

		// Let the browser honor the target and modifier keys during the native action.
		const original = link.getAttribute( 'href' );
		const url = getDownloadUrl( $( item ), link.href );
		link.href = url;
		setTimeout( () => {
			if ( link.href === url ) {
				link.setAttribute( 'href', original );
			}
		}, 0 );
	} );
}( jQuery ) );
