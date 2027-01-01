/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Google Calendar advanced settings: event title and text, place, colour, which statuses make
 * events, guests and reminders, busy time rules, sync window and changes made in Google.
 *
 * Free uses it for the owner's calendar. An add-on can use the same form
 * member's own calendar (window.bookaliaAdminUI.GoogleAdvanced).
 */
import { createElement, Fragment, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { Select, SwitchEnd } from './parts';
import { loc } from '../locale';

// Google's own event colours, by id.
export const GOOGLE_COLORS = () => [
	[ '1', '#7986CB', __( 'Lavender', 'bookalia' ) ],
	[ '2', '#33B679', __( 'Sage', 'bookalia' ) ],
	[ '3', '#8E24AA', __( 'Grape', 'bookalia' ) ],
	[ '4', '#E67C73', __( 'Flamingo', 'bookalia' ) ],
	[ '5', '#F6BF26', __( 'Banana', 'bookalia' ) ],
	[ '6', '#F4511E', __( 'Tangerine', 'bookalia' ) ],
	[ '7', '#039BE5', __( 'Peacock', 'bookalia' ) ],
	[ '8', '#616161', __( 'Graphite', 'bookalia' ) ],
	[ '9', '#3F51B5', __( 'Blueberry', 'bookalia' ) ],
	[ '10', '#0B8043', __( 'Basil', 'bookalia' ) ],
	[ '11', '#D50000', __( 'Tomato', 'bookalia' ) ],
];

function Row( { label, help, children, htmlFor } ) {
	return (
		<div className="irow">
			<div className="g" style={ { flex: '1 1 220px' } }>
				{ htmlFor ? (
					<label className="il" htmlFor={ htmlFor } style={ { fontWeight: 600 } }>
						{ label }
					</label>
				) : (
					<div className="il" style={ { fontWeight: 600 } }>
						{ label }
					</div>
				) }
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function Minutes( { id, value, onChange, max, label } ) {
	return (
		<div style={ { display: 'flex', alignItems: 'center', gap: 8 } }>
			<input id={ id } className="tin" type="number" inputMode="numeric" min={ 0 } max={ max } value={ value } onChange={ ( e ) => onChange( Math.max( 0, Math.min( max, parseInt( e.target.value || '0', 10 ) || 0 ) ) ) } style={ { width: 96 } } aria-label={ label } />
			<span className="muted" style={ { fontSize: 13 } }>
				{ __( 'minutes', 'bookalia' ) }
			</span>
		</div>
	);
}

function Days( { id, value, onChange, max, label, zeroText } ) {
	return (
		<div style={ { display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' } }>
			<input id={ id } className="tin" type="number" inputMode="numeric" min={ 0 } max={ max } value={ value } onChange={ ( e ) => onChange( Math.max( 0, Math.min( max, parseInt( e.target.value || '0', 10 ) || 0 ) ) ) } style={ { width: 96 } } aria-label={ label } />
			<span className="muted" style={ { fontSize: 13 } }>
				{ 0 === Number( value ) && zeroText ? zeroText : __( 'days', 'bookalia' ) }
			</span>
		</div>
	);
}

/**
 * Buttons that put a {placeholder} where the cursor is in the title or text box.
 *
 * @param {Object}   props
 * @param {Object}   props.groups Group name => keys.
 * @param {Function} props.onPick Called with the key.
 */
function Insert( { groups, onPick } ) {
	const [ open, setOpen ] = useState( false );
	const list = Object.entries( groups || {} );
	if ( ! list.length ) {
		return null;
	}
	return (
		<div style={ { display: 'flex', flexDirection: 'column', gap: 8 } }>
			<button type="button" className="btn gh sm" style={ { alignSelf: 'flex-start' } } aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
				{ open ? __( 'Hide details', 'bookalia' ) : __( 'Insert details', 'bookalia' ) }
			</button>
			{ open &&
				list.map( ( [ group, keys ] ) => (
					<div key={ group } style={ { display: 'flex', flexDirection: 'column', gap: 4 } }>
						<div className="ihelp" style={ { fontWeight: 600 } }>
							{ group }
						</div>
						<div style={ { display: 'flex', flexWrap: 'wrap', gap: 6 } }>
							{ keys.map( ( k ) => (
								<button key={ k } type="button" className="pill" dir="ltr" style={ { minHeight: 40, border: '1px solid var(--line)', background: 'var(--fill)', cursor: 'pointer', fontFamily: 'monospace', fontSize: 12 } } onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => onPick( k ) }>
									{ '{' + k + '}' }
								</button>
							) ) }
						</div>
					</div>
				) ) }
		</div>
	);
}

/**
 * The advanced settings form.
 *
 * @param {Object}   props
 * @param {Object}   props.value        Saved and changed values.
 * @param {Function} props.onChange     Called with a patch.
 * @param {Array}    props.calendars    Calendars in the account ({ id, name, write }), or null while loading.
 * @param {Object}   props.placeholders Group name => keys.
 * @param {Object}   props.defaults     { title, description } used when the boxes are empty.
 * @param {Object}   props.errors       Field errors.
 * @param {string}   props.idPrefix     Start of element ids, so two forms can share a page.
 */
export default function GoogleAdvanced( { value, onChange, calendars, placeholders, defaults = {}, errors = {}, idPrefix = 'gca' } ) {
	const v = value || {};
	const title = useRef( null );
	const text = useRef( null );
	const last = useRef( 'title' );
	const id = ( k ) => idPrefix + '-' + k;
	const set = ( k, val ) => onChange( { [ k ]: val } );

	const insert = ( key ) => {
		const which = last.current;
		const el = 'title' === which ? title.current : text.current;
		const cur = String( v[ which ] || '' ) || ( 'title' === which ? defaults.title || '' : defaults.description || '' );
		const tag = '{' + key + '}';
		const at = el && typeof el.selectionStart === 'number' && String( v[ which ] || '' ) ? el.selectionStart : cur.length;
		const end = el && typeof el.selectionEnd === 'number' && String( v[ which ] || '' ) ? el.selectionEnd : cur.length;
		const sep = 'description' === which && at === cur.length && cur && ! cur.endsWith( '\n' ) ? '\n' : '';
		set( which, cur.slice( 0, at ) + sep + tag + cur.slice( end ) );
		if ( el ) {
			window.requestAnimationFrame( () => {
				el.focus();
				const pos = at + sep.length + tag.length;
				el.setSelectionRange( pos, pos );
			} );
		}
	};

	const busy = Array.isArray( v.busy_calendars ) ? v.busy_calendars : [];
	const toggleBusy = ( calId ) => set( 'busy_calendars', busy.indexOf( calId ) >= 0 ? busy.filter( ( c ) => c !== calId ) : busy.concat( [ calId ] ) );
	const colors = GOOGLE_COLORS();
	const bookings = term( 'booking', 'plural' );
	const Bookings = term( 'booking', 'plural', true );

	return (
		<Fragment>
			<h4 className="ihead">{ __( 'Event details', 'bookalia' ) }</h4>
			<div className="ilist">
				<Row label={ __( 'Event title', 'bookalia' ) } htmlFor={ id( 'title' ) } help={ __( 'Leave empty to use the default. Press Insert details to add a detail.', 'bookalia' ) }>
					<input
						ref={ title }
						id={ id( 'title' ) }
						className="tin"
						type="text"
						dir="auto"
						value={ v.title || '' }
						placeholder={ defaults.title || '' }
						onFocus={ () => ( last.current = 'title' ) }
						onChange={ ( e ) => set( 'title', e.target.value ) }
						style={ { width: '100%' } }
					/>
					{ errors.title && <div className="err">{ errors.title }</div> }
				</Row>
				<Row label={ __( 'Event text', 'bookalia' ) } htmlFor={ id( 'description' ) } help={ __( 'Shown inside the event. Empty lines are left out.', 'bookalia' ) }>
					<textarea
						ref={ text }
						id={ id( 'description' ) }
						className="tin"
						dir="auto"
						rows={ 6 }
						value={ v.description || '' }
						placeholder={ defaults.description || '' }
						onFocus={ () => ( last.current = 'description' ) }
						onChange={ ( e ) => set( 'description', e.target.value ) }
						style={ { width: '100%', minHeight: 120, resize: 'vertical' } }
					/>
					{ errors.description && <div className="err">{ errors.description }</div> }
				</Row>
				<div className="irow">
					<Insert groups={ placeholders } onPick={ insert } />
				</div>
				<Row label={ __( 'Event place', 'bookalia' ) } htmlFor={ id( 'where' ) } help={ __( 'When the chosen one is empty, the place of the visit is used.', 'bookalia' ) }>
					<Select
						id={ id( 'where' ) }
						full
						value={ v.where || 'auto' }
						onChange={ ( val ) => set( 'where', val ) }
						opts={ [
							[ 'auto', __( 'Where the visit happens', 'bookalia' ) ],
							[ 'business', __( 'Business address', 'bookalia' ) ],
							[ 'online', __( 'Online meeting link', 'bookalia' ) ],
							[ 'customer', sprintf( /* translators: %s: business word, like client. */ __( '%s address', 'bookalia' ), term( 'customer', 'singular', true ) ) ],
							[ 'none', __( 'No place', 'bookalia' ) ],
						] }
					/>
				</Row>
				<Row label={ __( 'Event colour', 'bookalia' ) } help={ __( 'One of Google’s event colours.', 'bookalia' ) }>
					<div role="radiogroup" aria-label={ __( 'Event colour', 'bookalia' ) } style={ { display: 'flex', flexWrap: 'wrap', gap: 6 } }>
						<button type="button" role="radio" aria-checked={ ! v.color } className="btn gh sm" style={ { minHeight: 40, outline: ! v.color ? '2px solid var(--ink)' : 'none' } } onClick={ () => set( 'color', '' ) }>
							{ __( 'Calendar colour', 'bookalia' ) }
						</button>
						{ colors.map( ( c ) => (
							<button
								key={ c[ 0 ] }
								type="button"
								role="radio"
								aria-checked={ v.color === c[ 0 ] }
								aria-label={ c[ 2 ] }
								title={ c[ 2 ] }
								onClick={ () => set( 'color', c[ 0 ] ) }
								style={ { width: 40, height: 40, borderRadius: 20, border: '2px solid var(--glass, #fff)', background: c[ 1 ], cursor: 'pointer', boxShadow: v.color === c[ 0 ] ? '0 0 0 2px var(--ink)' : '0 0 0 1px var(--line)' } }
							/>
						) ) }
					</div>
				</Row>
			</div>

			<h4 className="ihead">{ sprintf( /* translators: %s: business word, like appointments. */ __( 'Which %s make events', 'bookalia' ), bookings ) }</h4>
			<div className="ilist">
				<Row label={ __( 'Confirmed', 'bookalia' ) } help={ __( 'Confirmed, arrived, in progress, done and no-show.', 'bookalia' ) }>
					<SwitchEnd on={ false !== v.send_confirmed } label={ __( 'Confirmed', 'bookalia' ) } onClick={ () => set( 'send_confirmed', false === v.send_confirmed ) } />
				</Row>
				<Row label={ __( 'Waiting to confirm', 'bookalia' ) } help={ __( 'Add them before you confirm them.', 'bookalia' ) }>
					<SwitchEnd on={ false !== v.send_pending } label={ __( 'Waiting to confirm', 'bookalia' ) } onClick={ () => set( 'send_pending', false === v.send_pending ) } />
				</Row>
				<Row label={ __( 'When cancelled', 'bookalia' ) } htmlFor={ id( 'cancelled' ) } help={ __( 'A kept event shows "Cancelled" and does not block time.', 'bookalia' ) }>
					<Select
						id={ id( 'cancelled' ) }
						full
						value={ v.cancelled || 'delete' }
						onChange={ ( val ) => set( 'cancelled', val ) }
						opts={ [
							[ 'delete', __( 'Delete the event', 'bookalia' ) ],
							[ 'keep', __( 'Keep it, marked cancelled', 'bookalia' ) ],
						] }
					/>
				</Row>
			</div>

			<h4 className="ihead">{ __( 'Guests and reminders', 'bookalia' ) }</h4>
			<div className="ilist">
				<Row label={ sprintf( /* translators: %s: business word, like client. */ __( 'Add the %s as a guest', 'bookalia' ), term( 'customer' ) ) } help={ __( 'Google emails them an invite and every change. Bookalia’s own emails still go out.', 'bookalia' ) }>
					<SwitchEnd on={ !! v.invite } label={ __( 'Add as a guest', 'bookalia' ) } onClick={ () => set( 'invite', ! v.invite ) } />
				</Row>
				<Row label={ __( 'Google reminders', 'bookalia' ) } htmlFor={ id( 'reminders' ) } help={ __( 'Reminders that Google shows you on your phone or computer.', 'bookalia' ) }>
					<Select
						id={ id( 'reminders' ) }
						full
						value={ v.reminders || 'default' }
						onChange={ ( val ) => set( 'reminders', val ) }
						opts={ [
							[ 'default', __( 'The calendar’s own setting', 'bookalia' ) ],
							[ 'none', __( 'No reminder', 'bookalia' ) ],
							[ 'custom', __( 'Remind me before', 'bookalia' ) ],
						] }
					/>
					{ 'custom' === v.reminders && (
						<div style={ { marginTop: 8 } }>
							<Minutes id={ id( 'reminder' ) } value={ v.reminder_min ?? 30 } max={ 40320 } label={ __( 'Minutes before', 'bookalia' ) } onChange={ ( n ) => set( 'reminder_min', n ) } />
						</div>
					) }
				</Row>
			</div>

			<h4 className="ihead">{ __( 'Busy times', 'bookalia' ) }</h4>
			<div className="ilist">
				<Row label={ __( 'Calendars that block time', 'bookalia' ) } help={ __( 'Busy events in these calendars block free times. None picked means only the calendar above.', 'bookalia' ) }>
					{ ! calendars && <div className="ihelp">{ __( 'Loading...', 'bookalia' ) }</div> }
					{ calendars && ! calendars.length && <div className="ihelp">{ __( 'No calendars found.', 'bookalia' ) }</div> }
					{ calendars && calendars.length > 0 && (
						<div style={ { display: 'flex', flexDirection: 'column', gap: 4 } }>
							{ calendars.map( ( c ) => (
								<label key={ c.id } style={ { display: 'flex', alignItems: 'center', gap: 10, minHeight: 40, cursor: 'pointer', overflowWrap: 'anywhere' } }>
									<input type="checkbox" checked={ busy.indexOf( c.id ) >= 0 } onChange={ () => toggleBusy( c.id ) } style={ { width: 20, height: 20, flex: '0 0 auto' } } />
									{ c.color && <span aria-hidden="true" style={ { width: 10, height: 10, borderRadius: 5, background: c.color, flex: '0 0 auto' } } /> }
									<span>{ c.name }</span>
								</label>
							) ) }
						</div>
					) }
					{ errors.busy_calendars && <div className="err">{ errors.busy_calendars }</div> }
				</Row>
				<Row label={ __( 'All day events', 'bookalia' ) } htmlFor={ id( 'allday' ) } help={ __( 'For days off or holidays you add to Google.', 'bookalia' ) }>
					<Select
						id={ id( 'allday' ) }
						full
						value={ v.all_day || 'mark' }
						onChange={ ( val ) => set( 'all_day', val ) }
						opts={ [
							[ 'mark', __( 'Block when marked Busy', 'bookalia' ) ],
							[ 'always', __( 'Always block the whole day', 'bookalia' ) ],
							[ 'never', __( 'Never block', 'bookalia' ) ],
						] }
					/>
				</Row>
				<Row label={ __( 'Skip events marked Free', 'bookalia' ) } help={ __( 'In Google, an event can show you as Free or Busy.', 'bookalia' ) }>
					<SwitchEnd on={ false !== v.ignore_free } label={ __( 'Skip events marked Free', 'bookalia' ) } onClick={ () => set( 'ignore_free', false === v.ignore_free ) } />
				</Row>
				<Row label={ __( 'Free time before Google events', 'bookalia' ) } htmlFor={ id( 'before' ) } help={ __( 'For travel or getting ready.', 'bookalia' ) }>
					<Minutes id={ id( 'before' ) } value={ v.buffer_before || 0 } max={ 240 } label={ __( 'Free time before Google events', 'bookalia' ) } onChange={ ( n ) => set( 'buffer_before', n ) } />
				</Row>
				<Row label={ __( 'Free time after Google events', 'bookalia' ) } htmlFor={ id( 'after' ) }>
					<Minutes id={ id( 'after' ) } value={ v.buffer_after || 0 } max={ 240 } label={ __( 'Free time after Google events', 'bookalia' ) } onChange={ ( n ) => set( 'buffer_after', n ) } />
				</Row>
			</div>

			<h4 className="ihead">{ __( 'Sync', 'bookalia' ) }</h4>
			<div className="ilist">
				<Row label={ __( 'Look back', 'bookalia' ) } htmlFor={ id( 'back' ) } help={ __( 'How many days in the past to read.', 'bookalia' ) }>
					<Days id={ id( 'back' ) } value={ v.days_back ?? 1 } max={ 30 } label={ __( 'Look back', 'bookalia' ) } onChange={ ( n ) => set( 'days_back', n ) } />
				</Row>
				<Row label={ __( 'Look ahead', 'bookalia' ) } htmlFor={ id( 'ahead' ) } help={ sprintf( /* translators: %s: business word, like appointments. */ __( '0 means as far ahead as people can make %s.', 'bookalia' ), bookings ) }>
					<Days id={ id( 'ahead' ) } value={ v.days_ahead || 0 } max={ 400 } label={ __( 'Look ahead', 'bookalia' ) } zeroText={ __( 'days (as far as people can book)', 'bookalia' ) } onChange={ ( n ) => set( 'days_ahead', n ) } />
				</Row>
				<Row
					label={ __( 'When an event is moved or deleted in Google', 'bookalia' ) }
					htmlFor={ id( 'changes' ) }
					help={ sprintf( /* translators: %s: business word, like appointment. */ __( 'What happens to the %s.', 'bookalia' ), term( 'booking' ) ) }
				>
					<Select
						id={ id( 'changes' ) }
						full
						value={ v.google_changes || 'ask' }
						onChange={ ( val ) => set( 'google_changes', val ) }
						opts={ [
							[ 'ask', __( 'Ask me first', 'bookalia' ) ],
							[ 'update', sprintf( /* translators: %s: business word, like appointment. */ __( 'Change the %s to match', 'bookalia' ), term( 'booking' ) ) ],
							[ 'ignore', sprintf( /* translators: %s: business word, like Appointments. */ __( 'Do nothing. %s stay as they are.', 'bookalia' ), Bookings ) ],
						] }
					/>
				</Row>
			</div>
		</Fragment>
	);
}

/**
 * The advanced fields to send when saving.
 *
 * @param {Object} v Form values.
 * @return {Object} Payload.
 */
export function advancedPayload( v ) {
	const keys = [ 'busy_calendars', 'title', 'description', 'where', 'color', 'send_confirmed', 'send_pending', 'cancelled', 'invite', 'reminders', 'reminder_min', 'all_day', 'ignore_free', 'buffer_before', 'buffer_after', 'days_back', 'days_ahead', 'google_changes' ];
	const out = {};
	keys.forEach( ( k ) => {
		if ( v && undefined !== v[ k ] ) {
			out[ k ] = v[ k ];
		}
	} );
	return out;
}

/**
 * Changes made in Google that wait for an answer.
 *
 * @param {Object}   props
 * @param {Array}    props.items  Changes.
 * @param {Function} props.answer Called with ( bookingId, apply ).
 * @param {boolean}  props.busy   Disable the buttons.
 */
export function GoogleChanges( { items, answer, busy } ) {
	if ( ! items || ! items.length ) {
		return null;
	}
	const when = ( iso, tz ) => {
		try {
			return new Date( iso ).toLocaleString( loc(),  { dateStyle: 'medium', timeStyle: 'short', timeZone: tz || undefined } );
		} catch ( e ) {
			return new Date( iso ).toLocaleString( loc() );
		}
	};
	return (
		<div className="ilist" role="region" aria-label={ __( 'Changed in Google', 'bookalia' ) } style={ { padding: 12, display: 'flex', flexDirection: 'column', gap: 10 } }>
			<b>{ __( 'Changed in Google', 'bookalia' ) }</b>
			{ items.map( ( c ) => (
				<div key={ c.booking_id } style={ { display: 'flex', gap: 10, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap' } }>
					<div style={ { minWidth: 0, flex: '1 1 220px' } }>
						<div style={ { fontWeight: 600, overflowWrap: 'anywhere' } }>
							{ c.service }
							{ c.customer ? ', ' + c.customer : '' }
						</div>
						<div className="ihelp">
							{ 'deleted' === c.kind
								? sprintf( /* translators: %s: date and time. */ __( 'Deleted in Google. Was %s.', 'bookalia' ), when( c.was, c.timezone ) )
								: sprintf( /* translators: 1: old date and time, 2: new date and time. */ __( 'Moved in Google from %1$s to %2$s.', 'bookalia' ), when( c.was, c.timezone ), when( c.start, c.timezone ) ) }
						</div>
					</div>
					<div style={ { display: 'flex', gap: 6, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk sm" style={ { minHeight: 40 } } disabled={ busy } onClick={ () => answer( c.booking_id, true ) }>
							{ 'deleted' === c.kind ? sprintf( /* translators: %s: business word, like appointment. */ __( 'Cancel the %s', 'bookalia' ), term( 'booking' ) ) : sprintf( /* translators: %s: business word, like appointment. */ __( 'Move the %s', 'bookalia' ), term( 'booking' ) ) }
						</button>
						<button type="button" className="btn gh sm" style={ { minHeight: 40 } } disabled={ busy } onClick={ () => answer( c.booking_id, false ) }>
							{ __( 'Undo in Google', 'bookalia' ) }
						</button>
					</div>
				</div>
			) ) }
		</div>
	);
}
