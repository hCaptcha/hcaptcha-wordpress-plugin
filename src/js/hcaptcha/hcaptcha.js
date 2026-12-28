/**
 * @file class HCaptcha.
 */

/* global hcaptcha, HCaptchaMainObject */

import { getFormOwner, getFormSelector, getSubmitButtonSelector } from './form-selector';
import { deferBinding } from './interactivity';

const darkModeQuery = '(prefers-color-scheme: dark)';

/**
 * @param form.submitButtonElement
 */

/**
 * Class hCaptcha.
 */
class HCaptcha {
	constructor() {
		this.formBindings = new WeakMap();
		this.pendingForms = new WeakMap();
		this.params = null;
		this.observingDarkMode = false;
		this.autoThemeWidgets = new WeakSet();
		this.observingPasswordManagers = false;
		this.darkElement = null;
		this.darkClass = null;
		this.callback = this.callback.bind( this );
		this.validate = this.validate.bind( this );
	}

	/**
	 * Generate random id.
	 *
	 * @return {string} Random id.
	 */
	generateID() {
		const s4 = () => {
			return Math.floor( ( 1 + Math.random() ) * 0x10000 )
				.toString( 16 )
				.substring( 1 );
		};

		return s4() + '-' + s4() + '-' + s4() + '-' + s4();
	}

	/**
	 * List connected forms without retaining detached forms or their buttons.
	 *
	 * @return {Object[]} Current form bindings.
	 */
	get foundForms() {
		return Array.from( document.querySelectorAll( '[data-h-captcha-id]' ), ( el ) => this.formBindings.get( el ) ).filter( Boolean );
	}

	/**
	 * Get found form by id.
	 *
	 * @param {string} id hCaptcha id.
	 *
	 * @return {Object|null} Form data.
	 */
	getFoundFormById( id ) {
		return this.foundForms.find( ( form ) => id === form.hCaptchaId ) ?? null;
	}

	/**
	 * Get hCaptcha widget id.
	 *
	 * @param {HTMLDivElement} el Form element.
	 *
	 * @return {string} Widget id.
	 */
	getWidgetId( el ) {
		if ( el === undefined ) {
			return '';
		}

		const form = this.formBindings.get( el.closest( this.formSelector ) );

		return form?.widgetId ?? '';
	}

	/**
	 * Get hCaptcha widget id.
	 *
	 * @param {HTMLDivElement} el Form element.
	 */
	reset( el ) {
		const widgetId = this.getWidgetId( el );

		if ( ! widgetId ) {
			return;
		}

		hcaptcha.reset( widgetId );
	}

	/**
	 * Check if the child is the same or a descendant of the parent.
	 *
	 * @param {HTMLDivElement} parent Parent element.
	 * @param {HTMLDivElement} child  Child element.
	 * @return {boolean} Whether child is the same or a descendant of the parent.
	 */
	isSameOrDescendant( parent, child ) {
		let node = child;
		while ( node ) {
			if ( node === parent ) {
				return true;
			}

			node = node.parentElement;
		}

		return false;
	}

	/**
	 * Set the current form.
	 *
	 * @param {CustomEvent} event Event.
	 * @return {Object|undefined} Currently processing form.
	 */
	getCurrentForm( event ) {
		/**
		 * @type {HTMLElement}
		 */
		const currentTarget = event.currentTarget;

		/**
		 * @type {HTMLFormElement} formElement
		 */
		const formElement = getFormOwner( currentTarget, this.formSelector );

		/**
		 * @type {{submitButtonElement: HTMLElement, widgetId: string}|null}
		 */
		const form = this.formBindings.get( formElement );

		const submitButtonElement = form?.submitButtonElement;
		const widgetId = form?.widgetId;

		if (
			! widgetId ||
			! this.isSameOrDescendant( submitButtonElement, event.target )
		) {
			return undefined;
		}

		event.preventDefault();
		event.stopPropagation();

		return { formElement, submitButtonElement, widgetId };
	}

	/**
	 * Validate hCaptcha widget.
	 *
	 * @param {CustomEvent} event Event.
	 */
	validate( event ) {
		this.currentForm = this.getCurrentForm( event );

		if ( ! this.currentForm ) {
			return;
		}

		const { currentForm } = this;
		const { formElement, submitButtonElement, widgetId } = currentForm;
		if ( event instanceof MouseEvent ) {
			currentForm.click = event;
		}

		// A theme can disable the clicked button at once to prevent repeated clicks. It does not cancel the submission.
		setTimeout( () => {
			currentForm.disabledByClick = submitButtonElement.disabled;
		}, 100 );

		const widget = formElement.querySelector( '.h-captcha:not(.hcaptcha-widget-id):not([data-hcap-cf7apps])' );
		if ( widget ) {
			this.pendingForms.set( widget, this.currentForm );
		}

		/**
		 * @type {HTMLTextAreaElement}
		 */
		const response = formElement.querySelector( this.responseSelector );
		const token = response ? response.value : '';

		// Do not execute hCaptcha twice.
		if ( token === '' ) {
			hcaptcha.execute( widgetId, { async: false } );
		} else {
			this.callback( token, widget );
		}
	}

	isValidated() {
		return this.currentForm !== undefined;
	}

	/**
	 * Get forms for a single widget or a page-wide binding.
	 *
	 * @param {HTMLElement|null} widget The widget being connected.
	 * @return {Element[]} Forms.
	 */
	getForms( widget = null ) {
		if ( widget instanceof HTMLElement ) {
			const form = widget.isConnected && widget.closest( this.formSelector );

			return form ? [ form ] : [];
		}

		return [ ...document.querySelectorAll( this.formSelector ) ];
	}

	/**
	 * Get params.
	 *
	 * @return {Object} Params.
	 */
	getParams() {
		if ( this.params !== null ) {
			return this.params;
		}

		let params;

		try {
			params = JSON.parse( wp.hooks.applyFilters( 'hcaptcha.params', HCaptchaMainObject?.params ?? '' ) );
		} catch {
			params = {};
		}

		params.callback = this.callback;

		return params;
	}

	/**
	 * Set params.
	 *
	 * @param {Object} params Params.
	 */
	setParams( params ) {
		this.params = params;
	}

	/**
	 * Set darkElement and darkClass.
	 */
	setDarkData() {
		let darkData = {
			'twenty-twenty-one': {
				// The Twenty Twenty-One theme.
				darkStyleId: 'twenty-twenty-one-style-css',
				darkElement: document.body,
				darkClass: 'is-dark-theme',
			},
			'wp-dark-mode': {
				// WP Dark Mode plugin.
				darkStyleId: document.getElementById( 'wp-dark-mode-css' ) ? 'wp-dark-mode-css' : 'wp-dark-mode-frontend-css',
				darkElement: document.documentElement,
				darkClass: 'wp-dark-mode-active',
			},
			'droit-dark-mode': {
				// Droit Dark Mode plugin.
				darkStyleId: 'dtdr-public-inline-css',
				darkElement: document.documentElement,
				darkClass: 'drdt-dark-mode',
			},
		};

		darkData = wp.hooks.applyFilters( 'hcaptcha.darkData', darkData );

		const providers = Object.values( darkData ).filter( ( datum ) => document.getElementById( datum.darkStyleId ) );
		// Twenty Twenty-One loads its stylesheet even when its dark mode switch is disabled.
		const provider = document.getElementById( 'dark-mode-toggler' )
			? providers[ 0 ]
			: providers.find( ( datum ) => datum !== darkData[ 'twenty-twenty-one' ] ) || providers[ 0 ];

		if ( provider ) {
			this.darkElement = provider.darkElement;
			this.darkClass = provider.darkClass;
		}
	}

	/**
	 * Observe dark mode changes and apply the auto theme.
	 *
	 * @param {string|Object} [theme] Resolved theme of the current widget.
	 */
	observeDarkMode( theme ) {
		let scheduledRebind = false;

		if ( this.observingDarkMode || ( theme ?? this.getParams().theme ) !== 'auto' ) {
			return;
		}

		const refreshTheme = () => {
			if ( scheduledRebind ) {
				return;
			}

			scheduledRebind = true;
			requestAnimationFrame( () => {
				scheduledRebind = false;
				this.bindEvents( null, true );
			} );
		};

		const observerCallback = ( mutationList ) => {
			let darkClassToggled = false;

			for ( const mutation of mutationList ) {
				let oldClasses = mutation.oldValue;
				let newClasses = this.darkElement.getAttribute( 'class' );

				oldClasses = oldClasses ? oldClasses.split( ' ' ) : [];
				newClasses = newClasses ? newClasses.split( ' ' ) : [];

				const diff = newClasses
					.filter( ( item ) => ! oldClasses.includes( item ) )
					.concat( oldClasses.filter( ( item ) => ! newClasses.includes( item ) ) );

				if ( diff.includes( this.darkClass ) ) {
					darkClassToggled = true;
				}
			}

			if ( darkClassToggled ) {
				refreshTheme();
			}
		};

		this.setDarkData();

		// Add an observer if there is a known dark mode provider.
		if ( this.darkElement && this.darkClass ) {
			const config = {
				attributes: true,
				attributeOldValue: true,
			};
			const observer = new MutationObserver( observerCallback );

			observer.observe( this.darkElement, config );
			this.observingDarkMode = true;
			return;
		}

		const media = window.matchMedia?.( darkModeQuery );
		if ( media?.addEventListener ) {
			media.addEventListener( 'change', refreshTheme );
			this.observingDarkMode = true;
		} else if ( media?.addListener ) {
			media.addListener( refreshTheme );
			this.observingDarkMode = true;
		}
	}

	/**
	 * Observe password managers.
	 */
	observePasswordManagers() {
		if ( this.observingPasswordManagers ) {
			return;
		}

		this.observingPasswordManagers = true;

		let isProcessing = false;

		const observer = new MutationObserver( ( mutations ) => {
			if ( isProcessing ) {
				return;
			}

			isProcessing = true;

			requestAnimationFrame( () => {
				for ( const mutation of mutations ) {
					if ( ! ( mutation.type === 'childList' ) ) {
						continue;
					}

					const el1Pass = document.querySelector( 'com-1password-button' );
					const elLastPass = document.querySelector( 'div[data-lastpass-icon-root]' );

					if ( ! el1Pass && ! elLastPass ) {
						continue;
					}

					observer.disconnect(); // Stop observer after a password manager element was found.

					document.querySelectorAll( '[data-h-captcha-id]' ).forEach( ( formElement ) => {
						const submitButtonElement = this.formBindings.get( formElement )?.submitButtonElement;

						if ( ! submitButtonElement ) {
							return;
						}

						/**
						 * @type {HTMLElement}
						 */
						const hcaptchaElement = formElement.querySelector( '.h-captcha' );

						if ( ! hcaptchaElement ) {
							return;
						}

						const dataset = hcaptchaElement.dataset;

						if ( dataset.size === 'invisible' || dataset.force === 'true' ) {
							// Do not add the event listener again.
							return;
						}

						hcaptchaElement.dataset.force = 'true';

						submitButtonElement.addEventListener( 'click', this.validate, true );
					} );

					break;
				}

				isProcessing = false;
			} );
		} );

		observer.observe( document.body, { childList: true, subtree: true } );
	}

	/**
	 * Get widget by token.
	 *
	 * @param {string} token Token.
	 *
	 * @return {HTMLDivElement} Widget.
	 */
	getWidgetByToken( token ) {
		const responses = document.querySelectorAll( this.responseSelector );

		const response = [ ...responses ].find( ( el ) => {
			return el.value === token;
		} );

		return response ? response.closest( '.h-captcha' ) : null;
	}

	/**
	 * Called when the user submits a successful response.
	 *
	 * @param {string}      token  The h-captcha-response token.
	 * @param {HTMLElement} widget The widget that completed the challenge.
	 */
	callback( token, widget ) {
		const pending = widget ? this.pendingForms.get( widget ) : this.currentForm;
		if ( widget ) {
			this.pendingForms.delete( widget );
		}
		document.dispatchEvent(
			new CustomEvent( 'hCaptchaSubmitted', {
				detail: { token },
			} ),
		);

		if ( widget ) {
			if ( ! pending || ! widget.isConnected || ! pending.formElement.contains( widget ) ) {
				return;
			}
			this.currentForm = pending;
		}

		const params = this.getParams();
		const hcaptchaElement = widget ?? this.getWidgetByToken( token );
		const force = hcaptchaElement ? hcaptchaElement.dataset.force : null;

		if (
			( hcaptchaElement?.dataset.size ?? params.size ) === 'invisible' ||

			// Prevent form submit when hCaptcha widget was manually solved.
			( force === 'true' && this.isValidated() )
		) {
			this.submit();
		}
	}

	/**
	 * Run a named callback without replacing the plugin's internal callback.
	 *
	 * @param {string|function(...unknown): void} callback     Callback or its name.
	 * @param {...unknown}                        callbackArgs Callback arguments.
	 */
	runCallback( callback, ...callbackArgs ) {
		if ( typeof callback === 'function' ) {
			callback( ...callbackArgs );

			return;
		}

		if ( typeof callback !== 'string' || ! callback ) {
			return;
		}

		const path = callback.split( '.' );
		let context = window;

		if ( path[ 0 ] === 'window' ) {
			path.shift();
		}

		for ( const property of path.slice( 0, -1 ) ) {
			context = context?.[ property ];

			if ( ! context ) {
				return;
			}
		}

		const method = path[ path.length - 1 ];
		const namedCallback = context?.[ method ];

		if ( typeof namedCallback === 'function' ) {
			namedCallback.apply( context, callbackArgs );
		}
	}

	/**
	 * Get documented render parameters defined on a widget element.
	 *
	 * @param {HTMLDivElement} hcaptchaElement hCaptcha element.
	 *
	 * @return {Object<string, string>} Widget rendering parameters.
	 */
	getWidgetParams( hcaptchaElement ) {
		const dataset = hcaptchaElement.dataset;
		const paramNames = {
			sitekey: 'sitekey',
			hl: 'hl',
			tabindex: 'tabindex',
			expiredCallback: 'expired-callback',
			chalexpiredCallback: 'chalexpired-callback',
			openCallback: 'open-callback',
			closeCallback: 'close-callback',
			errorCallback: 'error-callback',
			orientation: 'orientation',
		};
		const params = {};

		for ( const [ datasetName, paramName ] of Object.entries( paramNames ) ) {
			if ( dataset[ datasetName ] !== undefined && dataset[ datasetName ] !== '' ) {
				params[ paramName ] = dataset[ datasetName ];
			}
		}

		return params;
	}

	/**
	 * Apply auto theme.
	 *
	 * @param {Object} params Params.
	 *
	 * @return {Object} Params.
	 */
	applyAutoTheme( params ) {
		if ( params.theme !== 'auto' ) {
			return params;
		}

		params.theme = 'light';

		if ( ! this.darkElement ) {
			params.theme = window.matchMedia?.( darkModeQuery )?.matches ? 'dark' : 'light';

			return params;
		}

		let targetClass = this.darkElement.getAttribute( 'class' );
		targetClass = targetClass ? targetClass : '';

		if ( targetClass.includes( this.darkClass ) ) {
			params.theme = 'dark';
		}

		return params;
	}

	/**
	 * Render hCaptcha explicitly.
	 *
	 * @param {HTMLDivElement} hcaptchaElement hCaptcha element.
	 *
	 * @return {string} Widget ID.
	 */
	render( hcaptchaElement ) {
		this.observePasswordManagers();

		let globalParams = { ...this.getParams(), ...this.getWidgetParams( hcaptchaElement ) };
		const widgetCallback = hcaptchaElement.dataset.callback;

		if ( globalParams.callback === this.callback ) {
			globalParams.callback = ( token ) => this.callback( token, hcaptchaElement );
		}

		if ( widgetCallback ) {
			const pluginCallback = globalParams.callback;

			globalParams.callback = ( ...callbackArgs ) => {
				this.runCallback( pluginCallback, ...callbackArgs );
				this.runCallback( widgetCallback, ...callbackArgs );
			};
		}

		// The visitor who leaves the challenge cancels the submission. The next response can be for another action.
		for ( const name of [ 'close-callback', 'chalexpired-callback' ] ) {
			const leaveCallback = globalParams[ name ];

			globalParams[ name ] = ( ...callbackArgs ) => {
				this.pendingForms.delete( hcaptchaElement );
				this.runCallback( leaveCallback, ...callbackArgs );
			};
		}

		// Do not overwrite a custom theme.
		if ( typeof globalParams.theme === 'object' ) {
			// noinspection JSUnresolvedReference
			const bg = globalParams?.theme?.component?.checkbox?.main?.fill ?? '';

			if ( bg ) {
				hcaptchaElement.dataset.theme = 'custom';
			}
		} else {
			globalParams.theme = hcaptchaElement.dataset.theme || globalParams.theme;
		}

		if ( globalParams.theme === 'auto' ) {
			this.autoThemeWidgets.add( hcaptchaElement );
		} else {
			this.autoThemeWidgets.delete( hcaptchaElement );
		}

		this.observeDarkMode( globalParams.theme );
		globalParams.size = hcaptchaElement.dataset.size;
		globalParams = this.applyAutoTheme( globalParams );
		globalParams = wp.hooks.applyFilters( 'hcaptcha.renderParams', globalParams, hcaptchaElement );

		return hcaptcha.render( hcaptchaElement, globalParams );
	}

	/**
	 * Move honeypot input to a random position among visible inputs in the form.
	 *
	 * @param {HTMLElement} formElement Form element.
	 */
	moveHP( formElement ) {
		// Guard: valid element and move only once per form lifecycle (prevent reentrancy).
		if ( ! formElement || formElement?.dataset?.hpMoved === '1' ) {
			return;
		}

		// Mark as moved early to avoid recursive re-entry via DOM observers.
		formElement.dataset.hpMoved = '1';

		const hpInput = formElement.querySelector( 'input[id^="hcap_hp_"]' );

		if ( ! hpInput ) {
			return;
		}

		const candidates = [ ...formElement.querySelectorAll( 'input,select,textarea,button' ) ]
			// Do not insert inside .h-captcha element - it may be re-rendered later.
			// Do not insert before hidden inputs and submit buttons. They may be re-rendered later.
			.filter(
				( el ) => el !== hpInput && el.type !== 'hidden' && el.type !== 'submit' && ! el.closest( '.h-captcha' ),
			);
		const inputs = wp.hooks.applyFilters( 'hcaptcha.honeypotInputs', candidates, formElement );

		if ( ! inputs.length ) {
			return;
		}

		// Choose a random reference position.
		const idx = Math.floor( Math.random() * inputs.length );
		const control = inputs[ idx ];
		const label = control?.closest?.( 'label' );
		const ref = label && formElement.contains( label ) ? label : control;

		if ( ! ( ref && ref.parentNode ) ) {
			return;
		}

		ref.parentNode.insertBefore( hpInput, ref );
	}

	addFSTToken( formElement ) {
		if ( ! formElement ) {
			return;
		}

		const name = 'hcap_fst_token';

		// Find or create input.
		let input = formElement.querySelector( `input[type="hidden"][name="${ name }"]` );

		if ( ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
		}

		// Insert input.
		if ( formElement.firstChild ) {
			formElement.insertBefore( input, formElement.firstChild );
		} else {
			formElement.appendChild( input );
		}
	}

	/**
	 * Bind events on forms containing hCaptcha.
	 *
	 * @param {HTMLElement|null} el            Element.
	 * @param {boolean}          autoThemeOnly Only refresh widgets following the current theme.
	 */
	bindEvents( el = null, autoThemeOnly = false ) {
		this.formSelector = getFormSelector();
		this.submitButtonSelector = getSubmitButtonSelector();
		this.responseSelector = 'textarea[name="h-captcha-response"]';

		this.getForms( el ).map( ( formElement ) => {
			const hcaptchaElement = formElement.querySelector( '.h-captcha:not([data-hcap-cf7apps])' );

			// Ignore forms not having hcaptcha.
			if ( null === hcaptchaElement || hcaptchaElement.closest( this.formSelector ) !== formElement ) {
				return formElement;
			}

			if ( ( el instanceof HTMLElement ) && ( el !== hcaptchaElement ) ) {
				return formElement;
			}

			if ( autoThemeOnly && ! this.autoThemeWidgets.has( hcaptchaElement ) ) {
				return formElement;
			}

			// Do not deal with skipped hCaptcha.
			if ( hcaptchaElement.classList.contains( 'hcaptcha-widget-id' ) ) {
				return formElement;
			}

			// A page-wide rebind can run while other forms are still hydrating.
			if ( deferBinding( hcaptchaElement ) ) {
				return formElement;
			}

			this.moveHP( formElement );
			this.addFSTToken( formElement );

			// Render or re-render.
			hcaptchaElement.innerHTML = '';

			const hCaptchaId = this.generateID();
			const defaultSubmitButton = Array.from( formElement.querySelectorAll( this.submitButtonSelector ) )
				.find( ( control ) => ! control.hasAttribute( 'form' ) || ( control.form ?? formElement ) === formElement ) ??
				Array.from( formElement.elements ?? [] ).find( ( control ) => control.matches( this.submitButtonSelector ) );
			const submitButtonElement = wp.hooks.applyFilters( 'hcaptcha.submitButton', defaultSubmitButton, formElement );
			const widgetId = this.render( hcaptchaElement );
			formElement.dataset.hCaptchaId = hCaptchaId;

			const previous = this.formBindings.get( formElement );
			this.formBindings.set( formElement, { hCaptchaId, submitButtonElement: previous?.submitButtonElement, widgetId } );
			this.bindSubmitButton( formElement, submitButtonElement, hcaptchaElement );

			return formElement;
		}, this );
	}

	/**
	 * Update a changing submit button without rendering the widget again.
	 *
	 * @param {Element}      formElement         Form containing the widget.
	 * @param {Element|null} submitButtonElement Current submit button, if present.
	 * @param {Element}      widget              Bound widget.
	 */
	bindSubmitButton( formElement, submitButtonElement, widget ) {
		const record = this.formBindings.get( formElement );
		if ( ! record ) {
			return;
		}

		record.submitButtonElement?.removeEventListener( 'click', this.validate, true );
		record.submitButtonElement = submitButtonElement;
		if ( ! submitButtonElement ) {
			return;
		}

		if ( submitButtonElement.dataset.hCaptchaDisabled === '1' ) {
			submitButtonElement.dataset.hCaptchaDisabled = '0';
			submitButtonElement.disabled = false;
		}

		if ( widget.dataset.size === 'invisible' || widget.dataset.force === 'true' ) {
			submitButtonElement.addEventListener( 'click', this.validate, true );
		}
	}

	/**
	 * Whether submitButtonElement is an ajax submit button.
	 *
	 * @param {Object} submitButtonElement Element to check.
	 *
	 * @return {boolean} Ajax submit button status.
	 */
	isAjaxSubmitButton( submitButtonElement ) {
		// In a form, a button without a type is a native submitter.
		const type = submitButtonElement.form ? submitButtonElement.type : submitButtonElement.getAttribute( 'type' );
		const isAjaxSubmitButton = 'submit' !== type?.toLowerCase();
		return wp.hooks.applyFilters( 'hcaptcha.ajaxSubmitButton', isAjaxSubmitButton, submitButtonElement );
	}

	/**
	 * Submit a form containing hCaptcha.
	 */
	submit() {
		if ( ! this.currentForm ) {
			return;
		}

		const currentForm = this.currentForm;
		const { formElement, submitButtonElement } = currentForm;

		if ( window.hCaptchaFST && formElement.querySelector( '[name="hcap_fst_token"]' ) ) {
			return window.hCaptchaFST.runWhenReady(
				formElement,
				() => this.submitForm( currentForm ),
				submitButtonElement,
			);
		}

		this.submitForm( currentForm );
	}

	/**
	 * Resume submission with the form selected before waiting for its timing token.
	 *
	 * @param {Object} currentForm Form being submitted.
	 */
	submitForm( currentForm ) {
		const { formElement } = currentForm;
		let { submitButtonElement } = currentForm;

		if ( currentForm.widgetId && ! submitButtonElement.isConnected ) {
			const record = this.formBindings.get( formElement );
			if ( ! formElement.isConnected || record?.widgetId !== currentForm.widgetId ) {
				return;
			}

			// form.elements includes buttons associated through an explicit form attribute.
			const controls = formElement.elements ?? formElement.querySelectorAll( this.submitButtonSelector );
			const matches = [ ...controls ].filter( ( control ) => control.isEqualNode( submitButtonElement ) );
			if ( matches.length !== 1 ) {
				return;
			}

			submitButtonElement = matches[ 0 ];
			record.submitButtonElement = submitButtonElement;
			submitButtonElement.addEventListener( 'click', this.validate, true );
		}

		if ( currentForm.widgetId && getFormOwner( submitButtonElement, this.formSelector ) !== formElement ) {
			return;
		}

		if ( currentForm.disabledByClick ) {
			submitButtonElement.disabled = false;
		}

		if ( submitButtonElement.matches( ':disabled' ) ) {
			return;
		}

		if (
			'form' !== formElement.tagName.toLowerCase() ||
			this.isAjaxSubmitButton( submitButtonElement )
		) {
			submitButtonElement.removeEventListener( 'click', this.validate, true );
			try {
				if ( currentForm.click?.eventPhase ) {
					// The browser suppresses a nested click() while the first click is in progress.
					submitButtonElement.dispatchEvent( new MouseEvent( 'click', currentForm.click ) );
				} else {
					submitButtonElement.click();
				}
			} finally {
				// AJAX adapters can reset the widget and reuse the button after a failed request.
				submitButtonElement.addEventListener( 'click', this.validate, true );
			}

			// Do not manipulate with the disabled status. It may prevent sending the submitter.
			// Ajax buttons are usually disabled after submission by the relevant plugins.
			return;
		}

		if ( currentForm.click || formElement.requestSubmit ) {
			if ( ! currentForm.click && ! formElement.noValidate && ! submitButtonElement.formNoValidate && ! formElement.reportValidity() ) {
				return;
			}

			let submission;
			const capture = ( event ) => {
				submission = event;
			};
			formElement.addEventListener( 'submit', capture, true );
			try {
				if ( currentForm.click ) {
					// dispatchEvent also works inside a synchronous button.click() for a solved Force widget.
					submitButtonElement.removeEventListener( 'click', this.validate, true );
					try {
						submitButtonElement.dispatchEvent( new MouseEvent( 'click', {
							bubbles: true,
							cancelable: true,
							composed: true,
							view: window,
							ctrlKey: currentForm.click.ctrlKey,
							shiftKey: currentForm.click.shiftKey,
							metaKey: currentForm.click.metaKey,
							altKey: currentForm.click.altKey,
						} ) );
					} finally {
						submitButtonElement.addEventListener( 'click', this.validate, true );
					}
				} else {
					formElement.requestSubmit( submitButtonElement );
				}
			} finally {
				formElement.removeEventListener( 'submit', capture, true );
			}

			if ( ! submission || submission.defaultPrevented ) {
				return;
			}
		} else {
			// Legacy fallback: click the submitter to preserve its name/value in POST.
			submitButtonElement.removeEventListener( 'click', this.validate, true );
			try {
				submitButtonElement.click();
			} finally {
				submitButtonElement.addEventListener( 'click', this.validate, true );
			}

			// Do not manipulate with the disabled status. It may prevent sending the submitter.
			return;
		}

		// Disable only after an uncancelled native submission includes the submitter.
		submitButtonElement.disabled = true;
		submitButtonElement.dataset.hCaptchaDisabled = '1';
	}
}

window.HCaptchaMainObject = window.HCaptchaMainObject || {};

export default HCaptcha;
