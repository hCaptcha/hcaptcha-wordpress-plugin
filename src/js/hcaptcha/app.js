/**
 * HCaptcha Application.
 *
 * @file HCaptcha Application.
 */

/* global hcaptcha */

import HCaptcha from './hcaptcha';
import HCaptchaCustomElement from './hcaptcha-custom-element';
import FormInteraction from './form-interaction';
import { deferBinding } from './interactivity';
import ReadyGate from './ready-gate';

if ( ! window.hCaptcha ) {
	const hCaptcha = new HCaptcha();
	const readyGate = new ReadyGate();
	const cf7AppsWidgetIds = new WeakMap();
	const pendingBindings = new WeakSet();

	window.hCaptcha = hCaptcha;

	window.hCaptchaGetWidgetId = ( el ) => hCaptcha.getWidgetId( el );

	window.hCaptchaReset = ( el ) => {
		hCaptcha.reset( el );
	};

	window.hCaptchaBindEvents = ( el ) => {
		// Moving a custom element before the DOM or API is ready reconnects it.
		if ( el instanceof HTMLElement ) {
			if ( pendingBindings.has( el ) ) {
				return;
			}
			pendingBindings.add( el );
		}

		readyGate.runWhenReady( () => {
			pendingBindings.delete( el );

			if ( deferBinding( el ) ) {
				return;
			}

			document.dispatchEvent( new CustomEvent( 'hCaptchaBeforeBindEvents' ) );

			if ( el instanceof HTMLElement && el.hasAttribute( 'data-hcap-cf7apps' ) ) {
				if ( el.isConnected && ! cf7AppsWidgetIds.has( el ) ) {
					const { sitekey, size, theme, lang } = el.dataset;
					cf7AppsWidgetIds.set( el, hcaptcha.render( el, { sitekey, size, theme, hl: lang } ) );
				}
			} else {
				hCaptcha.bindEvents( el );
			}

			document.dispatchEvent( new CustomEvent( 'hCaptchaAfterBindEvents' ) );
		} );
	};

	document.addEventListener( 'wpcf7submit', ( event ) => {
		if ( ! ( event.target instanceof Element ) ) {
			return;
		}

		event.target.querySelectorAll( '[data-hcap-cf7apps]' ).forEach( ( widget ) => {
			if ( cf7AppsWidgetIds.has( widget ) ) {
				hcaptcha.reset( cf7AppsWidgetIds.get( widget ) );
			}
		} );
	} );

	window.hCaptchaSubmit = () => {
		hCaptcha.submit();
	};

	window.hCaptchaOnLoad = () => {
		document.dispatchEvent( new CustomEvent( 'hCaptchaOnLoad' ) );
		document.addEventListener( 'hCaptchaAfterBindEvents', () => {
			document.dispatchEvent( new CustomEvent( 'hCaptchaLoaded', { cancelable: true } ) );
		} );
	};

	window.customElements.define( 'h-captcha', HCaptchaCustomElement );

	const formInteractionEvent = window.HCaptchaMainObject?.formInteractionEvent ?? '';

	new FormInteraction( formInteractionEvent ).init();

	document.dispatchEvent( new CustomEvent( 'hCaptchaBeforeAPI' ) );
}
