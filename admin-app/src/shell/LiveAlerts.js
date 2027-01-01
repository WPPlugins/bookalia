/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Live pop-up alerts: glass cards in the admin accent colour at the top right (top left in RTL, full width on
 * phones). The newest is in front for 10 seconds with a timer bar that stops while the mouse
 * is on it or it has focus. Older ones wait behind it, a little smaller and lower, with a
 * "+N more" chip; the next one comes forward with a fresh 10 seconds. A soft chime plays once
 * per arrival. Opening a card shows everything about it in a drawer.
 *
 * An add-on adds to the details of its own alerts with the bookalia.admin.alertDetail
 * filter: ( null, { detail, close, go } ) => element.
 */
import {
	createElement,
	Fragment,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { Icon } from '../icons';
import { term } from '../term';
import Drawer, { Section } from './Drawer';
import { useAlerts, useLiveAlerts } from './alerts';
import { prepareChime, playChime } from './chime';

export const SHOW_FOR = 10000;
const BEHIND = 3;

function AlertCard( { alert, depth, more, onOpen, onClose } ) {
	const front = 0 === depth;
	const [ hover, setHover ] = useState( false );
	const [ focus, setFocus ] = useState( false );
	const paused = hover || focus;
	const left = useRef( SHOW_FOR );
	const done = useRef( onClose );
	const card = useRef( null );
	done.current = onClose;

	// A card that comes forward under a pointer that does not move (after a drawer closes, say)
	// can miss its "mouse left" event and stay paused. While hovered, check where the pointer is.
	useEffect( () => {
		if ( ! hover ) {
			return undefined;
		}
		const check = ( e ) => {
			if ( card.current && ! card.current.contains( e.target ) ) {
				setHover( false );
			}
		};
		document.addEventListener( 'mousemove', check );
		return () => document.removeEventListener( 'mousemove', check );
	}, [ hover ] );

	// Count down only while in front and not paused. A card that comes forward starts fresh.
	useEffect( () => {
		if ( ! front || paused ) {
			return undefined;
		}
		const started = Date.now();
		const t = window.setTimeout(
			() => done.current(),
			Math.max( 0, left.current )
		);
		return () => {
			window.clearTimeout( t );
			left.current -= Date.now() - started;
		};
	}, [ front, paused ] );

	if ( ! front ) {
		return (
			<div
				className="lac back"
				style={ { '--d': depth } }
				aria-hidden="true"
			></div>
		);
	}
	return (
		<div
			ref={ card }
			className={ 'lac front' + ( paused ? ' paused' : '' ) }
			style={ { '--d': 0 } }
			data-alert={ alert.id }
			data-type={ alert.type }
			onMouseEnter={ () => setHover( true ) }
			onMouseLeave={ () => setHover( false ) }
			// Keyboard focus pauses the timer. Focus the drawer gives back after a mouse click on
			// Open is not focus-visible, so it does not keep the card up forever.
			onFocus={ ( e ) => {
				let visible = true;
				try {
					visible = e.target.matches( ':focus-visible' );
				} catch ( err ) {}
				setFocus( visible );
			} }
			onBlur={ ( e ) =>
				! e.currentTarget.contains( e.relatedTarget ) &&
				setFocus( false )
			}
		>
			<button
				type="button"
				className="lab"
				onClick={ onOpen }
				aria-label={ sprintf(
					/* translators: %s: alert title, like New booking. */ __(
						'%s. Show details',
						'bookalia'
					),
					alert.title
				) }
			>
				<span className="lai" aria-hidden="true">
					<Icon
						d={ alert.icon || 'bell' }
						size={ 18 }
						width={ 2.2 }
					/>
				</span>
				<span className="lag">
					<b>{ alert.title }</b>
					{ ( alert.lines || [] ).map( ( l, i ) => (
						<small key={ i }>{ l }</small>
					) ) }
					{ alert.staff && (
						<small className="las">
							<Icon d="users" size={ 12 } width={ 2.2 } />
							{ alert.staff }
						</small>
					) }
					{ more > 0 && (
						<span className="lam">
							{ sprintf(
								/* translators: %d: how many more alerts wait behind this one. */ _n(
									'+%d more',
									'+%d more',
									more,
									'bookalia'
								),
								more
							) }
						</span>
					) }
				</span>
			</button>
			<button
				type="button"
				className="lax"
				onClick={ onClose }
				aria-label={ __( 'Close alert', 'bookalia' ) }
			>
				<Icon d="close" size={ 14 } width={ 2.4 } />
			</button>
			<span className="lat" aria-hidden="true">
				<i style={ { animationDuration: SHOW_FOR + 'ms' } }></i>
			</span>
		</div>
	);
}

// Everything about one alert, from GET alerts/{id}.
export function AlertDetail( { id, onClose, go } ) {
	const [ detail, setDetail ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		let live = true;
		api( 'alerts/' + id )
			.then( ( d ) => live && setDetail( d ) )
			.catch( ( e ) => live && setError( e.message ) );
		return () => {
			live = false;
		};
	}, [ id ] );

	const openBooking = () => {
		onClose();
		const hash = window.location.hash.replace( /[?&]booking=\d+/, '' );
		window.location.hash =
			hash +
			( hash.indexOf( '?' ) >= 0 ? '&' : '?' ) +
			'booking=' +
			detail.booking;
	};
	const openCustomer = () => {
		onClose();
		go(
			'customers?id=' +
				detail.customer +
				( detail.name ? '&q=' + encodeURIComponent( detail.name ) : '' )
		);
	};
	const a = detail && detail.alert;
	return (
		<Drawer
			title={ a ? a.title : __( 'Alert', 'bookalia' ) }
			help={ a ? ( a.lines || [] ).join( ' · ' ) : '' }
			onClose={ onClose }
			footer={
				<Fragment>
					<button
						type="button"
						className="btn gh"
						onClick={ onClose }
					>
						{ __( 'Close', 'bookalia' ) }
					</button>
					{ detail && detail.customer > 0 && (
						<button
							type="button"
							className="btn"
							onClick={ openCustomer }
						>
							{ sprintf(
								/* translators: %s: business word, like customer or client. */ __(
									'Open %s',
									'bookalia'
								),
								term( 'customer' )
							) }
						</button>
					) }
					{ detail && detail.booking > 0 && (
						<button
							type="button"
							className="btn dk"
							onClick={ openBooking }
						>
							{ sprintf(
								/* translators: %s: business word, like booking or appointment. */ __(
									'Open %s',
									'bookalia'
								),
								term( 'booking' )
							) }
						</button>
					) }
				</Fragment>
			}
		>
			{ ! detail && ! error && (
				<p className="muted">{ __( 'Loading…', 'bookalia' ) }</p>
			) }
			{ error && (
				<p className="muted" role="alert">
					{ error }
				</p>
			) }
			{ detail && detail.gone && (
				<p className="muted">
					{ sprintf(
						/* translators: %s: business word, like booking or appointment. */ __(
							'This %s was deleted.',
							'bookalia'
						),
						term( 'booking' )
					) }
				</p>
			) }
			{ detail &&
				applyFilters( 'bookalia.admin.alertDetail', null, {
					detail,
					close: onClose,
					go,
				} ) }
			{ detail &&
				detail.sections.map( ( s, i ) => (
					<Section key={ s.key || i } n={ i + 1 } title={ s.title }>
						<dl className="dl" data-section={ s.key }>
							{ s.rows.map( ( r, j ) => (
								<Fragment key={ j }>
									<dt>{ r.label }</dt>
									<dd style={ { overflowWrap: 'anywhere' } }>
										{ r.value }
									</dd>
								</Fragment>
							) ) }
						</dl>
					</Section>
				) ) }
		</Drawer>
	);
}

export default function LiveAlerts( { go } ) {
	const { pop } = useAlerts();
	const [ queue, setQueue ] = useState( [] );
	const [ open, setOpen ] = useState( 0 );

	useEffect( () => prepareChime(), [] );

	useLiveAlerts( ( items, prefs ) => {
		setQueue( ( q ) => {
			const have = new Set( q.map( ( a ) => a.id ) );
			// The newest goes in front.
			const fresh = items.filter( ( a ) => ! have.has( a.id ) ).reverse();
			return fresh.concat( q ).slice( 0, 30 );
		} );
		if ( prefs.sound && ! prefs.muted ) {
			playChime();
		}
	} );

	// The bell opens alerts that are not about one booking (from an add-on) here.
	useEffect( () => {
		const onOpen = ( e ) =>
			e.detail && e.detail.id && setOpen( Number( e.detail.id ) );
		window.addEventListener( 'bookalia:alert-open', onOpen );
		return () =>
			window.removeEventListener( 'bookalia:alert-open', onOpen );
	}, [] );

	const drop = useCallback(
		( id ) => setQueue( ( q ) => q.filter( ( a ) => a.id !== id ) ),
		[]
	);

	const shown = pop && false === pop.on ? [] : queue.slice( 0, BEHIND + 1 );
	return (
		<Fragment>
			<div
				className="lalerts"
				role="region"
				aria-label={ __( 'Live alerts', 'bookalia' ) }
				aria-live="polite"
			>
				{ shown.length > 0 && (
					<div
						className="lstack"
						style={ { '--n': shown.length - 1 } }
					>
						{ shown
							.map( ( a, i ) => (
								<AlertCard
									key={ a.id }
									alert={ a }
									depth={ i }
									more={ queue.length - 1 }
									onClose={ () => drop( a.id ) }
									onOpen={ () => {
										drop( a.id );
										setOpen( a.id );
									} }
								/>
							) )
							.reverse() }
					</div>
				) }
			</div>
			{ open > 0 && (
				<AlertDetail
					id={ open }
					onClose={ () => setOpen( 0 ) }
					go={ go }
				/>
			) }
		</Fragment>
	);
}
