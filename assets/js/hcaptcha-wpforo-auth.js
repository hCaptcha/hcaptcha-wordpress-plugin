// wpForo exposes form-specific hooks only after the submit controls.
document.querySelectorAll( '.hcaptcha-wpforo-auth' ).forEach( ( group ) => {
	const submit = group.closest( 'form' )?.querySelector( '[type="submit"]' );

	if ( submit && group.querySelector( '.h-captcha:not([data-size="invisible"])' ) && submit.previousElementSibling !== group ) {
		submit.before( group );
	}
} );
