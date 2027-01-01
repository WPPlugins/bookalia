/**
 * Pure helpers for the Stripe card form: the Appearance that follows the site, and plain
 * words for Stripe's errors. No WordPress imports, so they can be tested with node --test.
 */

/**
 * Whether a computed colour is see-through (no colour of its own).
 *
 * @param {string} c Computed colour, like "rgba(0, 0, 0, 0)".
 * @return {boolean} True when transparent.
 */
export const isClear = ( c ) => ! c || 'transparent' === c || /rgba\([^)]*,\s*0\)$/.test( c.replace( /\s+/g, ' ' ).trim() );

/**
 * Light or dark, from a computed rgb() colour.
 *
 * @param {string} c Colour.
 * @return {boolean} True when the colour is dark.
 */
export const isDark = ( c ) => {
	const m = String( c || '' ).match( /rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)/ );
	if ( ! m ) {
		return false;
	}
	const [ r, g, b ] = [ m[ 1 ], m[ 2 ], m[ 3 ] ].map( Number );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b < 128;
};

/**
 * Stripe Appearance from what the page shows.
 *
 * @param {Object} s            Resolved look.
 * @param {string} s.accent     Accent colour.
 * @param {string} s.text       Text colour.
 * @param {string} s.background Page background behind the form.
 * @param {string} s.radius     Corner radius, like "14px".
 * @param {string} s.font       Font family.
 * @return {Object} Appearance for stripe.elements().
 */
export function appearanceFrom( s ) {
	const bg = isClear( s.background ) ? 'rgb(255, 255, 255)' : s.background;
	const dark = isDark( bg );
	const radius = parseInt( s.radius, 10 );
	const variables = {
		colorPrimary: s.accent || ( dark ? '#ffffff' : '#15142b' ),
		colorText: s.text || ( dark ? '#ffffff' : '#15142b' ),
		colorBackground: bg,
		colorDanger: dark ? '#ff8a80' : '#c62828',
		borderRadius: ( Number.isFinite( radius ) ? Math.min( 24, Math.max( 0, Math.round( radius * 0.7 ) ) ) : 10 ) + 'px',
		spacingUnit: '4px',
	};
	if ( s.font ) {
		// Stripe can only use system fonts or fonts it loads itself; the first family is enough.
		variables.fontFamily = s.font;
	}
	return { theme: dark ? 'night' : 'stripe', variables, rules: { '.Input': { padding: '12px' } } };
}

/**
 * Which plain message fits a Stripe error.
 *
 * @param {Object} error Stripe error: type, code, decline_code.
 * @return {string} Message key: declined, funds, expired, cvc, number, auth, processing, network or other.
 */
export function errorKey( error ) {
	const e = error || {};
	const code = e.decline_code || e.code || '';
	if ( 'insufficient_funds' === code ) {
		return 'funds';
	}
	if ( 'expired_card' === code ) {
		return 'expired';
	}
	if ( 'incorrect_cvc' === code || 'invalid_cvc' === code ) {
		return 'cvc';
	}
	if ( 'incorrect_number' === code || 'invalid_number' === code ) {
		return 'number';
	}
	if ( 'payment_intent_authentication_failure' === code || 'authentication_required' === code ) {
		return 'auth';
	}
	if ( 'processing_error' === code ) {
		return 'processing';
	}
	if ( 'card_error' === e.type ) {
		return 'declined';
	}
	if ( 'api_connection_error' === e.type ) {
		return 'network';
	}
	return 'other';
}

/**
 * Whether a PaymentIntent status means the money is on its way, so the customer can go on.
 *
 * @param {string} status PaymentIntent status.
 * @return {boolean} True when paid or still being processed by the bank.
 */
export const isDone = ( status ) => [ 'succeeded', 'processing', 'requires_capture' ].includes( status );
