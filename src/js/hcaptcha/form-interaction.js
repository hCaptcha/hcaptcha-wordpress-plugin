import { getFormOwner, getFormSelector, getSubmitButtonSelector } from './form-selector';
import { needsHydration } from './interactivity';

/**
 * Time to hold a submission while the hCaptcha API loads.
 *
 * After it, the held submission is dropped rather than sent without a token, and the
 * next activation goes ahead, so a stalled API never leaves the form unusable.
 *
 * @type {number}
 */
const LOAD_TIMEOUT = 10000;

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
		this.loading = false;
		this.keyboardNavigation = false;
		this.pending = new Map();
		this.timeout = null;
		this.listeners = [];
		this.frameDocuments = new Map();
		this.frameObserver = null;

		this.handleTimeout = this.handleTimeout.bind( this );
		this.handleScriptError = this.handleScriptError.bind( this );
		this.handleFocusIn = this.handleFocusIn.bind( this );
		this.handleKeyDown = this.handleKeyDown.bind( this );
		this.handleKeyUp = this.handleKeyUp.bind( this );
		this.handleActivation = this.handleActivation.bind( this );
		this.handleSubmit = this.handleSubmit.bind( this );
		this.handleReady = this.handleReady.bind( this );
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
		this.loading = false;
		this.listenForInteraction( document );

		this.addListener( document, 'load', this.handleFrameLoad, { capture: true } );
		this.addListener( document, 'error', this.handleScriptError, { capture: true } );
		this.addListener( document, 'hCaptchaLoaded', this.handleReady );
		document.querySelectorAll( 'iframe' ).forEach( ( frame ) => this.listenInFrame( frame ) );
	}

	/**
	 * Add a listener that destroy() removes.
	 *
	 * Listeners are removed one by one, because browsers without AbortSignal support in
	 * addEventListener() would keep them and go on holding submissions.
	 *
	 * @param {EventTarget}            target  Event target.
	 * @param {string}                 type    Event type.
	 * @param {(event: Event) => void} handler Event handler.
	 * @param {Object}                 options Listener options.
	 */
	addListener( target, type, handler, options = {} ) {
		target.addEventListener( type, handler, options );
		this.listeners.push( [ target, type, handler, options ] );
	}

	/**
	 * Listen in a document. Events inside an iframe do not bubble to its parent.
	 *
	 * @param {Document} targetDocument Document receiving interaction events.
	 */
	listenForInteraction( targetDocument ) {
		const options = { capture: true };

		this.addListener( targetDocument, 'focusin', this.handleFocusIn, options );
		this.addListener( targetDocument, 'keydown', this.handleKeyDown, options );
		this.addListener( targetDocument, 'keyup', this.handleKeyUp, options );
		this.addListener( targetDocument, 'pointerdown', this.handleActivation, { ...options, passive: true } );
		this.addListener( targetDocument, 'mousedown', this.handleActivation, { ...options, passive: true } );
		this.addListener( targetDocument, 'pointerup', this.handleActivation, { ...options, passive: true } );
		this.addListener( targetDocument, 'click', this.handleActivation, options );
		this.addListener( targetDocument, 'submit', this.handleSubmit, options );
		this.addListener( targetDocument, 'reset', ( event ) => this.pending.delete( event.target ), options );
	}

	/**
	 * Observe same-origin editor documents, including ones inserted or reloaded by AJAX.
	 *
	 * @param {Event} event Load event.
	 */
	handleFrameLoad( event ) {
		if ( this.listening && event.target instanceof HTMLIFrameElement ) {
			this.listenInFrame( event.target );
		}
	}

	/**
	 * Observe an editor in a form.
	 *
	 * @param {HTMLIFrameElement} frame Iframe element.
	 */
	listenInFrame( frame ) {
		this.pruneFrames();
		if ( ! frame.contentDocument || this.frameDocuments.has( frame ) || ! frame.closest( getFormSelector( true ) ) ) {
			return;
		}

		this.frameDocuments.set( frame, frame.contentDocument );
		this.listenForInteraction( frame.contentDocument );

		if ( ! this.frameObserver ) {
			this.frameObserver = new MutationObserver( () => this.pruneFrames() );
			this.frameObserver.observe( document, { childList: true, subtree: true } );
		}
	}

	/**
	 * Release editor documents removed from the page or replaced by navigation.
	 */
	pruneFrames() {
		this.frameDocuments.forEach( ( doc, frame ) => {
			if ( frame.isConnected && frame.contentDocument === doc ) {
				return;
			}

			this.frameDocuments.delete( frame );
			this.listeners = this.listeners.filter( ( [ target, type, handler, options ] ) => {
				if ( target !== doc ) {
					return true;
				}

				target.removeEventListener( type, handler, options );
				return false;
			} );
		} );

		if ( ! this.frameDocuments.size ) {
			this.frameObserver?.disconnect();
			this.frameObserver = null;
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
		this.loading = false;
		this.frameObserver?.disconnect();
		this.frameObserver = null;
		this.frameDocuments.clear();
		this.listeners.forEach( ( [ target, type, handler, options ] ) => target.removeEventListener( type, handler, options ) );
		this.listeners = [];
		this.pending.clear();
		clearTimeout( this.timeout );
		this.timeout = null;
	}

	/**
	 * Stop holding submissions when the hCaptcha API is too slow.
	 *
	 * A held submission is not replayed: without a token, the server would reject it.
	 * The next activation goes ahead and gets the widget if the API has loaded by then.
	 */
	handleTimeout() {
		this.destroy();
	}

	/**
	 * Continue held submissions when the hCaptcha API script fails to load.
	 *
	 * The server then answers with its own CAPTCHA error instead of a button that does nothing.
	 *
	 * @param {Event} event Error event.
	 */
	handleScriptError( event ) {
		const script = event.target;

		if ( this.listening && this.loading && script instanceof HTMLScriptElement && script.src.includes( 'hCaptchaOnLoad' ) ) {
			this.handleReady();
		}
	}

	/**
	 * Handle pointer interaction and click activation from assistive technology.
	 *
	 * @param {MouseEvent} event Event.
	 *
	 * @return {void}
	 */
	handleActivation( event ) {
		if ( ! this.listening ) {
			return;
		}

		const button = 'click' === event.type && event.target instanceof Element
			? event.target.closest( getSubmitButtonSelector() + ', button:not([type])' )
			: null;

		if ( 'click' === event.type && ! event.isTrusted && ! button ) {
			return;
		}

		const form = this.getProtectedForm( event );

		if ( ! form ) {
			return;
		}

		if ( button ) {
			if (
				button.form === form && button.type === 'submit' &&
				! wp.hooks.applyFilters( 'hcaptcha.ajaxSubmitButton', false, button ) &&
				! form.noValidate && ! button.formNoValidate && ! form.reportValidity()
			) {
				event.preventDefault();
				this.load();
				return;
			}

			this.defer( event, form, () => {
				if ( button.isConnected && getFormOwner( button, getFormSelector( true ) ) === form ) {
					button.click();
				}
			} );
		}

		this.load();
	}

	/**
	 * Hold native submissions that did not start with a submit control click.
	 *
	 * @param {SubmitEvent} event Submit event.
	 */
	handleSubmit( event ) {
		if ( ! this.listening ) {
			return;
		}

		const form = this.getProtectedForm( event );

		if ( form !== event.target ) {
			return;
		}

		const submitter = event.submitter;
		this.defer( event, form, () => {
			if ( submitter ) {
				if ( submitter.form !== form || submitter.matches( ':disabled' ) || ! [ 'submit', 'image' ].includes( submitter.type ) ) {
					return;
				}

				// Replaying a submit as a click can reopen the theme's confirmation dialog.
				if ( typeof form.requestSubmit === 'function' ) {
					form.requestSubmit( submitter );
				} else {
					submitter.click();
				}
			} else if ( typeof form.requestSubmit === 'function' ) {
				form.requestSubmit();
			} else {
				const fallback = form.ownerDocument.createElement( 'button' );
				fallback.type = 'submit';
				fallback.hidden = true;
				form.append( fallback );
				try {
					fallback.click();
				} finally {
					fallback.remove();
				}
			}
		} );
		this.load();
	}

	/**
	 * Capture one activation per form while the API is loading.
	 *
	 * @param {Event}      event  Activation event.
	 * @param {Element}    form   Protected form.
	 * @param {() => void} resume Activation to replay after binding.
	 */
	defer( event, form, resume ) {
		if ( ! event.cancelable ) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		const previous = this.pending.get( form );
		if ( ! previous || previous.button?.isConnected === false ) {
			const button = event.submitter ?? event.target.closest?.( getSubmitButtonSelector() );
			this.pending.set( form, { button, resume } );
		}
	}

	/**
	 * Replay the first activation when the widget is bound or the SDK failed to load.
	 *
	 * @param {Event} [event] Widget load event, omitted on SDK failure.
	 */
	handleReady( event ) {
		if ( ! this.listening ) {
			return;
		}

		const pending = Array.from( this.pending );

		// A different form may have finished binding first.
		const waiting = ( [ form ] ) => form.isConnected &&
			needsHydration( form.querySelector( '.h-captcha:not(.hcaptcha-widget-id)' ) );

		if ( event && pending.some( waiting ) ) {
			return;
		}

		this.destroy();

		// Wait for pending widget bindings. Separate microtasks keep one failed replay from blocking other forms.
		pending.forEach( ( [ form, { resume } ] ) => {
			queueMicrotask( () => {
				if ( form.isConnected ) {
					resume();
				}
			} );
		} );
	}

	/**
	 * Handle keyboard interaction and track Tab navigation.
	 *
	 * @param {KeyboardEvent} event Event.
	 *
	 * @return {void}
	 */
	handleKeyDown( event ) {
		if ( ! this.listening ) {
			return;
		}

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
		if ( ! this.listening || ! this.keyboardNavigation ) {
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
		if ( this.getProtectedForm( event ) ) {
			this.load();
		}
	}

	/**
	 * Find the widget's owning form for an interaction event.
	 *
	 * @param {Event} event Interaction event.
	 * @return {Element|null} Protected form or container.
	 */
	getProtectedForm( event ) {
		// Map an event from an editor iframe to its frame element. The top document keeps
		// its own target, even when the whole page is shown in a same-origin iframe.
		const frame = event.currentTarget !== document ? event.currentTarget?.defaultView?.frameElement : null;
		const target = frame ?? event.target;

		if ( ! ( target instanceof Element ) ) {
			return null;
		}

		if ( ! wp.hooks.applyFilters( 'hcaptcha.formInteraction', true, target ) ) {
			return null;
		}

		const formSelector = getFormSelector( true );
		const form = getFormOwner( target, formSelector );

		// The API is shared by every widget, including markup rendered before opt-in or via AJAX.
		const widgets = form?.querySelectorAll( '.h-captcha:not(.hcaptcha-widget-id)' ) ?? [];

		return Array.from( widgets ).some( ( widget ) => widget.closest( formSelector ) === form ) ? form : null;
	}

	/** Dispatch the load event once while continuing to guard submission. */
	load() {
		if ( this.loading ) {
			return;
		}

		this.loading = true;
		this.timeout = setTimeout( this.handleTimeout, LOAD_TIMEOUT );
		document.dispatchEvent( new CustomEvent( this.eventName ) );
	}
}

export default FormInteraction;
