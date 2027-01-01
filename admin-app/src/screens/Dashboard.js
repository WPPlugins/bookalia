/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The Dashboard (design is.dashboard): widgets with real numbers only. Each person can add,
 * hide, move and resize widgets (Customize); the layout is saved in their own user meta.
 *
 * An add-on adds widgets with the bookalia.admin.dashboardWidgets filter. Each entry is either
 * [ id, default size, element, title, short text, colour, letters, icon ] (only the first three
 * are needed) or an object { id, size, el, title, desc, color, icon, module }. Sizes: s, m, l or f
 * (full width). The icon is a name from icons.js or a path; without one the module's icon is used.
 * The filter's third argument has helpers: go, flash, openDrawer, Card (the card shell with an
 * icon header), Tile (the icon tile) and Stat (a card that draws a
 * widget's numbers from GET dashboard/widgets/{id}).
 *
 * The server says, in d.widgets, which widgets the person may see and which are not ready yet
 * (their feature is off or not set up). Those stay off and leave the dashboard.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { activityText, activityIcon } from './bookings/activity';
import { Chat } from './Assistant';
import { applyFilters } from '@wordpress/hooks';
import { useLoad, Loading, LoadError, Switch } from './parts';
import { initials } from '../screens';
import { avStyle } from './customers/ui';
import { fm, useBookingSetup } from './bookings/shared';
import BookingDetail from './bookings/BookingDetail';
import { blockPlace, sideBySide } from './bookings/lanes';
import { Icon } from '../icons';
import api from '../api';
import { loc } from '../locale';
import { term } from '../term';
import { can } from '../access';
import Lia from '../Lia';
import EmptyState from './EmptyState';
import { StatWidget, WTile, WidgetCard } from './dashboard/kit';
import Hello from './dashboard/Hello';
import Glance from './dashboard/Glance';
import { withNeeds, shownLayout, libraryRows } from './dashboard/needs';

const COLORS = [ '#5B4BF5', '#F472B6', '#60A5FA', '#FBBF24', '#94A3B8' ];
const DAY_NAMES = ( date ) => new Date( date + 'T12:00:00' ).toLocaleDateString( loc(), { weekday: 'short' } );
const SIZES = () => [
	[ 's', __( 'S', 'bookalia' ), __( 'small', 'bookalia' ) ],
	[ 'm', __( 'M', 'bookalia' ), __( 'medium', 'bookalia' ) ],
	[ 'l', __( 'L', 'bookalia' ), __( 'large', 'bookalia' ) ],
	[ 'f', __( 'Full', 'bookalia' ), __( 'full width', 'bookalia' ) ],
];
// Lia's banner and the At a glance rows lead; Today in numbers and Needs your attention repeat
// them, so they wait in the widget library.
const DEFAULT_LAYOUT = [ 'hello', 'glance', 'next', 'schedule', 'value', 'mix', 'quick', 'activity', 'top' ];
// Columns of the 12 column grid each size takes: on wide screens and on tablets (phones use 12).
const SPAN = { s: 4, m: 6, l: 8, f: 12 };
const SPAN_T = { s: 6, m: 6, l: 12, f: 12 };
// Today in numbers tiles, in order (the same ids as DashboardController::KPIS).
const KPI_IDS = [ 'today', 'value', 'pending', 'noshow', 'new', 'rebook' ];
// Masonry: the height of one grid row and the space between widgets, in pixels.
const MAS_ROW = 4;
const MAS_GAP = 18;

/**
 * Pack widgets into full rows, in the saved order: when the next widget does not fit, the last
 * widget of the row grows to fill the gap. So rows never end ragged, and nothing moves.
 *
 * @param {Array}  items Layout items with a size.
 * @param {Object} cols  Columns per size.
 * @return {number[]} Columns for each item.
 */
export const pack = ( items, cols ) => {
	const out = [];
	let row = [];
	let used = 0;
	const close = () => {
		if ( row.length && used < 12 ) {
			out[ row[ row.length - 1 ] ] += 12 - used;
		}
		row = [];
		used = 0;
	};
	items.forEach( ( w, i ) => {
		const c = cols[ w.size ] || 12;
		if ( used + c > 12 ) {
			close();
		}
		out[ i ] = c;
		row.push( i );
		used += c;
	} );
	close();
	return out;
};

const PILL = { completed: 'p-done', confirmed: 'p-conf', pending: 'p-pend', cancelled: 'p-canc', no_show: 'p-canc' };
const toMin = ( t ) => {
	const p = String( t || '0:0' ).split( ':' );
	return ( parseInt( p[ 0 ], 10 ) || 0 ) * 60 + ( parseInt( p[ 1 ], 10 ) || 0 );
};
const hhmm = ( m ) => String( Math.floor( m / 60 ) ).padStart( 2, '0' ) + ':' + String( m % 60 ).padStart( 2, '0' );

// A change badge: "+3" or "-12%" against last week or last month, green when it is better.
const delta = ( now, before, pct, lowerIsBetter ) => {
	if ( undefined === before || null === before || ( ! now && ! before ) ) {
		return null;
	}
	let text;
	if ( pct ) {
		if ( ! before ) {
			return null;
		}
		const p = Math.round( ( ( now - before ) / before ) * 100 );
		text = ( p > 0 ? '+' : '' ) + p + '%';
	} else {
		const d = now - before;
		text = ( d > 0 ? '+' : '' ) + d;
	}
	const better = lowerIsBetter ? now < before : now > before;
	return { text, cls: 'dl0 ' + ( now === before ? 'nt' : better ? 'up' : 'dn' ) };
};

// Each widget's tile, set when the dashboard draws, for the small icon in card headings.
const TILES = {};
function HeadTile( { id } ) {
	return TILES[ id ] ? <WTile w={ TILES[ id ] } small /> : null;
}

// A short empty state inside a widget: Lia sits next to one line, not a big blank card.
export function Quiet( { text } ) {
	return (
		<div className="bk-quiet">
			<Lia pose="sit" size={ 54 } />
			<p className="muted">{ text }</p>
		</div>
	);
}

// The tiles of Today in numbers. Each person picks which show (Customize); in Customize every
// tile shows, the hidden ones faded, with a switch on each.
function Kpis( { k, go, shown, edit, onToggle } ) {
	const rebook = k.rebook || { rate: 0, people: 0 };
	const tiles = [
		{
			id: 'today',
			label: sprintf( /* translators: %s: business word, like service or client. */ __( '%s today', 'bookalia' ), term( 'booking', 'plural', true ) ),
			ico: 'calcheck', color: '#2563EB',
			value: String( k.today ),
			d: delta( k.today, k.today_before, false ),
			note: k.today ? sprintf( /* translators: %d: bookings. */ __( '%d still to come.', 'bookalia' ), k.still ) : __( 'Nothing booked today.', 'bookalia' ),
			to: 'calendar',
		},
		{ id: 'value', label: __( 'Booked value', 'bookalia' ), ico: 'coins', color: '#16A34A', value: k.value, d: delta( k.value_cents, k.value_before, true ), note: sprintf( /* translators: %s: business word, like service or client. */ __( 'All of today’s %s, against the same day last week.', 'bookalia' ), term( 'booking', 'plural' ) ), to: 'appointments' },
		{
			id: 'pending',
			label: __( 'To confirm', 'bookalia' ),
			ico: 'alert', color: '#E0652A',
			value: String( k.pending ),
			note: k.pending ? __( 'They wait for your answer.', 'bookalia' ) : __( 'All confirmed.', 'bookalia' ),
			to: 'appointments',
		},
		{
			id: 'noshow',
			label: __( 'Missed a visit before', 'bookalia' ),
			ico: 'userx', color: '#DC2626',
			value: String( k.missed_before || 0 ),
			note: k.missed_before ? __( 'Coming today and did not show up once. A quick reminder helps.', 'bookalia' ) : __( 'Nobody today has missed a visit before.', 'bookalia' ),
			to: 'appointments',
		},
		{ id: 'new', label: sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'customer', 'plural' ) ), ico: 'userplus', color: '#7C3AED', value: String( k.new_customers ), d: delta( k.new_customers, k.new_before, true ), note: __( 'This month, against the same days last month.', 'bookalia' ), to: 'customers' },
		{
			id: 'rebook',
			label: __( 'Rebooking rate', 'bookalia' ),
			ico: 'refresh', color: '#0E7C86',
			value: rebook.people ? rebook.rate + '%' : __( 'Not yet', 'bookalia' ),
			note: rebook.people ? sprintf( /* translators: %d: people. */ _n( 'Of %d person who came 1 to 4 months ago, this many booked again.', 'Of %d people who came 1 to 4 months ago, this many booked again.', rebook.people, 'bookalia' ), rebook.people ) : __( 'Shows once people have come back for a while.', 'bookalia' ),
			to: 'customers',
		},
	];
	const isOn = ( t ) => ! Array.isArray( shown ) || shown.indexOf( t.id ) >= 0;
	const list = edit ? tiles : tiles.filter( isOn );
	if ( ! list.length ) {
		return null;
	}
	return (
		<section className="kpis fit" aria-label={ __( 'Today in numbers', 'bookalia' ) }>
			{ list.map( ( t ) => (
				<div key={ t.id } className={ 'kc glass' + ( edit && ! isOn( t ) ? ' koff' : '' ) } data-kpi={ t.id }>
					<div className="kt">
						<WTile w={ { id: 'kpi', icon: t.ico, color: t.color } } small />
						{ t.label }
						{ edit && (
							<span className="kswitch">
								<Switch on={ isOn( t ) } onClick={ () => onToggle( t.id ) } label={ sprintf( isOn( t ) ? /* translators: %s: tile name. */ __( 'Hide %s', 'bookalia' ) : /* translators: %s: tile name. */ __( 'Show %s', 'bookalia' ), t.label ) } />
							</span>
						) }
					</div>
					<div className="kvrow">
						<span className="kv">{ t.value }</span>
						{ t.d && <span className={ t.d.cls }>{ t.d.text }</span> }
					</div>
					<button type="button" className="knote" onClick={ () => go( t.to ) }>
						<span>{ t.note }</span>
						<Icon d="M9 6l6 6-6 6" size={ 14 } width={ 2.6 } />
					</button>
				</div>
			) ) }
		</section>
	);
}

// The assistant on the Dashboard: the same chat as the AI assistant page, or a nudge to add a key.
function AssistantWidget( { flash, go } ) {
	const ai = useLoad( 'settings/ai' );
	if ( ai.data && ai.data.ready ) {
		return <Chat flash={ flash } compact />;
	}
	return (
		<section className="card glass emptyc">
			<span className="orb big"></span>
			<b style={ { fontSize: 16 } }>{ __( 'Ask about your day in plain words', 'bookalia' ) }</b>
			<span className="muted" style={ { fontSize: 13 } }>{ __( 'Set up the AI assistant on its page to start.', 'bookalia' ) }</span>
			<button type="button" className="btn sm" onClick={ () => go( 'assistant' ) }>
				{ __( 'Open the AI assistant', 'bookalia' ) }
			</button>
		</section>
	);
}

function Next( { b, open, onDone } ) {
	if ( ! b ) {
		return (
			<section className="next" aria-labelledby="dash-next">
				<div className="lbl" id="dash-next">
					{ __( 'Up next', 'bookalia' ) }
				</div>
				<div className="next-empty">
					<Lia pose="sleep" size={ 64 } />
					<div style={ { fontSize: 17, fontWeight: 700 } }>{ __( 'Nothing booked yet', 'bookalia' ) }</div>
				</div>
			</section>
		);
	}
	const inTime =
		b.in_min < 60
			? sprintf( /* translators: %d: minutes. */ __( 'Up next, in %d min', 'bookalia' ), b.in_min )
			: sprintf( /* translators: %d: hours. */ _n( 'Up next, in %d hour', 'Up next, in %d hours', Math.round( b.in_min / 60 ), 'bookalia' ), Math.round( b.in_min / 60 ) );
	return (
		<section className="next" aria-labelledby="dash-next">
			<div className="lbl" id="dash-next">
				{ inTime }
			</div>
			<div style={ { display: 'flex', gap: 12, alignItems: 'center' } }>
				<span className="av" style={ Object.assign( avStyle( b.customer, 44 ), { background: 'rgba(255,255,255,.16)', color: '#fff' } ) }>
					{ initials( b.customer ) }
				</span>
				<div style={ { minWidth: 0 } }>
					<div style={ { fontSize: 19, fontWeight: 700 } }>{ b.customer }</div>
					<div style={ { color: 'rgba(255,255,255,.72)', fontSize: 13 } }>{ b.staff ? sprintf( /* translators: 1: service, 2: staff. */ __( '%1$s with %2$s', 'bookalia' ), b.service, b.staff ) : b.service }</div>
				</div>
			</div>
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn sm" style={ { background: '#fff', color: '#15142B' } } onClick={ () => open( b.id ) }>
					{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Open %s', 'bookalia' ), term( 'booking' ) ) }
				</button>
				{ 'pending' === b.status && (
					<button type="button" className="btn sm" style={ { background: 'rgba(255,255,255,.14)', color: '#fff', boxShadow: 'none' } } onClick={ onDone }>
						{ __( 'Confirm', 'bookalia' ) }
					</button>
				) }
			</div>
		</section>
	);
}

function Value( { value } ) {
	const max = Math.max( 1, ...value.days.map( ( d ) => d.cents ) );
	return (
		<section className="card glass" aria-labelledby="dash-value">
			<div className="chead">
				<h2 id="dash-value" className="h2 hwt">
					<HeadTile id="value" />
					{ __( 'Booked value, last 14 days', 'bookalia' ) }
				</h2>
				<span className="pill p-done">{ sprintf( /* translators: %s: amount. */ __( '%s total', 'bookalia' ), value.total ) }</span>
			</div>
			<div className="bars">
				{ value.days.map( ( d, i ) => {
					const today = i === value.days.length - 1;
					const day = today ? __( 'Today', 'bookalia' ) : DAY_NAMES( d.date );
					return (
						<button
							key={ d.date }
							type="button"
							className={ 'bar' + ( i < 7 ? ' old' : '' ) + ( today ? ' now' : '' ) }
							aria-label={ sprintf( /* translators: 1: day, 2: amount. */ __( '%1$s: %2$s', 'bookalia' ), day, d.label ) }
						>
							<span className="btip" aria-hidden="true">
								{ d.label }
							</span>
							<span className="bfill" style={ { height: Math.max( 4, Math.round( ( d.cents / max ) * 150 ) ) } }></span>
							<span>{ day }</span>
						</button>
					);
				} ) }
			</div>
		</section>
	);
}

function Mix( { mix } ) {
	let at = 0;
	const stops = mix.items.map( ( m, i ) => {
		const from = at;
		at += ( m.count / Math.max( 1, mix.total ) ) * 360;
		return COLORS[ i ] + ' ' + from.toFixed( 1 ) + 'deg ' + at.toFixed( 1 ) + 'deg';
	} );
	return (
		<section className="card glass" aria-labelledby="dash-mix">
			<div className="chead">
				<h2 id="dash-mix" className="h2 hwt">
					<HeadTile id="mix" />
					{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s mix this month', 'bookalia' ), term( 'service', 'singular', true ) ) }
				</h2>
			</div>
			{ ! mix.total && <Quiet text={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s this month yet.', 'bookalia' ), term( 'booking', 'plural' ) ) } /> }
			{ mix.total > 0 && (
				<div style={ { display: 'flex', gap: 18, alignItems: 'center', flexWrap: 'wrap' } }>
					<div className="donut" style={ { background: 'conic-gradient(' + stops.join( ',' ) + ')' } }>
						<div className="dctr">
							<b>{ mix.total }</b>
							{ term( 'booking', 1 === mix.total ? 'singular' : 'plural' ) }
						</div>
					</div>
					<div className="leg">
						{ mix.items.map( ( m, i ) => (
							<div key={ i }>
								<i style={ { background: COLORS[ i ] } }></i>
								<span>{ m.name || __( 'Other', 'bookalia' ) }</span>
								<b>{ Math.round( ( m.count / mix.total ) * 100 ) + '%' }</b>
							</div>
						) ) }
					</div>
				</div>
			) }
		</section>
	);
}

function Attention( { d, go, openDrawer } ) {
	const items = [];
	if ( ! d.setup.services ) {
		items.push( {
			title: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add your first %s', 'bookalia' ), term( 'service' ) ),
			sub: sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( '%1$s can book once %2$s are online.', 'bookalia' ), term( 'customer', 'plural', true ), term( 'service', 'plural' ) ),
			action: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a %s', 'bookalia' ), term( 'service' ) ),
			act: () => openDrawer( 'services' ),
			ico: { background: 'rgba(37,99,235,.14)', color: '#2563EB' },
			icon: 'tag',
		} );
	}
	if ( d.kpis.pending ) {
		items.push( {
			title: sprintf( /* translators: 1: number, 2: business word, like bookings. */ __( '%1$d %2$s waiting for you', 'bookalia' ), d.kpis.pending, term( 'booking', 1 === d.kpis.pending ? 'singular' : 'plural' ) ),
			sub: __( 'They get a message as soon as you confirm.', 'bookalia' ),
			action: __( 'Review now', 'bookalia' ),
			act: () => go( 'appointments' ),
			ico: { background: 'rgba(245,158,11,.18)', color: '#A16207' },
			icon: 'clock',
		} );
	}
	if ( d.unpaid.count ) {
		items.push( {
			title: sprintf( /* translators: 1: number, 2: business word, like bookings, 3: amount. */ __( '%1$d %2$s today not paid, %3$s due', 'bookalia' ), d.unpaid.count, term( 'booking', 1 === d.unpaid.count ? 'singular' : 'plural' ), d.unpaid.total ),
			sub: __( 'Take payment when they arrive.', 'bookalia' ),
			action: sprintf( /* translators: %s: business word, like service or client. */ __( 'See %s', 'bookalia' ), term( 'booking', 'plural' ) ),
			act: () => go( 'appointments' ),
			ico: { background: 'rgba(239,68,68,.14)', color: '#DC2626' },
			icon: 'coins',
		} );
	}
	return (
		<section className="card glass" aria-labelledby="dash-att">
			<div className="chead">
				<h2 id="dash-att" className="h2 hwt">
					<HeadTile id="attention" />
					{ __( 'Needs your attention', 'bookalia' ) }
				</h2>
				{ items.length > 0 && <span className="pill p-pend">{ items.length }</span> }
			</div>
			{ ! items.length && <Quiet text={ __( 'All clear. Nothing needs you now.', 'bookalia' ) } /> }
			<div className="gh2" style={ { gap: '0 24px' } }>
				{ items.map( ( t ) => (
					<div key={ t.title } className="att">
						<span className="ico" style={ t.ico } aria-hidden="true">
							<Icon d={ t.icon } size={ 16 } width={ 2.1 } />
						</span>
						<div style={ { flex: 1, minWidth: 0 } }>
							<b>{ t.title }</b>
							<p>{ t.sub }</p>
							<button type="button" className="btn sm" onClick={ t.act }>
								{ t.action }
							</button>
						</div>
					</div>
				) ) }
			</div>
		</section>
	);
}

function Quick( { go, openDrawer } ) {
	const acts = [
		[ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ), __( 'Book someone in', 'bookalia' ), 'calplus', '#5B4BF5', () => openDrawer( 'newBooking' ) ],
		[ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'customer' ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Save a new %s', 'bookalia' ), term( 'customer' ) ), 'userplus', '#BE185D', () => openDrawer( 'customers' ) ],
		[ sprintf( /* translators: %s: business word, like service or client. */ __( '%s form and portal', 'bookalia' ), term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'See what %s see', 'bookalia' ), term( 'customer', 'plural' ) ), 'globe', '#2563EB', () => go( 'pages' ) ],
	];
	return (
		<section className="card glass">
			<div className="chead">
				<h2 className="h2 hwt">
					<HeadTile id="quick" />
					{ __( 'Quick actions', 'bookalia' ) }
				</h2>
			</div>
			<div className="qgrid">
				{ acts.map( ( a ) => (
					<button key={ a[ 2 ] } type="button" className="qbtn" onClick={ a[ 4 ] }>
						<span className="tile" style={ { background: a[ 3 ] } } aria-hidden="true">
							<Icon d={ a[ 2 ] } size={ 16 } width={ 2.1 } />
						</span>
						<b>{ a[ 0 ] }</b>
						<small>{ a[ 1 ] }</small>
					</button>
				) ) }
			</div>
		</section>
	);
}

// A booking on the timeline. `first` is the first hour shown.
function ScheduleBlock( { b, first, open, place } ) {
	const top = toMin( b.time ) - first * 60;
	const dur = Math.max( 20, b.duration_min || 30 );
	const pend = 'pending' === b.status;
	return (
		<button
			type="button"
			className="blk"
			onClick={ () => open( b.id ) }
			aria-label={ b.customer + ', ' + b.service + ', ' + fm( b.time ) }
			style={ {
				position: 'absolute',
				...blockPlace( place ),
				top: top + 2,
				height: dur - 4,
				background: pend ? 'rgba(245,158,11,.16)' : 'color-mix(in srgb, var(--ac, #F26B1D) 16%, transparent)',
				border: '1px ' + ( pend ? 'dashed rgba(214,140,20,.8)' : 'solid color-mix(in srgb, var(--ac, #F26B1D) 30%, transparent)' ),
				borderRadius: 12,
				padding: '5px 8px',
				textAlign: 'start',
				overflow: 'hidden',
				cursor: 'pointer',
				display: 'flex',
				flexDirection: 'column',
				gap: 1,
				opacity: 'completed' === b.status ? 0.55 : 1,
			} }
		>
			{ dur >= 45 ? (
				<Fragment>
					<b>{ sprintf( /* translators: 1: start, 2: end. */ __( '%1$s to %2$s', 'bookalia' ), fm( b.time ), fm( hhmm( toMin( b.time ) + ( b.duration_min || 0 ) ) ) ) }</b>
					<span style={ { fontWeight: 700 } }>{ b.customer }</span>
					<span>{ b.service }</span>
				</Fragment>
			) : (
				<span>
					<b>{ fm( b.time ) }</b> <span style={ { fontWeight: 700 } }>{ b.customer }</span>
				</span>
			) }
		</button>
	);
}

// Today's schedule on a timeline (a list on phones). Add-ons can show their own with
// bookalia.admin.dashboardSchedule.
function Schedule( { rows, now, open } ) {
	const live = rows.slice().sort( ( a, b ) => toMin( a.time ) - toMin( b.time ) );
	const cols = sideBySide( live );
	const first = Math.min( 9, ...live.map( ( b ) => Math.floor( toMin( b.time ) / 60 ) ) );
	const last = Math.max( 18, ...live.map( ( b ) => Math.ceil( ( toMin( b.time ) + Math.max( 15, b.duration_min ) ) / 60 ) ) );
	const height = ( last - first ) * 60;
	const nowTop = toMin( now ) - first * 60;
	const showNow = nowTop >= 0 && nowTop <= height;
	const hours = [];
	for ( let h = first; h <= last; h++ ) {
		hours.push( h );
	}
	return (
		<Fragment>
			<section className="card glass hide-m" aria-labelledby="dash-sch">
				<div className="chead">
					<h2 id="dash-sch" className="h2 hwt">
					<HeadTile id="schedule" />
						{ __( 'Today’s schedule', 'bookalia' ) }
					</h2>
					<span className="muted" style={ { fontSize: 13 } }>
						{ live.length + ' ' + term( 'booking', 1 === live.length ? 'singular' : 'plural' ) }
					</span>
				</div>
				<div className="tl">
					<div className="tlin" style={ { gridTemplateColumns: '72px minmax(150px, 1fr)', minWidth: 0 } }>
						<div></div>
						<div className="lh"></div>
						<div className="gut" style={ { height } }>
							{ hours.map( ( h, i ) => (
								<span key={ h } className="hr" style={ { top: Math.max( 0, i * 60 - 7 ) } }>
									{ fm( hhmm( h * 60 ) ) }
								</span>
							) ) }
							{ showNow && (
								<span className="nowl" style={ { top: nowTop - 9 } }>
									{ fm( now ) }
								</span>
							) }
						</div>
						<div className="lane" style={ { height } }>
							{ showNow && <div className="now" style={ { top: nowTop } }></div> }
							{ live.map( ( b ) => (
								<ScheduleBlock key={ b.id } b={ b } first={ first } open={ open } place={ cols[ b.id ] } />
							) ) }
						</div>
					</div>
				</div>
			</section>
			<section className="card glass only-m" aria-labelledby="dash-agenda">
				<div className="chead">
					<h2 id="dash-agenda" className="h2 hwt">
					<HeadTile id="schedule" />
						{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Today’s %s', 'bookalia' ), term( 'booking', 'plural' ) ) }
					</h2>
					<span className="muted" style={ { fontSize: 13 } }>
						{ String( live.length ) }
					</span>
				</div>
				{ ! live.length && <Quiet text={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s today.', 'bookalia' ), term( 'booking', 'plural' ) ) } /> }
				{ live.map( ( b ) => (
					<button key={ b.id } type="button" className="lrow" onClick={ () => open( b.id ) }>
						<span className="lt">{ fm( b.time ) }</span>
						<span style={ { flex: 1, minWidth: 0 } }>
							<b style={ { display: 'block' } }>{ b.customer }</b>
							<span className="muted" style={ { fontSize: 13 } }>
								{ b.service }
							</span>
						</span>
						<span className={ 'pill ' + ( PILL[ b.status ] || 'p-mute' ) }>{ b.status_label }</span>
					</button>
				) ) }
			</section>
		</Fragment>
	);
}

function Activity( { items, today, open } ) {
	return (
		<section className="card glass" aria-labelledby="dash-act">
			<div className="chead">
				<h2 id="dash-act" className="h2 hwt">
					<HeadTile id="activity" />
					{ __( 'Recent activity', 'bookalia' ) }
				</h2>
				<span className="pill p-mute">{ __( 'Last 7 days', 'bookalia' ) }</span>
			</div>
			{ ! items.length && <Quiet text={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Nothing happened yet. New %s and payments show here.', 'bookalia' ), term( 'booking', 'plural' ) ) } /> }
			<div className="feed">
				{ items.map( ( a, i ) => {
					const t = activityText( a );
					return (
						<button key={ i } type="button" className="fitem" onClick={ () => open( a.booking ) } style={ { background: 'transparent', border: 0, borderTop: i ? '1px solid var(--line)' : 0, width: '100%', textAlign: 'start', font: 'inherit', color: 'inherit', cursor: 'pointer' } }>
							<span className="ico" style={ { background: t[ 2 ] + '22', color: t[ 2 ] } } aria-hidden="true">
								<Icon d={ activityIcon( a ) } size={ 16 } width={ 2.1 } />
							</span>
							<span className="g">
								<b>{ t[ 1 ] }</b>
								<span>{ a.service }</span>
							</span>
							<small>{ a.date === today ? fm( a.time ) : DAY_NAMES( a.date ) }</small>
						</button>
					);
				} ) }
			</div>
		</section>
	);
}

function TopCustomers( { items, go } ) {
	return (
		<section className="card glass" aria-labelledby="dash-top">
			<div className="chead">
				<h2 id="dash-top" className="h2 hwt">
					<HeadTile id="top" />
					{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Top %s', 'bookalia' ), term( 'customer', 'plural' ) ) }
				</h2>
				<button type="button" className="btn sm gh" onClick={ () => go( 'customers' ) }>
					{ __( 'See all', 'bookalia' ) }
				</button>
			</div>
			{ ! items.length && <Quiet text={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s who pay show here.', 'bookalia' ), term( 'customer', 'plural', true ) ) } /> }
			{ items.map( ( c, i ) => (
				<button key={ c.id } type="button" className="lrow" onClick={ () => go( 'customers?id=' + c.id ) }>
					<span className="rank">{ i + 1 }</span>
					<span className="av" style={ avStyle( c.name ) }>
						{ initials( c.name ) }
					</span>
					<span style={ { flex: 1, minWidth: 0 } }>
						<b style={ { display: 'block' } }>{ c.name }</b>
						<span className="muted" style={ { fontSize: 12 } }>
							{ sprintf( /* translators: %d: visits. */ _n( '%d visit', '%d visits', c.visits, 'bookalia' ), c.visits ) }
						</span>
					</span>
					<b>{ c.spent }</b>
				</button>
			) ) }
		</section>
	);
}

function PaymentsToday( { paid, go } ) {
	const max = Math.max( 1, ...paid.rows.map( ( r ) => r.cents ) );
	return (
		<section className="card glass" aria-labelledby="dash-pay">
			<div className="chead">
				<h2 id="dash-pay" className="h2 hwt">
					<HeadTile id="paid" />
					{ __( 'Payments today', 'bookalia' ) }
				</h2>
				<span className="pill p-done">{ paid.total }</span>
			</div>
			{ ! paid.rows.length && <Quiet text={ __( 'No payments yet today.', 'bookalia' ) } /> }
			<div style={ { display: 'flex', flexDirection: 'column', gap: 12 } }>
				{ paid.rows.map( ( r ) => (
					<div key={ r.method }>
						<div style={ { display: 'flex', justifyContent: 'space-between', fontSize: 13, marginBottom: 6 } }>
							<span>{ r.label }</span>
							<b>{ r.amount }</b>
						</div>
						<div className="prog">
							<div style={ { width: Math.round( ( r.cents / max ) * 100 ) + '%', height: '100%', borderRadius: 8, background: 'var(--ac, #F26B1D)' } }></div>
						</div>
					</div>
				) ) }
			</div>
			<button type="button" className="btn sm" style={ { marginTop: 14 } } onClick={ () => go( 'payments' ) }>
				{ __( 'Open payments', 'bookalia' ) }
			</button>
		</section>
	);
}

function TeamNotes( { notes, flash } ) {
	const [ text, setText ] = useState( notes );
	const [ saved, setSaved ] = useState( notes );
	// Writing the shared notes needs Dashboard edit; everyone else can read them.
	const canWrite = can( 'dashboard', 'edit' );
	const save = () => {
		if ( ! canWrite || text === saved ) {
			return;
		}
		api( 'dashboard/notes', { method: 'PUT', data: { notes: text } } )
			.then( ( json ) => {
				setSaved( json.notes );
				flash( __( 'Notes saved', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) );
	};
	return (
		<section className="card glass" aria-labelledby="dash-notes">
			<div className="chead">
				<h2 id="dash-notes" className="h2 hwt">
					<HeadTile id="notes" />
					{ __( 'Notes', 'bookalia' ) }
				</h2>
				<span className="muted" style={ { fontSize: 12 } }>
					{ __( 'Everyone who opens Bookalia sees this', 'bookalia' ) }
				</span>
			</div>
			<label htmlFor="dash-note" className="vh">
				{ __( 'Notes', 'bookalia' ) }
			</label>
			<textarea id="dash-note" className="tin ta" rows="5" placeholder={ __( 'Write a note', 'bookalia' ) } value={ text } onChange={ ( e ) => setText( e.target.value ) } onBlur={ save } maxLength={ 5000 } readOnly={ ! canWrite }></textarea>
			{ text !== saved && (
				<div style={ { marginTop: 10 } }>
					<button type="button" className="btn sm dk" onClick={ save }>
						{ __( 'Save note', 'bookalia' ) }
					</button>
				</div>
			) }
		</section>
	);
}

// The widget library: every widget with a switch. A widget whose feature is off or not set up
// yet has its switch off and disabled, with the reason and a button to turn the feature on or
// set it up. Add-ons can add a small badge and their own button to a row with
// bookalia.admin.dashboardWidgetState: gets { badge: null, action: null }, the row and { close, go }.
function Library( { all, layout, toggle, reset, close, go } ) {
	const rows = libraryRows( all, layout );
	const firstNotReady = rows.findIndex( ( r ) => r.disabled );
	return (
		<Fragment>
			<button type="button" className="scrim" onClick={ close } aria-label={ __( 'Close widget library', 'bookalia' ) }></button>
			<section className="sheet modal sm" role="dialog" aria-modal="true" aria-labelledby="libh">
				<div className="dhead">
					<div style={ { minWidth: 0 } }>
						<h2 id="libh" className="h2" style={ { fontSize: 22 } }>
							{ __( 'Widget library', 'bookalia' ) }
						</h2>
						<div className="muted" style={ { fontSize: 13 } }>
							{ __( 'Turn widgets on or off. New ones go to the end of your dashboard.', 'bookalia' ) }
						</div>
					</div>
					<button type="button" className="hb" onClick={ close } aria-label={ __( 'Close', 'bookalia' ) }>
						<Icon d="close" size={ 18 } width={ 2.2 } />
					</button>
				</div>
				<div className="ilist">
					{ rows.map( ( r, i ) => {
						const w = r.w;
						const lk = r.needs;
						const more = applyFilters( 'bookalia.admin.dashboardWidgetState', { badge: null, action: null }, r, { close, go } ) || {};
						return (
							<Fragment key={ w.id }>
								{ i === firstNotReady && <div className="ilhead">{ __( 'Not ready yet', 'bookalia' ) }</div> }
								<div className={ 'irow' + ( lk ? ' wlk' : '' ) } data-widget={ w.id }>
									<WTile w={ w } />
									<div className="g">
										<div className="il" style={ { fontWeight: 600 } }>
											{ w.title }
											{ more.badge }
										</div>
										<div className="ihelp">{ w.desc }</div>
										{ lk && (
											<div className="wreason">
												<Icon d="alert" size={ 12 } width={ 2.2 } />
												<span>{ r.reason }</span>
											</div>
										) }
									</div>
									{ more.action }
									{ lk && ! more.action && lk.go && (
										<button
											type="button"
											className="btn sm wact"
											onClick={ () => {
												close();
												go( lk.go );
											} }
										>
											{ lk.label }
										</button>
									) }
									{ ! lk && <span className="pill p-mute">{ ( SIZES().find( ( z ) => z[ 0 ] === w.size ) || [ '', w.size ] )[ 1 ] }</span> }
									<Switch
										on={ r.on }
										disabled={ r.disabled }
										onClick={ () => ! r.disabled && toggle( w ) }
										label={ lk ? sprintf( /* translators: 1: widget, 2: why it cannot be turned on. */ __( '%1$s cannot be shown: %2$s', 'bookalia' ), w.title, r.reason ) : sprintf( r.on ? /* translators: %s: widget. */ __( 'Hide %s', 'bookalia' ) : /* translators: %s: widget. */ __( 'Show %s', 'bookalia' ), w.title ) }
									/>
								</div>
							</Fragment>
						);
					} ) }
				</div>
				<div className="dfoot">
					<button type="button" className="btn" onClick={ reset }>
						{ __( 'Reset to default', 'bookalia' ) }
					</button>
					<button type="button" className="btn dk" onClick={ close }>
						{ __( 'Done', 'bookalia' ) }
					</button>
				</div>
			</section>
		</Fragment>
	);
}

export default function Dashboard( { go, openDrawer, flash, stamp } ) {
	const load = useLoad( 'dashboard', { stamp } );
	const [ open, setOpen ] = useState( null );
	// Fresh messages and glance rows from Lia's two minute check.
	const [ live, setLive ] = useState( null );
	const [ edit, setEdit ] = useState( false );
	const [ lib, setLib ] = useState( false );
	const [ layout, setLayoutState ] = useState( null );
	// Which Today in numbers tiles show: false until the person changes them here.
	const [ tilesLocal, setTilesLocal ] = useState( false );
	const [ drag, setDrag ] = useState( null );
	const [ over, setOver ] = useState( null );
	const dragFrom = useRef( null );
	const gridRef = useRef( null );

	// Masonry outside Customize: each widget takes as many small grid rows as it is tall, and
	// the grid fills gaps, so a short widget never leaves an empty area under it.
	useEffect( () => {
		const grid = gridRef.current;
		if ( ! grid || edit || 'undefined' === typeof window.ResizeObserver ) {
			return undefined;
		}
		const fit = ( el ) => {
			const h = el.getBoundingClientRect().height;
			el.style.setProperty( '--rows', String( Math.max( 1, Math.ceil( ( h + MAS_GAP ) / MAS_ROW ) ) ) );
		};
		const ro = new window.ResizeObserver( ( list ) => list.forEach( ( e ) => fit( e.target ) ) );
		grid.querySelectorAll( ':scope > .wdg' ).forEach( ( el ) => {
			fit( el );
			ro.observe( el );
		} );
		return () => ro.disconnect();
	}, [ edit, load.data, layout ] );
	const { setup } = useBookingSetup();

	// The page's Customize button.
	useEffect( () => {
		const onAction = ( e ) => {
			if ( e.detail && 'dashboard' === e.detail.screen && 'customize' === e.detail.action ) {
				e.preventDefault();
				setEdit( ( v ) => ! v );
			}
		};
		window.addEventListener( 'bookalia:page-action', onAction );
		return () => window.removeEventListener( 'bookalia:page-action', onAction );
	}, [] );

	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : <Loading />;
	}
	const d = load.data;
	const dflt = d.default_layout || {};
	const tiles = false === tilesLocal ? d.kpi_tiles : tilesLocal;
	const toggleTile = ( id ) => {
		const cur = Array.isArray( tiles ) ? tiles : KPI_IDS;
		const next = KPI_IDS.filter( ( k ) => ( k === id ? cur.indexOf( k ) < 0 : cur.indexOf( k ) >= 0 ) );
		setTilesLocal( next );
		api( 'dashboard/layout', { method: 'PUT', data: { kpis: next } } ).catch( ( e ) => flash( e.message ) );
	};
	const meta = {
		hello: [ __( 'Hello from Lia', 'bookalia' ), __( 'What needs you now, most urgent first', 'bookalia' ), '#F26B1D', 'Hi', 'sun' ],
		glance: [ __( 'At a glance', 'bookalia' ), __( 'Today, money, people and work in small boxes', 'bookalia' ), '#2563EB', 'Gl', 'dash' ],
		kpis: [ __( 'Today in numbers', 'bookalia' ), sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( '%1$s, value, to confirm and new %2$s', 'bookalia' ), term( 'booking', 'plural', true ), term( 'customer', 'plural' ) ), '#5B4BF5', 'Kp', 'dash' ],
		schedule: [ __( 'Today’s schedule', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Today’s %s on one timeline', 'bookalia' ), term( 'booking', 'plural' ) ), '#2563EB', 'Sc', 'clock' ],
		next: [ __( 'Up next', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'The next %s', 'bookalia' ), term( 'customer' ) ), '#35344F', 'Up', 'user' ],
		value: [ __( 'Booked value', 'bookalia' ), __( 'The last 14 days, day by day', 'bookalia' ), '#16A34A', 'Rv', 'trend' ],
		mix: [ sprintf( /* translators: %s: business word, like service or client. */ __( '%s mix', 'bookalia' ), term( 'service', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Which %s people book this month', 'bookalia' ), term( 'service', 'plural' ) ), '#DB2777', 'Mx', 'pie' ],
		attention: [ __( 'Needs your attention', 'bookalia' ), __( 'Things waiting for you', 'bookalia' ), '#E0652A', '!', 'alert' ],
		quick: [ __( 'Quick actions', 'bookalia' ), __( 'Shortcuts for daily jobs', 'bookalia' ), '#8B5CF6', 'Qa', 'zap' ],
		activity: [ __( 'Recent activity', 'bookalia' ), __( 'What happened lately, newest first', 'bookalia' ), '#0E7C86', 'Ac', 'activity' ],
		top: [ sprintf( /* translators: %s: business word, like service or client. */ __( 'Top %s', 'bookalia' ), term( 'customer', 'plural' ) ), __( 'Who spends the most', 'bookalia' ), '#BE185D', 'Tc', 'crown' ],
		paid: [ __( 'Payments today', 'bookalia' ), __( 'Money in today, by how people paid', 'bookalia' ), '#16A34A', '$', 'coins' ],
		notes: [ __( 'Notes', 'bookalia' ), __( 'A sticky note on your dashboard', 'bookalia' ), '#CA8A04', 'Nt', 'note' ],
		week: [ __( 'Next 7 days', 'bookalia' ), sprintf( /* translators: %s: business word, like appointments. */ __( '%s each day this coming week', 'bookalia' ), term( 'booking', 'plural', true ) ), '#2563EB', 'Wk', 'cal' ],
		checkins: [ __( 'Check-ins today', 'bookalia' ), __( 'Who came in and who is still to come', 'bookalia' ), '#0E7C86', 'Ci', 'qr' ],
		cancellations: [ __( 'Cancelled and no-shows', 'bookalia' ), __( 'This month against last month', 'bookalia' ), '#DC2626', 'Cx', 'xcircle' ],
		newcustomers: [ sprintf( /* translators: %s: business word, like clients. */ __( 'New %s', 'bookalia' ), term( 'customer', 'plural' ) ), __( 'This month against last month', 'bookalia' ), '#7C3AED', 'Nc', 'userplus' ],
		emails: [ __( 'Emails', 'bookalia' ), __( 'Sent and failed in the last 7 days', 'bookalia' ), '#0284C7', 'Em', 'mail' ],
		gcal: [ __( 'Google Calendar', 'bookalia' ), __( 'Sync at a glance', 'bookalia' ), '#4285F4', 'Gc', 'cal' ],
		assistant: [ __( 'AI assistant', 'bookalia' ), __( 'Ask about your day in plain words', 'bookalia' ), '#D97757', 'AI', 'spark' ],
	};
	const sched = { rows: d.today, now: d.now || '00:00', open: setOpen, HeadTile, Block: ScheduleBlock, Quiet };
	const entries = applyFilters(
		'bookalia.admin.dashboardWidgets',
		[
			[ 'hello', 'f', <Hello key="h" d={ d } go={ go } openDrawer={ openDrawer } onFresh={ setLive } /> ],
			[ 'glance', 'f', <Glance key="g" d={ ( live && live.glance ) || d.glance } go={ go } /> ],
			[ 'kpis', 'f', <Kpis key="k" k={ d.kpis } go={ go } shown={ tiles } edit={ edit } onToggle={ toggleTile } /> ],
			[ 'schedule', 'l', applyFilters( 'bookalia.admin.dashboardSchedule', createElement( Schedule, Object.assign( { key: 'sc' }, sched ) ), sched ) ],
			[
				'next',
				's',
				<Next
					key="n"
					b={ d.next }
					open={ setOpen }
					onDone={ () =>
						api( 'bookings/' + d.next.id, { method: 'PATCH', data: { status: 'confirmed' } } )
							.then( () => {
								load.reload();
								flash( sprintf( /* translators: %s: customer. */ __( '%s is confirmed', 'bookalia' ), d.next.customer ) );
							} )
							.catch( ( e ) => flash( e.message ) )
					}
				/>,
			],
			[ 'value', 'l', <Value key="v" value={ d.value } /> ],
			[ 'mix', 's', <Mix key="m" mix={ d.mix } /> ],
			[ 'attention', 's', <Attention key="a" d={ d } go={ go } openDrawer={ openDrawer } /> ],
			[ 'quick', 's', <Quick key="q" go={ go } openDrawer={ openDrawer } /> ],
			[ 'activity', 's', <Activity key="ac" items={ d.activity || [] } today={ d.value.days[ d.value.days.length - 1 ].date } open={ setOpen } /> ],
			[ 'top', 's', <TopCustomers key="tc" items={ d.top || [] } go={ go } /> ],
			[ 'paid', 's', <PaymentsToday key="pt" paid={ d.paid } go={ go } /> ],
			[ 'notes', 's', <TeamNotes key="nt" notes={ d.notes || '' } flash={ flash } /> ],
			[ 'assistant', 'm', <AssistantWidget key="ai" flash={ flash } go={ go } /> ],
		].concat(
			// Widgets that load their own numbers.
			[
				[ 'week', 's' ],
				[ 'checkins', 's' ],
				[ 'cancellations', 's' ],
				[ 'newcustomers', 's' ],
				[ 'emails', 's' ],
				[ 'gcal', 's' ],
			].map( ( x ) => [ x[ 0 ], x[ 1 ], <StatWidget key={ x[ 0 ] } id={ x[ 0 ] } title={ meta[ x[ 0 ] ][ 0 ] } w={ { id: x[ 0 ], color: meta[ x[ 0 ] ][ 2 ], ini: meta[ x[ 0 ] ][ 3 ], icon: meta[ x[ 0 ] ][ 4 ], module: 'gcal' === x[ 0 ] ? 'google_calendar' : '' } } go={ go } /> ] )
		),
		d,
		{ go, flash, openDrawer, Stat: StatWidget, Card: WidgetCard, Tile: WTile }
	).filter( ( e ) => {
		// Everyone sees only what their role allows.
		const id = Array.isArray( e ) ? e[ 0 ] : e && e.id;
		if ( ! id ) {
			return false;
		}
		return ! ( [ 'paid', 'value' ].indexOf( id ) >= 0 && ! can( 'payments', 'view' ) );
	} );
	const all = withNeeds(
		entries.map( ( e ) => {
			const o = Array.isArray( e ) ? { id: e[ 0 ], size: e[ 1 ], el: e[ 2 ], title: e[ 3 ], desc: e[ 4 ], color: e[ 5 ], ini: e[ 6 ], icon: e[ 7 ] } : e;
			const m = meta[ o.id ] || [];
			const title = o.title || m[ 0 ] || o.id;
			return Object.assign( {}, o, { size: o.size || 's', title, desc: o.desc || m[ 1 ] || '', color: o.color || m[ 2 ] || '#5F6079', ini: o.ini || m[ 3 ] || initials( title ), icon: o.icon || m[ 4 ] || '' } );
		} ),
		d.widgets || {}
	);
	all.forEach( ( w ) => ( TILES[ w.id ] = w ) );
	const byId = {};
	all.forEach( ( w ) => ( byId[ w.id ] = w ) );
	// The default: the starting widgets, then any widget an add-on adds.
	// The default: the owner's layout for everyone when they saved one, else the starting
	// widgets and any widget an add-on adds.
	const fallback = Array.isArray( dflt.items ) && dflt.items.length
		? dflt.items.filter( ( w ) => byId[ w.id ] )
		: DEFAULT_LAYOUT.concat( all.map( ( w ) => w.id ).filter( ( id ) => ! meta[ id ] ) )
				.filter( ( id ) => byId[ id ] && ! byId[ id ].needs )
				.map( ( id ) => ( { id, size: byId[ id ].size } ) );
	// The saved layout keeps a widget that is not ready, so it comes back when its feature is ready again.
	const saved = layout || d.layout || fallback;
	const current = shownLayout( saved, byId );
	const keep = ( next ) => next.concat( saved.filter( ( x ) => byId[ x.id ] && byId[ x.id ].needs && ! next.some( ( y ) => y.id === x.id ) ) );

	const save = ( next ) => {
		setLayoutState( keep( next ) );
		setDrag( null );
		setOver( null );
		api( 'dashboard/layout', { method: 'PUT', data: { layout: keep( next ) } } ).catch( ( e ) => flash( e.message ) );
	};
	const move = ( from, to ) => {
		if ( null === from || to < 0 || to >= current.length || from === to ) {
			setDrag( null );
			setOver( null );
			return;
		}
		const next = current.slice();
		const it = next.splice( from, 1 )[ 0 ];
		next.splice( to, 0, it );
		save( next );
	};
	const reset = () => {
		setLayoutState( fallback );
		setTilesLocal( undefined === dflt.kpis ? null : dflt.kpis );
		d.layout = null;
		api( 'dashboard/layout', { method: 'DELETE' } ).catch( ( e ) => flash( e.message ) );
		flash( __( 'Dashboard is back to the default', 'bookalia' ) );
	};
	const toggle = ( w ) => {
		if ( w.needs ) {
			return;
		}
		if ( current.some( ( x ) => x.id === w.id ) ) {
			save( current.filter( ( x ) => x.id !== w.id ) );
			return;
		}
		save( current.concat( [ { id: w.id, size: w.size } ] ) );
		flash( sprintf( /* translators: %s: widget. */ __( '%s added to the end of your dashboard', 'bookalia' ), w.title ) );
	};
	const hidden = all.filter( ( w ) => ! w.needs ).length - current.length;
	const spans = pack( current, SPAN );
	const spansT = pack( current, SPAN_T );

	return (
		<Fragment>
			{ edit && (
				<div className="dashbar glass">
					<span className="tile" style={ { background: 'linear-gradient(140deg, color-mix(in srgb, var(--ac, #F26B1D) 70%, transparent), var(--ac, #F26B1D))' } }>
						<Icon d="sliders" size={ 16 } width={ 2.2 } />
					</span>
					<div style={ { flex: '1 1 260px', minWidth: 0 } }>
						<b style={ { display: 'block' } }>{ __( 'Customize your dashboard', 'bookalia' ) }</b>
						<span className="muted" style={ { fontSize: 13 } }>
							{ __( 'Drag a widget to move it, or use the arrows. Pick a size. Hide what you do not need.', 'bookalia' ) }
						</span>
					</div>
					<button type="button" className="btn" onClick={ () => setLib( true ) }>
						{ __( 'Add widgets', 'bookalia' ) }
						<span className="pill p-in">{ String( hidden ) }</span>
					</button>
					<button type="button" className="btn" onClick={ reset }>
						{ __( 'Reset to default', 'bookalia' ) }
					</button>
					{ d.can_set_default && (
						<button
							type="button"
							className="btn"
							onClick={ () =>
								api( 'dashboard/default', { method: 'PUT', data: { layout: saved, kpis: Array.isArray( tiles ) ? tiles : null } } )
									.then( ( row ) => {
										d.default_layout = row;
										flash( __( 'Saved as the default for everyone who has not made their own dashboard', 'bookalia' ) );
									} )
									.catch( ( e ) => flash( e.message ) )
							}
						>
							{ __( 'Save as default for everyone', 'bookalia' ) }
						</button>
					) }
					<button type="button" className="btn dk" onClick={ () => setEdit( false ) }>
						{ __( 'Done', 'bookalia' ) }
					</button>
				</div>
			) }
			<div className={ 'wgrid' + ( edit ? '' : ' mas' ) } ref={ gridRef }>
				{ current.map( ( w, i ) => {
					const def = byId[ w.id ];
					return (
						<div
							key={ w.id }
							className={ 'wdg w-' + w.size + ( w.min && ! edit ? ' min' : '' ) + ( edit ? ' edit' : '' ) + ( edit && over === i && drag !== i ? ' over' : '' ) + ( drag === i ? ' dragging' : '' ) }
							data-w={ w.id }
							style={ Object.assign( { '--gl': def.color || '#5F6079' }, edit ? { '--span': spans[ i ], '--span-t': spansT[ i ] } : { '--span': SPAN[ w.size ] || 12, '--span-t': SPAN_T[ w.size ] || 12 } ) }
							draggable={ edit }
							onDragStart={ ( e ) => {
								if ( ! edit ) {
									return;
								}
								dragFrom.current = i;
								try {
									e.dataTransfer.effectAllowed = 'move';
									e.dataTransfer.setData( 'text/plain', 'widget-' + i );
								} catch ( er ) {}
								setDrag( i );
							} }
							onDragOver={ ( e ) => {
								if ( edit ) {
									e.preventDefault();
									if ( over !== i ) {
										setOver( i );
									}
								}
							} }
							onDrop={ ( e ) => {
								if ( edit ) {
									e.preventDefault();
									move( dragFrom.current, i );
									dragFrom.current = null;
								}
							} }
							onDragEnd={ () => {
								dragFrom.current = null;
								setDrag( null );
								setOver( null );
							} }
						>
							{ edit && (
								<div className="wbar">
									<span className="grip" aria-hidden="true">
										<Icon d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01" size={ 14 } width={ 3.2 } />
									</span>
									<span className="g">
										<WTile w={ def } small />
										<span>{ def.title }</span>
									</span>
									<div className="seg" role="group" aria-label={ __( 'Widget size', 'bookalia' ) }>
										{ SIZES().map( ( z ) => (
											<button
												key={ z[ 0 ] }
												type="button"
												className={ 'sb' + ( w.size === z[ 0 ] ? ' on' : '' ) }
												aria-pressed={ w.size === z[ 0 ] }
												aria-label={ sprintf( /* translators: 1: widget, 2: size. */ __( 'Make %1$s %2$s', 'bookalia' ), def.title, z[ 2 ] ) }
												onClick={ () => save( current.map( ( x, j ) => ( i === j ? Object.assign( {}, x, { size: z[ 0 ] } ) : x ) ) ) }
											>
												{ z[ 1 ] }
											</button>
										) ) }
									</div>
									<button type="button" className="arw" onClick={ () => move( i, i - 1 ) } disabled={ 0 === i } aria-label={ sprintf( /* translators: %s: widget. */ __( 'Move %s up', 'bookalia' ), def.title ) }>
										<Icon d="M6 15l6-6 6 6" size={ 15 } width={ 2.4 } />
									</button>
									<button type="button" className="arw" onClick={ () => move( i, i + 1 ) } disabled={ i === current.length - 1 } aria-label={ sprintf( /* translators: %s: widget. */ __( 'Move %s down', 'bookalia' ), def.title ) }>
										<Icon d="down" size={ 15 } width={ 2.4 } />
									</button>
									<button
										type="button"
										className="arw"
										onClick={ () => {
											save( current.filter( ( x, j ) => j !== i ) );
											flash( sprintf( /* translators: %s: widget. */ __( '%s is hidden. Add it back from the widget library.', 'bookalia' ), def.title ) );
										} }
										aria-label={ sprintf( /* translators: %s: widget. */ __( 'Hide %s', 'bookalia' ), def.title ) }
									>
										<Icon d="close" size={ 15 } width={ 2.2 } />
									</button>
								</div>
							) }
							{ ! edit && (
								<button
									type="button"
									className="wmin"
									onClick={ () => save( current.map( ( x, j ) => ( i === j ? Object.assign( {}, x, { min: ! x.min } ) : x ) ) ) }
									aria-expanded={ ! w.min }
									aria-label={ sprintf( w.min ? /* translators: %s: widget. */ __( 'Open %s', 'bookalia' ) : /* translators: %s: widget. */ __( 'Minimise %s', 'bookalia' ), def.title ) }
									title={ w.min ? __( 'Open', 'bookalia' ) : __( 'Minimise', 'bookalia' ) }
								>
									<Icon d={ w.min ? 'M6 9l6 6 6-6' : 'M6 15l6-6 6 6' } size={ 15 } width={ 2.4 } />
								</button>
							) }
							{ w.min && ! edit ? (
								<button type="button" className="wmbar" onClick={ () => save( current.map( ( x, j ) => ( i === j ? Object.assign( {}, x, { min: false } ) : x ) ) ) }>
									<WTile w={ def } small />
									<span>{ def.title }</span>
								</button>
							) : (
								<div className="wbody">{ def.el }</div>
							) }
						</div>
					);
				} ) }
				{ edit && (
					<button type="button" className="wadd" onClick={ () => setLib( true ) }>
						<span style={ { fontSize: 28, lineHeight: 1 } }>+</span>
						{ __( 'Add a widget', 'bookalia' ) }
					</button>
				) }
			</div>
			{ ! current.length && (
				<EmptyState
					pose="sit"
					title={ __( 'Your dashboard is empty', 'bookalia' ) }
					text={ __( 'Add widgets from the library to build your own view. Lia will wait here.', 'bookalia' ) }
					action={
						<button type="button" className="btn dk sm" onClick={ () => setLib( true ) }>
							{ __( 'Open the widget library', 'bookalia' ) }
						</button>
					}
				/>
			) }
			{ lib && <Library all={ all } layout={ current } toggle={ toggle } reset={ reset } go={ go } close={ () => setLib( false ) } /> }
			{ open && <BookingDetail id={ open } setup={ setup } onClose={ () => setOpen( null ) } onChanged={ () => load.reload() } flash={ flash } /> }
		</Fragment>
	);
}
