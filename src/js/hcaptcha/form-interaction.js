import { getFormSelector } from './form-selector';

/**
 * Load the hCaptcha API after interaction with a protected form.
 */
class FormInteraction {
	/**
	 * @param {string} eventName Event dispatched to load the hCaptcha API.
	 */
	constructor( eventName ) {
		this.eventName = eventName;
		this.listening = false;
		this.keyboardNavigation = false;

		this.handleFocusIn = this.handleFocusIn.bind( this );
		this.handleKeyDown = this.handleKeyDown.bind( this );
		this.handleKeyUp = this.handleKeyUp.bind( this );
		this.handleActivation = this.handleActivation.bind( this );
		this.handleFrameLoad = this.handleFrameLoad.bind( this );
	}

	/**
	 * Start listening for form interaction.
	 *
	 * @return {void}
	 */
	init() {
		if ( ! this.eventName || this.listening ) {
			return;
		}

		this.listening = true;
		this.controller = new AbortController();
		this.listenForInteraction( document );

		document.addEventListener( 'load', this.handleFrameLoad, { capture: true, signal: this.controller.signal } );
		document.querySelectorAll( 'iframe' ).forEach( ( frame ) => this.listenInFrame( frame ) );
	}

	/**
	 * Listen in a document. Events inside an iframe do not bubble to its parent.
	 *
	 * @param {Document} targetDocument Document receiving interaction events.
	 */
	listenForInteraction( targetDocument ) {
		const options = { capture: true, signal: this.controller.signal };

		targetDocument.addEventListener( 'focusin', this.handleFocusIn, options );
		targetDocument.addEventListener( 'keydown', this.handleKeyDown, options );
		targetDocument.addEventListener( 'keyup', this.handleKeyUp, options );
		targetDocument.addEventListener( 'pointerdown', this.handleActivation, { ...options, passive: true } );
		targetDocument.addEventListener( 'mousedown', this.handleActivation, { ...options, passive: true } );
		targetDocument.addEventListener( 'pointerup', this.handleActivation, { ...options, passive: true } );
		targetDocument.addEventListener( 'click', this.handleActivation, options );
	}

	/**
	 * Observe same-origin editor documents, including ones inserted or reloaded by AJAX.
	 *
	 * @param {Event} event Load event.
	 */
	handleFrameLoad( event ) {
		if ( event.target instanceof HTMLIFrameElement ) {
			this.listenInFrame( event.target );
		}
	}

	/**
	 * Observe an editor in a form.
	 *
	 * @param {HTMLIFrameElement} frame Iframe element.
	 */
	listenInFrame( frame ) {
		if ( frame.contentDocument && frame.closest( getFormSelector( true ) ) ) {
			this.listenForInteraction( frame.contentDocument );
		}
	}

	/**
	 * Stop listening for form interaction.
	 *
	 * @return {void}
	 */
	destroy() {
		if ( ! this.listening ) {
			return;
		}

		this.listening = false;
		this.controller.abort();
	}

	/**
	 * Handle pointer interaction and click activation from assistive technology.
	 *
	 * @param {MouseEvent} event Event.
	 *
	 * @return {void}
	 */
	handleActivation( event ) {
		if ( 'click' === event.type && ! event.isTrusted ) {
			return;
		}

		this.loadForEvent( event );
	}

	/**
	 * Handle keyboard interaction and track Tab navigation.
	 *
	 * @param {KeyboardEvent} event Event.
	 *
	 * @return {void}
	 */
	handleKeyDown( event ) {
		this.keyboardNavigation = 'Tab' === event.key;
		this.loadForEvent( event );
	}

	/**
	 * Reset Tab navigation when focus did not enter a protected form.
	 *
	 * @param {KeyboardEvent} event Event.
	 *
	 * @return {void}
	 */
	handleKeyUp( event ) {
		if ( 'Tab' === event.key ) {
			this.keyboardNavigation = false;
		}
	}

	/**
	 * Handle focus caused by Tab navigation.
	 *
	 * Programmatic focus without a preceding Tab key is intentionally ignored.
	 *
	 * @param {FocusEvent} event Event.
	 *
	 * @return {void}
	 */
	handleFocusIn( event ) {
		if ( ! this.keyboardNavigation ) {
			return;
		}

		this.keyboardNavigation = false;
		this.loadForEvent( event );
	}

	/**
	 * Dispatch the API event when the target belongs to a protected form.
	 *
	 * @param {Event} event Interaction event.
	 *
	 * @return {void}
	 */
	loadForEvent( event ) {
		const target = event.currentTarget?.defaultView?.frameElement ?? event.target;

		if ( ! ( target instanceof Element ) ) {
			return;
		}

		if ( ! wp.hooks.applyFilters( 'hcaptcha.formInteraction', true, target ) ) {
			return;
		}

		const formSelector = getFormSelector( true );
		const form = target.closest( formSelector ) ?? target.closest( 'button[form], input[form]' )?.form;

		// The API is shared by every widget, including markup rendered before opt-in or via AJAX.
		const widgets = form?.querySelectorAll( '.h-captcha:not(.hcaptcha-widget-id)' ) ?? [];

		if ( ! Array.from( widgets ).some( ( widget ) => widget.closest( formSelector ) === form ) ) {
			return;
		}

		this.destroy();
		document.dispatchEvent( new CustomEvent( this.eventName ) );
	}
}

export default FormInteraction;
