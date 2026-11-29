/**
 * Place the hCaptcha widget inside MEC's frontend event submission form.
 */
const placeHCaptcha = () => {
	document.querySelectorAll( '.hcaptcha-mec-fes' ).forEach( ( widget ) => {
		let formContainer = widget.previousElementSibling;

		while ( formContainer && ! formContainer.classList.contains( 'mec-fes-form' ) ) {
			formContainer = formContainer.previousElementSibling;
		}

		const form = formContainer?.querySelector( '#mec_fes_form' );
		const submit = form?.querySelector( '.mec-fes-sub-button' );

		if ( submit ) {
			submit.parentElement.insertBefore( widget, submit );
		}
	} );
};

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', placeHCaptcha );
} else {
	placeHCaptcha();
}
