/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The advanced search bar on every list page: instant text search, smart filters, chips for
 * what is on with "Clear all", sort, a result count, "/" to jump into the search box, and
 * filters kept in the address (so a reload or a shared link opens the same list).
 *
 * One component for this plugin and add-ons (add-ons get it through window.bookaliaAdminUI.Toolbar).
 *
 * Filters: [ { key, label, value, opts: [ [ value, label, group ] ], type } ]. The value "all" (or "")
 * means off; the filter's label is the "all" option ("Any status"). An option's
 * optional group puts it under a heading with the options next to it, a fourth item names
 * the main heading that group sits under, and a true fifth item marks a sub option. type "date" is a date
 * range: presets plus Custom, see dateRange().
 * Sort: { value, opts: [ [ value, label ] ], onChange }.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Icon } from '../icons';

const pad = ( n ) => String( n ).padStart( 2, '0' );
const ymd = ( d ) => d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
const shift = ( d, n ) => {
	const x = new Date( d.getFullYear(), d.getMonth(), d.getDate(), 12 );
	x.setDate( x.getDate() + n );
	return x;
};
const isDay = ( s ) => /^\d{4}-\d{2}-\d{2}$/.test( String( s || '' ) );

/** Date range presets, in the order they show. */
export const DATE_PRESETS = () => [
	[ 'today', __( 'Today', 'bookalia' ) ],
	[ 'tomorrow', __( 'Tomorrow', 'bookalia' ) ],
	[ 'next7', __( 'Next 7 days', 'bookalia' ) ],
	[ 'last7', __( 'Last 7 days', 'bookalia' ) ],
	[ 'last30', __( 'Last 30 days', 'bookalia' ) ],
	[ 'month', __( 'This month', 'bookalia' ) ],
	[ 'custom', __( 'Pick dates', 'bookalia' ) ],
];

/**
 * The first and last day (Y-m-d, both included) of a date filter value, or null for any date.
 * Values: today, tomorrow, next7, last7, last30, month, or "2026-01-01..2026-01-31" (either
 * side may be empty).
 *
 * @param {string} value Filter value.
 * @param {Date}   now   Today (for tests).
 * @return {?Array} [ from, to ] with '' for an open side.
 */
export function dateRange( value, now ) {
	const t = now || new Date();
	switch ( value ) {
		case 'today':
			return [ ymd( t ), ymd( t ) ];
		case 'tomorrow':
			return [ ymd( shift( t, 1 ) ), ymd( shift( t, 1 ) ) ];
		case 'next7':
			return [ ymd( t ), ymd( shift( t, 6 ) ) ];
		case 'last7':
			return [ ymd( shift( t, -6 ) ), ymd( t ) ];
		case 'last30':
			return [ ymd( shift( t, -29 ) ), ymd( t ) ];
		case 'month':
			return [ ymd( new Date( t.getFullYear(), t.getMonth(), 1, 12 ) ), ymd( new Date( t.getFullYear(), t.getMonth() + 1, 0, 12 ) ) ];
	}
	const m = String( value || '' ).split( '..' );
	if ( 2 === m.length && ( isDay( m[ 0 ] ) || isDay( m[ 1 ] ) ) ) {
		return [ isDay( m[ 0 ] ) ? m[ 0 ] : '', isDay( m[ 1 ] ) ? m[ 1 ] : '' ];
	}
	return null;
}

/**
 * Is a day (Y-m-d, or a date time that starts with one) inside a date filter value?
 *
 * @param {string} value Filter value.
 * @param {string} day   Day.
 * @return {boolean} True when it matches or the filter is off.
 */
export function inDates( value, day ) {
	const r = dateRange( value );
	if ( ! r ) {
		return true;
	}
	const d = String( day || '' ).slice( 0, 10 );
	if ( ! isDay( d ) ) {
		return false;
	}
	return ( ! r[ 0 ] || d >= r[ 0 ] ) && ( ! r[ 1 ] || d <= r[ 1 ] );
}

const off = ( v ) => undefined === v || null === v || '' === v || 'all' === v;

// Hash routes look like #/bookings?q=anna&f_staff=3&sort=new. Our keys: q, sort, f_<key>.
const OURS = /^(q|sort|f_.+)$/;
const readHash = () => {
	const h = window.location.hash || '';
	const at = h.indexOf( '?' );
	return { path: at >= 0 ? h.slice( 0, at ) : h, params: new window.URLSearchParams( at >= 0 ? h.slice( at + 1 ) : '' ) };
};

/**
 * Keep the search, filters and sort in the address, and put them back on load.
 *
 * @param {Object} props Toolbar props.
 */
function useUrlState( { q, onQ, filters, onFilter, sort, enabled } ) {
	const pending = useRef( null );
	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		if ( null === pending.current ) {
			pending.current = {};
			readHash().params.forEach( ( v, k ) => {
				if ( OURS.test( k ) ) {
					pending.current[ k ] = v;
				}
			} );
		}
		const p = pending.current;
		// Put back one value per render: screens often keep filters in one object, so two
		// changes in the same moment would undo each other.
		let changed = false;
		Object.keys( p ).some( ( k ) => {
			const v = p[ k ];
			if ( 'q' === k ) {
				delete p[ k ];
				if ( onQ && v !== q ) {
					onQ( v );
					changed = true;
				}
			} else if ( 'sort' === k ) {
				if ( ! sort ) {
					return false;
				}
				delete p[ k ];
				if ( v !== sort.value && sort.opts.some( ( o ) => o[ 0 ] === v ) ) {
					sort.onChange( v );
					changed = true;
				}
			} else {
				const f = filters.find( ( x ) => 'f_' + x.key === k );
				if ( ! f ) {
					return false; // Its options may still be loading.
				}
				delete p[ k ];
				const ok = 'date' === f.type ? !! dateRange( v ) : f.opts.some( ( o ) => String( o[ 0 ] ) === v );
				if ( ok && String( f.value ) !== v && onFilter ) {
					onFilter( f.key, v );
					changed = true;
				}
			}
			return changed;
		} );
		if ( changed ) {
			return;
		}
		const { path, params } = readHash();
		if ( ! path ) {
			return;
		}
		const next = new window.URLSearchParams();
		params.forEach( ( v, k ) => {
			if ( ! OURS.test( k ) ) {
				next.append( k, v );
			}
		} );
		if ( q && q.trim() ) {
			next.set( 'q', q );
		}
		filters.forEach( ( f ) => {
			if ( ! off( f.value ) ) {
				next.set( 'f_' + f.key, String( f.value ) );
			}
		} );
		if ( sort && sort.value && sort.opts.length && sort.value !== sort.opts[ 0 ][ 0 ] ) {
			next.set( 'sort', sort.value );
		}
		Object.keys( p ).forEach( ( k ) => next.set( k, p[ k ] ) );
		const str = next.toString();
		const url = path + ( str ? '?' + str : '' );
		if ( url !== window.location.hash ) {
			window.history.replaceState( window.history.state, '', url );
		}
	} );
}

/**
 * One filter dropdown: the filter's label is the "all" option. Options with a group sit under
 * a heading (see optGroups); options in a subheading sit further right.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.f        The filter: key, label, value, opts.
 * @param {Function} props.onFilter Called with the key and the new value.
 * @return {Element} The dropdown.
 */
export function FilterSelect( { f, onFilter } ) {
	return (
		<div className="fsel">
			<select aria-label={ f.label } className={ off( f.value ) ? '' : 'on' } value={ off( f.value ) ? 'all' : String( f.value ) } onChange={ ( e ) => onFilter( f.key, e.target.value ) }>
				<option value="all">{ f.label }</option>
				{ optGroups( f.opts ).map( ( g, i ) => {
					const items = g.opts.map( ( o ) => (
						<option key={ o[ 0 ] } value={ o[ 0 ] }>
							{ /* The picked one has no indent, so the closed box shows its name with no gap. */ indent( g, o, f.value ) + o[ 1 ] }
						</option>
					) );
					return g.label ? (
						<optgroup key={ 'g' + i } label={ g.label }>
							{ items }
						</optgroup>
					) : (
						<Fragment key={ 'g' + i }>{ items }</Fragment>
					);
				} ) }
			</select>
			<Icon d="down" size={ 14 } width={ 2.6 } />
		</div>
	);
}

/**
 * The space before an option: options under a subheading sit further right, and an option
 * marked as a sub option (fifth item, like a subcategory) gets a small tree line. The picked
 * one has none, so the closed box shows its name with no gap.
 *
 * @param {Object} g     The option's group.
 * @param {Array}  o     The option.
 * @param {string} value The picked value.
 * @return {string} Spaces, or ''.
 */
function indent( g, o, value ) {
	if ( String( o[ 0 ] ) === String( value ) ) {
		return '';
	}
	if ( o[ 4 ] ) {
		return '\u00a0\u00a0\u00a0\u2514\u00a0';
	}
	return g.sub ? '\u00a0\u00a0\u00a0\u00a0\u00a0' : '';
}

/**
 * Next options with the same group (third item) go together under one heading.
 *
 * @param {Array} opts [ [ value, label, group, main group ] ].
 * @return {Array} [ { label, sub, opts } ], sub when the group sits under a main heading.
 */
function optGroups( opts ) {
	const out = [];
	let main = '';
	opts.forEach( ( o ) => {
		const label = o[ 2 ] || '';
		// A subheading's main heading (fourth item) shows once, even with no options of its own.
		const top = o[ 3 ] || label;
		if ( top && top !== main && top !== label ) {
			out.push( { label: top, sub: false, opts: [] } );
		}
		main = top;
		const last = out[ out.length - 1 ];
		if ( last && last.label === label ) {
			last.opts.push( o );
		} else {
			out.push( { label, sub: top !== label, opts: [ o ] } );
		}
	} );
	return out;
}

function DateFilter( { f, onFilter } ) {
	const r = dateRange( f.value );
	const preset = off( f.value ) ? 'all' : DATE_PRESETS().some( ( o ) => o[ 0 ] === f.value ) ? f.value : 'custom';
	const [ custom, setCustom ] = useState( 'custom' === preset );
	const show = custom || 'custom' === preset;
	const pick = ( v ) => {
		if ( 'custom' === v ) {
			setCustom( true );
			const t = ymd( new Date() );
			onFilter( f.key, t + '..' + t );
			return;
		}
		setCustom( false );
		onFilter( f.key, v );
	};
	const side = ( i, v ) => {
		const now = r || [ '', '' ];
		const next = i ? [ now[ 0 ], v ] : [ v, now[ 1 ] ];
		onFilter( f.key, next[ 0 ] || next[ 1 ] ? next.join( '..' ) : 'all' );
	};
	return (
		<Fragment>
			<div className="fsel">
				<select aria-label={ f.label } className={ 'all' === preset ? '' : 'on' } value={ preset } onChange={ ( e ) => pick( e.target.value ) }>
					<option value="all">{ f.label }</option>
					{ DATE_PRESETS().map( ( o ) => (
						<option key={ o[ 0 ] } value={ o[ 0 ] }>
							{ o[ 1 ] }
						</option>
					) ) }
				</select>
				<Icon d="down" size={ 14 } width={ 2.6 } />
			</div>
			{ show && (
				<span className="sb-dates">
					<input type="date" className="tin" aria-label={ __( 'From', 'bookalia' ) } value={ r ? r[ 0 ] : '' } onChange={ ( e ) => side( 0, e.target.value ) } />
					<span aria-hidden="true">-</span>
					<input type="date" className="tin" aria-label={ __( 'To', 'bookalia' ) } value={ r ? r[ 1 ] : '' } onChange={ ( e ) => side( 1, e.target.value ) } />
				</span>
			) }
		</Fragment>
	);
}

/** Words for a filter value on its chip. */
const chipText = ( f ) => {
	if ( 'date' === f.type ) {
		const preset = DATE_PRESETS().find( ( o ) => o[ 0 ] === f.value );
		if ( preset ) {
			return preset[ 1 ];
		}
		const r = dateRange( f.value ) || [ '', '' ];
		return r[ 0 ] && r[ 1 ] ? r[ 0 ] + ' - ' + r[ 1 ] : r[ 0 ] ? sprintf( /* translators: %s: a date. */ __( 'From %s', 'bookalia' ), r[ 0 ] ) : sprintf( /* translators: %s: a date. */ __( 'Until %s', 'bookalia' ), r[ 1 ] );
	}
	const o = f.opts.find( ( x ) => String( x[ 0 ] ) === String( f.value ) );
	return o ? o[ 1 ] : String( f.value );
};

/**
 * The search bar.
 *
 * @param {Object} props label, ph, noun, q, onQ, filters, onFilter, shown, total, sort, onClear, url, children.
 */
export default function SearchBar( { label, ph, noun, q = '', onQ, filters = [], onFilter, shown, total, sort, onClear, url = true, children } ) {
	const input = useRef( null );
	const [ open, setOpen ] = useState( false );
	const [ tick, setTick ] = useState( 0 );
	const clearing = useRef( false );
	const list = filters.filter( ( f ) => 'date' === f.type || ( f.opts && f.opts.length ) );
	const on = list.filter( ( f ) => ! off( f.value ) );
	const active = !! ( q && q.trim() ) || on.length > 0;
	useUrlState( { q, onQ, filters: list, onFilter, sort, enabled: url } );

	// "/" jumps into the search box, Escape empties it.
	useEffect( () => {
		const onKey = ( e ) => {
			if ( '/' !== e.key || e.ctrlKey || e.metaKey || e.altKey ) {
				return;
			}
			const t = e.target;
			const tag = t && t.tagName ? t.tagName.toLowerCase() : '';
			if ( 'input' === tag || 'textarea' === tag || 'select' === tag || ( t && t.isContentEditable ) || document.querySelector( '.drawer' ) ) {
				return;
			}
			if ( input.current ) {
				e.preventDefault();
				input.current.focus();
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [] );

	const clearAll = () => {
		if ( onClear ) {
			onClear();
			return;
		}
		if ( onQ ) {
			onQ( '' );
		}
		// One at a time (see the effect below), for screens that keep filters in one object.
		clearing.current = true;
		setTick( tick + 1 );
	};
	useEffect( () => {
		if ( ! clearing.current ) {
			return;
		}
		if ( on.length ) {
			onFilter( on[ 0 ].key, 'all' );
		} else {
			clearing.current = false;
		}
	} );
	const count = 'number' === typeof total ? ( active && 'number' === typeof shown ? sprintf( /* translators: 1: rows shown, 2: all rows. */ __( '%1$d of %2$d', 'bookalia' ), shown, total ) : sprintf( /* translators: 1: a number, 2: what is counted, like bookings. */ __( '%1$d %2$s', 'bookalia' ), total, noun || '' ) ) : '';

	return (
		<div className={ 'ptool sbar glass' + ( open ? ' open' : '' ) } role="search" aria-label={ label }>
			<div className="sb-main">
				<div className="sbox">
					<Icon d="search" size={ 18 } width={ 2 } />
					<input
						ref={ input }
						id="pg-search"
						type="search"
						aria-label={ ph }
						placeholder={ ph }
						value={ q }
						onChange={ ( e ) => onQ && onQ( e.target.value ) }
						onKeyDown={ ( e ) => {
							if ( 'Escape' === e.key && q && onQ ) {
								e.preventDefault();
								onQ( '' );
							}
						} }
						autoComplete="off"
						aria-keyshortcuts="/"
					/>
					{ q ? (
						<button type="button" className="sb-x" aria-label={ __( 'Clear search', 'bookalia' ) } onClick={ () => onQ && onQ( '' ) }>
							<Icon d="close" size={ 14 } width={ 2.4 } />
						</button>
					) : (
						<kbd className="sb-key" title={ __( 'Press / to search', 'bookalia' ) }>
							/
						</kbd>
					) }
				</div>
				{ ( list.length > 0 || sort ) && (
					<button type="button" className={ 'btn sb-more' + ( on.length ? ' on' : '' ) } aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
						<Icon d="sliders" size={ 16 } width={ 2.2 } />
						<span>{ on.length ? sprintf( /* translators: %d: number of filters on. */ __( 'Filters (%d)', 'bookalia' ), on.length ) : __( 'Filters', 'bookalia' ) }</span>
					</button>
				) }
			</div>
			<div className="sb-filters">
				{ list.map( ( f ) =>
					'date' === f.type ? (
						<DateFilter key={ f.key } f={ f } onFilter={ onFilter } />
					) : (
						<FilterSelect key={ f.key } f={ f } onFilter={ onFilter } />
					)
				) }
				{ sort && sort.opts.length > 1 && (
					<div className="fsel sb-sort">
						<select aria-label={ __( 'Sort', 'bookalia' ) } value={ sort.value } onChange={ ( e ) => sort.onChange( e.target.value ) }>
							{ sort.opts.map( ( o ) => (
								<option key={ o[ 0 ] } value={ o[ 0 ] }>
									{ sprintf( /* translators: %s: sort order, like Newest first. */ __( 'Sort: %s', 'bookalia' ), o[ 1 ] ) }
								</option>
							) ) }
						</select>
						<Icon d="down" size={ 14 } width={ 2.6 } />
					</div>
				) }
				{ children }
			</div>
			{ count && (
				<span className="tcount" aria-live="polite">
					{ count }
				</span>
			) }
			{ active && (
				<div className="sb-chips">
					{ q && q.trim() && (
						<button type="button" className="sb-chip" onClick={ () => onQ && onQ( '' ) } aria-label={ sprintf( /* translators: %s: what was searched for. */ __( 'Remove search: %s', 'bookalia' ), q ) }>
							<span>{ '"' + q.trim() + '"' }</span>
							<Icon d="close" size={ 12 } width={ 2.6 } />
						</button>
					) }
					{ on.map( ( f ) => (
						<button key={ f.key } type="button" className="sb-chip" onClick={ () => onFilter( f.key, 'all' ) } aria-label={ sprintf( /* translators: %s: a filter, like Paid. */ __( 'Remove filter: %s', 'bookalia' ), chipText( f ) ) }>
							<span>{ chipText( f ) }</span>
							<Icon d="close" size={ 12 } width={ 2.6 } />
						</button>
					) ) }
					<button type="button" className="btn sm gh sb-clear" onClick={ clearAll }>
						{ __( 'Clear all', 'bookalia' ) }
					</button>
				</div>
			) }
		</div>
	);
}

/**
 * List state for a screen that filters on the browser side: search, filters and sort, with
 * safe updates (many changes at once never undo each other).
 *
 * @param {Object} defaults Filter values, like { status: 'all' }.
 * @param {string} sort0    First sort value.
 * @return {Object} { q, setQ, f, setFilter, sort, setSort, clear }
 */
export function useListState( defaults, sort0 ) {
	const [ q, setQ ] = useState( '' );
	const [ f, setF ] = useState( defaults || {} );
	const [ sort, setSort ] = useState( sort0 || '' );
	return {
		q,
		setQ,
		f,
		setFilter: ( key, value ) => setF( ( now ) => Object.assign( {}, now, { [ key ]: value } ) ),
		sort,
		setSort,
		clear: () => {
			setQ( '' );
			setF( defaults || {} );
		},
	};
}

/**
 * Sort a copy of a list by a key function.
 *
 * @param {Array}    items List.
 * @param {Function} key   Item => value.
 * @param {boolean}  desc  Highest first.
 * @return {Array} Sorted copy.
 */
export function sortBy( items, key, desc ) {
	const out = items.slice();
	out.sort( ( a, b ) => {
		const x = key( a );
		const y = key( b );
		const c = 'number' === typeof x && 'number' === typeof y ? x - y : String( x || '' ).localeCompare( String( y || '' ), undefined, { numeric: true, sensitivity: 'base' } );
		return desc ? -c : c;
	} );
	return out;
}
