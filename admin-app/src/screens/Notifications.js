/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Notifications (design is.notifications): pick a message, who gets it (customer, staff,
 * admin), turn it on or off, edit the subject, copy to and message with placeholders,
 * attach a calendar file or the invoice PDF, preview it, send yourself a test, and add
 * your own scheduled messages, sent by email. Add-ons can add other channels.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../api';
import { can, seesAll } from '../access';
import { useLoad, Switch, Loading, LoadError, Select } from './parts';
import EmailEditor from './EmailEditor';
import { Icon } from '../icons';
import { term } from '../term';
import EmptyState from './EmptyState';
import AppPushSwitch from './AppPushSwitch';

const WHO = () => ( {
	customer: sprintf( /* translators: %s: business word, like service or client. */ __( 'To %s', 'bookalia' ), term( 'customer' ) ),
	staff: sprintf( /* translators: %s: business word, like service or client. */ __( 'To %s', 'bookalia' ), term( 'staff', 'plural' ) ),
	admin: __( 'To admin', 'bookalia' ),
} );

// Codes and links that open an account go to the customer alone, never a copy.
const PRIVATE = [ 'account_ready', 'email_check' ];

// "Sent 1 day before the booking", "Sent 2 hours after the visit ends" and so on.
const whenText = ( item ) => {
	// Add-on events say when they go out.
	if ( item.note ) {
		return item.note;
	}
	if ( 'daily' === item.at ) {
		return sprintf(
			/* translators: %s: time, like 07:00. */
			__( 'Sent every day at %s in your time zone, when you have an email address in My hours', 'bookalia' ),
			item.sendTime || '07:00'
		);
	}
	if ( 'birthday' === item.at ) {
		return sprintf( /* translators: %s: business word, like service or client. */ __( 'Sent in the morning on their birthday, to %s who said yes to offers', 'bookalia' ), term( 'customer', 'plural' ) );
	}
	if ( 'account_ready' === item.at ) {
		return sprintf(
			/* translators: %s: customer word, like "customer". */
			__( 'Sent once when a website account is made for a new %s', 'bookalia' ),
			term( 'customer' )
		);
	}
	if ( 'account' === item.at ) {
		return sprintf( /* translators: %s: business word, like service or client. */ __( 'Sent when you add %s and leave Send a welcome email on', 'bookalia' ), term( 'customer', 'plural' ) );
	}
	if ( 'start' !== item.at && 'end' !== item.at ) {
		return __( 'Sent straight away', 'bookalia' );
	}
	const m = Math.abs( item.offset );
	let span;
	if ( m && m % 1440 === 0 ) {
		/* translators: %d: days. */
		span = sprintf( _n( '%d day', '%d days', m / 1440, 'bookalia' ), m / 1440 );
	} else if ( m && m % 60 === 0 ) {
		/* translators: %d: hours. */
		span = sprintf( _n( '%d hour', '%d hours', m / 60, 'bookalia' ), m / 60 );
	} else {
		/* translators: %d: minutes. */
		span = sprintf( _n( '%d minute', '%d minutes', m, 'bookalia' ), m );
	}
	if ( 'start' === item.at ) {
		/* translators: %s: time, like "2 hours". */
		return item.offset < 0 ? sprintf( /* translators: 1: how long, 2: business word for booking. */ __( 'Sent %1$s before the %2$s', 'bookalia' ), span, term( 'booking' ) ) : sprintf( /* translators: 1: how long, 2: business word for booking. */ __( 'Sent %1$s after the %2$s starts', 'bookalia' ), span, term( 'booking' ) );
	}
	if ( 'rebook' === item.key ) {
		/* translators: %s: time, like "28 days". */
		return sprintf( __( 'Sent %s after the visit, only when nothing else is booked', 'bookalia' ), span );
	}
	/* translators: %s: time, like "2 hours". */
	return sprintf( __( 'Sent %s after the visit ends', 'bookalia' ), span );
};

// Amount and unit from minutes, for the timing form.
const splitOffset = ( offset ) => {
	const m = Math.abs( offset );
	if ( m && m % 1440 === 0 ) {
		return { amount: m / 1440, unit: 'days' };
	}
	if ( m && m % 60 === 0 ) {
		return { amount: m / 60, unit: 'hours' };
	}
	return { amount: m, unit: 'minutes' };
};

export default function Notifications( { flash, go } ) {
	const list = useLoad( 'notifications' );
	const [ sel, setSel ] = useState( 'approved' );
	const [ who, setWho ] = useState( 'customer' );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ preview, setPreview ] = useState( null );
	const [ timing, setTiming ] = useState( null );
	const [ confirmDel, setConfirmDel ] = useState( false );
	const [ testing, setTesting ] = useState( false );
	const [ daily, setDaily ] = useState( null );
	const editor = useRef( null );

	const items = list.data ? list.data.items : [];
	const item = items.find( ( x ) => x.key === sel ) || items[ 0 ];
	const whoList = item ? item.who : [];
	const curWho = whoList.indexOf( who ) >= 0 ? who : whoList[ 0 ];
	useEffect( () => {
		if ( item && curWho ) {
			setForm( Object.assign( {}, item.templates[ curWho ] ) );
			setErrors( {} );
			setConfirmDel( false );
			setTiming( 'custom' === item.group ? Object.assign( { name: item.name, at: item.at, when: item.offset < 0 ? 'before' : 'after' }, splitOffset( item.offset ) ) : null );
			setDaily( 'daily' === item.at && list.data.daily ? Object.assign( {}, list.data.daily ) : null );
		}
	}, [ list.data, sel, curWho ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! list.data || ! form || ! item ) {
		return list.error ? <LoadError message={ list.error } retry={ list.reload } /> : <Loading />;
	}

	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const fail = ( e ) => {
		setErrors( e.fields || {} );
		flash( e.message );
	};
	const save = async () => {
		setBusy( true );
		try {
			if ( timing ) {
				await api( 'notifications/custom/' + item.key, { method: 'PUT', data: timing } );
			}
			if ( daily ) {
				await api( 'notifications/daily-settings', { method: 'PUT', data: daily } );
			}
			await api( 'notifications/' + item.key + '/' + curWho, { method: 'PUT', data: form } );
			flash( sprintf( /* translators: %s: message name. */ __( '%s saved', 'bookalia' ), timing ? timing.name : item.name ) );
			setErrors( {} );
			list.reload();
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};
	const showPreview = () => {
		setBusy( true );
		api( 'notifications/preview', { method: 'POST', data: { subject: form.subject, body: form.body } } )
			.then( setPreview )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};
	const reset = () => {
		setBusy( true );
		api( 'notifications/' + item.key + '/' + curWho, { method: 'DELETE' } )
			.then( ( t ) => {
				setForm( Object.assign( {}, t ) );
				flash( __( 'The message is back to the default', 'bookalia' ) );
				list.reload();
			} )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};
	const addNew = () => {
		const n = items.filter( ( x ) => 'custom' === x.group ).length + 1;
		/* translators: %d: number. */
		const name = sprintf( __( 'My message %d', 'bookalia' ), n );
		setBusy( true );
		api( 'notifications/custom', { method: 'POST', data: { name, at: 'start', when: 'before', amount: 3, unit: 'days' } } )
			.then( ( c ) => {
				flash( sprintf( /* translators: %s: message name. */ __( '%s added. Pick when it sends and write it.', 'bookalia' ), name ) );
				setSel( c.key );
				setWho( 'customer' );
				list.reload();
			} )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};
	const remove = () => {
		setBusy( true );
		api( 'notifications/custom/' + item.key, { method: 'DELETE' } )
			.then( () => {
				flash( sprintf( /* translators: %s: message name. */ __( '%s deleted', 'bookalia' ), item.name ) );
				setSel( 'approved' );
				list.reload();
			} )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};
	const setT = ( patch ) => setTiming( Object.assign( {}, timing, patch ) );
	const setD = ( patch ) => setDaily( Object.assign( {}, daily, patch ) );

	const groups = [
		[ 'default', __( 'Default notifications', 'bookalia' ) ],
		[ 'scheduled', __( 'Scheduled', 'bookalia' ) ],
		[ 'custom', __( 'Your own messages', 'bookalia' ) ],
	];
	const toggles = applyFilters(
		'bookalia.admin.notificationToggles',
		[
			[ 'ics', __( 'Attach a calendar file', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'They can add the %s to their phone calendar', 'bookalia' ), term( 'booking' ) ) ],
			[ 'pdf', __( 'Attach the invoice as a PDF', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'The invoice for this %s, made on your site', 'bookalia' ), term( 'booking' ) ) ],
		],
		item,
		curWho
	).filter( ( t ) => ! [ 'daily', 'birthday', 'account', 'account_ready' ].includes( item.at ) || ( 'ics' !== t[ 0 ] && 'pdf' !== t[ 0 ] ) );

	return (
		<div className="setgrid">
			<nav className="setnav glass" aria-label={ __( 'Notifications', 'bookalia' ) }>
				{ groups.map( ( g ) => {
					const rows = items.filter( ( x ) => x.group === g[ 0 ] );
					if ( ! rows.length && 'custom' !== g[ 0 ] ) {
						return null;
					}
					return (
						<Fragment key={ g[ 0 ] }>
							<div className="ihead" style={ { margin: '8px 10px 4px' } }>
								{ g[ 1 ] }
							</div>
							{ rows.map( ( x ) => {
								const anyOn = Object.values( x.templates ).some( ( t ) => t.on );
								return (
									<button key={ x.key } type="button" className={ 'grp' + ( x.key === item.key ? ' on' : '' ) } aria-current={ x.key === item.key ? 'true' : undefined } onClick={ () => setSel( x.key ) }>
										<span className={ anyOn ? 'd-on' : 'd-off' }></span>
										<span className="g">
											<b style={ { fontSize: 13.5 } }>{ x.name }</b>
										</span>
									</button>
								);
							} ) }
						</Fragment>
					);
				} ) }
				<button type="button" className="btn sm" style={ { margin: 8 } } onClick={ addNew } disabled={ busy }>
					{ __( '+ Add a notification', 'bookalia' ) }
				</button>
				<button type="button" className="btn sm gh" style={ { margin: '0 8px 8px' } } onClick={ () => go( 'settings?s=emails' ) }>
					{ __( 'Email design and sending', 'bookalia' ) }
				</button>
				<AppPushSwitch flash={ flash } />
			</nav>
			<section className="card glass" style={ { display: 'flex', flexDirection: 'column', gap: 14, minWidth: 0 } }>
				<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' } }>
					<div style={ { minWidth: 0 } }>
						<h2 className="h2" style={ { fontSize: 22 } }>
							{ timing ? timing.name : item.name }
						</h2>
						<div className="muted" style={ { fontSize: 13 } }>
							{ whenText( timing ? Object.assign( {}, item, { at: timing.at, offset: ( 'before' === timing.when ? -1 : 1 ) * timing.amount * { minutes: 1, hours: 60, days: 1440 }[ timing.unit ] } ) : Object.assign( {}, item, { sendTime: daily ? daily.time : '' } ) ) }
						</div>
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn" onClick={ showPreview } disabled={ busy }>
							{ __( 'Preview', 'bookalia' ) }
						</button>
						<button type="button" className="btn" onClick={ () => setTesting( true ) } disabled={ busy } aria-haspopup="dialog">
							{ __( 'Send me a test', 'bookalia' ) }
						</button>
						<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
							{ __( 'Save', 'bookalia' ) }
						</button>
					</div>
				</div>

				{ timing && (
					<div className="inset" style={ { padding: 14, display: 'flex', flexDirection: 'column', gap: 12 } }>
						<div className="field">
							<label htmlFor="nt-name">{ __( 'Name', 'bookalia' ) }</label>
							<input id="nt-name" className="tin" type="text" value={ timing.name } onChange={ ( e ) => setT( { name: e.target.value } ) } autoComplete="off" />
							{ errors.name && <span className="err">{ errors.name }</span> }
						</div>
						<div style={ { display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' } }>
							<div className="field" style={ { width: 110 } }>
								<label htmlFor="nt-amt">{ __( 'When', 'bookalia' ) }</label>
								<input id="nt-amt" className="tin" type="number" min="0" value={ timing.amount } onChange={ ( e ) => setT( { amount: e.target.value } ) } />
							</div>
							<div className="field" style={ { flex: '1 1 120px' } }>
								<label htmlFor="nt-unit" className="vh">
									{ __( 'Unit', 'bookalia' ) }
								</label>
								<Select
									id="nt-unit"
									full
									value={ timing.unit }
									onChange={ ( v ) => setT( { unit: v } ) }
									opts={ [
										[ 'minutes', __( 'Minutes', 'bookalia' ) ],
										[ 'hours', __( 'hours', 'bookalia' ) ],
										[ 'days', __( 'days', 'bookalia' ) ],
									] }
								/>
							</div>
							<div className="field" style={ { flex: '2 1 220px' } }>
								<label htmlFor="nt-rel" className="vh">
									{ __( 'Before or after', 'bookalia' ) }
								</label>
								<Select
									id="nt-rel"
									full
									value={ timing.when + '|' + timing.at }
									onChange={ ( v ) => setT( { when: v.split( '|' )[ 0 ], at: v.split( '|' )[ 1 ] } ) }
									opts={ [
										[ 'before|start', sprintf( /* translators: %s: business word, like service or client. */ __( 'before the %s starts', 'bookalia' ), term( 'booking' ) ) ],
										[ 'after|start', sprintf( /* translators: %s: business word, like service or client. */ __( 'after the %s starts', 'bookalia' ), term( 'booking' ) ) ],
										[ 'after|end', __( 'after the visit ends', 'bookalia' ) ],
									] }
								/>
							</div>
						</div>
						<div>
							{ confirmDel ? (
								<span style={ { display: 'inline-flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' } }>
									<span className="muted">{ __( 'Delete this message?', 'bookalia' ) }</span>
									<button type="button" className="btn sm rd" onClick={ remove } disabled={ busy }>
										{ __( 'Delete', 'bookalia' ) }
									</button>
									<button type="button" className="btn sm" onClick={ () => setConfirmDel( false ) }>
										{ __( 'Keep it', 'bookalia' ) }
									</button>
								</span>
							) : (
								<button type="button" className="btn sm gh rd" onClick={ () => setConfirmDel( true ) }>
									{ __( 'Delete this message', 'bookalia' ) }
								</button>
							) }
						</div>
					</div>
				) }

				{ daily && (
					<div className="inset" style={ { padding: 14, display: 'flex', flexDirection: 'column', gap: 12 } }>
						<div style={ { display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' } }>
							<div className="field" style={ { flex: '1 1 140px' } }>
								<label htmlFor="nt-dtime">{ __( 'Send time', 'bookalia' ) }</label>
								<input id="nt-dtime" className="tin" type="time" step="900" value={ daily.time } onChange={ ( e ) => setD( { time: e.target.value } ) } />
								{ errors.time && <span className="err">{ errors.time }</span> }
							</div>
							<div className="field" style={ { flex: '2 1 220px' } }>
								<label htmlFor="nt-ddays">{ __( 'Which days', 'bookalia' ) }</label>
								<Select
									id="nt-ddays"
									full
									value={ daily.days }
									onChange={ ( v ) => setD( { days: v } ) }
									opts={ [
										[ 'all', __( 'Every working day', 'bookalia' ) ],
										[ 'booked', sprintf( /* translators: %s: business word for bookings. */ __( 'Only days with %s', 'bookalia' ), term( 'booking', 'plural' ) ) ],
									] }
								/>
							</div>
						</div>
						<div className="ilist">
							<div className="irow">
								<div className="g">
									<div className="il">{ sprintf( /* translators: %s: business word for bookings. */ __( 'Show cancelled %s', 'bookalia' ), term( 'booking', 'plural' ) ) }</div>
									<div className="ihelp">{ __( 'They are listed but not counted.', 'bookalia' ) }</div>
								</div>
								<Switch on={ !! daily.cancelled } onClick={ () => setD( { cancelled: ! daily.cancelled } ) } label={ sprintf( /* translators: %s: business word for bookings. */ __( 'Show cancelled %s', 'bookalia' ), term( 'booking', 'plural' ) ) } />
							</div>
						</div>
						<span className="ihelp">{ __( 'The email lists the day in time order with open times. Nothing is sent on a day off.', 'bookalia' ) }</span>
					</div>
				) }

				{ whoList.length > 1 && (
					<div className="seg" role="group" aria-label={ __( 'Who gets it', 'bookalia' ) } style={ { alignSelf: 'flex-start' } }>
						{ whoList.map( ( w ) => (
							<button key={ w } type="button" className={ 'sb' + ( curWho === w ? ' on' : '' ) } aria-pressed={ curWho === w } onClick={ () => setWho( w ) }>
								{ WHO()[ w ] }
							</button>
						) ) }
					</div>
				) }
				<div className="ilist">
					<div className="irow">
						<div className="g">
							<div className="il" style={ { fontWeight: 600 } }>
								{ __( 'Send this message', 'bookalia' ) }
							</div>
							<div className="ihelp">{ form.on ? __( 'On. It goes out by itself.', 'bookalia' ) : __( 'Off. Nothing is sent.', 'bookalia' ) }</div>
						</div>
						<Switch on={ !! form.on } onClick={ () => set( { on: ! form.on } ) } label={ __( 'Send this message', 'bookalia' ) } />
					</div>
				</div>
				<div style={ { display: 'flex', flexWrap: 'wrap', gap: 14, alignItems: 'flex-start' } }>
					<div className="ncol" style={ { display: 'flex', flexDirection: 'column', gap: 12, minWidth: 0, flex: '2 1 360px' } }>
						{ ! PRIVATE.includes( item.key ) && (
							<div className="field">
								<label htmlFor="nt-cc">{ __( 'Copy to (CC), separate with commas', 'bookalia' ) }</label>
								<input id="nt-cc" className="tin" type="text" placeholder="manager@example.com" value={ form.cc } onChange={ ( e ) => set( { cc: e.target.value } ) } autoComplete="off" />
								{ errors.cc && <span className="err">{ errors.cc }</span> }
							</div>
						) }
						<div className="field">
							<label htmlFor="nt-subj">{ __( 'Subject', 'bookalia' ) }</label>
							<input id="nt-subj" className="tin" type="text" value={ form.subject } onChange={ ( e ) => set( { subject: e.target.value } ) } autoComplete="off" />
							{ errors.subject && <span className="err">{ errors.subject }</span> }
						</div>
						<div className="field">
							<span className="lbl" style={ { fontWeight: 600, fontSize: 13 } }>
								{ __( 'Message', 'bookalia' ) }
							</span>
							<EmailEditor key={ item.key + '|' + curWho } ref={ editor } value={ form.body } onChange={ ( v ) => set( { body: v } ) } label={ __( 'Message', 'bookalia' ) } />
							<span className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Use Visual to format text, or Code to write your own HTML with tables, images and inline styles. Words in {curly brackets} are filled in for each %s.', 'bookalia' ), term( 'booking' ) ) }</span>
							{ errors.body && <span className="err">{ errors.body }</span> }
						</div>
						<div className="ilist">
							{ toggles.map( ( t ) => (
								<div className="irow" key={ t[ 0 ] }>
									<div className="g">
										<div className="il">{ t[ 1 ] }</div>
										<div className="ihelp">{ t[ 2 ] }</div>
									</div>
									<Switch on={ !! form[ t[ 0 ] ] } onClick={ () => set( { [ t[ 0 ] ]: ! form[ t[ 0 ] ] } ) } label={ t[ 1 ] } />
								</div>
							) ) }
						</div>
						<div>
							<button type="button" className="btn sm gh" onClick={ reset } disabled={ busy }>
								{ __( 'Use the default message', 'bookalia' ) }
							</button>
						</div>
					</div>
					<div className="inset" style={ { padding: 12, display: 'flex', flexDirection: 'column', gap: 8, maxHeight: 620, overflowY: 'auto', flex: '1 1 240px', minWidth: 0 } }>
						<b style={ { fontSize: 14 } }>{ __( 'Insert details', 'bookalia' ) }</b>
						<span className="muted" style={ { fontSize: 12 } }>
							{ __( 'Tap one to add it to the message', 'bookalia' ) }
						</span>
						{ list.data.placeholders.map( ( g ) => (
							<Fragment key={ g.name }>
								<div className="ihead" style={ { margin: '6px 0 0' } }>
									{ g.name }
								</div>
								<div className="pick">
									{ g.items.map( ( k ) => (
										<button key={ k } type="button" className="ch" onClick={ () => editor.current && editor.current.insert( '{' + k + '}' ) }>
											{ '{' + k + '}' }
										</button>
									) ) }
								</div>
							</Fragment>
						) ) }
					</div>
				</div>
				{ applyFilters( 'bookalia.admin.notificationChannelsNote', null, item, curWho, flash ) }
				{ can( 'bookings', 'view' ) && seesAll() && <SentLog names={ Object.fromEntries( items.map( ( x ) => [ x.key, x.name ] ) ) } /> }
			</section>
			{ testing && <TestSend whoList={ whoList } curWho={ curWho } eventKey={ item.key } form={ form } flash={ flash } close={ () => setTesting( false ) } /> }
			{ preview && (
				<div className="bk-prev" role="dialog" aria-modal="true" aria-label={ __( 'Preview', 'bookalia' ) } onClick={ ( e ) => e.target === e.currentTarget && setPreview( null ) }>
					<div className="bk-prevcard glass">
						<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10 } }>
							<b style={ { minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }>{ preview.subject }</b>
							<button type="button" className="btn sm" onClick={ () => setPreview( null ) }>
								{ __( 'Close', 'bookalia' ) }
							</button>
						</div>
						<iframe title={ __( 'Preview', 'bookalia' ) } srcDoc={ preview.html } sandbox="" style={ { width: '100%', flex: 1, border: 0, borderRadius: 14, background: '#fff' } }></iframe>
					</div>
				</div>
			) }
		</div>
	);
}

// "Send me a test": pick which version (to the customer, staff or admin) and the email
// address. The open tab sends what is on screen now, other tabs send their saved message.
function TestSend( { whoList, curWho, eventKey, form, flash, close } ) {
	const [ aud, setAud ] = useState( curWho );
	const [ email, setEmail ] = useState( ( window.bookaliaAdmin || {} ).email || '' );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ done, setDone ] = useState( '' );
	useEffect( () => {
		const onKey = ( e ) => 'Escape' === e.key && close();
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ close ] );
	const send = ( e ) => {
		e.preventDefault();
		const to = email.trim();
		if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( to ) ) {
			setErr( __( 'Write a valid email address', 'bookalia' ) );
			return;
		}
		setErr( '' );
		setDone( '' );
		setBusy( true );
		const data = { event: eventKey, audience: aud, email: to };
		if ( aud === curWho ) {
			data.subject = form.subject;
			data.body = form.body;
		}
		api( 'notifications/test', { method: 'POST', data } )
			.then( ( r ) => {
				const msg = sprintf( /* translators: %s: email address. */ __( 'Test email sent to %s with sample details', 'bookalia' ), r.to );
				setDone( msg );
				flash( msg );
			} )
			.catch( ( x ) => setErr( ( x.fields && ( x.fields.email || x.fields.audience ) ) || x.message ) )
			.finally( () => setBusy( false ) );
	};
	const names = WHO();
	return (
		<Fragment>
			<button type="button" className="scrim" onClick={ close } aria-label={ __( 'Close', 'bookalia' ) }></button>
			<form className="sheet modal sm" role="dialog" aria-modal="true" aria-labelledby="nt-test-h" onSubmit={ send }>
				<div className="dhead">
					<div style={ { minWidth: 0 } }>
						<h2 id="nt-test-h" className="h2" style={ { fontSize: 22 } }>
							{ __( 'Send me a test', 'bookalia' ) }
						</h2>
						<div className="muted" style={ { fontSize: 13 } }>
							{ __( 'We fill in sample details so you can see how it looks.', 'bookalia' ) }
						</div>
					</div>
					<button type="button" className="hb" onClick={ close } aria-label={ __( 'Close', 'bookalia' ) }>
						<Icon d="close" size={ 18 } width={ 2.2 } />
					</button>
				</div>
				{ whoList.length > 1 && (
					<div className="field">
						<span className="lbl" style={ { fontWeight: 600, fontSize: 13 } } id="nt-test-who">
							{ __( 'Which message', 'bookalia' ) }
						</span>
						<div className="seg" role="group" aria-labelledby="nt-test-who" style={ { alignSelf: 'flex-start', flexWrap: 'wrap', maxWidth: '100%' } }>
							{ whoList.map( ( w ) => (
								<button key={ w } type="button" className={ 'sb' + ( aud === w ? ' on' : '' ) } aria-pressed={ aud === w } onClick={ () => setAud( w ) }>
									{ names[ w ] }
								</button>
							) ) }
						</div>
						{ aud !== curWho && <span className="ihelp">{ __( 'This sends the saved version of that message.', 'bookalia' ) }</span> }
					</div>
				) }
				<div className="field">
					<label htmlFor="nt-test-to">{ __( 'Send it to', 'bookalia' ) }</label>
					<input
						id="nt-test-to"
						className="tin"
						type="email"
						inputMode="email"
						value={ email }
						onChange={ ( e ) => setEmail( e.target.value ) }
						placeholder="you@example.com"
						autoComplete="email"
						aria-invalid={ err ? 'true' : undefined }
						// eslint-disable-next-line jsx-a11y/no-autofocus
						autoFocus
					/>
					{ err && <span className="err">{ err }</span> }
					{ done && ! err && (
						<span className="ihelp" role="status">
							{ done }
						</span>
					) }
				</div>
				<div style={ { display: 'flex', gap: 8, justifyContent: 'flex-end', flexWrap: 'wrap' } }>
					<button type="button" className="btn" onClick={ close }>
						{ __( 'Close', 'bookalia' ) }
					</button>
					<button type="submit" className="btn dk" disabled={ busy }>
						{ busy ? __( 'Sending…', 'bookalia' ) : __( 'Send', 'bookalia' ) }
					</button>
				</div>
			</form>
		</Fragment>
	);
}

// The last messages sent, with the result. Failed emails try again by themselves.
function SentLog( { names } ) {
	const [ open, setOpen ] = useState( false );
	const [ rows, setRows ] = useState( null );
	const [ err, setErr ] = useState( '' );
	const show = () => {
		setOpen( ! open );
		if ( ! rows ) {
			api( 'notifications/log' )
				.then( ( r ) => setRows( r.items ) )
				.catch( ( e ) => setErr( e.message ) );
		}
	};
	const who = { customer: term( 'customer', 'singular', true ), staff: term( 'staff', 'singular', true ), admin: __( 'Admin', 'bookalia' ) };
	return (
		<div className="ilist">
			<button type="button" className="irow" onClick={ show } aria-expanded={ open } style={ { width: '100%', border: 0, background: 'transparent', font: 'inherit', color: 'inherit', textAlign: 'start', cursor: 'pointer' } }>
				<div className="g">
					<div className="il">{ __( 'Sent messages', 'bookalia' ) }</div>
					<div className="ihelp">{ __( 'The last 50, with the result. A failed email tries again 2 more times.', 'bookalia' ) }</div>
				</div>
				<Icon d={ open ? 'M6 15l6-6 6 6' : 'down' } size={ 15 } width={ 2.4 } />
			</button>
			{ open && err && <p className="err">{ err }</p> }
			{ open && ! err && ! rows && <Loading /> }
			{ open && rows && ! rows.length && <EmptyState compact pose="sleep" className="notif-empty" title={ __( 'Nothing sent yet.', 'bookalia' ) } text={ __( 'Lia lists every email here once one goes out.', 'bookalia' ) } /> }
			{ open &&
				rows &&
				rows.map( ( r, i ) => (
					<div className="irow" key={ i }>
						<div className="g">
							<div className="il">{ names[ r.event ] || r.event }</div>
							<div className="ihelp">{ ( who[ r.who ] || r.who ) + ' · ' + r.recipient + ' · ' + r.updated_at.slice( 0, 16 ) }</div>
						</div>
						<span className={ 'pill ' + ( 'sent' === r.status ? 'p-conf' : 'p-canc' ) }>{ 'sent' === r.status ? __( 'Sent', 'bookalia' ) : sprintf( /* translators: %d: tries. */ __( 'Failed (%d tries)', 'bookalia' ), r.tries ) }</span>
					</div>
				) ) }
		</div>
	);
}
