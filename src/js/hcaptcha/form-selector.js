/**
 * Get the selector for forms and containers that hold hCaptcha widgets.
 *
 * @param {boolean} forInteraction Whether the selector is used to detect form interaction.
 *
 * @return {string} The filtered form selector.
 */
export function getFormSelector( forInteraction = false ) {
	return wp.hooks.applyFilters(
		'hcaptcha.formSelector',
		'form' +
		', section.cwginstock-subscribe-form, div.sdm_download_item, div.sdm_download_button_box_default' +
		', div.sdm_download_link, div.sdm_fancy2_download_link' +
		', .gform_editor, #nf-builder, .wpforms-captcha-preview',
		forInteraction,
	);
}

/**
 * Get the form or container that an element belongs to.
 *
 * @param {Element} element      Element.
 * @param {string}  formSelector Form selector.
 *
 * @return {Element|null} Form or container.
 */
export function getFormOwner( element, formSelector ) {
	const control = element.closest( 'button, input, select, textarea' );

	// An explicit owner comes first. The HTML parser can also associate a control with a form that does not contain it.
	return ( control?.hasAttribute( 'form' ) && control.form ) || element.closest( formSelector ) || control?.form || null;
}

/**
 * Get the selector for controls that send a protected form.
 *
 * @return {string} Submit control selector.
 */
export function getSubmitButtonSelector() {
	return wp.hooks.applyFilters(
		'hcaptcha.submitButtonSelector',
		'*[type="submit"]:not(.quform-default-submit), button:not([type]):not(.forminator-repeater-action-icon), #check_config' +
		', input[type="image"]' +
		', button[type="button"].ff-btn, a.et_pb_newsletter_button.et_pb_button' +
		', .forminator-button-submit, .frm_button_submit, a.sdm_download, a.sdm_fancy2_download_dl_link' +
		', .uagb-forms-main-submit-button', // Spectra.
	);
}
