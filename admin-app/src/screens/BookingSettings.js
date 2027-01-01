/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings sections for bookings: Booking rules (General) and Custom appointment
 * statuses (Scheduling).
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, Select, Switch, SwitchEnd, Loading, LoadError } from './parts';
import { resetBookingSetup } from './bookings/shared';
import { term } from '../term';

const EARLIEST = () => [
	[ 0, __( 'Any time', 'bookalia' ) ],
	[ 30, __( '30 minutes from now', 'bookalia' ) ],
	[ 60, __( '1 hour from now', 'bookalia' ) ],
	[ 120, __( '2 hours from now', 'bookalia' ) ],
	[ 240, __( '4 hours from now', 'bookalia' ) ],
	[ 720, __( '12 hours from now', 'bookalia' ) ],
	[ 1440, __( '1 day from now', 'bookalia' ) ],
	[ 2880, __( '2 days from now', 'bookalia' ) ],
];
const LATEST = [ 7, 14, 30, 60, 90, 180, 365 ];
const CANCEL = [ 0, 2, 12, 24, 48, 72 ];
const HOLD = [ 5, 10, 15, 20, 30, 60 ];
// Minutes a guest has to confirm their email (Booking rules, email check).
const CHECK_MINUTES = [ 10, 15, 20, 30, 45, 60, 120 ];
const NOSHOW = [ 0, 1, 2, 3, 4, 5 ];
const AFTER = [ 0, 1, 2, 3, 6, 12, 24 ];
const FUTURE = [ 0, 1, 2, 3, 5, 10 ];

/*
 * More Booking rules rows from an add-on (filter bookalia.admin.bookingRules). Each part:
 * { id, render( { form, set } ) }, where set( key )( value ) changes one rule.
 */
const ruleParts = () => {
	const parts = applyFilters( 'bookalia.admin.bookingRules', [] );
	return Array.isArray( parts ) ? parts.filter( ( p ) => p && p.id && 'function' === typeof p.render ) : [];
};

function Item( { label, help, children } ) {
	return (
		<div className="irow">
			<div className="g">
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '0 1 260px', minWidth: 0 } }>{ children }</div>
		</div>
	);
}

// Keep a saved value in the list even when it is not one of the usual ones.
const withValue = ( opts, v, label ) => ( opts.some( ( o ) => String( o[ 0 ] ) === String( v ) ) ? opts : opts.concat( [ [ v, label( v ) ] ] ) );

export function BookingRules( { flash } ) {
	const saved = useLoad( 'settings/booking-rules' );
	const [ form, setForm ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( key, cast = ( v ) => v ) => ( v ) => setForm( Object.assign( {}, form, { [ key ]: cast( v ) } ) );
	const num = ( v ) => parseInt( v, 10 ) || 0;
	const save = () => {
		setSaving( true );
		api( 'settings/booking-rules', { method: 'POST', data: form } )
			.then( ( json ) => {
				saved.setData( json );
				setForm( json );
				flash( sprintf( /* translators: %s: business word, like service or client. */ __( '%s rules saved', 'bookalia' ), term( 'booking', 'singular', true ) ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'When people can book', 'bookalia' ) }</h3>
			<div className="ilist">
				<Item label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Earliest %s', 'bookalia' ), term( 'booking' ) ) } help={ sprintf( /* translators: %1$s: business word, like services. */ __( 'For all %1$s, except ones with their own time.', 'bookalia' ), term( 'service', 'plural' ) ) }>
					<Select full label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Earliest %s', 'bookalia' ), term( 'booking' ) ) } value={ String( form.earliest_min ) } onChange={ set( 'earliest_min', num ) } opts={ withValue( EARLIEST(), form.earliest_min, ( v ) => sprintf( /* translators: %d: minutes. */ __( '%d minutes from now', 'bookalia' ), v ) ) } />
				</Item>
				<Item label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Latest %s', 'bookalia' ), term( 'booking' ) ) }>
					<Select
						full
						label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Latest %s', 'bookalia' ), term( 'booking' ) ) }
						value={ String( form.latest_days ) }
						onChange={ set( 'latest_days', num ) }
						opts={ withValue(
							LATEST.map( ( d ) => [ d, sprintf( /* translators: %d: days. */ __( '%d days ahead', 'bookalia' ), d ) ] ),
							form.latest_days,
							( v ) => sprintf( /* translators: %d: days. */ __( '%d days ahead', 'bookalia' ), v )
						) }
					/>
				</Item>
				<Item label={ __( 'Time slot steps', 'bookalia' ) } help={ __( 'How far apart the free times are.', 'bookalia' ) }>
					<Select full label={ __( 'Time slot steps', 'bookalia' ) } value={ String( form.step_min ) } onChange={ set( 'step_min' ) } opts={ [ 5, 10, 15, 20, 30, 60 ].map( ( m ) => [ String( m ), sprintf( /* translators: %d: minutes. */ __( 'Every %d minutes', 'bookalia' ), m ) ] ).concat( [ [ 'length', sprintf( /* translators: %s: business word, like service or class. */ __( 'The length of the %s', 'bookalia' ), term( 'service' ) ) ] ] ) } />
				</Item>
				<div className="irow">
					<div className="g">
						<div className="il">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking', 'plural' ) ) }</div>
						<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'For %s from your website.', 'bookalia' ), term( 'booking', 'plural' ) ) }</div>
					</div>
					<div className="seg" role="group" aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking', 'plural' ) ) }>
						{ [
							[ 'confirmed', __( 'Confirm automatically', 'bookalia' ) ],
							[ 'pending', __( 'I approve each one', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.new_status === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.new_status === o[ 0 ] } onClick={ () => set( 'new_status' )( o[ 0 ] ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</div>
			</div>
			<h3 className="ihead">{ __( 'Who can book and how much', 'bookalia' ) }</h3>
			<div className="ilist">
				<Item
					label={ __( 'Extras and clean up can run past closing', 'bookalia' ) }
					help={ sprintf(
						/* translators: %s: business word for service. */
						__( 'Only the %s itself must fit in the working hours and stay out of breaks. Extras and clean up time may run past the end or into a break, and still block the calendar.', 'bookalia' ),
						term( 'service' )
					) }
				>
					<SwitchEnd on={ !! form.extras_past_hours } onClick={ () => set( 'extras_past_hours' )( ! form.extras_past_hours ) } label={ __( 'Extras and clean up can run past closing', 'bookalia' ) } />
				</Item>
				<Item label={ __( 'Overlapping times share places', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'For group %s: people booked at times that overlap count toward the same places.', 'bookalia' ), term( 'service', 'plural' ) ) }>
					<SwitchEnd on={ !! form.shared_capacity } onClick={ () => set( 'shared_capacity' )( ! form.shared_capacity ) } label={ __( 'Overlapping times share places', 'bookalia' ) } />
				</Item>
				<Item label={ sprintf( /* translators: %s: business word for bookings. */ __( 'Most upcoming %s per person', 'bookalia' ), term( 'booking', 'plural' ) ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'For website %s.', 'bookalia' ), term( 'booking', 'plural' ) ) }>
					<Select
						full
						label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Most upcoming %s per person', 'bookalia' ), term( 'booking', 'plural' ) ) }
						value={ String( form.max_future ) }
						onChange={ set( 'max_future', num ) }
						opts={ withValue(
							FUTURE.map( ( n ) => [ n, n ? sprintf( /* translators: %d: number. */ __( 'Up to %d', 'bookalia' ), n ) : __( 'No limit', 'bookalia' ) ] ),
							form.max_future,
							( v ) => sprintf( /* translators: %d: number. */ __( 'Up to %d', 'bookalia' ), v )
						) }
					/>
				</Item>
				<Item label={ __( 'Hold the time while paying', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Nobody else can book the time while the %s pays online. It is let go when the payment fails or this time runs out.', 'bookalia' ), term( 'customer' ) ) }>
					<Select
						full
						label={ __( 'Hold the time while paying', 'bookalia' ) }
						value={ String( form.hold_minutes ) }
						onChange={ set( 'hold_minutes', num ) }
						opts={ withValue(
							HOLD.map( ( m ) => [ m, sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'bookalia' ), m ) ] ),
							form.hold_minutes,
							( v ) => sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'bookalia' ), v )
						) }
					/>
				</Item>
				<Item label={ sprintf( /* translators: %s: business word, like booking. */ __( 'Guests confirm their email before the %s is final', 'bookalia' ), term( 'booking' ) ) } help={ sprintf( /* translators: 1: business word for booking, 2: business word for customers. */ __( 'Stops fake website %1$s. Guests get a code and a link by email. Signed in %2$s and %1$s you make skip it.', 'bookalia' ), term( 'booking', 'plural' ), term( 'customer', 'plural' ) ) }>
					<SwitchEnd on={ !! form.email_check } onClick={ () => set( 'email_check' )( ! form.email_check ) } label={ sprintf( /* translators: %s: business word, like booking. */ __( 'Guests confirm their email before the %s is final', 'bookalia' ), term( 'booking' ) ) } />
				</Item>
				{ !! form.email_check && (
					<Item label={ __( 'Time to confirm the email', 'bookalia' ) } help={ __( 'The time is held while the guest confirms. When it runs out, the time is let go and the guest is told.', 'bookalia' ) }>
						<Select
							full
							label={ __( 'Time to confirm the email', 'bookalia' ) }
							value={ String( form.email_check_minutes || 30 ) }
							onChange={ set( 'email_check_minutes', num ) }
							opts={ withValue(
								CHECK_MINUTES.map( ( m ) => [ m, sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'bookalia' ), m ) ] ),
								form.email_check_minutes || 30,
								( v ) => sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'bookalia' ), v )
							) }
						/>
					</Item>
				) }
				<div className="irow">
					<div className="g">
						<div className="il">{ sprintf( /* translators: 1: business word for customers, 2: business word for bookings. */ __( 'When %1$s move %2$s', 'bookalia' ), term( 'customer', 'plural' ), term( 'booking', 'plural' ) ) }</div>
						<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'From the %s page or the portal.', 'bookalia' ), term( 'booking' ) ) }</div>
					</div>
					<div className="seg" role="group" aria-label={ sprintf( /* translators: 1: business word for customers, 2: business word for bookings. */ __( 'When %1$s move %2$s', 'bookalia' ), term( 'customer', 'plural' ), term( 'booking', 'plural' ) ) }>
						{ [
							[ 'keep', __( 'Keep the status', 'bookalia' ) ],
							[ 'pending', __( 'I approve it again', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.move_status === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.move_status === o[ 0 ] } onClick={ () => set( 'move_status' )( o[ 0 ] ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</div>
				{ ruleParts().map( ( p ) => (
					<Fragment key={ p.id }>{ p.render( { form, set } ) }</Fragment>
				) ) }
			</div>
			<h3 className="ihead">{ __( 'No-shows', 'bookalia' ) }</h3>
			<div className="ilist">
				<Item label={ __( 'After this many no-shows', 'bookalia' ) }>
					<Select
						full
						label={ __( 'After this many no-shows', 'bookalia' ) }
						value={ String( form.noshow_limit ) }
						onChange={ set( 'noshow_limit', num ) }
						opts={ withValue(
							NOSHOW.map( ( n ) => [ n, n ? String( n ) : __( 'Off', 'bookalia' ) ] ),
							form.noshow_limit,
							( v ) => String( v )
						) }
					/>
				</Item>
				{ form.noshow_limit > 0 && (
					<Fragment>
						<div className="irow">
							<div className="g">
								<div className="il">{ __( 'Then', 'bookalia' ) }</div>
							</div>
							<div className="seg" role="group" aria-label={ __( 'Then', 'bookalia' ) }>
								{ [
									[ 'prepay', __( 'Ask to pay up front', 'bookalia' ) ],
									[ 'block', sprintf( /* translators: %s: business word, like service or client. */ __( 'Stop online %s', 'bookalia' ), term( 'booking' ) ) ],
								].map( ( o ) => (
									<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.noshow_action === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.noshow_action === o[ 0 ] } onClick={ () => set( 'noshow_action' )( o[ 0 ] ) }>
										{ o[ 1 ] }
									</button>
								) ) }
							</div>
						</div>
						<div className="irow" style={ { flexDirection: 'column', alignItems: 'stretch' } }>
							<label className="il" htmlFor="br-noshow">
								{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Message to the %s', 'bookalia' ), term( 'customer' ) ) }
							</label>
							<textarea id="br-noshow" className="tin ta" rows="2" maxLength="300" placeholder={ 'block' === form.noshow_action ? __( 'e.g. Please call us to book.', 'bookalia' ) : __( 'e.g. Please pay online to book.', 'bookalia' ) } value={ form.noshow_message || '' } onChange={ ( e ) => set( 'noshow_message' )( e.target.value ) }></textarea>
						</div>
					</Fragment>
				) }
			</div>
			<h3 className="ihead">{ __( 'After the visit', 'bookalia' ) }</h3>
			<div className="ilist">
				<Item
					label={ __( 'Mark visits completed automatically', 'bookalia' ) }
					help={ __(
						'Confirmed visits turn Completed a while after they end, so emails that wait for a finished visit go out without anyone marking them. Only visits that ended in the last 7 days are changed, so turning this on does not send emails for old visits. You can still change one to No-show.',
						'bookalia'
					) }
				>
					<SwitchEnd on={ !! form.auto_complete } onClick={ () => set( 'auto_complete' )( ! form.auto_complete ) } label={ __( 'Mark visits completed automatically', 'bookalia' ) } />
				</Item>
				{ !! form.auto_complete && (
					<Fragment>
						<Item label={ __( 'After the visit ends', 'bookalia' ) }>
							<Select
								full
								label={ __( 'After the visit ends', 'bookalia' ) }
								value={ String( form.auto_complete_hours ) }
								onChange={ set( 'auto_complete_hours', num ) }
								opts={ withValue(
									AFTER.map( ( h ) => [ h, h ? sprintf( /* translators: %d: hours. */ _n( '%d hour later', '%d hours later', h, 'bookalia' ), h ) : __( 'Right away', 'bookalia' ) ] ),
									form.auto_complete_hours,
									( v ) => sprintf( /* translators: %d: hours. */ _n( '%d hour later', '%d hours later', v, 'bookalia' ), v )
								) }
							/>
						</Item>
						<Item label={ __( 'Only when paid in full', 'bookalia' ) } help={ __( 'Visits with money still owed stay as they are until they are paid.', 'bookalia' ) }>
							<SwitchEnd on={ !! form.auto_complete_paid } onClick={ () => set( 'auto_complete_paid' )( ! form.auto_complete_paid ) } label={ __( 'Only when paid in full', 'bookalia' ) } />
						</Item>
					</Fragment>
				) }
			</div>
			<h3 className="ihead">{ __( 'Cancelling', 'bookalia' ) }</h3>
			<div className="ilist">
				<Item label={ __( 'Free cancellation', 'bookalia' ) } help={ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( '%1$s can cancel or move %2$s in the portal until this time.', 'bookalia' ), term( 'customer', 'plural', true ), term( 'booking', 'plural' ) ) }>
					<Select
						full
						label={ __( 'Free cancellation', 'bookalia' ) }
						value={ String( form.cancel_hours ) }
						onChange={ set( 'cancel_hours', num ) }
						opts={ withValue(
							CANCEL.map( ( h ) => [ h, h ? sprintf( /* translators: %d: hours. */ __( 'Up to %d hours before', 'bookalia' ), h ) : __( 'Any time before', 'bookalia' ) ] ),
							form.cancel_hours,
							( v ) => sprintf( /* translators: %d: hours. */ __( 'Up to %d hours before', 'bookalia' ), v )
						) }
					/>
				</Item>
				<Item label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s must accept the policy', 'bookalia' ), term( 'customer', 'singular', true ) ) } help={ __( 'They tick a box with your policy when they book.', 'bookalia' ) }>
					<SwitchEnd on={ !! form.accept_policy } onClick={ () => set( 'accept_policy' )( ! form.accept_policy ) } label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s must accept the policy', 'bookalia' ), term( 'customer', 'singular', true ) ) } />
				</Item>
				{ !! form.accept_policy && (
					<div className="irow" style={ { flexDirection: 'column', alignItems: 'stretch' } }>
						<label className="il" htmlFor="br-policy">
							{ __( 'Your cancellation policy', 'bookalia' ) }
						</label>
						<textarea id="br-policy" className="tin ta" rows="3" placeholder={ __( 'e.g. Cancel or move up to 24 hours before for free.', 'bookalia' ) } value={ form.policy_text || '' } onChange={ ( e ) => set( 'policy_text' )( e.target.value ) }></textarea>
					</div>
				) }
			</div>
			<div>
				<button type="button" className="btn dk" onClick={ save } disabled={ saving }>
					{ saving ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

// Three switches for one status: keeps the time booked, on the "To confirm" list, hidden on the calendar.
function StatusRules( { row, put, fixed } ) {
	const rule = ( key, label ) => (
		<label style={ { display: 'flex', alignItems: 'center', gap: 8, fontSize: 13 } }>
			<Switch on={ !! row[ key ] } onClick={ () => ! ( fixed && 'holds' === key ) && put( { [ key ]: ! row[ key ] } ) } label={ label } />
			{ label }
		</label>
	);
	return (
		<div className="bk-rules">
			{ fixed ? <span aria-hidden="true"></span> : rule( 'holds', __( 'Keeps the time booked', 'bookalia' ) ) }
			{ rule( 'pending', __( 'On the To confirm list', 'bookalia' ) ) }
			{ rule( 'hide', __( 'Hidden on the calendar', 'bookalia' ) ) }
		</div>
	);
}

export function BookingStatuses( { flash } ) {
	const saved = useLoad( 'booking-statuses' );
	const [ rows, setRows ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ built, setBuilt ] = useState( null );
	useEffect( () => {
		if ( saved.data && ! rows ) {
			setRows( saved.data.items.filter( ( s ) => ! s.builtin ) );
			setBuilt( saved.data.items.filter( ( s ) => s.builtin ) );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! rows || ! built ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const put = ( i, patch ) => setRows( rows.map( ( r, j ) => ( j === i ? Object.assign( {}, r, patch ) : r ) ) );
	const save = () => {
		setSaving( true );
		setError( '' );
		api( 'booking-statuses', { method: 'PUT', data: { statuses: rows, builtin: built.map( ( b ) => ( { key: b.key, holds: b.holds, pending: b.pending, hide: b.hide } ) ) } } )
			.then( ( json ) => {
				saved.setData( json );
				setRows( json.items.filter( ( s ) => ! s.builtin ) );
				setBuilt( json.items.filter( ( s ) => s.builtin ) );
				resetBookingSetup();
				flash( __( 'Statuses saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Built in', 'bookalia' ) }</h3>
			<div className="ilist">
				{ built.map( ( b, i ) => (
					<div key={ b.key } className="irow" style={ { flexWrap: 'wrap' } } data-status={ b.key }>
						<span className="pill" style={ { background: b.color + '26', color: b.color, flex: '0 0 96px', justifyContent: 'center' } }>
							{ b.label }
						</span>
						<StatusRules row={ b } fixed={ 'cancelled' === b.key } put={ ( patch ) => setBuilt( built.map( ( x, j ) => ( j === i ? Object.assign( {}, x, patch ) : x ) ) ) } />
					</div>
				) ) }
			</div>
			<h3 className="ihead">{ __( 'Your own statuses', 'bookalia' ) }</h3>
			<div className="ilist">
				{ ! rows.length && (
					<div className="irow">
						<span className="muted">{ __( 'Add your own steps, like Checked in or Running late.', 'bookalia' ) }</span>
					</div>
				) }
				{ rows.map( ( r, i ) => (
					<div key={ i } className="irow" style={ { flexWrap: 'wrap' } }>
						<input type="color" aria-label={ __( 'Colour', 'bookalia' ) } value={ r.color || '#5F6079' } onChange={ ( e ) => put( i, { color: e.target.value } ) } style={ { width: 40, height: 40, border: 0, background: 'transparent', padding: 0 } } />
						<input className="tin" type="text" aria-label={ __( 'Status name', 'bookalia' ) } placeholder={ __( 'e.g. Checked in', 'bookalia' ) } value={ r.label } onChange={ ( e ) => put( i, { label: e.target.value } ) } style={ { flex: '1 1 160px', minWidth: 0 } } maxLength="40" />
						<StatusRules row={ r } put={ ( patch ) => put( i, patch ) } />
						<button type="button" className="btn sm gh rd" onClick={ () => setRows( rows.filter( ( x, j ) => j !== i ) ) }>
							{ __( 'Remove', 'bookalia' ) }
						</button>
					</div>
				) ) }
			</div>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn" onClick={ () => setRows( rows.concat( [ { key: '', label: '', color: '#0E7C86', holds: true, pending: false, hide: false } ] ) ) }>
					{ __( '+ Add a status', 'bookalia' ) }
				</button>
				<button type="button" className="btn dk" onClick={ save } disabled={ saving }>
					{ saving ? __( 'Saving...', 'bookalia' ) : __( 'Save statuses', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
