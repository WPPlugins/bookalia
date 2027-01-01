/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Bookalia on the website. Each shortcode prints <div class="bkf" data-bookalia="…">,
 * and this fills it in: the booking form, or a booking page from a private link.
 */
import { createElement, createRoot, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term, takesAn } from './term';
import { text } from './texts';
import domReady from '@wordpress/dom-ready';
import { watchStickyTop } from './stickyTop';
import Form from './Form';
import { Confirmed, Reschedule, Cancel } from './Manage';
import { Portal, SignIn, Register, Reset } from './Account';
import { api, money } from './util';
import { linkManifest } from './app';
import AppOffer from './AppOffer';
import { mountCard } from './stripe/card';
import './front.css';
import './widgets.css';

// An add-on's website parts share these, so they never import Free's code.
// mount() fills one box and gives back what removes it again (the booking popup uses it).
window.bookaliaFrontUI = Object.freeze( {
	api,
	money,
	text,
	mount: ( el ) => mount( el ),
	// Whether a website part can be shown here, like "memberships" from an add-on.
	has: ( view ) => !! applyFilters( 'bookalia.front.views', Object.assign( {}, VIEWS ) )[ view ],
} );

// The Stripe card form, for an add-on's sales and the card page (?bookalia_card=…).
window.bookaliaStripeCard = Object.freeze( { mount: mountCard } );
domReady( () => {
	// Only on Bookalia's own card page: post content can hold the same markup, and any author
	// could write it, so it never starts a payment box anywhere else.
	if ( ! document.body || ! document.body.classList.contains( 'bookalia-card-page' ) ) {
		return;
	}
	document.querySelectorAll( 'main > .bkf > [data-bookalia-card]' ).forEach( ( el ) => {
		try {
			mountCard( el, JSON.parse( el.getAttribute( 'data-bookalia-card' ) || '{}' ) );
		} catch ( e ) {}
	} );
} );

// The customers' app: link its manifest early, so Chrome can offer to install it.
domReady( linkManifest );
// Sticky Bookalia parts start below the site's sticky header (Settings, Look).
domReady( () => watchStickyTop( ( ( window.bookaliaFront || {} ).look || {} ).stickyTop || 'auto' ) );

/**
 * The booking form with tabs when add-ons give more things to buy (an add-on adds
 * Packages and Gift cards through bookalia.form.kinds). Each kind: key, label, render.
 *
 * @param {Object} props Props.
 */
function Booking( props ) {
	const options = props.options || {};
	const kinds = applyFilters( 'bookalia.form.kinds', [], options );
	// The tabs a page builder or [bookalia_form tabs=""] picked, in that order ("book" is the services tab).
	const order = Array.isArray( options.tabs ) && options.tabs.length ? options.tabs : null;
	const shown = order ? order.filter( ( key ) => 'book' === key || kinds.some( ( k ) => k.key === key ) ) : null;
	const fallback = shown && shown.length ? shown[ 0 ] : 'book';
	const allowed = ( key ) => ( shown && shown.length ? shown.indexOf( key ) >= 0 : 'book' === key || kinds.some( ( k ) => k.key === key ) );
	const asked = new URLSearchParams( window.location.search ).get( 'bk_tab' ) || options.tab || '';
	const [ kind, setKind ] = useState( asked && allowed( asked ) ? asked : fallback );
	// An add-on shortcode can show one kind on its own, like [bookalia_rentals].
	const alone = options.alone ? kinds.find( ( k ) => k.key === options.tab ) : null;
	if ( alone ) {
		return <div className={ 'bkf-kinds bkf-alone bkf-alone-' + alone.key }>{ alone.render( options ) }</div>;
	}
	if ( ( ! kinds.length && ( ! shown || shown.indexOf( 'book' ) >= 0 ) ) || options.service ) {
		return <Form options={ options } />;
	}
	const word = term( 'service' );
	const bookA = takesAn( word )
		? sprintf( /* translators: %s: business word that starts with a vowel sound, like appointment. */ __( 'Book an %s', 'bookalia' ), word )
		: sprintf( /* translators: %s: business word, like service or treatment. */ __( 'Book a %s', 'bookalia' ), word );
	const every = [ { key: 'book', label: text( 'form.book_a_service', bookA ) } ].concat( kinds );
	const all = shown && shown.length ? shown.map( ( key ) => every.find( ( k ) => k.key === key ) ).filter( Boolean ) : every;
	const now = all.find( ( k ) => k.key === kind ) || all[ 0 ];
	// Each tab gets its own filters (options.per.events and so on), set by an add-on.
	// The services tab's choices and filters stay with it; other tabs get theirs from options.per.
	const tabOptions = ( key ) => {
		const rest = Object.assign( {}, options );
		applyFilters( 'bookalia.form.ownOptions', [ 'service', 'category', 'cat_in', 'svc_in', 'hide_steps', 'tabs', 'tab', 'per' ] ).forEach( ( k ) => delete rest[ k ] );
		return Object.assign( rest, ( options.per && options.per[ key ] ) || {} );
	};
	if ( 1 === all.length ) {
		// One tab left: no tab bar.
		return <div className={ 'bkf-kinds bkf-one bkf-one-' + now.key }>{ 'book' === now.key ? <Form options={ options } /> : now.render( tabOptions( now.key ) ) }</div>;
	}
	// Keep the tab in the address, so people come back to it after paying online.
	const pickKind = ( key ) => {
		setKind( key );
		try {
			const u = new URL( window.location.href );
			if ( 'book' === key ) {
				u.searchParams.delete( 'bk_tab' );
			} else {
				u.searchParams.set( 'bk_tab', key );
			}
			window.history.replaceState( window.history.state, '', u.toString() );
		} catch {
			// The tab still works without it.
		}
	};
	return (
		<div className="bkf-kinds">
			<nav className="bkf-ktabs" aria-label={ text( 'form.what_would_you_like_to_book', __( 'What would you like to book', 'bookalia' ) ) }>
				{ all.map( ( k ) => (
					<button key={ k.key } type="button" className={ 'bkf-ktab' + ( k.key === now.key ? ' on' : '' ) } aria-pressed={ k.key === now.key } onClick={ () => pickKind( k.key ) }>
						{ k.label }
					</button>
				) ) }
			</nav>
			{ 'book' === now.key ? <Form options={ options } /> : now.render( tabOptions( now.key ) ) }
		</div>
	);
}

// The app card on the booking link page (reminders there need a signed in customer).
const AppCard = () => <AppOffer who={ {} } />;

const VIEWS = { app: AppCard, form: Booking, confirmed: Confirmed, reschedule: Reschedule, cancel: Cancel, portal: Portal, login: SignIn, register: Register, reset: Reset };

// The page colour behind the form, so notches and sticky parts match, and text that stays readable on the accent.
const matchTheme = ( el ) => {
	let node = el.parentElement;
	let bg = '';
	while ( node && ! bg ) {
		const c = window.getComputedStyle( node ).backgroundColor;
		if ( c && 'transparent' !== c && ! /,\s*0\)$/.test( c ) ) {
			bg = c;
		}
		node = node.parentElement;
	}
	// Customize, Look: the owner's own background colour wins.
	const look = ( window.bookaliaFront && window.bookaliaFront.look ) || {};
	// The account panel parts (.bkf-p) can have their own background.
	const own = el.classList.contains( 'bkf-p' ) && undefined !== look.portalBg ? look.portalBg : look.bg;
	el.style.setProperty( '--bkf-bg', own || bg || '#fff' );
	const probe = document.createElement( 'span' );
	probe.style.color = 'var(--bkf-ac)';
	el.appendChild( probe );
	const m = ( window.getComputedStyle( probe ).color.match( /\d+(\.\d+)?/g ) || [] ).map( Number );
	el.removeChild( probe );
	if ( m.length >= 3 && 0.299 * m[ 0 ] + 0.587 * m[ 1 ] + 0.114 * m[ 2 ] > 170 ) {
		el.style.setProperty( '--bkf-on', '#15142b' );
	}
};

// Fill one box. Gives back a function that takes it away again, or null.
function mount( el ) {
	// An add-on adds its own parts here, like the gift card shop.
	const views = applyFilters( 'bookalia.front.views', Object.assign( {}, VIEWS ) );
	const View = views[ el.getAttribute( 'data-bookalia' ) ];
	if ( ! View || el.getAttribute( 'data-ready' ) ) {
		return null;
	}
	let options = {};
	try {
		options = JSON.parse( el.getAttribute( 'data-options' ) || '{}' );
	} catch ( e ) {
		options = {};
	}
	el.setAttribute( 'data-ready', '1' );
	// Follow the Bookalia language, which can differ from the site language.
	const front = window.bookaliaFront || {};
	if ( front.locale && ! el.getAttribute( 'lang' ) ) {
		el.setAttribute( 'lang', front.locale );
		el.setAttribute( 'dir', front.dir || 'ltr' );
	}
	matchTheme( el );
	const root = createRoot( el );
	root.render( <View options={ options } /> );
	return () => root.unmount();
}

/**
 * Live preview in Customize, Booking form, Look: the admin screen sends the CSS for a look that
 * is not saved yet. Only in the preview frame, and only from this same site.
 */
function listenForLook() {
	if ( ! /[?&]bookalia_preview=/.test( window.location.search ) ) {
		return;
	}
	window.addEventListener( 'message', ( e ) => {
		const data = e.data || {};
		if ( e.origin !== window.location.origin || 'bookalia-look' !== data.type || 'string' !== typeof data.css ) {
			return;
		}
		const saved = document.getElementById( 'bookalia-front-inline-css' );
		if ( saved ) {
			saved.media = 'not all';
		}
		let style = document.getElementById( 'bookalia-look-preview' );
		if ( ! style ) {
			style = document.createElement( 'style' );
			style.id = 'bookalia-look-preview';
			document.head.appendChild( style );
		}
		style.textContent = data.css.replace( /<\/?style/gi, '' );
		window.bookaliaFront = Object.assign( {}, window.bookaliaFront || {}, { look: { bg: data.bg || '', portalBg: data.portalBg || '' } } );
		document.querySelectorAll( '.bkf[data-ready]' ).forEach( ( el ) => {
			el.style.removeProperty( '--bkf-on' );
			matchTheme( el );
		} );
	} );
}

// The boxes filled when the page opened, to fill again with newer settings.
const opened = new Map();
let touched = false;

/**
 * A page kept by a cache can hold old settings (texts, words, colours). Ask once for the newest;
 * when they changed, use them and fill the boxes again, unless the visitor already started.
 */
async function freshen() {
	const b = window.bookaliaFront || {};
	if ( ! b.v || ! opened.size ) {
		return;
	}
	let r = null;
	try {
		r = await api( 'public/fresh', { query: { v: b.v } } );
	} catch ( e ) {
		return;
	}
	if ( ! r || r.same || ! r.boot ) {
		return;
	}
	window.bookaliaFront = Object.assign( {}, window.bookaliaFront || {}, r.boot, { v: r.v } );
	// The look is printed twice: with the website style, and with the loading placeholder of the
	// first website part. Both copies get the newest look.
	if ( 'string' === typeof r.css ) {
		[ 'bookalia-front-inline-css', 'bookalia-skeleton-inline-css' ].forEach( ( id ) => {
			const style = document.getElementById( id );
			if ( style ) {
				style.textContent = r.css;
			}
		} );
	}
	if ( touched ) {
		return;
	}
	opened.forEach( ( off, el ) => {
		off();
		el.removeAttribute( 'data-ready' );
		el.style.removeProperty( '--bkf-on' );
		const again = mount( el );
		if ( again ) {
			opened.set( el, again );
		}
	} );
}

domReady( () => {
	listenForLook();
	document.querySelectorAll( '.bkf[data-bookalia]' ).forEach( ( el ) => {
		// The booking popup fills its own box when it opens.
		if ( ! el.closest( '.bkf-pop' ) ) {
			const off = mount( el );
			if ( off ) {
				opened.set( el, off );
			}
		}
	} );
	const start = ( e ) => {
		if ( e.target && e.target.closest && e.target.closest( '.bkf' ) ) {
			touched = true;
		}
	};
	document.addEventListener( 'pointerdown', start, true );
	document.addEventListener( 'keydown', start, true );
	freshen();
} );
