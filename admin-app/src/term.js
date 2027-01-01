/**
 * Business words that fit the business, like "client" in place of "customer".
 * The words come from the boot data (Settings, General, Words or the business type).
 *
 * term( 'staff' ) is "staff member", term( 'staff', 'plural' ) is "staff",
 * term( 'service', 'singular', true ) is "Service" for titles and buttons.
 */
import { __ } from '@wordpress/i18n';

const fallback = () => ( {
	staff: { singular: __( 'staff member', 'bookalia' ), plural: __( 'staff', 'bookalia' ) },
	service: { singular: __( 'service', 'bookalia' ), plural: __( 'services', 'bookalia' ) },
	customer: { singular: __( 'customer', 'bookalia' ), plural: __( 'customers', 'bookalia' ) },
	booking: { singular: __( 'booking', 'bookalia' ), plural: __( 'bookings', 'bookalia' ) },
	location: { singular: __( 'location', 'bookalia' ), plural: __( 'locations', 'bookalia' ) },
} );

let words = null;

/** Change the words after a save, so the screens use them at once. */
export function setTerms( next ) {
	words = next || null;
}

export const capital = ( w ) => ( w ? w.charAt( 0 ).toLocaleUpperCase() + w.slice( 1 ) : w );

export function term( key, form = 'singular', cap = false ) {
	const all = words || ( window.bookaliaAdmin && window.bookaliaAdmin.terms ) || fallback();
	const row = all[ key ] || fallback()[ key ] || {};
	const word = row[ 'plural' === form ? 'plural' : 'singular' ] || key;
	return cap ? capital( word ) : word;
}

export default term;
