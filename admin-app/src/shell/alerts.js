/**
 * The bell, the sidebar badge and the live pop-up alerts share one small store, loaded from
 * GET alerts?since=. It polls about every 20 seconds while the tab is visible and stops while
 * it is hidden. New pop-up alerts go to useLiveAlerts() listeners once, and the server is told
 * they were shown so a refresh does not show them again. They stay in the bell.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import api from '../api';

const EVERY = 20000;
const LAST_KEY = 'bookalia_alert_last';

let state = {
	pending: 0,
	unread: 0,
	items: [],
	notes: [],
	loaded: false,
	pop: { on: true, sound: true, muted: false },
};
const subs = new Set();
const liveSubs = new Set();
let timer = null;
let since = 0;
let busy = false;

const publish = ( next ) => {
	state = next;
	subs.forEach( ( fn ) => fn( state ) );
};

// The last alert this browser showed, so two open tabs do not both pop the same one.
const readLast = () => {
	try {
		return parseInt( window.localStorage.getItem( LAST_KEY ), 10 ) || 0;
	} catch ( e ) {
		return 0;
	}
};
const writeLast = ( id ) => {
	try {
		if ( id > readLast() ) {
			window.localStorage.setItem( LAST_KEY, String( id ) );
		}
	} catch ( e ) {}
};

const take = ( d ) => {
	const live = ( d.live || [] ).filter(
		( a ) => a.id > Math.max( since, readLast() )
	);
	since = Math.max( since, Number( d.last ) || 0 );
	const next = Object.assign( {}, state, d, { loaded: true } );
	delete next.live;
	delete next.last;
	publish( next );
	if ( live.length ) {
		const max = live[ live.length - 1 ].id;
		writeLast( max );
		api( 'alerts/shown', { method: 'POST', data: { id: max } } ).catch(
			() => {}
		);
		liveSubs.forEach( ( fn ) => fn( live, next.pop || {} ) );
	}
};

export const refreshAlerts = () => {
	if ( busy ) {
		return Promise.resolve();
	}
	busy = true;
	return api( 'alerts', { query: { since } } )
		.then( take )
		.catch( () => {} )
		.then( () => {
			busy = false;
		} );
};

export const markSeen = () => {
	publish(
		Object.assign( {}, state, {
			unread: 0,
			items: state.items.map( ( i ) =>
				Object.assign( {}, i, { unread: false } )
			),
		} )
	);
	return api( 'alerts/seen', { method: 'POST' } )
		.then( ( d ) =>
			publish( Object.assign( {}, state, d, { loaded: true } ) )
		)
		.catch( () => {} );
};

// Turn the alert sound off or on for this person (saved on the server).
export const setMuted = ( muted ) => {
	publish(
		Object.assign( {}, state, {
			pop: Object.assign( {}, state.pop, { muted } ),
		} )
	);
	return api( 'alerts/sound', { method: 'POST', data: { muted } } )
		.then( ( pop ) => publish( Object.assign( {}, state, { pop } ) ) )
		.catch( () => {} );
};

const tick = () => {
	if ( ! document.hidden ) {
		refreshAlerts();
	}
};
const onVisible = () => {
	if ( ! document.hidden ) {
		refreshAlerts();
	}
};

const start = () => {
	if ( timer ) {
		return;
	}
	refreshAlerts();
	timer = window.setInterval( tick, EVERY );
	document.addEventListener( 'visibilitychange', onVisible );
	// A push message came in while the app is open: update now.
	window.addEventListener( 'bookalia:push', refreshAlerts );
};

export function useAlerts() {
	const [ s, set ] = useState( state );
	useEffect( () => {
		subs.add( set );
		set( state );
		start();
		return () => subs.delete( set );
	}, [] );
	return s;
}

// Call handler( alerts, pop ) when new pop-up alerts arrive.
export function useLiveAlerts( handler ) {
	const ref = useRef( handler );
	ref.current = handler;
	useEffect( () => {
		const fn = ( items, pop ) => ref.current( items, pop );
		liveSubs.add( fn );
		start();
		return () => liveSubs.delete( fn );
	}, [] );
}
