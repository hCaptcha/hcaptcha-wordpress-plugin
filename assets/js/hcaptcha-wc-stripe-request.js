/* global jQuery */

import { queueProof } from './hcaptcha-upload.js';

const actions = [
	'wc_stripe_create_payment_intent',
	'wc_stripe_create_checkout_session',
	'wc_stripe_init_setup_intent',
];
const methodNames = [ 'payment_method', 'radio-control-wc-payment-method-options' ];
const waiting = new Set();

// Whether the visitor has started to use the page and has chosen a payment method.
let active = false;
let chosen = false;

for ( const type of [ 'pointerdown', 'keydown', 'change' ] ) {
	document.addEventListener( type, ( event ) => {
		active = true;
		chosen = chosen || ( type === 'change' && methodNames.includes( event.target.name ) );
	}, true );
}

// Stripe blocks the submitted form until all its methods are loaded, so nobody could solve the widget.
document.addEventListener( 'submit', ( event ) => waiting.forEach( ( release ) => release( event.target ) ), true );

/**
 * Wait until the visitor solves the widget or can expect a challenge.
 *
 * Stripe needs an intent to show some methods. The checkout can open with such a method, and the visitor
 * can solve the widget much later. A challenge or a jump to the widget at once would be a surprise.
 *
 * @param {HTMLElement} root    Widget container.
 * @param {string}      type    Stripe payment method type.
 * @param {Object}      request jQuery request.
 * @return {Promise<boolean>} Whether the request can have a response. False when the visitor submits the form without it.
 */
async function waitForVisitor( root, type, request ) {
	let released = false;
	let shown = false;
	const release = ( form ) => {
		released = form.contains( root );
	};

	waiting.add( release );

	try {
		while ( root.isConnected && request.state() === 'pending' ) {
			const widget = root.querySelector( '.h-captcha' );
			const automatic = widget?.dataset.size === 'invisible' || widget?.dataset.force === 'true';
			const ready = ! widget || ( automatic && active ) || root.querySelector( '[name="h-captcha-response"]' )?.value;
			const methods = [ ...document.querySelectorAll( 'input[type="radio"]' ) ];
			const method = methods.find( ( input ) => methodNames.includes( input.name ) && input.value === `stripe_${ type }` );
			const selected = ! method || method.checked;

			// The response belongs to the selected method.
			if ( selected && ready ) {
				return true;
			}

			if ( released && selected ) {
				return false;
			}

			// The order does not need this method.
			if ( released ) {
				request.abort();
			} else if ( selected && chosen && ! automatic && ! shown ) {
				shown = true;
				widget.scrollIntoView?.( { block: 'center' } );
			}

			await new Promise( ( resolve ) => window.setTimeout( resolve, 200 ) );
		}
	} finally {
		waiting.delete( release );
	}

	return true;
}

// Both Stripe UPE frontends initialize via jQuery.post before WooCommerce submits the order.
jQuery.ajaxPrefilter( ( options, original, request ) => {
	const url = new URL( options.url, document.baseURI );
	if ( url.origin !== window.location.origin || ! actions.includes( url.searchParams.get( 'wc-ajax' ) ) ) {
		return;
	}

	const create = options.xhr;
	options.xhr = function() {
		const xhr = create.call( this );
		const send = xhr.send.bind( xhr );
		xhr.send = async ( body ) => {
			const data = new URLSearchParams( body );
			const account = url.searchParams.get( 'wc-ajax' ) === 'wc_stripe_init_setup_intent'
				? document.querySelector( 'form#add_payment_method' ) : null;
			const accountNonce = account?.querySelector( '[name="woocommerce-add-payment-method-nonce"]' );
			if ( accountNonce ) {
				data.set( accountNonce.name, accountNonce.value );
				data.set( 'payment_method', account.querySelector( '[name="payment_method"]:checked' )?.value || 'stripe' );
			}
			// Stripe does not always send the order ID from the Pay for Order page.
			const order = account || document.querySelector( 'form#order_review' );
			let nonce = 'hcaptcha_wc_checkout_nonce';
			if ( account ) {
				nonce = 'hcaptcha_wc_add_payment_method_nonce';
			} else if ( order && ! order.querySelector( '.hcaptcha-wc-checkout-proof' ) ) {
				nonce = 'hcaptcha_wc_order_pay_nonce';
			}
			const fieldName = account ? nonce : 'hcaptcha-widget-id';
			const field = order ? order.querySelector( `[name="${ fieldName }"]` ) : document.querySelector( `[name="${ nonce }"]` );
			const root = field?.closest( '.hcaptcha-wc-checkout-proof, form, [data-block-name="woocommerce/checkout"]' );
			if ( ! root || ! await waitForVisitor( root, data.get( 'payment_method_type' ), request ) ) {
				send( accountNonce ? data.toString() : body );
				return;
			}
			// The server accepts the same response once more with the order.
			queueProof( root, request, nonce, data, ( proof ) => send( proof.toString() ), true );
		};
		return xhr;
	};
} );
