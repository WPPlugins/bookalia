/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Apps, Notifications: push alerts on this phone or computer, also when Bookalia is
 * closed or the phone is locked. Per device: on or off and which events. Per person: quiet hours.
 * Plus a test button and the list of this person's devices.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import { term } from '../term';
import { pushSupported, needsHomeScreen, permission, currentSubscription, endpointHash, turnOn, turnOff } from '../app/push';

const GREEN = '#16A34A';
const AMBER = '#D97706';

function Row( { label, help, children, id } ) {
	return (
		<div className="irow">
			<div className="g" style={ { flex: '1 1 220px' } }>
				<div className="il" style={ { fontWeight: 600 } } id={ id }>
					{ label }
				</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 200px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function Note( { color, children } ) {
	return (
		<div className="ilist" role="note" style={ { padding: 14, borderInlineStart: '4px solid ' + color, fontSize: 14 } }>
			{ children }
		</div>
	);
}

const day = ( sql ) => {
	if ( ! sql ) {
		return '';
	}
	const d = new Date( sql.replace( ' ', 'T' ) + 'Z' );
	try {
		return d.toLocaleDateString( ( ( window.bookaliaAdmin && window.bookaliaAdmin.lang ) || document.documentElement.lang ) || undefined, { day: 'numeric', month: 'short', year: 'numeric' } );
	} catch ( e ) {
		return sql.slice( 0, 10 );
	}
};

export default function PushSettings( { flash } ) {
	const state = useLoad( 'push' );
	const [ hash, setHash ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ quiet, setQuiet ] = useState( null );
	const supported = pushSupported();
	const homeFirst = needsHomeScreen();

	// Find this device in the list by its push address.
	useEffect( () => {
		currentSubscription()
			.then( endpointHash )
			.then( ( h ) => setHash( h || '' ) )
			.catch( () => setHash( '' ) );
	}, [] );
	useEffect( () => {
		if ( state.data && ! quiet ) {
			setQuiet( state.data.quiet );
		}
	}, [ state.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! state.data || null === hash ) {
		return state.error ? <LoadError message={ state.error } retry={ state.reload } /> : <Loading />;
	}

	const data = state.data;
	const here = data.devices.find( ( d ) => d.hash && d.hash === hash ) || null;
	const blocked = supported && 'denied' === permission();
	const setData = ( next ) => state.setData( Object.assign( {}, data, next ) );

	const toggle = () => {
		setBusy( 'toggle' );
		const job = here
			? turnOff().then( () => {
					setHash( '' );
					setData( { devices: data.devices.filter( ( d ) => d.id !== here.id ) } );
					flash( __( 'Notifications are off on this device', 'bookalia' ) );
			  } )
			: turnOn( data.key ).then( ( device ) => {
					setHash( device.hash );
					setData( { devices: [ device ].concat( data.devices.filter( ( d ) => d.id !== device.id ) ) } );
					flash( __( 'Notifications are on for this device', 'bookalia' ) );
			  } );
		job.catch( ( e ) => {
			if ( 'blocked' === e.code ) {
				flash( __( 'Notifications are blocked. Allow them for this site in your browser settings.', 'bookalia' ) );
			} else if ( 'no-worker' === e.code ) {
				flash( __( 'The app did not start yet. Reload the page and try again.', 'bookalia' ) );
			} else {
				flash( e.message );
			}
		} ).finally( () => setBusy( '' ) );
	};

	const test = ( id ) => {
		setBusy( 'test' + ( id || '' ) );
		api( 'push/test', { method: 'POST', data: id ? { id } : {} } )
			.then( () => flash( __( 'Test sent. It should show in a few seconds.', 'bookalia' ) ) )
			.catch( ( e ) => {
				flash( e.message );
				state.reload();
			} )
			.finally( () => setBusy( '' ) );
	};

	const setEvent = ( key ) => {
		const on = here.events.includes( key );
		const events = on ? here.events.filter( ( k ) => k !== key ) : here.events.concat( key );
		const device = Object.assign( {}, here, { events } );
		setData( { devices: data.devices.map( ( d ) => ( d.id === here.id ? device : d ) ) } );
		api( 'push/devices/' + here.id, { method: 'POST', data: { events } } ).catch( ( e ) => {
			flash( e.message );
			state.reload();
		} );
	};

	const remove = ( device ) => {
		setBusy( 'del' + device.id );
		// This device: turning it off also removes it on the site.
		const job = here && device.id === here.id ? turnOff() : api( 'push/devices/' + device.id, { method: 'DELETE' } );
		job
			.then( () => {
				if ( here && device.id === here.id ) {
					setHash( '' );
				}
				setData( { devices: data.devices.filter( ( d ) => d.id !== device.id ) } );
				flash( __( 'Device removed', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};

	const saveQuiet = ( next ) => {
		setQuiet( next );
		api( 'push/quiet', { method: 'POST', data: next } )
			.then( ( saved ) => {
				setQuiet( saved );
				setData( { quiet: saved } );
			} )
			.catch( ( e ) => flash( e.message ) );
	};

	const groups = [];
	data.events.forEach( ( e ) => {
		let g = groups.find( ( x ) => x.name === e.group );
		if ( ! g ) {
			g = { name: e.group, items: [] };
			groups.push( g );
		}
		g.items.push( e );
	} );
	const q = quiet || data.quiet;

	return (
		<Fragment>
			<p className="muted" style={ { margin: 0, fontSize: 13 } }>
				{ __( 'Get alerts on this phone or computer, also when Bookalia is closed or the phone is locked. Tap an alert to open it.', 'bookalia' ) }
			</p>
			{ homeFirst && (
				<Note color={ AMBER }>
					<b>{ __( 'Add to home screen first', 'bookalia' ) }</b>
					<div style={ { marginTop: 4 } }>{ __( 'On iPhone and iPad, notifications work only in the Bookalia app on your home screen (iOS 16.4 or later). Add it, open it from the home screen, then come back here.', 'bookalia' ) }</div>
					<div style={ { marginTop: 10 } }>
						<a className="btn sm" href="#/settings?s=phone">
							{ __( 'How to add it', 'bookalia' ) }
						</a>
					</div>
				</Note>
			) }
			{ ! supported && ! homeFirst && <Note color={ AMBER }>{ __( 'This browser cannot show notifications. Try Chrome, Edge, Firefox or Safari, on a site that uses https.', 'bookalia' ) }</Note> }
			{ blocked && <Note color={ AMBER }>{ __( 'Notifications are blocked for this site. Allow them in your browser settings, then try again.', 'bookalia' ) }</Note> }
			{ supported && ! data.key && <Note color={ AMBER }>{ __( 'This server cannot make notification keys. Ask your host to turn on OpenSSL for PHP.', 'bookalia' ) }</Note> }

			<h3 className="ihead">{ __( 'This device', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row id="push-here" label={ __( 'Turn on notifications on this device', 'bookalia' ) } help={ __( 'Your browser’s push service (from Google, Apple, Mozilla or Microsoft) delivers them. Nothing is sent before you turn this on.', 'bookalia' ) }>
					<SwitchEnd on={ !! here } onClick={ toggle } label={ __( 'Turn on notifications on this device', 'bookalia' ) } disabled={ ! supported || blocked || ! data.key || !! busy } />
				</Row>
				{ here && (
					<Row label={ __( 'Send a test', 'bookalia' ) } help={ __( 'Check that alerts show on this device.', 'bookalia' ) }>
						<div style={ { display: 'flex', justifyContent: 'flex-end' } }>
							<button type="button" className="btn" data-push-test onClick={ () => test( here.id ) } disabled={ !! busy }>
								{ 'test' + here.id === busy ? __( 'Sending...', 'bookalia' ) : __( 'Send test', 'bookalia' ) }
							</button>
						</div>
					</Row>
				) }
			</div>

			{ here && (
				<Fragment>
					<h3 className="ihead">{ __( 'What to get on this device', 'bookalia' ) }</h3>
					{ groups.map( ( g ) => (
						<div className="ilist" key={ g.name } role="group" aria-label={ g.name }>
							<div className="irow" style={ { paddingBottom: 0 } }>
								<b style={ { fontSize: 13 } }>{ g.name }</b>
							</div>
							{ g.items.map( ( e ) => (
								<div className="irow" key={ e.key }>
									<div className="g" style={ { flex: '1 1 180px' } }>
										<span className="il">{ e.label }</span>
									</div>
									<SwitchEnd on={ here.events.includes( e.key ) } onClick={ () => setEvent( e.key ) } label={ e.label } />
								</div>
							) ) }
						</div>
					) ) }
				</Fragment>
			) }

			<h3 className="ihead">{ __( 'Quiet hours', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row label={ __( 'No alerts at night', 'bookalia' ) } help={ __( 'On all your devices. Uses your business time zone.', 'bookalia' ) }>
					<SwitchEnd on={ !! q.on } onClick={ () => saveQuiet( Object.assign( {}, q, { on: ! q.on } ) ) } label={ __( 'No alerts at night', 'bookalia' ) } />
				</Row>
				{ q.on && (
					<Row label={ __( 'From and to', 'bookalia' ) }>
						<div style={ { display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' } }>
							<input className="tin" type="time" aria-label={ __( 'Quiet from', 'bookalia' ) } value={ q.from } onChange={ ( e ) => setQuiet( Object.assign( {}, q, { from: e.target.value } ) ) } onBlur={ () => saveQuiet( q ) } style={ { flex: '1 1 110px', minHeight: 40 } } />
							<span className="muted">{ __( 'to', 'bookalia' ) }</span>
							<input className="tin" type="time" aria-label={ __( 'Quiet until', 'bookalia' ) } value={ q.to } onChange={ ( e ) => setQuiet( Object.assign( {}, q, { to: e.target.value } ) ) } onBlur={ () => saveQuiet( q ) } style={ { flex: '1 1 110px', minHeight: 40 } } />
						</div>
					</Row>
				) }
			</div>

			<h3 className="ihead">{ __( 'Your devices', 'bookalia' ) }</h3>
			<div className="ilist">
				{ ! data.devices.length && (
					<div className="irow">
						<span className="muted">{ __( 'No devices yet. Turn on notifications above on each phone or computer you use.', 'bookalia' ) }</span>
					</div>
				) }
				{ data.devices.map( ( d ) => (
					<div className="irow" key={ d.id } data-device={ d.id }>
						<div className="g" style={ { flex: '1 1 200px', minWidth: 0 } }>
							<span className="il" style={ { fontWeight: 600, display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' } }>
								{ d.device }
								{ here && d.id === here.id && (
									<span className="pill" style={ { background: GREEN + '22', color: GREEN } }>
										{ __( 'This device', 'bookalia' ) }
									</span>
								) }
							</span>
							<div className="ihelp">
								{ sprintf( /* translators: %s: date. */ __( 'Added %s', 'bookalia' ), day( d.created ) ) }
								{ d.last_used ? ' · ' + sprintf( /* translators: %s: date. */ __( 'last alert %s', 'bookalia' ), day( d.last_used ) ) : '' }
							</div>
						</div>
						<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'flex-end' } }>
							{ ( ! here || d.id !== here.id ) && (
								<button type="button" className="btn sm" onClick={ () => test( d.id ) } disabled={ !! busy }>
									{ __( 'Send test', 'bookalia' ) }
								</button>
							) }
							<button type="button" className="btn sm" onClick={ () => remove( d ) } disabled={ !! busy } aria-label={ sprintf( /* translators: %s: device name. */ __( 'Remove %s', 'bookalia' ), d.device ) }>
								{ __( 'Remove', 'bookalia' ) }
							</button>
						</div>
					</div>
				) ) }
			</div>
			{ ! data.owner && <div className="ihelp">{ sprintf( /* translators: %s: business word for bookings. */ __( 'You get alerts about your own %s only.', 'bookalia' ), term( 'booking', 'plural' ) ) }</div> }
		</Fragment>
	);
}
