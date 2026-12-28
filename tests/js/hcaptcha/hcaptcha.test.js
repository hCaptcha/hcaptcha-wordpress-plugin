// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import HCaptcha from '../../../src/js/hcaptcha/hcaptcha.js';

// Helper function to create a DOM element with optional attributes
function createElement( tagName, attributes = {} ) {
	const element = document.createElement( tagName );
	for ( const key in attributes ) {
		element.setAttribute( key, attributes[ key ] );
	}
	return element;
}

describe( 'HCaptcha', () => {
	let hCaptcha;

	beforeEach( () => {
		hCaptcha = new HCaptcha();

		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};
	} );

	test( 'GenerateID', () => {
		expect( hCaptcha.generateID() ).toMatch( /^(?:[0-9|a-f]{4}-){3}[0-9|a-f]{4}$/ );
	} );

	test( 'getFoundFormById', () => {
		const testForm = {
			hCaptchaId: 'test-id',
			submitButtonSelector: 'test-selector',
		};

		const form = document.createElement( 'form' );
		form.dataset.hCaptchaId = testForm.hCaptchaId;
		document.body.append( form );
		hCaptcha.formBindings.set( form, testForm );

		expect( hCaptcha.getFoundFormById( 'test-id' ) ).toEqual( testForm );
		expect( hCaptcha.getFoundFormById( 'non-existent-id' ) ).toBeNull();
		form.remove();
		expect( hCaptcha.getFoundFormById( 'test-id' ) ).toBeNull();
	} );

	test( 'isSameOrDescendant', () => {
		const parent = document.createElement( 'div' );
		const child = document.createElement( 'div' );
		const grandChild = document.createElement( 'div' );
		const unrelatedElement = document.createElement( 'div' );

		parent.appendChild( child );
		child.appendChild( grandChild );

		expect( hCaptcha.isSameOrDescendant( parent, parent ) ).toBeTruthy();
		expect( hCaptcha.isSameOrDescendant( parent, child ) ).toBeTruthy();
		expect( hCaptcha.isSameOrDescendant( parent, grandChild ) ).toBeTruthy();
		expect( hCaptcha.isSameOrDescendant( parent, unrelatedElement ) ).toBeFalsy();
	} );

	test( 'getParams and setParams', () => {
		const testParams = { test: 'value' };

		expect( hCaptcha.getParams() ).not.toEqual( testParams );
		hCaptcha.setParams( testParams );
		expect( hCaptcha.getParams() ).toEqual( testParams );
	} );

	test.each( [ 'cr-qna-new-q-form', 'cr-qna-list-inl-answ' ] )( 'Customer Reviews binds only the nearest %s container', ( className ) => {
		const tab = createElement( 'div', { id: 'tab-cr_qna' } );
		const form = createElement( 'div', { class: className } );
		const widget = createElement( 'div', { class: 'h-captcha', 'data-size': 'normal' } );
		form.appendChild( widget );
		tab.appendChild( form );
		document.body.appendChild( tab );

		global.wp.hooks.applyFilters.mockImplementation( ( hook, value ) =>
			hook === 'hcaptcha.formSelector' ? value + ', div#tab-cr_qna, div.' + className : value,
		);
		const render = jest.spyOn( hCaptcha, 'render' ).mockReturnValue( 'widget' );

		try {
			hCaptcha.bindEvents( widget );
			expect( render ).toHaveBeenCalledTimes( 1 );
			expect( form.dataset.hCaptchaId ).toBeTruthy();
			expect( tab.dataset.hCaptchaId ).toBeUndefined();

			hCaptcha.bindEvents();
			expect( render ).toHaveBeenCalledTimes( 2 );
			expect( hCaptcha.formBindings.has( tab ) ).toBe( false );
		} finally {
			tab.remove();
		}
	} );

	test( 'targeted binding only searches the connected widget owner', () => {
		const host = document.createElement( 'div' );
		host.innerHTML = '<form><h-captcha class="h-captcha"></h-captcha></form>'.repeat( 10 );
		document.body.appendChild( host );
		const forms = [ ...host.querySelectorAll( 'form' ) ];
		const widgets = [ ...host.querySelectorAll( '.h-captcha' ) ];
		const lookups = forms.map( ( form ) => jest.spyOn( form, 'querySelector' ) );
		const render = jest.spyOn( hCaptcha, 'render' ).mockReturnValue( 'widget' );

		try {
			hCaptcha.bindEvents( widgets[ 4 ] );
			expect( render ).toHaveBeenCalledTimes( 1 );
			expect( render ).toHaveBeenCalledWith( widgets[ 4 ] );
			expect( lookups.filter( ( spy ) => spy.mock.calls.length ) ).toEqual( [ lookups[ 4 ] ] );

			forms[ 0 ].remove();
			hCaptcha.bindEvents( widgets[ 0 ] );
			expect( render ).toHaveBeenCalledTimes( 1 );

			hCaptcha.bindEvents();
			expect( render ).toHaveBeenCalledTimes( 10 );
		} finally {
			host.remove();
		}
	} );

	test( 'bindEvents and reset', () => {
		function generateUniqueId() {
			return Math.random().toString( 36 ).substring( 2, 9 );
		}

		// Mock hcaptcha object
		global.hcaptcha = {
			render: jest.fn( () => {
				return generateUniqueId();
			} ),
			execute: jest.fn(),
			reset: jest.fn(),
		};

		// Mock HCaptchaMainObject
		global.HCaptchaMainObject = {
			params: JSON.stringify( { test: 'value' } ),
		};

		// Create DOM elements
		const form1 = createElement( 'form' );
		const form2 = createElement( 'form' );
		const form3 = createElement( 'form' );
		const widget1 = createElement( 'div', { class: 'h-captcha', 'data-size': 'invisible' } );
		const widget2 = createElement( 'div', { class: 'h-captcha', 'data-size': 'normal' } );
		const submit1 = createElement( 'input', { type: 'submit' } );
		const submit2 = createElement( 'input', { type: 'submit' } );

		form1.appendChild( widget1 );
		form1.appendChild( submit1 );
		form2.appendChild( widget2 );
		form2.appendChild( submit2 );

		document.body.appendChild( form1 );
		document.body.appendChild( form2 );
		document.body.appendChild( form3 );

		// Spy on addEventListener before calling bindEvents
		const submit1ClickHandler = jest.spyOn( submit1, 'addEventListener' );

		hCaptcha.bindEvents();

		// Check that hcaptcha.render was called twice (for form1 and form2)
		expect( global.hcaptcha.render ).toHaveBeenCalledTimes( 2 );

		// Check that an event listener was added to form1 for invisible hCaptcha
		expect( submit1ClickHandler ).toHaveBeenCalledWith( 'click', expect.any( Function ), true );

		// Simulate click event on form1
		const clickEvent = new Event( 'click', { bubbles: true } );
		submit1.dispatchEvent( clickEvent );

		// Check that hcaptcha.execute was called
		expect( global.hcaptcha.execute ).toHaveBeenCalled();

		// Mock requestSubmit on the form element
		form1.requestSubmit = jest.fn();

		// Call submit method
		hCaptcha.submit();

		// Check if requestSubmit was called on the form element
		expect( form1.requestSubmit ).toHaveBeenCalled();

		// Call reset method
		hCaptcha.reset( form1 );

		// Check if hcaptcha.reset was called with the correct widget id
		expect( global.hcaptcha.reset ).toHaveBeenCalled();

		// Clean up DOM elements
		document.body.removeChild( form1 );
		document.body.removeChild( form2 );
		document.body.removeChild( form3 );
	} );

	test( 'getWidgetId returns widget id for element inside form with matching data attribute', () => {
		const form = document.createElement( 'form' );
		const child = document.createElement( 'div' );

		form.appendChild( child );
		document.body.appendChild( form );

		// Ensure the selector is set for closest()
		hCaptcha.formSelector = 'form';

		const hCaptchaId = 'abc-123';
		const widgetId = 'wid-123';
		form.dataset.hCaptchaId = hCaptchaId;

		// Found forms should contain an entry mapping id -> widgetId
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: null } );

		expect( hCaptcha.getWidgetId( child ) ).toBe( widgetId );

		document.body.removeChild( form );
	} );

	test( 'getWidgetId returns empty string when element is undefined', () => {
		expect( hCaptcha.getWidgetId( undefined ) ).toBe( '' );
	} );

	test( 'getWidgetId returns empty string when form has no data-h-captcha-id', () => {
		const form = document.createElement( 'form' );
		const child = document.createElement( 'div' );

		form.appendChild( child );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';

		expect( hCaptcha.getWidgetId( child ) ).toBe( '' );

		document.body.removeChild( form );
	} );

	test( 'getWidgetId returns empty string when no matching found form exists', () => {
		const form = document.createElement( 'form' );
		const child = document.createElement( 'div' );

		form.appendChild( child );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';
		form.dataset.hCaptchaId = 'non-existent-id';

		expect( hCaptcha.getWidgetId( child ) ).toBe( '' );

		document.body.removeChild( form );
	} );

	test( 'reset does nothing when no widgetId can be resolved', () => {
		// Ensure hcaptcha API mock exists
		global.hcaptcha = {
			reset: jest.fn(),
		};

		// Case: undefined element
		hCaptcha.reset( undefined );

		// Should not call the API when widgetId is empty
		expect( global.hcaptcha.reset ).not.toHaveBeenCalled();
	} );

	test( 'reset calls hcaptcha.reset with resolved widgetId', () => {
		// Prepare DOM with a form and a child element
		const form = document.createElement( 'form' );
		const child = document.createElement( 'div' );

		form.appendChild( child );
		document.body.appendChild( form );

		// Ensure the selector is set for closest()
		hCaptcha.formSelector = 'form';

		// Map form hCaptchaId -> widgetId in foundForms
		const hCaptchaId = 'id-1234';
		const widgetId = 'widget-5678';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: null } );

		// Mock hcaptcha API
		global.hcaptcha = {
			reset: jest.fn(),
		};

		// Invoke reset
		hCaptcha.reset( child );

		// Expect API called with the correct widget id
		expect( global.hcaptcha.reset ).toHaveBeenCalledWith( widgetId );

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'getCurrentForm returns form context and prevents default when clicking submit button', () => {
		// Build DOM: form with the 'submit' button
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );
		form.appendChild( submit );
		document.body.appendChild( form );

		// Ensure the selector is set for closest()
		hCaptcha.formSelector = 'form';

		// Map form hCaptchaId -> widgetId in foundForms
		const hCaptchaId = 'form-1';
		const widgetId = 'widget-1';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: submit } );

		// Mock the event as it would be on the 'submit' button (listener attached to button)
		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = {
			currentTarget: submit,
			target: submit,
			preventDefault,
			stopPropagation,
		};

		const result = hCaptcha.getCurrentForm( event );

		expect( result ).toBeDefined();
		expect( result.formElement ).toBe( form );
		expect( result.submitButtonElement ).toBe( submit );
		expect( result.widgetId ).toBe( widgetId );
		expect( preventDefault ).toHaveBeenCalled();
		expect( stopPropagation ).toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'getCurrentForm returns undefined when event target is not submit button or its descendant', () => {
		// Build DOM
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );
		const other = document.createElement( 'div' );

		submit.setAttribute( 'type', 'submit' );

		form.appendChild( submit );

		document.body.appendChild( form );
		document.body.appendChild( other );

		// Setup
		hCaptcha.formSelector = 'form';

		const hCaptchaId = 'form-2';
		const widgetId = 'widget-2';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: submit } );

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = {
			currentTarget: submit,
			target: other, // Not a descendant of the 'submit' button
			preventDefault,
			stopPropagation,
		};

		const result = hCaptcha.getCurrentForm( event );

		expect( result ).toBeUndefined();
		expect( preventDefault ).not.toHaveBeenCalled();
		expect( stopPropagation ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
		document.body.removeChild( other );
	} );

	test( 'getCurrentForm returns undefined when widgetId is missing', () => {
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );
		form.appendChild( submit );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';
		const hCaptchaId = 'form-3';

		form.dataset.hCaptchaId = hCaptchaId;

		// Push found form without widgetId
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId: '', submitButtonElement: submit } );

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = {
			currentTarget: submit,
			target: submit,
			preventDefault,
			stopPropagation,
		};

		const result = hCaptcha.getCurrentForm( event );

		expect( result ).toBeUndefined();
		expect( preventDefault ).not.toHaveBeenCalled();
		expect( stopPropagation ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'validate executes hcaptcha when token is empty', () => {
		// Build DOM: form with the 'submit' button, h-captcha widget and empty response
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );

		const widget = document.createElement( 'div' );

		widget.className = 'h-captcha';

		const response = document.createElement( 'textarea' );

		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = ''; // empty token

		form.appendChild( widget );
		form.appendChild( response );
		form.appendChild( submit );
		document.body.appendChild( form );

		// Set up selectors and found form mapping
		hCaptcha.formSelector = 'form';
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';

		const hCaptchaId = 'validate-1';
		const widgetId = 'wid-1';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: submit } );

		// Mock hcaptcha API
		global.hcaptcha = { execute: jest.fn() };

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = { currentTarget: submit, target: submit, preventDefault, stopPropagation };

		// Call validate
		hCaptcha.validate( event );

		// Should execute invisible widget
		expect( global.hcaptcha.execute ).toHaveBeenCalledWith( widgetId, { async: false } );

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'validate calls callback with token and does not execute when token is present', () => {
		// Build DOM
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );

		const widget = document.createElement( 'div' );

		widget.className = 'h-captcha';

		const response = document.createElement( 'textarea' );

		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = 'tok-123'; // token present

		form.appendChild( widget );
		form.appendChild( response );
		form.appendChild( submit );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';

		const hCaptchaId = 'validate-2';
		const widgetId = 'wid-2';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: submit } );

		// Mocks
		global.hcaptcha = { execute: jest.fn() };

		const callbackSpy = jest.spyOn( hCaptcha, 'callback' );

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = { currentTarget: submit, target: submit, preventDefault, stopPropagation };

		hCaptcha.validate( event );

		expect( callbackSpy ).toHaveBeenCalledWith( 'tok-123', widget );
		expect( global.hcaptcha.execute ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'validate does nothing when getCurrentForm returns undefined', () => {
		// Build DOM with a form but no matching foundForms entry
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );

		const response = document.createElement( 'textarea' );

		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = ''; // empty

		form.appendChild( response );
		form.appendChild( submit );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';
		form.dataset.hCaptchaId = 'no-found-form';

		global.hcaptcha = { execute: jest.fn() };

		const callbackSpy = jest.spyOn( hCaptcha, 'callback' );

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = { currentTarget: submit, target: submit, preventDefault, stopPropagation };

		// With no foundForms mapping, getCurrentForm returns undefined and validate early-returns
		hCaptcha.validate( event );

		expect( global.hcaptcha.execute ).not.toHaveBeenCalled();
		expect( callbackSpy ).not.toHaveBeenCalled();
		expect( preventDefault ).not.toHaveBeenCalled();
		expect( stopPropagation ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	// Tests for isValidated()
	test( 'isValidated returns false initially', () => {
		expect( hCaptcha.isValidated() ).toBe( false );
	} );

	test( 'isValidated returns true after validate sets currentForm', () => {
		// Build DOM: form with the 'submit' button and h-captcha widget
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );

		const widget = document.createElement( 'div' );

		widget.className = 'h-captcha';

		const response = document.createElement( 'textarea' );

		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = ''; // Empty token to follow an executed path

		form.appendChild( widget );
		form.appendChild( response );
		form.appendChild( submit );
		document.body.appendChild( form );

		// Set up selectors and found form mapping
		hCaptcha.formSelector = 'form';
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';

		const hCaptchaId = 'is-validated-1';
		const widgetId = 'wid-x';

		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, widgetId, submitButtonElement: submit } );

		// Mock hcaptcha API so execute exists
		global.hcaptcha = { execute: jest.fn() };

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = { currentTarget: submit, target: submit, preventDefault, stopPropagation };

		// Perform validating to set currentForm
		hCaptcha.validate( event );

		expect( hCaptcha.isValidated() ).toBe( true );

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'isValidated remains false when getCurrentForm returns undefined', () => {
		const form = document.createElement( 'form' );
		const submit = document.createElement( 'button' );

		submit.setAttribute( 'type', 'submit' );
		form.appendChild( submit );
		document.body.appendChild( form );

		hCaptcha.formSelector = 'form';
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';
		form.dataset.hCaptchaId = 'no-map-is-validated';

		// No foundForms mapping – getCurrentForm will return undefined
		global.hcaptcha = { execute: jest.fn() };

		const preventDefault = jest.fn();
		const stopPropagation = jest.fn();
		const event = { currentTarget: submit, target: submit, preventDefault, stopPropagation };

		hCaptcha.validate( event );

		expect( hCaptcha.isValidated() ).toBe( false );

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'setDarkData sets darkElement and darkClass when known style is present', () => {
		// Ensure applyFilters returns the provided map as-is
		wp.hooks.applyFilters.mockImplementationOnce( ( hook, content ) => content );

		// Add a style element that matches Twenty Twenty-One
		const style = document.createElement( 'style' );

		style.id = 'twenty-twenty-one-style-css';
		document.body.appendChild( style );

		// Preconditions
		expect( hCaptcha.darkElement ).toBeNull();
		expect( hCaptcha.darkClass ).toBeNull();

		hCaptcha.setDarkData();

		expect( hCaptcha.darkElement ).toBe( document.body );
		expect( hCaptcha.darkClass ).toBe( 'is-dark-theme' );

		// Cleanup
		document.body.removeChild( style );
	} );

	test.each( [ true, false ] )( 'Twenty Twenty-One with Droit and theme toggle %s', ( enabled ) => {
		const container = document.createElement( 'div' );
		container.innerHTML = '<style id="twenty-twenty-one-style-css"></style><style id="dtdr-public-inline-css"></style>';
		if ( enabled ) {
			container.innerHTML += '<button id="dark-mode-toggler"></button>';
		}
		document.body.appendChild( container );

		try {
			hCaptcha.setDarkData();
			expect( hCaptcha.darkElement ).toBe( enabled ? document.body : document.documentElement );
			expect( hCaptcha.darkClass ).toBe( enabled ? 'is-dark-theme' : 'drdt-dark-mode' );
		} finally {
			container.remove();
		}
	} );

	test.each( [ 'wp-dark-mode-css', 'wp-dark-mode-frontend-css' ] )( 'detects WP Dark Mode using %s', ( id ) => {
		const style = document.createElement( 'style' );
		style.id = id;
		document.head.appendChild( style );

		try {
			hCaptcha.setDarkData();
			expect( hCaptcha.darkElement ).toBe( document.documentElement );
			expect( hCaptcha.darkClass ).toBe( 'wp-dark-mode-active' );
		} finally {
			style.remove();
		}
	} );

	test( 'setDarkData uses filtered darkData including custom provider', () => {
		// Create a custom style that our filter will reference
		const customStyle = document.createElement( 'style' );

		customStyle.id = 'custom-style';
		document.body.appendChild( customStyle );

		// Filter adds a custom provider entry
		wp.hooks.applyFilters.mockImplementationOnce( ( hook, content ) => {
			return {
				...content,
				custom: {
					darkStyleId: 'custom-style',
					darkElement: document.documentElement,
					darkClass: 'my-dark',
				},
			};
		} );

		hCaptcha.setDarkData();

		expect( hCaptcha.darkElement ).toBe( document.documentElement );
		expect( hCaptcha.darkClass ).toBe( 'my-dark' );

		// Cleanup
		document.body.removeChild( customStyle );
	} );

	test( 'setDarkData leaves darkElement/darkClass unset when no styles found', () => {
		// Ensure no matching style elements are present; applyFilters passthrough
		wp.hooks.applyFilters.mockImplementationOnce( ( hook, content ) => content );

		hCaptcha.setDarkData();

		expect( hCaptcha.darkElement ).toBeNull();
		expect( hCaptcha.darkClass ).toBeNull();
	} );

	// observeDarkMode tests
	test( 'observeDarkMode does nothing if already observing', () => {
		// Arrange
		hCaptcha.observingDarkMode = true;

		const getParamsSpy = jest.spyOn( hCaptcha, 'getParams' );
		const setDarkDataSpy = jest.spyOn( hCaptcha, 'setDarkData' );
		const bindSpy = jest.spyOn( hCaptcha, 'bindEvents' );
		const MOBackup = global.MutationObserver;

		global.MutationObserver = jest.fn( function() {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
		} );

		// Act
		hCaptcha.observeDarkMode();

		// Assert
		expect( getParamsSpy ).not.toHaveBeenCalled();
		expect( setDarkDataSpy ).not.toHaveBeenCalled();
		expect( bindSpy ).not.toHaveBeenCalled();
		expect( global.MutationObserver ).not.toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
	} );

	test( 'observeDarkMode returns early when theme is not auto', () => {
		// Arrange
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: 'light' } );

		const bindSpy = jest.spyOn( hCaptcha, 'bindEvents' );
		const MOBackup = global.MutationObserver;

		global.MutationObserver = jest.fn( function() {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
		} );

		// Precondition
		expect( hCaptcha.observingDarkMode ).toBe( false );

		// Act
		hCaptcha.observeDarkMode();

		// Assert
		expect( hCaptcha.observingDarkMode ).toBe( false );
		expect( global.MutationObserver ).not.toHaveBeenCalled();
		expect( bindSpy ).not.toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
	} );

	test.each( [ 'light', 'dark' ] )( 'a late auto widget follows the site after a %s widget', ( theme ) => {
		const widget = document.createElement( 'div' );
		const host = document.createElement( 'div' );
		host.className = 'dark-on';
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme } );
		jest.spyOn( hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {} );
		jest.spyOn( hCaptcha, 'setDarkData' ).mockImplementation( () => {
			hCaptcha.darkElement = host;
			hCaptcha.darkClass = 'dark-on';
		} );
		global.hcaptcha = { render: jest.fn() };
		widget.dataset.theme = theme;
		hCaptcha.render( widget );
		expect( hCaptcha.observingDarkMode ).toBe( false );
		widget.dataset.theme = 'auto';
		hCaptcha.render( widget );
		expect( hCaptcha.observingDarkMode ).toBe( true );
		expect( global.hcaptcha.render ).toHaveBeenLastCalledWith( widget, expect.objectContaining( { theme: 'dark' } ) );
	} );

	test( 'observeDarkMode sets observer and triggers bindEvents on dark class change', () => {
		// Arrange
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: 'auto' } );

		const darkHost = document.createElement( 'div' );

		darkHost.className = '';

		const setDarkDataSpy = jest.spyOn( hCaptcha, 'setDarkData' ).mockImplementation( () => {
			hCaptcha.darkElement = darkHost;
			hCaptcha.darkClass = 'dark-on';
		} );
		const bindSpy = jest.spyOn( hCaptcha, 'bindEvents' );
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;

		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Act: start observing
		hCaptcha.observeDarkMode();

		// Assert: observer set on our element
		expect( setDarkDataSpy ).toHaveBeenCalled();
		expect( global.MutationObserver ).toHaveBeenCalledTimes( 1 );
		expect( instance.observe ).toHaveBeenCalledWith( darkHost, expect.objectContaining( {
			attributes: true,
			attributeOldValue: true,
		} ) );
		expect( bindSpy ).not.toHaveBeenCalled();

		// Simulate class change that includes darkClass
		const oldVal = darkHost.getAttribute( 'class' );

		darkHost.className = 'x dark-on';
		instance.__cb( [ { oldValue: oldVal } ] );

		expect( bindSpy ).toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observeDarkMode triggers bindEvents when dark class is removed', () => {
		// Arrange
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: 'auto' } );

		const darkHost = document.createElement( 'div' );

		darkHost.className = 'dark-on';

		const setDarkDataSpy = jest.spyOn( hCaptcha, 'setDarkData' ).mockImplementation( () => {
			hCaptcha.darkElement = darkHost;
			hCaptcha.darkClass = 'dark-on';
		} );
		const bindSpy = jest.spyOn( hCaptcha, 'bindEvents' );
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;

		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Act: start observing
		hCaptcha.observeDarkMode();

		// Assert: observer set on our element
		expect( setDarkDataSpy ).toHaveBeenCalled();
		expect( global.MutationObserver ).toHaveBeenCalledTimes( 1 );
		expect( bindSpy ).not.toHaveBeenCalled();

		// Simulate removing the dark class.
		const oldVal = darkHost.getAttribute( 'class' );

		darkHost.className = '';
		instance.__cb( [ { oldValue: oldVal } ] );

		expect( bindSpy ).toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observeDarkMode does not set observer when no dark provider found', () => {
		// Arrange
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: 'auto' } );
		jest.spyOn( hCaptcha, 'setDarkData' ).mockImplementation( () => {
			hCaptcha.darkElement = null;
			hCaptcha.darkClass = null;
		} );

		const bindSpy = jest.spyOn( hCaptcha, 'bindEvents' );
		const MOBackup = global.MutationObserver;

		global.MutationObserver = jest.fn( function() {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
		} );

		// Act
		hCaptcha.observeDarkMode();

		// Assert
		expect( global.MutationObserver ).not.toHaveBeenCalled();
		expect( bindSpy ).not.toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
	} );

	test.each( [ 'auto', 'light' ] )( 'system changes refresh only Auto widgets with global %s', ( theme ) => {
		const previousMedia = window.matchMedia;
		const previousSDK = window.hcaptcha;
		const media = { matches: false, addEventListener: jest.fn() };
		const page = document.createElement( 'div' );
		page.innerHTML = '<form><div class="h-captcha"></div></form><form><div class="h-captcha" data-theme="dark"></div></form>';
		const [ auto, fixed ] = page.querySelectorAll( '.h-captcha' );
		if ( theme !== 'auto' ) {
			auto.dataset.theme = 'auto';
		}
		document.body.appendChild( page );
		window.matchMedia = jest.fn( () => media );
		window.hcaptcha = { render: jest.fn( () => 'widget' ) };
		const frame = jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( ( callback ) => callback() );
		hCaptcha.setParams( { theme } );

		try {
			hCaptcha.bindEvents();
			expect( window.hcaptcha.render ).toHaveBeenCalledWith( auto, expect.objectContaining( { theme: 'light' } ) );
			expect( window.hcaptcha.render ).toHaveBeenCalledWith( fixed, expect.objectContaining( { theme: 'dark' } ) );
			const [ event, change ] = media.addEventListener.mock.calls[ 0 ];
			expect( event ).toBe( 'change' );

			for ( const matches of [ true, false ] ) {
				window.hcaptcha.render.mockClear();
				media.matches = matches;
				change();
				expect( window.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
				expect( window.hcaptcha.render ).toHaveBeenCalledWith( auto, expect.objectContaining( { theme: matches ? 'dark' : 'light' } ) );
			}
			expect( media.addEventListener ).toHaveBeenCalledTimes( 1 );
		} finally {
			page.remove();
			frame.mockRestore();
			window.matchMedia = previousMedia;
			window.hcaptcha = previousSDK;
		}
	} );

	// observePasswordManagers tests
	test( 'observePasswordManagers does nothing if already observing', () => {
		// Arrange
		hCaptcha.observingPasswordManagers = true;
		const MOBackup = global.MutationObserver;
		global.MutationObserver = jest.fn( function() {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
		} );

		// Act
		hCaptcha.observePasswordManagers();

		// Assert
		expect( global.MutationObserver ).not.toHaveBeenCalled();

		// Cleanup
		global.MutationObserver = MOBackup;
	} );

	test( 'observePasswordManagers sets observer on document.body and reacts to 1Password', () => {
		// Arrange
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;
		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Build DOM form with a visible widget and submit button
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		const submit = document.createElement( 'button' );
		submit.setAttribute( 'type', 'submit' );
		form.appendChild( widget );
		form.appendChild( submit );
		document.body.appendChild( form );

		const hCaptchaId = 'pm-1';
		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, submitButtonElement: submit, widgetId: 'w1' } );

		const aelSpy = jest.spyOn( submit, 'addEventListener' );

		// Act: start observing
		hCaptcha.observePasswordManagers();

		// Assert observer was set
		expect( global.MutationObserver ).toHaveBeenCalledTimes( 1 );
		expect( instance.observe ).toHaveBeenCalledWith( document.body, expect.objectContaining( {
			childList: true,
			subtree: true,
		} ) );

		// Add 1Password element and trigger mutation
		const onePass = document.createElement( 'com-1password-button' );
		document.body.appendChild( onePass );
		instance.__cb( [ { type: 'childList' } ] );

		// After rAF, it should disconnect, set force, and add click listener
		expect( instance.disconnect ).toHaveBeenCalled();
		expect( widget.dataset.force ).toBe( 'true' );
		expect( aelSpy ).toHaveBeenCalledWith( 'click', hCaptcha.validate, true );

		// Cleanup
		document.body.removeChild( onePass );
		document.body.removeChild( form );
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observePasswordManagers skips removed forms and processes remaining forms', () => {
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;
		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		hCaptcha.formBindings.set( document.createElement( 'form' ), {
			hCaptchaId: 'removed',
			submitButtonElement: document.createElement( 'button' ),
			widgetId: 'removed-widget',
		} );

		const form = document.createElement( 'form' );
		form.dataset.hCaptchaId = 'present';
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		const submit = document.createElement( 'button' );
		form.appendChild( widget );
		form.appendChild( submit );
		document.body.appendChild( form );
		hCaptcha.formBindings.set( form, {
			hCaptchaId: 'present',
			submitButtonElement: submit,
			widgetId: 'present-widget',
		} );
		const addEventListenerSpy = jest.spyOn( submit, 'addEventListener' );

		const onePass = document.createElement( 'com-1password-button' );
		document.body.appendChild( onePass );
		hCaptcha.observePasswordManagers();

		expect( () => instance.__cb( [ { type: 'childList' } ] ) ).not.toThrow();
		expect( widget.dataset.force ).toBe( 'true' );
		expect( addEventListenerSpy ).toHaveBeenCalledWith( 'click', hCaptcha.validate, true );

		document.body.removeChild( onePass );
		document.body.removeChild( form );
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observePasswordManagers does nothing when no password manager element present', () => {
		// Arrange
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;
		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Build DOM with form and widget
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		const submit = document.createElement( 'button' );
		submit.setAttribute( 'type', 'submit' );
		form.appendChild( widget );
		form.appendChild( submit );
		document.body.appendChild( form );

		const hCaptchaId = 'pm-2';
		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, submitButtonElement: submit, widgetId: 'w2' } );

		const aelSpy = jest.spyOn( submit, 'addEventListener' );

		// Act
		hCaptcha.observePasswordManagers();
		instance.__cb( [ { type: 'childList' } ] ); // no PM elements in DOM

		// Assert: no disconnect and no changes
		expect( instance.disconnect ).not.toHaveBeenCalled();
		expect( widget.dataset.force ).toBeUndefined();
		expect( aelSpy ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observePasswordManagers skips invisible/forced widgets and forms without submit button', () => {
		// Arrange
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;
		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Form A: invisible widget -> skip
		const formA = document.createElement( 'form' );
		const widgetA = document.createElement( 'div' );
		widgetA.className = 'h-captcha';
		widgetA.dataset.size = 'invisible';
		const submitA = document.createElement( 'button' );
		submitA.setAttribute( 'type', 'submit' );
		formA.appendChild( widgetA );
		formA.appendChild( submitA );
		document.body.appendChild( formA );
		const idA = 'pm-a';
		formA.dataset.hCaptchaId = idA;
		hCaptcha.formBindings.set( formA, { hCaptchaId: idA, submitButtonElement: submitA, widgetId: 'wa' } );
		const aelASpy = jest.spyOn( submitA, 'addEventListener' );

		// Form B: already forced -> skip
		const formB = document.createElement( 'form' );
		const widgetB = document.createElement( 'div' );
		widgetB.className = 'h-captcha';
		widgetB.dataset.size = 'normal';
		widgetB.dataset.force = 'true';
		const submitB = document.createElement( 'button' );
		submitB.setAttribute( 'type', 'submit' );
		formB.appendChild( widgetB );
		formB.appendChild( submitB );
		document.body.appendChild( formB );
		const idB = 'pm-b';
		formB.dataset.hCaptchaId = idB;
		hCaptcha.formBindings.set( formB, { hCaptchaId: idB, submitButtonElement: submitB, widgetId: 'wb' } );
		const aelBSpy = jest.spyOn( submitB, 'addEventListener' );

		// Form C: no Submit button -> skip
		const formC = document.createElement( 'form' );
		const widgetC = document.createElement( 'div' );
		widgetC.className = 'h-captcha';
		widgetC.dataset.size = 'normal';
		formC.appendChild( widgetC );
		document.body.appendChild( formC );
		const idC = 'pm-c';
		formC.dataset.hCaptchaId = idC;
		hCaptcha.formBindings.set( formC, { hCaptchaId: idC, submitButtonElement: null, widgetId: 'wc' } );

		// Start observing and then add the LastPass element
		hCaptcha.observePasswordManagers();
		const lastPass = document.createElement( 'div' );
		lastPass.setAttribute( 'data-lastpass-icon-root', '' );
		document.body.appendChild( lastPass );
		instance.__cb( [ { type: 'childList' } ] );

		// Assert all skipped
		expect( widgetA.dataset.force ).toBeUndefined();
		expect( aelASpy ).not.toHaveBeenCalled();
		expect( widgetB.dataset.force ).toBe( 'true' ); // remained true, no new listener
		expect( aelBSpy ).not.toHaveBeenCalled();
		// Form C has no 'submit' button; nothing to assert beyond no throw

		// Cleanup
		document.body.removeChild( lastPass );
		document.body.removeChild( formA );
		document.body.removeChild( formB );
		document.body.removeChild( formC );
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	test( 'observePasswordManagers ignores non-childList mutations (continue branch)', () => {
		// Arrange
		const MOBackup = global.MutationObserver;
		const rafBackup = global.requestAnimationFrame;
		global.requestAnimationFrame = ( cb ) => cb();
		let instance;
		global.MutationObserver = jest.fn( function( cb ) {
			this.observe = jest.fn();
			this.disconnect = jest.fn();
			this.__cb = cb;
			instance = this;
		} );

		// Build DOM form with a visible widget and submit button
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		const submit = document.createElement( 'button' );
		submit.setAttribute( 'type', 'submit' );
		form.appendChild( widget );
		form.appendChild( submit );
		document.body.appendChild( form );

		const hCaptchaId = 'pm-continue';
		form.dataset.hCaptchaId = hCaptchaId;
		hCaptcha.formBindings.set( form, { hCaptchaId, submitButtonElement: submit, widgetId: 'w-cont' } );

		const aelSpy = jest.spyOn( submit, 'addEventListener' );

		// Also add a password manager element BEFORE triggering mutations
		const onePass = document.createElement( 'com-1password-button' );
		document.body.appendChild( onePass );

		// Act: start observing and trigger a non-childList mutation
		hCaptcha.observePasswordManagers();
		instance.__cb( [ { type: 'attributes' } ] ); // should be ignored by the loop (continue)

		// Assert: observer not disconnected, and no changes applied
		expect( instance.disconnect ).not.toHaveBeenCalled();
		expect( widget.dataset.force ).toBeUndefined();
		expect( aelSpy ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( onePass );
		document.body.removeChild( form );
		global.MutationObserver = MOBackup;
		global.requestAnimationFrame = rafBackup;
	} );

	// callback tests
	test( 'callback dispatches event and submits when size is invisible', () => {
		const token = 'tok-invisible';

		// Spy on submitting and mock getParams
		const submitSpy = jest.spyOn( hCaptcha, 'submit' ).mockImplementation( () => {
		} );
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { size: 'invisible' } );

		// Listen to the dispatched event
		let eventReceived = false;
		let receivedToken = null;
		document.addEventListener( 'hCaptchaSubmitted', ( e ) => {
			eventReceived = true;
			receivedToken = e.detail.token;
		} );

		// Act
		hCaptcha.callback( token );

		// Assert
		expect( eventReceived ).toBe( true );
		expect( receivedToken ).toBe( token );
		expect( submitSpy ).toHaveBeenCalled();
	} );

	test( 'callback submits when force is true and isValidated is true', () => {
		const token = 'tok-force-validated';

		// Build DOM: widget containing the response textarea (so closest(".h-captcha") resolves)
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.force = 'true';
		const response = document.createElement( 'textarea' );
		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = token;
		widget.appendChild( response );
		form.appendChild( widget );
		document.body.appendChild( form );

		// Configure selectors and mocks
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { size: 'normal' } );
		jest.spyOn( hCaptcha, 'isValidated' ).mockReturnValue( true );
		const submitSpy = jest.spyOn( hCaptcha, 'submit' ).mockImplementation( () => {
		} );

		// Event listener check
		let eventReceived = false;
		document.addEventListener( 'hCaptchaSubmitted', () => {
			eventReceived = true;
		} );

		// Act
		hCaptcha.callback( token );

		// Assert
		expect( eventReceived ).toBe( true );
		expect( submitSpy ).toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'callback does not submit when force is true but isValidated is false', () => {
		const token = 'tok-force-not-validated';

		// Build DOM: widget containing response, forced
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.force = 'true';
		const response = document.createElement( 'textarea' );
		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = token;
		widget.appendChild( response );
		form.appendChild( widget );
		document.body.appendChild( form );

		// Configure
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { size: 'normal' } );
		jest.spyOn( hCaptcha, 'isValidated' ).mockReturnValue( false );
		const submitSpy = jest.spyOn( hCaptcha, 'submit' ).mockImplementation( () => {
		} );

		// Act
		hCaptcha.callback( token );

		// Assert
		expect( submitSpy ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'callback does not submit when visible size and not forced', () => {
		const token = 'tok-visible-not-forced';

		// Build DOM: widget containing response, not forced
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		const response = document.createElement( 'textarea' );
		response.setAttribute( 'name', 'h-captcha-response' );
		response.value = token;
		widget.appendChild( response );
		form.appendChild( widget );
		document.body.appendChild( form );

		// Configure
		hCaptcha.responseSelector = 'textarea[name="h-captcha-response"]';
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { size: 'normal' } );
		jest.spyOn( hCaptcha, 'isValidated' ).mockReturnValue( true );
		const submitSpy = jest.spyOn( hCaptcha, 'submit' ).mockImplementation( () => {
		} );

		// Act
		hCaptcha.callback( token );

		// Assert
		expect( submitSpy ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'runCallback resolves a nested named callback', () => {
		const token = 'tok-custom-callback';
		const responseKey = 'response-key';
		window.widgetCallbacks = { onSuccess: jest.fn() };

		hCaptcha.runCallback( 'widgetCallbacks.onSuccess', token, responseKey );

		expect( window.widgetCallbacks.onSuccess ).toHaveBeenCalledWith( token, responseKey );

		delete window.widgetCallbacks;
	} );

	// applyAutoTheme tests
	test( 'applyAutoTheme returns original params when theme is not auto', () => {
		const params = { theme: 'light' };
		const result = hCaptcha.applyAutoTheme( params );

		expect( result ).toBe( params );
		expect( result.theme ).toBe( 'light' );
	} );

	test( 'applyAutoTheme uses matchMedia when no darkElement and prefers dark', () => {
		const mmBackup = window.matchMedia;
		window.matchMedia = jest.fn( ( q ) => ( {
			matches: true,
			media: q,
			addListener: jest.fn(),
			removeListener: jest.fn(),
		} ) );
		const params = { theme: 'auto' };
		const result = hCaptcha.applyAutoTheme( params );

		expect( result.theme ).toBe( 'dark' );
		window.matchMedia = mmBackup;
	} );

	test( 'applyAutoTheme uses matchMedia when no darkElement and prefers light', () => {
		const mmBackup = window.matchMedia;
		window.matchMedia = jest.fn( ( q ) => ( {
			matches: false,
			media: q,
			addListener: jest.fn(),
			removeListener: jest.fn(),
		} ) );
		const params = { theme: 'auto' };
		const result = hCaptcha.applyAutoTheme( params );

		expect( result.theme ).toBe( 'light' );
		window.matchMedia = mmBackup;
	} );

	test( 'applyAutoTheme sets dark when darkElement has darkClass', () => {
		const host = document.createElement( 'div' );
		hCaptcha.darkElement = host;
		hCaptcha.darkClass = 'dark-on';
		host.className = 'x dark-on y';
		const params = { theme: 'auto' };
		const result = hCaptcha.applyAutoTheme( params );
		expect( result.theme ).toBe( 'dark' );
	} );

	test( 'applyAutoTheme stays light when darkElement does not have darkClass', () => {
		const host = document.createElement( 'div' );
		hCaptcha.darkElement = host;
		hCaptcha.darkClass = 'dark-on';
		host.className = 'x y';
		const params = { theme: 'auto' };
		const result = hCaptcha.applyAutoTheme( params );
		expect( result.theme ).toBe( 'light' );
	} );

	// render tests
	test( 'render sets custom theme and passes params, calls observers', () => {
		// Arrange DOM element
		const el = document.createElement( 'div' );
		el.className = 'h-captcha';
		el.dataset.size = 'normal';
		// Ensure no pre-set theme
		delete el.dataset.theme;
		document.body.appendChild( el );

		// Spies/mocks
		const obsDarkSpy = jest.spyOn( hCaptcha, 'observeDarkMode' ).mockImplementation( () => {
		} );
		const obsPMSpy = jest.spyOn( hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {
		} );

		const customTheme = { component: { checkbox: { main: { fill: '#fff' } } } };
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: customTheme } );

		const applySpy = jest.spyOn( hCaptcha, 'applyAutoTheme' ).mockImplementation( ( p ) => p );

		global.hcaptcha = {
			render: jest.fn( () => 'wid-custom' ),
		};

		// Act
		const wid = hCaptcha.render( el );

		// Assert observers called
		expect( obsDarkSpy ).toHaveBeenCalled();
		expect( obsPMSpy ).toHaveBeenCalled();

		// Dataset theme should be set to custom
		expect( el.dataset.theme ).toBe( 'custom' );

		// applyAutoTheme should be called with params containing our custom theme and size from dataset
		expect( applySpy ).toHaveBeenCalledWith( expect.objectContaining( { theme: customTheme, size: 'normal' } ) );

		// hcaptcha.render should receive the same
		expect( global.hcaptcha.render ).toHaveBeenCalledWith( el, expect.objectContaining( {
			theme: customTheme,
			size: 'normal',
		} ) );

		// return value propagated
		expect( wid ).toBe( 'wid-custom' );

		// Cleanup
		document.body.removeChild( el );
	} );

	test( 'render uses dataset theme/size when theme not object and returns widget id', () => {
		// Arrange
		const el = document.createElement( 'div' );
		el.className = 'h-captcha';
		el.dataset.theme = 'dark';
		el.dataset.size = 'invisible';
		document.body.appendChild( el );

		const obsDarkSpy = jest.spyOn( hCaptcha, 'observeDarkMode' ).mockImplementation( () => {
		} );
		const obsPMSpy = jest.spyOn( hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {
		} );

		// getParams returns a plain theme that will be overwritten by dataset.theme
		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( { theme: 'auto' } );

		const applySpy = jest.spyOn( hCaptcha, 'applyAutoTheme' ).mockImplementation( ( p ) => p );

		global.hcaptcha = {
			render: jest.fn( () => 'wid-dataset' ),
		};

		// Act
		const wid = hCaptcha.render( el );

		// Assert observer calls
		expect( obsDarkSpy ).toHaveBeenCalled();
		expect( obsPMSpy ).toHaveBeenCalled();

		// applyAutoTheme should be called with theme/size derived from dataset
		expect( applySpy ).toHaveBeenCalledWith( expect.objectContaining( { theme: 'dark', size: 'invisible' } ) );

		// hcaptcha.render called with expected params
		expect( global.hcaptcha.render ).toHaveBeenCalledWith( el, expect.objectContaining( {
			theme: 'dark',
			size: 'invisible',
		} ) );

		expect( wid ).toBe( 'wid-dataset' );

		// Cleanup
		document.body.removeChild( el );
	} );

	test( 'render passes documented per-widget parameters', () => {
		const el = document.createElement( 'div' );

		el.className = 'h-captcha';
		el.dataset.sitekey = 'site-key';
		el.dataset.theme = 'light';
		el.dataset.size = 'normal';
		el.dataset.hl = 'fr';
		el.dataset.tabindex = '-1';
		el.dataset.callback = 'widgetCallbacks.onSuccess';
		el.dataset.expiredCallback = 'widgetCallbacks.onExpired';
		el.dataset.chalexpiredCallback = 'widgetCallbacks.onChallengeExpired';
		el.dataset.openCallback = 'widgetCallbacks.onOpen';
		el.dataset.closeCallback = 'widgetCallbacks.onClose';
		el.dataset.errorCallback = 'widgetCallbacks.onError';
		el.dataset.orientation = 'landscape';

		jest.spyOn( hCaptcha, 'observeDarkMode' ).mockImplementation( () => {
		} );
		jest.spyOn( hCaptcha, 'observePasswordManagers' ).mockImplementation( () => {
		} );
		jest.spyOn( hCaptcha, 'applyAutoTheme' ).mockImplementation( ( params ) => params );
		const pluginCallback = jest.fn();

		jest.spyOn( hCaptcha, 'getParams' ).mockReturnValue( {
			theme: 'light',
			callback: pluginCallback,
		} );
		window.widgetCallbacks = { onSuccess: jest.fn(), onChallengeExpired: jest.fn(), onClose: jest.fn() };

		global.hcaptcha = {
			render: jest.fn( () => 'wid-params' ),
		};

		expect( hCaptcha.render( el ) ).toBe( 'wid-params' );
		expect( global.hcaptcha.render ).toHaveBeenCalledWith( el, {
			sitekey: 'site-key',
			theme: 'light',
			size: 'normal',
			callback: expect.any( Function ),
			hl: 'fr',
			tabindex: '-1',
			'expired-callback': 'widgetCallbacks.onExpired',
			'chalexpired-callback': expect.any( Function ),
			'open-callback': 'widgetCallbacks.onOpen',
			'close-callback': expect.any( Function ),
			'error-callback': 'widgetCallbacks.onError',
			orientation: 'landscape',
		} );

		const renderParams = global.hcaptcha.render.mock.calls[ 0 ][ 1 ];

		renderParams.callback( 'token', 'response-key' );

		expect( pluginCallback ).toHaveBeenCalledWith( 'token', 'response-key' );
		expect( window.widgetCallbacks.onSuccess ).toHaveBeenCalledWith( 'token', 'response-key' );

		renderParams[ 'chalexpired-callback' ]();
		expect( window.widgetCallbacks.onChallengeExpired ).toHaveBeenCalledTimes( 1 );
		expect( window.widgetCallbacks.onClose ).not.toHaveBeenCalled();

		renderParams[ 'close-callback' ]();
		expect( window.widgetCallbacks.onClose ).toHaveBeenCalledTimes( 1 );

		delete window.widgetCallbacks;
	} );
} );

describe( 'HCaptcha remaining callbacks and theme cases', () => {
	let app;

	beforeEach( () => {
		app = new HCaptcha();
		global.wp = { hooks: { applyFilters: jest.fn( ( hook, value ) => value ) } };
	} );

	afterEach( () => {
		jest.restoreAllMocks();
		delete global.wp;
	} );

	test( 'named callbacks ignore invalid and missing paths', () => {
		window.hcaptchaCallbackTarget = { run: jest.fn(), missing: true };

		app.runCallback( null );
		app.runCallback( '' );
		app.runCallback( 'window.missing.path' );
		app.runCallback( 'window.hcaptchaCallbackTarget.missing' );
		app.runCallback( 'window.hcaptchaCallbackTarget.run', 'token' );

		expect( window.hcaptchaCallbackTarget.run ).toHaveBeenCalledWith( 'token' );
		delete window.hcaptchaCallbackTarget;
	} );

	test( 'automatic theme remains light when a provider has no class attribute', () => {
		app.darkElement = document.createElement( 'div' );
		app.darkClass = 'dark-mode';

		expect( app.applyAutoTheme( { theme: 'auto' } ).theme ).toBe( 'light' );
	} );

	test( 'a custom theme without checkbox fill leaves the widget theme attribute alone', () => {
		const widget = document.createElement( 'div' );
		widget.dataset.size = 'normal';
		jest.spyOn( app, 'getParams' ).mockReturnValue( { theme: {} } );
		jest.spyOn( app, 'observeDarkMode' ).mockImplementation( () => {} );
		jest.spyOn( app, 'observePasswordManagers' ).mockImplementation( () => {} );
		global.hcaptcha = { render: jest.fn( () => 'widget-id' ) };

		expect( app.render( widget ) ).toBe( 'widget-id' );
		expect( widget.dataset.theme ).toBeUndefined();
	} );

	test( 'a button without type is treated as an AJAX submit button', () => {
		const button = document.createElement( 'button' );

		expect( app.isAjaxSubmitButton( button ) ).toBe( true );
		expect( wp.hooks.applyFilters ).toHaveBeenCalledWith( 'hcaptcha.ajaxSubmitButton', true, button );
	} );

	test( 'dark mode ignores unrelated classes and batches repeated toggles', () => {
		jest.spyOn( app, 'getParams' ).mockReturnValue( { theme: 'auto' } );
		const host = document.createElement( 'div' );
		const bind = jest.spyOn( app, 'bindEvents' ).mockImplementation( () => {} );
		jest.spyOn( app, 'setDarkData' ).mockImplementation( () => {
			app.darkElement = host;
			app.darkClass = 'dark-on';
		} );
		const originalObserver = global.MutationObserver;
		const originalFrame = global.requestAnimationFrame;
		let callback;
		let scheduledFrame;
		global.MutationObserver = jest.fn( function( cb ) {
			callback = cb;
			this.observe = jest.fn();
		} );
		global.requestAnimationFrame = jest.fn( ( cb ) => {
			scheduledFrame = cb;
		} );

		try {
			app.observeDarkMode();
			host.className = 'unrelated';
			callback( [ { oldValue: '' } ] );
			expect( bind ).not.toHaveBeenCalled();

			host.className = 'dark-on';
			callback( [ { oldValue: 'unrelated' } ] );
			callback( [ { oldValue: 'unrelated' } ] );
			expect( global.requestAnimationFrame ).toHaveBeenCalledTimes( 1 );
			scheduledFrame();
			expect( bind ).toHaveBeenCalledTimes( 1 );
		} finally {
			global.MutationObserver = originalObserver;
			global.requestAnimationFrame = originalFrame;
		}
	} );
} );

// moveHP tests
describe( 'moveHP', () => {
	let inst;

	beforeEach( () => {
		inst = new HCaptcha();
		global.wp = { hooks: { applyFilters: jest.fn( ( hook, content ) => content ) } };
	} );

	afterEach( () => {
		delete global.wp;
	} );

	test( 'returns early when formElement is null/undefined', () => {
		expect( () => inst.moveHP( null ) ).not.toThrow();
		expect( () => inst.moveHP( undefined ) ).not.toThrow();
	} );

	test( 'does nothing when honeypot is missing', () => {
		const form = document.createElement( 'form' );
		const a = document.createElement( 'input' );

		a.name = 'a';

		const b = document.createElement( 'input' );

		b.name = 'b';

		const c = document.createElement( 'input' );

		c.name = 'c';

		form.appendChild( a );
		form.appendChild( b );
		form.appendChild( c );
		document.body.appendChild( form );

		inst.moveHP( form );

		// Order should be unchanged
		expect( form.children[ 0 ] ).toBe( a );
		expect( form.children[ 1 ] ).toBe( b );
		expect( form.children[ 2 ] ).toBe( c );

		document.body.removeChild( form );
	} );

	test( 'does nothing when only hidden inputs are present', () => {
		const form = document.createElement( 'form' );
		const hp = document.createElement( 'input' );
		hp.id = 'hcap_hp_main';
		hp.type = 'hidden';
		const hidden = document.createElement( 'input' );
		hidden.type = 'hidden';
		form.appendChild( hidden );
		form.appendChild( hp );
		document.body.appendChild( form );

		const beforeSibling = hp.previousSibling;
		inst.moveHP( form );

		// Should remain in place because there are no visible inputs to position before
		expect( hp.previousSibling ).toBe( beforeSibling );
		expect( hp.parentElement ).toBe( form );

		document.body.removeChild( form );
	} );

	test( 'excludes candidates inside .h-captcha (no move if only such candidates exist)', () => {
		const form = document.createElement( 'form' );
		const hp = document.createElement( 'input' );

		hp.id = 'hcap_hp_only';

		const wrapper = document.createElement( 'div' );

		wrapper.className = 'h-captcha';

		const inside = document.createElement( 'input' );

		inside.name = 'inside';

		wrapper.appendChild( inside );
		form.appendChild( wrapper );
		form.appendChild( hp );
		document.body.appendChild( form );

		const beforeSibling = hp.previousSibling;
		inst.moveHP( form );

		// No visible candidates outside `.h-captcha`, hp stays put
		expect( hp.previousSibling ).toBe( beforeSibling );
		expect( hp.parentElement ).toBe( form );

		document.body.removeChild( form );
	} );

	test( 'moves only honeypot before the chosen visible input', () => {
		const form = document.createElement( 'form' );
		const hidden = document.createElement( 'input' );

		hidden.type = 'hidden';

		const vis1 = document.createElement( 'input' );

		vis1.name = 'vis1';

		const vis2 = document.createElement( 'input' );

		vis2.name = 'vis2';

		const btn = document.createElement( 'button' );

		btn.type = 'submit';

		const hp = document.createElement( 'input' );

		hp.id = 'hcap_hp_label';

		const lbl = document.createElement( 'label' );

		lbl.setAttribute( 'for', 'hcap_hp_label' );

		lbl.textContent = 'HP';

		// Initial order: hidden, vis1, vis2, btn, lbl, hp
		form.appendChild( hidden );
		form.appendChild( vis1 );
		form.appendChild( vis2 );
		form.appendChild( btn );
		form.appendChild( lbl );
		form.appendChild( hp );
		document.body.appendChild( form );

		const originalRandom = Math.random;
		// Filtered candidates: vis1, vis2 => choose index 0 => vis1
		Math.random = jest.fn( () => 1 / 3 );

		inst.moveHP( form );

		// Expected: hidden, hp, vis1, vis2, btn, lbl
		expect( Array.from( form.children ) ).toEqual( [ hidden, hp, vis1, vis2, btn, lbl ] );
		expect( lbl.isConnected ).toBe( true );

		Math.random = originalRandom;
		document.body.removeChild( form );
	} );

	test( 'idempotent: second call is ignored via hpMoved guard', () => {
		const form = document.createElement( 'form' );
		const vis1 = document.createElement( 'input' );

		vis1.name = 'vis1';

		const vis2 = document.createElement( 'input' );

		vis2.name = 'vis2';

		const hp = document.createElement( 'input' );

		hp.id = 'hcap_hp_idem';

		form.appendChild( vis1 );
		form.appendChild( vis2 );
		form.appendChild( hp );
		document.body.appendChild( form );

		const orig = Math.random;
		Math.random = jest.fn( () => 1 ); // choose vis2 on the first call
		inst.moveHP( form );
		const afterFirst = Array.from( form.children );

		// Try to force a different move on the second call
		Math.random = jest.fn( () => 0 );
		inst.moveHP( form );
		const afterSecond = Array.from( form.children );

		expect( form.dataset.hpMoved ).toBe( '1' );
		expect( afterSecond ).toEqual( afterFirst );

		Math.random = orig;
		document.body.removeChild( form );
	} );

	test( 'skips moving when form already marked hpMoved before first call', () => {
		const form = document.createElement( 'form' );
		const vis = document.createElement( 'input' );

		vis.name = 'vis';

		const hp = document.createElement( 'input' );

		hp.id = 'hcap_hp_marked';

		form.appendChild( vis );
		form.appendChild( hp );
		document.body.appendChild( form );

		const before = Array.from( form.children );
		form.dataset.hpMoved = '1';
		inst.moveHP( form );
		const after = Array.from( form.children );

		expect( after ).toEqual( before );
		document.body.removeChild( form );
	} );

	test( 'moves honeypot before a visible input (deterministic with mocked Math.random)', () => {
		const form = document.createElement( 'form' );
		const hidden = document.createElement( 'input' );

		hidden.type = 'hidden';

		const vis1 = document.createElement( 'input' );

		vis1.name = 'vis1';

		const vis2 = document.createElement( 'textarea' );

		vis2.name = 'vis2';

		const btn = document.createElement( 'button' );

		btn.type = 'submit';

		const hp = document.createElement( 'input' );

		hp.id = 'hcap_hp_test';

		// Initial order: hidden, vis1, vis2, btn, hp
		form.appendChild( hidden );
		form.appendChild( vis1 );
		form.appendChild( vis2 );
		form.appendChild( btn );
		form.appendChild( hp );
		document.body.appendChild( form );

		const originalRandom = Math.random;
		Math.random = jest.fn( () => 0 ); // Pick index 0 in filtered visible inputs => vis1

		inst.moveHP( form );

		// HP should now be before vis1 (and after hidden, since hidden is not in candidates)
		expect( form.children[ 0 ] ).toBe( hidden );
		expect( form.children[ 1 ] ).toBe( hp );
		expect( form.children[ 2 ] ).toBe( vis1 );

		Math.random = originalRandom;
		document.body.removeChild( form );
	} );
} );

// bindEvents early-return tests
describe( 'bindEvents', () => {
	test( 'returns early when global hcaptcha is undefined', () => {
		const inst = new HCaptcha();

		// Ensure wp exists even though it shouldn't be used when early-returning
		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		// Spies for methods that would be used if the guard didn't return
		const getFormsSpy = jest.spyOn( inst, 'getForms' );
		const renderSpy = jest.spyOn( inst, 'render' );

		// Backup and unset global.hcaptcha
		const backup = global.hcaptcha;
		global.hcaptcha = undefined;

		// Call bindEvents
		inst.bindEvents();

		// getForms is called to search for forms
		expect( getFormsSpy ).toHaveBeenCalled();
		// render is not called due to the absence of global hcaptcha or suitable forms
		expect( renderSpy ).not.toHaveBeenCalled();
		// formSelector is set at the beginning of the method
		expect( typeof inst.formSelector ).toBe( 'string' );
		// No form added
		expect( inst.foundForms.length ).toBe( 0 );

		// Restore global.hcaptcha
		global.hcaptcha = backup;
	} );

	test( 'skips form when el is an HTMLElement different from hcaptchaElement', () => {
		const inst = new HCaptcha();

		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		const backup = global.hcaptcha;
		global.hcaptcha = { render: jest.fn() };

		// Build a form with an h-captcha element.
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.innerHTML = 'keep';
		form.appendChild( widget );
		document.body.appendChild( form );

		// Pass a different HTMLElement as el.
		const otherEl = document.createElement( 'div' );

		const moveHPSpy = jest.spyOn( inst, 'moveHP' );
		const renderSpy = jest.spyOn( inst, 'render' );

		// Act
		inst.bindEvents( otherEl );

		// Assert: early return — no render/moveHP, no foundForms.
		expect( moveHPSpy ).not.toHaveBeenCalled();
		expect( renderSpy ).not.toHaveBeenCalled();
		expect( inst.foundForms.length ).toBe( 0 );
		expect( widget.innerHTML ).toBe( 'keep' );

		// Cleanup
		document.body.removeChild( form );
		global.hcaptcha = backup;
	} );

	test.each( [
		{ class: 'h-captcha hcaptcha-widget-id' },
		{ class: 'h-captcha', 'data-hcap-cf7apps': '' },
	] )( 'skips externally managed widgets (%j)', ( attributes ) => {
		const inst = new HCaptcha();

		// Ensure hooks exist and act as pass-through
		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		// Define a minimal global.hcaptcha so the guard passes
		const backup = global.hcaptcha;
		global.hcaptcha = { render: jest.fn() };

		// Build a form with a skipped hCaptcha element
		const form = document.createElement( 'form' );
		const widget = createElement( 'div', attributes );
		widget.innerHTML = 'keep'; // should remain unchanged
		form.appendChild( widget );
		document.body.appendChild( form );

		// Spies to ensure they are not called for skipped widget
		const moveHPSpy = jest.spyOn( inst, 'moveHP' );
		const renderSpy = jest.spyOn( inst, 'render' );

		// Act
		inst.bindEvents();

		// Assert: skipped — no render/moveHP, no foundForms, innerHTML intact, no dataset id
		expect( moveHPSpy ).not.toHaveBeenCalled();
		expect( renderSpy ).not.toHaveBeenCalled();
		expect( inst.foundForms.length ).toBe( 0 );
		expect( widget.innerHTML ).toBe( 'keep' );
		expect( form.dataset.hCaptchaId ).toBeUndefined();

		// Cleanup
		document.body.removeChild( form );
		global.hcaptcha = backup;
	} );

	test( 'returns early for forms without submit button (no listener added)', () => {
		const inst = new HCaptcha();

		// Ensure hooks exist and act as pass-through
		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		// Minimal global.hcaptcha with render
		const backup = global.hcaptcha;
		global.hcaptcha = { render: jest.fn( () => 'wid-no-submit' ) };

		// Build a form with a regular h-captcha, but NO 'submit' button matching the selector
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		form.appendChild( widget );
		document.body.appendChild( form );

		// Act
		inst.bindEvents();

		// Assert: foundForms has one entry with undefined submitButtonElement and proper widgetId
		expect( global.hcaptcha.render ).toHaveBeenCalledTimes( 1 );
		expect( inst.foundForms.length ).toBe( 1 );
		const mapped = inst.foundForms[ 0 ];
		expect( mapped.submitButtonElement ).toBeUndefined();
		expect( mapped.widgetId ).toBe( 'wid-no-submit' );
		// Form should have received a dataset id even though we returned early afterward
		expect( form.dataset.hCaptchaId ).toBeDefined();

		// Cleanup
		document.body.removeChild( form );
		global.hcaptcha = backup;
	} );

	test( 'replaces a form binding and releases removed form controls', () => {
		const inst = new HCaptcha();
		global.wp = { hooks: { applyFilters: ( hook, content ) => content } };
		jest.spyOn( inst, 'render' ).mockReturnValue( 'current-widget' );

		for ( let i = 0; i < 25; i++ ) {
			const form = document.createElement( 'form' );
			form.innerHTML = '<div class="h-captcha"></div><button type="submit"></button>';
			document.body.append( form );
			inst.bindEvents();
			const button = form.querySelector( 'button' );
			const replacement = button.cloneNode();
			button.replaceWith( replacement );
			inst.bindEvents();

			expect( inst.foundForms ).toHaveLength( 1 );
			expect( inst.foundForms[ 0 ].submitButtonElement ).toBe( replacement );
			expect( inst.getWidgetId( form ) ).toBe( 'current-widget' );
			form.remove();
			expect( inst.foundForms ).toHaveLength( 0 );
		}
	} );

	test( 'binds an implicit submit button for invisible challenges', () => {
		const inst = new HCaptcha();
		global.wp = {
			hooks: {
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};
		const backup = global.hcaptcha;
		global.hcaptcha = { render: jest.fn( () => 'implicit-widget' ), execute: jest.fn() };
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'invisible';
		const button = document.createElement( 'button' );
		form.append( widget, button );
		document.body.append( form );

		inst.bindEvents();

		expect( inst.foundForms[ 0 ].submitButtonElement ).toBe( button );
		button.click();
		expect( global.hcaptcha.execute ).toHaveBeenCalledWith( 'implicit-widget', { async: false } );

		form.remove();
		global.hcaptcha = backup;
	} );

	test( 're-enables submit button when dataset.hCaptchaDisabled is 1', () => {
		const inst = new HCaptcha();

		global.wp = {
			hooks: {
				addFilter: jest.fn(),
				applyFilters: jest.fn( ( hook, content ) => content ),
			},
		};

		const backup = global.hcaptcha;
		global.hcaptcha = { render: jest.fn( () => 'wid-re-enable' ) };

		// Build a form with h-captcha and a disabled Submit button.
		const form = document.createElement( 'form' );
		const widget = document.createElement( 'div' );
		widget.className = 'h-captcha';
		widget.dataset.size = 'normal';
		form.appendChild( widget );

		const btn = document.createElement( 'button' );
		btn.setAttribute( 'type', 'submit' );
		btn.disabled = true;
		btn.dataset.hCaptchaDisabled = '1';
		form.appendChild( btn );
		document.body.appendChild( form );

		// Act
		inst.bindEvents();

		// Assert: button re-enabled and dataset reset.
		expect( btn.disabled ).toBe( false );
		expect( btn.dataset.hCaptchaDisabled ).toBe( '0' );
		expect( inst.foundForms.length ).toBe( 1 );

		// Cleanup
		document.body.removeChild( form );
		global.hcaptcha = backup;
	} );
} );

// submit() tests
describe( 'submit', () => {
	let inst;

	beforeEach( () => {
		inst = new HCaptcha();
	} );

	test( 'does nothing when currentForm is undefined', () => {
		// Precondition
		expect( inst.currentForm ).toBeUndefined();

		// Spies that would be called if there was a form
		const clickSpy = jest.fn();
		// Calling `submit` should not throw and should not call anything
		inst.submit();
		expect( clickSpy ).not.toHaveBeenCalled();
	} );

	test( 'rebinds validation after replaying an Ajax button click so a retry needs a challenge', () => {
		// Build a non-form container with a button (simulates a non-form path)
		const container = document.createElement( 'div' );
		const btn = document.createElement( 'button' );
		btn.setAttribute( 'type', 'button' ); // ajax (non-submit) button
		container.appendChild( btn );
		document.body.appendChild( container );

		inst.validate = jest.fn();
		btn.addEventListener( 'click', inst.validate, true );
		const remSpy = jest.spyOn( btn, 'removeEventListener' );
		const clickSpy = jest.spyOn( btn, 'click' );

		inst.currentForm = { formElement: container, submitButtonElement: btn };

		inst.submit();

		expect( btn.disabled ).toBe( false );
		expect( btn.dataset.hCaptchaDisabled ).toBeUndefined();
		expect( remSpy ).toHaveBeenCalledWith( 'click', inst.validate, true );
		expect( clickSpy ).toHaveBeenCalled();
		expect( inst.validate ).not.toHaveBeenCalled();

		btn.click();
		expect( inst.validate ).toHaveBeenCalledTimes( 1 );

		// Cleanup
		document.body.removeChild( container );
	} );

	test( 'does not early-return for ajax button even when marked as hCaptcha-disabled', () => {
		const container = document.createElement( 'div' );
		const btn = document.createElement( 'button' );
		btn.setAttribute( 'type', 'button' );
		btn.dataset.hCaptchaDisabled = '1';
		container.appendChild( btn );
		document.body.appendChild( container );

		const remSpy = jest.spyOn( btn, 'removeEventListener' );
		const clickSpy = jest.spyOn( btn, 'click' ).mockImplementation( () => {
		} );

		inst.currentForm = { formElement: container, submitButtonElement: btn };

		inst.submit();

		expect( remSpy ).toHaveBeenCalledWith( 'click', inst.validate, true );
		expect( clickSpy ).toHaveBeenCalled();
		expect( btn.dataset.hCaptchaDisabled ).toBe( '1' );
		expect( btn.disabled ).toBe( false );

		document.body.removeChild( container );
	} );

	test( 'uses form.requestSubmit when available', () => {
		const form = document.createElement( 'form' );
		const btn = document.createElement( 'button' );
		btn.setAttribute( 'type', 'submit' );
		form.appendChild( btn );
		document.body.appendChild( form );

		const reqSpy = jest.fn();
		form.requestSubmit = reqSpy; // available
		const submitSpy = jest.spyOn( form, 'submit' ); // should not be used
		const remSpy = jest.spyOn( btn, 'removeEventListener' ); // should not be used in this branch
		const clickSpy = jest.spyOn( btn, 'click' ); // should not be used in this branch

		inst.currentForm = { formElement: form, submitButtonElement: btn };

		// Ensure isAjaxSubmitButton returns false to take the normal path
		const ajaxSpy = jest.spyOn( inst, 'isAjaxSubmitButton' ).mockReturnValue( false );

		inst.submit();

		// For regular form path requestSubmit should be used
		expect( ajaxSpy ).toHaveBeenCalledWith( btn );
		expect( reqSpy ).toHaveBeenCalledWith( btn );
		expect( submitSpy ).not.toHaveBeenCalled();
		expect( remSpy ).not.toHaveBeenCalled();
		expect( clickSpy ).not.toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );

	test( 'falls back to submit button click when requestSubmit is not available', () => {
		const form = document.createElement( 'form' );
		const btn = document.createElement( 'button' );
		btn.setAttribute( 'type', 'submit' );
		form.appendChild( btn );
		document.body.appendChild( form );

		// Ensure no requestSubmit: shadow prototype with undefined
		Object.defineProperty( form, 'requestSubmit', { value: undefined } );
		const formSubmitSpy = jest.spyOn( form, 'submit' ).mockImplementation( () => {
		} );
		const remSpy = jest.spyOn( btn, 'removeEventListener' );
		const clickSpy = jest.spyOn( btn, 'click' ).mockImplementation( () => {
		} );

		inst.currentForm = { formElement: form, submitButtonElement: btn };

		// Force a normal path
		jest.spyOn( inst, 'isAjaxSubmitButton' ).mockReturnValue( false );

		inst.submit();

		expect( formSubmitSpy ).not.toHaveBeenCalled();
		expect( remSpy ).toHaveBeenCalledWith( 'click', inst.validate, true );
		expect( clickSpy ).toHaveBeenCalled();

		// Cleanup
		document.body.removeChild( form );
	} );
} );

// addFSTToken tests
describe( 'addFSTToken', () => {
	let inst;

	beforeEach( () => {
		inst = new HCaptcha();
	} );

	test( 'returns early when formElement is null/undefined', () => {
		expect( () => inst.addFSTToken( null ) ).not.toThrow();
		expect( () => inst.addFSTToken( undefined ) ).not.toThrow();
	} );

	test( 'creates hidden token and inserts it as the first child when form has children', () => {
		const form = document.createElement( 'form' );
		const a = document.createElement( 'input' );

		a.name = 'a';

		const b = document.createElement( 'input' );

		b.name = 'b';

		form.appendChild( a );
		form.appendChild( b );
		document.body.appendChild( form );

		inst.addFSTToken( form );

		const token = form.querySelector( 'input[type="hidden"][name="hcap_fst_token"]' );
		expect( token ).toBeTruthy();
		expect( form.firstChild ).toBe( token );
		expect( token.type ).toBe( 'hidden' );
		expect( token.name ).toBe( 'hcap_fst_token' );

		document.body.removeChild( form );
	} );

	test( 'creates and appends token when form is empty', () => {
		const form = document.createElement( 'form' );
		document.body.appendChild( form );

		inst.addFSTToken( form );

		const token = form.querySelector( 'input[type="hidden"][name="hcap_fst_token"]' );
		expect( token ).toBeTruthy();
		expect( form.firstChild ).toBe( token );
		expect( form.children.length ).toBe( 1 );

		document.body.removeChild( form );
	} );

	test( 'reuses existing token and moves it to the first position if not already first', () => {
		const form = document.createElement( 'form' );
		const x = document.createElement( 'input' );

		x.name = 'x';

		const token = document.createElement( 'input' );

		token.type = 'hidden';
		token.name = 'hcap_fst_token';

		const y = document.createElement( 'input' );

		y.name = 'y';

		form.appendChild( x );
		form.appendChild( y );
		form.appendChild( token );
		document.body.appendChild( form );

		inst.addFSTToken( form );

		const tokens = form.querySelectorAll( 'input[name="hcap_fst_token"]' );
		expect( tokens.length ).toBe( 1 );
		expect( form.firstChild ).toBe( token );

		document.body.removeChild( form );
	} );

	test( 'idempotent when token already first: no duplication and position unchanged', () => {
		const form = document.createElement( 'form' );
		const token = document.createElement( 'input' );

		token.type = 'hidden';
		token.name = 'hcap_fst_token';

		const other = document.createElement( 'input' );

		other.name = 'other';

		form.appendChild( token );
		form.appendChild( other );
		document.body.appendChild( form );

		inst.addFSTToken( form );

		const tokens = form.querySelectorAll( 'input[name="hcap_fst_token"]' );
		expect( tokens.length ).toBe( 1 );
		expect( form.firstChild ).toBe( token );
		expect( form.children[ 1 ] ).toBe( other );

		document.body.removeChild( form );
	} );

	test( 'inserts before a non-element firstChild (e.g., text node) using insertBefore', () => {
		const form = document.createElement( 'form' );
		const textNode = document.createTextNode( ' some text ' );
		const after = document.createElement( 'input' );

		after.name = 'after';

		form.appendChild( textNode );
		form.appendChild( after );
		document.body.appendChild( form );

		inst.addFSTToken( form );

		const token = form.querySelector( 'input[type="hidden"][name="hcap_fst_token"]' );
		expect( token ).toBeTruthy();
		// Token should become the firstChild, before the text node
		expect( form.firstChild ).toBe( token );
		expect( form.childNodes[ 1 ] ).toBe( textNode );
		expect( form.childNodes[ 2 ] ).toBe( after );

		document.body.removeChild( form );
	} );
} );
