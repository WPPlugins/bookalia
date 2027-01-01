/**
 * Small helpers for the website parts: the public API, money, dates and times.
 * No cookies or nonces: the booking form is public, and the booking pages use the
 * secret token from the private link.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { formatMoney, clockText } from './prefs';

const boot = () => window.bookaliaFront || {};

// A fresh REST nonce when the one printed in the page is too old (a cached page or a long open
// tab): WordPress gives one to signed in people at admin-ajax.php?action=rest-nonce.
let nonceRefresh = null;
// The addresses come from WordPress in the page data, so custom folders and URLs work.
const ajaxUrl = () => String( boot().ajaxUrl || '' );
export function freshNonce() {
	if ( ! ajaxUrl() ) {
		return Promise.resolve( '' );
	}
	if ( ! nonceRefresh ) {
		nonceRefresh = window
			.fetch( ajaxUrl() + '?action=rest-nonce', { credentials: 'same-origin' } )
			.then( ( r ) => ( r.ok ? r.text() : '' ) )
			.then( ( t ) => {
				const n = String( t || '' ).trim();
				if ( /^[a-f0-9]{10}$/.test( n ) ) {
					window.bookaliaFront = Object.assign( window.bookaliaFront || {}, { nonce: n } );
					return n;
				}
				return '';
			} )
			.catch( () => '' )
			.finally( () => {
				nonceRefresh = null;
			} );
	}
	return nonceRefresh;
}

// JSON from a reply, even when a server notice was printed before it.
function readJson( body ) {
	if ( ! body ) {
		return null;
	}
	try {
		return JSON.parse( body );
	} catch ( e ) {
		const at = body.search( /[\[{]/ );
		if ( at > 0 ) {
			try {
				return JSON.parse( body.slice( at ) );
			} catch ( e2 ) {}
		}
		return null;
	}
}

// `auth` sends the WordPress login cookie and REST nonce, for sign in and the portal.
// Booking links send it too when someone is signed in, for links that need sign in.
// How long a request may take before we give up and say so (a saved booking is never lost:
// the booking form sends a request key, so trying again returns the same booking).
const TIMEOUT_MS = 45000;

// A quiet spam trap (see BotTrap.php): a hidden box people never see, and how long the page
// was open. Robots fill every box and send at once; people do neither.
let trapBox = null;
export function trapHeaders() {
	if ( ! trapBox && document.body ) {
		trapBox = document.createElement( 'div' );
		trapBox.setAttribute( 'aria-hidden', 'true' );
		trapBox.style.cssText = 'position:absolute!important;left:-9999px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important';
		trapBox.innerHTML = '<label>Website<input type="text" name="bk_website" tabindex="-1" autocomplete="off"></label>';
		document.body.appendChild( trapBox );
	}
	const box = trapBox ? trapBox.querySelector( 'input' ) : null;
	const out = { 'X-Bookalia-Ms': String( Math.round( window.performance && window.performance.now ? window.performance.now() : 99999 ) ) };
	if ( box && box.value ) {
		out[ 'X-Bookalia-Hp' ] = box.value.slice( 0, 100 );
	}
	return out;
}
if ( typeof document !== 'undefined' ) {
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => trapHeaders() );
	} else {
		trapHeaders();
	}
}

// `token` sends a booking link token in the X-Bookalia-Token header, so it stays out of addresses.
export async function api( path, { method = 'GET', data, query, auth: wantAuth = false, timeout = TIMEOUT_MS, token = '' } = {} ) {
	// Signed in people send their login with booking links and quotes, so add-ons can price for them.
	const auth = wantAuth || ( !! boot().signedIn && /^public\/(booking\/|quote$)/.test( String( path ) ) );
	// The address itself can already hold a question mark (sites with plain permalinks).
	const [ route, extra ] = String( path ).replace( /^\//, '' ).split( '?' );
	const url = new URL( String( boot().restUrl || '' ) + route, window.location.origin );
	new URLSearchParams( extra || '' ).forEach( ( v, k ) => url.searchParams.append( k, v ) );
	if ( boot().lang ) {
		url.searchParams.set( 'lang', boot().lang );
	}
	Object.entries( query || {} ).forEach( ( [ k, v ] ) => {
		if ( v !== undefined && v !== null && v !== '' ) {
			url.searchParams.set( k, v );
		}
	} );
	const stop = window.AbortController ? new window.AbortController() : null;
	const timer = stop ? window.setTimeout( () => stop.abort(), timeout ) : 0;
	const send = ( nonce ) =>
		window.fetch( url.toString(), {
			method,
			// Cookies always go along: password-protected and test sites need them. Without the nonce
			// WordPress still answers as for a signed out visitor.
			credentials: 'same-origin',
			headers: Object.assign( { 'Content-Type': 'application/json' }, 'GET' === method ? {} : trapHeaders(), auth && nonce ? { 'X-WP-Nonce': nonce } : {}, token ? { 'X-Bookalia-Token': String( token ) } : {} ),
			body: data === undefined ? undefined : JSON.stringify( data ),
			signal: stop ? stop.signal : undefined,
		} );
	let res;
	let json;
	try {
		res = await send( boot().nonce );
		json = readJson( await res.text() );
		// An old nonce (a cached page or a long open tab): get a fresh one and try once more.
		if ( auth && 403 === res.status && json && 'rest_cookie_invalid_nonce' === json.code ) {
			const nonce = await freshNonce();
			if ( nonce ) {
				res = await send( nonce );
				json = readJson( await res.text() );
			}
		}
	} catch ( e ) {
		const late = !! ( stop && stop.signal.aborted );
		const err = new Error(
			late
				? text( 'errors.taking_too_long', __( 'This is taking longer than it should. Please try again.', 'bookalia' ) )
				: text( 'errors.no_connection', __( 'We could not reach the website. Check your connection and try again.', 'bookalia' ) )
		);
		err.code = late ? 'timeout' : 'network';
		err.status = 0;
		err.fields = {};
		throw err;
	} finally {
		window.clearTimeout( timer );
	}
	if ( ! res.ok ) {
		const err = new Error( ( json && json.message ) || text( 'errors.something_went_wrong_please_try_again', __( 'Something went wrong. Please try again.', 'bookalia' ) ) );
		err.code = json && json.code;
		err.status = res.status;
		err.fields = ( json && json.data && json.data.errors ) || {};
		err.data = ( json && json.data ) || {};
		throw err;
	}
	return json;
}

const locale = () => ( boot().locale || document.documentElement.lang || 'en-US' ) + '-u-nu-latn';

// The site language for dates, with Western digits.
export const dateLocale = () => locale();

// Cents as "$120" or "$99.50", with the marks and symbol place from Settings, Formats.
export const money = ( cents, setup ) => formatMoney( cents, setup );

// "09:30" as "9:30 am", or "09:30" on a 24 hour clock.
export const fm = ( hm ) => clockText( hm );

// Minutes as "1 hour 30 min".
export const fmtDur = ( m ) => {
	if ( m < 60 ) {
		return sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), m );
	}
	const h = Math.floor( m / 60 );
	const r = m % 60;
	const hours = sprintf( /* translators: %d: hours. */ _n( '%d hour', '%d hours', h, 'bookalia' ), h );
	return r ? hours + ' ' + sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), r ) : hours;
};

export const iso = ( d ) => d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );

export const addDays = ( day, n ) => {
	const d = new Date( day + 'T12:00:00' );
	d.setDate( d.getDate() + n );
	return iso( d );
};

// "Wed 11 November".
export const niceDay = ( day ) => new Date( day + 'T12:00:00' ).toLocaleDateString( locale(), { weekday: 'long', day: 'numeric', month: 'long' } );

export const monthName = ( day ) => new Date( day + 'T12:00:00' ).toLocaleDateString( locale(), { month: 'long', year: 'numeric' } );

// Short weekday names, Monday or Sunday first.
export const weekdays = ( sunday ) => {
	const out = [];
	for ( let i = 0; i < 7; i++ ) {
		const d = new Date( 2024, 0, ( sunday ? 7 : 1 ) + i, 12 );
		out.push( d.toLocaleDateString( locale(), { weekday: 'short' } ) );
	}
	return out;
};

export const initials = ( n ) =>
	String( n || '' )
		.split( ' ' )
		.filter( Boolean )
		.map( ( w ) => w[ 0 ].toUpperCase() )
		.join( '' )
		.slice( 0, 2 ) || '?';

export const emailOk = ( v ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v );

// The booking token this tab got back from a payment service (see keepLinkToken), so a reload
// still opens the booking without the token ever being in the address.
const savedKey = ( id ) => 'bookalia_link_' + id;
export const keepLinkToken = ( id, token ) => {
	try {
		window.sessionStorage.setItem( savedKey( id ), String( token || '' ) );
	} catch ( e ) {}
};
const savedToken = ( id ) => {
	try {
		return ( id && window.sessionStorage.getItem( savedKey( id ) ) ) || '';
	} catch ( e ) {
		return '';
	}
};

// Read the booking id and token from the private link. Back from a payment service the address
// has a single use return key ("bk_return") instead, and PayPal adds its own "token" then.
// Older payment addresses had ours in "btoken".
export const linkParams = () => {
	const p = new URLSearchParams( window.location.search );
	const id = parseInt( p.get( 'booking' ) || '0', 10 ) || 0;
	const back = p.get( 'bk_return' ) || '';
	const token = p.get( 'btoken' ) || ( back ? '' : p.get( 'token' ) || savedToken( id ) ) || '';
	return { id, token, back, paid: p.get( 'bk_paid' ) || '', unpaid: p.get( 'bk_unpaid' ) || '' };
};

export const front = () => window.bookaliaFront || {};

// Customer login settings, with everything on when the page does not say.
export const loginWays = () => Object.assign( { password: true, code: true, goToAccount: true, openLinks: true }, front().login || {} );

// The login page, with a way back to this page after signing in.
export const loginUrl = () => {
	const page = ( front().pages || {} ).login;
	if ( ! page ) {
		return '';
	}
	const url = new URL( page, window.location.origin );
	url.searchParams.set( 'back', window.location.href );
	return url.toString();
};

// Where to go after signing in: back to the page that sent you, My account, or stay here.
export const afterSignIn = () => {
	const back = new URLSearchParams( window.location.search ).get( 'back' );
	if ( back ) {
		try {
			const url = new URL( back, window.location.origin );
			if ( url.origin === window.location.origin ) {
				window.location.href = url.toString();
				return;
			}
		} catch {}
	}
	const account = ( front().pages || {} )[ 'my-account' ];
	if ( loginWays().goToAccount && account && window.location.href.split( '?' )[ 0 ] !== account ) {
		window.location.href = account;
		return;
	}
	window.location.reload();
};

// Add the booking code to the address of the page people go to after booking.
export const withCode = ( url, code ) => {
	const u = new URL( url, window.location.origin );
	if ( code ) {
		u.searchParams.set( 'bk_code', code );
	}
	return u.toString();
};

export { safeUrl } from './safeUrl';
