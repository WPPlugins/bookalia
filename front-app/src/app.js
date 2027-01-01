/**
 * The customers' app on the website: the install offer (Android and desktop Chrome), the
 * manifest and home screen icon, and app notifications (reminders) on this device. Nothing is
 * sent to a push service before the customer taps "Turn on reminders" and allows notifications.
 */
import { api, front } from './util';

const FLAG = 'bookalia_site_push';
let offer = null;
const listeners = new Set();

const cfg = () => front().app || {};

// Android and desktop Chrome offer an install; keep it for the "Install the app" button.
window.addEventListener( 'beforeinstallprompt', ( e ) => {
	e.preventDefault();
	offer = e;
	listeners.forEach( ( fn ) => fn( offer ) );
} );
window.addEventListener( 'appinstalled', () => {
	offer = null;
	listeners.forEach( ( fn ) => fn( null ) );
} );

export const installOffer = () => offer;
export function onInstallOffer( fn ) {
	listeners.add( fn );
	return () => listeners.delete( fn );
}

// Open as the installed app (home screen).
export function isStandalone() {
	return ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || true === window.navigator.standalone;
}

export function isIOS() {
	const ua = window.navigator.userAgent;
	return /iPhone|iPad|iPod/.test( ua ) || ( /Macintosh/.test( ua ) && window.navigator.maxTouchPoints > 1 );
}

export function pushSupported() {
	const nav = window.navigator;
	return !! ( window.isSecureContext && nav.serviceWorker && window.PushManager && window.Notification );
}

// Link the manifest and home screen icon once, unless the theme already has a manifest.
export function linkManifest() {
	const app = cfg();
	if ( ! app.manifest || document.querySelector( 'link[rel="manifest"]' ) ) {
		return;
	}
	const add = ( tag, attrs ) => {
		const el = document.createElement( tag );
		Object.keys( attrs ).forEach( ( k ) => el.setAttribute( k, attrs[ k ] ) );
		document.head.appendChild( el );
	};
	add( 'link', { rel: 'manifest', href: app.manifest } );
	if ( app.icon && ! document.querySelector( 'link[rel="apple-touch-icon"]' ) ) {
		add( 'link', { rel: 'apple-touch-icon', href: app.icon } );
	}
	add( 'meta', { name: 'apple-mobile-web-app-capable', content: 'yes' } );
	if ( app.name ) {
		add( 'meta', { name: 'apple-mobile-web-app-title', content: app.name } );
	}
}

export function remindersOnHere() {
	try {
		return '1' === window.localStorage.getItem( FLAG );
	} catch ( e ) {
		return false;
	}
}

function remember( on ) {
	try {
		window.localStorage.setItem( FLAG, on ? '1' : '0' );
	} catch ( e ) {}
}

function keyBytes( text ) {
	const b64 = ( text + '==='.slice( ( text.length + 3 ) % 4 ) ).replace( /-/g, '+' ).replace( /_/g, '/' );
	const raw = window.atob( b64 );
	const out = new Uint8Array( raw.length );
	for ( let i = 0; i < raw.length; i++ ) {
		out[ i ] = raw.charCodeAt( i );
	}
	return out;
}

// Register the worker for the account page and wait until it runs.
async function registration() {
	const app = cfg();
	const reg = await window.navigator.serviceWorker.register( app.worker, { scope: app.scope } );
	if ( reg.active ) {
		return reg;
	}
	const sw = reg.installing || reg.waiting;
	await new Promise( ( resolve ) => {
		if ( ! sw ) {
			resolve();
			return;
		}
		sw.addEventListener( 'statechange', () => 'activated' === sw.state && resolve() );
		window.setTimeout( resolve, 8000 );
	} );
	return reg;
}

/**
 * Turn on reminders on this device. Runs from a tap (iPhone needs that).
 *
 * @param {Object} who { id, token } from a booking link, or {} for the signed in customer.
 * @return {Promise<void>}
 */
export async function turnOnReminders( who ) {
	const asked = await window.Notification.requestPermission();
	if ( 'granted' !== asked ) {
		const err = new Error( 'blocked' );
		err.code = 'blocked';
		throw err;
	}
	const reg = await registration();
	let sub = await reg.pushManager.getSubscription();
	if ( ! sub ) {
		sub = await reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: keyBytes( cfg().key ) } );
	}
	const json = sub.toJSON();
	const data = { endpoint: json.endpoint, keys: json.keys, device: isIOS() ? 'iPhone' : 'Phone' };
	if ( who && who.id ) {
		await api( 'public/push/subscribe', { method: 'POST', data: Object.assign( data, { id: who.id, token: who.token } ) } );
	} else {
		await api( 'portal/push/subscribe', { method: 'POST', data, auth: true } );
	}
	remember( true );
}

// Turn reminders off on this device.
export async function turnOffReminders() {
	const app = cfg();
	const reg = pushSupported() ? await window.navigator.serviceWorker.getRegistration( app.scope ) : null;
	const sub = reg ? await reg.pushManager.getSubscription() : null;
	if ( sub ) {
		await api( 'public/push/unsubscribe', { method: 'POST', data: { endpoint: sub.endpoint } } ).catch( () => {} );
		await sub.unsubscribe().catch( () => {} );
	}
	remember( false );
}
