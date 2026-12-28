/* globals HCaptchaAutoVerifyObject, hCaptchaBindEvents */

// A modal can load this script after DOMContentLoaded. Delegation needs only the document.
( function() {
	/**
	 * Get a readable error without injecting response markup into the page.
	 *
	 * @param {Response} response Server response.
	 * @param {boolean}  failed   Request already failed.
	 * @return {Promise<string>} Error message or an empty string on success.
	 */
	async function getErrorMessage( response, failed ) {
		const body = ( await response.text() ).trim();

		if ( body.startsWith( '{' ) || response.headers?.get( 'content-type' )?.includes( 'application/json' ) ) {
			try {
				const data = JSON.parse( body );
				if ( ! failed && data?.success !== false ) {
					return '';
				}

				const errors = Array.isArray( data?.data ) ? data.data : [];
				const messages = [ data?.data?.message, data?.data, ...errors.map( ( error ) => error?.message ), data?.message ];

				return messages.find( ( message ) => typeof message === 'string' && message.trim() ) || HCaptchaAutoVerifyObject.errorMsg;
			} catch {
				return failed ? HCaptchaAutoVerifyObject.errorMsg : '';
			}
		}

		if ( ! failed ) {
			return '';
		}

		if ( ! body.startsWith( '<' ) ) {
			return body || HCaptchaAutoVerifyObject.errorMsg;
		}

		const documentResponse = new DOMParser().parseFromString( body, 'text/html' );
		const wpDieMessage = documentResponse.querySelector( '.wp-die-message' );

		if ( wpDieMessage ) {
			return wpDieMessage.textContent.trim() || HCaptchaAutoVerifyObject.errorMsg;
		}

		if ( /<(?:!doctype|html|head|body|style|title)\b/i.test( body ) ) {
			return HCaptchaAutoVerifyObject.errorMsg;
		}

		return documentResponse.body.textContent.trim() || HCaptchaAutoVerifyObject.errorMsg;
	}

	/**
	 * Identify the standard WordPress comment endpoint.
	 *
	 * @param {HTMLFormElement} form   Form.
	 * @param {URL}             action Effective destination.
	 * @return {boolean} Whether this is a WordPress comment form.
	 */
	function isWordPressCommentForm( form, action ) {
		return action.pathname.endsWith( '/wp-comments-post.php' ) &&
			!! form.querySelector( 'input[name="comment_post_ID"]' );
	}

	/**
	 * Get the form data with the button that sends the form.
	 *
	 * @param {HTMLFormElement}  form        Form.
	 * @param {HTMLElement|null} [submitter] Button.
	 * @return {FormData} Form data.
	 */
	function getFormData( form, submitter ) {
		const formData = new FormData( form, submitter );
		const testForm = document.createElement( 'form' );
		const testButton = document.createElement( 'button' );

		testButton.name = 'test';
		testForm.append( testButton );

		// Older browsers, such as Safari before 16.4 and Chrome before 112, ignore the button.
		if ( submitter?.name && ! new FormData( testForm, testButton ).has( 'test' ) ) {
			formData.append( submitter.name, submitter.value );
		}

		return formData;
	}

	const submitting = new WeakSet();

	document.addEventListener( 'submit', async ( event ) => {
		const formElement = event.target;
		if ( ! formElement.matches( 'form' ) || ! formElement.querySelector( 'h-captcha[data-ajax="true"]' ) ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( submitting.has( formElement ) ) {
			return;
		}

		submitting.add( formElement );

		let resultContainer = formElement.previousElementSibling;

		if ( ! resultContainer?.matches( 'p.autoverify-result' ) ) {
			resultContainer = document.createElement( 'p' );
			resultContainer.classList.add( 'autoverify-result' );
			formElement.parentNode.insertBefore( resultContainer, formElement );
		}

		resultContainer.setAttribute( 'role', 'status' );
		resultContainer.textContent = HCaptchaAutoVerifyObject.submittingMsg;
		formElement.setAttribute( 'aria-busy', 'true' );

		const submitter = event.submitter;
		let succeeded = false;

		try {
			// Include a submitter disabled by hCaptcha while the request is pending.
			const locked = submitter?.disabled && submitter.dataset.hCaptchaDisabled === '1';
			let formData;
			if ( locked ) {
				submitter.disabled = false;
			}
			try {
				formData = getFormData( formElement, submitter );
			} finally {
				if ( locked ) {
					submitter.disabled = true;
				}
			}

			const destination = submitter?.getAttribute( 'formaction' ) ?? formElement.getAttribute( 'action' );
			const action = new URL( destination || window.location.href, document.baseURI );
			const isCommentForm = isWordPressCommentForm( formElement, action );
			const response = await fetch( action.href, {
				method: 'POST',
				body: formData,
				credentials: 'same-origin',
			} );

			if ( isCommentForm && response.ok && response.redirected && response.url ) {
				succeeded = true;
				window.location.assign( response.url );

				return;
			}

			const error = await getErrorMessage( response, ! response.ok || isCommentForm );
			if ( error ) {
				resultContainer.setAttribute( 'role', 'alert' );
				resultContainer.textContent = error;

				return;
			}

			succeeded = true;
			resultContainer.textContent = HCaptchaAutoVerifyObject.successMsg;
			hCaptchaBindEvents();
		} catch {
			resultContainer.setAttribute( 'role', 'alert' );
			resultContainer.textContent = HCaptchaAutoVerifyObject.networkErrorMsg;
		} finally {
			if ( ! succeeded ) {
				window.hCaptchaReset?.( formElement );
				await window.hCaptchaFST?.getToken();

				if ( submitter?.dataset.hCaptchaDisabled === '1' ) {
					submitter.disabled = false;
					submitter.dataset.hCaptchaDisabled = '0';
				}
			}

			formElement.removeAttribute( 'aria-busy' );
			submitting.delete( formElement );
		}
	} );
}() );
