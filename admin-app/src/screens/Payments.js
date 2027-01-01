/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Payments (design is.payments): totals, tabs (All, Paid, Waiting, Failed), search and
 * filters, and every payment received. The page's Download button saves the list as a CSV
 * file. Add-ons can add row actions, tabs and a part above the list.
 */
import { rowOpen, OpenBtn } from '../table';
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { Toolbar } from '../shell/PageHeader';
import { initials } from '../screens';
import { useLoad } from './parts';
import { avStyle, openFile } from './customers/ui';
import { openExport } from '../export/ExportDialog';
import BookingDetail from './bookings/BookingDetail';
import { dayLabel, fm, serviceOpts, useBookingSetup } from './bookings/shared';
import { term } from '../term';
import EmptyState from './EmptyState';

const TABS = () => [
	[ 'all', __( 'All', 'bookalia' ) ],
	[ 'paid', __( 'Paid', 'bookalia' ) ],
	[ 'waiting', __( 'Waiting', 'bookalia' ) ],
	[ 'failed', __( 'Failed', 'bookalia' ) ],
];
const PILL = { paid: 'p-done', pending: 'p-pend', failed: 'p-canc', replaced: 'p-mute', refunded: 'p-mute', partly_refunded: 'p-mute' };

/*
 * An add-on adds to this page with these filters:
 *   bookalia.admin.paymentsTabs     The tabs as [ key, label ].
 *   bookalia.admin.paymentsTop      Elements above the tabs (buttons and their drawers). Gets { reload, flash, go, boot }.
 *   bookalia.admin.paymentActions   Buttons for one row. Gets ( [], row, { reload, flash } ).
 *   bookalia.admin.paymentsNote     The note under the list (null hides it).
 */
export default function Payments( { cfg, flash, stamp, go, boot } ) {
	const { setup } = useBookingSetup();
	const [ tab, setTab ] = useState( 'all' );
	const [ q, setQ ] = useState( '' );
	const [ query, setQuery ] = useState( '' );
	const [ f, setF ] = useState( { method: 'all', when: 'all', service: 'all' } );
	const [ page, setPage ] = useState( 1 );
	const [ open, setOpen ] = useState( 0 );
	const per = 20;

	useEffect( () => {
		const t = setTimeout( () => setQuery( q ), 250 );
		return () => clearTimeout( t );
	}, [ q ] );
	useEffect( () => setPage( 1 ), [ tab, query, f ] );

	const filters = {
		tab,
		search: query,
		method: 'all' === f.method ? '' : f.method,
		when: 'all' === f.when ? '' : f.when,
		service: 'all' === f.service ? '' : f.service,
	};
	const list = useLoad( 'payments', Object.assign( { page, per_page: per, stamp }, filters ) );

	// The page's Download button.
	useEffect( () => {
		const onAction = ( e ) => {
			if ( e.detail && 'payments' === e.detail.screen && 'export' === e.detail.action ) {
				e.preventDefault();
				openExport( { dataset: 'payments', filters } );
			}
		};
		window.addEventListener( 'bookalia:page-action', onAction );
		return () => window.removeEventListener( 'bookalia:page-action', onAction );
	}, [ tab, query, f ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const data = list.data;
	const rows = data ? data.items : [];
	const tabs = applyFilters( 'bookalia.admin.paymentsTabs', TABS() );
	const hooks = { reload: list.reload, flash, go, boot };
	const pages = data ? Math.max( 1, Math.ceil( data.found / per ) ) : 1;

	return (
		<Fragment>
			{ data && (
				<section className="kpis k4" aria-label={ __( 'Payments in numbers', 'bookalia' ) }>
					{ data.tiles.map( ( k ) => (
						<div key={ k.key } className="kc glass">
							<div className="kt">{ k.label }</div>
							<div className="kv">{ k.value }</div>
							<div className="kn">{ k.note }</div>
						</div>
					) ) }
				</section>
			) }

			{ applyFilters( 'bookalia.admin.paymentsTop', null, hooks ) }

			<div className="tabs" role="group" aria-label={ __( 'Filter payments', 'bookalia' ) }>
				{ tabs.map( ( t ) => (
					<button key={ t[ 0 ] } type="button" className={ 'tab' + ( tab === t[ 0 ] ? ' on' : '' ) } aria-pressed={ tab === t[ 0 ] } onClick={ () => setTab( t[ 0 ] ) }>
						{ t[ 1 ] }
						<span className="n">{ data && data.counts ? data.counts[ t[ 0 ] ] : '' }</span>
					</button>
				) ) }
			</div>

			<Toolbar
				label={ cfg.title }
				ph={ cfg.tb.ph }
				noun={ cfg.tb.noun }
				q={ q }
				onQ={ setQ }
				filters={ [
					{ key: 'method', label: __( 'Any method', 'bookalia' ), value: f.method, opts: data ? data.methods : [] },
					{
						key: 'when',
						label: __( 'Any day', 'bookalia' ),
						value: f.when,
						opts: [
							[ 'today', __( 'Today', 'bookalia' ) ],
							[ 'week', __( 'Last 7 days', 'bookalia' ) ],
							[ 'month', __( 'This month', 'bookalia' ) ],
						],
					},
					{
						key: 'service',
						label: sprintf( /* translators: %s: business word, like service or client. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) ),
						value: f.service,
						opts: setup && setup.services.length > 1 ? serviceOpts( setup.services ) : [],
					},
				] }
				onFilter={ ( key, value ) => setF( ( now ) => Object.assign( {}, now, { [ key ]: value } ) ) }
				shown={ data ? data.found : 0 }
				total={ data ? data.total : 0 }
			/>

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
					pose={ data.total ? 'search' : 'sit' }
					title={ data.total ? __( 'No payments match', 'bookalia' ) : __( 'No payments yet', 'bookalia' ) }
					text={ data.total ? __( 'Try another tab, search or filter.', 'bookalia' ) : sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Payments show here when %1$s pay online or you take payment on %2$s.', 'bookalia' ), term( 'customer', 'plural' ), term( 'booking', 'plural' ) ) }
				/>
			) }

			{ rows.length > 0 && (
				<div className="tbox glass">
					<table className="tbl">
						<thead>
							<tr>
								<th>{ __( 'Date', 'bookalia' ) }</th>
								<th>{ term( 'customer', 'singular', true ) }</th>
								<th>{ __( 'What', 'bookalia' ) }</th>
								<th className="c2">{ __( 'Method', 'bookalia' ) }</th>
								<th>{ __( 'Status', 'bookalia' ) }</th>
								<th className="num">{ __( 'Amount', 'bookalia' ) }</th>
								<th className="tact">
									<span className="vh">{ __( 'Open', 'bookalia' ) }</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( r ) => (
								<tr { ...rowOpen( r.booking_id > 0 ? () => setOpen( r.booking_id ) : null, { key: r.id } ) }>
									<td className="nw">
										<b>{ dayLabel( r.date, setup && setup.today ) }</b>
										<div className="muted" style={ { fontSize: 13 } }>
											{ fm( r.time ) }
										</div>
									</td>
									<td className="lead">
										<div style={ { display: 'flex', gap: 10, alignItems: 'center' } }>
											<span className="av" style={ avStyle( r.customer || '?' ) }>
												{ initials( r.customer || '?' ) }
											</span>
											<b>{ r.customer || sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s', 'bookalia' ), term( 'customer' ) ) }</b>
										</div>
									</td>
									<td>
										{ r.service || '-' }
										{ r.code && (
											<div className="muted mono" style={ { fontSize: 12 } }>
												{ r.code }
											</div>
										) }
									</td>
									<td className="c2">{ r.method_label }</td>
									<td>
										<span className={ 'pill ' + ( PILL[ r.status ] || 'p-mute' ) }>{ r.status_label }</span>
									</td>
									<td className="num">
										<b>{ r.amount }</b>
										<div className="sub s2">{ r.method_label }</div>
									</td>
									<td className="tact">
										<div className="acts">
										{ applyFilters( 'bookalia.admin.paymentActions', [], r, hooks ) }
										{ r.booking_id > 0 && (
											<button
												type="button"
												className="btn sm"
												onClick={ () => openFile( 'bookings/' + r.booking_id + '/invoice' ).catch( ( e ) => flash( e.message ) ) }
												aria-label={ sprintf( /* translators: 1: business word for booking, 2: booking code. */ __( 'Invoice for %1$s %2$s', 'bookalia' ), term( 'booking' ), r.code ) }
											>
												{ __( 'Invoice', 'bookalia' ) }
											</button>
										) }
										{ r.booking_id > 0 && (
											<OpenBtn onClick={ () => setOpen( r.booking_id ) } label={ sprintf( /* translators: 1: business word for booking, 2: booking code. */ __( 'Open %1$s %2$s', 'bookalia' ), term( 'booking' ), r.code ) } />
										) }
										</div>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }

			{ data && data.found > per && (
				<div className="pager">
					<span className="muted">
						{ sprintf( /* translators: 1: first row, 2: last row, 3: all rows. */ __( 'Showing %1$d to %2$d of %3$d', 'bookalia' ), ( page - 1 ) * per + 1, Math.min( data.found, page * per ), data.found ) }
					</span>
					<div style={ { display: 'flex', gap: 6, alignItems: 'center' } }>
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

			{ applyFilters( 'bookalia.admin.paymentsNote', null, hooks ) }

			{ !! open && <BookingDetail id={ open } setup={ setup } flash={ flash } onClose={ () => setOpen( 0 ) } onChanged={ () => list.reload() } /> }
		</Fragment>
	);
}

Payments.ownsToolbar = true;
