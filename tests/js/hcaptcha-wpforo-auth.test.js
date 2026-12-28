const placeWidgets = () => {
	jest.isolateModules( () => {
		require( '../../assets/js/hcaptcha-wpforo-auth' );
	} );
};

const widget = '<div class="hcaptcha-wpforo-auth"><h-captcha class="h-captcha"></h-captcha></div>';

test( 'places each visible wpForo widget before its own submit control once', () => {
	document.body.innerHTML = [ 'input', 'button' ].map( ( tag ) =>
		`<form><div><${ tag } type="submit"></${ tag }></div><div>${ widget }<a>Other</a></div></form>`,
	).join( '' );

	placeWidgets();
	placeWidgets();

	for ( const form of document.forms ) {
		expect( form.querySelectorAll( '.h-captcha' ) ).toHaveLength( 1 );
		expect( form.querySelector( '[type="submit"]' ).previousElementSibling ).toBe( form.querySelector( '.hcaptcha-wpforo-auth' ) );
		expect( form.lastElementChild.firstElementChild.tagName ).toBe( 'A' );
	}
} );

test( 'leaves invisible, unrelated and incomplete forms alone', () => {
	document.body.innerHTML = `<form><input type="submit">${ widget.replace( '<h-captcha', '<h-captcha data-size="invisible"' ) }</form>
		<form><input type="submit"><h-captcha class="h-captcha"></h-captcha></form><form>${ widget }</form>`;
	const original = document.body.innerHTML;

	placeWidgets();

	expect( document.body.innerHTML ).toBe( original );
} );
