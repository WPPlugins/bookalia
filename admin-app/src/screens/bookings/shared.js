/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Shared pieces for the Bookings list, the booking details drawer, the New booking
 * drawer and the Calendar.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { fm } from '../staff/ui';
import { money, fmtDur } from '../services/parts';
import { loc } from '../../locale';

export { fm, money, fmtDur };

let cache = null;
const listeners = [];

// The booking setup (services, staff, extras, statuses, currency), loaded once per page.
export function useBookingSetup() {
	const [ setup, setSetup ] = useState( cache );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		if ( cache ) {
			return undefined;
		}
		const done = ( s ) => setSetup( s );
		listeners.push( done );
		if ( 1 === listeners.length ) {
			api( 'bookings/setup' )
				.then( ( s ) => {
					cache = s;
					listeners.splice( 0 ).forEach( ( f ) => f( s ) );
				} )
				.catch( ( e ) => {
					listeners.splice( 0 );
					setError( e.message );
				} );
		}
		return () => {
			const i = listeners.indexOf( done );
			if ( i >= 0 ) {
				listeners.splice( i, 1 );
			}
		};
	}, [] );
	return { setup, error };
}

// Forget the setup, for example after statuses change.
export const resetBookingSetup = () => {
	cache = null;
};

// Pill classes for the built-in statuses. Custom statuses use their own colour.
const PILL = {
	pending: 'pill p-pend',
	confirmed: 'pill p-conf',
	in_progress: 'pill p-in',
	completed: 'pill p-done',
	no_show: 'pill p-canc',
	cancelled: 'pill p-canc',
};

export function StatusPill( { b } ) {
	const cls = PILL[ b.status ];
	return cls ? (
		<span className={ cls }>{ b.status_label }</span>
	) : (
		<span className="pill" style={ { background: b.status_color + '26', color: b.status_color } }>
			{ b.status_label }
		</span>
	);
}

const PAY = { paid: 'pill p-done', unpaid: 'pill p-pend', venue: 'pill p-mute' };

export function PayPill( { b } ) {
	return <span className={ b.total_cents ? PAY[ b.pay_status ] || 'pill p-mute' : 'pill p-mute' }>{ b.pay_label }</span>;
}

// Small labels from the server (add-ons can add some).
export function Badges( { b, small } ) {
	if ( ! b || ! b.badges || ! b.badges.length ) {
		return null;
	}
	return b.badges.map( ( x ) => (
		<span key={ x.key } className="pill" data-badge={ x.key } title={ x.title || undefined } style={ { background: ( x.color || '#5F6079' ) + '1F', color: x.color || '#5F6079', marginInlineStart: 6, fontSize: small ? 10 : undefined, padding: small ? '0 6px' : undefined, whiteSpace: 'nowrap' } }>
			{ x.label }
		</span>
	) );
}

// "2026-11-11" as "Wed 11 Nov", or "Today" and "Tomorrow".
export const dayLabel = ( iso, today ) => {
	if ( iso === today ) {
		return __( 'Today', 'bookalia' );
	}
	if ( today && iso === addDays( today, 1 ) ) {
		return __( 'Tomorrow', 'bookalia' );
	}
	const d = new Date( iso + 'T12:00:00' );
	return d.toLocaleDateString( loc(), { weekday: 'short', day: 'numeric', month: 'short' } );
};

// Add days to a Y-m-d date.
export const addDays = ( iso, n ) => {
	const d = new Date( iso + 'T12:00:00' );
	d.setDate( d.getDate() + n );
	return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
};

// Minutes since midnight from "09:30".
export const toMin = ( hm ) => {
	const [ h, m ] = String( hm || '0:0' ).split( ':' ).map( ( x ) => parseInt( x, 10 ) || 0 );
	return h * 60 + m;
};

// "09:30" from minutes.
export const toHm = ( min ) => String( Math.floor( min / 60 ) ).padStart( 2, '0' ) + ':' + String( min % 60 ).padStart( 2, '0' );

// The booking time as "Wed 11 Nov, 10:00 am to 11:00 am".
export const whenText = ( b, today ) =>
	sprintf(
		/* translators: 1: day, 2: start time, 3: end time. */ __( '%1$s, %2$s to %3$s', 'bookalia' ),
		dayLabel( b.date, today ),
		fm( b.time ),
		fm( b.end_time )
	);

// Soft background for a colour.
export const tint = ( c, a = 0.16 ) => {
	const h = String( c || '#5B4BF5' ).replace( '#', '' );
	const n = parseInt( h.length === 3 ? h.replace( /./g, '$&$&' ) : h, 16 );
	return 'rgba(' + ( ( n >> 16 ) & 255 ) + ',' + ( ( n >> 8 ) & 255 ) + ',' + ( n & 255 ) + ',' + a + ')';
};

/**
 * The services filter's options, grouped by category: [ id, name, heading, main heading ].
 * A subcategory's heading sits further right under its main category.
 *
 * @param {Array} services Services from bookings/setup, already in category order.
 * @return {Array} Options for FilterSelect.
 */
export const serviceOpts = ( services ) =>
	services.map( ( s ) => {
		let group = s.category || '';
		if ( group && s.parent ) {
			group = '\u00a0\u00a0\u00a0\u2514\u00a0' + group;
		}
		return [ String( s.id ), s.name, group, s.parent || '' ];
	} );
