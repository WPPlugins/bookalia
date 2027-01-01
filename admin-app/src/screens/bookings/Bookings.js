/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Bookings: tabs (All, Upcoming, To confirm, Completed, Cancelled), search and filters,
 * bulk status changes, the table with a status menu per row, paging, and the details drawer.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { Toolbar } from '../../shell/PageHeader';
import { dateRange } from '../../shell/SearchBar';
import { initials } from '../../screens';
import { useLoad } from '../parts';
import api from '../../api';
import { avStyle } from '../customers/ui';
import { openExport } from '../../export/ExportDialog';
import BookingDetail from './BookingDetail';
import ShareButton from './ShareLink';
import { Badges, PayPill, dayLabel, fm, serviceOpts, useBookingSetup } from './shared';
import { perPage } from '../../prefs';
import { term } from '../../term';
import EmptyState from '../EmptyState';
import { rowOpen, OpenBtn } from '../../table';

const TABS = () => [
	[ 'all', __( 'All', 'bookalia' ) ],
	[ 'upcoming', __( 'Upcoming', 'bookalia' ) ],
	[ 'pending', __( 'To confirm', 'bookalia' ) ],
	[ 'completed', __( 'Completed', 'bookalia' ) ],
	[ 'cancelled', __( 'Cancelled', 'bookalia' ) ],
];

export default function Bookings( { cfg, flash, stamp } ) {
	const { setup } = useBookingSetup();
	// A link like #/appointments?tab=pending (from Lia on the Dashboard) opens that tab.
	const [ tab, setTab ] = useState( () => {
		const m = /[?&]tab=([a-z_]+)/.exec( window.location.hash );
		return m && TABS().some( ( t ) => t[ 0 ] === m[ 1 ] ) ? m[ 1 ] : 'all';
	} );
	const [ q, setQ ] = useState( '' );
	const [ query, setQuery ] = useState( '' ); // Debounced search.
	const [ f, setF ] = useState( { service: 'all', when: 'all', dates: 'all', pay: 'all' } );
	const [ sort, setSort ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ per, setPer ] = useState( () => perPage( 10 ) );
	const [ sel, setSel ] = useState( {} );
	const [ open, setOpen ] = useState( 0 );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		const t = setTimeout( () => setQuery( q ), 250 );
		return () => clearTimeout( t );
	}, [ q ] );
	useEffect( () => setPage( 1 ), [ tab, query, f, per, sort ] );
	const range = dateRange( f.dates );

	// Filters from add-ons are sent under their own name.
	const more = {};
	Object.keys( f ).forEach( ( k ) => {
		if ( [ 'service', 'when', 'dates', 'pay' ].indexOf( k ) < 0 && f[ k ] && 'all' !== f[ k ] ) {
			more[ k ] = f[ k ];
		}
	} );
	const filters = Object.assign( more, {
		tab,
		search: query,
		service: 'all' === f.service ? '' : f.service,
		when: range ? 'range' : 'all' === f.when ? '' : f.when,
		from: range ? range[ 0 ] : '',
		to: range ? range[ 1 ] : '',
		pay: 'all' === f.pay ? '' : f.pay,
		sort,
	} );
	const list = useLoad( 'bookings', Object.assign( { page, per_page: per, stamp }, filters ) );

	// The page's Download button: the bookings in this tab, search and filters, as a CSV file.
	useEffect( () => {
		const onAction = ( e ) => {
			if ( e.detail && 'appointments' === e.detail.screen && 'export' === e.detail.action ) {
				e.preventDefault();
				openExport( { dataset: 'bookings', filters } );
			}
		};
		window.addEventListener( 'bookalia:page-action', onAction );
		return () => window.removeEventListener( 'bookalia:page-action', onAction );
	}, [ tab, query, f, sort ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const statuses = setup ? setup.statuses : [];
	const data = list.data;
	const rows = data ? data.items : [];
	const selIds = Object.keys( sel ).map( Number );
	const allOn = rows.length > 0 && rows.every( ( r ) => sel[ r.id ] );
	const pages = data ? Math.max( 1, Math.ceil( data.found / per ) ) : 1;

	const setStatus = ( ids, status, message ) => {
		setBusy( true );
		const req = 1 === ids.length ? api( 'bookings/' + ids[ 0 ], { method: 'PATCH', data: { status } } ) : api( 'bookings/bulk', { method: 'POST', data: { ids, status } } );
		return req
			.then( () => {
				flash( message );
				setSel( {} );
				list.reload();
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const bulk = ( status, words ) => () =>
		setStatus(
			selIds,
			status,
			sprintf( /* translators: 1: number of bookings, 2: business word for bookings, 3: what happened. */ __( '%1$d %2$s %3$s', 'bookalia' ), selIds.length, term( 'booking', 'plural' ), words )
		);

	return (
		<Fragment>
			<div style={ { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap' } }>
			<div className="tabs" style={ { minWidth: 0 } } role="group" aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Filter %s', 'bookalia' ), term( 'booking', 'plural' ) ) }>
				{ TABS().map( ( t ) => (
					<button key={ t[ 0 ] } type="button" className={ 'tab' + ( tab === t[ 0 ] ? ' on' : '' ) } aria-pressed={ tab === t[ 0 ] } onClick={ () => setTab( t[ 0 ] ) }>
						{ t[ 1 ] }
						<span className="n">{ data && data.counts ? data.counts[ t[ 0 ] ] : '' }</span>
					</button>
				) ) }
			</div>
			<ShareButton flash={ flash } />
			</div>

			<Toolbar
				label={ cfg.title }
				ph={ cfg.tb.ph }
				noun={ cfg.tb.noun }
				q={ q }
				onQ={ setQ }
				filters={ applyFilters( 'bookalia.admin.bookingsFilters', [
					{ key: 'service', label: sprintf( /* translators: %s: business word, like service or client. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) ), value: f.service, opts: setup ? serviceOpts( setup.services ) : [] },
					{
						key: 'when',
						label: __( 'Any date', 'bookalia' ),
						value: f.when,
						opts: [
							[ 'today', __( 'Today', 'bookalia' ) ],
							[ 'upcoming', __( 'Upcoming', 'bookalia' ) ],
							[ 'past', __( 'Past', 'bookalia' ) ],
						],
					},
					{ key: 'dates', type: 'date', label: __( 'Any day', 'bookalia' ), value: f.dates, opts: [] },
					{
						key: 'pay',
						label: __( 'Any payment', 'bookalia' ),
						value: f.pay,
						opts: [
							[ 'paid', __( 'Paid', 'bookalia' ) ],
							[ 'unpaid', __( 'Unpaid', 'bookalia' ) ],
							[ 'venue', __( 'Pay at venue', 'bookalia' ) ],
						],
					},
				], { setup, value: f } ).filter( ( x ) => 'date' === x.type || x.opts.length ) }
				onFilter={ ( key, value ) => setF( ( now ) => Object.assign( {}, now, { [ key ]: value } ) ) }
				sort={ {
					value: sort,
					onChange: setSort,
					opts: [
						[ '', __( 'Best for this tab', 'bookalia' ) ],
						[ 'latest', __( 'Latest first', 'bookalia' ) ],
						[ 'soonest', __( 'Soonest first', 'bookalia' ) ],
					],
				} }
				shown={ data ? data.found : 0 }
				total={ data ? data.total : 0 }
			/>

			{ selIds.length > 0 && (
				<div className="bulk glass">
					<b>{ sprintf( /* translators: %d: number selected. */ __( '%d selected', 'bookalia' ), selIds.length ) }</b>
					<button type="button" className="btn sm" disabled={ busy } onClick={ bulk( 'confirmed', __( 'confirmed', 'bookalia' ) ) }>
						{ __( 'Confirm', 'bookalia' ) }
					</button>
					<button type="button" className="btn sm" disabled={ busy } onClick={ bulk( 'completed', __( 'marked as completed', 'bookalia' ) ) }>
						{ __( 'Mark completed', 'bookalia' ) }
					</button>
					<button type="button" className="btn sm rd" disabled={ busy } onClick={ bulk( 'cancelled', __( 'cancelled', 'bookalia' ) ) }>
						{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel %s', 'bookalia' ), term( 'booking', 'plural' ) ) }
					</button>
					<button type="button" className="btn sm gh" onClick={ () => setSel( {} ) }>
						{ __( 'Clear', 'bookalia' ) }
					</button>
				</div>
			) }

			{ list.error && ! data && (
				<section className="card glass emptyc" role="alert">
					<b style={ { fontSize: 17 } }>{ __( 'We could not load this', 'bookalia' ) }</b>
					<span className="muted">{ list.error }</span>
					<button type="button" className="btn" onClick={ list.reload }>
						{ __( 'Try again', 'bookalia' ) }
					</button>
				</section>
			) }

			{ data && ! rows.length && (
				<EmptyState
					pose={ data.total ? 'search' : 'wave' }
					title={ data.total ? sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s match', 'bookalia' ), term( 'booking', 'plural' ) ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s yet', 'bookalia' ), term( 'booking', 'plural' ) ) }
					text={ data.total ? __( 'Try another tab, search or filter.', 'bookalia' ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Lia is keeping your calendar ready. Tap New %s to book someone in.', 'bookalia' ), term( 'booking' ) ) }
				/>
			) }

			{ rows.length > 0 && (
				<div className="tbox glass">
					<table className="tbl">
						<thead>
							<tr>
								<th className="cbc keep">
									<input
										type="checkbox"
										className="cbx"
										aria-label={ __( 'Select all on this page', 'bookalia' ) }
										checked={ allOn }
										onChange={ () => {
											const x = Object.assign( {}, sel );
											rows.forEach( ( r ) => ( allOn ? delete x[ r.id ] : ( x[ r.id ] = true ) ) );
											setSel( x );
										} }
									/>
								</th>
								<th className="c2">{ __( 'ID', 'bookalia' ) }</th>
								<th>{ __( 'When', 'bookalia' ) }</th>
								<th>{ term( 'customer', 'singular', true ) }</th>
								<th>{ term( 'service', 'singular', true ) }</th>
								<th className="c3">{ term( 'staff', 'plural', true ) }</th>
								<th>{ __( 'Status', 'bookalia' ) }</th>
								<th className="c2">{ __( 'Payment', 'bookalia' ) }</th>
								<th className="num">{ __( 'Price', 'bookalia' ) }</th>
								<th className="tact">
									<span className="vh">{ __( 'Open', 'bookalia' ) }</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( r ) => (
								<tr { ...rowOpen( () => setOpen( r.id ), { key: r.id, className: sel[ r.id ] ? 'picked' : '' } ) }>
									<td className="cbc">
										<input
											type="checkbox"
											className="cbx"
											aria-label={ sprintf( /* translators: 1: business word for booking, 2: booking number. */ __( 'Select %1$s %2$d', 'bookalia' ), term( 'booking' ), r.id ) }
											checked={ !! sel[ r.id ] }
											onChange={ () => {
												const x = Object.assign( {}, sel );
												if ( x[ r.id ] ) {
													delete x[ r.id ];
												} else {
													x[ r.id ] = true;
												}
												setSel( x );
											} }
										/>
									</td>
									<td className="nw c2">
										<span className="mono">#{ r.id }</span>
										<div className="muted" style={ { fontSize: 12 } }>
											{ r.code }
										</div>
									</td>
									<td>
										<b className="nw">{ dayLabel( r.date, setup && setup.today ) }</b>
										<div className="muted" style={ { fontSize: 13 } }>
											{ sprintf( /* translators: 1: start time, 2: length in minutes. */ __( '%1$s, %2$d min', 'bookalia' ), fm( r.time ), r.duration_min ) }
										</div>
										<div className="sub s2 mono">#{ r.id }</div>
									</td>
									<td className="lead">
										<div style={ { display: 'flex', gap: 10, alignItems: 'center' } }>
											<span className="av" style={ avStyle( r.customer ) }>
												{ initials( r.customer ) }
											</span>
											<div style={ { minWidth: 0 } }>
												<b>{ r.customer }</b>
												<div className="muted" style={ { fontSize: 12 } }>
													{ r.phone || r.email }
												</div>
											</div>
										</div>
									</td>
									<td>
										{ r.service }
										{ !! r.staff && <div className="sub s3">{ r.staff.split( ' ' )[ 0 ] }</div> }
									</td>
									<td className="c3">{ r.staff ? r.staff.split( ' ' )[ 0 ] : '-' }</td>
									<td>
										<div>
											<div className="fsel sm">
												<select
													aria-label={ sprintf( /* translators: 1: business word for booking, 2: booking number. */ __( 'Status for %1$s %2$d', 'bookalia' ), term( 'booking' ), r.id ) }
													style={ { background: r.status_color + '22', color: r.status_color } }
													value={ r.status }
													disabled={ busy }
													onChange={ ( e ) => {
														const s = statuses.find( ( x ) => x.key === e.target.value );
														setStatus( [ r.id ], e.target.value, sprintf( /* translators: 1: business word for booking, 2: booking number, 3: status. */ __( '%1$s #%2$d is now %3$s.', 'bookalia' ), term( 'booking', 'singular', true ), r.id, ( s ? s.label : e.target.value ).toLowerCase() ) );
													} }
												>
													{ statuses.map( ( s ) => (
														<option key={ s.key } value={ s.key }>
															{ s.label }
														</option>
													) ) }
												</select>
											</div>
										</div>
									</td>
									<td className="c2">
										<PayPill b={ r } />
										<Badges b={ r } />
									</td>
									<td className="num">
										{ r.total_display }
										<div className="s2" style={ { marginTop: 4 } }>
											<PayPill b={ r } />
										</div>
									</td>
									<td className="tact">
										<OpenBtn onClick={ () => setOpen( r.id ) } label={ sprintf( /* translators: 1: business word for booking, 2: booking number. */ __( 'Open %1$s %2$d', 'bookalia' ), term( 'booking' ), r.id ) } />
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }

			{ data && data.found > 0 && (
				<div className="pager">
					<span className="muted">
						{ sprintf( /* translators: 1: first row, 2: last row, 3: all rows. */ __( 'Showing %1$d to %2$d of %3$d', 'bookalia' ), ( page - 1 ) * per + 1, Math.min( data.found, page * per ), data.found ) }
					</span>
					<div style={ { display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' } }>
						<span className="muted">{ __( 'Per page', 'bookalia' ) }</span>
						<div className="fsel sm">
							<select value={ String( per ) } onChange={ ( e ) => setPer( parseInt( e.target.value, 10 ) || 10 ) } aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s per page', 'bookalia' ), term( 'booking', 'plural', true ) ) }>
								{ [ 10, 20, 25, 50, 100 ].map( ( n ) => (
									<option key={ n } value={ String( n ) }>
										{ n }
									</option>
								) ) }
							</select>
						</div>
						<button type="button" className="pgb" disabled={ page <= 1 } onClick={ () => setPage( page - 1 ) } aria-label={ __( 'Previous page', 'bookalia' ) }>
							‹
						</button>
						<span className="muted">{ sprintf( /* translators: 1: page, 2: pages. */ __( '%1$d of %2$d', 'bookalia' ), page, pages ) }</span>
						<button type="button" className="pgb" disabled={ page >= pages } onClick={ () => setPage( page + 1 ) } aria-label={ __( 'Next page', 'bookalia' ) }>
							›
						</button>
					</div>
				</div>
			) }

			{ !! open && <BookingDetail id={ open } setup={ setup } flash={ flash } onClose={ () => setOpen( 0 ) } onChanged={ () => list.reload() } /> }
		</Fragment>
	);
}

Bookings.ownsToolbar = true;
