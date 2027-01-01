/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Booking details: who, when, price and payment, the status, Reschedule, Mark paid (cash
 * or card at the shop), Mark no-show and Cancel booking. Opens from the Bookings list,
 * the Calendar, the Dashboard and Payments.
 */
import { Children, createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import Drawer from '../../shell/Drawer';
import { initials } from '../../screens';
import { avStyle, downloadFile, openFile } from '../customers/ui';
import { Badges, PayPill, fm, fmtDur, whenText, addDays, dayLabel } from './shared';
import { term } from '../../term';
import { can } from '../../access';
import BookingEdit, { BookingCustomerEdit, CustomerEditButton, canEditBooking } from './BookingEdit';

export default function BookingDetail( { id, setup, onClose, onChanged, flash } ) {
	const [ b, setB ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ res, setRes ] = useState( null ); // Reschedule: { date, times, loading }.
	const [ confirmCancel, setConfirmCancel ] = useState( false );
	const [ askPay, setAskPay ] = useState( false );
	const [ editing, setEditing ] = useState( '' ); // "booking" or "customer".

	const load = () =>
		api( 'bookings/' + id )
			.then( setB )
			.catch( ( e ) => setError( e.message ) );
	useEffect( () => {
		load();
	}, [ id ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const change = ( data, message ) => {
		setBusy( true );
		setError( '' );
		return api( 'bookings/' + id, { method: 'PATCH', data } )
			.then( ( next ) => {
				setB( next );
				onChanged( next );
				if ( message ) {
					flash( message( next ) );
				}
				return next;
			} )
			.catch( ( e ) => {
				setError( e.message );
				throw e;
			} )
			.finally( () => setBusy( false ) );
	};

	const loadTimes = ( date ) => {
		setRes( { date, times: [], loading: true } );
		api( 'bookings/free-times', {
			query: applyFilters( 'bookalia.admin.bookingTimesQuery', { service: b.service_id, from: date, to: date, except: b.id }, b, {} ),
		} )
			.then( ( d ) => setRes( { date, times: ( d.days[ 0 ] || { times: [] } ).times, loading: false } ) )
			.catch( ( e ) => setRes( { date, times: [], loading: false, error: e.message } ) );
	};

	if ( ! b ) {
		return (
			<Drawer title={ term( 'booking', 'singular', true ) } onClose={ onClose }>
				<div className={ error ? 'err' : 'muted' } role={ error ? 'alert' : undefined }>
					{ error || __( 'Loading…', 'bookalia' ) }
				</div>
			</Drawer>
		);
	}

	if ( 'booking' === editing ) {
		return <BookingEdit b={ b } setup={ setup } flash={ flash } onClose={ () => setEditing( '' ) } onSaved={ ( n ) => {
					setB( n );
					onChanged( n );
					setEditing( '' );
				} } />;
	}
	if ( 'customer' === editing ) {
		return <BookingCustomerEdit id={ b.customer_id } flash={ flash } onClose={ () => setEditing( '' ) } onSaved={ () => {
					setEditing( '' );
					load();
				} } />;
	}

	const today = setup ? setup.today : '';
	const statuses = setup ? setup.statuses : [];
	const first = b.staff ? b.staff.split( ' ' )[ 0 ] : term( 'staff', 'plural' );

	return (
		<Drawer
			title={ b.service }
			help={ sprintf( /* translators: 1: business word for booking, 2: booking number. */ __( '%1$s #%2$s', 'bookalia' ), term( 'booking', 'singular', true ), String( b.id ) ) + ' · ' + b.code }
			onClose={ onClose }
			actions={
				canEditBooking() && (
					<button type="button" className="btn bke-hbtn" onClick={ () => setEditing( 'booking' ) } data-testid="booking-edit">
						{ __( 'Edit', 'bookalia' ) }
					</button>
				)
			}
			footer={
				askPay ? (
					<Fragment>
						<span className="muted" style={ { fontSize: 13, marginInlineEnd: 'auto' } }>
							{ sprintf( /* translators: %s: amount due. */ __( 'How did they pay %s?', 'bookalia' ), b.due_display || '' ) }
						</span>
						<button type="button" className="btn gh" onClick={ () => setAskPay( false ) }>
							{ __( 'Back', 'bookalia' ) }
						</button>
						{ [
							[ 'cash', __( 'Cash', 'bookalia' ) ],
							[ 'card', __( 'Card', 'bookalia' ) ],
						].map( ( m ) => (
							<button
								key={ m[ 0 ] }
								type="button"
								className="btn dk"
								disabled={ busy }
								onClick={ () =>
									change( { paid: true, method: m[ 0 ] }, () => __( 'Marked as paid', 'bookalia' ) )
										.then( () => setAskPay( false ) )
										.catch( () => {} )
								}
							>
								{ m[ 1 ] }
							</button>
						) ) }
					</Fragment>
				) : confirmCancel ? (
					<Fragment>
						<span className="muted" style={ { fontSize: 13, marginInlineEnd: 'auto' } }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel this %s? The time becomes free.', 'bookalia' ), term( 'booking' ) ) }
						</span>
						<button type="button" className="btn" onClick={ () => setConfirmCancel( false ) }>
							{ __( 'Keep it', 'bookalia' ) }
						</button>
						<button
							type="button"
							className="btn rd"
							disabled={ busy }
							onClick={ () =>
								change( { status: 'cancelled' }, ( n ) => sprintf( /* translators: 1: business word for booking, 2: customer. */ __( '%1$s cancelled for %2$s', 'bookalia' ), term( 'booking', 'singular', true ), n.customer ) )
									.then( () => setConfirmCancel( false ) )
									.catch( () => {} )
							}
						>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel %s', 'bookalia' ), term( 'booking' ) ) }
						</button>
					</Fragment>
				) : (
					<div style={ { display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: 8, width: '100%' } }>
						<button type="button" className="btn" onClick={ () => ( res ? setRes( null ) : loadTimes( b.date ) ) }>
							{ res ? __( 'Close reschedule', 'bookalia' ) : __( 'Reschedule', 'bookalia' ) }
						</button>
						<button type="button" className="btn" disabled={ busy || ! b.due_cents || ! can( 'payments', 'edit' ) } onClick={ () => setAskPay( true ) }>
							{ b.due_cents ? __( 'Mark paid', 'bookalia' ) : __( 'Paid', 'bookalia' ) }
						</button>
						<button
							type="button"
							className="btn"
							disabled={ busy || 'no_show' === b.status || 'cancelled' === b.status }
							onClick={ () => change( { status: 'no_show' }, ( n ) => sprintf( /* translators: %s: customer. */ __( '%s marked as no-show', 'bookalia' ), n.customer ) ).catch( () => {} ) }
						>
							{ __( 'Mark no-show', 'bookalia' ) }
						</button>
						<button type="button" className="btn rd" disabled={ 'cancelled' === b.status } onClick={ () => setConfirmCancel( true ) }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel %s', 'bookalia' ), term( 'booking' ) ) }
						</button>
					</div>
				)
			}
		>
			<Balanced
				extra={ [
					// Sections from add-ons.
					...flatParts( applyFilters( 'bookalia.admin.bookingDetail', null, { booking: b, reload: () => load(), flash, onChanged } ) ),
					b.history && b.history.length > 0 && (
				<div key="history">
					<div className="kn" style={ { marginBottom: 8 } }>
						{ __( 'History', 'bookalia' ) }
					</div>
					{ b.history.map( ( h, i ) => (
						<div key={ i } className="muted" style={ { fontSize: 13, padding: '6px 0', borderTop: i ? '1px solid var(--line)' : 0 } }>
							{ historyText( h, statuses ) } · { h.at.slice( 0, 16 ) } { h.user ? '· ' + h.user : '' }
						</div>
					) ) }
				</div>
			),
				] }
			>
			<div className="bdcol">
			<div className="inset" style={ { display: 'flex', gap: 12, alignItems: 'center', padding: 14 } }>
				<span className="av" style={ avStyle( b.customer, 40 ) }>
					{ initials( b.customer ) }
				</span>
				<div style={ { flex: 1, minWidth: 0 } }>
					<b>{ b.customer }</b>
					<div className="muted" style={ { fontSize: 13 } }>
						{ [ b.phone, b.email ].filter( Boolean ).join( ' · ' ) || __( 'No contact details', 'bookalia' ) }
					</div>
				</div>
				<CustomerEditButton b={ b } onClick={ () => setEditing( 'customer' ) } />
			</div>
			{ !! b.profile_note && (
				<div className="note0">
					<b>{ __( 'Note:', 'bookalia' ) }</b> { b.profile_note }
				</div>
			) }
			{ applyFilters( 'bookalia.admin.bookingDetailTop', null, { booking: b, reload: () => load(), flash, onChanged } ) }
			<dl className="dl">
				<dt>{ __( 'When', 'bookalia' ) }</dt>
				<dd>{ whenText( b, today ) }</dd>
				<dt>{ __( 'Length', 'bookalia' ) }</dt>
				<dd>{ fmtDur( b.duration_min ) }</dd>
				<dt>{ term( 'staff', 'singular', true ) }</dt>
				<dd>{ b.staff || '-' }</dd>
				<dt>{ __( 'Where', 'bookalia' ) }</dt>
				<dd style={ { overflowWrap: 'anywhere' } }>
					{ 'customer' === b.place && (
						<Fragment>
							{ b.place_label }
							<br />
							<a href={ 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent( b.place_address || '' ) } target="_blank" rel="noopener noreferrer">
								{ b.place_address || '-' }
							</a>
						</Fragment>
					) }
					{ 'online' === b.place && (
						<Fragment>
							{ b.place_label }
							{ b.meeting_link && (
								<Fragment>
									<br />
									<a href={ b.meeting_link } target="_blank" rel="noopener noreferrer" dir="ltr">
										{ b.meeting_link }
									</a>
								</Fragment>
							) }
						</Fragment>
					) }
					{ 'customer' !== b.place && 'online' !== b.place && ( b.location || b.place_label ) }
				</dd>
				{ b.extras && b.extras.length > 0 && (
					<Fragment>
						<dt>{ __( 'Extras', 'bookalia' ) }</dt>
						<dd>{ b.extras.map( ( x ) => x.name + ( x.qty > 1 ? ' × ' + x.qty : '' ) ).join( ', ' ) }</dd>
					</Fragment>
				) }
				<dt>{ __( 'Price', 'bookalia' ) }</dt>
				<dd>{ b.total_display }</dd>
				<dt>{ __( 'Payment', 'bookalia' ) }</dt>
				<dd>
					<PayPill b={ b } />
					<Badges b={ b } />
				</dd>
				<dt>{ __( 'Note', 'bookalia' ) }</dt>
				<dd style={ { fontWeight: 500 } }>{ b.note || __( 'No note', 'bookalia' ) }</dd>
				{ !! b.customer_note && (
					<Fragment>
						<dt>{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s note', 'bookalia' ), term( 'customer', 'singular', true ) ) }</dt>
						<dd style={ { fontWeight: 500 } }>{ b.customer_note }</dd>
					</Fragment>
				) }
				{ ( b.answers || [] ).map( ( a, i ) => (
					<Fragment key={ i }>
						<dt>{ a.label }</dt>
						{ /* Add-ons can show an answer their own way, like a link to an uploaded file. */ }
						<dd style={ { fontWeight: 500 } }>{ applyFilters( 'bookalia.admin.answerValue', a.value, a, b ) }</dd>
					</Fragment>
				) ) }
				{ !! b.ip && (
					<Fragment>
						<dt>{ __( 'IP address', 'bookalia' ) }</dt>
						<dd dir="ltr" style={ { fontWeight: 500 } } data-testid="booking-ip">
							{ b.ip }
						</dd>
					</Fragment>
				) }
			</dl>
			</div>

			<div className="bdcol">
			<div>
				<div className="kn" style={ { marginBottom: 8 } }>
					{ __( 'Status', 'bookalia' ) }
				</div>
				<div className="pick">
					{ statuses.map( ( s ) => (
						<button
							key={ s.key }
							type="button"
							className={ 'opt' + ( b.status === s.key ? ' on' : '' ) }
							aria-pressed={ b.status === s.key }
							disabled={ busy }
							onClick={ () =>
								b.status !== s.key &&
								change( { status: s.key }, ( n ) => sprintf( /* translators: 1: business word for booking, 2: booking number, 3: status. */ __( '%1$s #%2$s is now %3$s.', 'bookalia' ), term( 'booking', 'singular', true ), String( n.id ), n.status_label.toLowerCase() ) ).catch( () => {} )
							}
						>
							{ s.label }
						</button>
					) ) }
				</div>
			</div>

			{ res && (
				<div>
					<div className="kn" style={ { marginBottom: 8 } }>
						{ sprintf( /* translators: %s: staff first name. */ __( 'Pick a new time with %s', 'bookalia' ), first ) }
					</div>
					<div className="pick" style={ { marginBottom: 10 } }>
						{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( n ) => {
							const d = addDays( b.date, n );
							return (
								<button key={ d } type="button" className={ 'opt' + ( res.date === d ? ' on' : '' ) } aria-pressed={ res.date === d } onClick={ () => loadTimes( d ) }>
									{ dayLabel( d, today ) }
								</button>
							);
						} ) }
					</div>
					{ res.loading && <span className="muted">{ __( 'Finding free times…', 'bookalia' ) }</span> }
					{ res.error && <span className="err">{ res.error }</span> }
					{ ! res.loading && ! res.error && ! res.times.length && <span className="muted">{ __( 'No free times this day. Try another day.', 'bookalia' ) }</span> }
					<div className="pick">
						{ res.times.map( ( t ) => (
							<button
								key={ t.time }
								type="button"
								className="opt"
								disabled={ busy }
								onClick={ () =>
									change( applyFilters( 'bookalia.admin.bookingMoveData', { date: res.date, time: t.time }, b ), ( n ) =>
										sprintf( /* translators: 1: customer, 2: day and time. */ __( 'Moved %1$s to %2$s.', 'bookalia' ), n.customer, dayLabel( n.date, today ) + ' ' + fm( n.time ) )
									)
										.then( () => setRes( null ) )
										.catch( () => {} )
								}
							>
								{ fm( t.time ) }
							</button>
						) ) }
					</div>
				</div>
			) }

			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }

			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'Invoice', 'bookalia' ) }</div>
						<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'A PDF with the items, totals and the %s QR code', 'bookalia' ), term( 'booking' ) ) }</div>
					</div>
					<div style={ { display: 'flex', gap: 6, flexWrap: 'wrap' } }>
						<button type="button" className="btn sm" onClick={ () => openFile( 'bookings/' + b.id + '/invoice' ).catch( ( e ) => setError( e.message ) ) }>
							{ __( 'View', 'bookalia' ) }
						</button>
						<button
							type="button"
							className="btn sm"
							onClick={ () =>
								downloadFile( 'bookings/' + b.id + '/invoice', { download: 1 } )
									.then( () => flash( __( 'Invoice downloaded', 'bookalia' ) ) )
									.catch( ( e ) => setError( e.message ) )
							}
						>
							{ __( 'Download', 'bookalia' ) }
						</button>
					</div>
				</div>
			</div>

			</div>
			</Balanced>
		</Drawer>
	);
}

// A filter result as a flat list of sections (filters wrap each other in fragments).
const flatParts = ( node ) => Children.toArray( node ).flatMap( ( c ) => ( c && c.type === Fragment ? flatParts( c.props.children ) : [ c ] ) );

const ROW = 4; // px per grid row
const GAP = 16; // px between sections in a column

/**
 * The two columns of the details on wide screens. The first child stays on the left and the
 * second on the right; every extra section goes under the shorter column, so neither side
 * ends with a big empty space. On narrow screens it is one plain column in this order.
 *
 * @param {Object} props
 * @param {*}      props.children The left and right columns.
 * @param {Array}  props.extra    More sections to share out.
 */
function Balanced( { children, extra } ) {
	const cols = Children.toArray( children );
	const cells = [
		{ k: 'l', el: cols[ 0 ], fix: 1 },
		{ k: 'r', el: cols[ 1 ], fix: 2 },
		...extra.filter( Boolean ).map( ( el, i ) => ( { k: 'x' + ( el.key || i ), el } ) ),
	];
	const ref = useRef( null );
	const [ place, setPlace ] = useState( {} );
	const keys = cells.map( ( c ) => c.k ).join( ',' );
	useEffect( () => {
		const grid = ref.current;
		if ( ! grid || ! window.ResizeObserver ) {
			return undefined;
		}
		const share = () => {
			const used = [ 0, 0 ];
			const next = {};
			Array.from( grid.children ).forEach( ( node, i ) => {
				const cell = cells[ i ];
				if ( ! cell ) {
					return;
				}
				const high = node.offsetHeight;
				const col = cell.fix || ( used[ 0 ] <= used[ 1 ] ? 1 : 2 );
				const span = Math.max( 1, Math.ceil( high / ROW ) );
				next[ cell.k ] = [ col, used[ col - 1 ] + 1 + ' / span ' + span ];
				used[ col - 1 ] += span + ( high ? GAP / ROW : 0 );
			} );
			setPlace( ( old ) => ( JSON.stringify( old ) === JSON.stringify( next ) ? old : next ) );
		};
		const watch = new window.ResizeObserver( share );
		Array.from( grid.children ).forEach( ( node ) => watch.observe( node ) );
		share();
		return () => watch.disconnect();
	}, [ keys ] );
	return (
		<div className="bdgrid is-bal" ref={ ref }>
			{ cells.map( ( c ) => (
				<div key={ c.k } className="bdcell" style={ place[ c.k ] ? { '--bc': place[ c.k ][ 0 ], '--br': place[ c.k ][ 1 ] } : undefined }>
					{ c.el }
				</div>
			) ) }
		</div>
	);
}

// The reasons a customer can give when they cancel (same keys as the website).
const cancelReasons = () => [
	[ 'plans', __( 'Plans changed', 'bookalia' ) ],
	[ 'unwell', __( 'Feeling unwell', 'bookalia' ) ],
	[ 'mistake', __( 'Booked by mistake', 'bookalia' ) ],
	[ 'other', __( 'Other', 'bookalia' ) ],
];

const historyText = ( h, statuses ) => {
	const label = ( k ) => ( statuses.find( ( s ) => s.key === k ) || { label: k } ).label;
	switch ( h.action ) {
		case 'created':
			return __( 'Booked', 'bookalia' );
		case 'moved':
			return sprintf( /* translators: 1: old time, 2: new time. */ __( 'Moved from %1$s to %2$s', 'bookalia' ), h.details.from || '', h.details.to || '' );
		case 'status':
			if ( h.details.auto && 'completed' === h.details.to ) {
				return __( 'Marked completed automatically', 'bookalia' );
			}
			return sprintf( /* translators: 1: old status, 2: new status. */ __( 'Status %1$s to %2$s', 'bookalia' ), label( h.details.from ), label( h.details.to ) );
		case 'paid':
			if ( 'card' === h.details.method ) {
				return __( 'Marked as paid by card', 'bookalia' );
			}
			if ( 'cash' === h.details.method ) {
				return __( 'Marked as paid in cash', 'bookalia' );
			}
			return __( 'Payment taken', 'bookalia' );
		case 'consent': {
			const agreed = [];
			if ( h.details.policy ) {
				agreed.push( sprintf( /* translators: %s: business word, like service or client. */ __( '%s policy', 'bookalia' ), term( 'booking' ) ) );
			}
			if ( h.details.privacy ) {
				agreed.push( __( 'privacy policy', 'bookalia' ) );
			}
			if ( h.details.offers ) {
				agreed.push( __( 'offers and news', 'bookalia' ) );
			}
			return agreed.length ? sprintf( /* translators: %s: what they agreed to, like booking policy, privacy policy. */ __( 'Agreed to: %s', 'bookalia' ), agreed.join( ', ' ) ) : __( 'Booked without ticking any box', 'bookalia' );
		}
		case 'checked_in':
			return 'qr' === h.details.via ? __( 'Checked in by QR code', 'bookalia' ) : __( 'Checked in by code', 'bookalia' );
		case 'check_in_undone':
			return __( 'Check in undone', 'bookalia' );
		case 'reason': {
			const why = cancelReasons().find( ( r ) => r[ 0 ] === h.details.reason );
			const text = sprintf( /* translators: %s: why they cancelled. */ __( 'Reason: %s', 'bookalia' ), why ? why[ 1 ] : h.details.reason );
			return h.details.note ? text + ' · ' + h.details.note : text;
		}
		default:
			// An add-on explains its own lines, like the reason for a cancel.
			return applyFilters( 'bookalia.admin.historyText', h.action, h );
	}
};
