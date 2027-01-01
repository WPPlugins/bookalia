/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Edit a booking from its details: service, length, extras, price (with a
 * reason), note, date and time. New times come from the same free-time check as Reschedule,
 * so nothing is double booked. Also opens the customer form from the booking.
 *
 * Add-ons add parts with the `bookalia.admin.bookingEditParts` filter.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { addFilter, applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import Drawer from '../../shell/Drawer';
import { can } from '../../access';
import CustomerForm from '../customers/CustomerForm';
import { Select, SwitchRow } from '../customers/ui';
import { toCents } from '../services/parts';
import { fm, fmtDur, money, addDays, dayLabel } from './shared';
import { term } from '../../term';

// Who may open the editors. The REST routes check the same capabilities.
export const canEditBooking = () => can( 'bookings', 'edit' );
export const canEditCustomer = () => can( 'customers', 'edit' );

// History line for an edit (the details drawer asks add-ons for lines it does not know).
const changeWords = () => ( {
	service: term( 'service' ),
	length: __( 'length', 'bookalia' ),
	extras: __( 'extras', 'bookalia' ),
	time: __( 'time', 'bookalia' ),
	note: __( 'note', 'bookalia' ),
	price: __( 'price', 'bookalia' ),
} );
addFilter( 'bookalia.admin.historyText', 'bookalia/booking-edit', ( text, h ) => {
	if ( 'edited' !== h.action ) {
		return text;
	}
	const words = applyFilters( 'bookalia.admin.bookingChangeWords', changeWords() );
	const list = ( h.details.changes || [] ).map( ( c ) => words[ c ] || c ).join( ', ' );
	let out = sprintf( /* translators: %s: what changed, like time, price. */ __( 'Changed: %s', 'bookalia' ), list );
	if ( h.details.reason ) {
		out += ' · ' + sprintf( /* translators: %s: why the price changed. */ __( 'Reason: %s', 'bookalia' ), h.details.reason );
	}
	return out;
} );

const extrasOf = ( b ) => {
	const out = {};
	( b.extras || [] ).forEach( ( x ) => {
		out[ x.id ] = x.qty || 1;
	} );
	return out;
};

const baseLength = ( b ) => Math.max( 5, b.duration_min - ( b.extras || [] ).reduce( ( t, x ) => t + ( x.duration_min || 0 ), 0 ) );

export default function BookingEdit( { b, setup, onClose, onSaved, flash } ) {
	const S = setup || { services: [], extras: [] };
	const [ f, setF ] = useState( () => ( {
		service: b.service_id,
		extras: extrasOf( b ),
		date: b.date,
		time: b.time,
		price: '',
		reason: '',
		note: b.note || '',
		notify: true,
		pickTime: false,
		ext: {},
	} ) );
	const [ times, setTimes ] = useState( null ); // { loading, list, error }
	const [ errors, setErrors ] = useState( {} );
	const [ serverErr, setServerErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const set = ( p ) => setF( ( old ) => Object.assign( {}, old, p ) );

	const service = S.services.find( ( s ) => s.id === f.service ) || { id: b.service_id, name: b.service, duration_min: baseLength( b ), price_cents: b.price_cents, extra_ids: [] };
	const extraList = ( S.extras || [] ).filter( ( x ) => ( service.extra_ids || [] ).indexOf( x.id ) >= 0 );
	const extraIds = Object.keys( f.extras ).map( Number ).sort();
	const extraKey = extraIds.map( ( id ) => id + 'x' + f.extras[ id ] ).join( ',' );
	const oldKey = Object.keys( extrasOf( b ) ).map( Number ).sort().map( ( id ) => id + 'x' + extrasOf( b )[ id ] ).join( ',' );

	const timing = f.pickTime || f.service !== b.service_id || extraKey !== oldKey || f.date !== b.date || applyFilters( 'bookalia.admin.bookingEditMoved', false, { b, f } ) || applyFilters( 'bookalia.admin.bookingEditTiming', false, { b, f } );
	const moved = f.service !== b.service_id || f.date !== b.date || f.time !== b.time || applyFilters( 'bookalia.admin.bookingEditMoved', false, { b, f } );

	// Free times for the picked day, leaving this booking's own time free.
	useEffect( () => {
		if ( ! timing ) {
			setTimes( null );
			return undefined;
		}
		let live = true;
		setTimes( { loading: true, list: [] } );
		const query = applyFilters( 'bookalia.admin.bookingTimesQuery', { service: f.service, from: f.date, to: f.date, except: b.id, extras: extraIds.join( ',' ) }, b, f.ext );
		api( 'bookings/free-times', { query } )
			.then( ( d ) => {
				if ( live ) {
					const list = ( d.days[ 0 ] || { times: [] } ).times.map( ( t ) => t.time );
					setTimes( { loading: false, list } );
					if ( list.indexOf( f.time ) < 0 ) {
						set( { time: '' } );
					}
				}
			} )
			.catch( ( e ) => live && setTimes( { loading: false, list: [], error: e.message } ) );
		return () => {
			live = false;
		};
	}, [ timing, f.service, f.date, extraKey, JSON.stringify( f.ext ) ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const priceCents = '' === f.price.trim() ? null : toCents( f.price, S );
	const paid = b.paid_cents || 0;
	const diff = null !== priceCents && ! isNaN( priceCents ) && paid > 0 ? priceCents - paid : 0;

	const save = () => {
		const e = {};
		if ( timing && ! f.time ) {
			e.time = __( 'Pick a time', 'bookalia' );
		}
		if ( null !== priceCents && ( isNaN( priceCents ) || priceCents < 0 ) ) {
			e.price = __( 'The price must be 0 or more', 'bookalia' );
		}
		if ( null !== priceCents && ! isNaN( priceCents ) && priceCents !== b.total_cents && ! f.reason.trim() ) {
			e.price_reason = __( 'Say why the price changed', 'bookalia' );
		}
		setErrors( e );
		if ( Object.keys( e ).length ) {
			return;
		}
		const data = {
			service_id: f.service,
			extras: f.extras,
			date: f.date,
			time: f.time || b.time,
			note: f.note,
			notify: moved ? f.notify : true,
		};
		if ( null !== priceCents ) {
			data.price = f.price.trim();
			data.price_reason = f.reason.trim();
		}
		Object.assign( data, applyFilters( 'bookalia.admin.bookingEditData', {}, { b, f, set } ) );
		setBusy( true );
		setServerErr( '' );
		api( 'bookings/' + b.id + '/edit', { method: 'POST', data } )
			.then( ( n ) => {
				let msg = n.changes && n.changes.length ? __( 'Changes saved', 'bookalia' ) : __( 'Nothing changed', 'bookalia' );
				if ( n.owed_cents > 0 ) {
					msg = sprintf( /* translators: %s: amount. */ __( 'Changes saved. %s more to pay.', 'bookalia' ), n.owed_display );
				} else if ( n.refund_cents > 0 ) {
					msg = sprintf( /* translators: %s: amount. */ __( 'Changes saved. Refund %s.', 'bookalia' ), n.refund_display );
				}
				flash( msg );
				onSaved( n );
			} )
			.catch( ( err ) => {
				setErrors( ( err.data && err.data.errors ) || {} );
				setServerErr( err.message );
			} )
			.finally( () => setBusy( false ) );
	};

	const err = ( k ) =>
		errors[ k ] ? (
			<div className="err" role="alert">
				{ errors[ k ] }
			</div>
		) : null;

	return (
		<Drawer
			title={ sprintf( /* translators: %s: business word for booking. */ __( 'Edit %s', 'bookalia' ), term( 'booking' ) ) }
			help={ b.customer + ' · #' + b.id }
			onClose={ onClose }
			footer={
				<div className="bke-foot">
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button type="button" className="btn dk" disabled={ busy } onClick={ save } data-testid="booking-edit-save">
						{ busy ? __( 'Saving…', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
					</button>
				</div>
			}
		>
			<div className="bke">
				<div className="bke-f">
					<label htmlFor="bke-service">{ term( 'service', 'singular', true ) }</label>
					<Select
						id="bke-service"
						value={ String( f.service ) }
						label={ term( 'service', 'singular', true ) }
						options={ ( S.services.some( ( s ) => s.id === b.service_id ) ? [] : [ [ String( b.service_id ), b.service ] ] ).concat( S.services.map( ( s ) => [ String( s.id ), s.name + ' · ' + fmtDur( s.duration_min ) ] ) ) }
						onChange={ ( v ) => {
							const id = parseInt( v, 10 );
							const next = S.services.find( ( s ) => s.id === id );
							set( {
								service: id,
								extras: id === b.service_id ? extrasOf( b ) : {},
								ext: applyFilters( 'bookalia.admin.bookingEditService', f.ext, next, b ),
							} );
						} }
					/>
					{ err( 'service_id' ) }
				</div>

				{ applyFilters( 'bookalia.admin.bookingEditParts', null, { b, f, set: ( p ) => set( { ext: Object.assign( {}, f.ext, p ) } ), errors, service, setup: S, Select } ) }

				{ extraList.length > 0 && (
					<div className="bke-f">
						<div className="bke-l">{ __( 'Extras', 'bookalia' ) }</div>
						<div className="pick">
							{ extraList.map( ( x ) => {
								const on = !! f.extras[ x.id ];
								return (
									<button
										key={ x.id }
										type="button"
										className={ 'opt' + ( on ? ' on' : '' ) }
										aria-pressed={ on }
										onClick={ () => {
											const next = Object.assign( {}, f.extras );
											if ( on ) {
												delete next[ x.id ];
											} else {
												next[ x.id ] = x.min_qty || 1;
											}
											set( { extras: next } );
										} }
									>
										{ ( ( x.min_qty || 1 ) > 1 ? sprintf( /* translators: 1: how many, 2: extra name. */ __( '%1$d x %2$s', 'bookalia' ), x.min_qty, x.name ) : x.name ) + ' +' + money( x.price_cents * ( x.min_qty || 1 ), S ) }
									</button>
								);
							} ) }
						</div>
						{ err( 'extras' ) }
					</div>
				) }

				<div className="bke-f">
					<label htmlFor="bke-date">{ __( 'Date', 'bookalia' ) }</label>
					<input id="bke-date" className="tin" type="date" value={ f.date } onChange={ ( e ) => e.target.value && set( { date: e.target.value } ) } />
					<div className="pick">
						{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( n ) => {
							const d = addDays( b.date, n );
							return (
								<button key={ d } type="button" className={ 'opt' + ( f.date === d ? ' on' : '' ) } aria-pressed={ f.date === d } onClick={ () => set( { date: d } ) }>
									{ dayLabel( d, S.today ) }
								</button>
							);
						} ) }
					</div>
				</div>

				<div className="bke-f">
					<div className="bke-l">{ __( 'Time', 'bookalia' ) }</div>
					{ ! timing && (
						<div className="bke-now">
							<span>{ fm( b.time ) }</span>
							<button type="button" className="btn sm" onClick={ () => set( { pickTime: true } ) } data-testid="booking-edit-change-time">
								{ __( 'Change time', 'bookalia' ) }
							</button>
						</div>
					) }
					{ timing && times && times.loading && <span className="muted">{ __( 'Finding free times…', 'bookalia' ) }</span> }
					{ timing && times && times.error && <span className="err">{ times.error }</span> }
					{ timing && times && ! times.loading && ! times.error && ! times.list.length && <span className="muted">{ __( 'No free times this day. Try another day.', 'bookalia' ) }</span> }
					{ timing && times && times.list.length > 0 && (
						<div className="pick" data-testid="booking-edit-times">
							{ times.list.map( ( t ) => (
								<button key={ t } type="button" data-time={ t } className={ 'opt' + ( f.time === t ? ' on' : '' ) } aria-pressed={ f.time === t } onClick={ () => set( { time: t } ) }>
									{ fm( t ) }
								</button>
							) ) }
						</div>
					) }
					{ err( 'time' ) }
				</div>

				{ can( 'payments', 'edit' ) && (
					<div className="bke-row">
						<div className="bke-f">
							<label htmlFor="bke-price">{ __( 'New price', 'bookalia' ) }</label>
							<input id="bke-price" className="tin" type="text" inputMode="decimal" placeholder={ b.total_display } value={ f.price } onChange={ ( e ) => set( { price: e.target.value } ) } />
							{ err( 'price' ) }
						</div>
						{ '' !== f.price.trim() && (
							<div className="bke-f">
								<label htmlFor="bke-reason">{ __( 'Reason', 'bookalia' ) }</label>
								<input id="bke-reason" className="tin" type="text" placeholder={ __( 'e.g. Loyal client discount', 'bookalia' ) } value={ f.reason } onChange={ ( e ) => set( { reason: e.target.value } ) } />
								{ err( 'price_reason' ) }
							</div>
						) }
					</div>
				) }
				{ '' === f.price.trim() && can( 'payments', 'edit' ) && <div className="bke-help">{ __( 'Leave empty to work the price out again from what you picked.', 'bookalia' ) }</div> }
				{ diff > 0 && <div className="bke-diff" data-testid="booking-edit-diff">{ sprintf( /* translators: %s: amount. */ __( 'Already paid. They owe %s more.', 'bookalia' ), money( diff, S ) ) }</div> }
				{ diff < 0 && <div className="bke-diff" data-testid="booking-edit-diff">{ sprintf( /* translators: %s: amount. */ __( 'Already paid. Refund %s.', 'bookalia' ), money( -diff, S ) ) }</div> }

				<div className="bke-f">
					<label htmlFor="bke-note">{ __( 'Note', 'bookalia' ) }</label>
					<textarea id="bke-note" className="tin ta" rows="3" value={ f.note } onChange={ ( e ) => set( { note: e.target.value } ) }></textarea>
				</div>

				{ moved && (
					<div className="ilist">
						<SwitchRow
							label={ sprintf( /* translators: %s: business word for customer. */ __( 'Tell the %s', 'bookalia' ), term( 'customer' ) ) }
							help={ __( 'Send the changed details by email.', 'bookalia' ) }
							on={ f.notify }
							onChange={ ( v ) => set( { notify: v } ) }
						/>
					</div>
				) }

				{ serverErr && (
					<div className="err" role="alert">
						{ serverErr }
					</div>
				) }
			</div>
		</Drawer>
	);
}

/**
 * The customer form, opened from a booking. Loads the groups and tags it needs first.
 *
 * @param {Object} props Props: id, flash, onClose, onSaved.
 * @return {Element} Form.
 */
export function BookingCustomerEdit( { id, flash, onClose, onSaved } ) {
	const [ lists, setLists ] = useState( null );
	useEffect( () => {
		Promise.all( [ api( 'customers/groups' ).catch( () => ( { items: [] } ) ), api( 'customers/tags' ).catch( () => ( { items: [] } ) ) ] ).then( ( r ) => setLists( { groups: r[ 0 ].items || [], tags: r[ 1 ].items || [] } ) );
	}, [] );
	if ( ! lists ) {
		return (
			<Drawer title={ term( 'customer', 'singular', true ) } onClose={ onClose }>
				<div className="muted">{ __( 'Loading…', 'bookalia' ) }</div>
			</Drawer>
		);
	}
	return <CustomerForm id={ id } groups={ lists.groups } allTags={ lists.tags } flash={ flash } onClose={ onClose } onSaved={ onSaved } />;
}

// The Edit button next to a booking's customer (40px tall).
export function CustomerEditButton( { b, onClick } ) {
	if ( ! b.customer_id || ! canEditCustomer() ) {
		return null;
	}
	return (
		<button type="button" className="btn bke-cbtn" onClick={ onClick } data-testid="booking-customer-edit" aria-label={ sprintf( /* translators: %s: customer name. */ __( 'Edit %s', 'bookalia' ), b.customer ) }>
			{ __( 'Edit', 'bookalia' ) }
		</button>
	);
}

