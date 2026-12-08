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
