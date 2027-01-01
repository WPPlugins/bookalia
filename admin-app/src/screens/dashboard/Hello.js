/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The Dashboard greeting: a banner in the accent colour. Lia walks in, stops, and hands over
 * the things to look at now, one at a time (GET dashboard/nudges, built by
 * Bookalia\Dashboard\Nudges). She asks again every two minutes; when something new comes in she
 * walks back in with it first. Hovering or focusing her message pauses her. Calm mode (reduced
 * motion) shows her standing, with no walk.
 *
 * An add-on adds messages on the server (bookalia_dashboard_nudges) or here with the
 * bookalia.admin.nudges filter. No upsells in the banner.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { Icon } from '../../icons';
import Lia from '../../Lia';
import api from '../../api';
import { loc } from '../../locale';
import { term } from '../../term';
import { nudgeCount } from './nudgeCount';

export const NEXT_MS = 9000;
export const POLL_MS = 120000;
const PHONE = '(max-width: 600px)';

// The greeting from the viewer's own clock, so it is right wherever they are.
export const partOfDay = ( h ) => {
	if ( h < 5 ) {
		return __( 'Up late', 'bookalia' );
	}
	if ( h < 12 ) {
		return __( 'Good morning', 'bookalia' );
	}
	if ( h < 18 ) {
		return __( 'Good afternoon', 'bookalia' );
	}
	return __( 'Good evening', 'bookalia' );
};

const greeting = ( name ) => {
	const g = partOfDay( new Date().getHours() );
	/* translators: 1: Good morning or similar, 2: first name. */
	return name ? sprintf( __( '%1$s, %2$s', 'bookalia' ), g, name ) : g;
};

const today = () => {
	try {
		return new Date().toLocaleDateString( loc(), { weekday: 'long', day: 'numeric', month: 'long' } );
	} catch ( e ) {
		return '';
	}
};

const matches = ( q ) => !! ( window.matchMedia && window.matchMedia( q ).matches );
export const calm = () => matches( '(prefers-reduced-motion: reduce)' ) || !! document.querySelector( '.bk.still' );

// Anything new comes first, then the rest in the server's order.
export const freshFirst = ( next, seen ) => {
	const added = next.filter( ( n ) => seen.indexOf( n.id ) < 0 );
	return { list: added.concat( next.filter( ( n ) => added.indexOf( n ) < 0 ) ), added: added.length };
};

const OUT = ( link ) => /^https?:/.test( link || '' );

export default function Hello( { d, go, openDrawer, onFresh } ) {
	const first = applyFilters( 'bookalia.admin.nudges', d.nudges || [], d );
	const [ list, setList ] = useState( first );
	const [ at, setAt ] = useState( 0 );
	const [ phase, setPhase ] = useState( () => ( calm() ? 'talk' : 'walk' ) );
	const [ hold, setHold ] = useState( false );
	const [ fresh, setFresh ] = useState( false );
	const [ narrow, setNarrow ] = useState( () => matches( PHONE ) );
	const [ seen, setSeen ] = useState( () => first.map( ( n ) => n.id ) );

	// On a phone the message sits above Lia, so she raises her hand to it.
	useEffect( () => {
		if ( ! window.matchMedia ) {
			return undefined;
		}
		const m = window.matchMedia( PHONE );
		const on = () => setNarrow( m.matches );
		if ( m.addEventListener ) {
			m.addEventListener( 'change', on );
		}
		return () => m.removeEventListener && m.removeEventListener( 'change', on );
	}, [] );

	// Arrive: walk for a moment, then talk.
	useEffect( () => {
		if ( 'walk' !== phase ) {
			return undefined;
		}
		const t = setTimeout( () => setPhase( 'talk' ), 2200 );
		return () => clearTimeout( t );
	}, [ phase ] );

	// The next message every few seconds, unless paused or there is only one.
	useEffect( () => {
		if ( 'talk' !== phase || hold || list.length < 2 ) {
			return undefined;
		}
		const t = setTimeout( () => {
			setFresh( false );
			setAt( ( a ) => ( a + 1 ) % list.length );
		}, NEXT_MS );
		return () => clearTimeout( t );
	}, [ phase, hold, at, list.length ] );

	// Live: ask again every two minutes; anything new comes first.
	useEffect( () => {
		const t = setInterval( () => {
			if ( document.hidden ) {
				return;
			}
			api( 'dashboard/nudges' )
				.then( ( json ) => {
					if ( onFresh ) {
						onFresh( json );
					}
					const next = applyFilters( 'bookalia.admin.nudges', ( json && json.nudges ) || [], json );
					const f = freshFirst( next, seen );
					setList( f.list );
					if ( f.added ) {
						setSeen( next.map( ( n ) => n.id ) );
						setAt( 0 );
						setFresh( true );
						setPhase( calm() ? 'talk' : 'walk' );
					} else {
						setAt( ( a ) => ( f.list.length ? a % f.list.length : 0 ) );
					}
				} )
				.catch( () => {} );
		}, POLL_MS );
		return () => clearInterval( t );
	}, [ seen ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const n = list[ at % Math.max( 1, list.length ) ];
	// One count for the summary and the bubble, so "Lia has 6 things" matches "1 of 6".
	const { count: waiting, urgent } = nudgeCount( list );
	let pose = ( n && n.pose ) || 'point';
	if ( 'walk' === phase || ( narrow && 'point' === pose ) ) {
		pose = 'wave';
	}
	const open = ( link, mark ) => {
		// A What's next step with nothing to check is ticked when it is opened, like in the checklist.
		if ( mark ) {
			api( 'setup/next-steps/' + encodeURIComponent( mark ), {
				method: 'POST',
			} ).catch( () => {} );
		}
		if ( OUT( link ) ) {
			window.open( link, '_blank', 'noopener' );
		} else if ( link ) {
			go( link );
		}
	};
	let sum = __( 'Nothing is waiting for you.', 'bookalia' );
	if ( waiting > 0 ) {
		sum = sprintf( /* translators: %d: things Lia brought. */ _n( 'Lia has %d thing for you.', 'Lia has %d things for you.', waiting, 'bookalia' ), waiting );
		if ( urgent > 0 ) {
			sum += ' ' + sprintf( /* translators: %d: urgent things. */ _n( '%d is urgent.', '%d are urgent.', urgent, 'bookalia' ), urgent );
		}
	}

	return (
		<section className="card bk-hello" aria-labelledby="dash-hello">
			<div className="bk-hello-main">
				<h2 id="dash-hello" className="bk-hello-t">
					{ greeting( d.name || '' ) }
				</h2>
				<p className="bk-hello-d">{ today() }</p>
				<p className="bk-hello-sum" role="status">
					{ urgent > 0 && <span className="bk-hello-dot" aria-hidden="true" /> }
					{ sum }
				</p>
				<div className="bk-hello-acts">
					<button type="button" className="btn" onClick={ () => openDrawer( 'newBooking' ) }>
						<Icon d="calplus" size={ 16 } width={ 2.2 } />
						{ sprintf( /* translators: %s: business word, like booking. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ) }
					</button>
					<button type="button" className="btn" onClick={ () => go( 'calendar' ) }>
						<Icon d="cal" size={ 16 } width={ 2.2 } />
						{ __( 'Calendar', 'bookalia' ) }
					</button>
					<button type="button" className="btn" onClick={ () => go( 'customers' ) }>
						<Icon d="users" size={ 16 } width={ 2.2 } />
						{ term( 'customer', 'plural', true ) }
					</button>
				</div>
			</div>
			<div className={ 'bk-lia-stage is-' + phase }>
				{ n && 'talk' === phase && (
					<div
						className={ 'bk-bubble t-' + ( n.tone || 'info' ) }
						key={ n.id + '-' + at }
						onMouseEnter={ () => setHold( true ) }
						onMouseLeave={ () => setHold( false ) }
						onFocus={ () => setHold( true ) }
						onBlur={ () => setHold( false ) }
						aria-live="polite"
						data-nudge={ n.id }
					>
						<div className="bk-bubble-top">
							<span className="bk-bubble-who">{ fresh && 0 === at ? __( 'Lia: something new', 'bookalia' ) : __( 'Lia', 'bookalia' ) }</span>
							{ list.length > 1 && (
								<span className="bk-bubble-n">
									{ sprintf( /* translators: 1: this message, 2: all messages. */ __( '%1$d of %2$d', 'bookalia' ), ( at % list.length ) + 1, list.length ) }
								</span>
							) }
						</div>
						<b className="bk-bubble-tt">{ n.text }</b>
						{ n.detail && <span className="bk-bubble-dd">{ n.detail }</span> }
						<div className="bk-bubble-acts">
							{ n.link && (
								<button type="button" className="btn sm dk" onClick={ () => open( n.link, n.mark ) }>
									{ n.label || __( 'Show me', 'bookalia' ) }
								</button>
							) }
							{ list.length > 1 && (
								<button
									type="button"
									className="btn sm gh"
									onClick={ () => {
										setFresh( false );
										setAt( ( a ) => ( a + 1 ) % list.length );
									} }
								>
									{ __( 'Next', 'bookalia' ) }
								</button>
							) }
						</div>
					</div>
				) }
				<div className={ 'bk-lia-walker' + ( narrow ? '' : ' is-flip' ) }>
					<Lia pose={ pose } size={ 128 } />
				</div>
			</div>
		</section>
	);
}
