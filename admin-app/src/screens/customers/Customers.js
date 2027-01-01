/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customers: the list with search and filters, the profile card, and the add,
 * import and export drawers.
 */
import {
	createElement,
	Fragment,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../../api';
import { Toolbar, HeaderActions } from '../../shell/PageHeader';
import { initials } from '../../screens';
import { avStyle } from './ui';
import { useLoad, LoadError } from '../parts';
import CustomerForm from './CustomerForm';
import ImportDrawer from './ImportDrawer';
import DuplicatesDrawer from './Duplicates';
import { openExport } from '../../export/ExportDialog';
import { loc } from '../../locale';
import { perPage } from '../../prefs';
import { money, serviceOpts, useBookingSetup } from '../bookings/shared';
import { term } from '../../term';
import { can, seesAll } from '../../access';
import EmptyState from '../EmptyState';

const PER_PAGE = perPage( 50 );

export const TAGS = {
	new: [ __( 'New', 'bookalia' ), 'pill p-conf' ],
	regular: [ __( 'Regular', 'bookalia' ), 'pill p-mute' ],
	missed: [ __( 'Missed 2', 'bookalia' ), 'pill p-canc' ],
};

const utcDate = ( s ) =>
	s ? new Date( String( s ).replace( ' ', 'T' ) + 'Z' ) : null;
const shortDate = ( s ) => {
	const d = utcDate( s );
	return d
		? d.toLocaleDateString( loc(), { day: 'numeric', month: 'short' } )
		: __( 'not yet', 'bookalia' );
};
const monthYear = ( s ) => {
	const d = utcDate( s );
	return d
		? d.toLocaleDateString( loc(), { month: 'long', year: 'numeric' } )
		: '';
};

function RecentVisits( { id } ) {
	const list = useLoad( 'bookings', { customer: id, per_page: 5, when: 'past' } );
	const rows = list.data ? list.data.items : [];
	if ( list.error ) {
		return <LoadError message={ list.error } retry={ list.reload } />;
	}
	if ( ! rows.length ) {
		return (
			<p className="muted" style={ { margin: 0, fontSize: 14 } }>
				{ list.loading ? __( 'Loading…', 'bookalia' ) : __( 'No visits yet.', 'bookalia' ) }
			</p>
		);
	}
	return rows.map( ( b ) => (
		<div key={ b.id } style={ { display: 'flex', justifyContent: 'space-between', gap: 10, fontSize: 14, padding: '4px 0' } }>
			<span style={ { minWidth: 0 } }>{ b.service }</span>
			<span className="muted" style={ { whiteSpace: 'nowrap' } }>
				{ new Date( b.date + 'T12:00:00' ).toLocaleDateString( loc(), { day: 'numeric', month: 'short', year: 'numeric' } ) }
			</span>
		</div>
	) );
}

export function Profile( { id, flash, onEdit } ) {
	const [ c, setC ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ again, setAgain ] = useState( 0 );
	useEffect( () => {
		let live = true;
		setC( null );
		setError( '' );
		api( 'customers/' + id )
			.then( ( json ) => live && setC( json ) )
			.catch( ( e ) => live && setError( e.message ) );
		return () => {
			live = false;
		};
	}, [ id, again ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! c && error ) {
		return (
			<section className="card glass">
				<LoadError message={ error } retry={ () => setAgain( again + 1 ) } />
			</section>
		);
	}
	if ( ! c ) {
		return (
			<section
				className="card glass"
				aria-busy="true"
				style={ { minHeight: 200 } }
			></section>
		);
	}
	const notAdded = __( 'Not added', 'bookalia' );
	return (
		<section
			className="card glass"
			aria-labelledby="cph"
			style={ { display: 'flex', flexDirection: 'column', gap: 18 } }
		>
			{ applyFilters( 'bookalia.admin.customerTop', null, { customer: c, flash } ) }
			<div style={ { display: 'flex', gap: 14, alignItems: 'center' } }>
				{ c.photo_url ? (
					<img
						className="av"
						src={ c.photo_url }
						alt=""
						style={ { width: 56, height: 56, objectFit: 'cover' } }
					/>
				) : (
					<span className="av" style={ avStyle( c.name, 56 ) }>
						{ initials( c.name ) }
					</span>
				) }
				<div style={ { minWidth: 0, flex: 1 } }>
					<h2 id="cph" className="h2" style={ { fontSize: 21 } }>
						{ c.name }
					</h2>
					<div className="muted" style={ { fontSize: 13 } }>
						{ sprintf( /* translators: 1: business word, like customer, 2: month and year. */ __( '%1$s since %2$s', 'bookalia' ), term( 'customer', 'singular', true ), monthYear( c.created_at ) ) }
					</div>
				</div>
				{ /* Edit sits at the top, next to the name, so it is found without scrolling. */ }
				<button
					type="button"
					className="btn sm"
					style={ { flex: 'none', minHeight: 40 } }
					onClick={ () => onEdit( c.id ) }
				>
					{ __( 'Edit profile', 'bookalia' ) }
				</button>
			</div>
			<div
				style={ {
					display: 'grid',
					gridTemplateColumns: 'repeat(3, minmax(0, 1fr))',
					gap: 10,
				} }
			>
				<div className="inset" style={ { padding: 12 } }>
					<div className="kn">{ __( 'Visits', 'bookalia' ) }</div>
					<div className="kv" style={ { fontSize: 21 } }>
						{ c.visits }
					</div>
				</div>
				<div className="inset" style={ { padding: 12 } }>
					<div className="kn">{ __( 'Spent', 'bookalia' ) }</div>
					<div className="kv" style={ { fontSize: 21 } }>
						{ c.spent }
					</div>
				</div>
				<div className="inset" style={ { padding: 12 } }>
					<div className="kn">{ __( 'No-shows', 'bookalia' ) }</div>
					<div className="kv" style={ { fontSize: 21 } }>
						{ c.no_shows }
					</div>
				</div>
			</div>
			<dl className="dl">
				<dt>{ __( 'Phone', 'bookalia' ) }</dt>
				<dd>{ c.mobile || notAdded }</dd>
				<dt>{ __( 'Email', 'bookalia' ) }</dt>
				<dd style={ { overflowWrap: 'anywhere' } }>
					{ c.email || notAdded }
				</dd>
				<dt>{ c.more_groups && c.more_groups.length ? __( 'Groups', 'bookalia' ) : __( 'Group', 'bookalia' ) }</dt>
				<dd>
					{ c.group || ( c.more_groups && c.more_groups.length ) ? (
						<span className="pick" style={ { gap: 6 } }>
							{ c.group && <span className="pill p-in">{ c.group }</span> }
							{ ( c.more_groups || [] ).map( ( g ) => (
								<span key={ g } className="pill p-in">
									{ g }
								</span>
							) ) }
						</span>
					) : (
						__( 'None', 'bookalia' )
					) }
				</dd>
				{ c.tags && c.tags.length > 0 && <dt>{ __( 'Tags', 'bookalia' ) }</dt> }
				{ c.tags && c.tags.length > 0 && (
					<dd>
						<span className="pick" style={ { gap: 6 } }>
							{ c.tags.map( ( t ) => (
								<span key={ t } className="pill p-in">
									{ t }
								</span>
							) ) }
						</span>
					</dd>
				) }
				{ c.address && <dt>{ __( 'Address', 'bookalia' ) }</dt> }
				{ c.address && <dd style={ { fontWeight: 500, whiteSpace: 'pre-line' } }>{ c.address }</dd> }
				<dt>{ __( 'Notes', 'bookalia' ) }</dt>
				<dd style={ { fontWeight: 500 } }>
					{ c.note || __( 'No notes yet.', 'bookalia' ) }
				</dd>
				{ c.health_note && (
					<dt>{ __( 'Allergies and health', 'bookalia' ) }</dt>
				) }
				{ c.health_note && (
					<dd style={ { fontWeight: 500 } }>{ c.health_note }</dd>
				) }
			</dl>
			<div>
				<h3 className="h2" style={ { fontSize: 14, marginBottom: 8 } }>
					{ __( 'Recent visits', 'bookalia' ) }
				</h3>
				<RecentVisits id={ id } />
			</div>
			{ applyFilters( 'bookalia.admin.customerParts', null, { customer: c, flash } ) }
		</section>
	);
}

// The list filters sent to the server, also used by the Download dialog.
const listQuery = ( search, filters ) => {
	const query = { search };
	[ 'group', 'visits', 'spend', 'sort', 'segment', 'service' ].forEach( ( k ) => {
		query[ k ] = filters[ k ] === 'all' ? '' : filters[ k ];
	} );
	// One "Any tag" menu: the automatic tags, then the owner's own (as "t:Name").
	if ( 0 === String( filters.tag ).indexOf( 't:' ) ) {
		query.label = filters.tag.slice( 2 );
	} else if ( filters.tag !== 'all' ) {
		query.tag = filters.tag;
	}
	return query;
};

export default function Customers( {
	openDrawer,
	flash,
	boot,
	drawer,
	closeDrawer,
} ) {
	// The top bar search opens #/customers?id=5&q=Emma: that customer's profile, already found.
	const fromHash = ( k ) => {
		const m = window.location.hash.match( new RegExp( '[?&]' + k + '=([^&]*)' ) );
		return m ? decodeURIComponent( m[ 1 ] ) : '';
	};
	const [ q, setQ ] = useState( () => fromHash( 'q' ) );
	const [ search, setSearch ] = useState( () => fromHash( 'q' ).trim() );
	const [ filters, setFilters ] = useState( {
		group: 'all',
		tag: 'all',
		visits: 'all',
		spend: 'all',
		service: 'all',
		sort: 'all',
		// For add-ons: #/customers?segment=sg:3 opens the list of one smart group.
		segment: fromHash( 'segment' ) || 'all',
	} );
	const [ allTags, setAllTags ] = useState( [] );
	const { setup } = useBookingSetup();
	const [ page, setPage ] = useState( 1 );
	const [ more, setMore ] = useState( false );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ sel, setSel ] = useState( () => parseInt( fromHash( 'id' ), 10 ) || 0 );
	const [ groups, setGroups ] = useState( [] );
	const [ editId, setEditId ] = useState( 0 );
	const [ sheet, setSheet ] = useState( null );
	const [ stamp, setStamp ] = useState( 0 );
	// Possible duplicates: how many groups, and merges that can still be undone.
	const [ dups, setDups ] = useState( { groups: 0, merges: 0 } );
	useEffect( () => {
		api( 'customers/duplicates/summary' )
			.then( setDups )
			.catch( () => {} );
	}, [ stamp ] );

	useEffect( () => {
		const onHash = () => {
			if ( fromHash( 'segment' ) ) {
				setFilters( ( f ) => Object.assign( {}, f, { segment: fromHash( 'segment' ) } ) );
				setPage( 1 );
			}
			if ( fromHash( 'id' ) ) {
				setQ( fromHash( 'q' ) );
				setSel( parseInt( fromHash( 'id' ), 10 ) || 0 );
			}
		};
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		const t = window.setTimeout( () => {
			setSearch( q.trim() );
			setPage( 1 );
		}, 250 );
		return () => window.clearTimeout( t );
	}, [ q ] );

	const loadGroups = useCallback( () => {
		api( 'customers/groups' )
			.then( ( json ) => setGroups( json.items ) )
			.catch( () => {} );
	}, [] );
	useEffect( loadGroups, [ loadGroups, stamp ] );
	useEffect( () => {
		api( 'customers/tags' )
			.then( ( json ) => setAllTags( json.items ) )
			.catch( () => {} );
	}, [ stamp ] );

	useEffect( () => {
		let live = true;
		const query = Object.assign( listQuery( search, filters ), { page, per_page: PER_PAGE } );
		api( 'customers', { query } )
			.then( ( json ) => {
				if ( ! live ) {
					return;
				}
				setError( '' );
				setData( ( prev ) =>
					page > 1 && prev
						? Object.assign( {}, json, {
								items: prev.items.concat( json.items ),
							} )
						: json
				);
				// Show the first one only when nothing is picked. A customer opened from a link
				// (#/customers?id=5, for example from Patch tests) stays open even when they are
				// not on the first page of the list: the profile loads by id.
				if (
					page === 1 &&
					json.items.length &&
					! json.items.some( ( c ) => c.id === sel ) &&
					! ( sel && sel === ( parseInt( fromHash( 'id' ), 10 ) || 0 ) )
				) {
					setSel( json.items[ 0 ].id );
				}
			} )
			.catch( ( e ) => live && setError( e.message ) )
			.finally( () => live && setMore( false ) );
		return () => {
			live = false;
		};
	}, [ search, filters, page, stamp ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// The page's Import and Export buttons.
	useEffect( () => {
		const onAction = ( e ) => {
			if ( e.detail && e.detail.screen === 'customers' ) {
				e.preventDefault();
				if ( 'export' === e.detail.action ) {
					openExport( { dataset: 'customers', filters: listQuery( search, filters ) } );
				} else {
					setSheet( e.detail.action );
				}
			}
		};
		window.addEventListener( 'bookalia:page-action', onAction );
		return () =>
			window.removeEventListener( 'bookalia:page-action', onAction );
	}, [ search, filters ] );

	const reload = () => {
		setPage( 1 );
		setStamp( stamp + 1 );
	};
	const setFilter = ( key, value ) => {
		setFilters( ( now ) => Object.assign( {}, now, { [ key ]: value } ) );
		setPage( 1 );
	};
	const clear = () => {
		setQ( '' );
		setSearch( '' );
		setFilters( { group: 'all', tag: 'all', visits: 'all', spend: 'all', service: 'all', sort: 'all', segment: 'all' } );
		setPage( 1 );
	};
	const closeForm = () => {
		setEditId( 0 );
		closeDrawer();
	};
	const edit = ( id ) => {
		setEditId( id );
		openDrawer( 'customers' );
	};

	const items = data ? data.items : [];
	const active =
		!! search || Object.values( filters ).some( ( v ) => v !== 'all' );
	const groupOpts = groups
		.map( ( g ) => [ String( g.id ), g.name ] )
		.concat( [ [ 'none', __( 'None', 'bookalia' ) ] ] );

	return (
		<Fragment>
			{ ( dups.groups > 0 || dups.merges > 0 ) && (
				<HeaderActions>
					<button type="button" className="btn" onClick={ () => setSheet( 'duplicates' ) }>
						{ __( 'Duplicates', 'bookalia' ) }
						{ dups.groups > 0 && (
							<span className="dup-count" aria-label={ sprintf( /* translators: %d: number of groups. */ __( '%d possible duplicates', 'bookalia' ), dups.groups ) }>
								{ dups.groups }
							</span>
						) }
					</button>
				</HeaderActions>
			) }
			<Toolbar
				label={ term( 'customer', 'plural', true ) }
				ph={ __( 'Search by name, email or phone', 'bookalia' ) }
				noun={ term( 'customer', 'plural' ) }
				q={ q }
				onQ={ setQ }
				filters={ applyFilters( 'bookalia.admin.customerFilters', [
					{
						key: 'group',
						label: __( 'All groups', 'bookalia' ),
						value: filters.group,
						opts: groupOpts,
					},
					{
						key: 'tag',
						label: __( 'Any tag', 'bookalia' ),
						value: filters.tag,
						opts: Object.keys( TAGS )
							.map( ( k ) => [ k, TAGS[ k ][ 0 ] ] )
							.concat( allTags.map( ( t ) => [ 't:' + t.name, t.name ] ) ),
					},
					{
						key: 'visits',
						label: __( 'Any visits', 'bookalia' ),
						value: filters.visits,
						opts: [
							[ '0', __( 'No visits yet', 'bookalia' ) ],
							[ '1', __( '1 visit or more', 'bookalia' ) ],
							[ '2', __( '2 visits or more', 'bookalia' ) ],
							[ '5', __( '5 visits or more', 'bookalia' ) ],
							[ '10', __( '10 visits or more', 'bookalia' ) ],
						],
					},
					{
						key: 'spend',
						label: __( 'Any spend', 'bookalia' ),
						value: filters.spend,
						opts: [ [ '0', __( 'Nothing spent yet', 'bookalia' ) ] ].concat(
							[ 50, 100, 250, 500, 1000 ].map( ( n ) => [
								String( n ),
								sprintf( /* translators: %s: amount, like $100. */ __( 'Spent %s or more', 'bookalia' ), money( n * Math.pow( 10, setup && 0 === setup.decimals ? 0 : 2 ), setup ) ),
							] )
						),
					},
					{
						key: 'service',
						label: sprintf( /* translators: %s: business word, like service or client. */ __( 'Any booked %s', 'bookalia' ), term( 'service' ) ),
						value: filters.service,
						opts: setup && setup.services.length > 1 ? serviceOpts( setup.services ) : [],
					},
				], { value: filters.segment } ) }
				onFilter={ setFilter }
				onClear={ clear }
				sort={ {
					value: filters.sort,
					onChange: ( v ) => setFilter( 'sort', v ),
					opts: [
						[ 'all', __( 'Newest first', 'bookalia' ) ],
						[ 'name', __( 'Name A to Z', 'bookalia' ) ],
						[ 'visits', __( 'Most visits', 'bookalia' ) ],
						[ 'spent', __( 'Most spent', 'bookalia' ) ],
					],
				} }
				shown={ data ? data.found : 0 }
				total={ data ? data.total : 0 }
			/>

			{ error && (
				<section className="card glass emptyc">
					<b style={ { fontSize: 17 } }>
						{ sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not load your %s', 'bookalia' ), term( 'customer', 'plural' ) ) }
					</b>
					<span className="muted" style={ { fontSize: 14 } }>
						{ error }
					</span>
					<button
						type="button"
						className="btn dk sm"
						onClick={ reload }
					>
						{ __( 'Try again', 'bookalia' ) }
					</button>
				</section>
			) }

			{ data && ! error && data.total === 0 && (
				<EmptyState
					pose="wave"
					title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s yet', 'bookalia' ), term( 'customer', 'plural' ) ) }
					text={ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Add your first %1$s, or bring your %2$s in from a file. Lia keeps their visits together.', 'bookalia' ), term( 'customer' ), term( 'customer', 'plural' ) ) }
					action={
						<Fragment>
							<button type="button" className="btn dk sm" onClick={ () => openDrawer( 'customers' ) }>
								{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'customer' ) ) }
							</button>
							<button type="button" className="btn sm" onClick={ () => setSheet( 'import' ) }>
								{ __( 'Import', 'bookalia' ) }
							</button>
						</Fragment>
					}
				/>
			) }

			{ data &&
				! error &&
				data.total > 0 &&
				data.found === 0 &&
				active && (
					<EmptyState
						pose="search"
						title={ __( 'Nothing matches', 'bookalia' ) }
						text={ __( 'Lia looked everywhere. Try another word or clear the filters.', 'bookalia' ) }
						action={
							<button type="button" className="btn dk sm" onClick={ clear }>
								{ __( 'Clear filters', 'bookalia' ) }
							</button>
						}
					/>
				) }

			{ items.length > 0 && (
				<div className="split">
					<section
						className="card glass"
						style={ { padding: 8 } }
						aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s list', 'bookalia' ), term( 'customer', 'singular', true ) ) }
					>
						{ items.map( ( c ) => (
							<button
								key={ c.id }
								type="button"
								className={
									'crow' + ( sel === c.id ? ' on' : '' )
								}
								onClick={ () => setSel( c.id ) }
								aria-pressed={ sel === c.id }
							>
								<span
									className="av"
									style={ avStyle( c.name ) }
								>
									{ initials( c.name ) }
								</span>
								<span className="g">
									<b>{ c.name }</b>
									{ applyFilters( 'bookalia.admin.customerRowBadge', null, { customer: c } ) }
									{ /* Visits come from bookings, so only people who see those get them. */ }
									{ can( 'bookings', 'view' ) && seesAll() && (
										<span
											className="muted"
											style={ { fontSize: 13 } }
										>
											{ sprintf(
												/* translators: 1: number of visits, 2: date of the last visit. */ _n( '%1$d visit · last visit %2$s', '%1$d visits · last visit %2$s', c.visits, 'bookalia' ),
												c.visits,
												shortDate( c.last_visit )
											) }
										</span>
									) }
								</span>
								{ TAGS[ c.tag ] && <span className={ TAGS[ c.tag ][ 1 ] }>{ TAGS[ c.tag ][ 0 ] }</span> }
								<span
									className="hide-m"
									style={ {
										fontWeight: 800,
										minWidth: 72,
										textAlign: 'end',
									} }
								>
									{ c.spent }
								</span>
							</button>
						) ) }
						{ items.length < data.found && (
							<div
								style={ {
									padding: 8,
									display: 'flex',
									justifyContent: 'center',
								} }
							>
								<button
									type="button"
									className="btn sm"
									disabled={ more }
									onClick={ () => {
										setMore( true );
										setPage( page + 1 );
									} }
								>
									{ __( 'Show more', 'bookalia' ) }
								</button>
							</div>
						) }
					</section>
					{ sel > 0 && (
						<Profile
							key={ sel + '-' + stamp }
							id={ sel }
							flash={ flash }
							onEdit={ edit }
						/>
					) }
				</div>
			) }

			{ drawer === 'customers' && (
				<CustomerForm
					id={ editId }
					groups={ groups }
					allTags={ allTags }
					flash={ flash }
					onClose={ closeForm }
					onSaved={ ( c ) => {
						closeForm();
						setSel( c.id );
						reload();
					} }
					onDeleted={ () => {
						closeForm();
						setSel( 0 );
						reload();
					} }
				/>
			) }
			{ sheet === 'import' && (
				<ImportDrawer
					groups={ groups }
					flash={ flash }
					onClose={ () => setSheet( null ) }
					onDone={ ( json ) => {
						// The import found people who look like the same person: offer to merge them.
						setSheet( json && json.duplicates > 0 ? 'duplicates' : null );
						reload();
					} }
				/>
			) }
			{ sheet === 'duplicates' && (
				<DuplicatesDrawer
					flash={ flash }
					onClose={ () => setSheet( null ) }
					onChanged={ () => {
						setSel( 0 );
						reload();
					} }
				/>
			) }
		</Fragment>
	);
}

Customers.ownsToolbar = true;
Customers.ownsDrawer = true;
