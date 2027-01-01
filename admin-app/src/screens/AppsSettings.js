/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Apps: Calendar sync (Google Calendar with the owner's own Google account) and
 * Phone app (install the Bookalia admin to the home screen).
 *
 * An add-on adds more calendars with the
 * bookalia.admin.calendarPanels filter: a list of { id, render( flash ) }.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { applyFilters } from '@wordpress/hooks';
import api from '../api';
import { useLoad, SwitchEnd, Select, Loading, LoadError } from './parts';
import { installOffer, onInstallOffer, isInstalled } from '../app/install';
import GoogleAdvanced, { advancedPayload, GoogleChanges } from './GoogleAdvanced';
import CalendarFeeds from './CalendarFeeds';
import { loc } from '../locale';

const GREEN = '#16A34A';
const AMBER = '#D97706';

function Row( { label, help, children } ) {
	return (
		<div className="irow">
			<div className="g" style={ { flex: '1 1 220px' } }>
				<div className="il" style={ { fontWeight: 600 } }>
					{ label }
				</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function Steps( { items } ) {
	return (
		<ol style={ { margin: 0, paddingInlineStart: 20, display: 'flex', flexDirection: 'column', gap: 6, fontSize: 14 } }>
			{ items.map( ( s, i ) => (
				<li key={ i }>{ s }</li>
			) ) }
		</ol>
	);
}

function GoogleCalendar( { flash } ) {
	const saved = useLoad( 'calendars/google' );
	const [ form, setForm ] = useState( null );
	const [ secret, setSecret ] = useState( '' );
	const [ cals, setCals ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ help, setHelp ] = useState( false );
	const [ advanced, setAdvanced ] = useState( false );
	const [ leaving, setLeaving ] = useState( false );
	const [ removeEvents, setRemoveEvents ] = useState( false );
	const [ own, setOwn ] = useState( false );
	const data = saved.data;
	const connected = !! ( data && data.connected );

	useEffect( () => {
		if ( data ) {
			setForm( data );
			setHelp( ! data.client_id );
			// People who already use their own keys keep seeing them.
			setOwn( ! data.relay || ( !! data.client_id && 'relay' !== data.mode ) );
		}
	}, [ data ] );

	// Back from Google: say how it went once, then clean the address.
	useEffect( () => {
		const m = window.location.hash.match( /[?&]google=(connected|error)/ );
		if ( m ) {
			flash( m[ 1 ] === 'connected' ? __( 'Google Calendar connected', 'bookalia' ) : __( 'Google Calendar did not connect', 'bookalia' ) );
			window.history.replaceState( null, '', window.location.href.replace( /&google=(connected|error)/, '' ) );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		if ( connected && ! cals ) {
			api( 'calendars/google/calendars' )
				.then( ( r ) => setCals( r.items || [] ) )
				.catch( () => setCals( [] ) );
		}
	}, [ connected ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const done = ( next, message ) => {
		saved.setData( next );
		setForm( next );
		setErrors( {} );
		setSecret( '' );
		if ( message ) {
			flash( message );
		}
	};
	const fail = ( e ) => {
		setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } );
	};
	const run = ( promise ) => {
		setBusy( true );
		return promise.catch( fail ).finally( () => setBusy( false ) );
	};
	const payload = () => {
		const out = { client_id: form.client_id, push: form.push, block: form.block };
		if ( secret ) {
			out.client_secret = secret;
		}
		if ( connected ) {
			out.calendar_id = form.calendar_id;
			Object.assign( out, advancedPayload( form ) );
		}
		return out;
	};
	const save = () => run( api( 'calendars/google', { method: 'PUT', data: payload() } ).then( ( next ) => done( next, __( 'Calendar sync saved', 'bookalia' ) ) ) );
	const connect = () =>
		run(
			api( 'calendars/google', { method: 'PUT', data: payload() } )
				.then( ( next ) => {
					done( next );
					return api( 'calendars/google/connect', { method: 'POST' } );
				} )
				.then( ( r ) => {
					window.location.href = r.url;
				} )
		);
	// The easy way: sign in through Bookalia's connect service, no keys to make.
	const connectEasy = () =>
		run(
			api( 'calendars/google', { method: 'PUT', data: { push: form.push, block: form.block } } )
				.then( ( next ) => {
					done( next );
					return api( 'calendars/google/connect', { method: 'POST', data: { mode: 'relay' } } );
				} )
				.then( ( r ) => {
					window.location.href = r.url;
				} )
		);
	const showKeys = connected ? 'relay' !== form.mode : own;
	const syncNow = () => run( api( 'calendars/google/sync', { method: 'POST' } ).then( ( next ) => done( next, next.error ? '' : __( 'Synced with Google', 'bookalia' ) ) ) );
	const disconnect = () =>
		run(
			api( 'calendars/google/disconnect', { method: 'POST', data: { remove_events: removeEvents } } ).then( ( next ) => {
				setLeaving( false );
				setCals( null );
				done(
					next,
					removeEvents && next.removed
						? sprintf( /* translators: %d: number of events. */ __( 'Google Calendar disconnected. %d events removed.', 'bookalia' ), next.removed )
						: __( 'Google Calendar disconnected', 'bookalia' )
				);
			} )
		);
	const answer = ( id, apply ) => run( api( 'calendars/google/changes/' + id, { method: 'POST', data: { apply } } ).then( ( next ) => done( next, apply ? __( 'Change applied', 'bookalia' ) : __( 'Put back in Google', 'bookalia' ) ) ) );
	const when = ( iso ) => ( iso ? new Date( iso ).toLocaleString( loc() ) : '' );
	const lastSync = [ form.synced_at, form.checked ].filter( Boolean ).sort().pop();
	const field = ( key, label, value, onChange, type = 'text', ph = '' ) => (
		<Fragment>
			<input id={ 'gc-' + key } className="tin" type={ type } value={ value } placeholder={ ph } onChange={ ( e ) => onChange( e.target.value ) } autoComplete="off" spellCheck={ false } style={ { width: '100%' } } aria-label={ label } />
			{ errors[ key ] && <div className="err">{ errors[ key ] }</div> }
		</Fragment>
	);
	const copy = () => {
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard.writeText( form.redirect_uri ).then( () => flash( __( 'Copied', 'bookalia' ) ) );
		}
	};
	const status = connected ? (
		<span className="pill" style={ { background: GREEN + '22', color: GREEN } }>
			{ __( 'Connected', 'bookalia' ) }
		</span>
	) : (
		<span className="pill" style={ { background: 'var(--fill)', color: 'var(--mut)' } }>
			{ __( 'Not connected', 'bookalia' ) }
		</span>
	);

	return (
		<Fragment>
			<div style={ { display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' } }>
				<h3 className="h2" style={ { margin: 0, fontSize: 17 } }>
					{ __( 'Google Calendar', 'bookalia' ) }
				</h3>
				{ status }
			</div>
			<p className="muted" style={ { margin: 0, fontSize: 13 } }>
				{ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'New and changed %1$s go to your Google Calendar, and busy times in that calendar block free times on your %2$s form. You use your own Google account. Nothing is sent to Google until you connect.', 'bookalia' ), term( 'booking', 'plural' ), term( 'booking' ) ) }
			</p>
			{ form.error && (
				<div className="err" role="alert" style={ { color: AMBER } }>
					{ form.error }
					{ form.error_at && (
						<span className="ihelp" style={ { display: 'block' } }>
							{ sprintf( /* translators: %s: date and time. */ __( 'Since %s', 'bookalia' ), when( form.error_at ) ) }
						</span>
					) }
				</div>
			) }
			{ connected && <GoogleChanges items={ form.changes } answer={ answer } busy={ busy } /> }

			{ ! connected && ! own && <div className="ihelp">{ __( 'Press Connect, sign in with Google and allow access. The sign in goes through getbookalia.com. Your calendar and its tokens stay on your website.', 'bookalia' ) }</div> }
			{ connected && 'relay' === form.mode && <div className="ihelp">{ __( 'Connected the easy way, through getbookalia.com.', 'bookalia' ) }</div> }

			{ ! connected && own && (
				<Fragment>
					<button type="button" className="btn gh sm" style={ { alignSelf: 'flex-start' } } aria-expanded={ help } onClick={ () => setHelp( ! help ) }>
						{ help ? __( 'Hide the steps', 'bookalia' ) : __( 'How to get a client ID', 'bookalia' ) }
					</button>
					{ help && (
						<div className="ilist" style={ { padding: 16 } }>
							<Steps
								items={ [
									__( 'Open console.cloud.google.com and sign in with the Google account that has your calendar.', 'bookalia' ),
									__( 'Make a new project, for example "Bookalia".', 'bookalia' ),
									__( 'Go to APIs and Services, Library. Find Google Calendar API and press Enable.', 'bookalia' ),
									__( 'Go to OAuth consent screen. Pick External, add an app name and your email, and save. Add your own email as a test user, or publish the app.', 'bookalia' ),
									__( 'Go to Credentials, Create credentials, OAuth client ID. Pick Web application.', 'bookalia' ),
									__( 'Under Authorised redirect URIs, add the address below. Then press Create.', 'bookalia' ),
									__( 'Copy the client ID and client secret into the boxes below, then press Connect.', 'bookalia' ),
								] }
							/>
						</div>
					) }
				</Fragment>
			) }

			<div className="ilist">
				{ showKeys && (
					<Fragment>
						<Row label={ __( 'Redirect URI', 'bookalia' ) } help={ __( 'Add this address to your OAuth client in Google Cloud.', 'bookalia' ) }>
							<div style={ { display: 'flex', gap: 8 } }>
								<input className="tin" type="text" readOnly value={ form.redirect_uri } dir="ltr" onFocus={ ( e ) => e.target.select() } style={ { flex: 1, minWidth: 0 } } aria-label={ __( 'Redirect URI', 'bookalia' ) } />
								<button type="button" className="btn gh sm" style={ { minHeight: 44 } } onClick={ copy }>
									{ __( 'Copy', 'bookalia' ) }
								</button>
							</div>
						</Row>
						<Row label={ __( 'Client ID', 'bookalia' ) }>{ field( 'client_id', __( 'Client ID', 'bookalia' ), form.client_id || '', ( v ) => set( { client_id: v } ), 'text', '1234-abcd.apps.googleusercontent.com' ) }</Row>
						<Row label={ __( 'Client secret', 'bookalia' ) } help={ form.has_secret ? __( 'Saved. Type a new one only to change it.', 'bookalia' ) : '' }>
							{ field( 'client_secret', __( 'Client secret', 'bookalia' ), secret, setSecret, 'password', form.has_secret ? '••••••••' : '' ) }
						</Row>
					</Fragment>
				) }
				{ connected && (
					<Row label={ __( 'Calendar', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s go to this calendar, and its busy times block free times.', 'bookalia' ), term( 'booking', 'plural', true ) ) }>
						{ cals && cals.length ? (
							<Select full label={ __( 'Calendar', 'bookalia' ) } value={ form.calendar_id } onChange={ ( v ) => set( { calendar_id: v } ) } opts={ cals.filter( ( c ) => false !== c.write ).map( ( c ) => [ c.id, c.name ] ) } />
						) : (
							<div className="ihelp" style={ { fontSize: 14 } }>
								{ form.calendar_name }
							</div>
						) }
						{ errors.calendar_id && <div className="err">{ errors.calendar_id }</div> }
					</Row>
				) }
				<Row label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Send %s to Google', 'bookalia' ), term( 'booking', 'plural' ) ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add, change and remove events when %s change.', 'bookalia' ), term( 'booking', 'plural' ) ) }>
					<SwitchEnd on={ !! form.push } label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Send %s to Google', 'bookalia' ), term( 'booking', 'plural' ) ) } onClick={ () => set( { push: ! form.push } ) } />
				</Row>
				<Row label={ __( 'Google busy times block free times', 'bookalia' ) } help={ __( 'Choose which calendars and events block time in Advanced.', 'bookalia' ) }>
					<SwitchEnd on={ !! form.block } label={ __( 'Google busy times block free times', 'bookalia' ) } onClick={ () => set( { block: ! form.block } ) } />
				</Row>
			</div>
			{ connected && (
				<Fragment>
					<button type="button" className="btn gh sm" style={ { alignSelf: 'flex-start', minHeight: 40 } } aria-expanded={ advanced } onClick={ () => setAdvanced( ! advanced ) }>
						{ advanced ? __( 'Hide advanced settings', 'bookalia' ) : __( 'Advanced settings', 'bookalia' ) }
					</button>
					{ advanced && (
						<GoogleAdvanced
							value={ form }
							onChange={ set }
							calendars={ cals }
							placeholders={ form.placeholders }
							defaults={ { title: form.default_title, description: form.default_description } }
							errors={ errors }
						/>
					) }
				</Fragment>
			) }
			{ connected && lastSync && (
				<div className="ihelp">
					{ sprintf(
						/* translators: %s: date and time. */
						__( 'Last sync: %s. Bookalia syncs every 5 minutes.', 'bookalia' ),
						when( lastSync )
					) }
				</div>
			) }
			{ errors.form && (
				<div className="err" role="alert">
					{ errors.form }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				{ connected ? (
					<Fragment>
						<button type="button" className="btn dk" disabled={ busy } onClick={ save }>
							{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ busy } onClick={ syncNow }>
							{ __( 'Sync now', 'bookalia' ) }
						</button>
						<button type="button" className="btn rd" disabled={ busy } aria-expanded={ leaving } onClick={ () => setLeaving( ! leaving ) }>
							{ __( 'Disconnect', 'bookalia' ) }
						</button>
					</Fragment>
				) : own ? (
					<Fragment>
						<button type="button" className="btn dk" disabled={ busy || ! form.client_id || ( ! secret && ! form.has_secret ) } onClick={ connect }>
							{ busy ? __( 'Opening Google...', 'bookalia' ) : __( 'Connect with my keys', 'bookalia' ) }
						</button>
						{ form.relay && (
							<button type="button" className="btn gh" disabled={ busy } onClick={ () => setOwn( false ) }>
								{ __( 'Use the easy way', 'bookalia' ) }
							</button>
						) }
					</Fragment>
				) : (
					<Fragment>
						<button type="button" className="btn dk" disabled={ busy } onClick={ connectEasy }>
							{ busy ? __( 'Opening Google...', 'bookalia' ) : __( 'Connect Google Calendar', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ busy } onClick={ () => setOwn( true ) }>
							{ __( 'Use my own Google keys', 'bookalia' ) }
						</button>
					</Fragment>
				) }
			</div>
			{ connected && leaving && (
				<div className="ilist" role="group" aria-label={ __( 'Disconnect Google Calendar', 'bookalia' ) } style={ { padding: 16, display: 'flex', flexDirection: 'column', gap: 10 } }>
					<b>{ __( 'Disconnect Google Calendar?', 'bookalia' ) }</b>
					<div className="ihelp">{ sprintf( /* translators: %s: business word, like Appointments. */ __( '%s stop going to Google, and Google busy times stop blocking free times.', 'bookalia' ), term( 'booking', 'plural', true ) ) }</div>
					<label style={ { display: 'flex', gap: 10, alignItems: 'center', minHeight: 40, cursor: 'pointer' } }>
						<input type="radio" name="gc-leave" checked={ ! removeEvents } onChange={ () => setRemoveEvents( false ) } style={ { width: 20, height: 20 } } />
						<span>{ __( 'Keep the events already in Google', 'bookalia' ) }</span>
					</label>
					<label style={ { display: 'flex', gap: 10, alignItems: 'center', minHeight: 40, cursor: 'pointer' } }>
						<input type="radio" name="gc-leave" checked={ removeEvents } onChange={ () => setRemoveEvents( true ) } style={ { width: 20, height: 20 } } />
						<span>{ __( 'Remove the events Bookalia made, from yesterday on', 'bookalia' ) }</span>
					</label>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn rd" disabled={ busy } onClick={ disconnect }>
							{ busy ? __( 'Disconnecting...', 'bookalia' ) : __( 'Disconnect', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ busy } onClick={ () => setLeaving( false ) }>
							{ __( 'Keep connected', 'bookalia' ) }
						</button>
					</div>
				</div>
			) }
		</Fragment>
	);
}

export function CalendarSync( { flash } ) {
	const panels = applyFilters( 'bookalia.admin.calendarPanels', [
		{ id: 'google', render: ( f ) => <GoogleCalendar flash={ f } /> },
		{ id: 'feeds', render: ( f ) => <CalendarFeeds base="calendars/feeds" flash={ f } /> },
	] );
	return (
		<Fragment>
			{ panels.map( ( p, i ) => (
				<Fragment key={ p.id }>
					{ i > 0 && <hr style={ { border: 0, borderTop: '1px solid var(--line)', margin: '4px 0', width: '100%' } } /> }
					{ p.render( flash ) }
				</Fragment>
			) ) }
		</Fragment>
	);
}

// Which phone, if any, this page is open on. iPads report as a Mac with a touch screen.
const device = () => {
	const ua = window.navigator.userAgent || '';
	if ( /iPad|iPhone|iPod/.test( ua ) || ( /Macintosh/.test( ua ) && window.navigator.maxTouchPoints > 1 ) ) {
		return 'ios';
	}
	return /Android/i.test( ua ) ? 'android' : 'computer';
};

export function PhoneApp() {
	const [ offer, setOffer ] = useState( installOffer() );
	const [ link, setLink ] = useState( null );
	const [ copied, setCopied ] = useState( false );
	const installed = isInstalled();
	const on = device();
	useEffect( () => onInstallOffer( setOffer ), [] );
	useEffect( () => {
		if ( 'computer' === on ) {
			api( 'me/phone-app' )
				.then( setLink )
				.catch( () => setLink( { url: window.location.href.split( '#' )[ 0 ], qr: '' } ) );
		}
	}, [ on ] );
	const install = () => {
		if ( offer ) {
			offer.prompt();
			offer.userChoice.finally( () => setOffer( null ) );
		}
	};
	const copy = () => {
		const done = () => {
			setCopied( true );
			window.setTimeout( () => setCopied( false ), 2000 );
		};
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard.writeText( link.url ).then( done, () => {} );
		}
	};
	const android = (
		<Fragment key="android">
			<h3 className="ihead">{ __( 'Android', 'bookalia' ) }</h3>
			<div className="ilist" style={ { padding: 16 } }>
				<Steps
					items={ [
						__( 'Open this page in Chrome on your phone and sign in.', 'bookalia' ),
						__( 'Tap the menu with three dots at the top.', 'bookalia' ),
						__( 'Tap Add to home screen, then Install.', 'bookalia' ),
					] }
				/>
			</div>
		</Fragment>
	);
	const ios = (
		<Fragment key="ios">
			<h3 className="ihead">{ __( 'iPhone and iPad', 'bookalia' ) }</h3>
			<div className="ilist" style={ { padding: 16 } }>
				<Steps
					items={ [
						__( 'Open this page in Safari on your phone and sign in.', 'bookalia' ),
						__( 'Tap the Share button at the bottom.', 'bookalia' ),
						__( 'Tap Add to Home Screen, then Add.', 'bookalia' ),
					] }
				/>
			</div>
		</Fragment>
	);
	return (
		<Fragment>
			<p className="muted" style={ { margin: 0, fontSize: 13 } }>
				{ __( 'Put Bookalia on your phone’s home screen. It opens like an app, full screen, straight to your dashboard. It runs from your own website, so there is nothing to download from an app store.', 'bookalia' ) }
			</p>
			{ installed && (
				<span className="pill" style={ { background: GREEN + '22', color: GREEN, alignSelf: 'flex-start' } }>
					{ __( 'You are using the app now', 'bookalia' ) }
				</span>
			) }
			{ offer && ! installed && (
				<div className="papp-go">
					<button type="button" className="btn dk" onClick={ install } data-act="app-install">
						{ __( 'Install the app', 'bookalia' ) }
					</button>
					<span className="ihelp">{ __( 'One tap. It adds Bookalia to this device like an app.', 'bookalia' ) }</span>
				</div>
			) }
			{ 'ios' === on && ! installed && (
				<div className="papp-go">
					<span className="papp-share" aria-hidden="true">
						<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 3v12M8 7l4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" /></svg>
					</span>
					<span>{ __( 'Tap the Share button at the bottom of Safari, then Add to Home Screen. Apple does not let websites add this button for you.', 'bookalia' ) }</span>
				</div>
			) }
			{ 'computer' === on && ! installed && (
				<div className="ilist papp-qr" data-act="app-qr">
					{ link && link.qr ? <img src={ link.qr } alt={ __( 'QR code to open Bookalia on your phone', 'bookalia' ) } width="148" height="148" /> : <div className="papp-qrph" aria-hidden="true"></div> }
					<div className="papp-qrt">
						<b>{ __( 'Open it on your phone', 'bookalia' ) }</b>
						<span className="ihelp">{ __( 'Point your phone camera at the code. Bookalia opens there, then add it to your home screen with the steps below.', 'bookalia' ) }</span>
						{ link && (
							<div>
								<button type="button" className="btn" onClick={ copy } data-act="app-copy">
									{ copied ? __( 'Link copied', 'bookalia' ) : __( 'Copy link', 'bookalia' ) }
								</button>
							</div>
						) }
					</div>
				</div>
			) }
			{ 'android' === on ? [ android, ios ] : [ ios, android ] }
			<div className="ihelp">{ __( 'Your site must use https. You stay signed in like in the browser. Without the internet, the app shows a short offline message.', 'bookalia' ) }</div>
		</Fragment>
	);
}

/**
 * GeoNames: city and postcode suggestions in address fields, and "Detect time zone" for
 * locations. Off until the owner turns it on with their own free GeoNames username. The
 * username stays on the server; the website only talks to Bookalia's own routes.
 *
 * @param {Object}   props
 * @param {Function} props.flash Show a short message.
 */
export function GeoNamesApp( { flash } ) {
	const saved = useLoad( 'geonames' );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ test, setTest ] = useState( null );

	useEffect( () => {
		if ( saved.data ) {
			setForm( saved.data );
		}
	}, [ saved.data ] );

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const fail = ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } );
	const save = () => {
		setBusy( true );
		setErrors( {} );
		api( 'geonames', { method: 'PUT', data: { on: !! form.on, username: form.username || '', country: form.country || '' } } )
			.then( ( next ) => {
				saved.setData( next );
				setForm( next );
				window.bookaliaAdmin = Object.assign( window.bookaliaAdmin || {}, { geo: !! ( next.on && next.username ) } );
				flash( __( 'GeoNames saved', 'bookalia' ) );
			} )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};
	const check = () => {
		setBusy( true );
		setTest( null );
		api( 'geonames/test', { method: 'POST', data: { username: form.username || '' } } )
			.then( () => setTest( { ok: true, text: __( 'Connected. GeoNames answered.', 'bookalia' ) } ) )
			.catch( ( e ) => setTest( { ok: false, text: e.message } ) )
			.finally( () => setBusy( false ) );
	};
	const on = !! saved.data.on && !! saved.data.username;
	return (
		<Fragment>
			<span className="pill" style={ Object.assign( { alignSelf: 'flex-start' }, on ? { background: GREEN + '22', color: GREEN } : { background: 'var(--fill)', color: 'var(--mut)' } ) }>
				{ on ? __( 'On', 'bookalia' ) : __( 'Off', 'bookalia' ) }
			</span>
			<p className="muted" style={ { margin: 0, fontSize: 13 } }>
				{ sprintf(
					/* translators: %s: business word, like clients. */
					__( 'Suggest cities and postcodes while you and your %s type an address, and find your time zone. You use your own free GeoNames account. Nothing is sent to GeoNames until you turn this on.', 'bookalia' ),
					term( 'customer', 'plural' )
				) }
			</p>
			<div className="ilist">
				<Row label={ __( 'Use GeoNames', 'bookalia' ) } help={ __( 'City and postcode suggestions, and Detect time zone.', 'bookalia' ) }>
					<SwitchEnd on={ !! form.on } label={ __( 'Use GeoNames', 'bookalia' ) } onClick={ () => set( { on: ! form.on } ) } />
				</Row>
				<Row
					label={ __( 'GeoNames username', 'bookalia' ) }
					help={
						<Fragment>
							{ __( 'Make a free account, then turn on free web services in your account page.', 'bookalia' ) }{ ' ' }
							<a href="https://www.geonames.org/login" target="_blank" rel="noopener noreferrer">
								{ __( 'Open geonames.org', 'bookalia' ) }
							</a>
						</Fragment>
					}
				>
					<input id="geo-username" className="tin" type="text" value={ form.username || '' } onChange={ ( e ) => set( { username: e.target.value } ) } autoComplete="off" spellCheck={ false } dir="ltr" style={ { width: '100%' } } aria-label={ __( 'GeoNames username', 'bookalia' ) } />
					{ errors.username && <div className="err">{ errors.username }</div> }
				</Row>
				<Row label={ __( 'Country (optional)', 'bookalia' ) } help={ __( 'Two letters, like AU. Only show places in this country. Leave empty for every country.', 'bookalia' ) }>
					<input id="geo-country" className="tin" type="text" maxLength={ 2 } value={ form.country || '' } onChange={ ( e ) => set( { country: e.target.value.toUpperCase() } ) } autoComplete="off" dir="ltr" style={ { width: 90 } } aria-label={ __( 'Country (optional)', 'bookalia' ) } />
					{ errors.country && <div className="err">{ errors.country }</div> }
				</Row>
			</div>
			{ test && (
				<div className={ test.ok ? 'ihelp' : 'err' } role="status" style={ test.ok ? { color: GREEN } : {} }>
					{ test.text }
				</div>
			) }
			{ errors.form && (
				<div className="err" role="alert">
					{ errors.form }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn dk" disabled={ busy } onClick={ save }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
				<button type="button" className="btn gh" disabled={ busy || ! String( form.username || '' ).trim() } onClick={ check }>
					{ __( 'Test connection', 'bookalia' ) }
				</button>
			</div>
			<div className="ihelp">{ __( 'Place data from GeoNames, shared under CC BY 4.0. Bookalia sends GeoNames what is typed in an address field and your username.', 'bookalia' ) }</div>
		</Fragment>
	);
}
