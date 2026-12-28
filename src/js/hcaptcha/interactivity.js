// A missing module or an unprocessed directive must not leave the widget unbound.
const HYDRATION_TIMEOUT = 5000;
const pending = new WeakSet();

/**
 * Check the actual ancestry because a block can also contain ordinary forms.
 *
 * @param {HTMLElement|null} widget hCaptcha element.
 * @return {boolean} Whether WordPress still needs to hydrate this widget.
 */
export function needsHydration( widget ) {
	return widget instanceof HTMLElement && ! widget.hCaptchaHydrated &&
		widget.hasAttribute( 'data-wp-init---hcaptcha' ) && !! widget.closest( '[data-wp-interactive]' );
}

/**
 * Keep the form intact between the WordPress DOM snapshot and hydration.
 *
 * @param {HTMLElement|null} widget hCaptcha element.
 * @return {boolean} Whether binding has been deferred.
 */
export function deferBinding( widget ) {
	if ( ! needsHydration( widget ) ) {
		return false;
	}

	if ( pending.has( widget ) ) {
		return true;
	}

	pending.add( widget );

	const resume = () => {
		clearTimeout( timeout );
		widget.removeEventListener( 'hCaptchaHydrated', resume );
		pending.delete( widget );
		widget.hCaptchaHydrated = true;

		if ( widget.isConnected ) {
			window.hCaptchaBindEvents( widget );
		}
	};
	const timeout = setTimeout( resume, HYDRATION_TIMEOUT );

	widget.addEventListener( 'hCaptchaHydrated', resume );

	return true;
}
