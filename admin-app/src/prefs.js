/**
 * Settings, More: formats and list options the server sends in the boot data.
 * The same rules as Bookalia\Services\Money::format_with() and front-app/src/prefs.js.
 */
import { __ } from '@wordpress/i18n';

export const prefs = () => ( window.bookaliaAdmin && window.bookaliaAdmin.prefs ) || {};

// Cents as text, with the symbol from setup (or "$") and the marks from Settings, Formats.
export const formatMoney = ( cents, setup ) => {
	const p = Object.assign( { position: 'auto', cents: 'when_needed', thousands: ',', decimal: '.' }, prefs().money || {}, setup || {} );
	const places = p.decimals === 0 ? 0 : 2;
	const value = Number( cents ) || 0;
	const scale = Math.pow( 10, places );
	const show = places === 0 || ( p.cents !== 'always' && value % scale === 0 ) ? 0 : places;
	const fixed = Math.abs( value / scale ).toFixed( show );
	const [ whole, frac ] = fixed.split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, p.thousands );
	// The minus goes in front of the symbol: "-$4.50", never "$-4.50".
	const sign = value < 0 ? '-' : '';
	const amount = grouped + ( frac ? p.decimal + frac : '' );
	const symbol = p.symbol || '$';
	const isCode = /^[A-Z]{3}$/.test( symbol );
	let place = p.position;
	if ( place === 'auto' ) {
		place = isCode ? 'after_space' : 'before';
	}
	const gap = isCode || /_space$/.test( place ) ? ' ' : '';
	return sign + ( /^before/.test( place ) ? symbol + gap + amount : amount + gap + symbol );
};

// "09:30" as "9:30 am", or "09:30" on a 24 hour clock. "24:00" is midnight at the end of the day.
export const clockText = ( hm ) => {
	const [ h, m ] = String( hm || '00:00' )
		.split( ':' )
		.map( ( x ) => parseInt( x, 10 ) || 0 );
	const h24 = h % 24;
	const mm = String( m ).padStart( 2, '0' );
	if ( prefs().time24 ) {
		return String( h === 24 ? 24 : h24 ).padStart( 2, '0' ) + ':' + mm;
	}
	return ( ( ( h24 + 11 ) % 12 ) + 1 ) + ':' + mm + ' ' + ( h24 >= 12 ? __( 'pm', 'bookalia' ) : __( 'am', 'bookalia' ) );
};

// Group names for free times.
export const groupNames = () => ( {
	morning: __( 'Morning', 'bookalia' ),
	afternoon: __( 'Afternoon', 'bookalia' ),
	evening: __( 'Evening', 'bookalia' ),
	night: __( 'Night', 'bookalia' ),
} );

const DEFAULT_GROUPS = [
	{ key: 'morning', start: '05:00' },
	{ key: 'afternoon', start: '12:00' },
	{ key: 'evening', start: '17:00' },
	{ key: 'night', start: '21:00' },
];

// Free times split into the groups from Settings, Booking form times: [ { key, label, times } ].
export const groupTimes = ( times, groups, timeOf ) => {
	const list = groups && groups.length ? groups : DEFAULT_GROUPS;
	const names = groupNames();
	const out = list.map( ( g ) => ( { key: g.key, label: names[ g.key ] || g.key, times: [] } ) );
	const early = list[ list.length - 1 ].key === 'night' ? out.length - 1 : 0;
	( times || [] ).forEach( ( t ) => {
		const hm = timeOf ? timeOf( t ) : t.time;
		let at = -1;
		list.forEach( ( g, i ) => {
			if ( hm >= g.start ) {
				at = i;
			}
		} );
		out[ at < 0 ? early : at ].times.push( t );
	} );
	return out.filter( ( g ) => g.times.length > 0 );
};

// The default phone country code.
export const phoneCode = () => prefs().phoneCode || '+61';

// Rows per page in lists.
export const perPage = ( fallback ) => parseInt( prefs().perPage, 10 ) || fallback;
