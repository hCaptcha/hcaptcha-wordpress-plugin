/* global jQuery */
// noinspection JSUnresolvedReference

const hCaptchaMailPoet = window.hCaptchaMailPoet || ( function( window, $ ) {
	const instanceName = 'data[hcaptcha_instance]';
	let nextInstance = 0;
	const marked = new WeakSet();

	const app = {
		init() {
			document.querySelectorAll( '[name="hcaptcha_mailpoet_nonce"]' ).forEach( ( nonce ) => app.markForm( nonce.form ) );
			document.addEventListener( 'submit', ( event ) => app.markForm( event.target ), true );
			$.ajaxPrefilter( app.ajaxPrefilter() );
			$( document ).on( 'ajaxComplete', app.ajaxCompleteHandler );
		},

		// MailPoet sends only its nested data fields, even when the same form is shown twice.
		markForm( form ) {
			if ( ! form?.elements?.namedItem( 'hcaptcha_mailpoet_nonce' ) ) {
				return;
			}

			const marker = form.elements.namedItem( instanceName ) || document.createElement( 'input' );
			if ( marked.has( marker ) ) {
				return;
			}
			marked.add( marker );
			marker.type = 'hidden';
			marker.name = instanceName;
			marker.id = 'hcaptcha-mailpoet-instance-' + ++nextInstance;
			marker.value = marker.id;
			form.appendChild( marker );
		},

		ajaxPrefilter() {
			return function( options ) {
				const data = options.data ?? '';

				if ( typeof data !== 'string' ) {
					return;
				}

				const urlParams = new URLSearchParams( data );
				const action = urlParams.get( 'action' );

				if ( 'mailpoet' !== action ) {
					return;
				}

				// Field names.
				const responseName = 'h-captcha-response';
				const widgetName = 'hcaptcha-widget-id';
				const nonceName = 'hcaptcha_mailpoet_nonce';
				const tokenName = 'hcap_fst_token';
				const sigName = 'hcap_hp_sig';
				const formId = urlParams.get( 'data[form_id]' );
				const instance = urlParams.get( instanceName );
				let $form = $();

				if ( instance ) {
					// A carousel can prepend an unmarked copy with the original marker's ID.
					const marker = Array.from( document.getElementsByName( instanceName ) ).find(
						( input ) => input.id === instance && marked.has( input ),
					);
					$form = $( marker?.form );
					urlParams.delete( instanceName );
					options.data = urlParams.toString();
				} else if ( formId ) {
					$form = $( 'input[name="data[form_id]"]' ).filter( function() {
						return $( this ).val() === formId;
					} ).closest( 'form' );
				}

				if ( ! instance && ! $form.length ) {
					// eslint-disable-next-line @wordpress/no-global-active-element
					const eventTarget = options.context || document.activeElement;
					const form = eventTarget?.closest?.( 'form' );

					$form = form ? $( form ) : $();
				}

				if ( ! $form.length ) {
					return;
				}

				const response = $form.find( `[name="${ responseName }"]` ).val() ?? '';
				const widget = $form.find( `[name="${ widgetName }"]` ).val() ?? '';
				const nonce = $form.find( `[name="${ nonceName }"]` ).val() ?? '';
				const token = $form.find( `[name="${ tokenName }"]` ).val() ?? '';
				const sig = $form.find( `[name="${ sigName }"]` ).val() ?? '';
				const $hcapHp = $form.find( `[id^="hcap_hp_"]` );

				urlParams.set( responseName, response );
				urlParams.set( widgetName, widget );
				urlParams.set( nonceName, nonce );
				urlParams.set( tokenName, token );
				urlParams.set( sigName, sig );

				if ( $hcapHp.length ) {
					urlParams.set( $hcapHp.attr( 'id' ) ?? '', $hcapHp.val() ?? '' );
				}

				options.data = urlParams.toString();
			};
		},

		ajaxCompleteHandler( event, xhr, settings ) {
			const data = settings?.data ?? '';

			if ( typeof data !== 'string' ) {
				return;
			}

			const action = new URLSearchParams( data ).get( 'action' );

			if ( 'mailpoet' !== action ) {
				return;
			}

			window.hCaptchaBindEvents();
		},
	};

	return app;
}( window, jQuery ) );

window.hCaptchaMailPoet = hCaptchaMailPoet;

hCaptchaMailPoet.init();
