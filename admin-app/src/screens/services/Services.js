/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Services: category tabs and service cards, plus the Add or Edit service drawer.
 */
import { createElement, Fragment, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Icon } from '../../icons';
import { tileFor } from '../../screens';
import Drawer, { Section } from '../../shell/Drawer';
import { Toolbar } from '../../shell/PageHeader';
import Empty from '../Empty';
import { LoadError } from '../parts';
import { ChipPick, currencyLabel, Field, fmtDur, Foot, money, Select, Stepper, toCents, Toggles, useSetup } from './parts';
import { prefs } from '../../prefs';
import HoursEditor from '../HoursEditor';
import { defaultWeek, toRows, toWeek, weekOk } from '../locationHours';

const serviceLength = () => parseInt( prefs().serviceLength, 10 ) || 60;
// What a new service starts with. The business type sets these (Settings, Booking defaults).
const fresh = ( key, fallback ) => {
	const v = ( prefs().newService || {} )[ key ];
	return undefined === v || null === v ? fallback : v;
};
import { term } from '../../term';
import { rowOpen } from '../../table';
import { byIds, catLabel, catTree, flatTree, withChildren } from './tree';

// The category tab to open next time Services shows, set by "See services".
let wantedCategory = 0;
export const showCategory = ( id ) => {
	wantedCategory = id;
};

const BUFFERS = [ 0, 5, 10, 15, 20, 30 ].map( ( n ) => [ n, n ? sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'bookalia' ), n ) : __( 'None', 'bookalia' ) ] );
const NOTICE = [
	[ 0, __( 'Any time', 'bookalia' ) ],
	[ 60, __( '1 hour before', 'bookalia' ) ],
	[ 120, __( '2 hours before', 'bookalia' ) ],
	[ 720, __( '12 hours before', 'bookalia' ) ],
	[ 1440, __( '24 hours before', 'bookalia' ) ],
	[ 2880, __( '48 hours before', 'bookalia' ) ],
];
const PRESETS = [ 30, 45, 60, 75, 90, 120 ];
const STEPS = [ 5, 10, 15, 20, 30, 60 ];

// Keep a saved notice time in the list even when it is not one of the usual ones.
const noticeOpts = ( v ) => ( NOTICE.some( ( o ) => o[ 0 ] === v ) ? NOTICE : NOTICE.concat( [ [ v, sprintf( /* translators: %s: a length of time, like 2 hours. */ __( '%s before', 'bookalia' ), fmtDur( v ) ) ] ] ) );

export default function Services( { stamp, openDrawer } ) {
	const setup = useSetup( stamp );
	const [ cats, setCats ] = useState( null );
	const [ items, setItems ] = useState( null );
	const [ tab, setTab ] = useState( 0 );
	const [ q, setQ ] = useState( '' );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		Promise.all( [ api( 'categories' ), api( 'services' ) ] )
			.then( ( [ c, s ] ) => {
				setCats( c.items );
				setItems( s.items );
				if ( wantedCategory ) {
					setTab( wantedCategory );
					wantedCategory = 0;
				}
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [ stamp ] );

	if ( error ) {
		return <Empty title={ term( 'service', 'plural', true ) } help={ error } />;
	}
	if ( ! cats || ! items ) {
		return <p className="muted">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading %s…', 'bookalia' ), term( 'service', 'plural' ) ) }</p>;
	}
	if ( ! items.length ) {
		return <Empty pose="point" title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s yet', 'bookalia' ), term( 'service', 'plural' ) ) } help={ sprintf( /* translators: %1$s, %2$s, %3$s: business words, like service or client. */ __( 'Add your first %1$s with the Add %2$s button. Lia will show it on your %3$s form.', 'bookalia' ), term( 'service' ), term( 'service' ), term( 'booking' ) ) } />;
	}

	const byId = byIds( cats );
	const catName = {};
	cats.forEach( ( c ) => ( catName[ c.id ] = catLabel( c, byId ) ) );
	const tree = catTree( cats );
	// Main categories are tabs. Picking one with subcategories shows a second row.
	const inCat = ( v, id ) => withChildren( id, cats ).indexOf( v.category_id ) >= 0;
	const tabs = [ { id: 0, label: __( 'All', 'bookalia' ), n: items.length } ].concat( tree.map( ( n ) => ( { id: n.cat.id, label: n.cat.name, n: items.filter( ( v ) => inCat( v, n.cat.id ) ).length } ) ) );
	const tabCat = byId[ tab ];
	const mainId = tabCat && tabCat.parent_id && byId[ tabCat.parent_id ] ? tabCat.parent_id : tab;
	const current = tabs.some( ( t ) => t.id === mainId ) ? tab : 0;
	const main = current ? mainId : 0;
	const node = tree.find( ( n ) => n.cat.id === main );
	const subs = node && node.children.length ? [ { id: main, label: __( 'All in this category', 'bookalia' ), n: items.filter( ( v ) => inCat( v, main ) ).length } ].concat( node.children.map( ( c ) => ( { id: c.id, label: c.name, n: items.filter( ( v ) => v.category_id === c.id ).length } ) ) ) : [];
	const search = q.trim().toLowerCase();
	const shown = items.filter( ( v ) => ( ! current || ( current === main ? inCat( v, current ) : v.category_id === current ) ) && ( ! search || v.name.toLowerCase().indexOf( search ) >= 0 ) );

	return (
		<Fragment>
			<Toolbar label={ term( 'service', 'plural', true ) } ph={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Search %s', 'bookalia' ), term( 'service', 'plural' ) ) } noun={ term( 'service', 'plural' ) } q={ q } onQ={ setQ } shown={ shown.length } total={ items.length } />
			<div className="tabs" role="group" aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s category', 'bookalia' ), term( 'service', 'singular', true ) ) }>
				{ tabs.map( ( t ) => (
					<button type="button" key={ t.id } className={ 'tab' + ( main === t.id ? ' on' : '' ) } onClick={ () => setTab( t.id ) } aria-pressed={ main === t.id }>
						{ t.label }
						<span className="n">{ t.n }</span>
					</button>
				) ) }
			</div>
			{ subs.length > 0 && (
				<div className="tabs subtabs" role="group" aria-label={ __( 'Subcategories', 'bookalia' ) }>
					{ subs.map( ( t ) => (
						<button type="button" key={ t.id } className={ 'tab' + ( current === t.id ? ' on' : '' ) } onClick={ () => setTab( t.id ) } aria-pressed={ current === t.id }>
							{ t.label }
							<span className="n">{ t.n }</span>
						</button>
					) ) }
				</div>
			) }
			<div className="cgrid">
				{ shown.map( ( v ) => {
					let online = __( 'Admin only', 'bookalia' );
					if ( v.show_online ) {
						online = v.capacity > 1 ? sprintf( /* translators: %d: how many people. */ __( 'Group, up to %d', 'bookalia' ), v.capacity ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Online %s on', 'bookalia' ), term( 'booking' ) );
					}
					return (
						<div { ...rowOpen( () => openDrawer( 'services', v ), { key: v.id, className: 'card glass', style: { display: 'flex', flexDirection: 'column', gap: 12 } } ) }>
							<div style={ { display: 'flex', justifyContent: 'space-between', gap: 10 } }>
								<div style={ { minWidth: 0 } }>
									<div className="kn" style={ { textTransform: 'uppercase', letterSpacing: '.06em' } }>
										{ catName[ v.category_id ] || __( 'No category', 'bookalia' ) }
									</div>
									<div style={ { fontWeight: 700, fontSize: 17, marginTop: 2, overflowWrap: 'anywhere' } }>{ v.name }</div>
								</div>
								<div style={ { fontWeight: 800, fontSize: 19, whiteSpace: 'nowrap' } }>{ v.price_cents ? money( v.price_cents, setup ) : __( 'Free', 'bookalia' ) }</div>
							</div>
							<div className="chips" style={ { margin: 0 } }>
								<span className="pill p-mute">{ fmtDur( v.duration_min ) }</span>
								<span className="pill p-mute">
									{ v.buffer_after_min ? sprintf( /* translators: %d: minutes. */ __( '%d min clean up', 'bookalia' ), v.buffer_after_min ) : __( 'No clean up time', 'bookalia' ) }
								</span>
								<span className={ v.show_online ? 'pill p-in' : 'pill p-mute' }>{ online }</span>
								{ 'online' === v.place && <span className="pill p-mute">{ __( 'Online', 'bookalia' ) }</span> }
								{ 'customer' === v.place && <span className="pill p-mute">{ __( 'At their address', 'bookalia' ) }</span> }
								{ v.sample && <span className="pill p-pend">{ __( 'Sample', 'bookalia' ) }</span> }
							</div>
							<div style={ { display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: 8 } }>
								{ /* Add-ons can show who does it here. */ }
								{ applyFilters( 'bookalia.admin.serviceCardPeople', null, { service: v, setup } ) }
								<span style={ { display: 'flex', alignItems: 'center', gap: 8, marginInlineStart: 'auto', flex: 'none' } }>
									<span className="muted" style={ { fontSize: 13, whiteSpace: 'nowrap' } }>
										{ sprintf( /* translators: %d: how many bookings. */ __( '%d booked this month', 'bookalia' ), v.booked_month ) }
									</span>
									<button type="button" className="btn sm" onClick={ () => openDrawer( 'services', v ) } aria-label={ sprintf( /* translators: %s: service name. */ __( 'Edit %s', 'bookalia' ), v.name ) }>
										{ __( 'Edit', 'bookalia' ) }
									</button>
								</span>
							</div>
						</div>
					);
				} ) }
			</div>
		</Fragment>
	);
}

// ---- Category picker: search, pick or add, as in the design.

function CategoryPick( { cats, value, onPick, onAdd } ) {
	const [ q, setQ ] = useState( '' );
	const [ open, setOpen ] = useState( false );
	const byId = byIds( cats );
	const sel = cats.find( ( c ) => c.id === value );
	const meta = ( c ) => sprintf( /* translators: 1: number, 2: business word, like service or services. */ __( '%1$d %2$s', 'bookalia' ), c.service_count, term( 'service', 1 === Number( c.service_count ) ? 'singular' : 'plural' ) );

	if ( sel ) {
		return (
			<div className="cbsel">
				<span className="tile" style={ tileFor( sel.color ) }>
					<Icon d="folder" size={ 16 } width={ 2.1 } />
				</span>
				<span className="g">
					<b>{ catLabel( sel, byId ) }</b>
					<small>{ meta( sel ) }</small>
				</span>
				<button type="button" className="btn sm" onClick={ () => onPick( 0 ) }>
					{ __( 'Change', 'bookalia' ) }
				</button>
			</div>
		);
	}

	const needle = q.trim().toLowerCase();
	const shown = flatTree( cats ).filter( ( c ) => ! needle || catLabel( c, byId ).toLowerCase().indexOf( needle ) >= 0 );
	const canAdd = needle && ! cats.some( ( c ) => c.name.toLowerCase() === needle );
	const add = () => onAdd( q.trim().charAt( 0 ).toUpperCase() + q.trim().slice( 1 ) );
	const onKey = ( e ) => {
		if ( e.key === 'Enter' ) {
			e.preventDefault();
			if ( shown.length ) {
				onPick( shown[ 0 ].id );
			} else if ( canAdd ) {
				add();
			}
		}
	};

	return (
		<Fragment>
			<div className="sbox">
				<Icon d="search" size={ 18 } width={ 2 } />
				<input id="sf-cat" type="search" placeholder={ __( 'Search or add a category', 'bookalia' ) } value={ q } onChange={ ( e ) => setQ( e.target.value ) } onFocus={ () => setOpen( true ) } onKeyDown={ onKey } autoComplete="off" />
			</div>
			{ open && (
				<div className="cbl" aria-label={ __( 'Category', 'bookalia' ) }>
					{ shown.map( ( c ) => (
						<button type="button" key={ c.id } className={ 'cbo' + ( c.parent_id && byId[ c.parent_id ] ? ' sub' : '' ) } onClick={ () => onPick( c.id ) }>
							<span className="tile" style={ tileFor( c.color ) }>
								<Icon d="folder" size={ 16 } width={ 2.1 } />
							</span>
							<span className="g">
								<b>{ c.name }</b>
								<small>{ c.parent_id && byId[ c.parent_id ] ? sprintf( /* translators: 1: main category, 2: how many services. */ __( 'In %1$s · %2$s', 'bookalia' ), byId[ c.parent_id ].name, meta( c ) ) : meta( c ) }</small>
							</span>
						</button>
					) ) }
					{ ! shown.length && <div className="cbe">{ __( 'No category found', 'bookalia' ) }</div> }
					{ canAdd && (
						<button type="button" className="cbo add" onClick={ add }>
							<span className="tile" style={ { background: 'var(--fill)', color: 'var(--act)' } }>
								+
							</span>
							<span className="g">
								<b>{ __( 'Add new category', 'bookalia' ) }</b>
								<small>{ sprintf( /* translators: %s: business word, like service or client. */ __( 'It also shows as a tab on the %s page', 'bookalia' ), term( 'service', 'plural', true ) ) }</small>
							</span>
						</button>
					) }
				</div>
			) }
		</Fragment>
	);
}

// ---- Photo: upload to the media library, keep the attachment id.

export function PhotoField( { url, name, onChange, boot, flash, label, help } ) {
	const [ busy, setBusy ] = useState( false );
	const upload = async ( e ) => {
		const file = e.target.files && e.target.files[ 0 ];
		e.target.value = '';
		if ( ! file ) {
			return;
		}
		setBusy( true );
		try {
			const root = String( boot.restUrl || '' ).replace( /bookalia\/v1\/?$/, '' );
			const res = await window.fetch( root + 'wp/v2/media', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': boot.nonce || '',
					'Content-Type': file.type || 'application/octet-stream',
					'Content-Disposition': 'attachment; filename="' + ( file.name || 'photo.jpg' ).replace( /[^A-Za-z0-9._-]+/g, '-' ) + '"',
				},
				body: file,
			} );
			const json = await res.json().catch( () => null );
			if ( ! res.ok || ! json ) {
				throw new Error( ( json && json.message ) || __( 'We could not upload this photo. Try again.', 'bookalia' ) );
			}
			const sizes = ( json.media_details && json.media_details.sizes ) || {};
			onChange( json.id, ( sizes.medium && sizes.medium.source_url ) || json.source_url );
		} catch ( err ) {
			flash( err.message );
		}
		setBusy( false );
	};
	return (
		<div className="upl">
			<label className={ 'uplbox' + ( url ? ' has' : '' ) }>
				<input type="file" accept="image/*" className="vh" onChange={ upload } aria-label={ label } disabled={ busy } />
				{ url ? <img src={ url } alt="" /> : <Icon d="upload" size={ 24 } width={ 2 } /> }
			</label>
			<div>
				<b style={ { display: 'block' } }>{ label }</b>
				<span className="muted" style={ { fontSize: 13 } }>
					{ busy ? __( 'Uploading…', 'bookalia' ) : help }
				</span>
				{ url && (
					<div>
						<button type="button" className="btn sm gh rd" onClick={ () => onChange( 0, '' ) } aria-label={ sprintf( /* translators: %s: name. */ __( 'Remove the photo of %s', 'bookalia' ), name || label ) }>
							{ __( 'Remove', 'bookalia' ) }
						</button>
					</div>
				) }
			</div>
		</div>
	);
}

// ---- The form.

const fromItem = ( v ) => {
	return {
		id: v.id,
		photo_id: v.photo_id,
		photo_url: v.photo_url,
		name: v.name,
		cat: v.category_id,
		price: v.price,
		dur: v.duration_min,
		desc: v.description,
		bufB: v.buffer_before_min,
		bufA: v.buffer_after_min,
		cap: v.capacity,
		extras: ( v.extra_ids || [] ).slice(),
		online: v.show_online,
		showPrice: v.show_price,
		dated: !! v.available_from,
		from: v.available_from || '',
		to: v.available_to || '',
		minBook: v.min_notice_min,
		place: v.place || 'business',
		link: v.meeting_link || '',
		priceFrom: v.price_from || '',
		priceTo: v.price_to || '',
		step: v.step_min || 0,
		webStatus: v.web_status || '',
		ownHours: !! v.own_hours,
		week: v.hours && v.hours.length ? toWeek( v.hours ) : defaultWeek(),
		daysOff: ( v.days_off || [] ).map( ( d ) => Object.assign( {}, d ) ),
	};
};

const blank = () => ( {
	id: 0,
	photo_id: 0,
	photo_url: '',
	name: '',
	cat: 0,
	price: '',
	dur: serviceLength(),
	desc: '',
	bufB: fresh( 'buffer_before_min', 0 ),
	bufA: fresh( 'buffer_after_min', 15 ),
	cap: 1,
	extras: [],
	online: true,
	showPrice: true,
	dated: false,
	from: '',
	to: '',
	minBook: fresh( 'min_notice_min', 120 ),
	place: fresh( 'place', 'business' ),
	link: '',
	priceFrom: '',
	priceTo: '',
	step: 0,
	webStatus: '',
	ownHours: false,
	week: defaultWeek(),
	daysOff: [],
} );

/*
 * Extra parts of the form, from an add-on (filter bookalia.admin.serviceForm, see extend.js).
 * Each part: { id, place: 'basics' or 'section', title, init( item ), error( state, ctx ),
 * data( state, ctx ), note( state, ctx ), render( { state, set, ctx } ) }. ctx is
 * { F, setup, S }: the form, the services setup and the setup with safe defaults.
 */
const formParts = ( boot ) => {
	const parts = applyFilters( 'bookalia.admin.serviceForm', [], boot );
	return Array.isArray( parts ) ? parts.filter( ( p ) => p && p.id && 'function' === typeof p.render ) : [];
};

/*
 * A part next to the extras, from an add-on (filter bookalia.admin.serviceWho). It gives
 * { title( mods ), init( item ), render( ctx ), error( ctx ), note( ctx ), data( ctx ) }, with
 * ctx { state, set, S }.
 */
const whoPart = ( boot ) => {
	const part = applyFilters( 'bookalia.admin.serviceWho', null, boot );
	return part && 'function' === typeof part.render ? part : null;
};

export function ServiceDrawer( { item, close, done, flash, boot } ) {
	const setup = useSetup( 0 );
	const parts = useMemo( () => formParts( boot ), [ boot ] );
	const who = useMemo( () => whoPart( boot ), [ boot ] );
	const [ F, setF ] = useState( () => ( item && item.id ? fromItem( item ) : blank() ) );
	const [ X, setX ] = useState( () => {
		const state = {};
		parts.forEach( ( p ) => {
			state[ p.id ] = p.init ? p.init( item && item.id ? item : null ) : {};
		} );
		return state;
	} );
	const setPart = ( id ) => ( patch ) => {
		setServerError( '' );
		setX( ( old ) => Object.assign( {}, old, { [ id ]: Object.assign( {}, old[ id ], patch ) } ) );
	};
	const [ W, setW ] = useState( () => ( who && who.init ? who.init( item && item.id ? item : null ) : {} ) );
	const [ cats, setCats ] = useState( [] );
	const [ catError, setCatError ] = useState( '' );
	const [ adv, setAdv ] = useState( false );
	const [ tried, setTried ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const live = useRef( true );
	const set = ( p ) => {
		setServerError( '' );
		setF( ( old ) => Object.assign( {}, old, p ) );
	};

	const loadCats = () => {
		setCatError( '' );
		api( 'categories' )
			.then( ( d ) => live.current && setCats( d.items ) )
			.catch( ( e ) => live.current && setCatError( e.message ) );
	};
	useEffect( () => {
		loadCats();
		return () => {
			live.current = false;
		};
	}, [] );

	const S = setup || { extras: [], modules: {} };
	const mods = S.modules || {};
	const whoCtx = {
		state: W,
		set: ( patch ) => {
			setServerError( '' );
			setW( ( old ) => Object.assign( {}, old, patch ) );
		},
		S,
	};
	const priceN = toCents( F.price, setup );
	const cat = cats.find( ( c ) => c.id === F.cat );
	const ctx = { F, setup, S };
	const partError = ( place ) => {
		for ( const p of parts ) {
			const e = ( p.place || 'section' ) === place && p.error ? p.error( X[ p.id ], ctx ) : '';
			if ( e ) {
				return e;
			}
		}
		return '';
	};

	let error = '';
	if ( ! String( F.name ).trim() ) {
		error = sprintf( /* translators: %s: business word, like service or client. */ __( 'Add the %s name', 'bookalia' ), term( 'service' ) );
	} else if ( ! cat ) {
		error = __( 'Pick or add a category', 'bookalia' );
	} else if ( isNaN( priceN ) ) {
		error = __( 'Add a price, or 0 if it is free', 'bookalia' );
	} else if ( ! ( F.dur >= 5 && F.dur <= 600 ) ) {
		error = __( 'Set how long it takes', 'bookalia' );
	} else if ( partError( 'basics' ) ) {
		error = partError( 'basics' );
	} else if ( who && who.error && who.error( whoCtx ) ) {
		error = who.error( whoCtx );
	} else if ( partError( 'section' ) ) {
		error = partError( 'section' );
	} else if ( 'online' === F.place && String( F.link ).trim() && ! /^https?:\/\/\S+\.\S+/.test( String( F.link ).trim() ) ) {
		error = __( 'Add a meeting link that starts with https://', 'bookalia' );
	} else if ( F.dated && ( ! F.from || ! F.to || F.to < F.from ) ) {
		error = __( 'The end date must be on or after the start date', 'bookalia' );
	} else if ( ( String( F.priceFrom ).trim() && isNaN( toCents( F.priceFrom, setup ) ) ) || ( String( F.priceTo ).trim() && isNaN( toCents( F.priceTo, setup ) ) ) ) {
		error = __( 'The price range must be 0 or more', 'bookalia' );
	} else if ( String( F.priceFrom ).trim() && String( F.priceTo ).trim() && toCents( F.priceTo, setup ) < toCents( F.priceFrom, setup ) ) {
		error = __( 'The highest price must be more than the lowest', 'bookalia' );
	} else if ( F.ownHours && ! weekOk( F.week ) ) {
		error = __( 'Each day needs a start time before its end time', 'bookalia' );
	} else if ( F.daysOff.some( ( d ) => ! d.from || ( d.to && d.to < d.from ) ) ) {
		error = __( 'Each day off needs a date, and the end on or after the start', 'bookalia' );
	}

	const isEdit = !! F.id;
	const name = String( F.name ).trim();
	const durText = F.dur >= 5 ? fmtDur( F.dur ) : '?';
	let priceText = __( 'Free', 'bookalia' );
	if ( isNaN( priceN ) ) {
		priceText = money( 0, setup ).replace( /0/, '?' );
	} else if ( priceN ) {
		priceText = money( priceN, setup );
	}
	const noteParts = [ cat ? cat.name : __( 'No category yet', 'bookalia' ) ];
	if ( who && who.note ) {
		noteParts.push( who.note( whoCtx ) );
	}
	parts.forEach( ( p ) => {
		const text = p.note ? p.note( X[ p.id ], ctx ) : '';
		if ( text ) {
			noteParts.push( text );
		}
	} );

	const addCategory = ( text ) => {
		api( 'categories', { method: 'POST', data: { name: text } } )
			.then( ( c ) => {
				setCats( ( old ) => old.concat( [ c ] ) );
				set( { cat: c.id } );
			} )
			.catch( ( e ) => setServerError( e.message ) );
	};

	const save = () => {
		if ( error ) {
			setTried( true );
			return;
		}
		const data = {
			name,
			category_id: F.cat,
			description: String( F.desc ).trim(),
			photo_id: F.photo_id || 0,
			price: F.price,
			duration_min: F.dur,
			buffer_before_min: F.bufB,
			buffer_after_min: F.bufA,
			capacity: F.cap,
			show_online: F.online,
			show_price: F.showPrice,
			available_from: F.dated ? F.from : '',
			available_to: F.dated ? F.to : '',
			min_notice_min: F.minBook,
			place: F.place,
			meeting_link: 'online' === F.place ? String( F.link ).trim() : '',
			price_from: String( F.priceFrom ).trim(),
			price_to: String( F.priceTo ).trim(),
			step_min: F.step,
			web_status: F.webStatus,
			own_hours: F.ownHours,
			hours: toRows( F.week ),
			days_off: F.daysOff.map( ( d ) => ( { from: d.from, to: d.to || d.from, note: String( d.note || '' ).trim() } ) ),
		};
		if ( mods.service_extras ) {
			data.extra_ids = F.extras;
		}
		if ( who && who.data ) {
			Object.assign( data, who.data( whoCtx ) );
		}
		parts.forEach( ( p ) => {
			if ( p.data ) {
				Object.assign( data, p.data( X[ p.id ], ctx ) );
			}
		} );
		setBusy( true );
		api( isEdit ? 'services/' + F.id : 'services', { method: isEdit ? 'PUT' : 'POST', data } )
			.then( ( saved ) => {
				flash(
					sprintf(
						isEdit
							? /* translators: 1: service name, 2: length, 3: price or "free". */ __( 'Saved %1$s. %2$s, %3$s.', 'bookalia' )
							: /* translators: 1: service name, 2: length, 3: price or "free". */ __( 'Added %1$s. %2$s, %3$s.', 'bookalia' ),
						saved.name,
						fmtDur( saved.duration_min ),
						saved.price_cents ? money( saved.price_cents, setup ) : __( 'free', 'bookalia' )
					)
				);
				done( 'services' );
			} )
			.catch( ( e ) => {
				setBusy( false );
				setTried( true );
				setServerError( e.message );
			} );
	};

	const renderPart = ( p ) => <Fragment key={ p.id }>{ p.render( { state: X[ p.id ], set: setPart( p.id ), ctx } ) }</Fragment>;

	let n = 0;
	const next = () => ++n;

	return (
		<Drawer
			title={ isEdit ? sprintf( /* translators: %s: business word, like service or client. */ __( 'Edit %s', 'bookalia' ), term( 'service' ) ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a %s', 'bookalia' ), term( 'service' ) ) }
			onClose={ close }
			footer={
				<Foot
					summary={ ( name || sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'service' ) ) ) + ' · ' + durText + ' · ' + priceText }
					note={ noteParts.join( ' · ' ) }
					error={ ( tried && error ) || serverError }
					onClose={ close }
					onSave={ save }
					busy={ busy }
					saveLabel={ isEdit ? __( 'Save changes', 'bookalia' ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'service' ) ) }
				/>
			}
		>
			<Section n={ next() } title={ __( 'Basics', 'bookalia' ) }>
				<PhotoField
					url={ F.photo_url }
					name={ name }
					boot={ boot }
					flash={ flash }
					label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s photo', 'bookalia' ), term( 'service', 'singular', true ) ) }
					help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Shown in your list on the website and on the %s link page.', 'bookalia' ), term( 'booking' ) ) }
					onChange={ ( id, url ) => set( { photo_id: id, photo_url: url } ) }
				/>
				<Field id="sf-name" label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s name', 'bookalia' ), term( 'service', 'singular', true ) ) }>
					<input id="sf-name" className="tin" type="text" placeholder={ __( 'e.g. Japanese head spa', 'bookalia' ) } value={ F.name } onChange={ ( e ) => set( { name: e.target.value } ) } autoComplete="off" />
				</Field>
				<Field id="sf-cat" label={ __( 'Category', 'bookalia' ) } help={ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Groups your %1$s on the %2$s page', 'bookalia' ), term( 'service', 'plural' ), term( 'booking' ) ) }>
					{ catError && <LoadError message={ catError } retry={ loadCats } /> }
					<CategoryPick cats={ cats } value={ F.cat } onPick={ ( id ) => set( { cat: id } ) } onAdd={ addCategory } />
				</Field>
				<div className="row2">
					<Field id="sf-price" label={ currencyLabel( __( 'Price', 'bookalia' ), setup ) }>
						<input id="sf-price" className="tin" type="number" placeholder="120" value={ F.price } onChange={ ( e ) => set( { price: e.target.value } ) } autoComplete="off" min="0" />
					</Field>
					<Stepper
						id="sf-dur"
						label={ __( 'Length', 'bookalia' ) }
						value={ F.dur }
						step={ 15 }
						min={ 5 }
						max={ 600 }
						unit={ __( 'min', 'bookalia' ) }
						help={ F.dur >= 5 ? fmtDur( F.dur ) : __( 'At least 5 minutes', 'bookalia' ) }
						onChange={ ( v ) => set( { dur: v } ) }
					/>
				</div>
				<div className="pick">
					{ PRESETS.map( ( m ) => (
						<button type="button" key={ m } className={ 'opt' + ( F.dur === m ? ' on' : '' ) } onClick={ () => set( { dur: m } ) } aria-pressed={ F.dur === m }>
							{ fmtDur( m ) }
						</button>
					) ) }
				</div>
				<div className="row2">
					<Field id="sf-pfrom" label={ currencyLabel( __( 'Price from (optional)', 'bookalia' ), setup ) } help={ __( 'Shown on the website, like From $70 to $150. What you charge stays the price above.', 'bookalia' ) }>
						<input id="sf-pfrom" className="tin" type="number" placeholder="70" value={ F.priceFrom } onChange={ ( e ) => set( { priceFrom: e.target.value } ) } autoComplete="off" min="0" />
					</Field>
					<Field id="sf-pto" label={ currencyLabel( __( 'Price to (optional)', 'bookalia' ), setup ) }>
						<input id="sf-pto" className="tin" type="number" placeholder="150" value={ F.priceTo } onChange={ ( e ) => set( { priceTo: e.target.value } ) } autoComplete="off" min="0" />
					</Field>
				</div>
				{ parts.filter( ( p ) => 'basics' === p.place ).map( renderPart ) }
				<Field id="sf-desc" label={ __( 'Description', 'bookalia' ) }>
					<textarea id="sf-desc" className="tin ta" rows="3" placeholder={ __( 'What happens in it, in a few simple words', 'bookalia' ) } value={ F.desc } onChange={ ( e ) => set( { desc: e.target.value } ) }></textarea>
				</Field>
			</Section>

			<Section n={ next() } title={ __( 'Timing and size', 'bookalia' ) }>
				<div className="row2">
					<Select id="sf-bb" label={ __( 'Free time before', 'bookalia' ) } value={ F.bufB } options={ BUFFERS.some( ( o ) => o[ 0 ] === F.bufB ) ? BUFFERS : BUFFERS.concat( [ [ F.bufB, fmtDur( F.bufB ) ] ] ) } onChange={ ( v ) => set( { bufB: parseInt( v, 10 ) } ) } />
					<Select id="sf-ba" label={ __( 'Clean up time after', 'bookalia' ) } value={ F.bufA } options={ BUFFERS.some( ( o ) => o[ 0 ] === F.bufA ) ? BUFFERS : BUFFERS.concat( [ [ F.bufA, fmtDur( F.bufA ) ] ] ) } onChange={ ( v ) => set( { bufA: parseInt( v, 10 ) } ) } />
				</div>
				<div className="row2">
					<Stepper
						id="sf-cap"
						label={ __( 'People at the same time', 'bookalia' ) }
						value={ F.cap }
						min={ 1 }
						max={ 50 }
						unit={ __( 'max', 'bookalia' ) }
						help={ F.cap > 1 ? sprintf( /* translators: %d: how many people. */ __( 'Up to %d people can book the same time', 'bookalia' ), F.cap ) : __( 'One person at a time', 'bookalia' ) }
						onChange={ ( v ) => set( { cap: Math.max( 1, Math.min( 50, v ) ) } ) }
					/>
				</div>
			</Section>

			<Section n={ next() } title={ __( 'Where it happens', 'bookalia' ) }>
				<div className="pick" role="radiogroup" aria-label={ __( 'Where it happens', 'bookalia' ) }>
					{ [
						[ 'business', __( 'At the business', 'bookalia' ), 'pin' ],
						[ 'online', __( 'Online', 'bookalia' ), 'video' ],
						/* translators: %s: the word for customer, like "client". */
						[ 'customer', sprintf( __( 'At the address of the %s', 'bookalia' ), term( 'customer' ) ), 'home' ],
					].map( ( o ) => (
						<button type="button" key={ o[ 0 ] } role="radio" aria-checked={ F.place === o[ 0 ] } className={ 'opt' + ( F.place === o[ 0 ] ? ' on' : '' ) } onClick={ () => set( { place: o[ 0 ] } ) }>
							<Icon d={ o[ 2 ] } size={ 15 } width={ 2 } />
							{ o[ 1 ] }
						</button>
					) ) }
				</div>
				{ 'online' === F.place && (
					<Field id="sf-link" label={ __( 'Your meeting link', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Your own Zoom, Google Meet or Teams room. It goes in the confirmation email and on the %s slip. Leave it empty to send it yourself.', 'bookalia' ), term( 'booking' ) ) }>
						<input id="sf-link" className="tin" type="url" inputMode="url" placeholder="https://" value={ F.link } onChange={ ( e ) => set( { link: e.target.value } ) } autoComplete="off" dir="ltr" />
					</Field>
				) }
				{ 'customer' === F.place && (
					<div className="ihelp">
						{ sprintf( /* translators: 1: business word for customer, 2: business word for booking. */ __( 'The %1$s types their address on the %2$s form. Leave time to travel with the free time before and after.', 'bookalia' ), term( 'customer' ), term( 'booking' ) ) }
					</div>
				) }
			</Section>

			{ ( who || mods.service_extras ) && (
				<Section n={ next() } title={ who ? who.title( mods ) : __( 'Extras', 'bookalia' ) }>
					{ who && who.render( whoCtx ) }
					{ mods.service_extras && (
						<ChipPick
							label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Extras %s can add', 'bookalia' ), term( 'customer', 'plural' ) ) }
							all={ ( S.extras || [] ).map( ( x ) => ( { v: x.id, label: x.name + ' +' + money( x.price_cents, setup ) } ) ) }
							sel={ F.extras }
							onChange={ ( a ) => set( { extras: a } ) }
							empty={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No extras yet. Add them on the %s extras page.', 'bookalia' ), term( 'service', 'singular', true ) ) }
						/>
					) }
				</Section>
			) }

			{ parts
				.filter( ( p ) => 'basics' !== p.place )
				.map( ( p ) => (
					<Section key={ p.id } n={ next() } title={ p.title }>
						{ renderPart( p ) }
					</Section>
				) ) }

			<Section n={ next() } title={ __( 'Own schedule', 'bookalia' ) }>
				<Toggles
					items={ [
						{
							label: __( 'Only bookable in its own hours', 'bookalia' ),
							help: __( 'It must also fit your working hours and your opening hours', 'bookalia' ),
							on: F.ownHours,
							toggle: () => set( { ownHours: ! F.ownHours } ),
						},
					] }
				/>
				{ F.ownHours && (
					<HoursEditor
						week={ F.week }
						setDay={ ( i, patch ) => set( { week: F.week.map( ( d, j ) => ( j === i ? Object.assign( {}, d, patch ) : d ) ) } ) }
						help={ ( days ) => ( days ? sprintf( /* translators: %d: number of days. */ __( 'Bookable %d days a week, inside these hours.', 'bookalia' ), days ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Closed every day. %s cannot book it until you add hours.', 'bookalia' ), term( 'customer', 'plural', true ) ) ) }
					/>
				) }
				<div className="flab">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Days off for this %s', 'bookalia' ), term( 'service' ) ) }</div>
				{ ! F.daysOff.length && <span className="ihelp">{ __( 'No days off. Add one for a holiday or when the room is closed.', 'bookalia' ) }</span> }
				{ F.daysOff.map( ( d, i ) => {
					const put = ( patch ) => set( { daysOff: F.daysOff.map( ( x, j ) => ( j === i ? Object.assign( {}, x, patch ) : x ) ) } );
					return (
						<div key={ i } className="row2" data-dayoff={ i }>
							<Field id={ 'sf-off-from-' + i } label={ __( 'From', 'bookalia' ) }>
								<input id={ 'sf-off-from-' + i } className="tin" type="date" value={ d.from } onChange={ ( e ) => put( { from: e.target.value } ) } />
							</Field>
							<Field id={ 'sf-off-to-' + i } label={ __( 'Until', 'bookalia' ) }>
								<div style={ { display: 'flex', gap: 8, alignItems: 'center' } }>
									<input id={ 'sf-off-to-' + i } className="tin" type="date" value={ d.to } onChange={ ( e ) => put( { to: e.target.value } ) } style={ { flex: 1, minWidth: 0 } } />
									<button type="button" className="btn sm gh rd" onClick={ () => set( { daysOff: F.daysOff.filter( ( x, j ) => j !== i ) } ) } aria-label={ __( 'Remove this day off', 'bookalia' ) }>
										{ __( 'Remove', 'bookalia' ) }
									</button>
								</div>
							</Field>
						</div>
					);
				} ) }
				{ F.daysOff.length < 60 && (
					<div>
						<button type="button" className="btn sm" onClick={ () => set( { daysOff: F.daysOff.concat( [ { from: '', to: '', note: '' } ] ) } ) }>
							{ __( '+ Add a day off', 'bookalia' ) }
						</button>
					</div>
				) }
			</Section>

			<Section n={ next() } title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s page', 'bookalia' ), term( 'booking', 'singular', true ) ) }>
				<Toggles
					items={ [
						{ label: sprintf( /* translators: %s: business word, like service or client. */ __( '%s can book it online', 'bookalia' ), term( 'customer', 'plural', true ) ), help: __( 'Turn off to book it only from the admin', 'bookalia' ), on: F.online, toggle: () => set( { online: ! F.online } ) },
						{ label: sprintf( /* translators: %s: business word, like service or client. */ __( 'Show the price on the %s page', 'bookalia' ), term( 'booking' ) ), help: __( 'Off shows Price on request on the form, and no price in lists', 'bookalia' ), on: F.showPrice, toggle: () => set( { showPrice: ! F.showPrice } ) },
						{ label: __( 'Only bookable between dates', 'bookalia' ), help: __( 'Good for seasonal treatments', 'bookalia' ), on: F.dated, toggle: () => set( { dated: ! F.dated } ) },
					] }
				/>
				{ F.dated && (
					<div className="row2">
						<Field id="sf-from" label={ __( 'Bookable from', 'bookalia' ) }>
							<input id="sf-from" className="tin" type="date" value={ F.from } onChange={ ( e ) => set( { from: e.target.value } ) } autoComplete="off" />
						</Field>
						<Field id="sf-to" label={ __( 'Bookable until', 'bookalia' ) }>
							<input id="sf-to" className="tin" type="date" value={ F.to } onChange={ ( e ) => set( { to: e.target.value } ) } autoComplete="off" />
						</Field>
					</div>
				) }
				<div>
					<button type="button" className="btn sm gh" onClick={ () => setAdv( ! adv ) } aria-expanded={ adv }>
						{ adv ? __( 'Hide advanced options', 'bookalia' ) : __( 'Show advanced options', 'bookalia' ) }
					</button>
				</div>
				{ adv && (
					<div className="row2">
						<Select id="sf-mb" label={ __( 'Latest time to book', 'bookalia' ) } value={ F.minBook } options={ noticeOpts( F.minBook ) } onChange={ ( v ) => set( { minBook: parseInt( v, 10 ) } ) } />
						<Select
							id="sf-step"
							label={ __( 'Time slot steps', 'bookalia' ) }
							value={ F.step }
							options={ [ [ 0, sprintf( /* translators: %s: business word, like service or client. */ __( 'Same as %s rules', 'bookalia' ), term( 'booking', 'singular', true ) ) ] ].concat( STEPS.map( ( m ) => [ m, sprintf( /* translators: %d: minutes. */ __( 'Every %d minutes', 'bookalia' ), m ) ] ) ) }
							onChange={ ( v ) => set( { step: parseInt( v, 10 ) } ) }
						/>
						<Select
							id="sf-webst"
							label={ sprintf( /* translators: %s: business word for bookings. */ __( 'New %s from the website', 'bookalia' ), term( 'booking', 'plural' ) ) }
							value={ F.webStatus }
							options={ [
								[ '', sprintf( /* translators: %s: business word, like service or client. */ __( 'Same as %s rules', 'bookalia' ), term( 'booking', 'singular', true ) ) ],
								[ 'confirmed', __( 'Confirm automatically', 'bookalia' ) ],
								[ 'pending', __( 'I approve each one', 'bookalia' ) ],
							] }
							onChange={ ( v ) => set( { webStatus: v } ) }
						/>
					</div>
				) }
			</Section>
		</Drawer>
	);
}

Services.ownsToolbar = true;
