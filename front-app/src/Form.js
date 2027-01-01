/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The website booking form. Each choice folds into one line and the next step opens in
 * place, while a ticket builds up beside it. An add-on adds steps with the
 * bookalia.form.steps filter, their choices with bookalia.form.context, bookalia.form.options
 * and bookalia.form.startExt, and more with bookalia.form.timesQuery, bookalia.form.bookingData
 * and bookalia.form.ticketRows.
 */
import CardForm from './stripe/CardForm';
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { text, stepText } from './texts';
import { prefs, phoneCode } from './prefs';
import { api, front, money, fm, fmtDur, niceDay, initials, emailOk, dateLocale, loginWays, withCode, freshNonce } from './util';
import Questions, { isEmptyAnswer } from './questions';
import { Check, Bolt, Fold, Search, MonthCal, Slots, useCount, addMonths, monthEnds, visitorZone } from './parts';
import { Done } from './Slip';
import EmailCheck from './EmailCheck';
import { term } from './term';
import AddressField from './geo';

export { Done };

const CODES = [ '+61', '+64', '+1', '+44', '+65', '+81', '+91', '+971' ];
const codeList = () => [ phoneCode() ].concat( CODES.filter( ( c ) => c !== phoneCode() ) );
// A month with no free days moves on to the next, up to this many times.
const SKIP_EMPTY_MONTHS = 2;

/**
 * Put the steps in the owner's order (Settings, Booking form). Steps in the order list swap
 * places among themselves; steps that are not in it, like ones an add-on adds, stay where they are.
 *
 * @param {Array} steps Steps.
 * @param {Array} order Step keys.
 * @return {Array} Steps.
 */
export const orderSteps = ( steps, order ) => {
	if ( ! order || ! order.length ) {
		return steps;
	}
	const rank = ( s ) => order.indexOf( s.key );
	const listed = steps.filter( ( s ) => rank( s ) >= 0 ).sort( ( a, b ) => rank( a ) - rank( b ) );
	let n = 0;
	return steps.map( ( s ) => ( rank( s ) >= 0 ? listed[ n++ ] : s ) );
};

const hit = ( q, text ) => String( text || '' ).toLowerCase().indexOf( q.trim().toLowerCase() ) >= 0;

// "Book as a guest" or "I have booked before": a returning customer signs in with a code
// from their email, and their details fill in. Signed in people see who they are.
// Extras for the free times query, like "4,7:3" (extra 7 three times).
const extraList = ( list ) => list.map( ( x ) => ( x.qty > 1 ? x.id + ':' + x.qty : String( x.id ) ) ).join( ',' );
// Extras for the booking: an id, or { id, qty } when there is more than one.
const extraOut = ( x ) => ( x.qty > 1 ? { id: x.id, qty: x.qty } : x.id );

function SignInBox( { onSignedIn, name, email } ) {
	const [ signed, setSigned ] = useState( !! front().signedIn );
	const [ mode, setMode ] = useState( 'guest' );
	const [ address, setAddress ] = useState( '' );
	const [ code, setCode ] = useState( '' );
	const [ sent, setSent ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ msg, setMsg ] = useState( '' );
	if ( signed ) {
		return (
			<div className="bkf-inset bkf-signed">
				<b>{ name ? sprintf( text( 'form.signed_in_as', /* translators: %s: name. */ __( 'Signed in as %s', 'bookalia' ) ), name ) : text( 'form.you_are_signed_in', __( 'You are signed in', 'bookalia' ) ) }</b>
				{ email && <small className="muted">{ email }</small> }
			</div>
		);
	}
	if ( ! loginWays().code ) {
		return null;
	}
	const run = ( p ) => {
		setBusy( true );
		setMsg( '' );
		return p.catch( ( e ) => setMsg( e.message ) ).finally( () => setBusy( false ) );
	};
	const send = () => {
		if ( ! emailOk( address.trim() ) ) {
			setMsg( text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) ) );
			return;
		}
		run(
			api( 'portal/code', { method: 'POST', data: { email: address.trim() }, auth: true } ).then( ( r ) => {
				setSent( true );
				setMsg( r.message );
			} )
		);
	};
	// Signed in (by code, or another way from an add-on): keep the new nonce and fill in the details.
	const done = ( r ) => {
		const boot = front();
		if ( r && r.nonce ) {
			boot.nonce = r.nonce;
		} else {
			// The login cookie is set now: ask WordPress for the nonce that goes with it.
			freshNonce();
		}
		boot.signedIn = true;
		setSigned( true );
		if ( r && r.customer ) {
			onSignedIn( r.customer );
		}
	};
	const verify = () => run( api( 'portal/code/verify', { method: 'POST', data: { email: address.trim(), code: code.trim(), remember: true }, auth: true } ).then( done ) );
	return (
		<Fragment>
			<div className="bkf-chips bkf-seg" role="group" aria-label={ text( 'form.how_do_you_want_to_book', __( 'How do you want to book?', 'bookalia' ) ) }>
				{ [
					[ 'guest', text( 'form.book_as_a_guest', __( 'Book as a guest', 'bookalia' ) ) ],
					[ 'back', text( 'form.i_have_booked_before', __( 'I have booked before', 'bookalia' ) ) ],
				].map( ( o ) => (
					<button key={ o[ 0 ] } type="button" className={ 'bkf-chip' + ( mode === o[ 0 ] ? ' on' : '' ) } aria-pressed={ mode === o[ 0 ] } onClick={ () => setMode( o[ 0 ] ) }>
						{ o[ 1 ] }
					</button>
				) ) }
			</div>
			{ 'back' === mode && (
				<div className="bkf-inset bkf-stack">
					{ /* Other ways to sign in from an add-on, like Face ID. */ }
					{ applyFilters( 'bookalia.form.signInWays', null, { onSignedIn: done } ) }
					<div className="bkf-field">
						<label htmlFor="bkf-back-email">{ text( 'form.your_email', __( 'Your email', 'bookalia' ) ) }</label>
						<input id="bkf-back-email" className="bkf-in" type="email" value={ address } onChange={ ( e ) => setAddress( e.target.value ) } autoComplete="email" disabled={ sent } />
					</div>
					{ sent && (
						<div className="bkf-field">
							<label htmlFor="bkf-back-code">{ text( 'form.6_digit_code', __( '6 digit code', 'bookalia' ) ) }</label>
							<input id="bkf-back-code" className="bkf-in" type="text" inputMode="numeric" maxLength="6" value={ code } onChange={ ( e ) => setCode( e.target.value.replace( /\D/g, '' ) ) } autoComplete="one-time-code" />
						</div>
					) }
					{ msg && (
						<p className="bkf-small muted" role="status">
							{ msg }
						</p>
					) }
					<div className="bkf-act">
						{ sent && (
							<button type="button" className="bkf-btn" disabled={ busy } onClick={ () => { setSent( false ); setCode( '' ); setMsg( '' ); } }>
								{ text( 'form.use_another_email', __( 'Use another email', 'bookalia' ) ) }
							</button>
						) }
						<button type="button" className="bkf-btn pri" disabled={ busy || ( sent && 6 !== code.trim().length ) } onClick={ sent ? verify : send }>
							{ sent ? text( 'form.sign_in', __( 'Sign in', 'bookalia' ) ) : text( 'form.send_me_a_code', __( 'Send me a code', 'bookalia' ) ) }
						</button>
					</div>
				</div>
			) }
		</Fragment>
	);
}

// The service line on the summary. The quote knows the real price (smart pricing
// of an add-on), so it wins over the listed price once it has loaded.
export function serviceAmount( service, quote, setup ) {
	const line = quote && Array.isArray( quote.lines ) ? quote.lines.find( ( l ) => 'service' === l.key ) : null;
	if ( line ) {
		return line.amount;
	}
	return null === service.price_cents ? '' : money( service.price_cents, setup );
}

function Ticket( { business, service, picked, setup, price, quote, length, lengthText, day, slot, who, rows, moreRows, lines, open, onToggle } ) {
	const total = useCount( price || 0 );
	return (
		<aside className={ 'bkf-tk' + ( open ? ' open' : '' ) } aria-label={ sprintf( text( 'summary.your', /* translators: %s: business word, like service or client. */ __( 'Your %s', 'bookalia' ) ), term( 'booking' ) ) }>
			<div className="bkf-tkhead">
				<span className="bkf-dt">
					{ slot ? (
						<Fragment>
							<b>{ new Date( ( slot.date || day ) + 'T12:00:00' ).getDate() }</b>
							<small>{ new Date( ( slot.date || day ) + 'T12:00:00' ).toLocaleDateString( dateLocale(), { month: 'short' } ) }</small>
						</Fragment>
					) : (
						<b>?</b>
					) }
				</span>
				<div>
					<strong>{ slot ? new Date( ( slot.date || day ) + 'T12:00:00' ).toLocaleDateString( dateLocale(), { weekday: 'short' } ) + ', ' + ( slot.label || fm( slot.time ) ) : sprintf( text( 'summary.your', /* translators: %s: business word, like service or client. */ __( 'Your %s', 'bookalia' ) ), term( 'booking' ) ) }</strong>
					<span>{ business }</span>
				</div>
			</div>
			<div className="bkf-tkrows">
				{ ! service && ! rows.length && <p className="muted">{ text( 'summary.your_choices_show_here_as_you', __( 'Your choices show here as you pick them.', 'bookalia' ) ) }</p> }
				{ rows.map( ( r ) => (
					<div key={ r[ 0 ] } className="bkf-tkrow">
						<span>{ r[ 0 ] }</span>
						<b>{ r[ 1 ] }</b>
					</div>
				) ) }
				{ service && (
					<div className="bkf-tkrow">
						<span>{ service.name }</span>
						<b>{ serviceAmount( service, quote, setup ) }</b>
					</div>
				) }
				{ picked.map( ( x ) => (
					<div key={ x.id } className="bkf-tkrow">
						<span>{ x.qty > 1 ? x.name + ' × ' + x.qty : x.name }</span>
						<b>{ money( x.price_cents, setup ) }</b>
					</div>
				) ) }
				{ quote &&
					quote.lines
						.filter( ( l ) => 'item' !== l.kind )
						.map( ( l ) => (
							<div key={ l.key } className={ 'bkf-tkrow' + ( l.cents < 0 ? ' off' : '' ) }>
								<span>{ l.label }</span>
								<b>{ l.amount }</b>
							</div>
						) ) }
				{ lines.map( ( r ) => (
					<div key={ r[ 0 ] } className="bkf-tkrow neg">
						<span>{ r[ 0 ] }</span>
						<b>{ r[ 1 ] }</b>
					</div>
				) ) }
				{ service && (
					<div className="bkf-tkrow">
						<span>{ text( 'summary.length', __( 'Length', 'bookalia' ) ) }</span>
						<b>{ lengthText || fmtDur( length ) }</b>
					</div>
				) }
				{ service && 'business' !== service.place && (
					<div className="bkf-tkrow">
						<span>{ text( 'summary.where', __( 'Where', 'bookalia' ) ) }</span>
						<b>{ 'online' === service.place ? text( 'summary.online', __( 'Online', 'bookalia' ) ) : who.address.trim() || text( 'summary.at_your_address', __( 'At your address', 'bookalia' ) ) }</b>
					</div>
				) }
				{ moreRows.map( ( r ) => (
					<div key={ r[ 0 ] } className="bkf-tkrow">
						<span>{ r[ 0 ] }</span>
						<b>{ r[ 1 ] }</b>
					</div>
				) ) }
				{ who.first.trim() && (
					<div className="bkf-tkrow">
						<span>{ text( 'summary.name', __( 'Name', 'bookalia' ) ) }</span>
						<b>{ ( who.first + ' ' + who.last ).trim() }</b>
					</div>
				) }
			</div>
			<div className="bkf-perf"></div>
			<div className="bkf-tkbot">
				<span>{ text( 'summary.total', __( 'Total', 'bookalia' ) ) }</span>
				<span className="r">
					{ service && (
						<button type="button" className="bkf-tkopen" aria-expanded={ open } onClick={ onToggle }>
							{ open ? text( 'summary.hide', __( 'Hide', 'bookalia' ) ) : text( 'summary.details', __( 'Details', 'bookalia' ) ) }
						</button>
					) }
					<b>{ money( total, setup ) }</b>
				</span>
			</div>
		</aside>
	);
}

// Side text for a step from Customize: an optional title, description and help line.
function StepSide( { step } ) {
	const t = stepText( step );
	if ( ! t.title && ! t.desc && ! t.help ) {
		return null;
	}
	return (
		<div className="bkf-side" data-side={ step }>
			{ t.title && <b>{ t.title }</b> }
			{ t.desc && <p>{ t.desc }</p> }
			{ t.help && <small>{ t.help }</small> }
		</div>
	);
}

// A Book button that opens the booking page brings its category, day and "skip the summary" in
// the address. What is set on the form itself wins.
const withAddress = ( options, addr ) => {
	const out = Object.assign( {}, options );
	const category = addr.get( 'category' ) || '';
	if ( ! out.service && ! out.category && ! addr.get( 'service' ) && /^[1-9]\d*$/.test( category ) ) {
		out.category = parseInt( category, 10 );
		out.askedCategory = true;
	}
	if ( ! out.date && addr.get( 'bk_day' ) ) {
		out.date = addr.get( 'bk_day' );
	}
	if ( '1' === addr.get( 'bk_nosum' ) ) {
		out.hideSummary = true;
	}
	return out;
};

export default function Form( { options } ) {
	// Add-ons can read choices from the address (bookalia.form.options).
	const addr = new URLSearchParams( window.location.search );
	const opts = applyFilters( 'bookalia.form.options', withAddress( options || {}, addr ), addr );
	// The services tab's own filters, from a page builder or [bookalia_form only_*=""].
	// Add-ons can narrow by more (bookalia.form.formQuery).
	const formQuery = ( start ) => {
		const query = Object.assign( {}, start );
		[ 'cat_in', 'svc_in' ].forEach( ( key ) => {
			if ( Array.isArray( opts[ key ] ) && opts[ key ].length ) {
				query[ key ] = opts[ key ].join( ',' );
			}
		} );
		return applyFilters( 'bookalia.form.formQuery', query, opts );
	};
	// Steps to skip: page builder names and the form steps each one covers.
	const SKIP = applyFilters( 'bookalia.form.skipKeys', { service: [ 'service' ] } );
	const hidden = ( key ) => Array.isArray( opts.hide_steps ) && opts.hide_steps.indexOf( key ) >= 0;
	const skipKeys = ( Array.isArray( opts.hide_steps ) ? opts.hide_steps : [] ).reduce( ( list, key ) => list.concat( SKIP[ key ] || [ key ] ), [] );
	const [ setup, setSetup ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ at, setAt ] = useState( '' );
	// The furthest step reached. Every step up to it stays clickable while the ones before it are fine.
	const [ furthest, setFurthest ] = useState( '' );
	const [ cat, setCat ] = useState( 0 );
	const [ sub, setSub ] = useState( 0 );
	const [ q, setQ ] = useState( '' );
	const [ svc, setSvc ] = useState( 0 );
	const [ extras, setExtras ] = useState( [] );
	const [ qtys, setQtys ] = useState( {} ); // How many of an extra people can add more than once.
	const [ days, setDays ] = useState( null );
	const [ booked, setBooked ] = useState( {} ); // Taken times by day, to show greyed out.
	const [ month, setMonth ] = useState( '' );
	const [ nextFree, setNextFree ] = useState( null );
	const skips = useRef( 0 ); // Empty months skipped on their own; stops once someone picks a month.
	// One key per booking try. It is kept when the answer never came (timeout, no connection,
	// still saving), so pressing Book again returns the booking that was made, never a second one.
	const requestKey = useRef( '' );
	const [ again, setAgain ] = useState( 0 ); // Bump to load the free times again.
	const [ day, setDay ] = useState( '' );
	const [ time, setTime ] = useState( '' );
	const [ who, setWho ] = useState( { first: '', last: '', email: '', cc: phoneCode(), phone: '', note: '', address: '', consent: false, privacy: false, news: false, account: false, website: '' } );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	// Guests: a password when the shop asks for one, and an email code for new contacts.
	const [ guestPw, setGuestPw ] = useState( '' );
	const [ mailCode, setMailCode ] = useState( '' );
	const [ needCode, setNeedCode ] = useState( false );
	const [ done, setDone ] = useState( null );
	const [ card, setCard ] = useState( null );
	// Booking rules, "Guests confirm their email": the booking waits for the code.
	const [ check, setCheck ] = useState( null );
	const [ pay, setPay ] = useState( '' );
	const [ answers, setAnswers ] = useState( {} );
	const [ ext, setExt ] = useState( {} ); // Choices from steps an add-on adds.
	const [ bag, setBag ] = useState( {} ); // Add-on choices that do not change free times, like a gift card.
	const [ open, setOpen ] = useState( false );
	const top = useRef( null );
	const advance = useRef( () => {} );
	// The open step, for moves on that wait a moment: they only happen if nobody moved on already
	// (a quick Continue tap would otherwise move two steps and skip one).
	const atStep = useRef( '' );
	const later = () => {
		const from = atStep.current;
		window.setTimeout( () => {
			if ( atStep.current === from ) {
				advance.current();
			}
		}, 260 );
	};
	const wantTime = useRef( '' ); // A time brought by an add-on (a link back to an unfinished booking), picked once it is free.
	// A shared link with bk_lock=1 keeps the choices it brings (Share booking link).
	const lockedLink = '1' === new URLSearchParams( window.location.search ).get( 'bk_lock' );
	const [ lockSvc, setLockSvc ] = useState( false );
	// A Book button for one service loads only that service. The full list is fetched quietly
	// so "Change" can offer the others.
	const [ full, setFull ] = useState( null );

	// The service picked at the start: the only one, the one in the address, or the set one.
	const startService = ( s, fromAddress ) => {
		const asked = fromAddress ? parseInt( new URLSearchParams( window.location.search ).get( 'service' ) || '0', 10 ) : 0;
		const form = s.form || {};
		if ( 1 === s.services.length ) {
			return s.services[ 0 ].id;
		} else if ( asked && s.services.some( ( x ) => x.id === asked ) ) {
			return asked;
		} else if ( form.hide_service && s.services.some( ( x ) => x.id === form.default_service ) ) {
			return form.default_service;
		}
		return 0;
	};

	useEffect( () => {
		api( 'public/form', { query: formQuery( { service: opts.service, category: opts.category } ) } )
			// A category in the address that has nothing to book (or is not ours) shows everything.
			.then( ( s ) => ( opts.askedCategory && ! s.services.length ? api( 'public/form', { query: formQuery( {} ) } ) : s ) )
			.then( ( s ) => {
				setSetup( s );
				setMonth( s.today.slice( 0, 7 ) );
				const form = s.form || {};
				const first = startService( s, true );
				setSvc( first );
				// A rebook link can pick extras too, with ?extras=1,2 in the address.
				const askedExtras = ( addr.get( 'extras' ) || '' ).split( ',' ).map( ( x ) => parseInt( x, 10 ) ).filter( ( x ) => x > 0 );
				const firstSvc = s.services.find( ( x ) => x.id === first );
				if ( firstSvc && askedExtras.length ) {
					setExtras( askedExtras.filter( ( x ) => firstSvc.extra_ids.indexOf( x ) >= 0 ) );
				}
				const fromLink = parseInt( new URLSearchParams( window.location.search ).get( 'service' ) || '0', 10 );
				if ( lockedLink && fromLink && s.services.some( ( x ) => x.id === fromLink ) ) {
					setLockSvc( true );
				}
				if ( opts.service && 1 === s.services.length && ! lockedLink && ! form.hide_service ) {
					api( 'public/form', { query: formQuery( { category: opts.category } ) } )
						.then( ( all ) => {
							if ( all && all.services && all.services.length > 1 && all.services.some( ( x ) => x.id === s.services[ 0 ].id ) ) {
								setFull( all );
							}
						} )
						.catch( () => {} );
				}
				// The booking popup can bring extras and a day from the Book button.
				// Not while the service step is hidden: the person must see the extras they pay for.
				const wanted = skipKeys.indexOf( 'service' ) >= 0 ? [] : ( Array.isArray( opts.extras ) ? opts.extras : [] ).filter( ( id ) => s.extras.some( ( x ) => x.id === id ) );
				if ( wanted.length ) {
					setExtras( wanted );
				}
				if ( 'string' === typeof opts.date && /^\d{4}-\d{2}-\d{2}$/.test( opts.date ) && opts.date >= s.today && opts.date <= s.latest ) {
					setMonth( opts.date.slice( 0, 7 ) );
					setDay( opts.date );
				}
				// Add-ons can start with their own choices from the Book button (bookalia.form.startExt).
				const startExt = applyFilters( 'bookalia.form.startExt', {}, s, opts ) || {};
				if ( Object.keys( startExt ).length ) {
					setExt( ( e ) => Object.assign( {}, startExt, e ) );
				}
				// Add-ons can fill in choices and details (bookalia.form.prefill). Nothing is sent by itself.
				const pre = applyFilters( 'bookalia.form.prefill', null, s, opts ) || {};
				if ( pre.service && ! opts.service && s.services.some( ( x ) => x.id === pre.service ) ) {
					setSvc( pre.service );
				}
				if ( pre.ext ) {
					setExt( ( e ) => Object.assign( {}, e, pre.ext ) );
				}
				if ( pre.date && pre.date >= s.today && pre.date <= s.latest ) {
					setMonth( pre.date.slice( 0, 7 ) );
					setDay( pre.date );
					wantTime.current = pre.time || '';
				}
				if ( pre.who ) {
					setWho( ( w ) => Object.assign( {}, w, pre.who ) );
				}
			} )
			.catch( ( e ) => setLoadError( e.message ) );
		// A signed in customer does not type their details again.
		if ( front().signedIn ) {
			api( 'portal/me', { auth: true } )
				.then( ( m ) =>
					setWho( ( w ) =>
						Object.assign( {}, w, {
							first: m.customer.first_name || '',
							last: m.customer.last_name || '',
							email: m.customer.email || '',
							phone: m.customer.phone || '',
							cc: m.customer.phone_code || w.cc,
						} )
					)
				)
				.catch( () => {} );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const [ quote, setQuote ] = useState( null );
	// Add-ons put their own choices and helpers on ctx (bookalia.form.context). It runs at the
	// start, once the service is known, and when everything is known.
	const withAddOns = ( stage ) => applyFilters( 'bookalia.form.context', ctx, stage );
	const ctx = {
		setup,
		ext,
		quote,
		setExt: ( patch ) => setExt( ( e ) => Object.assign( {}, e, patch ) ),
		bag,
		setBag: ( patch ) => setBag( ( b ) => Object.assign( {}, b, patch ) ),
		// Add-ons can add an extra the service offers (an add-on's suggestions).
		addExtra: ( id ) => setExtras( ( list ) => ( list.indexOf( id ) >= 0 ? list : list.concat( [ id ] ) ) ),
		next: later,
		// What the Book button or popup asked for (the service and what add-ons read), for add-ons.
		opts: opts || {},
		Search,
		// The search text of the open step, and the form's own helpers, for steps add-ons draw.
		search: { q, setQ },
		ui: { text, niceDay, fm, initials, hit, Bolt },
		lockedLink,
		// Start the day and time again, after a choice that changes who or what is free.
		clearTime: () => {
			setDay( '' );
			setTime( '' );
		},
		// The address field (with GeoNames place suggestions when on), for add-ons like an add-on's rides.
		AddressField,
		signedIn: !! front().signedIn,
		// An add-on fills in a customer's usual choices with these.
		choose: {
			service: setSvc,
			extras: setExtras,
			note: ( text ) => setWho( ( w ) => ( w.note ? w : Object.assign( {}, w, { note: text } ) ) ),
		},
	};
	withAddOns( 'start' );
	// Add-ons can narrow the services.
	const allOffered = setup ? applyFilters( 'bookalia.form.services', setup.services, ctx ) : [];
	// A locked shared link offers only its own service.
	const offered = lockSvc && svc ? allOffered.filter( ( x ) => x.id === svc ) : allOffered;
	// The last day people can book. An add-on moves it for members who may book further ahead.
	const latest = setup ? String( applyFilters( 'bookalia.form.latest', setup.latest, ctx ) ) : '';
	const service = offered.find( ( s ) => s.id === svc ) || null;
	// Settings, Booking form and portal can turn off extras and prices on the cards.
	const formOn = ( k ) => ! setup || ! setup.form || false !== setup.form[ k ];
	const extrasFor = ( s ) => ( formOn( 'show_extras' ) ? setup.extras.filter( ( x ) => s.extra_ids.indexOf( x.id ) >= 0 ) : [] );
	// "Extras" can be skipped by the page builder: then no extras are offered.
	const svcExtras = setup && service && ! hidden( 'extras' ) ? extrasFor( service ) : [];
	// An extra with an amount (like 3 rooms) costs and takes that many times. Add-ons can change
	// the price with bookalia.form.extraCents.
	const picked = svcExtras
		.filter( ( x ) => extras.indexOf( x.id ) >= 0 )
		.map( ( x ) => {
			const qty = Math.max( x.min_qty || 1, Math.min( x.max_qty || 1, qtys[ x.id ] || 1 ) );
			return Object.assign( {}, x, { qty, unit_cents: x.price_cents, price_cents: applyFilters( 'bookalia.form.extraCents', x.price_cents * qty, x, qty, setup ), duration_min: x.duration_min * qty } );
		} );
	ctx.service = service;
	withAddOns( 'service' );
	// With an add-on (fees, coupons, tax) the server adds up the booking. An add-on adds codes with bookalia.form.quoteData.
	// Add-on choices sent with the booking (like a package visit) go into the quote too.
	// The way to pay picked so far, so add-ons can price it (an add-on's pay online discount).
	// An add-on adds ways to pay for signed in people, like "Pay on account" for company members.
	const payList = setup ? applyFilters( 'bookalia.form.payMethods', ( setup.payments && setup.payments.methods ) || [], ctx ) : [];
	Object.assign( ctx, { service, picked, who, method: pay && payList.some( ( m ) => m.key === pay ) ? pay : ( payList[ 0 ] && payList[ 0 ].key ) || 'shop' } );
	const quoteData = setup && setup.quote && service ? applyFilters( 'bookalia.form.quoteData', applyFilters( 'bookalia.form.bookingData', { service_id: service.id, extras: picked.map( extraOut ), date: day, time, email: who.email.trim() }, ctx, 'quote' ), ctx ) : null;
	const quoteKey = quoteData ? JSON.stringify( quoteData ) : '';
	useEffect( () => {
		if ( ! quoteKey ) {
			setQuote( null );
			return undefined;
		}
		let live = true;
		const ask = () => api( 'public/quote', { method: 'POST', data: JSON.parse( quoteKey ) } );
		const t = window.setTimeout( () => {
			ask()
				// A time picked very soon after the page opened (a kept or prefilled time) can meet
				// the spam trap's "too fast" answer: ask once more when a person could have sent it.
				.catch( ( e ) =>
					e && 'bookalia_try_again' === e.code && live
						? new Promise( ( ok ) => window.setTimeout( ok, Math.max( 300, 1700 - ( window.performance ? window.performance.now() : 0 ) ) ) ).then( ask )
						: Promise.reject( e )
				)
				.then( ( q ) => live && setQuote( q ) )
				.catch( () => live && setQuote( null ) );
		}, 300 );
		return () => {
			live = false;
			window.clearTimeout( t );
		};
	}, [ quoteKey ] );
	const form = ( setup && setup.form ) || {};
	// Settings, Booking form can show lengths in minutes only, like "90 min".
	const dur = ( m ) => ( form.dur_minutes ? sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), m ) : fmtDur( m ) );

	// What add-ons put into the free times query (like a length). Only a change
	// here can change who is free. Other add-on fields (a code, a source, a tip) keep the time.
	const timesKey = JSON.stringify( applyFilters( 'bookalia.form.timesQuery', {}, ctx, 'times' ) );
	const nextKey = JSON.stringify( applyFilters( 'bookalia.form.timesQuery', {}, ctx, 'next' ) );

	// Another place or length can change what is free, so start the time again.
	useEffect( () => {
		setTime( '' );
	}, [ timesKey ] );

	// Free days and times in the month on show.
	useEffect( () => {
		if ( ! setup || ! service || ! month ) {
			return;
		}
		const [ monthStart, monthEnd ] = monthEnds( month );
		const from = monthStart < setup.today ? setup.today : monthStart;
		const to = monthEnd > latest ? latest : monthEnd;
		if ( from > to ) {
			setDays( {} );
			return;
		}
		const query = applyFilters( 'bookalia.form.timesQuery', { service: service.id, from, to, extras: extraList( picked ) }, ctx, 'times' );
		// Taken times come too when the owner shows them greyed out.
		if ( setup.form && setup.form.slot_booked ) {
			query.booked = 1;
		}
		let live = true;
		setDays( null );
		api( 'availability', { query } )
			.then( ( d ) => {
				if ( ! live ) {
					return;
				}
				const map = {};
				const taken = {};
				d.days.forEach( ( x ) => {
					map[ x.date ] = x.times;
					taken[ x.date ] = x.booked || [];
				} );
				setBooked( taken );
				const first = d.days.find( ( x ) => x.times.length );
				if ( ! first && skips.current < SKIP_EMPTY_MONTHS && monthEnd < latest ) {
					skips.current++;
					setMonth( addMonths( month, 1 ) );
					return;
				}
				setDays( map );
				setDay( ( cur ) => ( cur && map[ cur ] && map[ cur ].length ? cur : first ? first.date : '' ) );
			} )
			.catch( ( e ) => {
				if ( live ) {
					setDays( {} );
					setError( e.message );
				}
			} );
		return () => {
			live = false;
		};
	}, [ setup, svc, month, again, extras.join( ',' ) + JSON.stringify( qtys ), timesKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// The next free time, looking months ahead.
	useEffect( () => {
		if ( ! setup || ! service ) {
			setNextFree( null );
			return;
		}
		const query = applyFilters( 'bookalia.form.timesQuery', { service: service.id, extras: extraList( picked ) }, ctx, 'next' );
		delete query.from;
		delete query.to;
		let live = true;
		api( 'availability/next', { query } )
			.then( ( d ) => live && setNextFree( d ) )
			.catch( () => live && setNextFree( null ) );
		return () => {
			live = false;
		};
	}, [ setup, svc, again, extras.join( ',' ) + JSON.stringify( qtys ), nextKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Pick the brought time once the free times of its day are in, if it is still free.
	useEffect( () => {
		const list = days && day ? days[ day ] || [] : [];
		if ( wantTime.current && list.some( ( t ) => t.time === wantTime.current ) ) {
			setTime( wantTime.current );
			wantTime.current = '';
		}
	}, [ days, day ] );

	if ( loadError ) {
		return <div className="bkf-err">{ loadError }</div>;
	}
	if ( ! setup ) {
		return <p className="bkf-loading">{ text( 'form.loading_the_booking_form', __( 'Loading the booking form…', 'bookalia' ) ) }</p>;
	}
	if ( ! setup.services.length ) {
		return <div className="bkf-card">{ text( 'errors.there_is_nothing_to_book_online', __( 'There is nothing to book online right now. Please contact us.', 'bookalia' ) ) }</div>;
	}

	const listed = service && null !== service.price_cents ? service.price_cents + picked.reduce( ( t, x ) => t + x.price_cents, 0 ) : null;
	const price = quote && null !== listed ? quote.total_cents : listed;
	const length = service ? service.duration_min + picked.reduce( ( t, x ) => t + x.duration_min, 0 ) : 0;
	const times = days && day ? days[ day ] || [] : [];
	const zone = visitorZone( setup.timezone );
	// An add-on can book a day and a part of the day instead of an exact time.
	const slot = applyFilters( 'bookalia.form.slot', times.find( ( t ) => t.time === time ), Object.assign( ctx, { day, time } ) );
	// What add-ons need to know about the choices so far.
	Object.assign( ctx, {
		service,
		picked,
		price,
		nextFree,
		day,
		time,
		slot,
		who,
		length,
		error,
		busy,
		answers,
		setWho: ( patch ) => setWho( ( w ) => Object.assign( {}, w, patch ) ),
		// Add-ons can switch the chosen service (an add-on offers a patch test first).
		pickService: ( id ) => {
			setSvc( id );
			setExtras( [] );
			setTime( '' );
		},
		// Start a new choice from the first step and keep the details and add-on choices (an add-on's cart).
		restart: () => {
			setSvc( startService( setup, false ) );
			setExtras( [] );
			setTime( '' );
			setDay( '' );
			setError( '' );
			setAt( '' );
			setFurthest( '' );
			setAgain( again + 1 );
			window.setTimeout( () => top.current && top.current.scrollIntoView && top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } ), 50 );
		},
	} );
	withAddOns( 'ready' );
	// Add-ons can ask some questions only for some services or genders, or after another answer.
	const asked = setup ? applyFilters( 'bookalia.form.fields', setup.fields || [], Object.assign( { flow: 'booking' }, ctx ) ).filter( ( f ) => applyFilters( 'bookalia.form.fieldShown', true, f, answers, ctx ) ) : [];
	// Lines that change the total, like a package visit: [ label, amount text, cents ].
	// A line the server already added up (in the quote) is not counted twice.
	const lines = service ? applyFilters( 'bookalia.form.ticketLines', [], ctx ).filter( ( l ) => ! ( quote && quote.lines.some( ( q ) => q.label === l[ 0 ] ) ) ) : [];
	const due = null === price ? null : Math.max( 0, price + lines.reduce( ( t, l ) => t + ( l[ 2 ] || 0 ), 0 ) );
	const methods = payList.length ? payList : [ { key: 'shop', label: text( 'summary.pay_at_the_shop', __( 'Pay at the shop', 'bookalia' ) ) } ];
	const showPay = price > 0 && methods.some( ( m ) => 'shop' !== m.key );
	// What is taken now, from the server's quote.
	const dueNow = null !== due && quote && 'number' === typeof quote.due_now_cents && quote.due_now_cents < quote.total_cents ? Math.min( due, quote.due_now_cents ) : due;
	const method = pay && methods.some( ( m ) => m.key === pay ) ? pay : methods[ 0 ].key;
	const hideService = ( 1 === setup.services.length && ! svcExtras.length ) || ( form.hide_service && !! service ) || ( lockSvc && !! service && ! svcExtras.length );

	const serviceValue = service ? service.name + ( picked.length ? ' + ' + sprintf( /* translators: %d: extras. */ _n( '%d extra', '%d extras', picked.length, 'bookalia' ), picked.length ) : '' ) : '';
	const core = [
		...( hideService ? [] : [ { key: 'service', title: sprintf( text( 'form.pick_a', /* translators: %s: business word, like service or client. */ __( 'Pick a %s', 'bookalia' ) ), term( 'service' ) ), value: serviceValue } ] ),
		{ key: 'time', title: text( 'form.pick_a_time', __( 'Pick a time', 'bookalia' ) ), value: slot ? niceDay( day ) + ', ' + fm( time ) : '' },
		{ key: 'details', title: text( 'form.your_details', __( 'Your details', 'bookalia' ) ), value: ( who.first + ' ' + who.last ).trim() },
		...( showPay ? [ { key: 'pay', title: text( 'summary.how_to_pay', __( 'How to pay', 'bookalia' ) ), value: '' } ] : [] ),
	];
	// Steps the page builder skips go only when they can fill themselves (one choice, a default,
	// or nothing to answer). Otherwise they stay, so the booking can still be made.
	const fills = ( st ) => {
		if ( 'service' === st.key ) {
			return !! service;
		}
		// The time, the person's details and how to pay are never skipped unless already filled:
		// the person must always see what they book and say who they are.
		if ( 'time' === st.key ) {
			return !! ( day && time );
		}
		if ( 'details' === st.key ) {
			return !! ( who.first && ( who.email || who.phone ) );
		}
		if ( 'pay' === st.key ) {
			return !! pay;
		}
		return st.check ? '' === st.check( ctx ) : true;
	};
	const steps = orderSteps( applyFilters( 'bookalia.form.steps', core, ctx ), form.step_order ).filter( ( st ) => ! ( skipKeys.indexOf( st.key ) >= 0 && fills( st ) ) );
	const idx = Math.max( 0, steps.findIndex( ( s ) => s.key === at ) );
	const step = steps[ idx ];
	const last = idx === steps.length - 1;
	const askPw = !! loginWays().needPassword && ! front().signedIn;

	// What a step still needs, or '' when it is fine. Works for any step, open or not.
	const problemFor = ( st ) => {
		if ( ! st ) {
			return '';
		}
		if ( st.check ) {
			return st.check( ctx );
		}
		const step = st; // eslint-disable-line no-shadow
		const last = st === steps[ steps.length - 1 ]; // eslint-disable-line no-shadow
		if ( 'service' === step.key && ! service ) {
			return sprintf( text( 'form.pick_a', /* translators: %s: business word, like service or client. */ __( 'Pick a %s', 'bookalia' ) ), term( 'service' ) );
		}
		if ( 'time' === step.key && ! slot ) {
			return text( 'errors.pick_a_day_and_a_time', __( 'Pick a day and a time', 'bookalia' ) );
		}
		if ( 'details' === step.key ) {
			if ( ! who.first.trim() ) {
				return text( 'errors.add_your_first_name', __( 'Add your first name', 'bookalia' ) );
			}
			if ( ! emailOk( who.email.trim() ) ) {
				return text( 'errors.add_a_valid_email_your_confirmation', __( 'Add a valid email. Your confirmation goes there.', 'bookalia' ) );
			}
			if ( prefs().phoneCheck && who.phone.replace( /\D/g, '' ).length < 8 ) {
				return text( 'errors.add_a_valid_mobile_number', __( 'Add a valid mobile number.', 'bookalia' ) );
			}
			if ( service && 'customer' === service.place && ! who.address.trim() ) {
				return text( 'errors.add_the_address_where_we_come', __( 'Add the address where we come to you', 'bookalia' ) );
			}
			const extra = applyFilters( 'bookalia.form.detailsCheck', '', ctx );
			if ( extra ) {
				return extra;
			}
			const missing = asked.find( ( f ) => f.required && isEmptyAnswer( f, answers[ f.id ] ) );
			if ( missing ) {
				return sprintf( text( 'errors.please_answer', /* translators: %s: question. */ __( 'Please answer: %s', 'bookalia' ) ), missing.label );
			}
			if ( setup.policy.accept && ! who.consent ) {
				return text( 'errors.please_agree_to_the_booking_policy', __( 'Please agree to the booking policy', 'bookalia' ) );
			}
			if ( setup.privacy && setup.privacy.box && ! who.privacy ) {
				return text( 'errors.please_agree_to_the_privacy_policy', __( 'Please agree to the privacy policy', 'bookalia' ) );
			}
		}
		if ( last && askPw && guestPw.length < 8 ) {
			return __( 'Choose a password with at least 8 characters.', 'bookalia' );
		}
		return '';
	};
	const problem = () => problemFor( step );
	// Up to the furthest step reached, steps stay clickable. The first one that is no longer fine
	// (a new service cleared the time, say) "needs a look", and nothing after it opens yet.
	const reach = Math.max( idx, steps.findIndex( ( s ) => s.key === furthest ) );
	// The open step counts too: while it still needs something, the steps after it wait.
	const bad = steps.map( ( st, i ) => i <= reach && !! problemFor( st ) );
	const firstBad = bad.indexOf( true );
	const stateOf = ( i ) => {
		if ( i === idx ) {
			return 'open';
		}
		// Earlier steps always open again; one that needs something shows "Needs a look".
		if ( i < idx ) {
			return bad[ i ] ? 'fix' : 'done';
		}
		if ( i > reach || ( firstBad >= 0 && firstBad < i ) ) {
			return 'wait';
		}
		return bad[ i ] ? 'fix' : 'done';
	};

	const show = ( key ) => {
		setError( '' );
		setQ( '' );
		setAt( key );
		if ( steps.findIndex( ( s ) => s.key === key ) > reach ) {
			setFurthest( key );
		}
		window.setTimeout( () => {
			const el = top.current && top.current.querySelector( '[data-step="' + key + '"]' );
			if ( el && el.scrollIntoView ) {
				el.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
			}
		}, 280 );
	};

	const newKey = () => {
		const r = window.crypto && window.crypto.getRandomValues ? Array.from( window.crypto.getRandomValues( new Uint32Array( 4 ) ) ).map( ( n ) => n.toString( 16 ) ).join( '' ) : String( Date.now() ) + Math.random().toString( 16 ).slice( 2 );
		return ( 'bk' + r ).slice( 0, 40 );
	};
	const unclear = ( e ) => [ 'timeout', 'network', 'bookalia_saving' ].indexOf( e && e.code ) >= 0 || ( e && e.status >= 500 );

	const submit = () => {
		// The chosen time can drop out of the list when a later step changes the free times
		// (another item in the cart, booking for someone else). Ask again instead of failing.
		if ( ! service || ! slot ) {
			setTime( '' );
			setAt( service ? 'time' : 'service' );
			setError( text( 'errors.time_gone', __( 'That time is no longer free. Please pick another time.', 'bookalia' ) ) );
			return;
		}
		setBusy( true );
		setError( '' );
		try {
			send();
		} catch ( e ) {
			// Never leave the form stuck on "Booking…".
			setBusy( false );
			setError( text( 'errors.something_went_wrong_please_try_again', __( 'Something went wrong. Please try again.', 'bookalia' ) ) );
		}
	};

	const send = () => {
		if ( ! requestKey.current ) {
			requestKey.current = newKey();
		}
		const data = applyFilters(
			'bookalia.form.bookingData',
			{
				service_id: service.id,
				extras: picked.map( extraOut ),
				date: day,
				time,
				first_name: who.first,
				last_name: who.last,
				email: who.email.trim(),
				phone_code: who.cc,
				phone: who.phone,
				note: who.note,
				address: service && 'customer' === service.place ? who.address.trim() : '',
				consent: who.consent,
				privacy: who.privacy,
				news: who.news,
				make_account: loginWays().accountAsk && ! front().signedIn ? who.account : undefined,
				website: who.website,
				pay_method: showPay ? method : 'shop',
				answers,
				password: askPw ? guestPw : undefined,
				email_code: needCode ? mailCode.trim() : undefined,
				request_key: requestKey.current,
			},
			ctx,
			'book'
		);
		// Signed in people send their login, so add-ons can use what is on their account.
		// While the first try is still being saved, ask again a few times before saying so.
		const post = ( tries ) =>
			api( 'public/bookings', { method: 'POST', data, auth: !! front().signedIn } ).catch( ( e ) => {
				if ( 'bookalia_saving' === e.code && tries > 0 ) {
					return new Promise( ( resolve ) => window.setTimeout( resolve, 3000 ) ).then( () => post( tries - 1 ) );
				}
				throw e;
			} );
		post( 5 )
			.then( ( b ) => {
				requestKey.current = '';
				if ( b.email_check && 'email_wait' === b.status ) {
					setCheck( b );
					if ( top.current && top.current.scrollIntoView ) {
						top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					}
					return;
				}
				finish( b );
			} )
			.catch( ( e ) => {
				// A clear "no" from the server starts a new try; an unclear answer keeps the key.
				if ( ! unclear( e ) ) {
					requestKey.current = '';
				}
				setError( e.message );
				if ( e.fields && e.fields.email_code ) {
					setNeedCode( true );
				}
				if ( 'bookalia_time_taken' === e.code ) {
					setTime( '' );
					setAgain( again + 1 );
					setAt( 'time' );
				}
			} )
			.finally( () => setBusy( false ) );
	};

	// After booking (or after the email check): pay, or show the slip.
	const finish = ( b ) => {
		if ( b.card ) {
			// Stripe's card form, right here in the form.
			setCard( b.card );
			if ( top.current && top.current.scrollIntoView ) {
				top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
			return;
		}
		if ( b.checkout_url ) {
			window.location.href = b.checkout_url;
			return;
		}
		if ( b.signed_in ) {
			// Signed in after booking: the account links on the page now work.
			window.bookaliaFront = Object.assign( {}, front(), { signedIn: true } );
		}
		setNeedCode( false );
		setMailCode( '' );
		// Settings, Booking form can send people to a page of the owner's own.
		const after = front().after || {};
		if ( after.done ) {
			window.location.href = withCode( after.done, b.code );
			return;
		}
		setDone( b );
		if ( top.current && top.current.scrollIntoView ) {
			top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	};

	const next = () => {
		const p = problem();
		if ( p ) {
			setError( p );
			return;
		}
		if ( last ) {
			submit();
			return;
		}
		show( steps[ idx + 1 ].key );
	};
	advance.current = next;
	atStep.current = step ? step.key : '';

	// "Book something else": a fresh form that keeps the customer's details.
	const bookAgain = () => {
		setDone( null );
		setSvc( startService( setup, false ) );
		setExtras( [] );
		setTime( '' );
		setDay( '' );
		setAnswers( {} );
		setError( '' );
		setAt( '' );
		setFurthest( '' );
		setAgain( again + 1 );
		window.setTimeout( () => top.current && top.current.scrollIntoView && top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } ), 50 );
	};

	if ( card ) {
		return (
			<div className="bkf-book" ref={ top }>
				<CardForm cfg={ card } />
			</div>
		);
	}
	if ( check ) {
		return (
			<div className="bkf-book" ref={ top }>
				<EmailCheck
					b={ check }
					onDone={ ( fresh ) => {
						setCheck( null );
						if ( fresh.pay_error ) {
							setError( fresh.pay_error );
						}
						finish( fresh );
					} }
					onChange={ () => {
						// Back to the details, to type another email. The held time was let go.
						setCheck( null );
						setAt( 'details' );
					} }
				/>
			</div>
		);
	}
	if ( done ) {
		return <Done b={ done } setup={ setup } refEl={ top } onAgain={ bookAgain } />;
	}

	// Main categories, and subcategories under them (one level). Older data has no list: build it from the services.
	const cats = [];
	if ( Array.isArray( setup.categories ) && setup.categories.length ) {
		setup.categories.forEach( ( c ) => cats.push( { id: c.id, name: c.name, description: c.description || '', parent: c.parent_id || 0 } ) );
	} else {
		offered.forEach( ( s ) => {
			if ( s.category_id && ! cats.some( ( c ) => c.id === s.category_id ) ) {
				cats.push( { id: s.category_id, name: s.category, parent: 0 } );
			}
		} );
	}
	const parentOf = {};
	cats.forEach( ( c ) => ( parentOf[ c.id ] = c.parent ) );
	const mainOf = ( id ) => parentOf[ id ] || id;
	const hasSvc = ( c ) => offered.some( ( s ) => s.category_id === c.id || ( ! c.parent && mainOf( s.category_id ) === c.id ) );
	const mains = cats.filter( ( c ) => ! c.parent && hasSvc( c ) );
	const openMain = cat || ( 1 === mains.length ? mains[ 0 ].id : 0 );
	const subs = openMain ? cats.filter( ( c ) => c.parent === openMain && hasSvc( c ) ) : [];
	const inCat = ( s ) => {
		if ( sub ) {
			return s.category_id === sub;
		}
		return ! cat || s.category_id === cat || mainOf( s.category_id ) === cat;
	};

	const actions = (
		<Fragment>
			{ last && askPw && (
				<div className="bkf-field">
					<label htmlFor="bkf-guest-pw">{ __( 'Choose a password', 'bookalia' ) }</label>
					<input id="bkf-guest-pw" className="bkf-in" type="password" minLength="8" autoComplete="new-password" value={ guestPw } onChange={ ( e ) => setGuestPw( e.target.value ) } />
					<span className="muted">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'At least 8 characters. You use it to see, move and cancel your %s.', 'bookalia' ), term( 'booking', 'plural' ) ) }</span>
				</div>
			) }
			{ last && needCode && (
				<div className="bkf-field">
					<label htmlFor="bkf-mail-code">{ __( 'Code from your email', 'bookalia' ) }</label>
					<input id="bkf-mail-code" className="bkf-in" type="text" inputMode="numeric" autoComplete="one-time-code" maxLength="6" dir="ltr" value={ mailCode } onChange={ ( e ) => setMailCode( e.target.value ) } />
				</div>
			) }
			{ last && applyFilters( 'bookalia.form.beforeActions', null, ctx ) }
			{ last && applyFilters( 'bookalia.form.beforeSubmit', [], ctx ) }
			{ error && (
				<div className="bkf-err" role="alert">
					{ error }
				</div>
			) }
			<button type="button" className="bkf-go" onClick={ next } disabled={ busy && last }>
				{ ! last && text( 'form.continue', __( 'Continue', 'bookalia' ) ) }
				{ last && ( busy ? text( 'summary.booking', __( 'Booking…', 'bookalia' ) ) : 'shop' !== method && showPay ? ( due > 0 ? sprintf( text( 'summary.pay_now', /* translators: %s: amount. */ __( 'Pay %s now', 'bookalia' ) ), money( dueNow, setup ) ) : text( 'summary.book_now', __( 'Book now', 'bookalia' ) ) ) : text( 'summary.book_now', __( 'Book now', 'bookalia' ) ) ) }
			</button>
		</Fragment>
	);

	// Closed steps stay in the page (they fold), so only the open step gets the buttons and the
	// add-ons before them; otherwise they show twice once the last step is open.
	const here = ( key ) => ( step && step.key === key ? actions : null );

	const bodyService = () => {
		const shown = offered.filter( ( s ) => inCat( s ) && ( hit( q, s.name ) || hit( q, s.description ) ) );
		// The owner's few words about the open category.
		const about = ( cats.find( ( c ) => c.id === ( sub || openMain ) ) || {} ).description;
		return (
			<Fragment>
				{ applyFilters( 'bookalia.form.serviceTop', null, ctx ) }
				{ false !== form.show_search && <Search id="bkf-q-service" label={ sprintf( text( 'form.search', /* translators: %s: business word, like service or client. */ __( 'Search %s', 'bookalia' ) ), term( 'service', 'plural' ) ) } value={ q } onChange={ setQ } /> }
				{ mains.length > 1 && (
					<div className="bkf-chips scroll" role="group" aria-label={ text( 'form.categories', __( 'Categories', 'bookalia' ) ) }>
						{ [ { id: 0, name: text( 'form.all', __( 'All', 'bookalia' ) ) } ].concat( mains ).map( ( c ) => (
							<button
								key={ c.id }
								type="button"
								className={ 'bkf-chip' + ( cat === c.id ? ' on' : '' ) }
								aria-pressed={ cat === c.id }
								onClick={ () => {
									setCat( c.id );
									setSub( 0 );
								} }
							>
								{ c.name }
								{ form.cat_count && <span className="bkf-chipn">{ c.id ? offered.filter( ( s ) => mainOf( s.category_id ) === c.id ).length : offered.length }</span> }
							</button>
						) ) }
					</div>
				) }
				{ subs.length > 0 && (
					<div className="bkf-chips bkf-subchips scroll" role="group" aria-label={ text( 'form.subcategories', __( 'Subcategories', 'bookalia' ) ) }>
						{ [ { id: 0, name: text( 'form.all', __( 'All', 'bookalia' ) ) } ].concat( subs ).map( ( c ) => (
							<button
								key={ c.id }
								type="button"
								className={ 'bkf-chip' + ( sub === c.id ? ' on' : '' ) }
								aria-pressed={ sub === c.id }
								onClick={ () => {
									setCat( openMain );
									setSub( c.id );
								} }
							>
								{ c.name }
								{ form.cat_count && <span className="bkf-chipn">{ c.id ? offered.filter( ( s ) => s.category_id === c.id ).length : offered.filter( ( s ) => mainOf( s.category_id ) === openMain ).length }</span> }
							</button>
						) ) }
					</div>
				) }
				{ about && <p className="muted bkf-catd">{ about }</p> }
				<div className="bkf-svcs">
					{ ! shown.length && <p className="bkf-none">{ text( 'form.no_services_match_try_another_word', __( 'No services match. Try another word.', 'bookalia' ) ) }</p> }
					{ shown.map( ( s ) => (
						<button
							key={ s.id }
							type="button"
							className="bkf-svc"
							aria-pressed={ svc === s.id }
							onClick={ () => {
								const list = extrasFor( s );
								// Picking the same service again keeps the day: the free times are not loaded again.
								if ( svc !== s.id ) {
									setDay( '' );
									setTime( '' );
								}
								// Add-ons can start their own choices again with the new service.
								const fresh = applyFilters( 'bookalia.form.serviceExt', null, s, ctx );
								if ( fresh ) {
									setExt( ( e ) => Object.assign( {}, e, fresh ) );
								}
								setSvc( s.id );
								setExtras( [] );
								setError( '' );
								if ( ! list.length ) {
									later();
								}
							} }
						>
							<span className="bkf-tick">
								<Check />
							</span>
							<span className="bkf-sb">
								<b>{ s.name }</b>
								{ applyFilters( 'bookalia.form.serviceBadge', null, s, ctx ) }
								{ s.description && <small>{ s.description.length > 90 ? s.description.slice( 0, 88 ).trimEnd() + '…' : s.description }</small> }
								<span className="bkf-meta">
									<span>
										{ dur( s.duration_min ) }
										{ 'online' === s.place ? ' · ' + text( 'form.online', __( 'Online', 'bookalia' ) ) : '' }
										{ 'customer' === s.place ? ' · ' + text( 'form.we_come_to_you', __( 'We come to you', 'bookalia' ) ) : '' }
									</span>
									{ formOn( 'show_prices' ) && <strong>{ s.price_range || ( null === s.price_cents ? text( 'form.ask_us', __( 'Price on request', 'bookalia' ) ) : s.price_cents ? money( s.price_cents, setup ) : text( 'form.free', __( 'Free', 'bookalia' ) ) ) }</strong> }
								</span>
							</span>
						</button>
					) ) }
				</div>
				{ service && svcExtras.length > 0 && (
					<div className="bkf-extras bkf-rise">
						<div className="bkf-flab">{ text( 'form.add_something_extra', __( 'Add something extra', 'bookalia' ) ) }</div>
						{ svcExtras.map( ( x ) => {
							const on = extras.indexOf( x.id ) >= 0;
							const priceText = applyFilters( 'bookalia.form.extraPrice', '+' + money( x.price_cents, setup ), x, setup );
							if ( ( x.max_qty || 1 ) > 1 ) {
								const least = x.min_qty || 1;
								const n = on ? Math.max( least, Math.min( x.max_qty, qtys[ x.id ] || least ) ) : 0;
								const setN = ( v ) => {
									// The first press adds the least they can add, one less than that takes the extra out.
									const next = v < least ? ( v > n ? least : 0 ) : Math.min( x.max_qty, v );
									setQtys( Object.assign( {}, qtys, { [ x.id ]: Math.max( least, next ) } ) );
									setExtras( next > 0 ? ( on ? extras : extras.concat( [ x.id ] ) ) : extras.filter( ( e ) => e !== x.id ) );
									setTime( '' );
								};
								return (
									<div key={ x.id } className={ 'bkf-ex bkf-exq' + ( n ? ' on' : '' ) }>
										<span className="n">
											{ x.name }
											{ x.description && <small>{ x.description }</small> }
											<em>{ priceText + ( x.duration_min ? ' · ' + dur( x.duration_min ) : '' ) }</em>
										</span>
										<span className="bkf-qty" role="group" aria-label={ x.name }>
											<button type="button" onClick={ () => setN( n - 1 ) } disabled={ ! n } aria-label={ sprintf( /* translators: %s: extra name. */ __( 'One less: %s', 'bookalia' ), x.name ) }>
												−
											</button>
											<output aria-live="polite">{ n }</output>
											<button type="button" onClick={ () => setN( n + 1 ) } disabled={ n >= x.max_qty } aria-label={ sprintf( /* translators: %s: extra name. */ __( 'One more: %s', 'bookalia' ), x.name ) }>
												+
											</button>
										</span>
									</div>
								);
							}
							return (
								<button
									key={ x.id }
									type="button"
									className="bkf-ex"
									aria-pressed={ on }
									onClick={ () => {
										setExtras( on ? extras.filter( ( e ) => e !== x.id ) : extras.concat( [ x.id ] ) );
										setTime( '' );
									} }
								>
									<span className="b">
										<Check />
									</span>
									<span className="n">
										{ x.name }
										{ x.description && <small>{ x.description }</small> }
									</span>
									<em>{ priceText + ( x.duration_min ? ' · ' + dur( x.duration_min ) : '' ) }</em>
								</button>
							);
						} ) }
					</div>
				) }
				{ service || error ? here( 'service' ) : null }
			</Fragment>
		);
	};

	// The next free time. Add-ons can give another one.
	const nextTime = () => ( nextFree ? applyFilters( 'bookalia.form.nextFree', nextFree.next, ctx ) : null );

	const bodyTime = () => {
		if ( ! days ) {
			return <p className="muted">{ text( 'form.finding_free_times', __( 'Finding free times…', 'bookalia' ) ) }</p>;
		}
		const all = Object.keys( days ).sort();
		const soonDay = all.find( ( d ) => days[ d ].length );
		const soon = soonDay ? days[ soonDay ][ 0 ] : null;
		const thisMonth = setup.today.slice( 0, 7 );
		// The date and time is open and is the last step.
		const timeLast = last && 'time' === step.key;
		return (
			<Fragment>
				{ soon && (
					<button
						type="button"
						className="bkf-soon"
						onClick={ () => {
							setDay( soonDay );
							setTime( soon.time );
							if ( applyFilters( 'bookalia.form.autoNext', true, 'time', ctx ) ) {
								ctx.next();
							}
						} }
					>
						<Bolt />
						<span>
							<small>{ month === thisMonth ? text( 'form.soonest_free_time', __( 'Soonest free time', 'bookalia' ) ) : text( 'form.first_free_time_this_month', __( 'First free time this month', 'bookalia' ) ) }</small>
							<b>{ niceDay( soonDay ) + ', ' + fm( soon.time ) }</b>
						</span>
					</button>
				) }
				<div className="bkf-tgrid">
					<MonthCal
						month={ month }
						map={ days }
						value={ day }
						today={ setup.today }
						weekStart={ setup.week_start }
						canPrev={ month > thisMonth }
						canNext={ monthEnds( month )[ 1 ] < latest }
						onMonth={ ( n ) => {
							skips.current = SKIP_EMPTY_MONTHS;
							setMonth( addMonths( month, n ) );
							setTime( '' );
							setError( '' );
						} }
						onPick={ ( d ) => {
							setDay( d );
							setTime( '' );
							setError( '' );
						} }
					/>
					<div className="bkf-slotsb">
						{ day && days[ day ] && days[ day ].length > 0 ? (
							<Fragment>
								<b>{ niceDay( day ) }</b>
								<Slots
									times={ times }
									booked={ form.slot_booked ? booked[ day ] || [] : null }
									showEnd={ !! form.slot_end }
									places={ !! form.slot_places && !! service && service.capacity > 1 }
									length={ length }
									zone={ zone }
									day={ day }
									value={ time }
									onPick={ ( t ) => {
										setTime( t.time );
										// When the date and time is the last step, people press Book now themselves.
										// An add-on can keep the step open for more on it, like a return trip.
										if ( ! timeLast && applyFilters( 'bookalia.form.autoNext', true, 'time', ctx ) ) {
											ctx.next();
										}
									} }
								/>
							</Fragment>
						) : (
							<Fragment>
								<p className="bkf-none">{ text( 'form.no_free_times_this_month_try', __( 'No free times this month. Try the next month.', 'bookalia' ) ) }</p>
								{ nextTime() && nextTime().date.slice( 0, 7 ) !== month && (
									<button
										type="button"
										className="bkf-soon bkf-jump"
										onClick={ () => {
											const n = nextTime();
											skips.current = SKIP_EMPTY_MONTHS;
											setMonth( n.date.slice( 0, 7 ) );
											setDay( n.date );
											setTime( '' );
										} }
									>
										<Bolt />
										<span>
											<small>{ text( 'form.next_free_time', __( 'Next free time', 'bookalia' ) ) }</small>
											<b>{ niceDay( nextTime().date ) + ', ' + fm( nextTime().time ) }</b>
										</span>
									</button>
								) }
							</Fragment>
						) }
					</div>
				</div>
				<p className="muted bkf-small">
					{ zone
						? sprintf( text( 'form.times_are_in_your_time_zone', /* translators: %s: the visitor's time zone. */ __( 'Times are in your time zone, %s.', 'bookalia' ) ), zone.replace( /_/g, ' ' ) )
						: sprintf( text( 'form.times_are_in', /* translators: %s: time zone. */ __( 'Times are in %s.', 'bookalia' ) ), setup.timezone.replace( /_/g, ' ' ) ) }
				</p>
				{ error && ! slot && (
					<div className="bkf-err" role="alert">
						{ error }
					</div>
				) }
				{ slot && here( 'time' ) }
				{ /* An add-on adds "Join the waiting list" here. */ }
				{ applyFilters( 'bookalia.form.timeExtra', null, ctx, { day, full: ! day || ! ( days[ day ] || [] ).length } ) }
			</Fragment>
		);
	};

	const put = ( k ) => ( e ) => setWho( Object.assign( {}, who, { [ k ]: e.target.value } ) );
	const bodyDetails = () => (
		<Fragment>
			<SignInBox
				onSignedIn={ ( c ) =>
					setWho( ( w ) =>
						Object.assign( {}, w, {
							first: c.first_name || w.first,
							last: c.last_name || w.last,
							email: c.email || w.email,
							phone: c.phone || w.phone,
							cc: c.phone_code || w.cc,
						} )
					)
				}
				name={ ( who.first + ' ' + who.last ).trim() }
				email={ who.email }
			/>
			<div className="bkf-row2">
				<div className="bkf-field">
					<label htmlFor="bkf-first">{ text( 'form.first_name', __( 'First name', 'bookalia' ) ) }</label>
					<input id="bkf-first" className="bkf-in" type="text" value={ who.first } onChange={ put( 'first' ) } autoComplete="given-name" />
				</div>
				<div className="bkf-field">
					<label htmlFor="bkf-last">{ text( 'form.last_name', __( 'Last name', 'bookalia' ) ) }</label>
					<input id="bkf-last" className="bkf-in" type="text" value={ who.last } onChange={ put( 'last' ) } autoComplete="family-name" />
				</div>
			</div>
			<div className="bkf-row2">
				<div className="bkf-field">
					<label htmlFor="bkf-email">{ text( 'form.email', __( 'Email', 'bookalia' ) ) }</label>
					<input id="bkf-email" className="bkf-in" type="email" value={ who.email } onChange={ put( 'email' ) } autoComplete="email" />
				</div>
				<div className="bkf-field">
					<label htmlFor="bkf-phone">{ text( 'form.mobile', __( 'Mobile', 'bookalia' ) ) }</label>
					<div className="bkf-phone">
						<select className="bkf-in" aria-label={ text( 'form.country_code', __( 'Country code', 'bookalia' ) ) } value={ who.cc } onChange={ put( 'cc' ) }>
							{ codeList().map( ( c ) => (
								<option key={ c } value={ c }>
									{ c }
								</option>
							) ) }
						</select>
						<input id="bkf-phone" className="bkf-in" type="tel" value={ who.phone } onChange={ put( 'phone' ) } autoComplete="tel-national" required={ !! prefs().phoneCheck } aria-required={ !! prefs().phoneCheck } />
					</div>
				</div>
			</div>
			{ service && 'customer' === service.place && (
				<div className="bkf-field">
					<label htmlFor="bkf-address">{ text( 'form.address_where_we_come_to_you', __( 'Address where we come to you', 'bookalia' ) ) }</label>
					{ applyFilters( 'bookalia.form.addressField', null, { id: 'bkf-address', value: who.address, onChange: ( v ) => setWho( ( w ) => Object.assign( {}, w, { address: v } ) ) } ) || (
						<AddressField id="bkf-address" multiline value={ who.address } onChange={ ( v ) => setWho( ( w ) => Object.assign( {}, w, { address: v } ) ) } />
					) }
					<small className="muted">{ text( 'form.street_number_suburb_or_town_and', __( 'Street, number, suburb or town, and anything that helps us find you.', 'bookalia' ) ) }</small>
				</div>
			) }
			{ service && 'online' === service.place && <div className="bkf-inset">{ text( 'form.this_happens_online_you_get_the', __( 'This happens online. You get the meeting link in your confirmation email.', 'bookalia' ) ) }</div> }
			{ applyFilters( 'bookalia.form.beforeFields', null, ctx ) }
			<Questions
				fields={ asked }
				layout={ setup.layout }
				answers={ answers }
				setAnswer={ ( id, v ) => setAnswers( ( all ) => Object.assign( {}, all, { [ id ]: v } ) ) }
				optional={ text( 'form.optional', __( '(optional)', 'bookalia' ) ) }
				renderInput={ ( p ) => applyFilters( 'bookalia.form.fieldInput', null, p ) }
			/>
			<div className="bkf-field">
				<label htmlFor="bkf-note">{ text( 'form.anything_we_should_know_optional', __( 'Anything we should know? (optional)', 'bookalia' ) ) }</label>
				<textarea id="bkf-note" className="bkf-in" rows="2" value={ who.note } onChange={ put( 'note' ) }></textarea>
			</div>
			<div className="bkf-hp" aria-hidden="true">
				<label htmlFor="bkf-website">{ __( 'Leave this empty', 'bookalia' ) }</label>
				<input id="bkf-website" type="text" tabIndex="-1" autoComplete="off" value={ who.website } onChange={ put( 'website' ) } />
			</div>
			{ setup.policy.accept && (
				<button type="button" className="bkf-check bkf-consent" aria-pressed={ who.consent } onClick={ () => setWho( Object.assign( {}, who, { consent: ! who.consent } ) ) }>
					<span className={ 'bkf-ck' + ( who.consent ? ' on' : '' ) }></span>
					<span>
						{ setup.policy.text ||
							( setup.policy.cancel_hours
								? sprintf( text( 'form.i_agree_to_the_booking_policy', /* translators: %d: hours. */ __( 'I agree to the booking policy. Free changes up to %d hours before.', 'bookalia' ) ), setup.policy.cancel_hours )
								: text( 'form.i_agree_to_the_booking_policy_2', __( 'I agree to the booking policy.', 'bookalia' ) ) ) }
					</span>
				</button>
			) }
			{ setup.privacy && setup.privacy.box && (
				<div className="bkf-check bkf-consent bkf-privacy">
					<button type="button" className="bkf-ckb" aria-pressed={ who.privacy } aria-labelledby="bkf-privacy-text" onClick={ () => setWho( Object.assign( {}, who, { privacy: ! who.privacy } ) ) }>
						<span className={ 'bkf-ck' + ( who.privacy ? ' on' : '' ) }></span>
					</button>
					<span id="bkf-privacy-text">
						{ setup.privacy.text || text( 'form.i_agree_to_the_privacy_policy', __( 'I agree to the privacy policy and how my details are used for this booking.', 'bookalia' ) ) }
						{ setup.privacy.url && (
							<Fragment>
								{ ' ' }
								<a href={ setup.privacy.url } target="_blank" rel="noopener noreferrer">
									{ text( 'form.read_the_privacy_policy', __( 'Read the privacy policy', 'bookalia' ) ) }
								</a>
							</Fragment>
						) }
					</span>
				</div>
			) }
			<button type="button" className="bkf-check bkf-news" aria-pressed={ who.news } onClick={ () => setWho( Object.assign( {}, who, { news: ! who.news } ) ) }>
				<span className={ 'bkf-ck' + ( who.news ? ' on' : '' ) }></span>
				<span>{ text( 'form.send_me_offers_and_news_now', __( 'Send me offers and news now and then', 'bookalia' ) ) }</span>
			</button>
			{ loginWays().accountAsk && ! front().signedIn && (
				<button type="button" className="bkf-check bkf-mkacct" aria-pressed={ who.account } onClick={ () => setWho( Object.assign( {}, who, { account: ! who.account } ) ) }>
					<span className={ 'bkf-ck' + ( who.account ? ' on' : '' ) }></span>
					<span>
						{ sprintf(
							/* translators: %s: bookings word, like "bookings". */
							text( 'form.make_an_account_to_see', __( 'Make an account so I can see and manage my %s', 'bookalia' ) ),
							term( 'booking', 'plural' )
						) }
					</span>
				</button>
			) }
			{ ! showPay && <div className="bkf-inset">{ ( setup.payments && setup.payments.note ) || text( 'summary.you_pay_at_the_shop_on', __( 'You pay at the shop on the day.', 'bookalia' ) ) }</div> }
			{ here( 'details' ) }
		</Fragment>
	);

	const payHelp = {
		stripe: text( 'summary.you_pay_safely_on_stripe_s', __( 'You pay safely on Stripe’s page, then come back here.', 'bookalia' ) ),
		paypal: text( 'summary.you_finish_on_paypal_then_come', __( 'You finish on PayPal, then come back here.', 'bookalia' ) ),
		shop: ( setup.payments && setup.payments.note ) || text( 'summary.you_pay_at_the_shop_on', __( 'You pay at the shop on the day.', 'bookalia' ) ),
	};
	const bodyPay = () => (
		<Fragment>
			<div className="bkf-pays">
				{ methods.map( ( m ) => (
					<button key={ m.key } type="button" className="bkf-pay" aria-pressed={ method === m.key } onClick={ () => setPay( m.key ) }>
						<span className="ra"></span>
						<span>
							<b>{ m.label }</b>
							<small>{ payHelp[ m.key ] || m.help }</small>
						</span>
					</button>
				) ) }
			</div>
			{ applyFilters( 'bookalia.form.payExtra', null, ctx ) }
			{ here( 'pay' ) }
		</Fragment>
	);

	const bodies = { service: bodyService, time: bodyTime, details: bodyDetails, pay: bodyPay };
	const rows = applyFilters( 'bookalia.form.ticketRows', [], ctx );
	const moreRows = applyFilters( 'bookalia.form.ticketEnd', [], ctx );
	// Settings, Booking form can list the steps on the left or on top (on a computer).
	const nav = 'left' === form.step_nav || 'top' === form.step_nav ? form.step_nav : '';
	const percent = Math.round( ( ( idx + ( slot && 'time' === step.key ? 1 : 0 ) ) / steps.length ) * 100 ) + 6;

	return (
		<div className="bkf-book" ref={ top }>
			<div className="bkf-prog">
				<div style={ { width: Math.min( 100, percent ) + '%' } }></div>
			</div>
			{ hideService && service && (
				<div className="bkw-chosen" data-service={ service.id }>
					<span className="ph" aria-hidden="true">
						{ service.photo_url ? <img src={ service.photo_url } alt="" /> : initials( service.name ) }
					</span>
					<span className="tx">
						<small>{ sprintf( text( 'form.your_service', /* translators: %s: business word, like service or treatment. */ __( 'Your %s', 'bookalia' ) ), term( 'service' ) ) }</small>
						<b>{ service.name }</b>
						<span className="bkw-pills">
							<span className="bkw-pill">{ dur( service.duration_min ) }</span>
							{ formOn( 'show_prices' ) && null !== service.price_cents && <span className="bkw-pill is-price">{ service.price_range || ( service.price_cents ? money( service.price_cents, setup ) : text( 'form.free', __( 'Free', 'bookalia' ) ) ) }</span> }
						</span>
					</span>
					{ full && (
						<button
							type="button"
							className="chg"
							onClick={ () => {
								setSetup( full );
								setFull( null );
								setAt( 'service' );
							} }
						>
							{ text( 'form.change', __( 'Change', 'bookalia' ) ) }
						</button>
					) }
				</div>
			) }
			<div className={ 'bkf-grid' + ( opts.hideSummary ? ' nosum' : '' ) + ( nav ? ' nav-' + nav : '' ) }>
				{ nav && (
					<nav className="bkf-snav" aria-label={ text( 'form.steps', __( 'Steps', 'bookalia' ) ) }>
						<ol>
							{ steps.map( ( s, i ) => {
								const state = stateOf( i );
								return (
									<li key={ s.key } className={ state }>
										<button type="button" disabled={ 'done' !== state && 'fix' !== state } aria-current={ 'open' === state ? 'step' : undefined } onClick={ () => show( s.key ) }>
											<span className="bkf-mk">{ 'done' === state ? <Check /> : i + 1 }</span>
											<span className="t">{ s.title }</span>
										</button>
									</li>
								);
							} ) }
						</ol>
					</nav>
				) }
				<div className="bkf-stack">
					{ steps.map( ( s, i ) => {
						const state = stateOf( i );
						return (
							<section key={ s.key } className={ 'bkf-st ' + state } data-step={ s.key }>
								<button type="button" className="bkf-sh" disabled={ 'done' !== state && 'fix' !== state } aria-expanded={ 'open' === state } onClick={ () => show( s.key ) }>
									<span className="bkf-mk">{ 'done' === state ? <Check /> : i + 1 }</span>
									<span className="t">
										<b>{ s.title }</b>
										{ 'done' === state && s.value && <span className="v">{ s.value }</span> }
										{ 'fix' === state && <span className="v bkf-fixv">{ text( 'form.needs_a_look', __( 'Needs a look', 'bookalia' ) ) }</span> }
									</span>
									{ 'done' === state && <span className="chg">{ text( 'form.change', __( 'Change', 'bookalia' ) ) }</span> }
								</button>
								<Fold open={ 'open' === state }>
									<div className="bkf-body">
										<StepSide step={ s.key } />
										{ s.render ? (
											<Fragment>
												{ s.render( ctx ) }
												{ ! s.ownNext && 'open' === state ? actions : null }
											</Fragment>
										) : (
											bodies[ s.key ]()
										) }
									</div>
								</Fold>
							</section>
						);
					} ) }
				</div>
				{ ! opts.hideSummary && <Ticket business={ setup.business } service={ service } picked={ picked } setup={ setup } price={ due } quote={ quote } length={ length } lengthText={ dur( length ) } day={ day } slot={ slot } who={ who } rows={ rows } moreRows={ moreRows } lines={ lines } open={ open } onToggle={ () => setOpen( ! open ) } /> }
			</div>
		</div>
	);
}
