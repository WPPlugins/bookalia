/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * New booking drawer: Customer, Service and extras, Date and time, Status and notes, Payment.
 * Free times update as you go. The server checks the time again when you save, so two people
 * cannot take the same time.
 *
 * `item` can preset { date, time, customer_id, customer } (from the Calendar). Add-ons keep
 * their choices in the bag and add steps with bookalia.admin.newBookingSteps, their own values
 * with bookalia.admin.newBookingContext and what they ask the server for with
 * bookalia.admin.newBookingQuery and bookalia.admin.newBookingData.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../../api';
import Drawer, { Section } from '../../shell/Drawer';
import { initials, tileFor } from '../../screens';
import { Icon } from '../../icons';
import { avStyle } from '../customers/ui';
import { toCents } from '../services/parts';
import { addDays, dayLabel, fm, fmtDur, money, useBookingSetup } from './shared';
import { phoneCode, prefs, groupTimes } from '../../prefs';
import { term } from '../../term';
import { can } from '../../access';

const CODES = [ '+61', '+64', '+1', '+44', '+65', '+81', '+91', '+971' ];
const codeList = () => [ phoneCode() ].concat( CODES.filter( ( c ) => c !== phoneCode() ) );
const emailOk = ( v ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v );

// One question from Customize, Form fields, in the owner's order.
function Ask( { f, value, set, error } ) {
	const id = 'nb-q' + f.id;
	const label = f.label + ( f.required ? ' *' : '' );
	if ( 'heading' === f.type ) {
		return (
			<div className="field" data-question={ f.id }>
				<div className="flab" style={ { fontSize: 15 } }>{ f.label }</div>
				{ !! f.help && <span className="ihelp">{ f.help }</span> }
			</div>
		);
	}
	if ( 'radio' === f.type || 'checkboxes' === f.type ) {
		const many = Array.isArray( value ) ? value : [];
		return (
			<div className="field" data-question={ f.id }>
				<div className="flab" id={ id + '-l' }>{ label }</div>
				<div className="pick" role={ 'radio' === f.type ? 'radiogroup' : 'group' } aria-labelledby={ id + '-l' }>
					{ ( f.options || [] ).map( ( o ) => {
						const on = 'radio' === f.type ? value === o : many.indexOf( o ) > -1;
						return (
							<button
								key={ o }
								type="button"
								className={ 'opt' + ( on ? ' on' : '' ) }
								aria-pressed={ on }
								onClick={ () => {
									if ( 'radio' === f.type ) {
										set( o );
									} else {
										set( on ? many.filter( ( x ) => x !== o ) : many.concat( [ o ] ) );
									}
								} }
							>
								{ o }
							</button>
						);
					} ) }
				</div>
				{ !! f.help && <span className="ihelp">{ f.help }</span> }
				{ error && <span className="err">{ error }</span> }
			</div>
		);
	}
	if ( 'checkbox' === f.type ) {
		return (
			<div className="ilist" data-question={ f.id }>
				<div className="irow">
					<div className="g">
						<div className="il">{ label }</div>
						{ !! f.help && <div className="ihelp">{ f.help }</div> }
						{ error && <span className="err">{ error }</span> }
					</div>
					<button type="button" className={ 'sw' + ( value ? ' on' : '' ) } onClick={ () => set( ! value ) } aria-pressed={ !! value } aria-label={ f.label }></button>
				</div>
			</div>
		);
	}
	// An add-on's own type (a signature, a file) draws itself, or is left for the website form.
	if ( [ 'text', 'textarea', 'select', 'date', 'time', 'number', 'email', 'phone' ].indexOf( f.type ) < 0 ) {
		return applyFilters( 'bookalia.admin.askField', null, { f, value, set, error } );
	}
	let input;
	if ( 'textarea' === f.type ) {
		input = <textarea id={ id } className="tin ta" rows="3" value={ value || '' } onChange={ ( e ) => set( e.target.value ) }></textarea>;
	} else if ( 'select' === f.type ) {
		input = (
			<select id={ id } className="tin" value={ value || '' } onChange={ ( e ) => set( e.target.value ) }>
				<option value="">{ __( 'Pick one', 'bookalia' ) }</option>
				{ ( f.options || [] ).map( ( o ) => (
					<option key={ o } value={ o }>
						{ o }
					</option>
				) ) }
			</select>
		);
	} else {
		const types = { date: 'date', time: 'time', number: 'number', email: 'email', phone: 'tel' };
		input = <input id={ id } className="tin" type={ types[ f.type ] || 'text' } value={ value || '' } onChange={ ( e ) => set( e.target.value ) } />;
	}
	return (
		<div className="field" data-question={ f.id }>
			<label htmlFor={ id }>{ label }</label>
			{ input }
			{ !! f.help && <span className="ihelp">{ f.help }</span> }
			{ error && <span className="err">{ error }</span> }
		</div>
	);
}

export default function NewBooking( { item, close, done, flash } ) {
	const pre = item || {};
	const { setup, error: setupError } = useBookingSetup();
	const [ cust, setCust ] = useState( pre.customer_id ? { id: pre.customer_id, name: pre.customer || '' } : null );
	const [ q, setQ ] = useState( '' );
	const [ found, setFound ] = useState( null );
	const [ isNew, setIsNew ] = useState( false );
	const [ nf, setNf ] = useState( { first: '', last: '', email: '', cc: phoneCode(), phone: '' } );
	const [ svcQ, setSvcQ ] = useState( '' );
	const [ svcOpen, setSvcOpen ] = useState( false );
	const [ svc, setSvc ] = useState( pre.service_id || 0 );
	const [ address, setAddress ] = useState( '' );
	const [ extras, setExtras ] = useState( pre.extra_ids || [] );
	const [ day, setDay ] = useState( pre.date || '' );
	const [ time, setTime ] = useState( pre.time && pre.manual ? '' : pre.time || '' );
	const [ manual, setManual ] = useState( !! pre.manual );
	const [ mtime, setMtime ] = useState( pre.manual ? pre.time || '' : '' );
	const [ slots, setSlots ] = useState( null );
	const [ again, setAgain ] = useState( 0 ); // Bump to load the free times again.
	const [ status, setStatus ] = useState( 'confirmed' );
	const [ note, setNote ] = useState( '' );
	const [ noNotify, setNoNotify ] = useState( false );
	const [ add, setAdd ] = useState( '' );
	const [ pay, setPay ] = useState( 'venue' );
	const [ tried, setTried ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const [ bag, setBag ] = useState( {} ); // Choices from parts an add-on adds, like a gift card.
	const [ answers, setAnswers ] = useState( {} );
	const [ answerErrors, setAnswerErrors ] = useState( {} );
	const live = useRef( true );
	useEffect( () => () => ( live.current = false ), [] );

	const today = setup ? setup.today : '';
	const date = day || today;

	// Customer search, as you type.
	useEffect( () => {
		const typed = q.trim();
		if ( ! typed ) {
			setFound( null );
			return undefined;
		}
		const t = setTimeout( () => {
			api( 'customers', { query: { search: typed, per_page: 6 } } )
				.then( ( d ) => live.current && setFound( d.items ) )
				.catch( () => live.current && setFound( [] ) );
		}, 200 );
		return () => clearTimeout( t );
	}, [ q ] );

	const S = setup || { services: [], extras: [], statuses: [] };
	// An add-on can change the length and price, like when another length is picked.
	const service = applyFilters( 'bookalia.admin.newBookingService', S.services.find( ( s ) => s.id === svc ) || null, bag );
	const svcExtras = service
		? S.extras
				.filter( ( x ) => service.extra_ids.indexOf( x.id ) >= 0 )
				// An extra with a least amount is added that many times at once.
				.map( ( x ) => ( ( x.min_qty || 1 ) > 1 ? { ...x, name: sprintf( /* translators: 1: how many, 2: extra name. */ __( '%1$d x %2$s', 'bookalia' ), x.min_qty, x.name ), price_cents: x.price_cents * x.min_qty, duration_min: x.duration_min * x.min_qty } : x ) )
		: [];
	const picked = svcExtras.filter( ( x ) => extras.indexOf( x.id ) >= 0 );
	const length = ( service ? service.duration_min : 0 ) + picked.reduce( ( t, x ) => t + x.duration_min, 0 );

	const setBagPart = ( patch ) => setBag( ( b ) => Object.assign( {}, b, patch ) );
	const seen = { pre, bag, service, setup };
	const query = ( what, base ) => applyFilters( 'bookalia.admin.newBookingQuery', base, what, seen );
	const timesKey = JSON.stringify( query( 'times', {} ) );

	// Free times for the service, extras and day.
	useEffect( () => {
		if ( ! service || manual || ! date ) {
			setSlots( null );
			return;
		}
		setSlots( { loading: true, times: [] } );
		// Only the newest question counts, so times of another day never show.
		let mine = true;
		api( 'bookings/free-times', { query: query( 'times', { service: service.id, from: date, to: date, extras: picked.map( ( x ) => x.id ).join( ',' ) } ) } )
			.then( ( d ) => mine && live.current && setSlots( { loading: false, times: ( d.days[ 0 ] || { times: [] } ).times } ) )
			.catch( ( e ) => mine && live.current && setSlots( { loading: false, times: [], error: e.message } ) );
		return () => {
			mine = false;
		};
	}, [ svc, timesKey, date, manual, again, extras.join( ',' ), service ? service.duration_min : 0 ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// The next free time, looking months ahead. Add-ons can add more.
	const [ nextFree, setNextFree ] = useState( null );
	useEffect( () => {
		if ( ! service ) {
			setNextFree( null );
			return;
		}
		let mine = true;
		api( 'bookings/next-free', { query: query( 'next', { service: service.id, extras: picked.map( ( x ) => x.id ).join( ',' ) } ) } )
			.then( ( d ) => mine && live.current && setNextFree( d ) )
			.catch( () => mine && live.current && setNextFree( null ) );
		return () => {
			mine = false;
		};
	}, [ svc, again, extras.join( ',' ), service ? service.duration_min : 0 ] ); // eslint-disable-line react-hooks/exhaustive-deps
	const soon = applyFilters( 'bookalia.admin.newBookingNextFree', nextFree ? nextFree.next : null, nextFree, seen );
	const nextLabel = ( n ) => dayLabel( n.date, today ) + ', ' + fm( n.time );

	const slot = slots && ! manual ? slots.times.find( ( t ) => t.time === time ) : null;
	const addN = add === '' ? 0 : toCents( add, setup );
	const price = ( service ? service.price_cents : 0 ) + picked.reduce( ( t, x ) => t + x.price_cents, 0 );
	const total = price + ( isNaN( addN ) ? 0 : addN );
	const nfName = ( nf.first.trim() + ' ' + nf.last.trim() ).trim();
	const nfEmail = nf.email.trim().toLowerCase();

	const notMine = sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is not on the calendar yet. Open My hours, click Edit and tick it under Services you do.', 'bookalia' ), term( 'service' ) );
	let blocker = '';
	if ( ! cust && ! isNew ) {
		blocker = sprintf( /* translators: %s: business word, like service or client. */ __( 'Find or add the %s', 'bookalia' ), term( 'customer' ) );
	} else if ( isNew && ! nf.first.trim() ) {
		blocker = sprintf( /* translators: %s: business word, like service or client. */ __( 'Add the %s first name', 'bookalia' ), term( 'customer' ) );
	} else if ( isNew && ! nfEmail && ! nf.phone.trim() ) {
		blocker = __( 'Add their email or mobile', 'bookalia' );
	} else if ( isNew && nfEmail && ! emailOk( nfEmail ) ) {
		blocker = __( 'Check the email address', 'bookalia' );
	} else if ( ! service ) {
		blocker = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick a %s', 'bookalia' ), term( 'service' ) );
	} else if ( false === service.bookable ) {
		blocker = notMine;
	} else if ( 'customer' === service.place && ! address.trim() ) {
		blocker = __( 'Add the address where it happens', 'bookalia' );
	} else if ( manual && ! /^\d{2}:\d{2}$/.test( mtime ) ) {
		blocker = __( 'Type the start time', 'bookalia' );
	} else if ( ! manual && ! slot ) {
		blocker = __( 'Pick a time', 'bookalia' );
	} else if ( isNaN( addN ) ) {
		blocker = __( 'The additional amount must be 0 or more', 'bookalia' );
	}

	const custName = isNew ? nfName || sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'customer' ) ) : cust ? cust.name : sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s yet', 'bookalia' ), term( 'customer' ) );
	const startText = manual ? mtime : time;
	// Add-ons add parts to Payment through these filters.
	const own = { pre, bag, setBag: setBagPart, addExtra: ( id ) => setExtras( ( list ) => ( list.indexOf( id ) >= 0 ? list : list.concat( [ id ] ) ) ), service, picked, total, setup, customerId: ! isNew && cust ? cust.id : 0, date, time: startText, manual, slot, nextFree, soon, clearTime: () => setTime( '' ), extras: picked.map( ( x ) => x.id ) };
	// An add-on fills in a customer's usual choices with these.
	own.serviceId = svc;
	own.choose = { service: setSvc, extras: setExtras, note: setNote };
	// An add-on can book a time outside the free times, as "Pick any time" does.
	own.pickAny = ( at ) => {
		setManual( true );
		setMtime( at );
	};
	const ctx = applyFilters( 'bookalia.admin.newBookingContext', own );
	// Steps add-ons show after the service: { key, title, body }.
	const steps = service ? applyFilters( 'bookalia.admin.newBookingSteps', [], ctx ) : [];
	const xLines = service ? applyFilters( 'bookalia.admin.newBookingLines', [], ctx ) : [];
	// The owner's questions, in order. Add-ons can ask some only for some services or after another answer.
	const asked = setup ? applyFilters( 'bookalia.form.fields', setup.fields || [], { flow: 'booking', admin: true, service, answers, setup } ) : [];
	const due = Math.max( 0, total + xLines.reduce( ( t, l ) => t + ( l[ 2 ] || 0 ), 0 ) );

	const create = () => {
		if ( blocker ) {
			setTried( true );
			return;
		}
		setBusy( true );
		setServerError( '' );
		const data = {
			service_id: service.id,
			extras: picked.map( ( x ) => x.id ),
			date,
			time: startText,
			manual,
			status,
			note,
			no_notify: noNotify,
			add_amount: add,
			pay: 0 === total ? 'paid' : pay,
			address: service && 'customer' === service.place ? address.trim() : '',
			answers: asked.reduce( ( o, f ) => Object.assign( o, { [ f.id ]: answers[ f.id ] } ), {} ),
		};
		Object.assign( data, applyFilters( 'bookalia.admin.newBookingData', {}, ctx ) );
		if ( isNew ) {
			data.new_customer = { first_name: nf.first, last_name: nf.last, email: nfEmail, phone_code: nf.cc, phone: nf.phone };
		} else {
			data.customer_id = cust.id;
		}
		api( 'bookings', { method: 'POST', data } )
			.then( ( b ) => {
				flash(
					applyFilters( 'bookalia.admin.newBookingDone', sprintf( /* translators: 1: customer, 2: day, 3: time. */ __( 'Booked %1$s, %2$s at %3$s.', 'bookalia' ), b.customer, dayLabel( b.date, today ), fm( b.time ) ), b, dayLabel( b.date, today ) )
				);
				done();
			} )
			.catch( ( e ) => {
				setBusy( false );
				setTried( true );
				setServerError( e.message );
				const qErr = {};
				Object.keys( e.fields || {} ).forEach( ( k ) => {
					if ( 0 === k.indexOf( 'answers.' ) ) {
						qErr[ k.slice( 8 ) ] = e.fields[ k ];
					}
				} );
				setAnswerErrors( qErr );
				if ( 'bookalia_time_taken' === e.code ) {
					setTime( '' );
					setSlots( null );
					setAgain( again + 1 );
				}
			} );
	};

	const days = [];
	for ( let i = 0; today && i < 14; i++ ) {
		days.push( addDays( today || date, i ) );
	}
	if ( today && date && days.indexOf( date ) < 0 ) {
		days.unshift( date );
	}
	const services = S.services.filter( ( s ) => ! svcQ.trim() || ( s.name + ' ' + s.category + ' ' + ( s.parent || '' ) ).toLowerCase().indexOf( svcQ.trim().toLowerCase() ) >= 0 );
	const shown = ( tried && blocker ) || serverError;

	return (
		<Drawer
			title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ) }
			help={ __( 'Fill in the steps. Free times update as you go.', 'bookalia' ) }
			wide
			onClose={ close }
			footer={
				<Fragment>
					<div className="sum">
						<b style={ { display: 'block' } }>{ custName + ( service ? ', ' + service.name : '' ) }</b>
						<span className={ shown ? 'err' : 'muted' } style={ { fontSize: 13 } } role={ shown ? 'alert' : undefined }>
							{ serverError ||
								( blocker
									? ( tried ? blocker : sprintf( /* translators: %s: what to do next. */ __( 'Next: %s', 'bookalia' ), blocker.toLowerCase() ) )
									: sprintf(
											/* translators: 1: day, 2: time (add-ons can add a name), 3: length, 4: amount. */ __( '%1$s at %2$s · %3$s · %4$s to pay', 'bookalia' ),
											dayLabel( date, today ),
											applyFilters( 'bookalia.admin.newBookingWhen', fm( startText ), ctx ),
											fmtDur( length ),
											money( total, setup )
									  ) ) }
						</span>
					</div>
					<button type="button" className="btn" onClick={ close }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button type="button" className="btn dk" onClick={ create } disabled={ busy }>
						{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Create %s', 'bookalia' ), term( 'booking' ) ) }
					</button>
				</Fragment>
			}
		>
			{ setupError && <div className="err">{ setupError }</div> }

			<Section n={ 1 } title={ term( 'customer', 'singular', true ) }>
				{ cust && ! isNew && (
					<div className="cbsel">
						<span className="av" style={ avStyle( cust.name, 40 ) }>
							{ initials( cust.name ) }
						</span>
						<span className="g">
							<b>{ cust.name }</b>
							<small>{ [ cust.mobile, cust.email ].filter( Boolean ).join( ' · ' ) }</small>
						</span>
						<button type="button" className="btn sm" onClick={ () => setCust( null ) }>
							{ __( 'Change', 'bookalia' ) }
						</button>
					</div>
				) }
				{ cust && ! isNew && cust.note && (
					<div className="note0">
						<b>{ __( 'Note:', 'bookalia' ) }</b> { cust.note }
					</div>
				) }
				{ ! cust && ! isNew && (
					<Fragment>
						<div className="field">
							<label htmlFor="nb-find">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Find a %s', 'bookalia' ), term( 'customer' ) ) }</label>
							<div className="sbox">
								<Icon d="search" size={ 18 } width={ 2 } />
								<input
									id="nb-find"
									type="search"
									placeholder={ __( 'Type a name, email or phone number', 'bookalia' ) }
									value={ q }
									onChange={ ( e ) => setQ( e.target.value ) }
									onKeyDown={ ( e ) => {
										if ( 'Enter' === e.key && found && found[ 0 ] ) {
											e.preventDefault();
											setCust( found[ 0 ] );
											setQ( '' );
										}
									} }
									autoComplete="off"
								/>
							</div>
							{ q.trim() && found && (
								<div className="cbl" aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Matching %s', 'bookalia' ), term( 'customer', 'plural' ) ) }>
									{ found.map( ( c ) => (
										<button
											key={ c.id }
											type="button"
											className="cbo"
											onClick={ () => {
												setCust( c );
												setQ( '' );
											} }
										>
											<span className="av" style={ avStyle( c.name ) }>
												{ initials( c.name ) }
											</span>
											<span className="g">
												<b>{ c.name }</b>
												<small>{ [ c.mobile, c.email ].filter( Boolean ).join( ' · ' ) }</small>
											</span>
										</button>
									) ) }
									{ ! found.length && <div className="cbe">{ sprintf( /* translators: 1: business word for customer, 2: search. */ __( 'No %1$s matches "%2$s".', 'bookalia' ), term( 'customer' ), q.trim() ) }</div> }
									<button
										type="button"
										className="cbo add"
										onClick={ () => {
											const raw = q.trim();
											const next = { first: '', last: '', email: '', cc: phoneCode(), phone: '' };
											if ( raw.indexOf( '@' ) >= 0 ) {
												next.email = raw;
											} else if ( /^[\d\s+()-]{6,}$/.test( raw ) ) {
												next.phone = raw;
											} else {
												const p = raw.split( /\s+/ );
												next.first = p[ 0 ] || '';
												next.last = p.slice( 1 ).join( ' ' );
											}
											setNf( next );
											setIsNew( true );
											setQ( '' );
										} }
									>
										<span className="tile" style={ { background: 'var(--fill)', color: 'var(--act)', fontSize: 16 } }>
											+
										</span>
										<span className="g">
											<b>{ sprintf( /* translators: 1: typed name, 2: business word for customer. */ __( 'Add "%1$s" as a new %2$s', 'bookalia' ), q.trim(), term( 'customer' ) ) }</b>
											<small>{ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Save them as a new %1$s with this %2$s', 'bookalia' ), term( 'customer' ), term( 'booking' ) ) }</small>
										</span>
									</button>
								</div>
							) }
							<span className="ihelp">
								{ q.trim()
									? found && found.length
										? __( 'Press Enter to pick the first one.', 'bookalia' )
										: sprintf( /* translators: %s: business word, like service or client. */ __( 'Check the spelling, or add them as a new %s.', 'bookalia' ), term( 'customer' ) )
									: __( 'Start typing. Matches show here as you type.', 'bookalia' ) }
							</span>
						</div>
						<div>
							<button type="button" className="btn sm" onClick={ () => setIsNew( true ) }>
								{ sprintf( /* translators: %s: business word, like service or client. */ __( '+ Add a new %s', 'bookalia' ), term( 'customer' ) ) }
							</button>
						</div>
					</Fragment>
				) }
				{ isNew && (
					<Fragment>
						<div className="row2">
							<div className="field">
								<label htmlFor="nb-first">{ __( 'First name', 'bookalia' ) }</label>
								<input id="nb-first" className="tin" type="text" value={ nf.first } onChange={ ( e ) => setNf( Object.assign( {}, nf, { first: e.target.value } ) ) } autoComplete="off" />
							</div>
							<div className="field">
								<label htmlFor="nb-last">{ __( 'Last name', 'bookalia' ) }</label>
								<input id="nb-last" className="tin" type="text" value={ nf.last } onChange={ ( e ) => setNf( Object.assign( {}, nf, { last: e.target.value } ) ) } autoComplete="off" />
							</div>
						</div>
						<div className="row2">
							<div className="field">
								<label htmlFor="nb-email">{ __( 'Email', 'bookalia' ) }</label>
								<input id="nb-email" className="tin" type="email" placeholder="name@example.com" value={ nf.email } onChange={ ( e ) => setNf( Object.assign( {}, nf, { email: e.target.value } ) ) } autoComplete="off" />
							</div>
							<div className="field">
								<label htmlFor="nb-phone">{ __( 'Mobile', 'bookalia' ) }</label>
								<div className="phw">
									<div className="fsel">
										<select className="tin" value={ nf.cc } onChange={ ( e ) => setNf( Object.assign( {}, nf, { cc: e.target.value } ) ) } aria-label={ __( 'Country code', 'bookalia' ) }>
											{ codeList().map( ( c ) => (
												<option key={ c } value={ c }>
													{ c }
												</option>
											) ) }
										</select>
										<Icon d="down" size={ 14 } width={ 2.6 } />
									</div>
									<input id="nb-phone" className="tin" type="tel" placeholder="412 345 678" value={ nf.phone } onChange={ ( e ) => setNf( Object.assign( {}, nf, { phone: e.target.value } ) ) } autoComplete="off" />
								</div>
							</div>
						</div>
						<span className="muted" style={ { fontSize: 13 } }>
							{ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Saved as a new %1$s when you create the %2$s. If they are already saved, we use their profile.', 'bookalia' ), term( 'customer' ), term( 'booking' ) ) }
						</span>
						<div>
							<button type="button" className="btn sm gh" onClick={ () => setIsNew( false ) }>
								{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Search existing %s instead', 'bookalia' ), term( 'customer', 'plural' ) ) }
							</button>
						</div>
					</Fragment>
				) }
			</Section>

			{ applyFilters( 'bookalia.admin.newBookingHints', null, ctx ) }
			<Section n={ 2 } title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s and extras', 'bookalia' ), term( 'service', 'singular', true ) ) }>
				<div className="field">
					<label htmlFor="nb-svc">{ term( 'service', 'singular', true ) }</label>
					{ service ? (
						<div className="cbsel">
							<span className="tile" style={ tileFor( service.color || '#5F6079' ) }>
								<Icon d="tag" size={ 16 } width={ 2.1 } />
							</span>
							<span className="g">
								<b>{ service.name }</b>
								<small>{ fmtDur( service.duration_min ) + ' · ' + ( service.price_cents ? money( service.price_cents, setup ) : __( 'Free', 'bookalia' ) ) }</small>
							</span>
							<button
								type="button"
								className="btn sm"
								onClick={ () => {
									setSvc( 0 );
									setExtras( [] );
									setTime( '' );
								} }
							>
								{ __( 'Change', 'bookalia' ) }
							</button>
						</div>
					) : (
						<Fragment>
							<div className="sbox">
								<Icon d="search" size={ 18 } width={ 2 } />
								<input id="nb-svc" type="search" placeholder={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Search %s', 'bookalia' ), term( 'service', 'plural' ) ) } value={ svcQ } onChange={ ( e ) => setSvcQ( e.target.value ) } onFocus={ () => setSvcOpen( true ) } autoComplete="off" />
							</div>
							{ ( svcOpen || svcQ ) && (
								<div className="cbl" aria-label={ term( 'service', 'singular', true ) }>
									{ services.map( ( s, i ) => (
										<Fragment key={ s.id }>
											{ s.parent && ( 0 === i || ( services[ i - 1 ].parent || services[ i - 1 ].category ) !== s.parent ) && <div className="cbg">{ s.parent }</div> }
											{ ( 0 === i || services[ i - 1 ].category !== s.category ) && s.category && <div className={ 'cbg' + ( s.parent ? ' sub' : '' ) }>{ s.category }</div> }
											<button
												type="button"
												className={ 'cbo' + ( s.parent ? ' sub' : '' ) }
												onClick={ () => {
													setSvc( s.id );
													setSvcQ( '' );
													setSvcOpen( false );
													const fresh = applyFilters( 'bookalia.admin.newBookingServiceBag', null, s, pre );
													if ( fresh ) {
														setBagPart( fresh );
													}
													setExtras( [] );
													if ( ! pre.time ) {
														setTime( '' );
													}
												} }
											>
												<span className="tile" style={ tileFor( s.color || '#5F6079' ) }>
													<Icon d="tag" size={ 16 } width={ 2.1 } />
												</span>
												<span className="g">
													<b>{ s.name }</b>
													<small>{ fmtDur( s.duration_min ) + ' · ' + ( s.price_cents ? money( s.price_cents, setup ) : __( 'Free', 'bookalia' ) ) }</small>
												</span>
											</button>
										</Fragment>
									) ) }
									{ ! services.length && <div className="cbe">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s found. Try another word.', 'bookalia' ), term( 'service' ) ) }</div> }
								</div>
							) }
							<span className="ihelp">{ __( 'Type to search, or pick from the list.', 'bookalia' ) }</span>
						</Fragment>
					) }
				</div>
				{ svcExtras.length > 0 && (
					<div className="field">
						<div className="lab2">
							<span className="flab">{ __( 'Add extras', 'bookalia' ) }</span>
							<span className="muted" style={ { fontSize: 12 } }>
								{ picked.length ? sprintf( /* translators: %d: extras added. */ __( '%d added', 'bookalia' ), picked.length ) : __( 'Optional', 'bookalia' ) }
							</span>
						</div>
						<div className="pick">
							{ svcExtras.map( ( x ) => {
								const on = extras.indexOf( x.id ) >= 0;
								return (
									<button
										key={ x.id }
										type="button"
										className={ 'opt' + ( on ? ' on' : '' ) }
										aria-pressed={ on }
										onClick={ () => {
											setExtras( on ? extras.filter( ( e ) => e !== x.id ) : extras.concat( [ x.id ] ) );
											setTime( '' );
										} }
									>
										{ x.name }
										<small>{ ' +' + money( x.price_cents, setup ) + ( x.duration_min ? ', ' + sprintf( /* translators: %d: extra minutes. */ __( '+%d min', 'bookalia' ), x.duration_min ) : '' ) }</small>
									</button>
								);
							} ) }
						</div>
					</div>
				) }
				{ service && (
					<span className="ihelp">
						{ sprintf( /* translators: %s: total length. */ __( 'Takes %s', 'bookalia' ), fmtDur( length ) ) }
						{ 'online' === service.place ? ' · ' + __( 'Online', 'bookalia' ) : '' }
					</span>
				) }
				{ service && false === service.bookable && <span className="err">{ notMine }</span> }
				{ service && 'customer' === service.place && (
					<div className="field">
						<label htmlFor="nb-addr">{ __( 'Address where it happens', 'bookalia' ) }</label>
						<textarea id="nb-addr" className="tin ta" rows="2" value={ address } onChange={ ( e ) => setAddress( e.target.value ) } autoComplete="street-address"></textarea>
					</div>
				) }
			</Section>

			{ steps.map( ( x, i ) => (
				<Section key={ x.key } n={ 3 + i } title={ x.title }>
					{ x.body }
				</Section>
			) ) }

			<Section n={ 3 + steps.length } title={ __( 'Date and time', 'bookalia' ) }>
				{ ! manual && service && soon && (
					<button
						type="button"
						className="nbsoon"
						onClick={ () => {
							setDay( soon.date );
							setTime( soon.time );
						} }
					>
						<Icon name="zap" />
						<span>
							<small>{ __( 'Next free time', 'bookalia' ) }</small>
							<b>{ applyFilters( 'bookalia.admin.newBookingNextLabel', nextLabel( soon ), ctx ) }</b>
						</span>
					</button>
				) }
				<div className="pick">
					{ days.map( ( d ) => (
						<button
							key={ d }
							type="button"
							className={ 'opt' + ( date === d ? ' on' : '' ) }
							aria-pressed={ date === d }
							onClick={ () => {
								setDay( d );
								setTime( '' );
							} }
						>
							{ dayLabel( d, today ) }
						</button>
					) ) }
					<label className={ 'opt bk-anyday' + ( date && days.slice( -14 ).indexOf( date ) < 0 && date !== today ? ' on' : '' ) }>
						<Icon name="cal" size={ 15 } />
						<span>{ __( 'Pick a date', 'bookalia' ) }</span>
						<input
							type="date"
							aria-label={ __( 'Pick any date', 'bookalia' ) }
							value={ date || '' }
							onChange={ ( e ) => {
								if ( e.target.value ) {
									setDay( e.target.value );
									setTime( '' );
								}
							} }
						/>
					</label>
				</div>
				{ ! manual && (
					<div>
						<div className="flab" style={ { marginBottom: 8 } }>
							{ __( 'Free times', 'bookalia' ) }{ ' ' }
							<span className="muted" style={ { fontWeight: 500 } }>
								{ ! service
									? sprintf( /* translators: %s: business word, like service or client. */ __( '· pick the %s first', 'bookalia' ), term( 'service' ) )
									: slots && slots.loading
									? __( '· finding free times', 'bookalia' )
									: slots && slots.times.length
									? sprintf( /* translators: 1: number of times, 2: length. */ __( '· %1$d free for %2$s', 'bookalia' ), slots.times.length, fmtDur( length ) )
									: __( '· none left. Try another day.', 'bookalia' ) }
							</span>
						</div>
						{ slots && slots.error && <span className="err">{ slots.error }</span> }
						{ groupTimes( slots ? slots.times : [], prefs().timeGroups ).map( ( g ) => (
							<div key={ g.key } className="tgrp">
								<div className="ihelp">{ g.label }</div>
								<div className="pick">
									{ g.times.map( ( t ) => (
										<button key={ t.time } type="button" className={ 'opt' + ( time === t.time ? ' on' : '' ) } aria-pressed={ time === t.time } onClick={ () => setTime( t.time ) } style={ t.capacity > 1 ? { flexDirection: 'column', justifyContent: 'center', gap: 0, lineHeight: 1.2 } : undefined }>
											{ fm( t.time ) }
											{ t.capacity > 1 && (
												<small className="nb-left" style={ { fontSize: 10 } }>
													{ sprintf( /* translators: 1: places booked, 2: places at this time. */ __( '%1$d of %2$d booked', 'bookalia' ), Math.max( 0, t.capacity - t.spots_left ), t.capacity ) }
												</small>
											) }
										</button>
									) ) }
								</div>
							</div>
						) ) }
					</div>
				) }
				{ service && applyFilters( 'bookalia.admin.newBookingTimes', null, ctx ) }
				<div className="ilist">
					<div className="irow">
						<div className="g">
							<div className="il">{ __( 'Pick any time', 'bookalia' ) }</div>
							<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'For %s outside the free times, like a walk in or an extra hour', 'bookalia' ), term( 'booking', 'plural' ) ) }</div>
						</div>
						<button type="button" className={ 'sw' + ( manual ? ' on' : '' ) } onClick={ () => setManual( ! manual ) } aria-pressed={ manual } aria-label={ __( 'Pick any time', 'bookalia' ) }></button>
					</div>
					{ manual && (
						<div className="irow">
							<div className="g">
								<label className="il" htmlFor="nb-mt">
									{ __( 'Start time', 'bookalia' ) }
								</label>
								<div className="muted" style={ { fontSize: 12 } }>
									{ sprintf( /* translators: %s: business word, like service or client. */ __( 'There is no free time check. It can overlap other %s.', 'bookalia' ), term( 'booking', 'plural' ) ) }
								</div>
							</div>
							<input id="nb-mt" className="tin" style={ { width: 150 } } type="time" step="300" value={ mtime } onChange={ ( e ) => setMtime( e.target.value ) } />
						</div>
					) }
				</div>
			</Section>

			<Section n={ 4 + steps.length } title={ __( 'Status and notes', 'bookalia' ) }>
				<div>
					<div className="flab" style={ { marginBottom: 8 } }>
						{ __( 'Status', 'bookalia' ) }
					</div>
					<div className="seg">
						{ [
							[ 'confirmed', __( 'Confirmed', 'bookalia' ) ],
							[ 'pending', __( 'To confirm', 'bookalia' ) ],
							[ 'completed', __( 'Completed', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( status === o[ 0 ] ? ' on' : '' ) } aria-pressed={ status === o[ 0 ] } onClick={ () => setStatus( o[ 0 ] ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</div>
				{ asked.map( ( f ) => (
					<Ask key={ f.id } f={ f } value={ answers[ f.id ] } error={ answerErrors[ f.id ] } set={ ( v ) => setAnswers( ( a ) => Object.assign( {}, a, { [ f.id ]: v } ) ) } />
				) ) }
				<div className="field">
					<label htmlFor="nb-note">{ __( 'Private note', 'bookalia' ) }</label>
					<textarea id="nb-note" className="tin ta" rows="3" placeholder={ __( 'Never shown to them, e.g. Prefers the warm room', 'bookalia' ) } value={ note } onChange={ ( e ) => setNote( e.target.value ) }></textarea>
				</div>
				<div className="ilist">
					<div className="irow">
						<div className="g">
							<div className="il">{ __( 'Do not send a confirmation', 'bookalia' ) }</div>
							<div className="ihelp">{ __( 'Use for walk ins or when you already told them', 'bookalia' ) }</div>
						</div>
						<button type="button" className={ 'sw' + ( noNotify ? ' on' : '' ) } onClick={ () => setNoNotify( ! noNotify ) } aria-pressed={ noNotify } aria-label={ __( 'Do not send a confirmation', 'bookalia' ) }></button>
					</div>
				</div>
			</Section>

			<Section n={ 5 + steps.length } title={ __( 'Payment', 'bookalia' ) }>
				<div className="row2">
					<div className="field">
						<label htmlFor="nb-add">{ sprintf( /* translators: %s: currency symbol. */ __( 'Additional amount (%s)', 'bookalia' ), ( setup && setup.symbol ) || '$' ) }</label>
						<input id="nb-add" className="tin" type="number" placeholder="0" min="0" value={ add } onChange={ ( e ) => setAdd( e.target.value ) } autoComplete="off" />
					</div>
				</div>
				<div className="inset" style={ { padding: '14px 16px' } }>
					<div className="plines">
						<div>
							<span>{ service ? service.name : term( 'service', 'singular', true ) }</span>
							<span>{ money( service ? service.price_cents : 0, setup ) }</span>
						</div>
						{ picked.map( ( x ) => (
							<div key={ x.id }>
								<span>{ x.name }</span>
								<span>{ money( x.price_cents, setup ) }</span>
							</div>
						) ) }
						{ addN > 0 && (
							<div>
								<span>{ __( 'Additional amount', 'bookalia' ) }</span>
								<span>{ money( addN, setup ) }</span>
							</div>
						) }
						{ xLines.map( ( l ) => (
							<div key={ l[ 0 ] }>
								<span>{ l[ 0 ] }</span>
								<span>{ l[ 1 ] }</span>
							</div>
						) ) }
						<div className="tot">
							<span>{ __( 'Total to pay', 'bookalia' ) }</span>
							<span>{ money( due, setup ) }</span>
						</div>
					</div>
				</div>
				{ applyFilters( 'bookalia.admin.newBookingParts', [], ctx ) }
				{ total > 0 && (
					<div>
						<div className="flab" style={ { marginBottom: 8 } }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'After the %s is made', 'bookalia' ), term( 'booking' ) ) }
						</div>
						<div className="seg">
							{ [
								can( 'payments', 'edit' ) && [ 'paid', __( 'Mark as paid', 'bookalia' ) ],
								[ 'unpaid', __( 'Mark as pending', 'bookalia' ) ],
								[ 'venue', __( 'Do nothing', 'bookalia' ) ],
							].filter( Boolean ).map( ( o ) => (
								<button key={ o[ 0 ] } type="button" className={ 'sb' + ( pay === o[ 0 ] ? ' on' : '' ) } aria-pressed={ pay === o[ 0 ] } onClick={ () => setPay( o[ 0 ] ) }>
									{ o[ 1 ] }
								</button>
							) ) }
						</div>
					</div>
				) }
			</Section>
		</Drawer>
	);
}
