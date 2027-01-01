/**
 * Helpers for the business opening hours. Weekdays are 0 (Monday) to 6 (Sunday),
 * the same as on the server.
 */
import { __, sprintf } from '@wordpress/i18n';
import { clockText } from '../prefs';

export const DAYS = () => [
	[ __( 'Monday', 'bookalia' ), __( 'Mon', 'bookalia' ) ],
	[ __( 'Tuesday', 'bookalia' ), __( 'Tue', 'bookalia' ) ],
	[ __( 'Wednesday', 'bookalia' ), __( 'Wed', 'bookalia' ) ],
	[ __( 'Thursday', 'bookalia' ), __( 'Thu', 'bookalia' ) ],
	[ __( 'Friday', 'bookalia' ), __( 'Fri', 'bookalia' ) ],
	[ __( 'Saturday', 'bookalia' ), __( 'Sat', 'bookalia' ) ],
	[ __( 'Sunday', 'bookalia' ), __( 'Sun', 'bookalia' ) ],
];

// To start with: open Monday to Friday, 9:00 am to 5:00 pm.
export const defaultWeek = () => [ 0, 1, 2, 3, 4, 5, 6 ].map( ( d ) => ( { open: d < 5, start: '09:00', end: '17:00' } ) );

// API rows ( { weekday, start, end } ) to one entry per day. Only the first range of a day is edited.
export const toWeek = ( hours ) => {
	const week = [ 0, 1, 2, 3, 4, 5, 6 ].map( () => ( { open: false, start: '09:00', end: '17:00' } ) );
	( hours || [] ).forEach( ( h ) => {
		const day = week[ h.weekday ];
		if ( day && ! day.open ) {
			week[ h.weekday ] = { open: true, start: h.start, end: h.end };
		}
	} );
	return week;
};

export const toRows = ( week ) =>
	week.map( ( d, i ) => ( d.open ? { weekday: i, start: d.start, end: d.end } : null ) ).filter( Boolean );

export const weekOk = ( week ) => week.every( ( d ) => ! d.open || ( /^\d\d:\d\d$/.test( d.start ) && /^\d\d:\d\d$/.test( d.end ) && d.end > d.start ) );

// 09:30 to "9:30 am", or 24 hour time when Settings, Formats says so.
export const clock = ( t ) => clockText( t );

// "Mon to Sat, 9:00 am to 6:00 pm", with a part for each run of days that share the same hours.
export const hoursText = ( hours ) => {
	const week = toWeek( hours );
	const short = DAYS().map( ( d ) => d[ 1 ] );
	const parts = [];
	let i = 0;
	while ( i < 7 ) {
		if ( ! week[ i ].open ) {
			i++;
			continue;
		}
		let j = i;
		while ( j + 1 < 7 && week[ j + 1 ].open && week[ j + 1 ].start === week[ i ].start && week[ j + 1 ].end === week[ i ].end ) {
			j++;
		}
		const days = i === j ? short[ i ] : sprintf( /* translators: 1: first day, 2: last day. */ __( '%1$s to %2$s', 'bookalia' ), short[ i ], short[ j ] );
		parts.push( sprintf( /* translators: 1: days, 2: opening time, 3: closing time. */ __( '%1$s, %2$s to %3$s', 'bookalia' ), days, clock( week[ i ].start ), clock( week[ i ].end ) ) );
		i = j + 1;
	}
	return parts.length ? parts.join( '; ' ) : __( 'No opening hours yet', 'bookalia' );
};
