/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The Bookalia admin shell. Screens are empty until their own steps fill them.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SCREENS } from './screens';
import useRoute from './useRoute';
import Sidebar from './shell/Sidebar';
import TopBar from './shell/TopBar';
import PageHeader from './shell/PageHeader';
import Drawer, { Section } from './shell/Drawer';
import { ExportHost } from './export/ExportDialog';
import BottomBar from './shell/BottomBar';
import Chat from './shell/Chat';
import LiveAlerts from './shell/LiveAlerts';
import { ToastProvider, useToast } from './shell/Toast';
import Empty from './screens/Empty';
import More from './screens/More';
import SetupWizard from './screens/SetupWizard';
import { VIEWS, DRAWERS, can } from './screens/registry';
import { Mark, accentVars } from './look';
import { term } from './term';
import api from './api';
import { todayText } from './locale';
import { partOfDay } from './screens/dashboard/Hello';

// Small per-browser memory for the theme and the compact sidebar. Moves to user settings later.
const remember = ( key, fallback ) => {
	try {
		const v = window.localStorage.getItem( 'bookalia_' + key );
		return v === null ? fallback : v === '1';
	} catch ( e ) {
		return fallback;
	}
};
const store = ( key, on ) => {
	try {
		window.localStorage.setItem( 'bookalia_' + key, on ? '1' : '0' );
	} catch ( e ) {}
};

const NEW_BOOKING_STEPS = [
	term( 'customer', 'singular', true ),
	sprintf( /* translators: %s: business word, like service or client. */ __( '%s and extras', 'bookalia' ), term( 'service', 'singular', true ) ),
	term( 'staff', 'singular', true ),
	__( 'Date and time', 'bookalia' ),
	__( 'Status and notes', 'bookalia' ),
	__( 'Payment', 'bookalia' ),
];

function Shell( { boot } ) {
	const flash = useToast();
	const [ screen, go ] = useRoute();
	const [ mini, setMini ] = useState( () => remember( 'mini', false ) );
	// The business look (boot.look already has the person's colour on top, so take the business one back).
	const [ look, setLookState ] = useState( () => Object.assign( {}, boot.look || {}, boot.siteAccent ? { accent: boot.siteAccent } : {} ) );
	// Each person's own colour and mode (My look); empty follows the business look.
	const [ mine, setMine ] = useState( boot.myLook || {} );
	const [ dark, setDarkState ] = useState( () => ( boot.myLook && boot.myLook.theme ? 'dark' === boot.myLook.theme : remember( 'dark', !! boot.look && 'dark' === boot.look.theme ) ) );
	const [ navOpen, setNavOpen ] = useState( {} );
	const [ pop, setPop ] = useState( null );
	const [ q, setQ ] = useState( '' );
	const [ scope, setScope ] = useState( 0 );
	const [ drawer, setDrawer ] = useState( null );
	const [ drawerItem, setDrawerItem ] = useState( null );
	const [ stamp, setStamp ] = useState( 0 );
	const [ chatOpen, setChatOpen ] = useState( false );
	// Setup opens on new sites, and from any link with ?setup=1 in the address (Help, the dashboard).
	const askSetup = () => /[?&]setup=1\b/.test( window.location.hash );
	const [ wizard, setWizard ] = useState( () => !! boot.setupNeeded || ( askSetup() && can( 'settings', 'edit' ) ) );
	useEffect( () => {
		const onHash = () => {
			if ( askSetup() && can( 'settings', 'edit' ) ) {
				setWizard( true );
			}
			// Links with ?new=1 (the WordPress top bar) open the New booking drawer.
			if ( /[?&]new=1\b/.test( window.location.hash ) ) {
				window.history.replaceState( null, '', window.location.hash.replace( /([?&])new=1\b&?/, '$1' ).replace( /[?&]$/, '' ) );
				if ( can( 'bookings', 'add' ) ) {
					setDrawerItem( null );
					setDrawer( 'newBooking' );
				}
			}
		};
		onHash();
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const name = boot.firstName || boot.userName || '';
	// The same greeting as the Dashboard banner, from the viewer's own clock, so the two always agree.
	const partNow = partOfDay( new Date().getHours() );
	/* translators: 1: Good morning or similar, 2: first name. */
	const greeting = name ? sprintf( __( '%1$s, %2$s', 'bookalia' ), partNow, name ) : partNow;

	const titleOf = ( k ) => ( k === 'dashboard' ? __( 'Dashboard', 'bookalia' ) : SCREENS[ k ].title );
	const cfg = SCREENS[ screen ];
	// The Dashboard's banner says hello with the date, so the page header just names the page.
	const title = screen === 'dashboard' ? __( 'Dashboard', 'bookalia' ) : cfg.title;
	let help = cfg.help;
	if ( screen === 'dashboard' ) {
		help = boot.siteName;
	} else if ( screen === 'payments' ) {
		help = sprintf( /* translators: %s: month and year. */ __( '%s · every payment received', 'bookalia' ), todayText( { month: 'long', year: 'numeric' } ) );
	}

	const toggleMini = () => {
		setMini( ! mini );
		store( 'mini', ! mini );
		setPop( null );
	};
	const setDark = ( on ) => {
		setDarkState( on );
		store( 'dark', on );
	};
	// The person switched light or dark: keep it for them on every device.
	const pickDark = ( on ) => {
		setDark( on );
		setMine( ( m ) => Object.assign( {}, m, { theme: on ? 'dark' : 'light' } ) );
		api( 'me/look', { method: 'PUT', data: { theme: on ? 'dark' : 'light' } } ).catch( () => {} );
	};
	// The person picked their own accent colour, or '' for the business colour.
	// Saved a moment after the last change, so dragging the colour picker sends one request.
	const accentTimer = useRef( 0 );
	const pickAccent = ( hex ) => {
		setMine( ( m ) => Object.assign( {}, m, { accent: hex } ) );
		window.clearTimeout( accentTimer.current );
		accentTimer.current = window.setTimeout( () => {
			api( 'me/look', { method: 'PUT', data: { accent: hex } } ).catch( ( e ) => flash( e.message ) );
		}, 400 );
	};
	const accent = mine.accent || look.accent;
	const goTo = ( k ) => {
		setPop( null );
		setChatOpen( false );
		go( k );
	};
	// Two kinds of drawers: a screen that draws its own (VIEWS[kind].ownsDrawer) is opened
	// first and draws it itself; a drawer in DRAWERS is drawn here with the item to edit.
	const openDrawer = ( kind, item = null ) => {
		setPop( null );
		setChatOpen( false );
		setDrawerItem( item );
		if ( VIEWS[ kind ] && VIEWS[ kind ].ownsDrawer && kind !== screen ) {
			go( kind );
		}
		setDrawer( kind );
	};
	const closeDrawer = () => setDrawer( null );
	const ownDrawer = !! ( drawer && VIEWS[ drawer ] && VIEWS[ drawer ].ownsDrawer );
	const toggleChat = () => {
		setPop( null );
		setChatOpen( ! chatOpen );
	};

	// A saved look (Settings, Look or the setup) changes the shell straight away.
	useEffect( () => {
		const onLook = ( e ) => {
			const next = e.detail || {};
			setLookState( next );
			// The business look only changes the mode for people who did not pick their own.
			if ( next.theme && ! ( boot.myLook && boot.myLook.theme ) ) {
				setDark( 'dark' === next.theme );
			}
		};
		window.addEventListener( 'bookalia:look', onLook );
		return () => window.removeEventListener( 'bookalia:look', onLook );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				setPop( null );
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [] );

	useEffect( () => {
		document.title = title + ' ‹ ' + __( 'Bookalia', 'bookalia' );
		window.scrollTo( 0, 0 );
	}, [ screen ] ); // eslint-disable-line react-hooks/exhaustive-deps

	let drawerEl = null;
	if ( drawer && ! ownDrawer && DRAWERS[ drawer ] ) {
		const close = () => setDrawer( null );
		const done = ( to ) => {
			setDrawer( null );
			setStamp( stamp + 1 );
			if ( to && to !== screen ) {
				goTo( to );
			}
		};
		drawerEl = createElement( DRAWERS[ drawer ], { key: drawer + ( drawerItem && drawerItem.id ), item: drawerItem, close, done, flash, go: goTo, boot } );
	} else if ( drawer && ! ownDrawer ) {
		const close = () => setDrawer( null );
		const isNew = drawer === 'newBooking';
		drawerEl = (
			<Drawer
				title={ isNew ? sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ) : SCREENS[ drawer ].addLabel }
				help={ isNew ? __( 'Fill in the steps. Free times update as you go.', 'bookalia' ) : '' }
				wide={ isNew }
				onClose={ close }
				footer={
					<Fragment>
						<button type="button" className="btn" onClick={ close }>
							{ __( 'Cancel', 'bookalia' ) }
						</button>
						<button type="button" className="btn dk" disabled>
							{ isNew ? sprintf( /* translators: %s: business word, like service or client. */ __( 'Create %s', 'bookalia' ), term( 'booking' ) ) : __( 'Save', 'bookalia' ) }
						</button>
					</Fragment>
				}
			>
				{ isNew ? (
					NEW_BOOKING_STEPS.map( ( s, i ) => <Section key={ s } n={ i + 1 } title={ s } /> )
				) : (
					<Section n={ 1 } title={ __( 'Basics', 'bookalia' ) } />
				) }
			</Drawer>
		);
	}

	return (
		<div className={ 'bk' + ( dark ? ' dark' : '' ) + ( false === look.motion ? ' still' : ' moving' ) } style={ accent ? accentVars( accent ) : undefined }>
			<div className="bg" aria-hidden="true"></div>
			<Sidebar
				screen={ screen }
				go={ goTo }
				mini={ mini }
				toggleMini={ toggleMini }
				navOpen={ navOpen }
				setNavOpen={ setNavOpen }
				greeting={ greeting }
				siteName={ boot.siteName }
				mark={ <Mark look={ look } /> }
				chatOpen={ chatOpen }
				toggleChat={ toggleChat }
				openNew={ () => openDrawer( 'newBooking' ) }
				flash={ flash }
			/>
			<div className="main">
				<TopBar
					boot={ boot }
					mark={ <Mark look={ look } size={ 17 } className="mlogo bizav" /> }
					go={ goTo }
					pop={ pop }
					setPop={ setPop }
					dark={ dark }
					setDark={ pickDark }
					myAccent={ mine.accent || '' }
					businessAccent={ look.accent || '' }
					setMyAccent={ pickAccent }
					mini={ mini }
					toggleMini={ toggleMini }
					q={ q }
					setQ={ setQ }
					scope={ scope }
					setScope={ setScope }
					openDrawer={ openDrawer }
					toggleChat={ toggleChat }
					flash={ flash }
					titleOf={ titleOf }
					openWizard={ () => {
						setPop( null );
						setWizard( true );
					} }
				/>
				<main className="content" data-screen={ screen }>
					<PageHeader key={ screen } screen={ screen } cfg={ cfg } title={ title } help={ help } openDrawer={ openDrawer } flash={ flash } noToolbar={ !! VIEWS[ screen ] } />
					{ screen === 'more' && <More go={ goTo } /> }
					{ screen !== 'more' && VIEWS[ screen ] && createElement( VIEWS[ screen ], { screen, cfg, openDrawer, flash, go: goTo, boot, stamp, drawer: ownDrawer ? drawer : null, closeDrawer } ) }
					{ screen !== 'more' && ! VIEWS[ screen ] && <Empty title={ titleOf( screen ) } help={ help } /> }
				</main>
			</div>
			{ /* No + on the assistant screen: it would sit on the chat's send button. */ }
			<BottomBar
				screen={ screen }
				go={ goTo }
				fabLabel={ cfg.addLabel || sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ) }
				onFab={ 'assistant' !== screen && ( cfg.addLabel || can( 'bookings', 'add' ) ) ? () => openDrawer( cfg.addLabel ? screen : 'newBooking' ) : null }
			/>
			{ chatOpen && <Chat onClose={ () => setChatOpen( false ) } /> }
			<LiveAlerts go={ goTo } />
			{ drawerEl }
			<ExportHost flash={ flash } />
			{ wizard && (
				<SetupWizard
					boot={ boot }
					flash={ flash }
					go={ goTo }
					onClose={ () => {
						setWizard( false );
						if ( askSetup() ) {
							window.history.replaceState( null, '', window.location.hash.replace( /([?&])setup=1\b&?/, '$1' ).replace( /[?&]$/, '' ) );
						}
						setStamp( stamp + 1 );
					} }
				/>
			) }
		</div>
	);
}

export default function App( { boot } ) {
	return (
		<ToastProvider>
			<Shell boot={ boot } />
		</ToastProvider>
	);
}
