/**
 * The Stripe card form (Payment Element) on the owner's site. Plain DOM, so the booking form,
 * the portal, the card page and an add-on's sales can all use it (window.bookaliaStripeCard).
 * Stripe's own script comes from js.stripe.com, as Stripe requires; WordPress prints it on
 * pages with the form when the card form on the site is turned on. The secret key never reaches the browser: only the publishable key and the
 * payment's client secret.
 */
import { __, sprintf } from '@wordpress/i18n';
import { appearanceFrom, errorKey, isClear, isDone } from './look';
import { safeUrl } from '../safeUrl';

let loading = null;

/**
 * Load Stripe.js once.
 *
 * @return {Promise<Function>} window.Stripe.
 */
export function loadStripe() {
	if ( window.Stripe ) {
		return Promise.resolve( window.Stripe );
	}
	if ( ! loading ) {
		// WordPress prints Stripe.js on the page (Settings, Payments, card form on the site).
		loading = new Promise( ( resolve, reject ) => {
			let waited = 0;
			const check = () => {
				if ( window.Stripe ) {
					resolve( window.Stripe );
					return;
				}
				waited += 100;
				if ( waited > 20000 ) {
					loading = null;
					reject( new Error( 'stripe' ) );
					return;
				}
				window.setTimeout( check, 100 );
			};
			check();
		} );
	}
	return loading;
}

/**
 * What the page around the form looks like, as real colours.
 *
 * @param {HTMLElement} el Box the form goes in.
 * @return {Object} accent, text, background, radius, font.
 */
function lookOf( el ) {
	const probe = document.createElement( 'span' );
	probe.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden;color:var(--bkf-ac);border-radius:var(--bkf-r)';
	el.appendChild( probe );
	const ps = window.getComputedStyle( probe );
	const accent = ps.color;
	const radius = ps.borderTopLeftRadius || '14px';
	el.removeChild( probe );
	const cs = window.getComputedStyle( el );
	let background = '';
	for ( let n = el; n && n.nodeType === 1; n = n.parentElement ) {
		const c = window.getComputedStyle( n ).backgroundColor;
		if ( ! isClear( c ) ) {
			background = c;
			break;
		}
	}
	return { accent, text: cs.color, background, radius, font: cs.fontFamily };
}

/**
 * Plain words for a Stripe error.
 *
 * @param {Object} error Stripe error.
 * @return {string} Message.
 */
export function errorText( error ) {
	const words = {
		funds: __( 'There is not enough money on this card. Try another card.', 'bookalia' ),
		expired: __( 'This card has expired. Try another card.', 'bookalia' ),
		cvc: __( 'The security code is not right. Check the 3 or 4 digits on the card.', 'bookalia' ),
		number: __( 'The card number is not right. Check it and try again.', 'bookalia' ),
		auth: __( 'Your bank did not confirm the payment. Try again, or use another card.', 'bookalia' ),
		processing: __( 'Something went wrong with the card. Try again in a moment.', 'bookalia' ),
		declined: __( 'Your card was declined. Try another card or ask your bank.', 'bookalia' ),
		network: __( 'We could not reach Stripe. Check your internet and try again.', 'bookalia' ),
	};
	const key = errorKey( error );
	if ( words[ key ] ) {
		return words[ key ];
	}
	// Form check messages (like "Your card number is incomplete.") are already plain and translated by Stripe.
	return ( error && 'validation_error' === error.type && error.message ) || __( 'The payment did not go through. Check the details and try again.', 'bookalia' );
}

const make = ( tag, cls, txt ) => {
	const n = document.createElement( tag );
	if ( cls ) {
		n.className = cls;
	}
	if ( txt ) {
		n.textContent = txt;
	}
	return n;
};

/**
 * Show the card form in a box.
 *
 * @param {HTMLElement} el           Box.
 * @param {Object}      cfg          key, clientSecret, returnUrl, cancelUrl, amount, label.
 * @param {Object}      [hooks]      Optional callbacks.
 * @param {Function}    [hooks.onPaid]   After paying, instead of going to returnUrl.
 * @param {Function}    [hooks.onCancel] "Pick another way to pay", instead of going to cancelUrl.
 * @return {Function} Removes the form again.
 */
export function mountCard( el, cfg, hooks = {} ) {
	let gone = false;
	el.textContent = '';
	const box = make( 'div', 'bkf-card bkf-cardpay' );
	const head = make( 'div', 'bkf-cardhead' );
	head.appendChild( make( 'b', '', cfg.label || __( 'Pay by card', 'bookalia' ) ) );
	if ( cfg.amount ) {
		head.appendChild( make( 'span', 'bkf-cardamt', cfg.amount ) );
	}
	const slot = make( 'div', 'bkf-cardel' );
	slot.appendChild( make( 'p', 'bkf-loading', __( 'Loading the card form…', 'bookalia' ) ) );
	const err = make( 'div', 'bkf-err' );
	err.setAttribute( 'role', 'alert' );
	err.hidden = true;
	/* translators: %s: amount, like $40.00. */
	const pay = make( 'button', 'bkf-btn pri bkf-cardbtn', cfg.amount ? sprintf( __( 'Pay %s', 'bookalia' ), cfg.amount ) : __( 'Pay now', 'bookalia' ) );
	pay.type = 'button';
	pay.disabled = true;
	const other = make( 'button', 'bkf-btn bkf-cardother', __( 'Pick another way to pay', 'bookalia' ) );
	other.type = 'button';
	const note = make( 'p', 'bkf-cardnote muted', __( 'Your card details go straight to Stripe. We never see or keep them.', 'bookalia' ) );
	const acts = make( 'div', 'bkf-act' );
	acts.append( pay, other );
	box.append( head, slot, err, acts, note );
	el.appendChild( box );

	const fail = ( msg ) => {
		err.textContent = msg;
		err.hidden = false;
	};
	other.addEventListener( 'click', () => {
		if ( hooks.onCancel ) {
			hooks.onCancel();
		} else if ( cfg.cancelUrl ) {
			window.location.href = safeUrl( cfg.cancelUrl ) || window.location.href;
		}
	} );

	loadStripe()
		.then( ( StripeJs ) => {
			if ( gone ) {
				return;
			}
			const stripe = StripeJs( cfg.key, { locale: ( window.bookaliaFront && window.bookaliaFront.locale ) || 'auto' } );
			const elements = stripe.elements( { clientSecret: cfg.clientSecret, appearance: appearanceFrom( lookOf( el ) ) } );
			const card = elements.create( 'payment', { layout: 'tabs' } );
			slot.textContent = '';
			card.mount( slot );
			card.on( 'ready', () => ( pay.disabled = false ) );
			pay.addEventListener( 'click', () => {
				pay.disabled = true;
				other.disabled = true;
				err.hidden = true;
				pay.dataset.label = pay.dataset.label || pay.textContent;
				pay.textContent = __( 'Paying…', 'bookalia' );
				// 3D Secure opens in a Stripe window on this page; some ways to pay leave and come back to returnUrl.
				stripe
					.confirmPayment( { elements, confirmParams: { return_url: safeUrl( cfg.returnUrl ) || window.location.href }, redirect: 'if_required' } )
					.then( ( { error, paymentIntent } ) => {
						if ( error ) {
							throw error;
						}
						if ( ! paymentIntent || ! isDone( paymentIntent.status ) ) {
							throw { type: 'card_error' };
						}
						if ( hooks.onPaid ) {
							hooks.onPaid( paymentIntent );
						} else {
							window.location.href = safeUrl( cfg.returnUrl ) || window.location.href;
						}
					} )
					.catch( ( e ) => {
						fail( errorText( e ) );
						pay.disabled = false;
						other.disabled = false;
						pay.textContent = pay.dataset.label;
					} );
			} );
		} )
		.catch( () => {
			slot.textContent = '';
			fail( __( 'The card form could not load. Check your internet, or pick another way to pay.', 'bookalia' ) );
		} );

	return () => {
		gone = true;
		el.textContent = '';
	};
}
