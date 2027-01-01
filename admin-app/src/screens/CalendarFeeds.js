/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Other calendars that block time: calendar feed links (iCal or ICS) from iCloud, Outlook,
 * booking platforms and rental sites. Bookalia reads them every 15 minutes and their events
 * block free times. Nothing is fetched until a link is added.
 *
 * Free uses it for the owner (base "calendars/feeds"). An add-on can use it with its own base
 * member (window.bookaliaAdminUI.CalendarFeeds with their own base path).
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { term } from '../term';
import { useLoad, Loading, LoadError } from './parts';
import { loc } from '../locale';

const AMBER = '#D97706';

/**
 * The list of links with Add, Remove and Sync now.
 *
 * @param {Object}   props
 * @param {string}   props.base     REST path of the links.
 * @param {Function} props.flash    Short message.
 * @param {boolean}  props.heading  Show the heading and the short text.
 * @param {string}   props.idPrefix Start of element ids.
 */
export default function CalendarFeeds( { base, flash, heading = true, idPrefix = 'cf' } ) {
	const saved = useLoad( base );
	const [ data, setData ] = useState( null );
	const [ url, setUrl ] = useState( '' );
	const [ name, setName ] = useState( '' );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ adding, setAdding ] = useState( false );

	useEffect( () => {
		if ( saved.data ) {
			setData( saved.data );
		}
	}, [ saved.data ] );

	if ( ! data ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const feeds = data.feeds || [];
	const run = ( promise, message ) => {
		setBusy( true );
		setErrors( {} );
		return promise
			.then( ( next ) => {
				setData( next );
				if ( message ) {
					flash( 'function' === typeof message ? message( next ) : message );
				}
				return next;
			} )
			.catch( ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } ) )
			.finally( () => setBusy( false ) );
	};
	const add = () =>
		run( api( base, { method: 'POST', data: { url, name } } ), __( 'Calendar link added', 'bookalia' ) ).then( ( next ) => {
			if ( next ) {
				setUrl( '' );
				setName( '' );
				setAdding( false );
			}
		} );
	const drop = ( id ) => run( api( base + '/' + id, { method: 'DELETE' } ), __( 'Calendar link removed', 'bookalia' ) );
	const syncNow = () => run( api( base + '/sync', { method: 'POST' } ), __( 'Calendars read again', 'bookalia' ) );
	const when = ( iso ) => ( iso ? new Date( iso ).toLocaleString( loc() ) : '' );

	return (
		<Fragment>
			{ heading && (
				<Fragment>
					<h3 className="h2" style={ { margin: 0, fontSize: 17 } }>
						{ __( 'Other calendars that block time', 'bookalia' ) }
					</h3>
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ sprintf(
							/* translators: %s: business word, like appointments. */
							__( 'Taking %s on other sites, or adding them by hand in your iPhone or Outlook calendar? Paste the calendar’s iCal or ICS link here. Bookalia reads it every 15 minutes and its events block free times, so nobody books the same time twice. Bookalia never changes these calendars. Nothing is read until you add a link.', 'bookalia' ),
							term( 'booking', 'plural' )
						) }
					</p>
				</Fragment>
			) }
			{ feeds.length > 0 && (
				<div className="ilist">
					{ feeds.map( ( f ) => (
						<div key={ f.id } className="irow" style={ { flexWrap: 'wrap', gap: 10 } }>
							<div className="g" style={ { flex: '1 1 220px', minWidth: 0 } }>
								<div className="il" style={ { fontWeight: 600, overflowWrap: 'anywhere' } }>
									{ f.name }
								</div>
								<div className="ihelp" style={ { overflowWrap: 'anywhere' } }>
									{ f.checked_at
										? sprintf( /* translators: 1: web address, 2: date and time, 3: number of events. */ __( '%1$s. Read %2$s. %3$d events.', 'bookalia' ), f.host, when( f.checked_at ), f.count )
										: f.host }
								</div>
								{ f.error && (
									<div className="err" role="alert" style={ { color: AMBER } }>
										{ f.error }
									</div>
								) }
							</div>
							<button type="button" className="btn gh sm" style={ { minHeight: 40 } } disabled={ busy } onClick={ () => drop( f.id ) } aria-label={ sprintf( /* translators: %s: calendar name. */ __( 'Remove %s', 'bookalia' ), f.name ) }>
								{ __( 'Remove', 'bookalia' ) }
							</button>
						</div>
					) ) }
				</div>
			) }
			{ adding && (
				<div className="ilist" style={ { padding: 16, display: 'flex', flexDirection: 'column', gap: 10 } }>
					<label className="il" htmlFor={ idPrefix + '-url' } style={ { fontWeight: 600 } }>
						{ __( 'Calendar link', 'bookalia' ) }
					</label>
					<input id={ idPrefix + '-url' } className="tin" type="url" dir="ltr" inputMode="url" value={ url } placeholder="webcal://p01-caldav.icloud.com/published/2/..." onChange={ ( e ) => setUrl( e.target.value ) } autoComplete="off" spellCheck={ false } style={ { width: '100%' } } />
					<div className="ihelp">{ __( 'iPhone: Calendar app, tap the calendar’s info, turn on Public Calendar and share the link. Outlook: Settings, Calendar, Shared calendars, Publish a calendar, ICS link. Booking sites and rental sites: look for Export calendar or iCal.', 'bookalia' ) }</div>
					{ errors.url && <div className="err">{ errors.url }</div> }
					<label className="il" htmlFor={ idPrefix + '-name' } style={ { fontWeight: 600 } }>
						{ __( 'Name (optional)', 'bookalia' ) }
					</label>
					<input id={ idPrefix + '-name' } className="tin" type="text" dir="auto" value={ name } placeholder={ __( 'For example: iPhone calendar', 'bookalia' ) } onChange={ ( e ) => setName( e.target.value ) } maxLength={ 80 } style={ { width: '100%' } } />
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" disabled={ busy || ! url.trim() } onClick={ add }>
							{ busy ? __( 'Checking the link...', 'bookalia' ) : __( 'Add link', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ busy } onClick={ () => setAdding( false ) }>
							{ __( 'Cancel', 'bookalia' ) }
						</button>
					</div>
				</div>
			) }
			{ errors.form && (
				<div className="err" role="alert">
					{ errors.form }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				{ ! adding && feeds.length < ( data.max || 10 ) && (
					<button type="button" className="btn gh" style={ { minHeight: 40 } } onClick={ () => setAdding( true ) }>
						{ __( 'Add a calendar link', 'bookalia' ) }
					</button>
				) }
				{ feeds.length > 0 && (
					<button type="button" className="btn gh" style={ { minHeight: 40 } } disabled={ busy } onClick={ syncNow }>
						{ __( 'Sync now', 'bookalia' ) }
					</button>
				) }
			</div>
			{ feeds.length > 0 && <div className="ihelp">{ __( 'All day events, events marked Free and the free time around events follow the busy time rules in Google Calendar, Advanced settings.', 'bookalia' ) }</div> }
		</Fragment>
	);
}
