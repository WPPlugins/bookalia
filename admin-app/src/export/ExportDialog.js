/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The one Download dialog for every list in the admin. Pick the fields, put them in order,
 * pick a date range, then download a CSV or PDF file. The last choice is kept per list.
 *
 * Open it with openExport( { dataset, filters, title, notes } ). An add-on uses the same
 * function through window.bookaliaAdminUI.openExport.
 */
import { createElement, Fragment, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../api';
import Drawer from '../shell/Drawer';
import { Icon } from '../icons';
import { loc } from '../locale';

const EVENT = 'bookalia:export-open';

const boot = () => window.bookaliaAdmin || {};

/**
 * Whether the person signed in may use Download buttons.
 *
 * @return {boolean} Allowed.
 */
export const canExport = () => {
	const access = boot().access;
	return ! access || !! access.export;
};

/**
 * Which dataset a screen's Download button opens, when the screen does not open it itself.
 * An add-on adds its screens with the bookalia.admin.exports filter.
 *
 * @return {Object} Screen => dataset id.
 */
export const exportMap = () =>
	applyFilters( 'bookalia.admin.exports', {
		customers: 'customers',
		appointments: 'bookings',
		payments: 'payments',
		services: 'services',
	} );

/**
 * Open the Download dialog.
 *
 * @param {Object} opts         Options.
 * @param {string} opts.dataset Dataset id, like customers.
 * @param {Object} opts.filters The screen's current list filters (search, status and so on).
 * @param {string} opts.title   Optional title.
 * @param {Array}  opts.notes   Optional filter lines for the PDF, like "Status: Confirmed".
 */
export function openExport( opts ) {
	window.dispatchEvent( new window.CustomEvent( EVENT, { detail: opts || {} } ) );
}

const iso = ( d ) => d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
const pretty = ( s ) => {
	const p = String( s || '' ).split( '-' );
	return 3 === p.length ? new Date( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ).toLocaleDateString( loc(), { day: 'numeric', month: 'short', year: 'numeric' } ) : '';
};

// Date ranges counted back from today. The first one keeps the page's own filters.
const presets = () => {
	const t = new Date();
	const y = t.getFullYear();
	const m = t.getMonth();
	return [
		[ __( 'Any date', 'bookalia' ), '', '' ],
		[ __( 'This month', 'bookalia' ), iso( new Date( y, m, 1 ) ), iso( new Date( y, m + 1, 0 ) ) ],
		[ __( 'Last month', 'bookalia' ), iso( new Date( y, m - 1, 1 ) ), iso( new Date( y, m, 0 ) ) ],
		[ __( 'Last 3 months', 'bookalia' ), iso( new Date( y, m - 3, t.getDate() ) ), iso( t ) ],
		[ __( 'This year', 'bookalia' ), iso( new Date( y, 0, 1 ) ), iso( new Date( y, 11, 31 ) ) ],
	];
};

const FORMAT_LABELS = () => ( {
	csv: __( 'Download CSV', 'bookalia' ),
	pdf: __( 'Download PDF', 'bookalia' ),
} );

// Send the choice and save the file the server sends back.
async function postFile( path, data ) {
	const res = await window.fetch( String( boot().restUrl || '' ) + path + ( String( boot().restUrl ).indexOf( '?' ) >= 0 ? '&' : '?' ) + '_locale=user', {
		method: 'POST',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': boot().nonce || '', 'Content-Type': 'application/json' },
		body: JSON.stringify( data ),
	} );
	if ( ! res.ok ) {
		let message = __( 'We could not make the file. Try again.', 'bookalia' );
		try {
			const body = await res.json();
			message = body && body.message ? body.message : message;
		} catch ( e ) {}
		throw new Error( message );
	}
	const blob = await res.blob();
	const m = /filename="([^"]+)"/.exec( res.headers.get( 'Content-Disposition' ) || '' );
	const name = m ? m[ 1 ] : 'bookalia-download';
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL( blob );
	link.download = name;
	document.body.appendChild( link );
	link.click();
	link.remove();
	window.setTimeout( () => URL.revokeObjectURL( link.href ), 4000 );
	return { name, rows: parseInt( res.headers.get( 'X-Bookalia-Rows' ) || '0', 10 ) };
}

export function ExportDialog( { dataset, filters, title, notes, flash, onClose } ) {
	const [ info, setInfo ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ order, setOrder ] = useState( [] );
	const [ q, setQ ] = useState( '' );
	const [ range, setRange ] = useState( 0 );
	const [ from, setFrom ] = useState( '' );
	const [ to, setTo ] = useState( '' );
	const [ count, setCount ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const list = presets();
	const custom = -1 === range;
	const dates = custom ? [ from, to ] : [ list[ range ][ 1 ], list[ range ][ 2 ] ];
	const badDates = custom && ( ! from || ! to || from > to );

	const query = ( extra ) => api( 'export/' + dataset, { query: Object.assign( { filters: JSON.stringify( filters || {} ) }, extra || {} ) } );

	useEffect( () => {
		query()
			.then( ( d ) => {
				setInfo( d );
				setCount( d.count );
				const known = d.fields.map( ( f ) => f.id );
				const saved = ( d.saved || [] ).filter( ( id ) => known.indexOf( id ) >= 0 );
				setOrder( saved.length ? saved : d.fields.filter( ( f ) => f.default ).map( ( f ) => f.id ) );
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [ dataset ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Count again when the date range changes.
	useEffect( () => {
		if ( ! info || badDates ) {
			return;
		}
		query( { from: dates[ 0 ], to: dates[ 1 ] } )
			.then( ( d ) => setCount( d.count ) )
			.catch( () => {} );
	}, [ range, from, to ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const groups = useMemo( () => {
		const out = [];
		( info ? info.fields : [] ).forEach( ( f ) => {
			let g = out.find( ( x ) => x.name === f.group );
			if ( ! g ) {
				g = { name: f.group, fields: [] };
				out.push( g );
			}
			g.fields.push( f );
		} );
		return out;
	}, [ info ] );

	const byId = {};
	( info ? info.fields : [] ).forEach( ( f ) => {
		byId[ f.id ] = f;
	} );
	const term = q.trim().toLowerCase();
	const on = ( id ) => order.indexOf( id ) >= 0;
	const toggle = ( id ) => setOrder( on( id ) ? order.filter( ( x ) => x !== id ) : order.concat( [ id ] ) );
	const setGroup = ( g, yes ) => {
		const ids = g.fields.map( ( f ) => f.id );
		setOrder( yes ? order.concat( ids.filter( ( id ) => ! on( id ) ) ) : order.filter( ( id ) => ids.indexOf( id ) < 0 ) );
	};
	const move = ( i, by ) => {
		const j = i + by;
		if ( j < 0 || j >= order.length ) {
			return;
		}
		const next = order.slice();
		next[ i ] = order[ j ];
		next[ j ] = order[ i ];
		setOrder( next );
	};

	const label = info ? info.label : '';
	const noun = info ? info.noun : '';
	const heading = title || sprintf( /* translators: %s: what is downloaded, like Customers. */ __( 'Download %s', 'bookalia' ), label );
	const usingFilters = filters && Object.keys( filters ).some( ( k ) => filters[ k ] !== '' && filters[ k ] !== 'all' && filters[ k ] !== 0 && filters[ k ] !== undefined );
	const countText =
		null === count
			? __( 'Counting...', 'bookalia' )
			: sprintf(
					usingFilters || range
						? /* translators: 1: a number, 2: what is counted, like customers. */ __( '%1$s %2$s, using your current filters', 'bookalia' )
						: /* translators: 1: a number, 2: what is counted, like customers. */ __( '%1$s %2$s', 'bookalia' ),
					Number( count ).toLocaleString( loc() ),
					noun
			  );

	const download = ( format ) => {
		if ( ! order.length || badDates || busy ) {
			return;
		}
		setBusy( format );
		const lines = ( notes || [] ).slice();
		if ( filters && filters.search ) {
			lines.push( sprintf( /* translators: %s: search words. */ __( 'Search: %s', 'bookalia' ), filters.search ) );
		}
		if ( dates[ 0 ] && dates[ 1 ] ) {
			lines.push( sprintf( /* translators: 1: start date, 2: end date. */ __( '%1$s to %2$s', 'bookalia' ), pretty( dates[ 0 ] ), pretty( dates[ 1 ] ) ) );
		}
		postFile( 'export', { dataset, fields: order, filters: filters || {}, format, from: dates[ 0 ], to: dates[ 1 ], notes: lines } )
			.then( ( d ) => {
				flash( sprintf( /* translators: 1: file name, 2: number of rows. */ __( 'Downloaded %1$s (%2$d rows)', 'bookalia' ), d.name, d.rows ) );
				onClose();
			} )
			.catch( ( e ) => {
				setBusy( '' );
				flash( e.message );
			} );
	};

	const formats = info ? info.formats : [ 'pdf', 'csv' ];
	const labels = FORMAT_LABELS();
	const pdfCapped = info && null !== count && count > info.pdf_max;

	return (
		<Drawer
			title={ heading }
			help={ countText }
			onClose={ onClose }
			footer={
				<Fragment>
					<div className="sum">
						<b style={ { display: 'block' } } aria-live="polite">
							{ busy
								? __( 'Making your file...', 'bookalia' )
								: sprintf(
										/* translators: %d: number of columns. */
										_n( '%d column', '%d columns', order.length, 'bookalia' ),
										order.length
								  ) }
						</b>
						<span className={ ! order.length || badDates ? 'err' : 'muted' } style={ { fontSize: 13 } }>
							{ ! order.length && __( 'Pick at least one field.', 'bookalia' ) }
							{ order.length > 0 && badDates && __( 'The start date needs to be on or before the end date.', 'bookalia' ) }
							{ order.length > 0 && ! badDates && pdfCapped && sprintf( /* translators: %s: a number. */ __( 'The PDF shows the first %s rows. Use CSV for all of them.', 'bookalia' ), Number( info.pdf_max ).toLocaleString( loc() ) ) }
						</span>
					</div>
					<div className="xp-btns">
						{ formats.map( ( f ) => (
							<button key={ f } type="button" className={ 'btn' + ( 'csv' === f ? ' dk' : '' ) } disabled={ ! info || ! order.length || badDates || !! busy } onClick={ () => download( f ) } aria-busy={ busy === f }>
								{ busy === f ? <span className="xp-spin" aria-hidden="true" /> : <Icon d="download" size={ 16 } width={ 2.2 } /> }
								{ labels[ f ] || sprintf( /* translators: %s: file type. */ __( 'Download %s', 'bookalia' ), ( info.names && info.names[ f ] ) || f.toUpperCase() ) }
							</button>
						) ) }
					</div>
				</Fragment>
			}
		>
			{ error && <p className="err">{ error }</p> }
			{ ! info && ! error && <p className="muted">{ __( 'Loading...', 'bookalia' ) }</p> }
			{ info && (
				<Fragment>
					{ info.dates && (
						<div className="xp-sec">
							<div className="kn">{ __( 'Date range', 'bookalia' ) }</div>
							<div className="pick">
								{ list.map( ( p, i ) => (
									<button key={ p[ 0 ] } type="button" className={ 'opt' + ( range === i ? ' on' : '' ) } aria-pressed={ range === i } onClick={ () => setRange( i ) }>
										{ p[ 0 ] }
									</button>
								) ) }
								<button
									type="button"
									className={ 'opt' + ( custom ? ' on' : '' ) }
									aria-pressed={ custom }
									onClick={ () => {
										setRange( -1 );
										if ( ! from ) {
											setFrom( list[ 1 ][ 1 ] );
											setTo( iso( new Date() ) );
										}
									} }
								>
									{ __( 'Custom', 'bookalia' ) }
								</button>
							</div>
							{ custom && (
								<div className="xp-dates">
									<div className="field">
										<label htmlFor="xp-from">{ __( 'From', 'bookalia' ) }</label>
										<input id="xp-from" type="date" value={ from } onChange={ ( e ) => setFrom( e.target.value ) } />
									</div>
									<div className="field">
										<label htmlFor="xp-to">{ __( 'To', 'bookalia' ) }</label>
										<input id="xp-to" type="date" value={ to } onChange={ ( e ) => setTo( e.target.value ) } />
									</div>
								</div>
							) }
						</div>
					) }

					<div className="xp-sec">
						<div className="kn">{ __( 'Fields', 'bookalia' ) }</div>
						<div className="sbox xp-find">
							<Icon d="search" size={ 16 } width={ 2 } />
							<input type="search" value={ q } onChange={ ( e ) => setQ( e.target.value ) } placeholder={ __( 'Find a field', 'bookalia' ) } aria-label={ __( 'Find a field', 'bookalia' ) } autoComplete="off" />
						</div>
						{ groups.map( ( g ) => {
							const shown = g.fields.filter( ( f ) => ! term || f.label.toLowerCase().indexOf( term ) >= 0 );
							if ( ! shown.length ) {
								return null;
							}
							return (
								<fieldset key={ g.name } className="xp-grp">
									<legend>
										<span>{ g.name }</span>
										<span className="xp-all">
											<button type="button" className="lnk" onClick={ () => setGroup( g, true ) }>
												{ __( 'Select all', 'bookalia' ) }
											</button>
											<button type="button" className="lnk" onClick={ () => setGroup( g, false ) }>
												{ __( 'None', 'bookalia' ) }
											</button>
										</span>
									</legend>
									<div className="xp-list">
										{ shown.map( ( f ) => (
											<label key={ f.id } className={ 'xp-f' + ( on( f.id ) ? ' on' : '' ) }>
												<input type="checkbox" className="cbx" checked={ on( f.id ) } onChange={ () => toggle( f.id ) } />
												<span>{ f.label }</span>
											</label>
										) ) }
									</div>
								</fieldset>
							);
						} ) }
					</div>

					{ order.length > 1 && (
						<div className="xp-sec">
							<div className="kn">{ __( 'Column order', 'bookalia' ) }</div>
							<ol className="xp-order">
								{ order.map( ( id, i ) => (
									<li key={ id }>
										<span className="xp-n">{ i + 1 }</span>
										<span className="xp-l">{ byId[ id ] ? byId[ id ].label : id }</span>
										<button type="button" className="ibtn" disabled={ 0 === i } onClick={ () => move( i, -1 ) } aria-label={ sprintf( /* translators: %s: field name. */ __( 'Move %s up', 'bookalia' ), byId[ id ] ? byId[ id ].label : id ) }>
											<span className="xp-up">
												<Icon d="down" size={ 15 } width={ 2.4 } />
											</span>
										</button>
										<button type="button" className="ibtn" disabled={ i === order.length - 1 } onClick={ () => move( i, 1 ) } aria-label={ sprintf( /* translators: %s: field name. */ __( 'Move %s down', 'bookalia' ), byId[ id ] ? byId[ id ].label : id ) }>
											<Icon d="down" size={ 15 } width={ 2.4 } />
										</button>
									</li>
								) ) }
							</ol>
						</div>
					) }
				</Fragment>
			) }
		</Drawer>
	);
}

/**
 * Lives once in the app shell and shows the dialog when openExport() is called.
 *
 * @param {Object}   props       Props.
 * @param {Function} props.flash Toast.
 */
export function ExportHost( { flash } ) {
	const [ opts, setOpts ] = useState( null );
	useEffect( () => {
		const onOpen = ( e ) => {
			if ( e.detail && e.detail.dataset && canExport() ) {
				setOpts( Object.assign( { key: Date.now() }, e.detail ) );
			}
		};
		window.addEventListener( EVENT, onOpen );
		return () => window.removeEventListener( EVENT, onOpen );
	}, [] );
	if ( ! opts ) {
		return null;
	}
	return <ExportDialog key={ opts.key } dataset={ opts.dataset } filters={ opts.filters } title={ opts.title } notes={ opts.notes } flash={ flash } onClose={ () => setOpts( null ) } />;
}
