/* global jQuery */

( function( $ ) {
	const proving = new WeakSet();

	// The server keeps a draft and a new file of a page. Their buttons do not click the submit button.
	const proofSelector = 'form[id^="gform_"] .gform_save_link, form[id^="gform_"][data-hcaptcha-file] .gform_next_button';

	const getWidget = ( form ) => form.querySelector( 'h-captcha.h-captcha' );

	// The multi-file uploader sends its files separately, and its inputs have no name.
	function markFile( form ) {
		const inputs = Array.from( form.querySelectorAll( 'input[type="file"][name]' ) );

		form.toggleAttribute( 'data-hcaptcha-file', inputs.some( ( { files } ) => files.length ) );
	}

	async function proveFirst( event ) {
		const form = event.currentTarget;
		markFile( form );
		const button = event.target.closest?.( proofSelector );
		if ( ! button ) {
			return;
		}

		const widget = getWidget( form );
		const solved = () => widget.querySelector( '[name="h-captcha-response"]' )?.value;
		if ( ! widget || solved() ) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();
		if ( widget.dataset.size !== 'invisible' && widget.dataset.force !== 'true' ) {
			widget.scrollIntoView?.( { block: 'center' } );
			return;
		}

		const id = window.hCaptchaGetWidgetId?.( widget );
		if ( ! id || proving.has( widget ) ) {
			return;
		}

		proving.add( widget );
		try {
			await window.hcaptcha.execute( id, { async: true } );
			if ( button.isConnected && form.contains( widget ) && solved() ) {
				button.click();
			}
		} catch {
			window.hCaptchaReset?.( widget );
		} finally {
			proving.delete( widget );
		}
	}

	// Include these buttons in deferred API loading and timing checks.
	wp.hooks.addFilter( 'hcaptcha.submitButtonSelector', 'hcaptcha/gravity-forms', ( selector ) => `${ selector }, ${ proofSelector }` );
	wp.hooks.addFilter( 'hcaptcha.submitButton', 'hcaptcha/gravity-forms', ( button, form ) => {
		if ( ! form.matches( 'form[id^="gform_"]' ) || ! form.querySelector( '.gform_save_link, .gform_next_button' ) ) {
			return button;
		}

		markFile( form );
		form.addEventListener( 'click', proveFirst, true );

		// The first button can belong to another page.
		return form.querySelector( '[id^="gform_submit_button_"]' ) ?? button;
	} );

	// Replay the click so Gravity Forms and custom onclick handlers run.
	wp.hooks.addFilter(
		'hcaptcha.ajaxSubmitButton',
		'hcaptcha',
		( isAjaxSubmitButton, submitButtonElement ) => {
			return submitButtonElement.id.startsWith( 'gform_submit_button_' ) || isAjaxSubmitButton;
		},
	);

	$( document ).on( 'gform_post_render', function( e, formId ) {
		const $form = $( '#gform_' + formId );

		if ( ! $form ) {
			return;
		}

		if ( ! $form.attr( 'target' ) ) {
			// Not an ajax form, or it stays on the page with a response that the new file has spent.
			if ( $form.is( '[data-hcaptcha-file]' ) && getWidget( $form[ 0 ] ) ) {
				markFile( $form[ 0 ] );
				window.hCaptchaBindEvents( getWidget( $form[ 0 ] ) );
			}

			return;
		}

		window.hCaptchaBindEvents();
	} );

	$( document ).on( 'change', 'form[id^="gform_"] input[type="file"]', ( event ) => markFile( event.target.form ) );
}( jQuery ) );
