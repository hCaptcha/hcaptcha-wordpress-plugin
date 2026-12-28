/* global HCaptchaKadenceAdvancedFormObject */

// noinspection JSUnusedLocalSymbols
/**
 * @param HCaptchaKadenceAdvancedFormObject.noticeLabel
 * @param HCaptchaKadenceAdvancedFormObject.noticeDescription
 */
document.addEventListener( 'DOMContentLoaded', function() {
	const panelClass = 'components-panel__body';

	const editor = document.getElementById( 'editor' );

	if ( ! editor ) {
		return;
	}

	const panels = new WeakSet();

	function updatePanel( panel ) {
		if ( panels.has( panel ) ) {
			return;
		}

		panels.add( panel );
		panel.addEventListener( 'change', ( event ) => {
			if ( event.target.matches( 'select' ) ) {
				updateInputs( panel );
			}
		} );

		// React can replace the controls without replacing the panel.
		const observer = new MutationObserver( ( mutations ) => {
			const controls = 'select, option, input, button';
			const changed = mutations.some( ( mutation ) => [ ...mutation.addedNodes ].some(
				( node ) => node instanceof Element && ( node.matches( controls ) || node.querySelector( controls ) ),
			) );

			if ( changed ) {
				updateInputs( panel );
			}
		} );

		observer.observe( panel, { childList: true, subtree: true } );
		updateInputs( panel );
	}

	function updateInputs( panel ) {
		const select = panel.querySelector( 'select' );

		if ( ! select ) {
			return;
		}

		const hasHCaptcha = [ ...select.options ].reduce(
			( accumulator, currentOption ) => {
				return accumulator || currentOption.value === 'hcaptcha';
			},
			false,
		);

		if ( ! hasHCaptcha ) {
			return;
		}

		const inputs = panel.querySelectorAll( 'input' );

		[ ...inputs ].map( ( input ) => {
			input.disabled = false;

			return input;
		} );

		const noticeClass = 'hcaptcha-notice';
		let notice = panel.querySelector( '.' + noticeClass );

		if ( notice ) {
			notice.remove();
		}

		if ( select.value !== 'hcaptcha' ) {
			return;
		}

		notice = document.createElement( 'div' );
		notice.classList.add( noticeClass );

		const label = document.createElement( 'label' );
		label.innerHTML = HCaptchaKadenceAdvancedFormObject.noticeLabel;

		const description = document.createElement( 'p' );
		description.innerHTML = HCaptchaKadenceAdvancedFormObject.noticeDescription;

		notice.appendChild( label );
		notice.appendChild( description );

		select.closest( '.components-base-control' ).after( notice );

		[ ...inputs ].map( ( input ) => {
			input.disabled = true;

			return input;
		} );
	}

	const observeEditor = ( mutations ) => {
		for ( const mutation of mutations ) {
			for ( const node of mutation.addedNodes ) {
				if ( ! ( node instanceof Element ) ) {
					continue;
				}

				if ( node.classList.contains( panelClass ) ) {
					updatePanel( node );
				}
				node.querySelectorAll( '.' + panelClass ).forEach( updatePanel );
			}
		}
	};

	editor.querySelectorAll( '.' + panelClass ).forEach( updatePanel );
	new MutationObserver( observeEditor ).observe( editor, { childList: true, subtree: true } );
} );
