/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The left menu: groups, sub menus, mini mode with flyouts, badges and the New booking card.
 * The menu list scrolls on its own, so the top and the New booking card always show. In mini
 * mode the flyouts and labels sit beside the rail (outside the scroll area), so nothing is cut.
 */
import {
	createElement,
	Fragment,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { Icon } from '../icons';
import { NAV_GROUPS, SCREENS, screenIcon } from '../screens';
import { can, hasScreen } from '../screens/registry';
import { term } from '../term';
import { useAlerts } from './alerts';
import { ShareDrawer } from '../screens/bookings/ShareLink';

// Each row: [ screen or group key, label, icon, sub items as [ screen, label, icon ] ].
const MENU = [
	{
		label: __( 'Main', 'bookalia' ),
		items: [
			[ 'dashboard', __( 'Dashboard', 'bookalia' ), 'dash' ],
			[ 'calendar', __( 'Calendar', 'bookalia' ), 'cal' ],
			[
				'bookings',
				term( 'booking', 'plural', true ),
				'check',
				[
					[
						'appointments',
						sprintf(
							/* translators: %s: business word, like service or client. */ __(
								'All %s',
								'bookalia'
							),
							term( 'booking', 'plural' )
						),
						'list',
					],
					[ 'checkin', __( 'Check in', 'bookalia' ), 'qr' ],
				],
			],
			[ 'customers', term( 'customer', 'plural', true ), 'users' ],
		],
	},
	{
		label: __( 'Business', 'bookalia' ),
		items: [
			[
				'services',
				term( 'service', 'plural', true ),
				'tag',
				[
					[
						'services',
						sprintf(
							/* translators: %s: business word, like service or client. */ __(
								'All %s',
								'bookalia'
							),
							term( 'service', 'plural' )
						),
						'list',
					],
					[ 'categories', __( 'Categories', 'bookalia' ), 'folder' ],
					[
						'extras',
						sprintf(
							/* translators: %s: business word, like service or client. */ __(
								'%s extras',
								'bookalia'
							),
							term( 'service', 'singular', true )
						),
						'zap',
					],
				],
			],
			[ 'staff', __( 'My hours', 'bookalia' ), 'idcard' ],
			[ 'payments', __( 'Payments', 'bookalia' ), 'card' ],
		],
	},
	{
		label: __( 'Tools', 'bookalia' ),
		items: [
			[ 'assistant', __( 'AI assistant', 'bookalia' ), 'spark' ],
			[
				'customize',
				__( 'Customize', 'bookalia' ),
				'palette',
				[
					[
						'bookingform',
						sprintf(
							/* translators: %s: business word, like service or client. */ __(
								'%s form and portal',
								'bookalia'
							),
							term( 'booking', 'singular', true )
						),
						'phone',
					],
					[ 'texts', __( 'Texts', 'bookalia' ), 'type' ],
					[ 'pages', __( 'Website pages', 'bookalia' ), 'doc' ],
					[ 'forms', __( 'Form fields', 'bookalia' ), 'clipboard' ],
					[
						'notifications',
						__( 'Notifications', 'bookalia' ),
						'bell',
					],
				],
			],
			[
				'apps',
				__( 'Features', 'bookalia' ),
				'grid',
				[
					[ 'modules', __( 'All features', 'bookalia' ), 'grid' ],
					[ 'upgrade', __( 'Upgrade', 'bookalia' ), 'trend' ],
				],
			],
			[ 'settings', __( 'Settings', 'bookalia' ), 'gear' ],
		],
	},
];

const boot = window.bookaliaAdmin || {};

// Add-ons add rows and whole groups with bookalia.admin.sidebar. Run once.
let filtered = null;
const menu = () => {
	if ( ! filtered ) {
		filtered = applyFilters( 'bookalia.admin.sidebar', MENU );
	}
	return filtered;
};

/**
 * The menu icon of a screen, for other places that list screens (like the More page).
 *
 * @param {string} key Screen key.
 * @return {string} Icon name, or an empty string.
 */
export const iconFor = ( key ) => {
	for ( const group of menu() ) {
		for ( const [ k, , icon, subs ] of group.items ) {
			if ( k === key ) {
				return icon;
			}
			const sub = ( subs || [] ).find( ( x ) => x[ 0 ] === key );
			if ( sub ) {
				return sub[ 2 ] || icon;
			}
		}
	}
	return screenIcon( key );
};

// Bookings to confirm show as a badge on Bookings. A badge hides while its count is 0.

export default function Sidebar( {
	screen,
	go,
	mini,
	toggleMini,
	navOpen,
	setNavOpen,
	greeting,
	siteName,
	openNew,
	flash,
	mark,
} ) {
	const sideLabel = mini
		? __( 'Expand menu', 'bookalia' )
		: __( 'Collapse menu', 'bookalia' );
	const alerts = useAlerts();
	const BADGES = Object.assign( {}, alerts.more || {}, {
		bookings: alerts.pending,
		appointments: alerts.pending,
		inbox: alerts.inbox || 0,
	} );
	const newLabel = sprintf(
		/* translators: %s: business word, like service or client. */ __(
			'New %s',
			'bookalia'
		),
		term( 'booking' )
	);
	const shareLabel = sprintf(
		/* translators: %s: business word, like service or client. */ __(
			'Share %s link',
			'bookalia'
		),
		term( 'booking' )
	);
	const wpLabel = __( 'Back to WordPress', 'bookalia' );
	const [ sharing, setSharing ] = useState( false );

	// Mini mode: one flyout at a time, a sub menu or a small label, beside the item it belongs to.
	const sideRef = useRef( null );
	const scrollRef = useRef( null );
	const flyRef = useRef( null );
	const trigger = useRef( null );
	const timer = useRef( 0 );
	// Set while Escape puts the focus back, so that focus does not open the flyout again.
	const quiet = useRef( false );
	const [ fly, setFly ] = useState( null );
	const [ edges, setEdges ] = useState( '' );

	const stopClose = () => window.clearTimeout( timer.current );
	const close = () => {
		stopClose();
		setFly( null );
	};
	const closeSoon = () => {
		stopClose();
		timer.current = window.setTimeout( () => setFly( null ), 140 );
	};
	const openFly = ( el, data ) => {
		if ( quiet.current ) {
			quiet.current = false;
			return;
		}
		if ( ! mini || ! sideRef.current || ! el ) {
			return;
		}
		stopClose();
		const r = el.getBoundingClientRect();
		const box = sideRef.current.getBoundingClientRect();
		trigger.current = el;
		setFly(
			Object.assign(
				{ top: r.top - box.top, mid: r.top - box.top + r.height / 2 },
				data
			)
		);
	};
	// What an item needs to show its flyout: by mouse and by keyboard.
	const flyOn = ( data ) =>
		mini ? ( e ) => openFly( e.currentTarget, data ) : undefined;
	const isRtl = () =>
		!! sideRef.current &&
		'rtl' === window.getComputedStyle( sideRef.current ).direction;
	const flyItems = () =>
		flyRef.current
			? Array.from( flyRef.current.querySelectorAll( 'button' ) )
			: [];
	const intoFly = ( e ) => {
		const fwd = isRtl() ? 'ArrowLeft' : 'ArrowRight';
		if ( fly && fly.subs && ( fwd === e.key || 'ArrowDown' === e.key ) ) {
			e.preventDefault();
			const first = flyItems()[ 0 ];
			if ( first ) {
				first.focus();
			}
		}
	};
	const flyKeys = ( e ) => {
		const list = flyItems();
		const at = list.indexOf( e.target );
		const back = isRtl() ? 'ArrowRight' : 'ArrowLeft';
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			const next =
				list[
					( at + ( 'ArrowDown' === e.key ? 1 : -1 ) + list.length ) %
						list.length
				];
			if ( next ) {
				next.focus();
			}
		} else if ( back === e.key && trigger.current ) {
			e.preventDefault();
			trigger.current.focus();
		}
	};

	// Escape closes the flyout and puts the focus back on its item.
	useEffect( () => {
		if ( ! fly ) {
			return undefined;
		}
		const onKey = ( e ) => {
			if ( 'Escape' === e.key ) {
				const back = trigger.current;
				close();
				if (
					back &&
					sideRef.current &&
					sideRef.current.contains(
						sideRef.current.ownerDocument.activeElement
					)
				) {
					quiet.current = true;
					back.focus();
					quiet.current = false;
				}
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ fly ] );

	// Keep a flyout inside the window: move it up when it would run off the bottom.
	useLayoutEffect( () => {
		const el = flyRef.current;
		if ( ! el || ! fly || ! fly.subs || ! sideRef.current ) {
			return;
		}
		const box = sideRef.current.getBoundingClientRect();
		const room = window.innerHeight - 12 - box.top - el.offsetHeight;
		el.style.top =
			Math.max( 12 - box.top, Math.min( fly.top - 6, room ) ) + 'px';
	}, [ fly ] );

	// Leaving mini mode closes any flyout. Fades show at the edges while the list can scroll.
	useEffect( () => {
		if ( ! mini ) {
			close();
		}
	}, [ mini ] );
	useEffect( () => {
		const el = scrollRef.current;
		if ( ! el ) {
			return undefined;
		}
		const check = () => {
			const t = el.scrollTop > 2;
			const b = el.scrollTop + el.clientHeight < el.scrollHeight - 2;
			setEdges( ( t ? ' fade-t' : '' ) + ( b ? ' fade-b' : '' ) );
		};
		check();
		const onScroll = () => {
			check();
			setFly( null );
		};
		el.addEventListener( 'scroll', onScroll, { passive: true } );
		window.addEventListener( 'resize', check );
		return () => {
			el.removeEventListener( 'scroll', onScroll );
			window.removeEventListener( 'resize', check );
		};
	}, [ mini, navOpen ] );
	useEffect( () => () => window.clearTimeout( timer.current ), [] );

	const item = ( [ key, label, icon, allSubs ] ) => {
		const subs = allSubs && allSubs.filter( ( x ) => hasScreen( x[ 0 ] ) );
		// One screen left in a group: show it as a plain item, with that screen's own title.
		if ( subs && 1 === subs.length ) {
			return item( [
				subs[ 0 ][ 0 ],
				SCREENS[ subs[ 0 ][ 0 ] ].title,
				icon,
			] );
		}
		if ( ! subs ) {
			return (
				<button
					key={ key }
					type="button"
					className={ 'ni' + ( screen === key ? ' on' : '' ) }
					onClick={ () => go( key ) }
					aria-label={ label }
					aria-current={ screen === key ? 'page' : undefined }
					onMouseEnter={ flyOn( { key, label } ) }
					onFocus={ flyOn( { key, label } ) }
					onMouseLeave={ mini ? closeSoon : undefined }
				>
					<Icon d={ icon } />
					<span className="lbl">{ label }</span>
					{ BADGES[ key ] > 0 && (
						<span className="nb">{ BADGES[ key ] }</span>
					) }
				</button>
			);
		}
		const inGroup = ( NAV_GROUPS[ key ] || subs.map( ( x ) => x[ 0 ] ) ).indexOf( screen ) >= 0;
		const open = key in navOpen ? !! navOpen[ key ] : inGroup;
		const flyOpen = mini && fly && fly.key === key;
		const cls =
			'ni' +
			( open && ! mini ? ' open' : '' ) +
			( inGroup && ( ! open || mini ) ? ' on' : '' ) +
			( flyOpen ? ' hov' : '' );
		const toggle = () => {
			if ( mini ) {
				go( subs[ 0 ][ 0 ] );
				return;
			}
			setNavOpen( { ...navOpen, [ key ]: ! open } );
		};
		const badge = BADGES[ key ] || 0;
		return (
			<div key={ key } className="ngrp">
				<button
					type="button"
					className={ cls }
					onClick={ toggle }
					aria-expanded={ mini ? !! flyOpen : open }
					aria-haspopup={ mini ? 'true' : undefined }
					aria-label={ label }
					onKeyDown={ mini ? intoFly : undefined }
					onMouseEnter={ flyOn( { key, label, subs } ) }
					onFocus={ flyOn( { key, label, subs } ) }
					onMouseLeave={ mini ? closeSoon : undefined }
				>
					<Icon d={ icon } />
					<span className="lbl">{ label }</span>
					{ badge > 0 && <span className="nb">{ badge }</span> }
					<Icon className="chv" d="down" size={ 14 } width={ 2.6 } />
				</button>
				{ open && ! mini && (
					<div className="subnav">
						{ subs.map( ( [ sk, sl, si ] ) =>
							subItem( sk, sl, si )
						) }
					</div>
				) }
			</div>
		);
	};

	const subItem = ( sk, sl, si ) => (
		<button
			key={ sk + sl }
			type="button"
			className={
				'ni sub' +
				( screen === sk ||
				// A screen can name the menu row it belongs to with `parent`.
				( SCREENS[ screen ] && SCREENS[ screen ].parent === sk )
					? ' on'
					: '' )
			}
			onClick={ () => {
				close();
				go( sk );
			} }
			aria-label={ sl }
			aria-current={ screen === sk ? 'page' : undefined }
		>
			<Icon d={ si } />
			<span className="lbl">{ sl }</span>
			{ ( alerts.more || {} )[ sk ] > 0 && (
				<span className="nb">{ alerts.more[ sk ] }</span>
			) }
		</button>
	);

	const canAdd = can( 'bookings', 'add' );

	return (
		<Fragment>
			<aside
				ref={ sideRef }
				className={ 'side glass' + ( mini ? ' mini' : '' ) }
				aria-label={ __( 'Bookalia menu', 'bookalia' ) }
				onBlur={ ( e ) => {
					if (
						fly &&
						( ! e.relatedTarget ||
							! e.currentTarget.contains( e.relatedTarget ) )
					) {
						close();
					}
				} }
			>
				<div className="who0">
					{ mark }
					<div className="t">
						<small>{ greeting }</small>
						<b>{ siteName }</b>
					</div>
					<button
						type="button"
						className="colbtn"
						onClick={ toggleMini }
						aria-label={ sideLabel }
						onMouseEnter={ flyOn( {
							key: '_mini',
							label: sideLabel,
						} ) }
						onFocus={ flyOn( { key: '_mini', label: sideLabel } ) }
						onMouseLeave={ mini ? closeSoon : undefined }
					>
						<Icon
							d={ mini ? 'M9 6l6 6-6 6' : 'M15 6l-6 6 6 6' }
							size={ 15 }
							width={ 2.4 }
						/>
					</button>
				</div>

				<nav
					className={ 'sidescroll' + edges }
					ref={ scrollRef }
					aria-label={ __( 'Bookalia pages', 'bookalia' ) }
				>
					{ menu().map( ( sec ) => {
						const items = sec.items.filter(
							( [ key, , , subs ] ) =>
								subs
									? subs.some( ( x ) => hasScreen( x[ 0 ] ) )
									: hasScreen( key )
						);
						return items.length
							? [
									<div
										key={ 'l-' + sec.label }
										className="nlabel"
									>
										<span>{ sec.label }</span>
									</div>,
									...items.map( item ),
								]
							: null;
					} ) }
				</nav>

				<div className="sidefoot">
					{ canAdd && (
						<div className="newcard">
							<button
								type="button"
								className="nc-main"
								onClick={ openNew }
								aria-label={ newLabel }
								onMouseEnter={ flyOn( {
									key: '_new',
									label: newLabel,
								} ) }
								onFocus={ flyOn( {
									key: '_new',
									label: newLabel,
								} ) }
								onMouseLeave={ mini ? closeSoon : undefined }
							>
								<span className="plusbig" aria-hidden="true">
									<Icon d="plus" size={ 20 } width={ 2.6 } />
								</span>
								<span className="t">
									<b>{ newLabel }</b>
									<small>
										{ __(
											'Pick a time in a few taps',
											'bookalia'
										) }
									</small>
								</span>
							</button>
							<button
								type="button"
								className="nc-share"
								onClick={ () => setSharing( true ) }
								aria-label={ shareLabel }
								onMouseEnter={ flyOn( {
									key: '_share',
									label: shareLabel,
								} ) }
								onFocus={ flyOn( {
									key: '_share',
									label: shareLabel,
								} ) }
								onMouseLeave={ mini ? closeSoon : undefined }
							>
								<Icon d="link" size={ 16 } width={ 2.2 } />
								<span className="lbl">{ shareLabel }</span>
							</button>
						</div>
					) }
					{ boot.adminUrl && (
						<a
							className="ni wpback"
							href={ boot.adminUrl }
							aria-label={ wpLabel }
							onMouseEnter={ flyOn( {
								key: '_wp',
								label: wpLabel,
							} ) }
							onFocus={ flyOn( { key: '_wp', label: wpLabel } ) }
							onMouseLeave={ mini ? closeSoon : undefined }
						>
							<Icon d="wpback" />
							<span className="lbl">{ wpLabel }</span>
						</a>
					) }
					{ false !== boot.branding && (
						<a
							className="sidecredit"
							href="https://getbookalia.com/"
							target="_blank"
							rel="noopener noreferrer"
						>
							{ sprintf(
								/* translators: %s: version number. */ __(
									'Bookalia %s',
									'bookalia'
								),
								boot.version || ''
							) }
						</a>
					) }
				</div>

				{ fly && fly.subs && (
					// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions
					<div
						className="sidefly"
						ref={ flyRef }
						style={ { top: fly.top - 6 } }
						onMouseEnter={ stopClose }
						onMouseLeave={ closeSoon }
						onKeyDown={ flyKeys }
						role="group"
						aria-label={ fly.label }
					>
						<div className="flyh">{ fly.label }</div>
						{ fly.subs.map( ( [ sk, sl, si ] ) =>
							subItem( sk, sl, si )
						) }
					</div>
				) }
				{ fly && ! fly.subs && (
					<div
						className="sidetip"
						style={ { top: fly.mid } }
						aria-hidden="true"
					>
						{ fly.label }
					</div>
				) }
			</aside>
			{ sharing && (
				<ShareDrawer
					flash={ flash || ( () => {} ) }
					onClose={ () => setSharing( false ) }
				/>
			) }
		</Fragment>
	);
}
