/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Modules (design is.modules): every module in groups, each with an on and off switch.
 * The page opens on the modules this site has. One that comes with a paid plan is not part of
 * this plugin: it shows only under the In Bookalia Pro filter, with a small plan badge that
 * links to getbookalia.com, and gets its switch when an add-on installs it.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../api';
import { Toolbar } from '../shell/PageHeader';
import { Icon, P } from '../icons';
import { tileFor } from '../screens';
import { VIEWS, hasScreen } from './registry';
import FreeApps from './FreeApps';
import { FeatureIcon } from '../FeatureIcon';
import { useLoad, Switch, Loading, LoadError, hit } from './parts';
import EmptyState from './EmptyState';
import ModuleGuide from './ModuleGuide';

// The link for a plan: getbookalia.com's pricing page. An add-on can point it somewhere else
// (its own checkout) with the `bookalia.admin.planLink` filter.
export const planUrl = ( plan ) => {
	const base = ( window.bookaliaAdmin && window.bookaliaAdmin.upgradeUrl ) || 'https://getbookalia.com/pricing/';
	const url = base + ( plan ? '?plan=' + encodeURIComponent( plan ) : '' );
	return String( applyFilters( 'bookalia.admin.planLink', url, plan ) || url );
};

function ModuleList( { flash, go } ) {
	const load = useLoad( 'modules' );
	const [ q, setQ ] = useState( '' );
	const [ filters, setFilters ] = useState( { st: 'all' } );
	const [ busy, setBusy ] = useState( '' );
	const [ guideId, setGuideId ] = useState( '' );
	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : <Loading />;
	}

	const moduleState = ( m ) => {
		if ( m.connect ) {
			return m.on ? __( 'Connected', 'bookalia' ) : __( 'Not connected', 'bookalia' );
		}
		return m.on ? __( 'On', 'bookalia' ) : __( 'Off', 'bookalia' );
	};

	const toggle = ( m ) => {
		setBusy( m.id );
		api( 'modules/' + m.id, { method: 'PUT', data: { on: ! m.on } } )
			.then( ( next ) => {
				load.setData(
					Object.assign( {}, load.data, {
						groups: load.data.groups.map( ( g ) => Object.assign( {}, g, { items: g.items.map( ( x ) => ( x.id === next.id ? next : x ) ) } ) ),
					} )
				);
				// Keep the boot data in step, so an add-on's Settings sections show without a reload.
				const boot = window.bookaliaAdmin || {};
				if ( boot.modules && boot.modules[ next.id ] ) {
					boot.modules[ next.id ] = Object.assign( {}, boot.modules[ next.id ], { on: !! next.on } );
				}
				flash(
					next.on
						? sprintf( /* translators: %s: module. */ __( '%s turned on. Set it up when you are ready.', 'bookalia' ), next.name )
						: sprintf( /* translators: %s: module. */ __( '%s turned off', 'bookalia' ), next.name )
				);
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};

	// Where Set up goes comes with each module (its guide in PHP). The filter can still change it.
	const fromRest = {};
	load.data.groups.forEach( ( g ) => g.items.forEach( ( m ) => {
		if ( m.setup ) {
			fromRest[ m.id ] = m.setup;
		}
	} ) );
	const setup = applyFilters( 'bookalia.admin.moduleSetup', fromRest );
	// A route can open when its screen is there now (add-ons add screens while a module is on).
	const canGo = ( to ) => {
		const key = String( to || '' ).replace( /\?.*$/, '' );
		return !! key && hasScreen( key );
	};
	// Set up opens the page while the feature is on and has one; otherwise the guide.
	const setUp = ( m ) => {
		if ( m.available && ( m.on || m.connect ) && setup[ m.id ] && canGo( setup[ m.id ] ) ) {
			go( setup[ m.id ] );
			return;
		}
		setGuideId( m.id );
	};
	const allItems = load.data.groups.reduce( ( list, g ) => list.concat( g.items ), [] );
	const guided = guideId ? allItems.find( ( x ) => x.id === guideId ) : null;
	const st = filters.st;
	// The page opens on the features this site has (with a switch). The ones that come with a
	// paid plan show only when the In Bookalia Pro filter is picked.
	const paid = 'paid' === st;
	const inScope = ( m ) => ( paid ? ! m.available : !! m.available );
	const match = ( m ) =>
		inScope( m ) &&
		hit( q, [ m.name, m.description, m.plan_label ] ) &&
		( 'all' === st || paid || ( 'on' === st && m.on ) || ( 'off' === st && ! m.on ) );
	const groups = load.data.groups.map( ( g ) => Object.assign( {}, g, { shown: g.items.filter( match ) } ) ).filter( ( g ) => g.shown.length );
	const all = allItems.filter( inScope ).length;
	const hasPaid = allItems.some( ( m ) => ! m.available );
	const shown = groups.reduce( ( n, g ) => n + g.shown.length, 0 );

	return (
		<Fragment>
			<Toolbar
				label={ __( 'Features', 'bookalia' ) }
				ph={ __( 'Search features', 'bookalia' ) }
				noun={ __( 'features', 'bookalia' ) }
				q={ q }
				onQ={ setQ }
				filters={ [
					{
						key: 'st',
						label: __( 'On and off', 'bookalia' ),
						value: st,
						opts: [
							[ 'on', __( 'On', 'bookalia' ) ],
							[ 'off', __( 'Off', 'bookalia' ) ],
							[ 'paid', __( 'In Bookalia Pro', 'bookalia' ) ],
						],
					},
				] }
				onFilter={ ( k, v ) => setFilters( Object.assign( {}, filters, { [ k ]: v } ) ) }
				shown={ shown }
				total={ all }
			/>
			<div className="inset" style={ { padding: '14px 16px', fontSize: 14 } }>
				<b>{ __( 'Turn on what you need.', 'bookalia' ) }</b>{ ' ' }
				<span className="muted">
					{ __( 'Features you do not use stay off and do not slow your site.', 'bookalia' ) }
					{ hasPaid && ! paid && ' ' + __( 'To see what comes with Bookalia Pro, pick In Bookalia Pro in the filter.', 'bookalia' ) }
					{ paid && ' ' + __( 'These come with Bookalia Pro. The badge shows the plan.', 'bookalia' ) }
				</span>
			</div>
			{ ! groups.length && (
				<EmptyState pose="search" title={ __( 'Nothing matches', 'bookalia' ) } text={ __( 'Try another word or clear the filters.', 'bookalia' ) } />
			) }
			{ groups.map( ( g ) => (
				<Fragment key={ g.id }>
					<h2 className="h2" style={ { margin: '6px 6px -4px' } }>
						{ g.name }{ ' ' }
						<span className="muted" style={ { fontWeight: 600, fontSize: 13 } }>
							{ sprintf( /* translators: %d: modules that are on. */ __( '%d on', 'bookalia' ), g.items.filter( ( m ) => m.on ).length ) }
						</span>
					</h2>
					<div className="cgrid">
						{ g.shown.map( ( m ) => (
							<div key={ m.id } className="card glass" style={ { display: 'flex', flexDirection: 'column', gap: 10, padding: 16 } }>
								<div style={ { display: 'flex', gap: 10, alignItems: 'center' } }>
									<FeatureIcon id={ m.id } icon={ P[ m.icon ] ? m.icon : 'grid' } off={ ! m.on } />
									<b style={ { flex: 1, minWidth: 0, fontSize: 15 } }>{ m.name }</b>
									{ m.available && ! m.connect && (
										<Switch
											on={ m.on }
											disabled={ busy === m.id }
											onClick={ () => toggle( m ) }
											label={ sprintf( m.on ? /* translators: %s: module. */ __( 'Turn off %s', 'bookalia' ) : /* translators: %s: module. */ __( 'Turn on %s', 'bookalia' ), m.name ) }
										/>
									) }
								</div>
								<span className="muted" style={ { fontSize: 13, flex: 1 } }>
									{ m.description }
								</span>
								<div style={ { display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' } }>
									{ m.available && <span className={ 'pill ' + ( m.on ? 'p-done' : 'p-mute' ) }>{ moduleState( m ) }</span> }
									{ ! m.free && (
										<a
											className="pill p-in"
											href={ planUrl( m.plan ) }
											target="_blank"
											rel="noopener noreferrer"
											style={ { textDecoration: 'none' } }
											aria-label={ sprintf( /* translators: 1: module, 2: plan. */ __( '%1$s comes with Bookalia %2$s. See plans on getbookalia.com (opens in a new tab)', 'bookalia' ), m.name, m.plan_label ) }
										>
											{ m.plan_label }
										</a>
									) }
									<button
										type="button"
										className="btn sm gh"
										style={ { marginInlineStart: 'auto' } }
										onClick={ () => setUp( m ) }
										aria-label={
											m.available
												? sprintf( /* translators: %s: feature name. */ __( 'Set up %s', 'bookalia' ), m.name )
												: sprintf( /* translators: %s: feature name. */ __( 'How %s works', 'bookalia' ), m.name )
										}
									>
										{ m.available ? __( 'Set up', 'bookalia' ) : __( 'How it works', 'bookalia' ) }
									</button>
								</div>
							</div>
						) ) }
					</div>
				</Fragment>
			) ) }
			{ guided && (
				<ModuleGuide
					module={ guided }
					setup={ setup[ guided.id ] || '' }
					canGo={ canGo }
					go={ go }
					busy={ busy === guided.id }
					onToggle={ () => toggle( guided ) }
					planHref={ planUrl( guided.plan ) }
					onClose={ () => setGuideId( '' ) }
				/>
			) }
		</Fragment>
	);
}

Modules.ownsToolbar = true;

/**
 * Features: one page with two tabs, the features you turn on and the apps you connect.
 * #/modules?tab=apps opens the apps tab. It lists the apps that come with Bookalia; add-ons can swap in their own list.
 *
 * @param {Object} props Screen props.
 */
export default function Modules( props ) {
	const fromHash = () => ( /[?&]tab=apps\b/.test( window.location.hash ) ? 'apps' : 'features' );
	const [ tab, setTab ] = useState( fromHash );
	const Apps = VIEWS.integrations || FreeApps;
	const pick = ( t ) => {
		setTab( t );
		const base = window.location.hash.replace( /\?.*$/, '' ) || '#/modules';
		window.history.replaceState( null, '', base + ( 'apps' === t ? '?tab=apps' : '' ) );
	};
	return (
		<Fragment>
			{ Apps && (
				<div className="seg ftabs" role="tablist" aria-label={ __( 'Features', 'bookalia' ) }>
					<button type="button" role="tab" aria-selected={ 'features' === tab } className={ 'sb' + ( 'features' === tab ? ' on' : '' ) } onClick={ () => pick( 'features' ) }>
						{ __( 'Features', 'bookalia' ) }
					</button>
					<button type="button" role="tab" aria-selected={ 'apps' === tab } className={ 'sb' + ( 'apps' === tab ? ' on' : '' ) } onClick={ () => pick( 'apps' ) }>
						{ __( 'Connected apps', 'bookalia' ) }
					</button>
				</div>
			) }
			{ Apps && 'apps' === tab ? <Apps { ...props } /> : <ModuleList { ...props } /> }
		</Fragment>
	);
}
