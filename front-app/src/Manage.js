/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The booking pages opened from the private link: Booking confirmed, Reschedule and
 * Cancel booking. The link's secret token is the proof; nothing else is needed. GET requests
 * send it in the X-Bookalia-Token header.
 */
import CardForm from './stripe/CardForm';
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { api, fm, addDays, niceDay, linkParams, keepLinkToken, dateLocale, loginUrl, front, withCode } from './util';
import { Done } from './Slip';
import EmailCheck from './EmailCheck';
import { term } from './term';
import { CancelWhy, showCancelWhy, useChangeFields, MonthCal, Slots, addMonths, monthEnds } from './parts';

// Back from a payment service: the address held a single use return key. Once it is swapped,
// this tab keeps the booking's token (not in the address), so a reload still opens the booking,
// and the used key and the payment service's own values leave the address.
function keepLink( id, token ) {
	if ( ! token ) {
		return;
	}
	keepLinkToken( id, token );
	if ( ! window.history || ! window.history.replaceState ) {
		return;
	}
	const url = new URL( window.location.href );
	[ 'bk_return', 'btoken', 'token', 'PayerID', 'session_id' ].forEach( ( k ) => url.searchParams.delete( k ) );
	window.history.replaceState( window.history.state, '', url.toString() );
}

function useBooking() {
	const params = linkParams();
	const { id } = params;
	const [ token, setToken ] = useState( params.token );
	const [ b, setB ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		if ( ! id || ( ! params.token && ! params.back ) ) {
			setError( text( 'errors.this_page_needs_the_link_from', __( 'This page needs the link from your booking email.', 'bookalia' ) ) );
			return;
		}
		if ( params.token ) {
			// The token goes in a header, not in the address of the request.
			api( 'public/booking/' + id, { token: params.token } )
				.then( setB )
				.catch( ( e ) => setError( e.message ) );
			return;
		}
		api( 'public/booking/' + id + '/return', { method: 'POST', data: { key: params.back } } )
			.then( ( view ) => {
				keepLink( id, view.token );
				setToken( view.token );
				setB( view );
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	return { id, token, b, setB, error };
}

function Shell( { error, children } ) {
	if ( error ) {
		return (
			<div className="bkf-card bkf-done">
				<div className="bkf-err" role="alert">
					{ error }
				</div>
			</div>
		);
	}
	return children || <p className="bkf-loading">{ text( 'manage.loading_your_booking', __( 'Loading your booking…', 'bookalia' ) ) }</p>;
}

// The booking links need a signed in customer (Settings, Customer login).
function SignInFirst( { title } ) {
	const url = loginUrl();
	return (
		<div className="bkf-card bkf-done">
			<h2 className="bkf-title">{ title }</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ text( 'manage.please_sign_in_to_change_this', __( 'Please sign in to change this booking.', 'bookalia' ) ) }
			</p>
			{ url && (
				<div className="bkf-act">
					<a className="bkf-btn pri grow" href={ url }>
						{ text( 'manage.sign_in', __( 'Sign in', 'bookalia' ) ) }
					</a>
				</div>
			) }
		</div>
	);
}

export function Confirmed() {
	const { id, token, b, setB, error } = useBooking();
	const params = linkParams();
	const [ checking, setChecking ] = useState( !! params.paid );
	const [ payErr, setPayErr ] = useState( '' );
	const [ card, setCard ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	// Back from Stripe or PayPal: the server checks the payment with them, once the page has
	// the booking's token (straight from the link, or swapped for the return key).
	const paidRan = useRef( false );
	const unpaidRan = useRef( false );
	useEffect( () => {
		if ( error ) {
			setChecking( false );
		}
	}, [ error ] );
	useEffect( () => {
		if ( ! params.paid || ! id || ! token || paidRan.current ) {
			return;
		}
		paidRan.current = true;
		api( 'public/booking/' + id + '/paid', { method: 'POST', data: { token } } )
			.then( ( fresh ) => {
				// Settings, Booking form can send people to a page of the owner's own once paid.
				const after = front().after || {};
				if ( after.done && fresh && 'paid' === fresh.pay_status ) {
					window.location.href = withCode( after.done, fresh.code );
					return;
				}
				setB( fresh );
			} )
			.catch( ( e ) => setPayErr( e.message ) )
			.finally( () => setChecking( false ) );
	}, [ token ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Back without paying: let the held time go, so others can book it meanwhile. Then go to the
	// owner's own page for a payment that was not finished, when they picked one.
	const failUrl = ( front().after || {} ).fail;
	useEffect( () => {
		if ( params.unpaid && ! params.paid && id && token && ! unpaidRan.current ) {
			unpaidRan.current = true;
			api( 'public/booking/' + id + '/unpaid', { method: 'POST', data: { token } } ).catch( () => {} );
		}
	}, [ token ] ); // eslint-disable-line react-hooks/exhaustive-deps
	useEffect( () => {
		if ( params.unpaid && failUrl && b ) {
			window.location.href = withCode( failUrl, b.code );
		}
	}, [ b ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Waiting for the guest to confirm their email (opened from the email link, or later).
	if ( b && 'email_wait' === b.status && ! card ) {
		const verifyKey = new URLSearchParams( window.location.search ).get( 'bk_verify' ) || '';
		return (
			<EmailCheck
				b={ b }
				autoKey={ verifyKey }
				onDone={ ( fresh ) => {
					if ( fresh.card ) {
						setCard( fresh.card );
					} else if ( fresh.checkout_url ) {
						window.location.href = fresh.checkout_url;
						return;
					}
					if ( fresh.pay_error ) {
						setPayErr( fresh.pay_error );
					}
					setB( fresh );
				} }
			/>
		);
	}
	if ( checking ) {
		return <p className="bkf-loading">{ text( 'done.checking_your_payment', __( 'Checking your payment…', 'bookalia' ) ) }</p>;
	}
	const unpaid = b && 'unpaid' === b.pay_status && 'cancelled' !== b.status && b.pay_methods && b.pay_methods.length > 0 && b.total_cents > b.paid_cents;
	const payAgain = ( method ) => {
		setBusy( true );
		setPayErr( '' );
		api( 'public/booking/' + id + '/pay', { method: 'POST', data: { token, method } } )
			.then( ( r ) => {
				if ( r.card ) {
					setCard( r.card );
					setBusy( false );
					return;
				}
				window.location.href = r.checkout_url;
			} )
			.catch( ( e ) => {
				setPayErr( e.message );
				setBusy( false );
			} );
	};
	let title = sprintf( text( 'done.your_is_confirmed', /* translators: %s: business word, like service or client. */ __( 'Your %s is confirmed', 'bookalia' ) ), term( 'booking' ) );
	if ( b && 'cancelled' === b.status ) {
		title = text( 'done.this_booking_is_cancelled', __( 'This booking is cancelled', 'bookalia' ) );
	} else if ( unpaid ) {
		title = text( 'done.your_booking_is_waiting_for_payment', __( 'Your booking is waiting for payment', 'bookalia' ) );
	} else if ( b && 'pending' === b.status ) {
		title = text( 'done.booking_request_sent', __( 'Booking request sent', 'bookalia' ) );
	}
	return (
		<Shell error={ error }>
			{ b && (
				<Fragment>
					{ card && (
						<div style={ { marginBottom: 12 } }>
							<CardForm cfg={ card } onCancel={ () => setCard( null ) } />
						</div>
					) }
					{ ! card && ( payErr || params.unpaid ) && unpaid && (
						<div className="bkf-card bkf-done" style={ { marginBottom: 12 } }>
							<div className="bkf-err" role="alert">
								{ payErr || text( 'done.the_payment_was_not_finished_your', __( 'The payment was not finished. Your time is held for a short while.', 'bookalia' ) ) }
							</div>
							<div className="bkf-act">
								{ b.pay_methods.map( ( m ) => (
									<button key={ m.key } type="button" className="bkf-btn pri" disabled={ busy } onClick={ () => payAgain( m.key ) }>
										{ 'stripe' === m.key ? text( 'done.pay_by_card', __( 'Pay by card', 'bookalia' ) ) : sprintf( text( 'done.pay_with', /* translators: %s: a way to pay, like PayPal. */ __( 'Pay with %s', 'bookalia' ) ), m.label ) }
									</button>
								) ) }
							</div>
						</div>
					) }
					<Done b={ b } title={ title } mailed={ ! unpaid } />
				</Fragment>
			) }
		</Shell>
	);
}

export function Reschedule() {
	const { id, token, b, setB, error } = useBooking();
	const [ month, setMonth ] = useState( '' );
	const [ days, setDays ] = useState( null );
	const [ day, setDay ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ moved, setMoved ] = useState( null );
	const [ fail, setFail ] = useState( '' );
	const [ fields, extra ] = useChangeFields( b );

	useEffect( () => {
		if ( b && ! month ) {
			const first = b.date < ( b.today || b.date ) ? b.today : b.date;
			setMonth( first.slice( 0, 7 ) );
			setDay( first );
		}
	}, [ b ] ); // eslint-disable-line react-hooks/exhaustive-deps
	// Free times for the whole month on show, so the calendar can mark free days.
	useEffect( () => {
		if ( ! b || ! month || moved ) {
			return undefined;
		}
		const [ from0, to0 ] = monthEnds( month );
		const from = b.today && from0 < b.today ? b.today : from0;
		const to = b.latest && to0 > b.latest ? b.latest : to0;
		let live = true;
		setDays( null );
		api( 'public/booking/' + id + '/times', { query: { from, to }, token } )
			.then( ( d ) => {
				if ( ! live ) {
					return;
				}
				const map = {};
				d.days.forEach( ( x ) => ( map[ x.date ] = x.times ) );
				setDays( map );
				setDay( ( cur ) => ( cur && map[ cur ] && map[ cur ].length ? cur : ( d.days.find( ( x ) => x.times.length ) || { date: '' } ).date ) );
			} )
			.catch( ( e ) => {
				if ( live ) {
					setDays( {} );
					setFail( e.message );
				}
			} );
		return () => {
			live = false;
		};
	}, [ month ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! b ) {
		return <Shell error={ error } />;
	}
	const title = sprintf( text( 'manage.move_your', /* translators: %s: business word, like service or client. */ __( 'Move your %s', 'bookalia' ) ), term( 'booking' ) );
	const seeLink = ( links ) =>
		links.confirmed && (
			<div className="bkf-act">
				<a className="bkf-btn" href={ links.confirmed }>
					{ sprintf( text( 'manage.see_my', /* translators: %s: business word, like service or client. */ __( 'See my %s', 'bookalia' ) ), term( 'booking' ) ) }
				</a>
			</div>
		);
	// Once moved, say so and stop. The new time may be inside the change window, so the
	// booking can not be moved again online, but this move is done.
	if ( moved ) {
		return (
			<div className="bkf-card bkf-done">
				<h2 className="bkf-title">{ sprintf( text( 'manage.your_is_moved', /* translators: %s: business word, like service or client. */ __( 'Your %s is moved', 'bookalia' ) ), term( 'booking' ) ) }</h2>
				<div className="bkf-ok" role="status">
					{ sprintf( text( 'manage.is_now_at_we_sent_you', /* translators: 1: service, 2: day, 3: time. */ __( '%1$s is now %2$s at %3$s. We sent you an email with the new time.', 'bookalia' ) ), moved.service, niceDay( moved.date ), fm( moved.time ) ) }
				</div>
				{ seeLink( moved.links ) }
			</div>
		);
	}
	if ( ! b.can_change || false === b.can_move ) {
		let why = text( 'errors.it_is_too_late_to_move', __( 'It is too late to move this booking online. Please call us.', 'bookalia' ) );
		if ( 'cancelled' === b.status ) {
			why = text( 'manage.this_booking_is_cancelled', __( 'This booking is cancelled.', 'bookalia' ) );
		} else if ( b.can_change ) {
			why = text( 'errors.moving_a_booking_online_is_turned', __( 'Moving a booking online is turned off. Please call us.', 'bookalia' ) );
		}
		return (
			<div className="bkf-card bkf-done">
				<h2 className="bkf-title">{ title }</h2>
				<div className="bkf-err">{ why }</div>
				{ seeLink( b.links ) }
			</div>
		);
	}
	if ( b.sign_in ) {
		return <SignInFirst title={ title } />;
	}
	const move = ( t ) => {
		setBusy( true );
		setFail( '' );
		api( 'public/booking/' + id + '/move', { method: 'POST', data: Object.assign( { token }, extra, { date: day, time: t.time } ) } )
			.then( ( next ) => {
				setB( next );
				setMoved( next );
			} )
			.catch( ( e ) => setFail( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const thisMonth = ( b.today || b.date ).slice( 0, 7 );
	const latest = b.latest || addMonths( thisMonth, 6 ) + '-28';
	const times = ( day && days && days[ day ] ) || [];

	return (
		<div className="bkf-card bkf-done bkf-move">
			<h2 className="bkf-title">{ title }</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ b.service + ' · ' + sprintf( text( 'manage.now_at', /* translators: 1: day, 2: time. */ __( 'now %1$s at %2$s', 'bookalia' ) ), niceDay( b.date ), fm( b.time ) ) }
			</p>
			{ fields( 'move' ) }
			<div className="bkf-tgrid">
				<MonthCal
					month={ month }
					map={ days }
					value={ day }
					today={ b.today }
					weekStart={ b.week_start }
					canPrev={ month > thisMonth }
					canNext={ monthEnds( month )[ 1 ] < latest }
					onMonth={ ( n ) => {
						setMonth( addMonths( month, n ) );
						setFail( '' );
					} }
					onPick={ ( d ) => {
						setDay( d );
						setFail( '' );
					} }
				/>
				<div className="bkf-slotsb">
					{ null === days && <p className="muted">{ text( 'manage.finding_free_times', __( 'Finding free times…', 'bookalia' ) ) }</p> }
					{ days && ! times.length && <p className="muted">{ text( 'manage.no_times_left_on_this_day', __( 'No times left on this day. Pick a day with a dot.', 'bookalia' ) ) }</p> }
					{ times.length > 0 && (
						<Fragment>
							<b>{ niceDay( day ) }</b>
							<Slots times={ times } day={ day } value={ b.date === day ? b.time : '' } disabled={ ( t ) => busy || ( b.date === day && b.time === t.time ) } onPick={ move } />
						</Fragment>
					) }
				</div>
			</div>
			{ fail && (
				<div className="bkf-err" role="alert">
					{ fail }
				</div>
			) }
			{ seeLink( b.links ) }
		</div>
	);
}

export function Cancel() {
	const { id, token, b, setB, error } = useBooking();
	const [ busy, setBusy ] = useState( false );
	const [ fail, setFail ] = useState( '' );
	const [ fields, extra ] = useChangeFields( b );
	const [ why, setWhy ] = useState( { reason: '', note: '' } );

	if ( ! b ) {
		return <Shell error={ error } />;
	}
	const cancelled = 'cancelled' === b.status;
	if ( b.sign_in && ! cancelled && b.can_change ) {
		return <SignInFirst title={ sprintf( text( 'manage.cancel_your', /* translators: %s: business word, like service or client. */ __( 'Cancel your %s', 'bookalia' ) ), term( 'booking' ) ) } />;
	}
	return (
		<div className="bkf-card bkf-done">
			<h2 className="bkf-title">{ cancelled ? sprintf( text( 'manage.your_is_cancelled', /* translators: %s: business word, like service or client. */ __( 'Your %s is cancelled', 'bookalia' ) ), term( 'booking' ) ) : sprintf( text( 'manage.cancel_your', /* translators: %s: business word, like service or client. */ __( 'Cancel your %s', 'bookalia' ) ), term( 'booking' ) ) }</h2>
			<dl className="bkf-dl">
				<dt>{ text( 'manage.what', __( 'What', 'bookalia' ) ) }</dt>
				<dd>{ b.service }</dd>
				<dt>{ text( 'manage.when', __( 'When', 'bookalia' ) ) }</dt>
				<dd>{ niceDay( b.date ) + ', ' + fm( b.time ) }</dd>
				<dt>{ term( 'booking', 'singular', true ) }</dt>
				<dd>{ b.code }</dd>
			</dl>
			{ cancelled && <div className="bkf-ok">{ text( 'manage.we_have_let_the_team_know', __( 'We have let the team know. We hope to see you another time.', 'bookalia' ) ) }</div> }
			{ ! cancelled && b.can_change && false === b.can_cancel && <div className="bkf-err">{ text( 'errors.cancelling_a_booking_online_is_turned', __( 'Cancelling a booking online is turned off. Please call us.', 'bookalia' ) ) }</div> }
			{ ! cancelled && ! b.can_change && <div className="bkf-err">{ text( 'errors.it_is_too_late_to_cancel', __( 'It is too late to cancel this booking online. Please call us.', 'bookalia' ) ) }</div> }
			{ ! cancelled && b.can_change && fields( 'cancel' ) }
			{ ! cancelled && b.can_change && false !== b.can_cancel && showCancelWhy( b ) && <CancelWhy value={ why } onChange={ setWhy } paid={ b.paid_cents } paidText={ b.paid } /> }
			{ fail && (
				<div className="bkf-err" role="alert">
					{ fail }
				</div>
			) }
			<div className="bkf-act">
				{ ! cancelled && b.can_change && false !== b.can_cancel && (
					<Fragment>
						{ b.links.reschedule && (
							<a className="bkf-btn" href={ b.links.reschedule }>
								{ text( 'manage.move_it_instead', __( 'Move it instead', 'bookalia' ) ) }
							</a>
						) }
						<button
							type="button"
							className="bkf-btn rd grow"
							disabled={ busy }
							onClick={ () => {
								setBusy( true );
								setFail( '' );
								api( 'public/booking/' + id + '/cancel', { method: 'POST', data: Object.assign( { token }, why, extra ) } )
									.then( setB )
									.catch( ( e ) => setFail( e.message ) )
									.finally( () => setBusy( false ) );
							} }
						>
							{ busy ? text( 'manage.cancelling', __( 'Cancelling…', 'bookalia' ) ) : text( 'manage.yes_cancel_my_booking', __( 'Yes, cancel my booking', 'bookalia' ) ) }
						</button>
					</Fragment>
				) }
			</div>
		</div>
	);
}
