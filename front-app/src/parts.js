/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Small pieces the booking form, slip and portal share.
 */
import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { prefs, groupTimes } from './prefs';
import { fm, addDays, dateLocale } from './util';

export const Check = () => (
	<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
		<path d="M5 12l5 5 9-10"></path>
	</svg>
);

export const Bolt = () => (
	<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" aria-hidden="true">
		<path d="M13 2L4 14h7l-1 8 10-13h-7z"></path>
	</svg>
);

// A part that folds open and shut. Its content leaves the page once it has closed.
export function Fold( { open, children } ) {
	const [ show, setShow ] = useState( open );
	const [ on, setOn ] = useState( open );
	useEffect( () => {
		if ( open ) {
			setShow( true );
			const raf = window.requestAnimationFrame( () => window.requestAnimationFrame( () => setOn( true ) ) );
			return () => window.cancelAnimationFrame( raf );
		}
		setOn( false );
		// With reduced motion there is no closing animation to wait for.
		const still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		const t = window.setTimeout( () => setShow( false ), still ? 0 : 540 );
		return () => window.clearTimeout( t );
	}, [ open ] );
	return (
		<div className={ 'bkf-fold' + ( on ? ' on' : '' ) }>
			{ /* While it closes, the content is still drawn: keep it out of reach of keyboards and screen readers. */ }
			<div aria-hidden={ open ? undefined : 'true' } inert={ open ? undefined : '' }>
				{ show && children }
			</div>
		</div>
	);
}

export function Search( { id, label, value, onChange } ) {
	return (
		<label className="bkf-search">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
				<circle cx="11" cy="11" r="7"></circle>
				<path d="M20 20l-3.5-3.5"></path>
			</svg>
			<input id={ id } type="search" placeholder={ label } aria-label={ label } value={ value } onChange={ ( e ) => onChange( e.target.value ) } autoComplete="off" />
		</label>
	);
}

// Counts to a new number, so a total never just jumps.
export function useCount( to ) {
	const [ n, setN ] = useState( to );
	const from = useRef( to );
	useEffect( () => {
		const start = from.current;
		from.current = to;
		if ( start === to || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			setN( to );
			return undefined;
		}
		const t0 = window.performance.now();
		let raf = 0;
		const tick = ( t ) => {
			const k = Math.min( 1, ( t - t0 ) / 380 );
			setN( Math.round( start + ( to - start ) * ( 1 - Math.pow( 1 - k, 3 ) ) ) );
			if ( k < 1 ) {
				raf = window.requestAnimationFrame( tick );
			}
		};
		raf = window.requestAnimationFrame( tick );
		return () => window.cancelAnimationFrame( raf );
	}, [ to ] );
	return n;
}

// The days in a row, with a small bar for how many times are left.
export function DayStrip( { days, map, value, onPick } ) {
	const most = Math.max( 1, ...days.map( ( d ) => ( ( map && map[ d ] ) || [] ).length ) );
	return (
		<div className="bkf-days">
			{ days.map( ( d ) => {
				const n = ( ( map && map[ d ] ) || [] ).length;
				const date = new Date( d + 'T12:00:00' );
				return (
					<button key={ d } type="button" className={ 'bkf-dy' + ( d === value ? ' on' : '' ) } disabled={ map && ! n } aria-pressed={ d === value } onClick={ () => onPick( d ) }>
						<small>{ date.toLocaleDateString( dateLocale(), { weekday: 'short' } ) }</small>
						<b>{ date.getDate() }</b>
						<i>
							<u style={ { width: Math.round( ( n / most ) * 100 ) + '%' } }></u>
						</i>
					</button>
				);
			} ) }
		</div>
	);
}

// "2026-11" moved by some months.
export const addMonths = ( ym, n ) => {
	const [ y, m ] = ym.split( '-' ).map( ( x ) => parseInt( x, 10 ) );
	const d = new Date( y, m - 1 + n, 1 );
	return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' );
};

// The first and last day of a month, as "2026-11-01" and "2026-11-30".
export const monthEnds = ( ym ) => {
	const [ y, m ] = ym.split( '-' ).map( ( x ) => parseInt( x, 10 ) );
	return [ ym + '-01', ym + '-' + String( new Date( y, m, 0 ).getDate() ).padStart( 2, '0' ) ];
};

// A month calendar. Free days have a dot: green with many times left, amber with a few.
export function MonthCal( { month, map, value, onPick, onMonth, canPrev, canNext, weekStart, today } ) {
	const [ y, m ] = month.split( '-' ).map( ( x ) => parseInt( x, 10 ) );
	const first = new Date( y, m - 1, 1 );
	const count = new Date( y, m, 0 ).getDate();
	const start = 'sunday' === weekStart ? 0 : 1;
	const blanks = ( first.getDay() - start + 7 ) % 7;
	const names = [];
	for ( let i = 0; i < 7; i++ ) {
		// 2023-01-01 was a Sunday.
		const d = new Date( 2023, 0, 1 + ( ( start + i ) % 7 ) );
		names.push( [ d.toLocaleDateString( dateLocale(), { weekday: 'narrow' } ), d.toLocaleDateString( dateLocale(), { weekday: 'long' } ) ] );
	}
	const cells = [];
	for ( let i = 0; i < blanks; i++ ) {
		cells.push( <span key={ 'b' + i } className="bkf-cd blank" aria-hidden="true"></span> );
	}
	for ( let d = 1; d <= count; d++ ) {
		const iso = month + '-' + String( d ).padStart( 2, '0' );
		const n = ( ( map && map[ iso ] ) || [] ).length;
		const date = new Date( iso + 'T12:00:00' );
		const label = date.toLocaleDateString( dateLocale(), { weekday: 'long', day: 'numeric', month: 'long' } ) + ', ' + ( n ? text( 'form.free_times_left', __( 'free times left', 'bookalia' ) ) : text( 'form.no_free_times', __( 'no free times', 'bookalia' ) ) );
		cells.push(
			<button
				key={ iso }
				type="button"
				className={ 'bkf-cd' + ( iso === value ? ' on' : '' ) + ( n ? '' : ' off' ) + ( iso === today ? ' today' : '' ) }
				disabled={ ! n }
				aria-pressed={ iso === value }
				aria-label={ label }
				data-date={ iso }
				onClick={ () => onPick( iso ) }
			>
				{ d }
				{ n > 0 && <i className={ n > 6 ? 'many' : 'few' }></i> }
			</button>
		);
	}
	return (
		<div className="bkf-cal">
			<div className="bkf-calh">
				<button type="button" className="bkf-cnav" disabled={ ! canPrev } onClick={ () => onMonth( -1 ) } aria-label={ text( 'form.previous_month', __( 'Previous month', 'bookalia' ) ) }>
					‹
				</button>
				<b aria-live="polite">{ first.toLocaleDateString( dateLocale(), { month: 'long', year: 'numeric' } ) }</b>
				<button type="button" className="bkf-cnav" disabled={ ! canNext } onClick={ () => onMonth( 1 ) } aria-label={ text( 'form.next_month', __( 'Next month', 'bookalia' ) ) }>
					›
				</button>
			</div>
			<div className={ 'bkf-calg' + ( map ? '' : ' wait' ) }>
				{ names.map( ( w ) => (
					<abbr key={ w[ 1 ] } className="bkf-cw" title={ w[ 1 ] }>
						{ w[ 0 ] }
					</abbr>
				) ) }
				{ cells }
			</div>
		</div>
	);
}

// The visitor's own time zone, when Settings, Website shows free times there and it is
// not the business's time zone. "" otherwise.
export const visitorZone = ( business ) => {
	if ( ! prefs().customerZone ) {
		return '';
	}
	try {
		const zone = window.Intl.DateTimeFormat().resolvedOptions().timeZone;
		return zone && zone !== business ? zone : '';
	} catch ( e ) {
		return '';
	}
};

// An ISO time as [ "YYYY-MM-DD", "HH:MM" ] in a time zone.
const inZone = ( stamp, zone ) => {
	const d = new Date( stamp );
	const date = new window.Intl.DateTimeFormat( 'en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' } ).format( d );
	const hm = new window.Intl.DateTimeFormat( 'en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } ).format( d );
	return [ date, hm ];
};

// Free times in the groups from Settings, Booking form times. With `zone`, times show in
// the visitor's time zone, with a note when that falls on another day.
// The end of a time: from the server's end, or the start plus the length.
const endOf = ( t, length ) => {
	if ( t.end ) {
		return t.end;
	}
	return t.start && length ? new Date( new Date( t.start ).getTime() + length * 60000 ).toISOString() : '';
};

/**
 * Time buttons. Settings, Booking form can also show taken times greyed out (`booked`),
 * start and end (`showEnd` with `length`), and places left on group times (`places`).
 *
 * @param {Object} props Props.
 */
export function Slots( { times, value, onPick, disabled, zone, day, booked, showEnd, places, length } ) {
	const local = ( t ) => ( zone && t.start ? inZone( t.start, zone ) : [ day, t.time ] );
	const clock = ( t ) => {
		const [ d, hm ] = local( t );
		if ( ! zone || ! day || d === day ) {
			return fm( hm );
		}
		return sprintf(
			d > day
				? text( 'form.next_day', /* translators: %s: a time. */ __( '%s next day', 'bookalia' ) )
				: text( 'form.day_before', /* translators: %s: a time. */ __( '%s day before', 'bookalia' ) ),
			fm( hm )
		);
	};
	const label = ( t ) => {
		if ( ! showEnd || ! length ) {
			return clock( t );
		}
		const end = endOf( t, length );
		const hm = zone && end ? inZone( end, zone )[ 1 ] : addMinutes( t.time, length );
		/* translators: 1: start time, 2: end time. */
		return sprintf( text( 'form.to', __( '%1$s to %2$s', 'bookalia' ) ), clock( t ), fm( hm ) );
	};
	const all = booked && booked.length ? times.concat( booked.map( ( b ) => Object.assign( { taken: true }, b ) ) ).sort( ( a, b ) => ( a.start && b.start ? a.start.localeCompare( b.start ) : a.time.localeCompare( b.time ) ) ) : times;
	return (
		<div className={ 'bkf-rise' + ( showEnd ? ' bkf-wide' : '' ) } key={ times.length ? times[ 0 ].time + times.length : 'none' }>
			{ groupTimes( all, prefs().timeGroups, ( t ) => local( t )[ 1 ] ).map( ( g ) => (
				<div key={ g.key } className="bkf-sgrp">
					<div className="bkf-flab">{ g.label }</div>
					<div className="bkf-slots">
						{ g.times.map( ( t ) =>
							t.taken ? (
								<button key={ 'x' + t.time } type="button" className="bkf-slot taken" disabled aria-label={ sprintf( text( 'form.booked', /* translators: %s: a time. */ __( '%s, booked', 'bookalia' ) ), label( t ) ) }>
									{ label( t ) }
								</button>
							) : (
								<button key={ t.time } type="button" className={ 'bkf-slot' + ( value === t.time ? ' on' : '' ) } aria-pressed={ value === t.time } disabled={ disabled && disabled( t ) } onClick={ () => onPick( t ) }>
									{ label( t ) }
									{ places && t.spots_left > 0 && <small className="bkf-left">{ sprintf( /* translators: %d: places left. */ _n( '%d place left', '%d places left', t.spots_left, 'bookalia' ), t.spots_left ) }</small> }
								</button>
							)
						) }
					</div>
				</div>
			) ) }
		</div>
	);
}

// "HH:MM" plus minutes, as "HH:MM".
const addMinutes = ( hm, m ) => {
	const [ h, mi ] = String( hm ).split( ':' ).map( Number );
	const t = ( ( ( h * 60 + mi + ( m || 0 ) ) % 1440 ) + 1440 ) % 1440;
	return String( Math.floor( t / 60 ) ).padStart( 2, '0' ) + ':' + String( t % 60 ).padStart( 2, '0' );
};

// The QR code comes from Bookalia's own server as an SVG image.
export const Qr = ( { svg, label } ) => <div className="bkf-qr" role="img" aria-label={ label } dangerouslySetInnerHTML={ { __html: svg } }></div>;

/**
 * Extra fields when a customer moves or cancels a booking (an add-on adds a reason and
 * "this visit or all later visits"). Returns [ fields( kind ), values to send, clear ].
 *
 * @param {Object} b The booking.
 */
export function useChangeFields( b ) {
	const [ extra, setExtra ] = useState( {} );
	const fields = ( kind ) => applyFilters( 'bookalia.portal.changeFields', null, { kind, booking: b, value: extra, set: ( p ) => setExtra( ( e ) => Object.assign( {}, e, p ) ) } );
	return [ fields, extra, () => setExtra( {} ) ];
}

/**
 * Extra parts before the button of a website form (login, code, register, booking). Bookalia
 * An add-on adds a spam check here. Values go into the data sent with bookalia.account.data.
 *
 * @param {Object} props       Props.
 * @param {string} props.kind  login, code, register or reset.
 * @param {string} props.error The last error, so a check can start again.
 */
export function FormExtras( { kind, error } ) {
	return applyFilters( 'bookalia.account.beforeSubmit', null, { kind, error } );
}

/**
 * Data for a website form with what add-ons add (like a spam check answer).
 *
 * @param {string} kind login, code or register.
 * @param {Object} data Data.
 * @return {Object} Data.
 */
export const formData = ( kind, data ) => applyFilters( 'bookalia.account.data', data, kind );

/**
 * Show the simple "Why are you cancelling?" chips. An add-on turns them off when it asks
 * with the owner's own list of reasons.
 *
 * @param {Object} b The booking.
 * @return {boolean} Show them.
 */
export const showCancelWhy = ( b ) => false !== applyFilters( 'bookalia.portal.cancelWhy', true, b );

// The reasons a customer can give when they cancel.
export const cancelReasons = () => [
	[ 'plans', text( 'manage.plans_changed', __( 'Plans changed', 'bookalia' ) ) ],
	[ 'unwell', text( 'manage.feeling_unwell', __( 'Feeling unwell', 'bookalia' ) ) ],
	[ 'mistake', text( 'manage.booked_by_mistake', __( 'Booked by mistake', 'bookalia' ) ) ],
	[ 'other', text( 'manage.other', __( 'Other', 'bookalia' ) ) ],
];

// "Why are you cancelling?" chips, a note for Other, and what happens to money paid.
export function CancelWhy( { value, onChange, paid, paidText } ) {
	return (
		<div className="bkf-stack">
			<div className="bkf-flab">{ text( 'manage.why_are_you_cancelling_optional', __( 'Why are you cancelling? (optional)', 'bookalia' ) ) }</div>
			<div className="bkf-chips" role="group" aria-label={ text( 'manage.why_are_you_cancelling', __( 'Why are you cancelling?', 'bookalia' ) ) }>
				{ cancelReasons().map( ( r ) => (
					<button key={ r[ 0 ] } type="button" className={ 'bkf-chip' + ( value.reason === r[ 0 ] ? ' on' : '' ) } aria-pressed={ value.reason === r[ 0 ] } onClick={ () => onChange( Object.assign( {}, value, { reason: value.reason === r[ 0 ] ? '' : r[ 0 ] } ) ) }>
						{ r[ 1 ] }
					</button>
				) ) }
			</div>
			{ 'other' === value.reason && (
				<textarea className="bkf-in" rows="2" maxLength="300" aria-label={ text( 'manage.tell_us_more', __( 'Tell us more', 'bookalia' ) ) } placeholder={ text( 'manage.tell_us_more', __( 'Tell us more', 'bookalia' ) ) } value={ value.note } onChange={ ( e ) => onChange( Object.assign( {}, value, { note: e.target.value } ) ) }></textarea>
			) }
			<p className="bkf-small muted">
				{ paid > 0
					? sprintf( text( 'manage.you_paid_we_will_be_in', /* translators: %s: amount paid. */ __( 'You paid %s. We will be in touch about getting it back.', 'bookalia' ) ), paidText )
					: text( 'manage.nothing_was_paid_so_there_is', __( 'Nothing was paid, so there is nothing to pay back.', 'bookalia' ) ) }
			</p>
		</div>
	);
}
