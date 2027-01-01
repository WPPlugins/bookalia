/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Calendar: Day, Week and Month. Add-ons can add a filter with bookalia.admin.calendarFilter
 * and show their own Day view with bookalia.admin.calendarDay.
 * Tap an empty time in Day view to book it. Drag a booking to move it: the server checks
 * the new time is free, and the booking goes back when it is not. Days off show grey.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../../term';
import api from '../../api';
import { initials } from '../../screens';
import BookingDetail from './BookingDetail';
import EmptyState from '../EmptyState';
import { Badges, addDays, dayLabel, fm, serviceOpts, tint, toHm, toMin, useBookingSetup } from './shared';
import { blockPlace, sideBySide } from './lanes';
import { FilterSelect } from '../../shell/SearchBar';
import { loc } from '../../locale';

const PX = 1; // Pixels per minute in Day view (60 per hour, like the design).
const SNAP = 15;

const dayNames = () => [ __( 'Mon', 'bookalia' ), __( 'Tue', 'bookalia' ), __( 'Wed', 'bookalia' ), __( 'Thu', 'bookalia' ), __( 'Fri', 'bookalia' ), __( 'Sat', 'bookalia' ), __( 'Sun', 'bookalia' ) ];

// Monday (or Sunday) on or before a date.
const weekStart = ( iso, sunday ) => {
	const d = new Date( iso + 'T12:00:00' );
	const back = sunday ? d.getDay() : ( d.getDay() + 6 ) % 7;
	return addDays( iso, -back );
};

/**
 * The day on one timeline. Tap an empty time to book it, drag a booking to move it.
 *
 * @param {Object} props Props: data, items, at, today, move, open, openDrawer, off, color, setup.
 * @return {Element} Day.
 */
function DayView( { data, items, at, today, move, open, openDrawer, off, color, setup } ) {
	const [ drag, setDrag ] = useState( null );
	const dragRef = useRef( null );
	const startMin = data ? data.hours.start : 9 * 60;
	const endMin = data ? Math.max( data.hours.end, startMin + 60 ) : 18 * 60;
	const height = ( endMin - startMin ) * PX;
	const nowMin = ( () => {
		// The clock of the business, which can be another time zone than this device.
		try {
			const hm = new Intl.DateTimeFormat( 'en-GB', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: setup.timezone } ).format( new Date() );
			return ( parseInt( hm.slice( 0, 2 ), 10 ) % 24 ) * 60 + parseInt( hm.slice( 3, 5 ), 10 );
		} catch ( e ) {
			const n = new Date();
			return n.getHours() * 60 + n.getMinutes();
		}
	} )();
	const hours = [];
	for ( let m = startMin; m <= endMin; m += 60 ) {
		hours.push( m );
	}
	const list = items.filter( ( b ) => b.date === at );
	const cols = sideBySide( list );
	const owner = setup.owner || {};

	const onDown = ( e, b ) => {
		if ( 'cancelled' === b.status ) {
			// Can not be moved, only opened.
			dragRef.current = { b, y: e.clientY, x: e.clientX, moved: false, fixed: true };
			return;
		}
		e.currentTarget.setPointerCapture( e.pointerId );
		dragRef.current = { b, y: e.clientY, x: e.clientX, moved: false };
		setDrag( { id: b.id, dy: 0 } );
	};
	const onMove = ( e ) => {
		const d = dragRef.current;
		if ( ! d ) {
			return;
		}
		const dy = e.clientY - d.y;
		if ( Math.abs( dy ) > 4 || Math.abs( e.clientX - d.x ) > 4 ) {
			d.moved = true;
		}
		if ( d.fixed ) {
			return;
		}
		setDrag( { id: d.b.id, dy: Math.round( dy / ( SNAP * PX ) ) * SNAP * PX } );
	};
	const onUp = () => {
		const d = dragRef.current;
		dragRef.current = null;
		const cur = drag;
		setDrag( null );
		if ( ! d ) {
			return;
		}
		if ( ! d.moved ) {
			open( d.b.id );
			return;
		}
		if ( d.fixed ) {
			return;
		}
		const start = toMin( d.b.time ) + Math.round( ( cur ? cur.dy : 0 ) / PX );
		move( d.b, at, toHm( Math.max( 0, Math.min( 24 * 60 - 5, start ) ) ) );
	};
	const bookAt = ( e ) => {
		if ( e.target !== e.currentTarget ) {
			return;
		}
		const rect = e.currentTarget.getBoundingClientRect();
		const min = startMin + Math.floor( ( e.clientY - rect.top ) / PX / SNAP ) * SNAP;
		openDrawer( 'newBooking', { date: at, time: toHm( min ), manual: false } );
	};

	return (
		<div className="tl">
			<div className="tlin" style={ { gridTemplateColumns: '58px minmax(150px, 1fr)', minWidth: 0 } }>
				<div></div>
				<div className="lh">
					<span className="av" style={ { background: tint( color ), color } }>
						{ initials( owner.name || '' ) }
					</span>
					<div>
						{ owner.first }
						<small>{ off ? __( 'Day off', 'bookalia' ) : sprintf( /* translators: 1: number, 2: business word for bookings. */ __( '%1$d %2$s', 'bookalia' ), list.length, term( 'booking', 1 === list.length ? 'singular' : 'plural' ) ) }</small>
					</div>
				</div>
				<div className="gut" style={ { height } }>
					{ hours.map( ( m ) => (
						<span key={ m } className="hr" style={ { top: ( m - startMin ) * PX - 7 } }>
							{ fm( toHm( m ) ).replace( ':00', '' ) }
						</span>
					) ) }
				</div>
				<div className="lane" style={ { height, background: off ? 'repeating-linear-gradient(45deg, var(--fill), var(--fill) 8px, transparent 8px, transparent 16px)' : undefined, cursor: 'copy' } } onClick={ bookAt } role="presentation">
					{ at === today && nowMin >= startMin && nowMin <= endMin && <div className="now" style={ { top: ( nowMin - startMin ) * PX } }></div> }
					{ list.map( ( b ) => {
						const dragging = drag && drag.id === b.id;
						const pend = 'pending' === b.status;
						return (
							<button
								key={ b.id }
								type="button"
								className="blk"
								onPointerDown={ ( e ) => onDown( e, b ) }
								onPointerMove={ onMove }
								onPointerUp={ onUp }
								onKeyDown={ ( e ) => 'Enter' === e.key && open( b.id ) }
								aria-label={ b.customer + ', ' + b.service + ', ' + fm( b.time ) }
								style={ {
									position: 'absolute',
									...blockPlace( cols[ b.id ] ),
									top: ( toMin( b.time ) - startMin ) * PX + 2 + ( dragging ? drag.dy : 0 ),
									height: Math.max( 22, b.duration_min * PX - 4 ),
									background: pend ? 'rgba(245,158,11,.16)' : tint( color ),
									border: '1px ' + ( pend ? 'dashed rgba(214,140,20,.8)' : 'solid ' + tint( color, 0.3 ) ),
									borderRadius: 12,
									padding: '5px 8px',
									textAlign: 'start',
									overflow: 'hidden',
									cursor: 'grab',
									display: 'flex',
									flexDirection: 'column',
									gap: 1,
									opacity: 'completed' === b.status ? 0.55 : 1,
									zIndex: dragging ? 5 : 1,
									touchAction: 'none',
									boxShadow: dragging ? 'var(--sh)' : 'none',
								} }
							>
								<BlockText b={ b } narrow={ ( cols[ b.id ] || {} ).of > 1 } />
							</button>
						);
					} ) }
				</div>
			</div>
		</div>
	);
}

/**
 * The words in a booking's block.
 *
 * @param {Object} props   Props.
 * @param {Object} props.b Booking.
 * @return {Element} Words.
 */
// In a narrow block (next to others) the name comes first: the place on the page shows the time.
export function BlockText( { b, narrow } ) {
	return b.duration_min >= 60 ? (
		<Fragment>
			<b>{ sprintf( /* translators: 1: start, 2: end. */ __( '%1$s to %2$s', 'bookalia' ), fm( b.time ), fm( b.end_time ) ) }</b>
			<span style={ { fontWeight: 700 } }>
				{ b.customer }
				<Badges b={ b } small />
			</span>
			<span>{ b.service }</span>
		</Fragment>
	) : (
		<span style={ { whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' } }>
			{ narrow ? (
				<Fragment>
					<b>{ b.customer }</b> { fm( b.time ) } · { b.service }
				</Fragment>
			) : (
				<Fragment>
					<b>{ fm( b.time ) }</b> { b.customer } · { b.service }
				</Fragment>
			) }
			<Badges b={ b } small />
		</span>
	);
}

export default function Calendar( { openDrawer, flash, stamp } ) {
	const { setup } = useBookingSetup();
	const [ view, setView ] = useState( 1 ); // 0 day, 1 week, 2 month.
	const [ date, setDate ] = useState( '' );
	const [ more, setMore ] = useState( {} ); // What an add-on's filter asks the server for.
	const [ serviceF, setServiceF ] = useState( 'all' );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ open, setOpen ] = useState( 0 );
	const [ reload, setReload ] = useState( 0 );

	const today = setup ? setup.today : '';
	const at = date || today;
	const sunday = setup && 'sunday' === setup.week_start;

	let from = at;
	let to = at;
	if ( 1 === view ) {
		from = weekStart( at, sunday );
		to = addDays( from, 6 );
	} else if ( 2 === view ) {
		from = weekStart( at.slice( 0, 8 ) + '01', sunday );
		to = addDays( from, 41 );
	}

	useEffect( () => {
		if ( ! at ) {
			return;
		}
		setError( '' );
		// A slow answer for days that are no longer on show is left alone.
		let live = true;
		api( 'bookings/calendar', { query: Object.assign( {}, more, { from, to } ) } )
			.then( ( d ) => live && setData( d ) )
			.catch( ( e ) => live && setError( e.message ) );
		return () => {
			live = false;
		};
	}, [ from, to, JSON.stringify( more ), reload, stamp ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! setup || ! at ) {
		return (
			<section className="card glass emptyc" aria-busy="true">
				<span className="muted">{ __( 'Loading…', 'bookalia' ) }</span>
			</section>
		);
	}

	// Only one service's bookings when the services filter is on.
	const items = ( data ? data.items : [] ).filter( ( b ) => 'all' === serviceF || String( b.service_id ) === serviceF );
	const color = ( setup.owner && setup.owner.color ) || '#5B4BF5';
	// For add-ons: what is on show.
	const seen = { data, setup, query: more };
	const isOff = ( d ) => !! ( data && applyFilters( 'bookalia.admin.calendarClosed', Array.isArray( data.days_off ) && data.days_off.indexOf( d ) >= 0, d, seen ) );
	const colorOf = ( b ) => applyFilters( 'bookalia.admin.calendarColor', color, b, seen );
	const step = ( n ) => {
		if ( 0 === view ) {
			setDate( addDays( at, n ) );
		} else if ( 1 === view ) {
			setDate( addDays( at, 7 * n ) );
		} else {
			const d = new Date( at.slice( 0, 8 ) + '15T12:00:00' );
			d.setMonth( d.getMonth() + n );
			setDate( d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-01' );
		}
	};
	const title =
		2 === view
			? new Date( at.slice( 0, 8 ) + '15T12:00:00' ).toLocaleDateString( loc(), { month: 'long', year: 'numeric' } )
			: 1 === view
			? sprintf( /* translators: 1: first day, 2: last day. */ __( '%1$s to %2$s', 'bookalia' ), dayLabel( from, '' ), dayLabel( to, '' ) )
			: dayLabel( at, today );

	const move = ( b, d, time, extra ) => {
		if ( d === b.date && time === b.time && ! extra ) {
			return;
		}
		api( 'bookings/' + b.id, { method: 'PATCH', data: Object.assign( { date: d, time }, extra || {} ) } )
			.then( ( n ) => flash( sprintf( /* translators: 1: customer, 2: time. */ __( 'Moved %1$s to %2$s.', 'bookalia' ), n.customer, dayLabel( n.date, today ) + ' ' + fm( n.time ) ) ) )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setReload( reload + 1 ) );
	};

	const day = { data, setup, query: more, items, at, today, move, open: setOpen, openDrawer, off: isOff( at ), color };

	return (
		<Fragment>
			{ applyFilters( 'bookalia.admin.calendarTop', null, { flash, stamp: reload, reload: () => setReload( ( n ) => n + 1 ), openBooking: setOpen } ) }
			<div style={ { display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between' } }>
				<div style={ { display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center', minWidth: 0 } }>
					{ applyFilters( 'bookalia.admin.calendarFilter', <span></span>, { setup, query: more, onChange: setMore } ) }
					{ setup.services.length > 1 && (
						<FilterSelect
							f={ {
								key: 'service',
								label: sprintf( /* translators: %s: business word, like service or client. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) ),
								value: serviceF,
								opts: serviceOpts( setup.services ),
							} }
							onFilter={ ( k, v ) => setServiceF( v ) }
						/>
					) }
				</div>
				<div className="seg">
					{ [ __( 'Day', 'bookalia' ), __( 'Week', 'bookalia' ), __( 'Month', 'bookalia' ) ].map( ( l, i ) => (
						<button key={ l } type="button" className={ 'sb' + ( view === i ? ' on' : '' ) } aria-pressed={ view === i } onClick={ () => setView( i ) }>
							{ l }
						</button>
					) ) }
				</div>
			</div>

			<div style={ { display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' } }>
				<button type="button" className="pgb" onClick={ () => step( -1 ) } aria-label={ __( 'Back', 'bookalia' ) }>
					‹
				</button>
				<button type="button" className="btn sm" onClick={ () => setDate( today ) }>
					{ __( 'Today', 'bookalia' ) }
				</button>
				<button type="button" className="pgb" onClick={ () => step( 1 ) } aria-label={ __( 'Next', 'bookalia' ) }>
					›
				</button>
				<b style={ { fontSize: 15 } }>{ title }</b>
				{ error && <span className="err">{ error }</span> }
			</div>

			{ 0 === view && (
				<section className="card glass">
					{ applyFilters( 'bookalia.admin.calendarDay', createElement( DayView, day ), day ) }
					{ data && ! items.some( ( b ) => b.date === at ) ? (
						<EmptyState
							compact
							pose="sleep"
							className="cal-empty"
							title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s on this day', 'bookalia' ), term( 'booking', 'plural' ) ) }
							text={ __( 'Lia is keeping it free for you. Tap an empty time to book it.', 'bookalia' ) }
						/>
					) : (
						<p className="muted" style={ { fontSize: 12, margin: '10px 0 0' } }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Tap an empty time to book it. Drag one of the %s to move it.', 'bookalia' ), term( 'booking', 'plural' ) ) }
						</p>
					) }
				</section>
			) }

			{ 1 === view && (
				<div className="wkbox">
					<div className="wk">
						{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( i ) => {
							const d = addDays( from, i );
							const list = items.filter( ( b ) => b.date === d );
							const closed = isOff( d ) && ! list.length;
							return (
								<div key={ d } className={ 'day glass' + ( d === today ? ' today' : '' ) }>
									<button
										type="button"
										className="dayh"
										style={ { border: 0, background: 'transparent', padding: 0, cursor: 'pointer', width: '100%', textAlign: 'start', font: 'inherit', color: 'inherit' } }
										onClick={ () => {
											setDate( d );
											setView( 0 );
										} }
									>
										<b>{ dayNames()[ ( new Date( d + 'T12:00:00' ).getDay() + 6 ) % 7 ] + ' ' + parseInt( d.slice( 8 ), 10 ) }</b>
										<span className="muted" style={ { fontSize: 12 } }>
											{ closed ? '' : sprintf( /* translators: %d: bookings. */ __( '%d booked', 'bookalia' ), list.length ) }
										</span>
									</button>
									{ closed && <div className="closed">{ __( 'Closed', 'bookalia' ) }</div> }
									{ applyFilters( 'bookalia.admin.calendarNotes', null, d, seen ) }
									{ list.map( ( b ) => (
										<button
											key={ b.id }
											type="button"
											onClick={ () => setOpen( b.id ) }
											style={ { background: tint( colorOf( b ) ), borderRadius: 12, padding: '8px 10px', display: 'flex', flexDirection: 'column', gap: 1, fontSize: 12, color: 'var(--ink)', border: 0, textAlign: 'start', cursor: 'pointer', font: 'inherit' } }
										>
											<b>{ fm( b.time ) }</b>
											<span style={ { fontWeight: 700 } }>
												{ b.customer }
												<Badges b={ b } small />
											</span>
											<span>{ b.service }</span>
										</button>
									) ) }
								</div>
							);
						} ) }
					</div>
				</div>
			) }

			{ 2 === view && (
				<section className="card glass">
					<div className="mon" style={ { marginBottom: 8 } }>
						{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( i ) => (
							<div key={ i } className="kn" style={ { textAlign: 'center' } }>
								{ dayNames()[ ( i + ( sunday ? 6 : 0 ) ) % 7 ] }
							</div>
						) ) }
					</div>
					<div className="mon">
						{ Array.from( { length: 42 }, ( x, i ) => {
							const d = addDays( from, i );
							const n = items.filter( ( b ) => b.date === d ).length;
							const inMonth = d.slice( 0, 7 ) === at.slice( 0, 7 );
							const closed = isOff( d ) && ! n;
							return (
								<button
									key={ d }
									type="button"
									className={ 'mcell' + ( inMonth ? '' : ' out' ) + ( d === today ? ' today' : '' ) }
									onClick={ () => {
										setDate( d );
										setView( 0 );
									} }
								>
									<b>{ parseInt( d.slice( 8 ), 10 ) }</b>
									<span className="muted">{ closed ? __( 'Closed', 'bookalia' ) : sprintf( /* translators: %d: bookings. */ __( '%d booked', 'bookalia' ), n ) }</span>
									<div className="prog" style={ { height: 5 } }>
										<div style={ { height: '100%', borderRadius: 5, background: 'var(--act)', width: Math.min( 100, Math.round( ( n / 10 ) * 100 ) ) + '%' } }></div>
									</div>
								</button>
							);
						} ) }
					</div>
				</section>
			) }

			{ !! open && <BookingDetail id={ open } setup={ setup } flash={ flash } onClose={ () => setOpen( 0 ) } onChanged={ () => setReload( reload + 1 ) } /> }
		</Fragment>
	);
}
