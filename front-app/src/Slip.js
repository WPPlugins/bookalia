/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The booking slip: everything about the booking, its own QR code, and the invoice.
 * The same slip shows after booking and on the Booking confirmed page.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { api, fm, fmtDur, niceDay, dateLocale, front, loginWays } from './util';
import { Qr } from './parts';
import { term } from './term';
import AppOffer from './AppOffer';

const Row = ( { k, v, cls } ) =>
	v ? (
		<div className={ 'bkf-kv' + ( cls ? ' ' + cls : '' ) }>
			<span>{ k }</span>
			<b>{ v }</b>
		</div>
	) : null;

// For guests: make an account with a code sent to the booking email, which proves the
// email is theirs. With codes switched off, the Register page opens with the email filled in.
export function AccountOffer( { email, auto } ) {
	const ways = loginWays();
	const pages = front().pages || {};
	const [ sent, setSent ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const [ ready, setReady ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	if ( front().signedIn || ! email || ways.hideOffer ) {
		return null;
	}
	// The shop makes accounts for new customers and emails a set-password link, so no offer.
	if ( ways.autoAccount && auto ) {
		return (
			<div className="bkf-offer" role="status">
				<b>{ text( 'done.your_account_is_on_its_way', __( 'Your account is on its way', 'bookalia' ) ) }</b>
				<span className="muted">
					{ sprintf( text( 'done.we_email_a_link_to_set', /* translators: %s: email. */ __( 'We email %s a link to set your password. Then you can see, move and cancel your bookings any time.', 'bookalia' ) ), email ) }
				</span>
			</div>
		);
	}
	let register = '';
	if ( ! ways.code && ways.password && false !== ways.register && pages.register ) {
		const url = new URL( pages.register, window.location.origin );
		url.searchParams.set( 'email', email );
		register = url.toString();
	}
	if ( ! ways.code && ! register ) {
		return null;
	}
	const run = ( p ) => {
		setBusy( true );
		setErr( '' );
		return p.catch( ( e ) => setErr( e.message ) ).finally( () => setBusy( false ) );
	};
	if ( ready ) {
		return (
			<div className="bkf-offer" role="status">
				<b>{ text( 'done.your_account_is_ready', __( 'Your account is ready', 'bookalia' ) ) }</b>
				<span className="muted">{ text( 'done.see_move_and_cancel_your_bookings', __( 'See, move and cancel your bookings any time.', 'bookalia' ) ) }</span>
				{ pages[ 'my-account' ] && (
					<div className="bkf-act">
						<a className="bkf-btn pri" href={ pages[ 'my-account' ] }>
							{ text( 'done.go_to_my_account', __( 'Go to my account', 'bookalia' ) ) }
						</a>
					</div>
				) }
			</div>
		);
	}
	return (
		<div className="bkf-offer">
			<b>{ text( 'done.make_an_account', __( 'Make an account', 'bookalia' ) ) }</b>
			<span className="muted">
				{ register ? text( 'done.see_move_and_cancel_your_bookings_2', __( 'See, move and cancel your bookings any time, and book faster next time.', 'bookalia' ) ) : sprintf( text( 'done.see_move_and_cancel_your_bookings_3', /* translators: %s: email. */ __( 'See, move and cancel your bookings any time. We email a 6 digit code to %s.', 'bookalia' ) ), email ) }
			</span>
			{ sent && (
				<div className="bkf-field">
					<label htmlFor="bkf-ao-code">{ text( 'done.enter_the_6_digit_code', __( 'Enter the 6 digit code', 'bookalia' ) ) }</label>
					<input
						id="bkf-ao-code"
						className="bkf-in"
						type="text"
						inputMode="numeric"
						autoComplete="one-time-code"
						maxLength="6"
						value={ code }
						onChange={ ( e ) => setCode( e.target.value.replace( /\D+/g, '' ) ) }
						style={ { letterSpacing: '0.3em', fontSize: 20, textAlign: 'center' } }
					/>
				</div>
			) }
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			<div className="bkf-act">
				{ register && (
					<a className="bkf-btn pri" href={ register }>
						{ text( 'done.make_an_account', __( 'Make an account', 'bookalia' ) ) }
					</a>
				) }
				{ ! register && ! sent && (
					<button type="button" className="bkf-btn pri" disabled={ busy } onClick={ () => run( api( 'portal/code', { method: 'POST', data: { email }, auth: true } ).then( () => setSent( true ) ) ) }>
						{ text( 'done.email_me_a_code', __( 'Email me a code', 'bookalia' ) ) }
					</button>
				) }
				{ ! register && sent && (
					<button type="button" className="bkf-btn pri" disabled={ busy || code.length < 6 } onClick={ () => run( api( 'portal/code/verify', { method: 'POST', data: { email, code, remember: true }, auth: true } ).then( () => setReady( true ) ) ) }>
						{ text( 'done.make_my_account', __( 'Make my account', 'bookalia' ) ) }
					</button>
				) }
			</div>
		</div>
	);
}

export function Done( { b, setup, refEl, title, onAgain, mailed = true } ) {
	const book = ( front().pages || {} ).book;
	const s = b.slip || {};
	const biz = s.business || {};
	const loc = s.location || {};
	const place = s.place || {};
	const paid = 'paid' === b.pay_status;
	const heading = title || ( 'pending' === b.status ? text( 'done.booking_request_sent', __( 'Booking request sent', 'bookalia' ) ) : sprintf( text( 'done.you_are_booked', /* translators: %s: first name. */ __( 'You are booked, %s', 'bookalia' ) ), String( b.customer ).split( ' ' )[ 0 ] ) );
	const date = new Date( b.date + 'T12:00:00' );
	const hours = s.hours || ( setup && setup.policy && setup.policy.cancel_hours );
	return (
		<div className={ 'bkf-booked' + ( 'green' === front().confirm || 'yellow' === front().confirm ? ' tone-' + front().confirm : '' ) } ref={ refEl }>
			<div className={ 'bkf-seal' + ( 'cancelled' === b.status ? ' off' : '' ) } aria-hidden="true">
				<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
					<path d="M5 12l5 5 9-10"></path>
				</svg>
			</div>
			<h2 className="bkf-title">{ heading }</h2>
			{ mailed && 'cancelled' !== b.status && (
				<p className="muted bkf-center">
					{ 'pending' === b.status ? sprintf( text( 'done.we_will_confirm_it_soon_and', /* translators: %s: email. */ __( 'We will confirm it soon and email %s.', 'bookalia' ) ), b.email ) : sprintf( text( 'done.a_confirmation_is_on_its_way', /* translators: %s: email. */ __( 'A confirmation is on its way to %s.', 'bookalia' ) ), b.email ) }
				</p>
			) }
			{ applyFilters( 'bookalia.front.doneParts', null, b ) }
			<article className="bkf-slip" aria-label={ sprintf( text( 'done.slip', /* translators: %s: business word, like service or client. */ __( '%s slip', 'bookalia' ) ), term( 'booking', 'singular', true ) ) }>
				<div className="bkf-sliph">
					<span className="bkf-dt big">
						<b>{ date.getDate() }</b>
						<small>{ date.toLocaleDateString( dateLocale(), { month: 'short' } ) }</small>
					</span>
					<div className="g">
						<strong>{ b.service }</strong>
						<span>{ date.toLocaleDateString( dateLocale(), { weekday: 'short' } ) + ', ' + fm( b.time ) + ( 'business' === ( place.type || 'business' ) && loc.name ? ' · ' + loc.name : '' ) + ( 'business' !== ( place.type || 'business' ) ? ' · ' + place.label : '' ) }</span>
					</div>
					<span className="bkf-state">{ b.status_label }</span>
				</div>
				<div className="bkf-slipm">
					<div className="bkf-slipi">
						<div className="bkf-sg">
							<h3>{ term( 'booking', 'singular', true ) }</h3>
							<Row k={ term( 'service', 'singular', true ) } v={ b.service } />
							<Row k={ text( 'done.date', __( 'Date', 'bookalia' ) ) } v={ niceDay( b.date ) } />
							<Row k={ text( 'done.time', __( 'Time', 'bookalia' ) ) } v={ sprintf( text( 'done.to', /* translators: 1: start, 2: end. */ __( '%1$s to %2$s', 'bookalia' ) ), fm( b.time ), fm( b.end_time ) ) } />
							<Row k={ text( 'done.length', __( 'Length', 'bookalia' ) ) } v={ fmtDur( b.duration_min ) } />
							<Row k={ text( 'done.with', __( 'With', 'bookalia' ) ) } v={ applyFilters( 'bookalia.front.slipStaff', b.staff, b ) } />
							{ 'online' === place.type && <Row k={ text( 'done.where', __( 'Where', 'bookalia' ) ) } v={ place.label } /> }
							{ 'online' === place.type && place.link && (
								<div className="bkf-kv">
									<span>{ text( 'done.meeting_link', __( 'Meeting link', 'bookalia' ) ) }</span>
									<b>
										<a href={ place.link } target="_blank" rel="noopener noreferrer" dir="ltr" style={ { overflowWrap: 'anywhere' } }>
											{ text( 'done.join_the_online_meeting', __( 'Join the online meeting', 'bookalia' ) ) }
										</a>
									</b>
								</div>
							) }
							{ 'customer' === place.type && <Row k={ text( 'done.where', __( 'Where', 'bookalia' ) ) } v={ text( 'done.at_your_address', __( 'At your address', 'bookalia' ) ) } /> }
							{ 'customer' === place.type && <Row k={ text( 'done.address', __( 'Address', 'bookalia' ) ) } v={ place.address } /> }
							{ 'online' !== place.type && 'customer' !== place.type && <Row k={ term( 'location', 'singular', true ) } v={ loc.name } /> }
							{ 'online' !== place.type && 'customer' !== place.type && <Row k={ text( 'done.address', __( 'Address', 'bookalia' ) ) } v={ loc.address } /> }
						</div>
						<div className="bkf-sg">
							<h3>{ text( 'done.your_details', __( 'Your details', 'bookalia' ) ) }</h3>
							<Row k={ text( 'done.name', __( 'Name', 'bookalia' ) ) } v={ b.customer } />
							<Row k={ text( 'done.email', __( 'Email', 'bookalia' ) ) } v={ b.email } />
							<Row k={ text( 'done.phone', __( 'Phone', 'bookalia' ) ) } v={ s.phone } />
							{ ( s.answers || [] ).map( ( a, i ) => (
								<Row key={ i } k={ a.label } v={ a.value } />
							) ) }
							<Row k={ text( 'done.your_note', __( 'Your note', 'bookalia' ) ) } v={ s.note } />
						</div>
						<div className="bkf-sg">
							<h3>{ text( 'done.payment', __( 'Payment', 'bookalia' ) ) }</h3>
							{ ( s.lines || [] ).map( ( l, i ) => (
								<Row key={ i } k={ l.qty > 1 ? l.name + ' × ' + l.qty : l.name } v={ l.amount } />
							) ) }
							{ s.totals && s.totals.lines && s.totals.lines.length > 0 && <Row k={ text( 'done.subtotal', __( 'Subtotal', 'bookalia' ) ) } v={ s.totals.subtotal } /> }
							{ ( ( s.totals && s.totals.lines ) || [] ).map( ( l, i ) => (
								<Row key={ 'a' + i } k={ l.label } v={ l.amount } />
							) ) }
							<Row k={ text( 'done.total', __( 'Total', 'bookalia' ) ) } v={ b.total } cls="tot" />
							<Row k={ text( 'done.paid', __( 'Paid', 'bookalia' ) ) } v={ b.paid } cls={ paid ? 'pd' : '' } />
							{ ! paid && <Row k={ text( 'done.to_pay_at_the_shop', __( 'To pay at the shop', 'bookalia' ) ) } v={ b.due } cls="du" /> }
							<Row k={ text( 'done.method', __( 'Method', 'bookalia' ) ) } v={ s.method } />
							<Row k={ text( 'done.payment_reference', __( 'Payment reference', 'bookalia' ) ) } v={ s.pay_ref } />
							<Row k={ text( 'done.invoice', __( 'Invoice', 'bookalia' ) ) } v={ s.invoice } />
							<Row k={ text( 'done.booked_on', __( 'Booked on', 'bookalia' ) ) } v={ s.booked_on ? niceDay( s.booked_on ) : '' } />
						</div>
					</div>
					<aside className="bkf-stub">
						{ s.qr && <Qr svg={ s.qr } label={ sprintf( text( 'done.qr_code_for_booking', /* translators: %s: booking code. */ __( 'QR code for booking %s', 'bookalia' ) ), b.code ) } /> }
						<b>{ b.code }</b>
						<small>{ text( 'done.show_this_at_the_shop_this', __( 'Show this at the shop. This code is only for this booking.', 'bookalia' ) ) }</small>
					</aside>
				</div>
				<div className="bkf-slipf">
					{ hours > 0 && b.can_change && <span>{ sprintf( text( 'done.free_to_move_or_cancel_up', /* translators: %d: hours. */ __( 'Free to move or cancel up to %d hours before.', 'bookalia' ) ), hours ) }</span> }
					<span>{ [ biz.name, biz.email, biz.phone ].filter( Boolean ).join( ' · ' ) }</span>
				</div>
			</article>
			{ b.pay_error && <div className="bkf-err">{ b.pay_error }</div> }
			<div className="bkf-slipa">
				{ b.links.invoice && false !== b.invoices && (
					<a className="bkf-go" href={ b.links.invoice }>
						{ text( 'done.download_invoice', __( 'Download invoice', 'bookalia' ) ) }
					</a>
				) }
				{ 'cancelled' !== b.status && (
					<Fragment>
						<a className="bkf-btn" href={ b.links.google } target="_blank" rel="noopener noreferrer">
							{ text( 'done.add_to_google_calendar', __( 'Add to Google Calendar', 'bookalia' ) ) }
						</a>
						<a className="bkf-btn" href={ b.links.ics }>
							{ text( 'done.add_to_apple_or_outlook', __( 'Add to Apple or Outlook', 'bookalia' ) ) }
						</a>
					</Fragment>
				) }
				{ b.can_change && false !== b.can_move && b.links.reschedule && (
					<a className="bkf-btn" href={ b.links.reschedule }>
						{ text( 'done.move_it', __( 'Move it', 'bookalia' ) ) }
					</a>
				) }
				{ b.can_change && false !== b.can_cancel && b.links.cancel && (
					<a className="bkf-btn rd" href={ b.links.cancel }>
						{ text( 'done.cancel_it', __( 'Cancel it', 'bookalia' ) ) }
					</a>
				) }
				{ onAgain && (
					<button type="button" className="bkf-btn pri" onClick={ onAgain }>
						{ text( 'done.book_something_else', __( 'Book something else', 'bookalia' ) ) }
					</button>
				) }
				{ ! onAgain && book && (
					<a className="bkf-btn pri" href={ book }>
						{ text( 'done.book_something_else', __( 'Book something else', 'bookalia' ) ) }
					</a>
				) }
			</div>
			{ 'cancelled' !== b.status && b.token && <AppOffer who={ { id: b.id, token: b.token } } /> }
			{ 'cancelled' !== b.status && <AccountOffer email={ b.email } auto={ b.account_auto } /> }
		</div>
	);
}
