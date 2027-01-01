/**
 * The booking popup. This small script is on every page of the website. It opens the
 * full booking form in a popup when someone clicks:
 *  - a Book button in popup mode, or anything with the class "bookalia-popup",
 *  - anything with data-bookalia-service="12" (also -category, -extras, -date and what add-ons add),
 *  - a link to #bookalia or #bookalia-service-12 (works in theme menus and page builders).
 * The booking form's own script and styles wait in <template id="bookalia-lazy"> and load
 * on the first open only. Without JavaScript all of these are plain links.
 */
import './popup.css';

const cfg = window.bookaliaPopup || {};
// What a link can bring and which parts it can skip (Popup::link_keys and link_flags).
const KEYS = cfg.keys || [ 'service', 'category' ];
const FLAGS = cfg.flags || [ 'hide_summary' ];
const HASH = /^#bookalia(?:-[a-z]+-\d+)*$/;
const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

let loading = null;
let now = null; // The open popup.

const num = ( v ) => parseInt( v || '0', 10 ) || 0;
const svg = ( path ) =>
	'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false">' +
	path +
	'</svg>';

/**
 * Load the booking form's script and styles from the template, once.
 *
 * @return {Promise} Resolves when the form can be shown.
 */
function loadForm() {
	if ( loading ) {
		return loading;
	}
	const ready = !! ( window.bookaliaFrontUI && window.bookaliaFrontUI.mount );
	const tpl = document.getElementById( 'bookalia-lazy' );
	if ( ! tpl || ! tpl.content ) {
		// The page already shows the form (and Stripe's script, when the card form is on).
		return ready ? Promise.resolve() : Promise.reject( new Error( 'missing' ) );
	}
	const styles = [];
	// The template holds only tags WordPress printed for enqueued handles (wp_scripts and
	// wp_styles do_items). They are added to the page as they are, when the popup opens.
	const run = ( old ) =>
		new Promise( ( resolve ) => {
			const el = document.createElement( 'script' );
			Array.prototype.forEach.call( old.attributes, ( a ) =>
				el.setAttribute( a.name, a.value )
			);
			if ( old.getAttribute( 'src' ) ) {
				el.async = false;
				el.onload = resolve;
				el.onerror = resolve;
				document.body.appendChild( el );
			} else {
				el.textContent = old.textContent;
				document.body.appendChild( el );
				resolve();
			}
		} );
	loading = ( async () => {
		const nodes = Array.prototype.slice.call( tpl.content.children );
		for ( const node of nodes ) {
			const tag = node.tagName;
			if ( 'SCRIPT' === tag ) {
				await run( node );
			} else if ( 'LINK' === tag || 'STYLE' === tag ) {
				const el = document.importNode( node, true );
				if ( 'LINK' === tag ) {
					styles.push(
						new Promise( ( resolve ) => {
							el.onload = resolve;
							el.onerror = resolve;
							window.setTimeout( resolve, 4000 );
						} )
					);
				}
				document.head.appendChild( el );
			}
		}
		await Promise.all( styles );
		if ( ! window.bookaliaFrontUI || ! window.bookaliaFrontUI.mount ) {
			throw new Error( 'missing' );
		}
	} )();
	loading.catch( () => ( loading = null ) );
	return loading;
}

/**
 * Choices from a hash like #bookalia-service-12-category-3.
 *
 * @param {string} hash Hash.
 * @return {Object} Choices.
 */
function fromHash( hash ) {
	const out = {};
	const re = /-([a-z]+)-(\d+)/g;
	let m;
	while ( ( m = re.exec( hash ) ) ) {
		if ( KEYS.indexOf( m[ 1 ] ) >= 0 ) {
			out[ m[ 1 ] ] = num( m[ 2 ] );
		}
	}
	return out;
}

/**
 * The hash of a link when it is one of ours on this site, or ''.
 *
 * @param {Element} el Link.
 * @return {string} Hash.
 */
function ourHash( el ) {
	const href = el.getAttribute( 'href' ) || '';
	const at = href.indexOf( '#' );
	if ( at < 0 ) {
		return '';
	}
	const hash = href.slice( at ).toLowerCase();
	if ( ! HASH.test( hash ) ) {
		return '';
	}
	try {
		return new window.URL( el.href, window.location.href ).origin ===
			window.location.origin
			? hash
			: '';
	} catch ( e ) {
		return '';
	}
}

/**
 * What a clicked button or link asks for.
 *
 * @param {Element} el Button or link.
 * @return {Object} Form options.
 */
function optionsFrom( el ) {
	const out = {};
	// A link to the booking page can carry ?service= and more.
	if ( el.href ) {
		try {
			const url = new window.URL( el.href, window.location.href );
			KEYS.forEach(
				( k ) =>
					num( url.searchParams.get( k ) ) &&
					( out[ k ] = num( url.searchParams.get( k ) ) )
			);
		} catch ( e ) {}
	}
	Object.assign( out, fromHash( ourHash( el ) ) );
	KEYS.forEach( ( k ) => {
		const v = num( el.getAttribute( 'data-bookalia-' + k ) );
		if ( v ) {
			out[ k ] = v;
		}
	} );
	const extras = ( el.getAttribute( 'data-bookalia-extras' ) || '' )
		.split( ',' )
		.map( num )
		.filter( Boolean );
	if ( extras.length ) {
		out.extras = extras;
	}
	const date = el.getAttribute( 'data-bookalia-date' ) || '';
	if ( /^\d{4}-\d{2}-\d{2}$/.test( date ) ) {
		out.date = date;
	}
	// Parts of the form a Book now button skips: hide_summary is hideSummary.
	FLAGS.forEach( ( f ) => {
		if ( el.hasAttribute( 'data-bookalia-' + f.replace( /_/g, '-' ) ) ) {
			out[ f.replace( /_([a-z])/g, ( m, c ) => c.toUpperCase() ) ] = true;
		}
	} );
	// One tab of the booking form on its own (data-bookalia-tab="gifts"), or another website
	// part (data-bookalia-view="memberships"). An add-on adds those tabs and parts.
	const tab = ( el.getAttribute( 'data-bookalia-tab' ) || '' ).toLowerCase();
	if ( /^[a-z_-]{2,30}$/.test( tab ) ) {
		out.tab = tab;
		out.alone = 1;
	}
	const view = ( el.getAttribute( 'data-bookalia-view' ) || '' ).toLowerCase();
	if ( /^[a-z_-]{2,30}$/.test( view ) ) {
		out.view = view;
	}
	const title = el.getAttribute( 'data-bookalia-title' ) || '';
	if ( title ) {
		out.title = title.slice( 0, 80 );
	}
	return out;
}

// The page colour behind the popup, so the form sits on the site's own background.
function pageColour() {
	for ( const node of [ document.body, document.documentElement ] ) {
		const c = window.getComputedStyle( node ).backgroundColor;
		if ( c && 'transparent' !== c && ! /,\s*0\)$/.test( c ) ) {
			return c;
		}
	}
	return '#fff';
}

function trap( e ) {
	if ( ! now ) {
		return;
	}
	if ( 'Escape' === e.key || 'Esc' === e.key ) {
		e.preventDefault();
		close();
		return;
	}
	if ( 'Tab' !== e.key ) {
		return;
	}
	const list = Array.prototype.filter.call(
		now.box.querySelectorAll( FOCUSABLE ),
		( x ) => x.offsetWidth || x.offsetHeight || x === document.activeElement
	);
	if ( ! list.length ) {
		e.preventDefault();
		return;
	}
	const first = list[ 0 ];
	const last = list[ list.length - 1 ];
	if (
		e.shiftKey &&
		( document.activeElement === first ||
			! now.box.contains( document.activeElement ) )
	) {
		e.preventDefault();
		last.focus();
	} else if (
		! e.shiftKey &&
		( document.activeElement === last ||
			! now.box.contains( document.activeElement ) )
	) {
		e.preventDefault();
		first.focus();
	}
}

// The popup's own step back (after Close or Esc) is skipped, so it never closes a popup opened right after.
let skipPop = false;
function onBack() {
	if ( skipPop ) {
		skipPop = false;
		return;
	}
	if ( now ) {
		close( true );
	}
}

/**
 * Open the popup sheet with any content. Website parts (events, classes, courses and
 * the booking form) all use this one sheet, so they look and behave the same.
 *
 * @param {Object}   args       What to show.
 * @param {string}   args.title Heading of the sheet.
 * @param {Function} args.mount ( slot, api ) => unmount. Draws into slot; api has close() and title( text ).
 * @param {Element}  args.from  What opened it, to give focus back.
 * @param {string}   args.kind  Extra class for the sheet, like "is-event".
 * @return {Object|null} { close, title }, or null when a sheet is already open.
 */
export function sheet( args ) {
	if ( now ) {
		return null;
	}
	const a = args || {};
	const site = 'site' === cfg.heading ? ' hsite' : '';
	const wrap = document.createElement( 'div' );
	wrap.className = 'bkf-pop' + site + ( a.kind ? ' ' + a.kind : '' );
	wrap.setAttribute( 'role', 'dialog' );
	wrap.setAttribute( 'aria-modal', 'true' );
	wrap.setAttribute( 'aria-labelledby', 'bkf-pop-t' );
	wrap.style.setProperty( '--bkf-pop-bg', pageColour() );
	wrap.innerHTML =
		'<div class="bkf-pop-scrim"></div>' +
		'<div class="bkf-pop-box">' +
		'<div class="bkf-pop-head"><span class="bkf-pop-grab" aria-hidden="true"></span><h2 class="bkf-pop-t" id="bkf-pop-t"></h2>' +
		'<button type="button" class="bkf-pop-x">' +
		svg( '<path d="M6 6l12 12M18 6L6 18"></path>' ) +
		'</button></div>' +
		'<div class="bkf-pop-body"><div class="bkf' +
		site +
		'"></div></div>' +
		'</div>';
	const head = wrap.querySelector( '.bkf-pop-t' );
	head.textContent = a.title || cfg.title || '';
	const x = wrap.querySelector( '.bkf-pop-x' );
	x.setAttribute( 'aria-label', cfg.close || 'Close' );
	const box = wrap.querySelector( '.bkf-pop-box' );
	const slot = wrap.querySelector( '.bkf-pop-body > .bkf' );

	const gap = window.innerWidth - document.documentElement.clientWidth;
	document.documentElement.style.setProperty( '--bkf-pop-gap', gap + 'px' );
	document.documentElement.classList.add( 'bkf-pop-lock' );
	document.body.appendChild( wrap );

	now = {
		wrap,
		box,
		slot,
		from: a.from || document.activeElement,
		unmount: null,
		history: false,
	};
	const mine = now;
	x.addEventListener( 'click', () => close() );
	wrap.querySelector( '.bkf-pop-scrim' ).addEventListener( 'click', () =>
		close()
	);
	document.addEventListener( 'keydown', trap, true );
	// The phone's back button closes the popup instead of leaving the page.
	try {
		window.history.pushState( { bookaliaPopup: 1 }, '' );
		now.history = true;
	} catch ( e ) {}
	x.focus();

	const handle = {
		close: () => now === mine && close(),
		title: ( t ) => {
			head.textContent = t || '';
		},
		slot,
		open: () => now === mine,
	};
	if ( a.mount ) {
		try {
			const off = a.mount( slot, handle );
			if ( 'function' === typeof off ) {
				mine.unmount = off;
			}
		} catch ( e ) {
			slot.textContent = cfg.failed || '';
		}
	}
	return handle;
}

/**
 * Open the booking form in a popup.
 *
 * @param {Object}  options Form options: service, category, extras, date.
 * @param {Element} from    What opened it, to give focus back.
 */
export function open( options, from ) {
	const o = Object.assign( {}, options || {} );
	const view = o.view || 'form';
	const title = o.title || '';
	delete o.view;
	delete o.title;
	sheet( {
		from,
		title,
		kind: 'form' === view ? 'is-form' : 'is-view is-' + view,
		mount: ( slot, handle ) => {
			slot.setAttribute( 'data-bookalia', view );
			slot.setAttribute( 'data-options', JSON.stringify( o ) );
			slot.innerHTML = '<p class="bkf-loading" role="status"></p>';
			slot.firstChild.textContent = cfg.loading || '';
			let off = null;
			let gone = false;
			loadForm()
				.then( () => {
					if ( ! gone && handle.open() ) {
						off = window.bookaliaFrontUI.mount( slot );
					}
				} )
				.catch( () => {
					if ( gone || ! handle.open() ) {
						return;
					}
					slot.innerHTML = '<div class="bkf-err" role="alert"></div>';
					slot.firstChild.textContent = cfg.failed || '';
					if ( cfg.book ) {
						const a = document.createElement( 'a' );
						a.className = 'bkf-btn pri';
						a.href = cfg.book;
						a.textContent = cfg.open || '';
						slot.appendChild( a );
					}
				} );
			return () => {
				gone = true;
				if ( off ) {
					off();
				}
			};
		},
	} );
}

/**
 * Close the popup.
 *
 * @param {boolean} fromHistory The back button closed it.
 */
export function close( fromHistory ) {
	if ( ! now ) {
		return;
	}
	const was = now;
	now = null;
	document.removeEventListener( 'keydown', trap, true );
	if ( was.unmount ) {
		try {
			was.unmount();
		} catch ( e ) {}
	}
	was.wrap.remove();
	document.documentElement.classList.remove( 'bkf-pop-lock' );
	if (
		! fromHistory &&
		was.history &&
		window.history.state &&
		window.history.state.bookaliaPopup
	) {
		skipPop = true;
		window.history.back();
	}
	if ( was.from && was.from.focus && document.contains( was.from ) ) {
		was.from.focus();
	}
}

// Open from a link in the address, then take #bookalia out so a reload does not open it again.
function fromAddress() {
	const hash = ( window.location.hash || '' ).toLowerCase();
	if ( ! HASH.test( hash ) ) {
		return;
	}
	try {
		window.history.replaceState(
			window.history.state,
			'',
			window.location.pathname + window.location.search
		);
	} catch ( e ) {}
	open( fromHash( hash ) );
}

document.addEventListener( 'click', ( e ) => {
	if (
		e.defaultPrevented ||
		0 !== e.button ||
		e.metaKey ||
		e.ctrlKey ||
		e.shiftKey ||
		e.altKey ||
		! e.target.closest
	) {
		return;
	}
	const el = e.target.closest(
		'.bookalia-popup, [data-bookalia-service], a[href*="#bookalia"]'
	);
	if ( ! el || el.closest( '.bkf-pop' ) ) {
		return;
	}
	if (
		'A' === el.tagName &&
		! el.classList.contains( 'bookalia-popup' ) &&
		! el.hasAttribute( 'data-bookalia-service' ) &&
		! ourHash( el )
	) {
		return;
	}
	e.preventDefault();
	open( optionsFrom( el ), el );
} );

function start() {
	// The floating bar sits on the page's own background.
	document
		.querySelectorAll( '.bkf-float' )
		.forEach( ( el ) =>
			el.style.setProperty( '--bkf-pop-bg', pageColour() )
		);
	fromAddress();
}

window.addEventListener( 'popstate', onBack );
window.addEventListener( 'hashchange', fromAddress );
if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}

// Other scripts and page builders can open it too: window.bookaliaOpenPopup( { service: 12 } ).
window.bookaliaOpenPopup = ( options ) => open( options || {} );
// An add-on opens its event, class and course checkouts in the same sheet.
window.bookaliaSheet = { open: sheet, close: () => close(), isOpen: () => !! now };
