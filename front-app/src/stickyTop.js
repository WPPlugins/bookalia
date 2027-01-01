/**
 * Space for the site's sticky header. Bookalia parts that stay in view while the page scrolls
 * (the booking summary, the gift card preview, the account menu) start below the theme's fixed
 * or sticky header and the WordPress bar. The space is the CSS variable --bkf-sticky-top on the
 * page. Settings, Look: "auto" finds the header on the page; a number is the header height in px.
 */

// A fixed or sticky bar near the top of the screen (a header, the WordPress bar), not a menu or a badge.
export const isTopBar = ( rect, style, view ) =>
	( 'fixed' === style.position || 'sticky' === style.position ) &&
	'none' !== style.display &&
	'hidden' !== style.visibility &&
	rect.height > 0 &&
	rect.bottom > 0 &&
	rect.top < view.height * 0.4 &&
	rect.height < view.height * 0.4 &&
	rect.width >= view.width * 0.5;

// The lowest edge of the bars stacked from the top of the screen: the WordPress bar, then a header
// stuck right under it, and so on. A bar further down (not touching the stack) does not count.
export const stackEdge = ( rects ) => {
	let edge = 0;
	rects
		.slice()
		.sort( ( a, b ) => a.top - b.top )
		.forEach( ( r ) => {
			if ( r.top <= edge + 4 ) {
				edge = Math.max( edge, r.bottom );
			}
		} );
	return edge;
};

// The space to keep: the stacked bars ("auto"), or the setting plus the WordPress bar.
export const spaceFor = ( setting, edge, wpBar ) => {
	if ( 'auto' !== setting && '' !== setting && null !== setting && undefined !== setting && ! isNaN( Number( setting ) ) ) {
		return Math.max( 0, Math.round( Number( setting ) ) ) + Math.max( 0, Math.round( wpBar || 0 ) );
	}
	return Math.max( 0, Math.round( Math.max( edge || 0, wpBar || 0 ) ) );
};

const CANDIDATES = 'header, [role="banner"], #masthead, .site-header, .elementor-location-header, .wp-block-template-part, #wpadminbar, body > div, body > nav, body > header';

export function watchStickyTop( setting ) {
	if ( 'undefined' === typeof window || ! document.documentElement ) {
		return;
	}
	const root = document.documentElement;
	let list = [];
	let frame = 0;
	let last = -1;
	const collect = () => {
		list = Array.prototype.slice.call( document.querySelectorAll( CANDIDATES ), 0, 80 ).filter( ( el ) => ! el.closest( '.bkf' ) );
	};
	const measure = () => {
		frame = 0;
		const view = { width: window.innerWidth, height: window.innerHeight };
		const bars = [];
		let wpBar = 0;
		list.forEach( ( el ) => {
			const style = window.getComputedStyle( el );
			const rect = el.getBoundingClientRect();
			if ( ! isTopBar( rect, style, view ) ) {
				return;
			}
			if ( 'wpadminbar' === el.id ) {
				wpBar = rect.bottom;
			}
			bars.push( { top: rect.top, bottom: rect.bottom } );
		} );
		const px = spaceFor( setting, stackEdge( bars ), wpBar );
		if ( px !== last ) {
			last = px;
			root.style.setProperty( '--bkf-sticky-top', px + 'px' );
		}
	};
	const later = () => {
		if ( ! frame ) {
			frame = window.requestAnimationFrame( measure );
		}
	};
	collect();
	measure();
	// Headers often turn sticky only after the page scrolls (then they are measured while stuck),
	// and change size on phones.
	window.addEventListener( 'scroll', later, { passive: true } );
	window.addEventListener( 'resize', () => {
		collect();
		later();
	} );
	window.addEventListener( 'load', () => {
		collect();
		later();
	} );
}
