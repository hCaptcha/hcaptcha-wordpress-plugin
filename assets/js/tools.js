/* global jQuery, hCaptchaSettingsBase, HCaptchaToolsObject */

/**
 * @param HCaptchaToolsObject.ajaxUrl
 * @param HCaptchaToolsObject.exportAction
 * @param HCaptchaToolsObject.exportFailed
 * @param HCaptchaToolsObject.exportNonce
 * @param HCaptchaToolsObject.importAction
 * @param HCaptchaToolsObject.importFailed
 * @param HCaptchaToolsObject.importNonce
 * @param HCaptchaToolsObject.selectJsonFile
 * @param HCaptchaToolsObject.toggleSectionAction
 * @param HCaptchaToolsObject.toggleSectionNonce
 */

/**
 * Tools settings page logic.
 *
 * @param {Object} $ jQuery instance.
 */
const tools = function( $ ) {
	// Export settings.
	$( '#hcaptcha-export-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		const $btn = $( this );
		const includeKeys = $( '#include_keys' ).is( ':checked' ) ? 'on' : '';

		$btn.prop( 'disabled', true );
		hCaptchaSettingsBase.clearMessage();

		$.ajax( {
			url: HCaptchaToolsObject.ajaxUrl,
			type: 'POST',
			data: {
				action: HCaptchaToolsObject.exportAction,
				nonce: HCaptchaToolsObject.exportNonce,
				include_keys: includeKeys,
			},
			success( response ) {
				if ( response?.success !== false && response?.meta?.plugin && response.meta.schema_version &&
					response.settings && typeof response.settings === 'object' ) {
					const data = JSON.stringify( response, null, 4 );
					const blob = new Blob( [ data ], { type: 'application/json' } );
					const url = window.URL.createObjectURL( blob );
					const a = document.createElement( 'a' );
					const date = new Date().toISOString().slice( 0, 10 );

					a.href = url;
					a.download = 'hcaptcha-settings-' + date + '.json';
					document.body.appendChild( a );
					a.click();
					window.URL.revokeObjectURL( url );
					document.body.removeChild( a );
				} else {
					const message = response?.data?.message
						? response.data.message
						: HCaptchaToolsObject.exportFailed;

					hCaptchaSettingsBase.showErrorMessage( message );
				}
			},
			error() {
				hCaptchaSettingsBase.showErrorMessage( HCaptchaToolsObject.exportFailed );
			},
			complete() {
				$btn.prop( 'disabled', false );
			},
		} );
	} );

	// Import settings.
	$( '#hcaptcha-import-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		const $fileInput = $( '#hcaptcha-import-file' );
		const file = $fileInput[ 0 ].files[ 0 ];
		const includeKeys = $( '#include_keys_import' ).is( ':checked' ) ? 'on' : '';

		if ( ! file ) {
			hCaptchaSettingsBase.showErrorMessage( HCaptchaToolsObject.selectJsonFile );

			return;
		}

		const formData = new FormData();
		formData.append( 'action', HCaptchaToolsObject.importAction );
		formData.append( 'nonce', HCaptchaToolsObject.importNonce );
		formData.append( 'import_file', file );
		formData.append( 'include_keys_import', includeKeys );

		const $btn = $( this );

		$btn.prop( 'disabled', true );
		hCaptchaSettingsBase.clearMessage();

		$.ajax( {
			url: HCaptchaToolsObject.ajaxUrl,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success( response ) {
				if ( response?.success === true && response.data?.message ) {
					hCaptchaSettingsBase.showSuccessMessage( response.data.message );

					if ( response.data.redirect ) {
						window.location.assign( response.data.redirect );
					}
				} else {
					const message = response?.data?.message
						? response.data.message
						: HCaptchaToolsObject.importFailed;

					hCaptchaSettingsBase.showErrorMessage( message );
				}
			},
			error() {
				hCaptchaSettingsBase.showErrorMessage( HCaptchaToolsObject.importFailed );
			},
			complete() {
				$btn.prop( 'disabled', false );
				$fileInput.val( '' ).trigger( 'change' );
			},
		} );
	} );

	// Custom file upload button.
	const $input = $( '#hcaptcha-import-file' );
	const $label = $( '.hcaptcha-file-name' );

	const $preserved = $( '#hcaptcha-import-preserved' );

	async function previewImport( file ) {
		if ( ! $preserved.length || ! file.text ) {
			return;
		}

		try {
			const { settings } = JSON.parse( await file.text() );

			if ( file !== $input[ 0 ].files[ 0 ] || ! settings || typeof settings !== 'object' ) {
				return;
			}

			const groups = $preserved.data( 'groups' );
			const labels = Object.keys( groups )
				.filter( ( key ) => ! Object.prototype.hasOwnProperty.call( settings, key ) )
				.map( ( key ) => groups[ key ] );

			$preserved.find( 'span' ).text( labels.join( ', ' ) );
			$preserved.prop( 'hidden', ! labels.length );
		} catch {
			// The importer reports invalid files on submission.
		}
	}

	$input.on( 'change', function() {
		$preserved.prop( 'hidden', true );

		if ( this.files && this.files.length > 0 ) {
			$label.text( this.files[ 0 ].name );
			$label.addClass( 'is-selected' );
			previewImport( this.files[ 0 ] );
		} else {
			$label.text( $label.data( 'empty' ) );
			$label.removeClass( 'is-selected' );
		}
	} );
};

window.hCaptchaTools = tools;

jQuery( document ).ready( tools );
