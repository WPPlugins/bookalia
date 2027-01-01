/**
 * One line of booking history in plain words, for Recent activity and the bell:
 * [ initials, text, colour ].
 */
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../../term';

export const activityText = ( a ) => {
	const who = a.customer || __( 'Someone', 'bookalia' );
	switch ( a.action ) {
		case 'created':
			return [ 'NB', sprintf( /* translators: %s: customer. */ __( '%s booked', 'bookalia' ), who ), '#2563EB' ];
		case 'moved':
			return [ 'MV', sprintf( /* translators: 1: customer, 2: business word for booking. */ __( '%1$s’s %2$s was moved', 'bookalia' ), who, term( 'booking' ) ), '#8B5CF6' ];
		case 'paid':
			return [ '$', a.amount ? sprintf( /* translators: 1: customer, 2: amount. */ __( '%1$s paid %2$s', 'bookalia' ), who, a.amount ) : sprintf( /* translators: %s: customer. */ __( '%s paid', 'bookalia' ), who ), '#16A34A' ];
		case 'payment_started':
			return [ '$', sprintf( /* translators: %s: customer. */ __( '%s started to pay online', 'bookalia' ), who ), '#0E7C86' ];
		case 'paid_twice':
			return [ '$', sprintf( /* translators: %s: customer. */ __( '%s paid twice. Refund the second payment.', 'bookalia' ), who ), '#DC2626' ];
		case 'status':
			if ( 'cancelled' === a.to ) {
				return [ 'CX', sprintf( /* translators: %s: customer. */ __( '%s cancelled', 'bookalia' ), who ), '#DC2626' ];
			}
			if ( 'no_show' === a.to ) {
				return [ 'NS', sprintf( /* translators: %s: customer. */ __( '%s did not come', 'bookalia' ), who ), '#DC2626' ];
			}
			return [ 'ST', sprintf( /* translators: 1: customer, 2: business word for booking. */ __( '%1$s’s %2$s changed status', 'bookalia' ), who, term( 'booking' ) ), '#A16207' ];
		case 'checked_in':
			return [ 'IN', sprintf( /* translators: %s: customer. */ __( '%s checked in', 'bookalia' ), who ), '#0D9488' ];
		case 'reason':
			return [ 'CX', sprintf( /* translators: %s: customer. */ __( '%s said why they cancelled', 'bookalia' ), who ), '#DC2626' ];
		default:
			return [ '•', sprintf( /* translators: 1: customer, 2: business word for booking. */ __( '%1$s’s %2$s changed', 'bookalia' ), who, term( 'booking' ) ), '#5F6079' ];
	}
};

/**
 * A drawn icon for each kind of history line, for Recent activity.
 *
 * @param {Object} a History line.
 * @return {string} Icon name from icons.js.
 */
export const activityIcon = ( a ) => {
	switch ( a.action ) {
		case 'created':
			return 'calcheck';
		case 'moved':
			return 'calmove';
		case 'paid':
			return 'coins';
		case 'payment_started':
			return 'card';
		case 'paid_twice':
			return 'coins';
		case 'status':
			if ( 'cancelled' === a.to ) {
				return 'xcircle';
			}
			if ( 'no_show' === a.to ) {
				return 'userx';
			}
			return 'edit';
		case 'checked_in':
			return 'login';
		case 'reason':
			return 'xcircle';
		default:
			return 'edit';
	}
};
