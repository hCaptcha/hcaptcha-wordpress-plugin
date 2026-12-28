// eslint-disable-next-line import/no-unresolved -- WordPress provides this module through its import map.
import { getElement, store } from '@wordpress/interactivity';

store( 'hcaptcha', {
	callbacks: {
		init() {
			const { ref } = getElement();

			// The SDK may load either before or after this callback.
			ref.hCaptchaHydrated = true;
			ref.dispatchEvent( new Event( 'hCaptchaHydrated' ) );
		},
	},
} );
