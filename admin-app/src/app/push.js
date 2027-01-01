/**
 * Web Push on this device: turn notifications on or off, and open the right screen when one is
 * tapped. Nothing is sent before the person turns them on here; that is the opt-in for the
 * browser's push service (Google, Apple or Mozilla).
 */
import api from '../api';
import { isInstalled } from './install';

const FLAG = 'bookalia_push_on';

// Whether this browser can get push messages at all.
export function pushSupported() {
	const nav = window.navigator;
	return !! ( window.isSecureContext && nav.serviceWorker && window.PushManager && window.Notification );
}

// iPhone and iPad (iPads also say Macintosh, but they have touch).
export function isIOS() {
	const nav = window.navigator;
	return /iPhone|iPad|iPod/.test( nav.userAgent ) || ( /Macintosh/.test( nav.userAgent ) && nav.maxTouchPoints > 1 );
}

// On iPhone, notifications only work in the app added to the home screen (iOS 16.4 and later).
export function needsHomeScreen() {
	return isIOS() && ! isInstalled();
}

export function permission() {
	return window.Notification ? window.Notification.permission : 'denied';
}

// A short name for this device, like "iPhone, Safari" or "Mac, Chrome".
export function deviceName() {
	const ua = window.navigator.userAgent;
	let os = 'Windows';
	if ( /iPhone/.test( ua ) ) {
		os = 'iPhone';
	} else if ( /iPad/.test( ua ) || ( /Macintosh/.test( ua ) && window.navigator.maxTouchPoints > 1 ) ) {
		os = 'iPad';
	} else if ( /Android/.test( ua ) ) {
		os = 'Android';
	} else if ( /Macintosh/.test( ua ) ) {
		os = 'Mac';
	} else if ( /Linux/.test( ua ) ) {
		os = 'Linux';
	}
	let browser = 'Chrome';
	if ( /Edg\//.test( ua ) ) {
		browser = 'Edge';
	} else if ( /Firefox\//.test( ua ) ) {
		browser = 'Firefox';
	} else if ( /OPR\//.test( ua ) ) {
		browser = 'Opera';
	} else if ( /SamsungBrowser/.test( ua ) ) {
		browser = 'Samsung Internet';
	} else if ( /Safari\//.test( ua ) && ! /Chrome\/|CriOS/.test( ua ) ) {
		browser = 'Safari';
	}
	return isInstalled() ? os + ', app' : os + ', ' + browser;
}

// Base64url text to the bytes pushManager.subscribe needs.
function keyBytes( text ) {
	const b64 = ( text + '==='.slice( ( text.length + 3 ) % 4 ) ).replace( /-/g, '+' ).replace( /_/g, '/' );
	const raw = window.atob( b64 );
	const out = new Uint8Array( raw.length );
	for ( let i = 0; i < raw.length; i++ ) {
		out[ i ] = raw.charCodeAt( i );
	}
	return out;
}

// The service worker for the Bookalia page. Waits a little for it to start.
function registration() {
	if ( ! pushSupported() ) {
		return Promise.resolve( null );
	}
	return Promise.race( [ window.navigator.serviceWorker.ready, new Promise( ( r ) => window.setTimeout( () => r( null ), 8000 ) ) ] );
}

// The browser's subscription for this device, or null.
export async function currentSubscription() {
	const reg = await registration();
	return reg && reg.pushManager ? reg.pushManager.getSubscription() : null;
}

// SHA-256 of the push address, to find this device in the list without sending the address.
export async function endpointHash( sub ) {
	if ( ! sub || ! window.crypto || ! window.crypto.subtle ) {
		return '';
	}
	const buf = await window.crypto.subtle.digest( 'SHA-256', new window.TextEncoder().encode( sub.endpoint ) );
	return Array.from( new Uint8Array( buf ) )
		.map( ( b ) => b.toString( 16 ).padStart( 2, '0' ) )
		.join( '' );
}

function remember( on ) {
	try {
		window.localStorage.setItem( FLAG, on ? '1' : '0' );
	} catch ( e ) {}
}

// Whether push is on for this device (saved after the last change). The tab-only alerts use it to
// stay quiet when push already shows the alert.
export function pushOnHere() {
	try {
		return '1' === window.localStorage.getItem( FLAG );
	} catch ( e ) {
		return false;
	}
}

/**
 * Ask the browser for permission, subscribe and save the device. Must run from a tap (iPhone).
 *
 * @param {string} key The site's public VAPID key.
 * @return {Promise<Object>} The saved device.
 */
export async function turnOn( key ) {
	const asked = await window.Notification.requestPermission();
	if ( 'granted' !== asked ) {
		const err = new Error( 'blocked' );
		err.code = 'blocked';
		throw err;
	}
	const reg = await registration();
	if ( ! reg ) {
		const err = new Error( 'no-worker' );
		err.code = 'no-worker';
		throw err;
	}
	let sub = await reg.pushManager.getSubscription();
	if ( ! sub ) {
		sub = await reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: keyBytes( key ) } );
	}
	const json = sub.toJSON();
	const device = await api( 'push/subscribe', { method: 'POST', data: { endpoint: json.endpoint, keys: json.keys, device: deviceName() } } );
	remember( true );
	return device;
}

// Unsubscribe in the browser and remove the device on the site.
export async function turnOff() {
	const sub = await currentSubscription();
	if ( sub ) {
		await api( 'push/unsubscribe', { method: 'POST', data: { endpoint: sub.endpoint } } ).catch( () => {} );
		await sub.unsubscribe().catch( () => {} );
	}
	remember( false );
}

// A tapped notification while the app is open: show that screen.
export function listenForTaps() {
	if ( ! pushSupported() ) {
		return;
	}
	window.navigator.serviceWorker.addEventListener( 'message', ( e ) => {
		const msg = e.data || {};
		if ( 'bookalia-open' === msg.type && 'string' === typeof msg.url ) {
			const at = msg.url.indexOf( '#' );
			if ( at >= 0 ) {
				window.location.hash = msg.url.slice( at );
			}
		}
		if ( 'bookalia-push' === msg.type ) {
			window.dispatchEvent( new window.CustomEvent( 'bookalia:push', { detail: msg } ) );
		}
	} );
}
