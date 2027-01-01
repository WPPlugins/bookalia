import { __ } from '@wordpress/i18n';
/**
 * Talk to the Bookalia REST API (bookalia/v1) with the logged in user's nonce.
 *
 * Usage: api( 'services', { query: { search: 'cut' } } ), api( 'services', { method: 'POST', data } ).
 * Throws an Error whose message is the simple-words message from the server, and whose
 * `fields` holds field errors when the server sends them.
 */
const boot = () => window.bookaliaAdmin || {};

/**
 * Get a fresh REST nonce from WordPress (core admin-ajax action "rest-nonce") when the page
 * has been open so long that the old one ran out, so screens keep working without a reload.
 *
 * @return {Promise<boolean>} Whether a new nonce was set.
 */
let refreshing = null;
export function refreshNonce() {
	if ( ! refreshing ) {
		const ajax = String( boot().ajaxUrl || '' );
		refreshing = window
			.fetch( ajax + ( ajax.indexOf( '?' ) > -1 ? '&' : '?' ) + 'action=rest-nonce', { credentials: 'same-origin' } )
			.then( ( r ) => ( r.ok ? r.text() : '' ) )
			.then( ( t ) => {
				const nonce = String( t || '' ).trim();
				if ( /^[a-f0-9]{10}$/.test( nonce ) ) {
					if ( window.bookaliaAdmin ) {
						window.bookaliaAdmin.nonce = nonce;
					}
					if ( window.wp && window.wp.apiFetch && window.wp.apiFetch.nonceMiddleware ) {
						window.wp.apiFetch.nonceMiddleware.nonce = nonce;
					}
					return true;
				}
				return false;
			} )
			.catch( () => false )
			.finally( () => {
				refreshing = null;
			} );
	}
	return refreshing;
}

// Keep the nonce fresh while the page stays open: every 30 minutes, and when the person comes
// back to a tab that was hidden for a while.
if ( typeof window !== 'undefined' && window.document ) {
	let hiddenAt = 0;
	window.setInterval( () => refreshNonce(), 30 * 60 * 1000 );
	window.document.addEventListener( 'visibilitychange', () => {
		if ( window.document.hidden ) {
			hiddenAt = Date.now();
		} else if ( hiddenAt && Date.now() - hiddenAt > 10 * 60 * 1000 ) {
			refreshNonce();
		}
	} );
}

export default async function api( path, opts = {}, retried = false ) {
	const { method = 'GET', data, query } = opts;
	// The address itself can already hold a question mark (sites with plain permalinks).
	const [ route, extra ] = String( path ).replace( /^\//, '' ).split( '?' );
	const url = new URL( String( boot().restUrl || '' ) + route, window.location.origin );
	new URLSearchParams( extra || '' ).forEach( ( v, k ) => url.searchParams.append( k, v ) );
	// Answers in the person's own admin language.
	url.searchParams.set( '_locale', 'user' );
	Object.entries( query || {} ).forEach( ( [ k, v ] ) => {
		if ( v !== undefined && v !== null && v !== '' ) {
			url.searchParams.set( k, v );
		}
	} );

	const res = await window.fetch( url.toString(), {
		method,
		credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot().nonce || '' },
		body: data === undefined ? undefined : JSON.stringify( data ),
	} );

	const json = await res.json().catch( () => null );
	if ( ! res.ok && ! retried && json && 'rest_cookie_invalid_nonce' === json.code && ( await refreshNonce() ) ) {
		return api( path, opts, true );
	}
	if ( ! res.ok ) {
		const err = new Error( ( json && json.message ) || __( 'Something went wrong. Please try again.', 'bookalia' ) );
		err.status = res.status;
		err.code = json && json.code;
		err.fields = ( json && json.data && ( json.data.errors || json.data.fields ) ) || {};
		err.data = ( json && json.data ) || {};
		throw err;
	}
	return json;
}
