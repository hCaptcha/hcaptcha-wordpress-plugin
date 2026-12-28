/* global jQuery, HCaptchaNotificationsObject */

/**
 * @param HCaptchaNotificationsObject.ajaxUrl
 * @param HCaptchaNotificationsObject.dismissNotificationAction
 * @param HCaptchaNotificationsObject.dismissNotificationNonce
 * @param HCaptchaNotificationsObject.dismissNotificationError
 * @param HCaptchaNotificationsObject.resetNotificationAction
 * @param HCaptchaNotificationsObject.resetNotificationNonce
 */

/**
 * Notification logic.
 *
 * @param {Object} $ jQuery instance.
 */
const notifications = ( $ ) => {
	const optionsSelector = 'form#hcaptcha-options';
	const sectionKeysSelector = 'h3.hcaptcha-section-keys';
	const notificationsSelector = 'div#hcaptcha-notifications';
	const notificationSelector = 'div.hcaptcha-notification';
	const dismissSelector = notificationsSelector + ' button.notice-dismiss';
	const navSpanSelector = '#hcaptcha-navigation span';
	const navPageSelector = '#hcaptcha-navigation-page';
	const navPagesSelector = '#hcaptcha-navigation-pages';
	const navPrevSelector = '#hcaptcha-navigation .prev';
	const navNextSelector = '#hcaptcha-navigation .next';
	const navSelectors = navPrevSelector + ', ' + navNextSelector;
	const buttonsSelector = '.hcaptcha-notification-buttons';
	const resetBtnSelector = 'button#reset_notifications';
	const resetRowSelector = 'tr.hcaptcha-general-reset-notifications';
	const footerSelector = '#hcaptcha-notifications-footer';
	let $notifications;

	/**
	 * Normalize the height of all notification elements to the maximum height.
	 */
	const normalizeNotificationHeight = function() {
		$notifications = $( notificationSelector );

		if ( ! $notifications.length ) {
			return;
		}

		// Get the index of the currently visible notification.
		const visibleIndex = getVisibleNotificationIndex();

		// Reset any previously set height and box-sizing to get accurate measurements.
		$notifications.css( {
			height: '',
			'box-sizing': 'border-box', // Ensure box-sizing is consistent
		} );

		// Make all notifications visible temporarily to measure their heights.
		$notifications.css( 'display', 'block' );

		// Find the maximum height.
		let maxHeight = 0;

		$notifications.each( function() {
			// Use outerHeight(true) to include padding, border, and margin
			const height = $( this ).outerHeight( true );

			if ( height > maxHeight ) {
				maxHeight = height;
			}
		} );

		// Set all notifications to the maximum height.
		// Use box-sizing: border-box to include padding and border in the height calculation
		$notifications.css( {
			height: maxHeight + 'px',
			'box-sizing': 'border-box',
		} );

		// Reset display property to the original state (hide all except the previously visible one).
		$notifications.css( 'display', 'none' );

		// Show the notification that was visible before.
		if ( visibleIndex !== false ) {
			$( $notifications[ visibleIndex ] ).css( 'display', 'block' );
		}
	};

	const getVisibleNotificationIndex = function() {
		$notifications = $( notificationSelector );

		if ( ! $notifications.length ) {
			return false;
		}

		let index = -1;

		$notifications.each( function( i ) {
			// In jsdom, jQuery(':visible') can be unreliable due to zero dimensions; rely on CSS display instead
			if ( $( this ).css( 'display' ) !== 'none' ) {
				index = i;
				return false;
			}
		} );

		return index;
	};

	const setNavStatus = function() {
		const index = getVisibleNotificationIndex();

		if ( index >= 0 ) {
			$( navPageSelector ).text( index + 1 );
			$( navPagesSelector ).text( $notifications.length );
			$( navSpanSelector ).show();
			$( navSelectors ).removeClass( 'disabled' ).prop( 'disabled', false );
		} else {
			$( navSpanSelector ).hide();
			$( navSelectors ).addClass( 'disabled' ).prop( 'disabled', true );
			return;
		}

		if ( index === 0 ) {
			$( navPrevSelector ).addClass( 'disabled' ).prop( 'disabled', true );
		}

		if ( index === $notifications.length - 1 ) {
			$( navNextSelector ).addClass( 'disabled' ).prop( 'disabled', true );
		}
	};

	const setButtons = function() {
		const index = getVisibleNotificationIndex();

		$( footerSelector ).find( buttonsSelector ).remove();

		if ( index < 0 ) {
			return;
		}

		$( $notifications[ index ] ).find( buttonsSelector ).clone().removeClass( 'hidden' ).prependTo( footerSelector );
	};

	// Intercept the click before WordPress removes the notice unconditionally.
	document.querySelector( optionsSelector )?.addEventListener( 'click', function( event ) {
		const button = event.target.closest( dismissSelector );
		if ( ! button ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( button.disabled ) {
			return;
		}

		const $notification = $( button ).closest( notificationSelector );
		const data = {
			action: HCaptchaNotificationsObject.dismissNotificationAction,
			nonce: HCaptchaNotificationsObject.dismissNotificationNonce,
			id: $notification.data( 'id' ),
		};

		button.disabled = true;
		$notification.find( '.hcaptcha-dismiss-error' ).remove();

		const showError = ( message ) => {
			button.disabled = false;
			$( '<p>', { class: 'hcaptcha-dismiss-error', role: 'alert' } )
				.text( message || HCaptchaNotificationsObject.dismissNotificationError )
				.appendTo( $notification );
			normalizeNotificationHeight();
		};

		// noinspection JSVoidFunctionReturnValueUsed,JSCheckFunctionSignatures
		$.post( {
			url: HCaptchaNotificationsObject.ajaxUrl,
			data,
		} ).done( ( response ) => {
			if ( ! response?.success ) {
				showError( typeof response?.data === 'string' ? response.data : '' );
				return;
			}

			const index = $( notificationSelector ).index( $notification );
			if ( index < 0 ) {
				return;
			}

			// Navigation may have changed while the request was in progress.
			const visible = getVisibleNotificationIndex() === index;
			$notification.remove();
			$( resetRowSelector ).removeClass( 'hidden' );
			const $remaining = $( notificationSelector );
			if ( ! $remaining.length ) {
				$( notificationsSelector ).remove();
				return;
			}
			if ( visible ) {
				$remaining.eq( index % $remaining.length ).show();
			}

			setNavStatus();
			setButtons();
			normalizeNotificationHeight();
		} ).fail( () => showError() );
	}, true );

	function handleNavClick( event ) {
		let direction = 1;

		if ( $( event.target ).hasClass( 'prev' ) ) {
			direction = -1;
		}

		const index = getVisibleNotificationIndex();
		const newIndex = index + direction;

		if ( index >= 0 && newIndex !== index && newIndex >= 0 && newIndex < $notifications.length ) {
			$( $notifications[ index ] ).hide();
			$( $notifications[ newIndex ] ).show();
			setNavStatus();
			setButtons();
			normalizeNotificationHeight();
		}
	}

	// Test hook for Jest
	// noinspection JSUnresolvedReference
	if ( window.__hCaptchaTestMode ) {
		window.__notificationsTest = {
			handleNavClick,
			setNavStatus,
		};
	}

	$( optionsSelector ).on( 'click', navSelectors, handleNavClick );

	$( resetBtnSelector ).on( 'click', function() {
		const data = {
			action: HCaptchaNotificationsObject.resetNotificationAction,
			nonce: HCaptchaNotificationsObject.resetNotificationNonce,
		};

		// noinspection JSVoidFunctionReturnValueUsed,JSCheckFunctionSignatures
		$.post( {
			url: HCaptchaNotificationsObject.ajaxUrl,
			data,
		} ).done( function( response ) {
			if ( ! response.success ) {
				return;
			}

			$( resetRowSelector ).addClass( 'hidden' );

			if ( ! $( notificationsSelector ).hasClass( 'hcaptcha-setup-notice' ) ) {
				$( notificationsSelector ).remove();
				$( response.data ).insertBefore( sectionKeysSelector );
			}

			setNavStatus();
			setButtons();
			normalizeNotificationHeight();
			$( document ).trigger( 'wp-updates-notice-added' );
		} );
	} );

	setButtons();

	// Initialize notification heights.
	normalizeNotificationHeight();
	// Initialize navigation status on a load
	setNavStatus();
};

// Expose initializer for tests and potential manual bootstrapping
window.hCaptchaNotifications = notifications;

jQuery( document ).ready( notifications );
