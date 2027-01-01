/**
 * The phone app: registers the service worker for the Bookalia admin page only, and keeps the
 * browser's install offer (Android and desktop Chrome) so the help card can show an Install button.
 */
import { listenForTaps } from './push';

let offer = null;
const listeners = new Set();

export function startWebApp( boot ) {
	const app = ( boot && boot.app ) || {};
	if ( ! app.worker || ! app.scope || ! ( 'serviceWorker' in window.navigator ) || ! window.isSecureContext ) {
		return;
	}
	window.addEventListener( 'beforeinstallprompt', ( e ) => {
		e.preventDefault();
		offer = e;
		listeners.forEach( ( fn ) => fn( offer ) );
	} );
	window.addEventListener( 'appinstalled', () => {
		offer = null;
		listeners.forEach( ( fn ) => fn( null ) );
	} );
	window.navigator.serviceWorker.register( app.worker, { scope: app.scope } ).catch( () => {} );
	listenForTaps();
}

// The saved install offer, or null. fn is called when it changes; the return value stops that.
export function onInstallOffer( fn ) {
	listeners.add( fn );
	return () => listeners.delete( fn );
}

export function installOffer() {
	return offer;
}

// Whether Bookalia is open as the installed app.
export function isInstalled() {
	return ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || window.navigator.standalone === true;
}
