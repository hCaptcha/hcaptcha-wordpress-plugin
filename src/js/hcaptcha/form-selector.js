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
		', .gform_editor, #nf-builder, .wpforms-captcha-preview',
		forInteraction,
	);
}

/**
 * Get the selector for controls that send a protected form.
 *
 * @return {string} Submit control selector.
 */
export function getSubmitButtonSelector() {
	return wp.hooks.applyFilters(
		'hcaptcha.submitButtonSelector',
		'*[type="submit"]:not(.quform-default-submit), button:not([type]), #check_config' +
		', button[type="button"].ff-btn, a.et_pb_newsletter_button.et_pb_button' +
		', .forminator-button-submit, .frm_button_submit, a.sdm_download' +
		', .uagb-forms-main-submit-button', // Spectra.
	);
}
