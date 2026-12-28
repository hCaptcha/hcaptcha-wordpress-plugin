/* global jQuery, HCaptchaOnboardingObject */

/**
 * @param HCaptchaOnboardingObject.ajaxUrl
 * @param HCaptchaOnboardingObject.antispamUrl
 * @param HCaptchaOnboardingObject.autoSetupNonce
 * @param HCaptchaOnboardingObject.autoSetupParam
 * @param HCaptchaOnboardingObject.currentStep
 * @param HCaptchaOnboardingObject.generalUrl
 * @param HCaptchaOnboardingObject.i18n
 * @param HCaptchaOnboardingObject.i18n.cancel
 * @param HCaptchaOnboardingObject.i18n.close
 * @param HCaptchaOnboardingObject.i18n.discardChanges
 * @param HCaptchaOnboardingObject.i18n.finishError
 * @param HCaptchaOnboardingObject.i18n.goToSave
 * @param HCaptchaOnboardingObject.i18n.letsGo
 * @param HCaptchaOnboardingObject.i18n.ratingBody
 * @param HCaptchaOnboardingObject.i18n.ratingCta
 * @param HCaptchaOnboardingObject.i18n.ratingTitle
 * @param HCaptchaOnboardingObject.i18n.ratingUrl
 * @param HCaptchaOnboardingObject.i18n.steps
 * @param HCaptchaOnboardingObject.i18n.sub1
 * @param HCaptchaOnboardingObject.i18n.unsavedChanges
 * @param HCaptchaOnboardingObject.i18n.videoBody
 * @param HCaptchaOnboardingObject.i18n.videoCta
 * @param HCaptchaOnboardingObject.i18n.videoTitle
 * @param HCaptchaOnboardingObject.i18n.welcomeBody
 * @param HCaptchaOnboardingObject.i18n.welcomeTitle
 * @param HCaptchaOnboardingObject.iconAnimatedUrl
 * @param HCaptchaOnboardingObject.integrationsUrl
 * @param HCaptchaOnboardingObject.nonceParam
 * @param HCaptchaOnboardingObject.page
 * @param HCaptchaOnboardingObject.selectors
 * @param HCaptchaOnboardingObject.selectors.general.check_config
 * @param HCaptchaOnboardingObject.selectors.general.force
 * @param HCaptchaOnboardingObject.selectors.general.mode
 * @param HCaptchaOnboardingObject.selectors.general.save
 * @param HCaptchaOnboardingObject.selectors.general.site_key
 * @param HCaptchaOnboardingObject.selectors.antispam.bot_detection
 * @param HCaptchaOnboardingObject.selectors.antispam.save
 * @param HCaptchaOnboardingObject.selectors.integrations.integrations_list
 * @param HCaptchaOnboardingObject.selectors.integrations.save
 * @param HCaptchaOnboardingObject.signupUrl
 * @param HCaptchaOnboardingObject.stepNonce
 * @param HCaptchaOnboardingObject.stepParam
 * @param HCaptchaOnboardingObject.steps
 * @param HCaptchaOnboardingObject.updateAction
 * @param HCaptchaOnboardingObject.updateNonce
 * @param HCaptchaOnboardingObject.videoUrl
 */

/**
 * General settings page logic.
 *
 * @param {Object} $ jQuery instance.
 */
const onboarding = function( $ ) {
	'use strict';

	const cfg = HCaptchaOnboardingObject;

	// Steps by page
	const stepsByPage = {
		general: [ 1, 2, 3, 4, 5 ],
		antispam: [ 6, 7 ],
		integrations: [ 8, 9 ],
	};
	const pageSteps = stepsByPage[ cfg.page ] || [];
	const initialSettings = formSettings();

	// Targets map per step
	const targets = {
		1: { page: 'general', selector: cfg.selectors.general.site_key },
		2: { page: 'general', selector: cfg.selectors.general.mode },
		3: { page: 'general', selector: cfg.selectors.general.check_config },
		4: { page: 'general', selector: cfg.selectors.general.force },
		5: { page: 'general', selector: cfg.selectors.general.save },
		6: { page: 'antispam', selector: cfg.selectors.antispam.bot_detection },
		7: { page: 'antispam', selector: cfg.selectors.antispam.save },
		8: { page: 'integrations', selector: cfg.selectors.integrations.integrations_list },
		9: { page: 'integrations', selector: cfg.selectors.integrations.save },
	};

	let $tooltip;
	let hcapOnbSubmitting = false;

	// Utilities
	function postUpdate( value ) {
		return $.post( cfg.ajaxUrl, {
			action: cfg.updateAction,
			nonce: cfg.updateNonce,
			value,
		} );
	}

	function stepNumber( stepStr ) {
		// 'step 3' -> 3
		const m = /step\s(\d+)/.exec( stepStr );

		return m ? parseInt( m[ 1 ], 10 ) : 1;
	}

	function inArray( needle, arr ) {
		return arr.indexOf( needle ) !== -1;
	}

	function appendStepText( $container, step ) {
		if ( step !== 1 ) {
			$container.text( cfg.steps[ step ] );

			return;
		}

		/* language=HTML */
		$container.append( $( '<a class="hcap-onb-signup-link"></a>' )
			.attr( {
				href: cfg.signupUrl,
				target: '_blank',
				rel: 'noopener noreferrer',
			} )
			.text( cfg.steps[ step ] ) );
	}

	function setLocationHref( url ) {
		if ( typeof onboarding.setLocationHref === 'function' ) {
			// For testing purposes.
			onboarding.setLocationHref( url );
		} else {
			window.location.href = url;
		}
	}

	function buildUrl( base, params ) {
		const url = new URL( base, window.location.origin );

		Object.keys( params ).forEach( function( key ) {
			if ( params[ key ] === undefined || params[ key ] === null || params[ key ] === '' ) {
				return;
			}

			url.searchParams.set( key, params[ key ] );
		} );

		return url.toString();
	}

	function runAutomaticSetupOnGeneralPage() {
		const autoSetupUrl = buildUrl( cfg.generalUrl, {
			[ cfg.autoSetupParam ]: '1',
			[ cfg.nonceParam ]: cfg.autoSetupNonce,
		} );
		const $form = $( '#hcaptcha-options' );
		const form = $form.get( 0 );
		const $referer = $form.find( '[name="_wp_http_referer"]' ).first();

		try {
			if ( window.sessionStorage ) {
				sessionStorage.setItem( 'hcapOnbAutoSetup', '1' );
			}
		} catch {
			// no-op
		}

		if ( $referer.length ) {
			$referer.val( autoSetupUrl );
		}

		removeTooltip();

		if ( form ) {
			submitSettingsForm( autoSetupUrl );

			return;
		}

		setLocationHref( autoSetupUrl );
	}

	function updatePanelCurrentStep( step ) {
		$( '.hcap-onb-panel .hcap-onb-list li' )
			.removeClass( 'current' )
			.filter( `[data-step="${ step }"]` )
			.addClass( 'current' );
	}

	function goToWizardStep( step ) {
		const state = 'step ' + step;

		postUpdate( state ).always( function() {
			cfg.currentStep = state;

			updatePanelCurrentStep( step );
			removeTooltip();
			showStep( step );
		} );
	}

	// Build floating panel (bottom-right)
	function buildPanel( current ) {
		/* language=HTML */
		const $panel = $( '<div class="hcap-onb-panel" aria-live="polite"></div>' );

		/* language=HTML */
		const $header = $( '<div class="hcap-onb-header"></div>' );
		const $close = $( '<button type="button" class="hcap-onb-close" aria-label="' + cfg.i18n.close + '"></button>' );

		$close.on( 'click', function() {
			postUpdate( 'completed' ).always( function() {
				$panel.remove();
				removeTooltip();
			} );
		} );

		/* language=HTML */
		const $titleWrap = $( '<div class="hcap-onb-title"></div>' );

		if ( cfg.iconAnimatedUrl ) {
			/* language=HTML */
			const $img = $( `<img class="hcap-onb-icon" alt="" aria-hidden="true" src="${ cfg.iconAnimatedUrl }" />` );

			$titleWrap.append( $img );
		}

		/* language=HTML */
		$titleWrap.append( $( '<span class="hcap-onb-title-text"></span>' ).text( cfg.i18n.steps ) );
		$header.append( $titleWrap ).append( $close );

		/* language=HTML */
		const $list = $( '<ol class="hcap-onb-list"></ol>' );

		for ( let i = 1; i <= 9; i++ ) {
			/* language=HTML */
			const $li = $( '<li />' )
				.attr( 'data-step', i )
				.addClass( 'hcap-onb-step' );

			appendStepText( $li, i );

			if ( i !== 1 ) {
				$li.attr( 'role', 'button' ).attr( 'tabindex', '0' );
			}

			if ( 'step ' + i === current ) {
				$li.addClass( 'current' );
			}

			// Gray out steps not on this page for clarity
			if ( ! inArray( i, stepsByPage[ cfg.page ] ) ) {
				$li.addClass( 'other-page' );
			}

			$list.append( $li );
		}

		$panel.append( $header ).append( $list );
		$( 'body' ).append( $panel );

		return $panel;
	}

	// Welcome popup (step 1 on General)
	function buildWelcomeModal() {
		/* language=HTML */
		const $overlay = $( '<div class="hcap-onb-modal-overlay" />' );

		/* language=HTML */
		const $modal = $( '<div class="hcap-onb-modal" role="dialog" aria-modal="true" />' );

		/* language=HTML */
		const $head = $( '<div class="hcap-onb-modal-head"></div>' );

		if ( cfg.iconAnimatedUrl ) {
			/* language=HTML */
			$head.append( $( `<img class="hcap-onb-icon" alt="" aria-hidden="true" src="${ cfg.iconAnimatedUrl }" />` ) );
		}

		/* language=HTML */
		$head.append( $( '<h2 class="hcap-onb-modal-title"></h2>' ).text( cfg.i18n.welcomeTitle ) );

		/* language=HTML */
		const $body = $( '<div class="hcap-onb-modal-body"></div>' )
			.append( $( '<p></p>' ).text( cfg.i18n.welcomeBody ) );

		/* language=HTML */
		const $actions = $( '<div class="hcap-onb-modal-actions"></div>' );

		/* language=HTML */
		const $go = $( '<button type="button" class="button button-primary hcap-onb-go"></button>' )
			.text( cfg.i18n.letsGo );
		$actions.append( $go );

		$modal.append( $head, $body, $actions );
		$( 'body' ).append( $overlay, $modal );

		function dismiss() {
			$overlay.remove();
			$modal.remove();
		}

		$overlay.on( 'click', function() {
			// Click outside closes and proceeds
			dismiss();
			proceedFromWelcome();
		} );

		$go.on( 'click', function() {
			dismiss();
			proceedFromWelcome();
		} );

		// Focus primary action
		setTimeout( function() {
			try {
				$go.trigger( 'focus' );
			} catch {
			}
		}, 0 );
	}

	function buildChoiceModal() {
		/* language=HTML */
		const $overlay = $( '<div class="hcap-onb-modal-overlay" />' );

		/* language=HTML */
		const $modal = $( '<div class="hcap-onb-modal" role="dialog" aria-modal="true" />' );

		/* language=HTML */
		const $head = $( '<div class="hcap-onb-modal-head"></div>' );

		if ( cfg.iconAnimatedUrl ) {
			/* language=HTML */
			$head.append( $( `<img class="hcap-onb-icon" alt="" aria-hidden="true" src="${ cfg.iconAnimatedUrl }" />` ) );
		}

		/* language=HTML */
		$head.append( $( '<h2 class="hcap-onb-modal-title"></h2>' ).text( cfg.i18n.choiceTitle ) );

		/* language=HTML */
		const $body = $( '<div class="hcap-onb-modal-body"></div>' )
			.append( $( '<p></p>' ).text( cfg.i18n.choiceBody ) )
			.append( $( '<p></p>' ).text( cfg.i18n.choiceAutoBody ) );

		/* language=HTML */
		const $actions = $( '<div class="hcap-onb-modal-actions"></div>' );

		/* language=HTML */
		const $auto = $( '<button type="button" class="button button-primary hcap-onb-auto-setup"></button>' )
			.text( cfg.i18n.choiceAutoCta );

		/* language=HTML */
		const $manual = $( '<button type="button" class="button button-secondary hcap-onb-manual-setup"></button>' )
			.text( cfg.i18n.choiceManualCta );

		$actions.append( $auto, $manual );
		$modal.append( $head, $body, $actions );
		$( 'body' ).append( $overlay, $modal );

		function dismiss() {
			$overlay.remove();
			$modal.remove();
		}

		$overlay.on( 'click', function() {
			dismiss();
			goToWizardStep( 4 );
		} );

		$manual.on( 'click', function() {
			dismiss();
			goToWizardStep( 4 );
		} );

		$auto.on( 'click', function() {
			dismiss();
			runAutomaticSetupOnGeneralPage();
		} );

		setTimeout( function() {
			try {
				$auto.trigger( 'focus' );
			} catch {
				// no-op
			}
		}, 0 );
	}

	// Build video popup (uses the same modal styling as Welcome)
	function buildVideoModal() {
		/* language=HTML */
		const $overlay = $( '<div class="hcap-onb-modal-overlay" />' );

		/* language=HTML */
		const $modal = $( '<div class="hcap-onb-modal video" role="dialog" aria-modal="true" />' );

		/* language=HTML */
		const $head = $( '<div class="hcap-onb-modal-head"></div>' );

		/* language=HTML */
		$head.append( $( '<h2 class="hcap-onb-modal-title"></h2>' ).text( cfg.i18n.videoTitle ) );

		// Convert the provided URL to embed URL (supports YouTube and youtube.com/watch?v=)
		function toEmbedUrl( url ) {
			let original = '';

			try {
				original = String( url || '' );
				let id = '';

				if ( original.indexOf( 'youtu.be/' ) !== -1 ) {
					id = original.split( 'youtu.be/' )[ 1 ].split( /[?&#]/ )[ 0 ];
				} else if ( original.indexOf( 'watch?v=' ) !== -1 ) {
					id = original.split( 'watch?v=' )[ 1 ].split( /[?&#]/ )[ 0 ];
				}

				if ( ! id ) {
					return original;
				}

				return 'https://www.youtube.com/embed/' + encodeURIComponent( id ) + '?autoplay=1&rel=0';
			} catch {
				return original;
			}
		}

		const src = toEmbedUrl( cfg.videoUrl );

		/* language=HTML */
		const $body = $( '<div class="hcap-onb-modal-body"></div>' );

		/* language=HTML */
		const $wrap = $( '<div class="hcap-onb-video-wrap"></div>' );

		/* language=HTML */
		const $iframe = $( `<iframe src="${ src }" title="YouTube video" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>` );

		$wrap.append( $iframe );
		$body.append( $wrap );

		/* language=HTML */
		const $actions = $( '<div class="hcap-onb-modal-actions"></div>' );

		/* language=HTML */
		const $close = $( '<button type="button" class="button button-primary hcap-onb-video-close"></button>' ).text( cfg.i18n.close );

		$actions.append( $close );
		$modal.append( $head, $body, $actions );
		$( 'body' ).append( $overlay, $modal );

		function dismiss() {
			// Remove iframe to stop playback
			$overlay.remove();
			$modal.remove();
		}

		$overlay.on( 'click', dismiss );
		$close.on( 'click', dismiss );

		setTimeout( function() {
			try {
				$close.trigger( 'focus' );
			} catch {
				// no-op
			}
		}, 0 );
	}

	// Build congrats/rating popup shown after completion (step 9)
	function buildCongratsModal() {
		/* language=HTML */
		const $overlay = $( '<div class="hcap-onb-modal-overlay" />' );

		/* language=HTML */
		const $modal = $( '<div class="hcap-onb-modal" role="dialog" aria-modal="true" aria-labelledby="hcap-onb-congrats-title" />' );

		/* language=HTML */
		const headEl = document.createElement( 'div' );

		headEl.className = 'hcap-onb-modal-head';

		const h2El = document.createElement( 'h2' );

		h2El.className = 'hcap-onb-modal-title';
		h2El.id = 'hcap-onb-congrats-title';
		h2El.appendChild( document.createTextNode( cfg.i18n.ratingTitle ) );
		headEl.appendChild( h2El );

		const $head = $( headEl );

		/* language=HTML */
		const $body = $( '<div class="hcap-onb-modal-body"></div>' )
			.append( $( '<p></p>' ).text( cfg.i18n.ratingBody ) );

		/* language=HTML */
		const $actions = $( '<div class="hcap-onb-modal-actions"></div>' );

		/* language=HTML */
		const $close = $( '<button type="button" class="button button-primary"></button>' ).text( cfg.i18n.close );

		/* language=HTML */
		const $rate = $( '<a class="button button-secondary" target="_blank" rel="noopener noreferrer"></a>' )
			.text( cfg.i18n.ratingCta )
			.attr( 'href', cfg.ratingUrl );

		$actions.append( $close, $rate );
		$modal.append( $head, $body, $actions );
		$( 'body' ).append( $overlay, $modal );

		function dismiss() {
			$( document ).off( 'keydown.hcapOnbCongrats' );
			$overlay.remove();
			$modal.remove();
		}

		$( document ).on( 'keydown.hcapOnbCongrats', function( e ) {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				dismiss();
			}
		} );
		$close.on( 'click', dismiss );
		$overlay.on( 'click', dismiss );
		$rate.on( 'click', function() {
			// Let the link open in a new tab, also close modal immediately
			setTimeout( dismiss, 0 );
		} );

		setTimeout( function() {
			try {
				$close.trigger( 'focus' );
			} catch {
				// no-op
			}
		}, 0 );
	}

	function proceedFromWelcome() {
		// After welcome, render the panel and show step 1 tooltip
		const current = cfg.currentStep || 'step 1';

		buildPanel( current );
		showStep( 1 );
	}

	function removeTooltip() {
		if ( $tooltip ) {
			$tooltip.remove();
			$tooltip = null;
		}

		$( '.hcap-onb-highlight' ).removeClass( 'hcap-onb-highlight' );
	}

	// Show a tooltip near a target element
	function showStep( step ) {
		removeTooltip();

		const t = targets[ step ];

		if ( ! t || t.page !== cfg.page ) {
			// This step is for another page — show panel only.
			return;
		}

		const $target = $( t.selector ).first();

		if ( $target.length === 0 ) {
			return; // No target found on this page
		}

		// If the target is inside a settings section table, make sure the section is expanded.
		// Find the nearest table and h3 before it.
		// If h3 has a "closed" class - click on it to open the section before positioning the tooltip.
		try {
			const $table = $target.closest( 'table' );

			if ( $table.length ) {
				const $heading = $table.prevAll( 'h3' ).first();

				if ( $heading.length && $heading.hasClass( 'closed' ) ) {
					$heading.trigger( 'click' );
				}
			}
		} catch {
			// no-op
		}

		// Scroll to an element: always center the target smoothly and position the tooltip a bit later.
		try {
			const el = $target.get( 0 );
			if ( el && typeof el.scrollIntoView === 'function' ) {
				el.scrollIntoView( { behavior: 'smooth', block: 'center', inline: 'nearest' } );
			}
		} catch {
			// no-op
		}

		/* language=HTML */
		const $done = $( '<button type="button" class="button button-primary hcap-onb-done"></button>' ).text( cfg.i18n.done );

		$done.on( 'click', function() {
			if ( step === 3 && cfg.page === 'general' ) {
				buildChoiceModal();

				return;
			}

			if ( [ 5, 7, 9 ].includes( step ) ) {
				$( '#hcaptcha-options #submit' ).trigger( 'click' );

				return;
			}

			goToWizardStep( step + 1 );
		} );

		/* language=HTML */
		$tooltip = $( '<div class="hcap-onb-tip" role="dialog"></div>' );

		/* language=HTML */
		const $tipText = $( '<div class="hcap-onb-tip-text"></div>' );

		appendStepText( $tipText, step );
		$tooltip.append( $tipText );

		// For step 1 add a second line with a video link
		if ( step === 1 ) {
			/* language=HTML */
			let $sub = $( '<div></div>' ).addClass( 'hcap-onb-tip-text' ).text( cfg.i18n.sub1 );
			$tooltip.append( $sub );

			/* language=HTML */
			$sub = $( '<div></div>' ).addClass( 'hcap-onb-tip-text' );

			/* language=HTML */
			const $a = $( '<a></a>' ).attr( 'href', '#' ).addClass( 'hcap-onb-video-link' ).text( cfg.i18n.videoCta );

			$sub.append( $a );
			$tooltip.append( $sub );

			$a.on( 'click', function( e ) {
				e.preventDefault();
				buildVideoModal();
			} );

			$a.on( 'keydown', function( e ) {
				if ( e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar' ) {
					e.preventDefault();
					buildVideoModal();
				}
			} );
		}

		$tooltip.append( $done );

		$( 'body' ).append( $tooltip );

		// Position near target with viewport overflow handling (left/right + vertical clamping)
		setTimeout( function() {
			if ( ! $tooltip || ! $tooltip.length ) {
				return;
			}

			const off = $target.offset();
			const tW = $tooltip.outerWidth();
			const tH = $tooltip.outerHeight();
			const $win = $( window );
			const winW = $win.width();
			const margin = 10;
			const targetW = $target.outerWidth();
			const targetH = $target.outerHeight();

			// Always place the tooltip to the right of the element
			let left = off.left + targetW + margin;
			let top = off.top - ( tH / 2 ) + ( targetH / 2 );
			const sideClass = 'side-right';

			// If the tooltip goes beyond the right edge, shift it so that its right edge is 10 px from the screen border
			const maxLeft = winW - tW - margin;

			if ( left > maxLeft ) {
				left = maxLeft;
			}

			if ( top < 10 ) {
				top = 10;
			}

			$tooltip.addClass( sideClass ).css( {
				top: Math.round( top ) + 'px',
				left: Math.round( left ) + 'px',
			} );

			// Gentle highlight of target element
			$target.addClass( 'hcap-onb-highlight' );
		}, 180 );
	}

	// Re-position the tooltip on the window resize so it stays near the target element.
	$( window ).on( 'resize.hcapOnb', function() {
		if ( ! $tooltip ) {
			return;
		}

		const n = stepNumber( cfg.currentStep || 'step 1' );
		const t = targets[ n ];

		// Only reposition if the current step belongs to this page and has a target here.
		if ( ! t || t.page !== cfg.page ) {
			return;
		}

		showStep( n );
	} );

	function formSettings() {
		return $( '#hcaptcha-options [name^="hcaptcha_settings"]' ).serialize();
	}

	function confirmLeavingPage( url ) {
		const $dialog = $( '<dialog class="hcap-onb-modal hcap-onb-unsaved" aria-labelledby="hcap-onb-unsaved-title"></dialog>' );
		const $title = $( '<h2 class="hcap-onb-modal-title" id="hcap-onb-unsaved-title"></h2>' ).text( cfg.i18n.unsavedChanges );
		const $actions = $( '<div class="hcap-onb-modal-actions"></div>' );
		const $save = $( '<button type="button" class="button button-primary hcap-onb-go-save"></button>' ).text( cfg.i18n.goToSave );
		const $discard = $( '<button type="button" class="button hcap-onb-discard"></button>' ).text( cfg.i18n.discardChanges );
		const $cancel = $( '<button type="button" class="button hcap-onb-cancel"></button>' ).text( cfg.i18n.cancel );

		function dismiss() {
			$dialog[ 0 ].close?.();
			$dialog.remove();
		}

		$save.on( 'click', function() {
			dismiss();
			goToWizardStep( pageSteps[ pageSteps.length - 1 ] );
		} );
		$discard.on( 'click', function() {
			dismiss();
			setLocationHref( url );
		} );
		$cancel.on( 'click', dismiss );
		$dialog.on( 'keydown', ( event ) => event.stopPropagation() );
		$dialog.on( 'close', () => $dialog.remove() );
		$dialog.append( $title, $actions.append( $save, $discard, $cancel ) ).appendTo( 'body' );
		if ( $dialog[ 0 ].showModal ) {
			$dialog[ 0 ].showModal();
		} else {
			$dialog.attr( 'open', '' );
		}
	}

	// Keep the current form mounted while moving between steps on the same page.
	function goToStep( n ) {
		if ( inArray( n, pageSteps ) ) {
			goToWizardStep( n );
			return;
		}

		let base = cfg.integrationsUrl;

		if ( inArray( n, stepsByPage.general ) ) {
			base = cfg.generalUrl;
		} else if ( inArray( n, stepsByPage.antispam ) ) {
			base = cfg.antispamUrl;
		}

		const url = buildUrl( base, {
			[ cfg.stepParam ]: n,
			[ cfg.nonceParam ]: cfg.stepNonce,
		} );

		if ( pageSteps.length && formSettings() !== initialSettings ) {
			confirmLeavingPage( url );
			return;
		}

		setLocationHref( url );
	}

	// Bind delegated handlers before any early returns, so clicks work after the Welcome popup
	$( document ).off( '.hcapOnbNav' );

	$( document ).on( 'click.hcapOnbNav', '.hcap-onb-list li.hcap-onb-step', function( e ) {
		if ( $( e.target ).closest( 'a' ).length ) {
			return;
		}

		e.preventDefault();

		const n = parseInt( $( this ).attr( 'data-step' ), 10 );

		if ( n ) {
			goToStep( n );
		}
	} );

	$( document ).on( 'keydown.hcapOnbNav', '.hcap-onb-list li.hcap-onb-step', function( e ) {
		if ( $( e.target ).closest( 'a' ).length ) {
			return;
		}

		if ( e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar' ) {
			e.preventDefault();

			const n = parseInt( $( this ).attr( 'data-step' ), 10 );

			if ( n ) {
				goToStep( n );
			}
		}
	} );

	// Focus management: Esc closes tooltip (not panel)
	$( document ).on( 'keydown.hcapOnb', function( e ) {
		if ( e.key === 'Escape' ) {
			removeTooltip();
		}
	} );

	function selectedIntegrations() {
		return $( '#hcaptcha-options input[type="checkbox"][name^="hcaptcha_settings"]:enabled' ).serialize().split( '&' ).sort().join( '&' );
	}

	function submitSettingsForm( fallbackUrl = '' ) {
		const form = $( '#hcaptcha-options' ).get( 0 );

		if ( ! form ) {
			return;
		}

		try {
			if ( typeof form.submit === 'function' ) {
				form.submit();
			} else {
				HTMLFormElement.prototype.submit.call( form );
			}
		} catch {
			if ( fallbackUrl ) {
				setLocationHref( fallbackUrl );
			} else {
				$( '#hcaptcha-options #submit' ).trigger( 'click' );
			}
		}
	}

	// Save each page before advancing to the next one.
	$( document ).on( 'submit', '#hcaptcha-options', function( e ) {
		const n = stepNumber( cfg.currentStep || 'step 1' );

		if ( ( n === 5 && cfg.page === 'general' ) || ( n === 7 && cfg.page === 'antispam' ) ) {
			e.preventDefault();

			const next = n === 5 ? 'step 6' : 'step 8';
			const storageKey = n === 5 ? 'hcapOnbGoAntiSpam' : 'hcapOnbGoIntegrations';

			cfg.currentStep = next;
			postUpdate( next ).always( function() {
				try {
					if ( window.sessionStorage ) {
						sessionStorage.setItem( storageKey, '1' );
					}
				} catch {
					// no-op
				}

				submitSettingsForm();
			} );
		} else if ( n === 9 && cfg.page === 'integrations' ) {
			if ( hcapOnbSubmitting ) {
				return; // allow natural submit a second time
			}

			e.preventDefault();
			hcapOnbSubmitting = true;
			try {
				sessionStorage.setItem( 'hcapOnbIntegrations', selectedIntegrations() );
			} catch {
				// Always submit settings even when browser storage is unavailable.
			}
			submitSettingsForm();
		}
		// allow normal form submit for other cases
	} );

	// Initialization (executed on DOM ready via jQuery(document).ready(onboarding))
	const current = cfg.currentStep || 'step 1';

	// Determine current numeric step
	const num = stepNumber( current );

	let autoSetupCompleted = false;

	try {
		if ( sessionStorage.getItem( 'hcapOnbAutoSetup' ) === '1' ) {
			// Automatic setup redirects to General. A leftover flag must not skip manual saving.
			autoSetupCompleted = num === 9 && cfg.page === 'general';
			sessionStorage.removeItem( 'hcapOnbAutoSetup' );
		}
	} catch {
		// no-op
	}

	let integrationsSaved = false;
	if ( num === 9 && cfg.page === 'integrations' ) {
		try {
			const expected = sessionStorage.getItem( 'hcapOnbIntegrations' );
			sessionStorage.removeItem( 'hcapOnbIntegrations' );
			integrationsSaved = !! document.getElementById( 'hcaptcha-options' ) &&
				new URLSearchParams( window.location.search ).get( 'settings-updated' ) === 'true' &&
				expected === selectedIntegrations() && ! document.querySelector( '#setting-error-settings_updated.error, .settings-error.notice-error' );
		} catch {
			// Keep the wizard open if the submitted choices cannot be verified.
		}
	}

	if ( autoSetupCompleted || integrationsSaved ) {
		postUpdate( 'completed' ).always( function( result ) {
			if ( result?.success === true ) {
				buildCongratsModal();
				return;
			}

			$( '<div class="notice notice-error" role="alert"></div>' )
				.append( $( '<p></p>' ).text( cfg.i18n.finishError ) )
				.insertBefore( '#hcaptcha-options' );
			if ( integrationsSaved ) {
				buildPanel( current );
				showStep( num );
			}
		} );
		return;
	}

	// Only resume on the previous page when the server confirms the next step.
	const toAntiSpam = cfg.page === 'general' && num === 6;
	const toIntegrations = cfg.page === 'antispam' && num === 8;
	if ( toAntiSpam || toIntegrations ) {
		const key = toAntiSpam ? 'hcapOnbGoAntiSpam' : 'hcapOnbGoIntegrations';
		let resume = new URLSearchParams( window.location.search ).get( 'settings-updated' ) === 'true';
		try {
			resume = resume || sessionStorage.getItem( key ) === '1';
			sessionStorage.removeItem( key );
		} catch {
			// Storage may be disabled for both the save and the returning page.
			resume = true;
		}

		if ( resume ) {
			setLocationHref( toAntiSpam ? cfg.antispamUrl : cfg.integrationsUrl );
			return;
		}
	}

	// If we are on General and at step 1, show the Welcome modal first
	if ( cfg.page === 'general' && num === 1 ) {
		buildWelcomeModal();

		return;
	}

	// Do not render the main panel if the current step belongs to another page
	if ( stepsByPage[ cfg.page ] && ! inArray( num, stepsByPage[ cfg.page ] ) ) {
		return;
	}

	// Otherwise, build panel and show the tooltip
	buildPanel( current );
	showStep( num );
};

window.hCaptchaOnboarding = onboarding;

jQuery( document ).ready( onboarding );
