/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Shared helpers for the admin list tables (.tbox > table.tbl).
 *
 * - rowOpen( open, props ): props (merged into props) for a <tr> so a click anywhere on the row, or Enter or Space on the
 *   focused row, opens it. Clicks on inner controls (buttons, links, inputs, selects) are left alone.
 * - Many: a short "A, B +3 more" text for columns that list many names, with the full list as a tooltip.
 * - labelTables(): copies each column heading into data-label on its cells, so the stacked
 *   card rows on narrow screens can show "Status", "Price" and so on. Tables in this plugin and in add-ons both get it.
 *
 * An add-on uses rowOpen and Many through window.bookaliaAdminUI (see ui.js).
 */
import { createElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const INNER = 'a,button,input,select,textarea,label,summary,[role="button"],[role="switch"],[contenteditable],[data-stop]';

export function rowOpen( open, props ) {
	const base = Object.assign( {}, props || {} );
	if ( typeof open !== 'function' ) {
		return base;
	}
	return Object.assign( base, {
		tabIndex: 0,
		'data-open': '1',
		onClick: ( e ) => {
			const hit = e.target && e.target.closest ? e.target.closest( INNER ) : null;
			if ( hit && hit !== e.currentTarget && e.currentTarget.contains( hit ) ) {
				return;
			}
			const s = window.getSelection ? String( window.getSelection() ) : '';
			if ( s ) {
				return;
			}
			open( e );
		},
		onKeyDown: ( e ) => {
			if ( e.target !== e.currentTarget ) {
				return;
			}
			if ( e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar' ) {
				e.preventDefault();
				open( e );
			}
		},
	} );
}

/**
 * Short list text: allText when all apply, emptyText when none, else up to max names plus "+N more".
 *
 * @param {Object}   props
 * @param {string[]} props.items     Names to show.
 * @param {boolean}  props.all       True when the item applies to everything.
 * @param {string}   props.allText   Text for "all", like "All treatments".
 * @param {string}   props.emptyText Text when the list is empty.
 * @param {number}   props.max       How many names to show before "+N more".
 */
export function Many( { items, all, allText, emptyText, max } ) {
	const list = ( items || [] ).filter( Boolean );
	const n = max || 2;
	if ( all ) {
		return <span className="many">{ allText }</span>;
	}
	if ( ! list.length ) {
		return <span className="many muted">{ emptyText || '-' }</span>;
	}
	const shown = list.slice( 0, n );
	const rest = list.length - shown.length;
	const full = list.join( ', ' );
	return (
		<span className="many" title={ rest > 0 ? full : undefined }>
			<span className="many-t">{ shown.join( ', ' ) }</span>
			{ rest > 0 && (
				<span className="many-more" aria-label={ full }>
					{ sprintf( /* translators: %d: how many more names are hidden. */ __( '+%d more', 'bookalia' ), rest ) }
				</span>
			) }
		</span>
	);
}

/**
 * Small round "open" button with a chevron, for the end of a clickable row.
 *
 * @param {Object}   props
 * @param {Function} props.onClick Opens the row.
 * @param {string}   props.label   Screen reader text, like "Open booking 49".
 */
export function OpenBtn( { onClick, label } ) {
	return (
		<button type="button" className="ibtn" onClick={ onClick } aria-label={ label || __( 'Open', 'bookalia' ) } title={ label || __( 'Open', 'bookalia' ) }>
			<svg className="flip" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
				<path d="M9 6l6 6-6 6" />
			</svg>
		</button>
	);
}

function cellLabels( table ) {
	const heads = table.tHead && table.tHead.rows[ 0 ] ? Array.from( table.tHead.rows[ 0 ].cells ) : [];
	if ( ! heads.length ) {
		return;
	}
	const names = [];
	heads.forEach( ( th ) => {
		const name = ( th.getAttribute( 'data-label' ) || th.textContent || '' ).trim();
		for ( let i = 0; i < ( th.colSpan || 1 ); i++ ) {
			names.push( th.querySelector( 'input' ) || th.querySelector( '.vh' ) ? '' : name );
		}
	} );
	Array.from( table.tBodies ).forEach( ( body ) => {
		Array.from( body.rows ).forEach( ( tr ) => {
			let col = 0;
			Array.from( tr.cells ).forEach( ( td ) => {
				const name = td.colSpan > 1 ? '' : names[ col ] || '';
				if ( td.getAttribute( 'data-label' ) !== name && ! td.hasAttribute( 'data-own-label' ) ) {
					if ( name ) {
						td.setAttribute( 'data-label', name );
					} else {
						td.removeAttribute( 'data-label' );
					}
				}
				col += td.colSpan || 1;
			} );
		} );
	} );
}

let queued = false;
function run() {
	queued = false;
	document.querySelectorAll( 'table.tbl' ).forEach( cellLabels );
}

export function labelTables( root ) {
	if ( typeof window === 'undefined' || ! window.MutationObserver || ! root ) {
		return;
	}
	const obs = new window.MutationObserver( () => {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( run );
		}
	} );
	obs.observe( root, { childList: true, subtree: true, characterData: true } );
	run();
}
