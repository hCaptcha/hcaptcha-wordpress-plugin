/* global HCaptchaSystemInfoObject, kaggDialog */

/**
 * @param HCaptchaSystemInfoObject.successMsg
 * @param HCaptchaSystemInfoObject.OKBtnText
 */

document.addEventListener( 'DOMContentLoaded', function() {
	document.querySelector( '#hcaptcha-system-info-wrap .helper' ).addEventListener(
		'click',
		async function() {
			/**
			 * @type {HTMLTextAreaElement}
			 */
			const systemInfoTextArea = document.getElementById( 'hcaptcha-system-info' );
			let msg = HCaptchaSystemInfoObject.errorMsg;

			try {
				if ( typeof navigator.clipboard?.writeText === 'function' ) {
					await navigator.clipboard.writeText( systemInfoTextArea.value );
					msg = HCaptchaSystemInfoObject.successMsg;
				}
			} catch {
				// Keep the error message when the browser denies access.
			}

			kaggDialog.confirm( {
				title: msg,
				content: '',
				type: 'info',
				buttons: {
					ok: {
						text: HCaptchaSystemInfoObject.OKBtnText,
					},
				},
			} );
		},
	);
} );
