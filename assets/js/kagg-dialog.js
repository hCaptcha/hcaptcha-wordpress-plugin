// noinspection ES6ConvertVarToLetConst

const kaggDialog = window.kaggDialog || ( function( document ) {
	return {
		defaults: {
			title: 'Do you want to continue?',
			content: 'Please confirm',
			type: 'default',
			buttons: {},
			defaultButtons: {
				ok: {
					text: 'OK',
					class: 'btn-ok',
					action() {},
				},
				cancel: {
					text: 'Cancel',
					class: 'btn-cancel',
					action() {},
				},
			},

			onAction() {},
		},

		settings: {},

		/**
		 * Init app.
		 */
		init() {
			addEventListener( 'DOMContentLoaded', this.ready );
		},

		/**
		 * Document ready.
		 */
		ready() {
		},

		/**
		 * Parse settings.
		 *
		 * @param {Object} settings Settings.
		 */
		parseSettings( settings ) {
			this.settings = Object.assign( {}, this.defaults, settings );
			this.settings.buttons = Object.keys( this.settings.buttons ).length
				? this.settings.buttons
				: this.settings.defaultButtons;

			for ( const btnKey in this.settings.buttons ) {
				const defaultButton = this.settings.defaultButtons[ btnKey ];

				if ( defaultButton !== undefined ) {
					this.settings.buttons[ btnKey ] = { ...defaultButton, ...this.settings.buttons[ btnKey ] };
				}
			}
		},

		/**
		 * Get the confirmation dialog.
		 * Create its HTML if it does not exist.
		 */
		getConfirmDialog() {
			let buttonsHTML = '';

			for ( const btnKey in this.settings.buttons ) {
				const button = this.settings.buttons[ btnKey ];
				buttonsHTML += `<button type="button" class="btn ${ button.class }">${ button.text }</button>`;
			}

			// Create the confirm dialog HTML.
			const innerHTML = `
				<div class="kagg-dialog-bg">
				</div>
				<div class="kagg-dialog-container">
					<div class="kagg-dialog-box">
						<div class="kagg-dialog-title"></div>
						<div class="kagg-dialog-content"></div>
						<div class="kagg-dialog-buttons">
							${ buttonsHTML }
						</div>
					</div>
				</div>
			`;

			const dialog = document.createElement( 'div' );

			dialog.className = 'kagg-dialog';
			dialog.innerHTML = innerHTML;

			return document.body.appendChild( dialog );
		},

		/**
		 * Confirm dialog.
		 *
		 * @param {Object} settings Dialog settings.
		 */
		confirm( settings ) {
			this.parseSettings( settings );

			const { onAction } = this.settings;
			const dialog = this.getConfirmDialog();
			const opener = dialog.ownerDocument.activeElement;
			const buttons = dialog.querySelectorAll( '.btn' );
			const promise = new Promise( ( resolve ) => {
				dialog.querySelector( '.kagg-dialog-bg' ).addEventListener( 'click', resolve );

				buttons.forEach( ( btn ) => {
					btn.addEventListener( 'click', resolve );
				} );
			} );

			async function waitClick() {
				return await promise
					.then( ( e ) => {
						return e.target.classList.contains( 'btn-ok' );
					} );
			}

			dialog.querySelector( '.kagg-dialog-title' ).innerHTML = this.settings.title;
			dialog.querySelector( '.kagg-dialog-content' ).innerHTML = this.settings.content;
			dialog.setAttribute( 'role', 'dialog' );
			dialog.setAttribute( 'aria-modal', 'true' );
			dialog.setAttribute( 'aria-label', dialog.querySelector( '.kagg-dialog-title' ).textContent );

			dialog.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Escape' ) {
					event.preventDefault();
					event.stopPropagation();
					dialog.querySelector( '.kagg-dialog-bg' ).click();
					return;
				}

				if ( event.key === 'Tab' ) {
					const controls = dialog.querySelectorAll( 'a[href], button:enabled, input:enabled, select:enabled, textarea:enabled' );
					const first = controls[ 0 ];
					const last = controls[ controls.length - 1 ];
					if ( event.target === ( event.shiftKey ? first : last ) ) {
						event.preventDefault();
						( event.shiftKey ? last : first ).focus();
					}
				}
			} );

			dialog.className = 'kagg-dialog';

			if ( this.settings.type !== 'default' ) {
				dialog.classList.add( this.settings.type );
			}

			dialog.classList.add( 'open' );
			buttons[ 0 ].focus();

			waitClick()
				.then( ( result ) => {
					try {
						// The action can read form controls or move focus to another dialog.
						onAction( result );
					} finally {
						const active = dialog.ownerDocument.activeElement;
						const restoreFocus = active === dialog.ownerDocument.body || dialog.contains( active );
						dialog.remove();
						if ( restoreFocus ) {
							opener?.focus();
						}
					}
				} );
		},
	};
}( document ) );

window.kaggDialog = kaggDialog;

kaggDialog.init();
