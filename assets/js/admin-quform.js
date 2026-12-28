/* global jQuery, HCaptchaQuformObject */

/**
 * @param HCaptchaQuformObject.noticeLabel
 * @param HCaptchaQuformObject.noticeDescription
 */
jQuery( document ).ready( function( $ ) {
	if ( ! window.location.href.includes( 'page=quform.settings' ) ) {
		return;
	}

	const settingSelector = '.qfb-setting';
	const $hcaptchaHeading = $( '.qfb-icon.qfb-icon-hand-paper-o' ).closest( '.qfb-settings-heading' );

	if ( ! $hcaptchaHeading.length ) {
		return;
	}

	const html = $hcaptchaHeading.html();
	const text = $hcaptchaHeading.text();

	$hcaptchaHeading.html( html.replace( text, HCaptchaQuformObject.noticeLabel ) );
	$hcaptchaHeading
		.next( 'p' ).html( HCaptchaQuformObject.noticeDescription )
		.next( settingSelector ).hide()
		.next( settingSelector ).hide();
} );

jQuery( document ).ready( function( $ ) {
	const blockHCaptchaSettings = () => {
		if ( $provider.val() === 'hcaptcha' ) {
			$size.hide();
			$theme.prop( 'hidden', true );
			$lang.hide();

			// Remove label and description which can be here from the previous opening of the captcha field settings panel.
			$( '.' + noticeLabelClass ).remove();
			$( '.' + noticeDescriptionClass ).remove();

			$( descriptionHtml ).insertAfter( $provider );
			$( labelHtml ).insertAfter( $provider );
		} else {
			// Quform controls size and language for each provider and reCAPTCHA version.
			$theme.prop( 'hidden', false );

			$( '.' + noticeLabelClass ).remove();
			$( '.' + noticeDescriptionClass ).remove();
		}
	};

	const $provider = $( '#qfb_recaptcha_provider' );
	const settingSelector = '.qfb-setting';
	const setting = $provider.closest( settingSelector )[ 0 ];

	if ( ! window.location.href.includes( 'page=quform.forms' ) || ! setting ) {
		return;
	}

	const $size = $( '#qfb_recaptcha_size' ).closest( settingSelector );
	const $theme = $( '#qfb_recaptcha_theme' ).closest( settingSelector );
	const $lang = $( '#qfb_hcaptcha_lang' ).closest( settingSelector );
	const noticeLabelClass = 'hcaptcha-notice-label';
	const noticeDescriptionClass = 'hcaptcha-notice-description';
	const labelHtml = '<div class="qfb-setting-label ' + noticeLabelClass + '" style="float:none;">' +
		'<label>' + HCaptchaQuformObject.noticeLabel + '</label></div>';
	const descriptionHtml = '<div class="qfb-setting-inner ' + noticeDescriptionClass + '">' +
		HCaptchaQuformObject.noticeDescription + '</div>';

	// We need observer for the first opening of the captcha field settings panel.
	const observer = new MutationObserver( blockHCaptchaSettings );

	observer.observe(
		setting,
		{
			attributes: true,
		},
	);

	$provider.on( 'change', blockHCaptchaSettings );
} );
