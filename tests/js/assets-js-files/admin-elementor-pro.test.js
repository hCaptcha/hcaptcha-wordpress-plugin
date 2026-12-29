// noinspection JSUnresolvedFunction,JSUnresolvedVariable

// Mock Elementor Modules and Elementor Pro
import '../__mocks__/elementorModules';
import '../__mocks__/elementorPro';

// Import subject
import '../../../assets/js/admin-elementor-pro';

describe( 'hCaptcha Elementor', () => {
	let hooks;
	let item;

	beforeEach( () => {
		global.elementorPro.config.forms.hcaptcha.enabled = true;
		hooks = {
			addFilter: jest.fn(),
		};
		global.elementor = {
			hooks,
		};

		item = {
			field_type: 'hcaptcha',
			custom_id: 'test_custom_id',
			css_classes: 'test_css_classes',
		};

		global._ = {
			escape: ( str ) => str,
		};
	} );

	test( 'hooks are added and renderField is called with correct arguments', () => {
		const hCaptchaElementorInstance = window.hCaptchaAdminElementorPro;

		hCaptchaElementorInstance.onInit();

		expect( hooks.addFilter ).toHaveBeenCalledTimes( 1 );

		const renderedField = hCaptchaElementorInstance.renderField( '', item );

		expect( renderedField ).toContain( 'test_custom_id' );
		expect( renderedField ).toContain( 'test_css_classes' );
		expect( renderedField ).toContain( 'test_site_key' );
		expect( renderedField ).toContain( 'light' );
		expect( renderedField ).toContain( 'normal' );
	} );
	test( 'renderField shows setup message when hCaptcha is disabled', () => {
		const hCaptchaElementorInstance = window.hCaptchaAdminElementorPro;

		global.elementorPro.config.forms.hcaptcha.enabled = false;

		const renderedField = hCaptchaElementorInstance.renderField( '', item );

		expect( renderedField ).toContain( global.elementorPro.config.forms.hcaptcha.setup_message );
	} );
	test( 'a stored field ID remains an attribute value in the editor preview', () => {
		global._.escape = ( value ) => String( value )
			.replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' )
			.replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
		item.custom_id = 'field"><img src=x onerror="window.previewExecuted=true">';
		const template = document.createElement( 'template' );
		template.innerHTML = window.hCaptchaAdminElementorPro.renderField( '', item );

		expect( template.content.querySelector( 'img' ) ).toBeNull();
		expect( template.content.firstElementChild.id ).toBe( 'form-field-' + item.custom_id );
	} );
} );
