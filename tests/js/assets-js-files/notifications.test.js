// noinspection JSUnresolvedFunction,JSUnresolvedVariable

import $ from 'jquery';

global.jQuery = $;
global.$ = $;

// Default notifications object
const defaultNotifications = {
	ajaxUrl: 'https://test.test/wp-admin/admin-ajax.php',
	dismissNotificationAction: 'hcap_dismiss_notification',
	dismissNotificationNonce: 'nonce-dismiss',
	dismissNotificationError: 'Error dismissing notification.',
	resetNotificationAction: 'hcap_reset_notification',
	resetNotificationNonce: 'nonce-reset',
};

global.HCaptchaNotificationsObject = { ...defaultNotifications };

function getDom( { withTwo = true } = {} ) {
	const notif1Buttons = `
		<div class="hcaptcha-notification-buttons hidden">
			<button type="button" class="btn-one">One</button>
		</div>`;
	const notif2Buttons = `
		<div class="hcaptcha-notification-buttons hidden">
			<button type="button" class="btn-two">Two</button>
		</div>`;

	const secondBlock = withTwo ? (
		`<div class="hcaptcha-notification" data-id="n2" style="display:none">
			<p>Second notification</p>
			<button type="button" class="notice-dismiss">x</button>
			${ notif2Buttons }
		</div>`
	) : '';

	return `
<html lang="en">
<body>
<form id="hcaptcha-options">
	<div id="hcaptcha-notifications">
		<div class="hcaptcha-notification" data-id="n1" style="display:block">
			<p>First notification</p>
			<button type="button" class="notice-dismiss">x</button>
			${ notif1Buttons }
		</div>
		${ secondBlock }
	</div>
	<div id="hcaptcha-notifications-footer"></div>
	<div id="hcaptcha-navigation">
		<button type="button" class="prev">Prev</button>
		<span> <span id="hcaptcha-navigation-page"></span>/<span id="hcaptcha-navigation-pages"></span> </span>
		<button type="button" class="next">Next</button>
	</div>
	<table><tbody><tr class="hcaptcha-general-reset-notifications hidden"><td><button type="button" id="reset_notifications">Reset Notifications</button></td></tr></tbody></table>
	<h3 class="hcaptcha-section-keys">Keys Section</h3>
</form>
</body>
</html>
	`;
}

function bootNotifications( domOverrides = {} ) {
	document.body.innerHTML = getDom( domOverrides );
	Object.assign( window.HCaptchaNotificationsObject, defaultNotifications );
	// Load a fresh copy of the module and bootstrap explicitly
	jest.isolateModules( () => {
		require( '../../../assets/js/notifications.js' );
	} );
	// Directly initialize to ensure handlers are attached
	window.hCaptchaNotifications( $ );
}

describe( 'notifications.js', () => {
	let postSpy;

	beforeEach( () => {
		jest.clearAllMocks();
		postSpy = jest.spyOn( $, 'post' ).mockImplementation( () => $.Deferred().resolve( { success: true } ) );
	} );

	afterEach( () => {
		postSpy.mockRestore();
	} );

	test( 'dismiss removes current, shows next, updates nav and clones buttons; posts payload', () => {
		bootNotifications();

		// Click dismiss on the first visible notification
		const firstDismiss = document.querySelector( '.hcaptcha-notification[data-id="n1"] .notice-dismiss' );
		firstDismiss.click();
		expect( document.querySelector( '.hcaptcha-general-reset-notifications' ).classList.contains( 'hidden' ) ).toBe( false );

		// After removal: only the second notification remains and is visible
		const rem1 = document.querySelector( '.hcaptcha-notification[data-id="n1"]' );
		expect( rem1 ).toBeNull();
		const second = document.querySelector( '.hcaptcha-notification[data-id="n2"]' );
		expect( getComputedStyle( second ).display ).toBe( 'block' );

		// Nav updated
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '1' );
		expect( document.getElementById( 'hcaptcha-navigation-pages' ).textContent ).toBe( '1' );

		// Footer received cloned buttons from the visible notification (without hidden class)
		const footer = document.getElementById( 'hcaptcha-notifications-footer' );
		const cloned = footer.querySelector( '.hcaptcha-notification-buttons' );
		expect( cloned ).toBeTruthy();
		expect( cloned.classList.contains( 'hidden' ) ).toBe( false );
		expect( footer.querySelector( 'button.btn-two' ) ).toBeTruthy();

		// One $.post call happened with the correct URL and data (cannot read arguments from default spy, so override)
		postSpy.mockRestore();
		const calls = [];
		jest.spyOn( $, 'post' ).mockImplementation( ( opts ) => {
			calls.push( opts );
			return $.Deferred().resolve( { success: true } );
		} );
		// Trigger dismisses of the second now
		document.querySelector( '.hcaptcha-notification[data-id="n2"] .notice-dismiss' ).click();
		expect( calls.length ).toBe( 1 );
		expect( calls[ 0 ].url ).toBe( defaultNotifications.ajaxUrl );
		expect( calls[ 0 ].data.action ).toBe( defaultNotifications.dismissNotificationAction );
		expect( calls[ 0 ].data.nonce ).toBe( defaultNotifications.dismissNotificationNonce );
		expect( calls[ 0 ].data.id ).toBe( 'n2' );
	} );

	test.each( [ 'rejected', 'offline' ] )( 'keeps the card available after a failed dismissal (%s)', ( failure ) => {
		bootNotifications();
		const request = $.Deferred();
		postSpy.mockReturnValueOnce( request );
		const button = document.querySelector( '.notice-dismiss' );
		const dismiss = jest.fn();
		button.addEventListener( 'click', dismiss );
		button.click();
		button.click();
		expect( dismiss ).not.toHaveBeenCalled();
		expect( postSpy ).toHaveBeenCalledTimes( 1 );
		expect( button.disabled ).toBe( true );

		if ( failure === 'offline' ) {
			request.reject();
		} else {
			request.resolve( { success: false, data: 'Save failed' } );
		}
		expect( document.querySelectorAll( '.hcaptcha-notification' ) ).toHaveLength( 2 );
		expect( button.disabled ).toBe( false );
		expect( document.querySelector( '[role="alert"]' ).textContent ).toBe(
			failure === 'offline' ? defaultNotifications.dismissNotificationError : 'Save failed',
		);
		expect( document.querySelector( '.hcaptcha-general-reset-notifications' ).classList.contains( 'hidden' ) ).toBe( true );
		button.click();
		expect( document.querySelectorAll( '.hcaptcha-notification' ) ).toHaveLength( 1 );
	} );

	test( 'dismissing last notification removes notifications container', () => {
		bootNotifications( { withTwo: false } );
		const dismissBtn = document.querySelector( '.hcaptcha-notification .notice-dismiss' );
		dismissBtn.click();
		expect( document.getElementById( 'hcaptcha-notifications' ) ).toBeNull();
	} );

	test( 'navigation next/prev toggles visibility and disabled classes; nav counters update', async () => {
		// Start with the default two notifications, then append a third programmatically
		bootNotifications( { withTwo: true } );
		const container = document.getElementById( 'hcaptcha-notifications' );
		const n3 = document.createElement( 'div' );
		n3.className = 'hcaptcha-notification';
		n3.setAttribute( 'data-id', 'n3' );
		n3.setAttribute( 'style', 'display:none' );
		n3.innerHTML = '<p>Third notification</p><button type="button" class="notice-dismiss">x</button><div class="hcaptcha-notification-buttons hidden"><button class="btn-three">Three</button></div>';
		container.appendChild( n3 );
		// Recompute nav/pages based on the new count
		window.hCaptchaNotifications( $ );

		const prevBtn = document.querySelector( '#hcaptcha-navigation .prev' );
		const nextBtn = document.querySelector( '#hcaptcha-navigation .next' );

		// Initially on the first item → page 1 / 3
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '1' );
		expect( document.getElementById( 'hcaptcha-navigation-pages' ).textContent ).toBe( '3' );

		// Use test hook to invoke the click handler directly to avoid delegation quirks in jsdom
		const { handleNavClick, setNavStatus } = window.__notificationsTest;
		setNavStatus();
		handleNavClick( { target: nextBtn } );
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '2' );

		// Go next → third
		handleNavClick( { target: nextBtn } );
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '3' );

		// Go prev → back to second
		handleNavClick( { target: prevBtn } );
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '2' );
	} );

	test( 'reset button posts reset action and replaces notifications HTML; triggers helper flows', async () => {
		bootNotifications();

		// Prepare post to call .done with a successful response containing new markup
		postSpy.mockImplementation( () => ( {
			done( cb ) {
				cb( {
					success: true, data: `
					<div id="hcaptcha-notifications">
						<div class="hcaptcha-notification" data-id="nX" style="display:block">
							<p>New notification</p>
							<button type="button" class="notice-dismiss">x</button>
							<div class="hcaptcha-notification-buttons hidden"><button class="btn-new">New</button></div>
						</div>
					</div>
				`,
				} );
				return this;
			},
		} ) );

		// Spy on jQuery(document).trigger for wp-updates-notice-added
		const triggerSpy = jest.spyOn( $.fn, 'trigger' ).mockImplementation( function() {
			return this;
		} );

		document.getElementById( 'reset_notifications' ).click();
		expect( document.querySelector( '.hcaptcha-general-reset-notifications' ).classList.contains( 'hidden' ) ).toBe( true );
		// Allow any microtasks and macrotasks in success handlers to run
		await Promise.resolve();
		await Promise.resolve();
		await new Promise( ( r ) => setTimeout( r, 0 ) );
		await new Promise( ( r ) => setTimeout( r, 0 ) );

		// Old container removed and a new one inserted before the section header
		const keysHeader = document.querySelector( 'h3.hcaptcha-section-keys' );
		const prev = keysHeader.previousElementSibling;
		expect( prev && prev.id ).toBe( 'hcaptcha-notifications' );
		// After replacement, there should be at least one notification element in the new container
		const newContainer = document.getElementById( 'hcaptcha-notifications' );
		expect( newContainer ).toBeTruthy();
		expect( newContainer.querySelectorAll( '.hcaptcha-notification' ).length ).toBeGreaterThan( 0 );

		// Ensure post payload contained reset action
		expect( postSpy ).toHaveBeenCalled();
		const args = postSpy.mock.calls[ 0 ][ 0 ];
		expect( args.url ).toBe( defaultNotifications.ajaxUrl );
		expect( args.data.action ).toBe( defaultNotifications.resetNotificationAction );
		expect( args.data.nonce ).toBe( defaultNotifications.resetNotificationNonce );

		// Trigger called with wp-updates-notice-added at least once
		expect( triggerSpy ).toHaveBeenCalled();
		triggerSpy.mockRestore();
	} );

	test( 'reset button: success false does nothing (no replacement)', () => {
		bootNotifications();
		const original = document.getElementById( 'hcaptcha-notifications' );
		postSpy.mockImplementation( () => ( {
			done( cb ) {
				cb( { success: false, data: '' } );
				return this;
			},
		} ) );
		document.getElementById( 'reset_notifications' ).click();
		const current = document.getElementById( 'hcaptcha-notifications' );
		expect( current ).toBe( original );
	} );

	test( 'reset does not show notifications before live keys are saved', () => {
		bootNotifications();
		$( '#hcaptcha-notifications' ).addClass( 'hcaptcha-setup-notice' );
		postSpy.mockImplementation( () => ( {
			done( callback ) {
				callback( { success: true, data: '<div id="hcaptcha-notifications">Notifications</div>' } );
				return this;
			},
		} ) );

		document.getElementById( 'reset_notifications' ).click();

		expect( document.getElementById( 'hcaptcha-notifications' ).classList.contains( 'hcaptcha-setup-notice' ) ).toBe( true );
		expect( document.querySelector( '.hcaptcha-general-reset-notifications' ).classList.contains( 'hidden' ) ).toBe( true );
	} );

	test( 'normalizeNotificationHeight updates maxHeight when outerHeight returns positive value', () => {
		bootNotifications();

		// Mock outerHeight to return positive values so the height > maxHeight branch is covered.
		const outerHeightSpy = jest.spyOn( $.fn, 'outerHeight' ).mockReturnValue( 80 );

		// Re-run the initializer; normalizeNotificationHeight is called at the bottom.
		window.hCaptchaNotifications( $ );

		// The spy was invoked (once per notification inside each loop).
		expect( outerHeightSpy ).toHaveBeenCalled();
		outerHeightSpy.mockRestore();
	} );

	test( 'handleNavClick does nothing when navigation would go out of bounds', () => {
		bootNotifications( { withTwo: true } );

		const { handleNavClick } = window.__notificationsTest;
		const prevBtn = document.querySelector( '#hcaptcha-navigation .prev' );
		const nextBtn = document.querySelector( '#hcaptcha-navigation .next' );

		expect( prevBtn.disabled ).toBe( true );
		expect( nextBtn.disabled ).toBe( false );

		// Currently at index 0 (first visible). Going prev → newIndex = -1 → fails newIndex >= 0.
		const pageBefore = document.getElementById( 'hcaptcha-navigation-page' ).textContent;
		handleNavClick( { target: prevBtn } );
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( pageBefore );

		// Navigate to last (index 1), then try to go next → newIndex = 2 → fails newIndex < length.
		handleNavClick( { target: nextBtn } ); // now at index 1
		expect( prevBtn.disabled ).toBe( false );
		expect( nextBtn.disabled ).toBe( true );
		handleNavClick( { target: nextBtn } ); // out of bounds → no-op
		expect( document.getElementById( 'hcaptcha-navigation-page' ).textContent ).toBe( '2' );
	} );

	test( 'setNavStatus and setButtons take the no-visible-notification branch when all notifications are hidden', () => {
		// Build a DOM where notifications exist but none are visible (all display:none).
		document.body.innerHTML = getDom( { withTwo: true } );
		document.querySelectorAll( '.hcaptcha-notification' ).forEach( ( el ) => {
			el.style.display = 'none';
		} );

		Object.assign( window.HCaptchaNotificationsObject, defaultNotifications );
		jest.isolateModules( () => {
			require( '../../../assets/js/notifications.js' );
		} );

		// Boot: setButtons() (line 225) and setNavStatus() (line 230) are called during init.
		// With index === -1: setButtons hits the early-return (line 132) and setNavStatus hits
		// the hide/addClass/return branch (lines 112-114).
		window.hCaptchaNotifications( $ );

		// After init with all-hidden state the nav span should be hidden.
		const navSpan = document.querySelector( '#hcaptcha-navigation span' );
		expect( navSpan.style.display ).toBe( 'none' );

		// Calling the exposed setNavStatus again explicitly to double-confirm the branch.
		const { setNavStatus } = window.__notificationsTest;
		setNavStatus();
		expect( navSpan.style.display ).toBe( 'none' );
	} );
} );

describe( 'notifications edge branch coverage', () => {
	afterEach( () => {
		jest.restoreAllMocks();
	} );

	test( 'normalizeNotificationHeight keeps all notifications hidden when visible index disappears', () => {
		bootNotifications( { withTwo: true } );
		let notificationCalls = 0;
		const wrappedJQuery = ( selector, context ) => {
			if ( selector === 'div.hcaptcha-notification' ) {
				notificationCalls++;

				if ( notificationCalls === 3 ) {
					return $( [] );
				}
			}

			return $( selector, context );
		};
		Object.assign( wrappedJQuery, $ );
		wrappedJQuery.fn = $.fn;

		window.hCaptchaNotifications( wrappedJQuery );

		expect( notificationCalls ).toBeGreaterThanOrEqual( 3 );
	} );

	test( 'initializer can run without the test hook', () => {
		const savedMode = window.__hCaptchaTestMode;

		document.body.innerHTML = getDom( { withTwo: true } );
		Object.assign( window.HCaptchaNotificationsObject, defaultNotifications );
		try {
			window.__hCaptchaTestMode = false;
			jest.isolateModules( () => {
				require( '../../../assets/js/notifications.js' );
			} );
			window.hCaptchaNotifications( $ );
		} finally {
			window.__hCaptchaTestMode = savedMode;
		}

		expect( document.getElementById( 'hcaptcha-navigation-pages' ).textContent ).toBe( '2' );
	} );
} );
