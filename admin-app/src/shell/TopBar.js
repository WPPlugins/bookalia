/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The top bar: search, date, theme switch, quick add, help, notifications, assistant and profile.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { Icon } from '../icons';
import { iconFor } from './Sidebar';
import { SCREENS, SCREEN_KEYS, SEARCH_SCOPES, tileFor, initials } from '../screens';
import { DRAWERS, VIEWS, hasScreen } from '../screens/registry';
import { term } from '../term';
import { useAlerts, markSeen, setMuted } from './alerts';
import { activityText, activityIcon } from '../screens/bookings/activity';
import { todayText } from '../locale';
import BookingDetail from '../screens/bookings/BookingDetail';
import { useBookingSetup, dayLabel, fm } from '../screens/bookings/shared';
import { settingsIndex } from '../screens/Settings';
import EmptyState from '../screens/EmptyState';
import { Switch } from '../screens/parts';

// A booking opened from the bell. Loads the booking setup only when needed.
function BellBooking( { id, onClose, flash } ) {
	const { setup } = useBookingSetup();
	return <BookingDetail id={ id } setup={ setup } onClose={ onClose } onChanged={ () => {} } flash={ flash } />;
}

// A search or quick action row. `icon` draws a line icon; `ini` is only for people (their initials).
function Row( { tile, ini, icon, label, sub, onClick, children } ) {
	return (
		<button type="button" className="prow" onClick={ onClick }>
			{ tile && (
				<span className="tile" style={ tileFor( tile ) }>
					{ ini ? ini : <Icon d={ icon } size={ 16 } width={ 2.1 } /> }
				</span>
			) }
			<span className="g">
				<b>{ label }</b>
				{ sub && <small>{ sub }</small> }
			</span>
			{ children }
		</button>
	);
}

// Today in the browser, as Y-m-d.
const todayIso = () => {
	const d = new Date();
	return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
};

const NO_HITS = { customers: [], bookings: [], services: [], busy: false };

// Customers, bookings and services that match, a moment after typing stops.
function useServerSearch( q, scope ) {
	const [ hits, setHits ] = useState( NO_HITS );
	const kind = [ 'all', 'customers', 'bookings', 'services' ][ scope ];
	useEffect( () => {
		const text = q.trim();
		if ( text.length < 2 || ! kind ) {
			setHits( NO_HITS );
			return;
		}
		let live = true;
		setHits( ( h ) => Object.assign( {}, h, { busy: true } ) );
		const t = window.setTimeout( () => {
			api( 'search', { query: { q: text, scope: kind } } )
				.then( ( d ) => live && setHits( Object.assign( { busy: false }, d ) ) )
				.catch( () => live && setHits( NO_HITS ) );
		}, 250 );
		return () => {
			live = false;
			window.clearTimeout( t );
		};
	}, [ q, kind ] );
	return hits;
}

// Ready colours for My colour (the same set as Settings, Look). Button text picks white or dark by itself.
const MY_COLOURS = [ '#F26B1D', '#5B4BF5', '#E0457B', '#2563EB', '#0E7C86', '#16A34A', '#DC2626', '#35344F' ];

export default function TopBar( props ) {
	const { myAccent = '', businessAccent = '', setMyAccent = () => {} } = props;
	const { boot, go, pop, setPop, dark, setDark, mini, toggleMini, q, setQ, scope, setScope, openDrawer, toggleChat, flash, titleOf, openWizard, mark } = props;
	const toggle = ( name ) => () => setPop( pop === name ? null : name );
	const alerts = useAlerts();
	const [ bellBooking, setBellBooking ] = useState( null );
	// A link with ?booking=12 (from a tapped notification) opens that booking on any screen.
	useEffect( () => {
		const read = () => {
			const m = window.location.hash.match( /[?&]booking=(\d+)/ );
			if ( m ) {
				setBellBooking( Number( m[ 1 ] ) );
			}
		};
		read();
		window.addEventListener( 'hashchange', read );
		return () => window.removeEventListener( 'hashchange', read );
	}, [] );
	const close = () => setPop( null );
	const goClose = ( k ) => () => {
		close();
		go( k );
	};
	const ql = q.trim().toLowerCase();
	// Quick actions under the search box: [ label, short help, icon, tile colour, action ]. Add-ons can add more.
	const quickActs = applyFilters(
		'bookalia.admin.quickActions',
		[
			[ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ), __( 'Book someone in', 'bookalia' ), 'cal', '#5B4BF5', () => openDrawer( 'newBooking' ) ],
			[ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'customer' ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Save a new %s', 'bookalia' ), term( 'customer' ) ), 'userplus', '#BE185D', () => openDrawer( 'customers' ) ],
			[ __( 'Ask the assistant', 'bookalia' ), __( 'Plain answers about your day', 'bookalia' ), 'spark', '#D97757', goClose( 'assistant' ) ],
			[ __( 'Website pages', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'See what %s see', 'bookalia' ), term( 'customer', 'plural' ) ), 'doc', '#2563EB', goClose( hasScreen( 'bookingform' ) ? 'bookingform' : 'pages' ) ],
		],
		{ openDrawer, go: goClose, hasScreen }
	);
	// Create menu: [ label, short help, icon, tile colour, drawer or screen ]. Add-ons can add more.
	const T = ( w, n ) => term( w, n || 'singular', true );
	const addMenu = applyFilters( 'bookalia.admin.createMenu', [
		[ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ), __( 'Book someone in', 'bookalia' ), 'cal', '#5B4BF5', 'newBooking' ],
		[ T( 'customer' ), __( 'Save their details', 'bookalia' ), 'users', '#BE185D', 'customers' ],
		[ T( 'service' ), __( 'Price and length', 'bookalia' ), 'tag', '#2563EB', 'services' ],
		[ __( 'Category', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Group your %s', 'bookalia' ), term( 'service', 'plural' ) ), 'layers', '#0E7C86', 'categories' ],
		[ __( 'Extra', 'bookalia' ), __( 'Add-on at checkout', 'bookalia' ), 'plus', '#16A34A', 'extras' ],
		[ __( 'Form field', 'bookalia' ), __( 'Ask one more question', 'bookalia' ), 'list', '#2563EB', 'forms' ],
	] ).filter( ( a ) => DRAWERS[ a[ 4 ] ] || ( hasScreen( a[ 4 ] ) && VIEWS[ a[ 4 ] ] && VIEWS[ a[ 4 ] ].ownsDrawer && SCREENS[ a[ 4 ] ] && SCREENS[ a[ 4 ] ].addLabel ) );
	// Help menu: [ label, short help, icon, action or link ]. Links open getbookalia.com in a new tab.
	const helpItems = applyFilters( 'bookalia.admin.helpMenu', [
		[ __( 'Help centre', 'bookalia' ), __( 'Guides and answers for every feature', 'bookalia' ), 'book', 'https://getbookalia.com/help/' ],
		[ __( 'Ask the assistant', 'bookalia' ), __( 'Plain answers about your business', 'bookalia' ), 'spark', goClose( 'assistant' ) ],
		[ __( 'Run the setup wizard', 'bookalia' ), __( 'Set up the basics in 2 minutes', 'bookalia' ), 'sliders', openWizard ],
		[ __( 'Support file and fix files', 'bookalia' ), __( 'Send us your setup when something is wrong', 'bookalia' ), 'tool', goClose( 'settings?s=help' ) ],
		[ __( 'Contact us', 'bookalia' ), __( 'Write to the Bookalia team', 'bookalia' ), 'mail', 'https://getbookalia.com/contact/' ],
	] );

	// Pages and Settings sections are found here; customers, bookings and services come from GET search.
	const results =
		ql && ( scope === 0 || scope === 5 )
			? SCREEN_KEYS.filter( ( k ) => k !== 'more' && hasScreen( k ) && ( k + ' ' + titleOf( k ) ).toLowerCase().indexOf( ql ) >= 0 )
			: [];
	const setHits =
		ql && ( scope === 0 || scope === 4 )
			? settingsIndex()
					.filter( ( x ) => ( x.name + ' ' + x.help + ' ' + x.group ).toLowerCase().indexOf( ql ) >= 0 )
					.slice( 0, 5 )
			: [];
	const found = useServerSearch( q, scope );
	const count = results.length + setHits.length + found.customers.length + found.bookings.length + found.services.length;
	const resultsTitle =
		count === 1
			? __( '1 result', 'bookalia' )
			: sprintf( /* translators: %d: number of search results. */ __( '%d results', 'bookalia' ), count );
	const pick = ( fn ) => () => {
		setQ( '' );
		close();
		fn();
	};
	const searchPh =
		scope === 0
			? sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Search %1$s, %2$s, settings...', 'bookalia' ), term( 'customer', 'plural' ), term( 'booking', 'plural' ) )
			: sprintf( /* translators: %s: what to search, like customers. */ __( 'Search %s...', 'bookalia' ), SEARCH_SCOPES[ scope ].toLowerCase() );

	return (
		<Fragment>
			<header className="top glass">
				{ mark }
				<div className="sw0">
					<div className="sbox">
						<Icon d="search" size={ 18 } width={ 2 } />
						<input
							id="bk-search"
							type="search"
							aria-label={ __( 'Search', 'bookalia' ) }
							placeholder={ searchPh }
							value={ q }
							onChange={ ( e ) => {
								setQ( e.target.value );
								setPop( 'search' );
							} }
							onFocus={ () => setPop( 'search' ) }
							autoComplete="off"
						/>
						<button type="button" className="scope hide-m" onClick={ () => setPop( 'search' ) }>
							{ SEARCH_SCOPES[ scope ] }
							<Icon d="down" size={ 12 } width={ 2.6 } />
						</button>
					</div>
					{ pop === 'search' && (
						<div className="pop l" aria-label={ __( 'Search', 'bookalia' ) }>
							<div style={ { padding: '4px 6px 8px' } }>
								<div className="seg">
									{ SEARCH_SCOPES.map( ( l, i ) => (
										<button key={ l } type="button" className={ 'sb' + ( scope === i ? ' on' : '' ) } onClick={ () => setScope( i ) } aria-pressed={ scope === i }>
											{ l }
										</button>
									) ) }
								</div>
							</div>
							{ ql ? (
								<Fragment>
									<div className="ph0">
										<b>{ resultsTitle }</b>
									</div>
									{ results.map( ( k ) => (
										<Row key={ k } tile="#5F6079" icon={ iconFor( k ) } label={ titleOf( k ) } sub={ SCREENS[ k ].help } onClick={ () => {
											setQ( '' );
											goClose( k )();
										} }>
											<span className="pill p-mute">{ __( 'Page', 'bookalia' ) }</span>
										</Row>
									) ) }
									{ found.customers.map( ( c ) => (
										<Row key={ 'c' + c.id } tile="#BE185D" ini={ initials( c.name ) } label={ c.name } sub={ c.sub } onClick={ pick( () => go( 'customers?id=' + c.id + '&q=' + encodeURIComponent( c.name ) ) ) }>
											<span className="pill p-mute">{ term( 'customer', 'singular', true ) }</span>
										</Row>
									) ) }
									{ found.bookings.map( ( b ) => (
										<Row key={ 'b' + b.id } tile="#5B4BF5" icon="cal" label={ b.customer + ' · ' + b.service } sub={ b.code + ' · ' + dayLabel( b.date, todayIso() ) + ' ' + fm( b.time ) } onClick={ pick( () => setBellBooking( b.id ) ) }>
											<span className="pill p-mute">{ term( 'booking', 'singular', true ) }</span>
										</Row>
									) ) }
									{ found.services.map( ( v ) => (
										<Row key={ 's' + v.id } tile="#2563EB" icon="tag" label={ v.name } sub={ sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), v.length ) } onClick={ pick( () => go( 'services' ) ) }>
											<span className="pill p-mute">{ term( 'service', 'singular', true ) }</span>
										</Row>
									) ) }
									{ setHits.map( ( x ) => (
										<Row key={ 'st' + x.id } tile="#5F6079" icon={ x.icon || 'gear' } label={ x.name } sub={ x.group + ' · ' + x.help } onClick={ pick( () => go( 'settings?s=' + x.id ) ) }>
											<span className="pill p-mute">{ __( 'Setting', 'bookalia' ) }</span>
										</Row>
									) ) }
									{ count === 0 && ! found.busy && (
										<EmptyState
											compact
											pose="search"
											className="search-empty"
											title={ __( 'Nothing found', 'bookalia' ) }
											text={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Try another name, %s or setting, like "reminder", or ask the assistant.', 'bookalia' ), term( 'service' ) ) }
										/>
									) }
									<button type="button" className="prow" onClick={ () => {
										setQ( '' );
										goClose( 'assistant' )();
									} }>
										<span className="orb" style={ { width: 32, height: 32 } }></span>
										<span className="g">
											<b>{ __( 'Ask the assistant', 'bookalia' ) }</b>
											<small>"{ q }"</small>
										</span>
									</button>
								</Fragment>
							) : (
								<Fragment>
									<div className="ph0">
										<b>{ __( 'Quick actions', 'bookalia' ) }</b>
									</div>
									{ quickActs.map( ( a ) => (
										<Row key={ a[ 0 ] } label={ a[ 0 ] } sub={ a[ 1 ] } icon={ a[ 2 ] } tile={ a[ 3 ] } onClick={ a[ 4 ] } />
									) ) }
								</Fragment>
							) }
						</div>
					) }
				</div>
				<button type="button" className="pillbtn pdate hide-m" onClick={ () => go( 'calendar' ) }>
					<Icon d="cal" size={ 16 } width={ 2 } />
					<span className="pl">{ todayText( { weekday: 'short', day: 'numeric', month: 'short' } ) }</span>
				</button>
				{ /* Add-ons can add small buttons here, next to the date, with bookalia.admin.topBarPills. */ }
				{ applyFilters( 'bookalia.admin.topBarPills', null, { go, flash, boot } ) }
				<div className="tseg hide-m" role="group" aria-label={ __( 'Theme', 'bookalia' ) }>
					<button type="button" className={ dark ? '' : 'on' } onClick={ () => setDark( false ) } aria-label={ __( 'Light mode', 'bookalia' ) } aria-pressed={ ! dark }>
						<Icon d="sun" size={ 17 } width={ 2 } />
					</button>
					<button type="button" className={ dark ? 'on' : '' } onClick={ () => setDark( true ) } aria-label={ __( 'Dark mode', 'bookalia' ) } aria-pressed={ dark }>
						<Icon d="moon" size={ 16 } width={ 2 } />
					</button>
				</div>
				<div style={ { position: 'relative' } } className="hide-m">
					<button type="button" className="hb" onClick={ toggle( 'add' ) } aria-label={ __( 'Quick add', 'bookalia' ) } aria-expanded={ pop === 'add' }>
						<Icon d="plus" size={ 20 } width={ 2.2 } />
					</button>
					{ pop === 'add' && (
						<div className="pop r addpop" aria-label={ __( 'Quick add', 'bookalia' ) }>
							<div className="ph0">
								<b>{ __( 'Create', 'bookalia' ) }</b>
							</div>
							<div className="addgrid">
								{ addMenu.map( ( a ) => (
									<button type="button" key={ a[ 4 ] } className="prow addit" onClick={ () => openDrawer( a[ 4 ] ) }>
										<span className="tile" style={ tileFor( a[ 3 ] ) }>
											<Icon d={ a[ 2 ] } size={ 17 } width={ 2.1 } />
										</span>
										<span className="g">
											<b>{ a[ 0 ] }</b>
											<small>{ a[ 1 ] }</small>
										</span>
									</button>
								) ) }
							</div>
						</div>
					) }
				</div>
				<div style={ { position: 'relative' } } className="hide-m">
					<button type="button" className="hb" onClick={ toggle( 'help' ) } aria-label={ __( 'Help', 'bookalia' ) } aria-expanded={ pop === 'help' }>
						<Icon d="help" size={ 20 } width={ 2 } />
					</button>
					{ pop === 'help' && (
						<div className="pop r helppop" aria-label={ __( 'Help', 'bookalia' ) }>
							<div className="ph0">
								<b>{ __( 'Help and support', 'bookalia' ) }</b>
							</div>
							{ helpItems.map( ( h ) => {
								const inner = (
									<Fragment>
										<span className="tile" style={ tileFor( '#5B4BF5' ) }>
											<Icon d={ h[ 2 ] } size={ 17 } width={ 2.1 } />
										</span>
										<span className="g">
											<b>{ h[ 0 ] }</b>
											<small>{ h[ 1 ] }</small>
										</span>
										{ 'string' === typeof h[ 3 ] && <Icon d="link" size={ 14 } width={ 2 } className="muted" /> }
									</Fragment>
								);
								return 'string' === typeof h[ 3 ] ? (
									<a key={ h[ 0 ] } className="prow addit" href={ h[ 3 ] } target="_blank" rel="noopener noreferrer" onClick={ close }>
										{ inner }
									</a>
								) : (
									<button key={ h[ 0 ] } type="button" className="prow addit" onClick={ h[ 3 ] }>
										{ inner }
									</button>
								);
							} ) }
						</div>
					) }
				</div>
				<div style={ { position: 'relative' } }>
					<button type="button" className="hb" onClick={ toggle( 'notif' ) } aria-label={ alerts.unread ? sprintf( /* translators: %d: new notifications. */ _n( 'Notifications, %d new', 'Notifications, %d new', alerts.unread, 'bookalia' ), alerts.unread ) : __( 'Notifications', 'bookalia' ) } aria-expanded={ pop === 'notif' }>
						<Icon d="bell" size={ 20 } />
						{ alerts.unread + ( alerts.notes || [] ).length > 0 && <span className="bd">{ alerts.unread + ( alerts.notes || [] ).length > 9 ? '9+' : alerts.unread + ( alerts.notes || [] ).length }</span> }
					</button>
					{ pop === 'notif' && (
						<div className="pop r" style={ { width: 'min(340px, calc(100vw - 24px))', maxHeight: 'min(70vh, 520px)', overflowY: 'auto' } } aria-label={ __( 'Notifications', 'bookalia' ) }>
							<div className="ph0">
								<b>{ __( 'Notifications', 'bookalia' ) }</b>
								{ alerts.unread > 0 && (
									<button type="button" className="btn sm gh" onClick={ markSeen }>
										{ __( 'Mark all as read', 'bookalia' ) }
									</button>
								) }
							</div>
							{ alerts.pop && alerts.pop.on && alerts.pop.sound && (
								<div className="prow" data-alert-sound="">
									<span className="ico" style={ { background: 'color-mix(in srgb, var(--ac, #F26B1D) 14%, transparent)', color: 'var(--ac, #F26B1D)' } } aria-hidden="true">
										<Icon d="bell" size={ 15 } />
									</span>
									<span className="g">
										<b>{ __( 'Alert sound', 'bookalia' ) }</b>
										<small>{ __( 'A soft chime when a pop-up alert comes in', 'bookalia' ) }</small>
									</span>
									<Switch on={ ! alerts.pop.muted } onClick={ () => setMuted( ! alerts.pop.muted ) } label={ __( 'Alert sound', 'bookalia' ) } />
								</div>
							) }
							{ /* Notes from add-ons stay at the top until they are fixed. */ }
							{ ( alerts.notes || [] ).map( ( n ) => (
								<button
									key={ n.id }
									type="button"
									className="prow"
									data-alert-note={ n.id }
									onClick={ () => {
										close();
										if ( n.href ) {
											window.location.hash = n.href;
										}
									} }
								>
									<span className="ico" style={ { background: ( 'warn' === n.tone ? '#D97706' : '#2563EB' ) + '22', color: 'warn' === n.tone ? '#D97706' : '#2563EB' } }>
										!
									</span>
									<span className="g">
										<b>{ n.title }</b>
										{ n.text && <small>{ n.text }</small> }
									</span>
								</button>
							) ) }
							{ ! alerts.items.length && ! ( alerts.notes || [] ).length && <p className="muted" style={ { padding: '6px 10px', margin: 0 } }>{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Nothing new. New %s, changes and payments show here.', 'bookalia' ), term( 'booking', 'plural' ) ) }</p> }
							{ alerts.items.map( ( n ) => {
								// Alerts from add-ons that are not about one booking open their alert details.
								if ( 'alert' === n.kind ) {
									return (
										<button
											key={ 'a' + n.id }
											type="button"
											className="prow"
											data-alert-item={ n.type }
											onClick={ () => {
												close();
												window.dispatchEvent( new window.CustomEvent( 'bookalia:alert-open', { detail: { id: n.id } } ) );
											} }
										>
											<span className="ico" style={ { background: n.color + '22', color: n.color } } aria-hidden="true">
												<Icon d={ n.icon || 'bell' } size={ 15 } />
											</span>
											<span className="g">
												<b>{ n.title }</b>
												{ ( n.lines || [] ).map( ( l, i ) => (
													<small key={ i }>{ l }</small>
												) ) }
											</span>
											{ n.unread && <span className="dotu"></span> }
										</button>
									);
								}
								const t = activityText( n );
								return (
									<button
										key={ n.id }
										type="button"
										className="prow"
										onClick={ () => {
											close();
											setBellBooking( n.booking );
										} }
									>
										<span className="ico" style={ { background: t[ 2 ] + '22', color: t[ 2 ] } } aria-hidden="true">
											<Icon d={ activityIcon( n ) } size={ 16 } width={ 2.1 } />
										</span>
										<span className="g">
											<b>{ t[ 1 ] }</b>
											<small>{ n.service }</small>
											<small>{ dayLabel( n.date, todayIso() ) + ', ' + fm( n.time ) }</small>
										</span>
										{ n.unread && <span className="dotu"></span> }
									</button>
								);
							} ) }
						</div>
					) }
				</div>
				{ /* Add-ons can add a chat button here with bookalia.admin.chatButton. */ }
				{ applyFilters( 'bookalia.admin.chatButton', null, { toggleChat, boot } ) }
				<button type="button" className="aib" onClick={ () => go( 'assistant' ) } aria-label={ __( 'Open AI assistant', 'bookalia' ) }>
					<Icon d="spark1" size={ 20 } width={ 2 } />
				</button>
				<div style={ { position: 'relative' } }>
					<button type="button" className="me" onClick={ toggle( 'profile' ) } aria-label={ __( 'Your account', 'bookalia' ) } aria-expanded={ pop === 'profile' }>
						{ boot.initials }
					</button>
					{ pop === 'profile' && (
						<div className="pop r" style={ { width: 'min(310px, calc(100vw - 24px))' } } aria-label={ __( 'Your account', 'bookalia' ) }>
							<div style={ { display: 'flex', gap: 12, alignItems: 'center', padding: 10 } }>
								<span className="me" style={ { width: 48, height: 48 } }>
									{ boot.initials }
								</span>
								<div style={ { minWidth: 0 } }>
									<b style={ { display: 'block' } }>{ boot.userName }</b>
									<span className="muted" style={ { fontSize: 12, overflowWrap: 'anywhere' } }>
										{ boot.email }
									</span>
								</div>
							</div>
							<div className="sep"></div>
							<div className="pref">
								<span>{ __( 'Dark mode', 'bookalia' ) }</span>
								<button type="button" className={ 'sw' + ( dark ? ' on' : '' ) } onClick={ () => setDark( ! dark ) } aria-pressed={ dark } aria-label={ __( 'Dark mode', 'bookalia' ) }></button>
							</div>
							<div className="mylook" role="group" aria-labelledby="mylook-h">
								<span id="mylook-h" className="mylook-h">
									{ __( 'My colour', 'bookalia' ) }
									<small className="muted">{ __( 'Only you see it', 'bookalia' ) }</small>
								</span>
								<div className="mylook-sw">
									<button
										type="button"
										className={ 'mysw biz' + ( ! myAccent ? ' on' : '' ) }
										style={ { '--sw': businessAccent || '#F26B1D' } }
										aria-pressed={ ! myAccent }
										aria-label={ __( 'Business colour', 'bookalia' ) }
										title={ __( 'Business colour', 'bookalia' ) }
										onClick={ () => setMyAccent( '' ) }
									></button>
									{ MY_COLOURS.filter( ( c ) => c.toLowerCase() !== String( businessAccent ).toLowerCase() ).map( ( c ) => (
										<button
											key={ c }
											type="button"
											className={ 'mysw' + ( myAccent.toLowerCase() === c.toLowerCase() ? ' on' : '' ) }
											style={ { '--sw': c } }
											aria-pressed={ myAccent.toLowerCase() === c.toLowerCase() }
											aria-label={ sprintf( /* translators: %s: colour code. */ __( 'Use colour %s', 'bookalia' ), c ) }
											title={ c }
											onClick={ () => setMyAccent( c ) }
										></button>
									) ) }
									<label className={ 'mysw pick' + ( myAccent && MY_COLOURS.every( ( c ) => c.toLowerCase() !== myAccent.toLowerCase() ) ? ' on' : '' ) } title={ __( 'Pick any colour', 'bookalia' ) } style={ myAccent ? { '--sw': myAccent } : undefined }>
										<input type="color" value={ myAccent || businessAccent || '#F26B1D' } aria-label={ __( 'Pick any colour', 'bookalia' ) } onChange={ ( e ) => setMyAccent( e.target.value ) } />
										<Icon d="plus" size={ 14 } width={ 2.4 } />
									</label>
								</div>
							</div>
							<div className="pref hide-m">
								<span>{ __( 'Compact sidebar', 'bookalia' ) }</span>
								<button type="button" className={ 'sw' + ( mini ? ' on' : '' ) } onClick={ toggleMini } aria-pressed={ mini } aria-label={ __( 'Compact sidebar', 'bookalia' ) }></button>
							</div>
							{ /* Add-ons can add rows to this menu with bookalia.admin.profileMenu. */ }
							{ applyFilters( 'bookalia.admin.profileMenu', null, { go, flash, boot } ) }
							<div className="sep"></div>
							<Row label={ __( 'My profile and hours', 'bookalia' ) } onClick={ goClose( 'staff' ) } />
							{ hasScreen( 'devicealerts' ) && <Row label={ __( 'Notifications on this device', 'bookalia' ) } onClick={ goClose( 'devicealerts' ) } /> }
							<Row label={ __( 'Business settings', 'bookalia' ) } onClick={ goClose( 'settings' ) } />
							<div className="sep"></div>
							<a className="prow" href={ boot.adminUrl }>
								<span className="g">
									<b>{ __( 'Back to WordPress', 'bookalia' ) }</b>
								</span>
							</a>
							<a className="prow" href={ boot.logoutUrl }>
								<span className="g">
									<b style={ { color: '#E5484D' } }>{ __( 'Log out', 'bookalia' ) }</b>
								</span>
							</a>
						</div>
					) }
				</div>
			</header>
			{ pop && <button type="button" className="popscrim" onClick={ close } aria-label={ __( 'Close menu', 'bookalia' ) }></button> }
			{ bellBooking && <BellBooking id={ bellBooking } onClose={ () => setBellBooking( null ) } flash={ flash } /> }
		</Fragment>
	);
}
