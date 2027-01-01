/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customer accounts on the website (design/Portal.dc.html): sign in with an email code
 * or a password, register, reset password, and the portal (Home, Bookings, Payments,
 * Account). Other portal tabs (tickets, packages, points and more) are an add-on.
 */
import { createElement, createPortal, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import AppOffer from './AppOffer';
import { isStandalone } from './app';
import { api, fm, addDays, niceDay, emailOk, front, initials, loginWays, afterSignIn } from './util';
import { DayStrip, Slots, Qr, CancelWhy, showCancelWhy, useChangeFields, FormExtras, formData } from './parts';
import { term } from './term';

const reload = () => window.location.reload();

// "Remember me": stay signed in after the browser closes.
export function Remember( { on, set } ) {
	return (
		<button type="button" className="bkf-check" aria-pressed={ on } onClick={ () => set( ! on ) }>
			<span className={ 'bkf-ck' + ( on ? ' on' : '' ) }></span>
			<span>{ text( 'login.remember_me', __( 'Remember me', 'bookalia' ) ) }</span>
		</button>
	);
}

// A signed in account whose email was never confirmed: one emailed code opens the bookings
// that are already under this email.
function ProveEmail( { email, message } ) {
	const [ code, setCode ] = useState( '' );
	const [ sent, setSent ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ note, setNote ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const run = ( p ) => {
		setBusy( true );
		setErr( '' );
		return p.catch( ( e ) => setErr( e.message ) ).finally( () => setBusy( false ) );
	};
	const send = () =>
		run(
			api( 'portal/code', { method: 'POST', data: formData( 'code', { email } ), auth: true } ).then( ( r ) => {
				setSent( true );
				setNote( r.message );
			} )
		);
	const verify = () => run( api( 'portal/code/verify', { method: 'POST', data: { email, code: code.trim(), remember: true }, auth: true } ).then( () => window.location.reload() ) );
	return (
		<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
			<h2 className="bkf-title bkf-center">{ text( 'login.confirm_your_email', __( 'Confirm your email', 'bookalia' ) ) }</h2>
			<p className="muted bkf-center" style={ { margin: 0 } }>
				{ message }
			</p>
			<p className="bkf-center" style={ { margin: 0 } }>
				<b dir="ltr">{ email }</b>
			</p>
			{ note && (
				<div className="bkf-ok" role="status">
					{ note }
				</div>
			) }
			{ sent && (
				<div className="bkf-field">
					<label htmlFor="bkf-pv-c">{ text( 'login.code_from_your_email', __( 'Code from your email', 'bookalia' ) ) }</label>
					<input id="bkf-pv-c" className="bkf-in" type="text" inputMode="numeric" autoComplete="one-time-code" maxLength="6" dir="ltr" value={ code } onChange={ ( e ) => setCode( e.target.value.replace( /\D+/g, '' ) ) } onKeyDown={ ( e ) => 'Enter' === e.key && 6 === code.length && verify() } />
				</div>
			) }
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			{ sent ? (
				<Fragment>
					<button type="button" className="bkf-btn pri" disabled={ busy || 6 !== code.length } onClick={ verify }>
						{ text( 'login.confirm', __( 'Confirm', 'bookalia' ) ) }
					</button>
					<button type="button" className="bkf-link" disabled={ busy } onClick={ send }>
						{ text( 'login.send_a_new_code', __( 'Send a new code', 'bookalia' ) ) }
					</button>
				</Fragment>
			) : (
				<button type="button" className="bkf-btn pri" disabled={ busy } onClick={ send }>
					{ text( 'login.send_me_a_code', __( 'Send me a code', 'bookalia' ) ) }
				</button>
			) }
		</section>
	);
}

export function SignIn( { title } ) {
	const ways = loginWays();
	const [ email, setEmail ] = useState( '' );
	const [ code, setCode ] = useState( '' );
	const [ sent, setSent ] = useState( false );
	const [ usePw, setUsePw ] = useState( ! ways.code );
	// Inside the installed app, stay signed in unless the customer unticks it.
	const [ remember, setRemember ] = useState( () => isStandalone() );
	const [ password, setPassword ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ msg, setMsg ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const pages = front().pages || {};

	if ( front().signedIn ) {
		return (
			<div className="bkf-card bkf-done">
				<h2 className="bkf-title">{ text( 'login.you_are_signed_in', __( 'You are signed in', 'bookalia' ) ) }</h2>
				{ pages[ 'my-account' ] && (
					<a className="bkf-btn pri" href={ pages[ 'my-account' ] }>
						{ text( 'login.go_to_my_account', __( 'Go to my account', 'bookalia' ) ) }
					</a>
				) }
			</div>
		);
	}

	const run = ( p ) => {
		setBusy( true );
		setErr( '' );
		return p.catch( ( e ) => setErr( e.message ) ).finally( () => setBusy( false ) );
	};
	const sendCode = () => {
		if ( ! emailOk( email.trim() ) ) {
			setErr( text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) ) );
			return;
		}
		run(
			api( 'portal/code', { method: 'POST', data: formData( 'code', { email: email.trim() } ), auth: true } ).then( ( r ) => {
				setSent( true );
				setMsg( r.message );
			} )
		);
	};
	const verify = () => run( api( 'portal/code/verify', { method: 'POST', data: { email: email.trim(), code, remember }, auth: true } ).then( afterSignIn ) );
	const signPw = () => run( api( 'portal/login', { method: 'POST', data: formData( 'login', { login: email.trim(), password, remember } ), auth: true } ).then( afterSignIn ) );

	if ( ! ways.password && ! ways.code ) {
		return (
			<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
				<h2 className="bkf-title bkf-center">{ title || sprintf( text( 'login.your_account', /* translators: %s: business name. */ __( 'Your %s account', 'bookalia' ) ), front().business || '' ) }</h2>
				<p className="muted bkf-center" style={ { margin: 0 } }>
					{ text( 'login.no_sign_in_needed_use_the', __( 'No sign in needed. Use the links in your booking emails to see, move or cancel your bookings.', 'bookalia' ) ) }
				</p>
				{ pages.book && (
					<a className="bkf-btn pri" href={ pages.book }>
						{ text( 'login.book_now', __( 'Book now', 'bookalia' ) ) }
					</a>
				) }
			</section>
		);
	}

	return (
		<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
			<h2 className="bkf-title bkf-center">{ title || sprintf( text( 'login.your_account', /* translators: %s: business name. */ __( 'Your %s account', 'bookalia' ) ), front().business || '' ) }</h2>
			<p className="muted bkf-center" style={ { margin: 0 } }>
				{ text( 'login.see_and_change_your_bookings', __( 'See and change your bookings.', 'bookalia' ) ) }
			</p>
			{ /* Other ways to sign in from an add-on, like Google or Facebook. */ }
			{ applyFilters( 'bookalia.portal.signInWays', null, { mode: 'signin' } ) }
			<div className="bkf-field">
				<label htmlFor="bkf-l-em">{ usePw ? text( 'login.email_or_username', __( 'Email or username', 'bookalia' ) ) : text( 'login.email', __( 'Email', 'bookalia' ) ) }</label>
				<input id="bkf-l-em" className="bkf-in" type={ usePw ? 'text' : 'email' } value={ email } onChange={ ( e ) => setEmail( e.target.value ) } autoComplete="username" disabled={ sent && ! usePw } />
			</div>
			{ usePw && (
				<div className="bkf-field">
					<label htmlFor="bkf-l-pw">{ text( 'login.password', __( 'Password', 'bookalia' ) ) }</label>
					<input id="bkf-l-pw" className="bkf-in" type="password" value={ password } onChange={ ( e ) => setPassword( e.target.value ) } autoComplete="current-password" onKeyDown={ ( e ) => 'Enter' === e.key && signPw() } />
				</div>
			) }
			{ ! usePw && sent && (
				<Fragment>
					{ msg && <div className="bkf-ok">{ msg }</div> }
					<div className="bkf-field">
						<label htmlFor="bkf-l-code">{ text( 'login.enter_the_6_digit_code', __( 'Enter the 6 digit code', 'bookalia' ) ) }</label>
						<input
							id="bkf-l-code"
							className="bkf-in"
							type="text"
							inputMode="numeric"
							autoComplete="one-time-code"
							maxLength="6"
							value={ code }
							onChange={ ( e ) => setCode( e.target.value.replace( /\D+/g, '' ) ) }
							onKeyDown={ ( e ) => 'Enter' === e.key && verify() }
							style={ { letterSpacing: '0.3em', fontSize: 20, textAlign: 'center' } }
						/>
					</div>
				</Fragment>
			) }
			<Remember on={ remember } set={ setRemember } />
			{ ( usePw || ! sent ) && <FormExtras kind={ usePw ? 'login' : 'code' } error={ err } /> }
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			<div className="bkf-act">
				{ usePw && (
					<button type="button" className="bkf-btn pri grow" disabled={ busy } onClick={ signPw }>
						{ text( 'login.sign_in', __( 'Sign in', 'bookalia' ) ) }
					</button>
				) }
				{ ! usePw && ! sent && (
					<button type="button" className="bkf-btn pri grow" disabled={ busy } onClick={ sendCode }>
						{ text( 'login.send_me_a_code', __( 'Send me a code', 'bookalia' ) ) }
					</button>
				) }
				{ ! usePw && sent && (
					<Fragment>
						<button type="button" className="bkf-btn" disabled={ busy } onClick={ () => setSent( false ) }>
							{ text( 'login.change_email', __( 'Change email', 'bookalia' ) ) }
						</button>
						<button type="button" className="bkf-btn pri grow" disabled={ busy || code.length < 6 } onClick={ verify }>
							{ text( 'login.sign_in', __( 'Sign in', 'bookalia' ) ) }
						</button>
					</Fragment>
				) }
			</div>
			{ ways.password && ways.code && (
				<button
					type="button"
					className="bkf-btn"
					onClick={ () => {
						setUsePw( ! usePw );
						setErr( '' );
					} }
				>
					{ usePw ? text( 'login.email_me_a_code_instead', __( 'Email me a code instead', 'bookalia' ) ) : text( 'login.use_my_password_instead', __( 'Use my password instead', 'bookalia' ) ) }
				</button>
			) }
			<p className="muted bkf-center" style={ { margin: 0, fontSize: 13 } }>
				{ text( 'login.new_here_your_account_is_made', __( 'New here? Your account is made the first time you book.', 'bookalia' ) ) }{ ' ' }
				{ pages.register && ways.password && false !== ways.register && <a href={ pages.register }>{ text( 'login.make_an_account', __( 'Make an account', 'bookalia' ) ) }</a> }
				{ pages[ 'reset-password' ] && usePw && (
					<Fragment>
						{ ' · ' }
						<a href={ pages[ 'reset-password' ] }>{ text( 'login.forgot_your_password', __( 'Forgot your password?', 'bookalia' ) ) }</a>
					</Fragment>
				) }
			</p>
		</section>
	);
}

export function Register() {
	const [ f, setF ] = useState( () => ( { first_name: '', last_name: '', email: new URLSearchParams( window.location.search ).get( 'email' ) || '', password: '' } ) );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const [ sent, setSent ] = useState( false );
	// The account is only made once the email is proven: a 6 digit code goes to it first.
	const [ needCode, setNeedCode ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const pages = front().pages || {};
	if ( sent ) {
		// The email already has an account: it got an email with a sign in link. Same words for
		// everyone, so the form does not tell who has an account.
		return (
			<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
				<h2 className="bkf-title bkf-center">{ text( 'login.check_your_email', __( 'Check your email', 'bookalia' ) ) }</h2>
				<div className="bkf-ok" role="status">
					{ text( 'login.we_sent_you_an_email_with_next_steps', __( 'We sent you an email with what to do next.', 'bookalia' ) ) }
				</div>
				{ pages.login && (
					<a className="bkf-btn pri" href={ pages.login }>
						{ text( 'login.go_to_sign_in', __( 'Go to sign in', 'bookalia' ) ) }
					</a>
				) }
			</section>
		);
	}
	if ( front().signedIn || ! loginWays().password ) {
		return <SignIn />;
	}
	const strong = f.password.length >= 8 && /[A-Za-z]/.test( f.password ) && /\d/.test( f.password );
	const set = ( k ) => ( e ) => setF( Object.assign( {}, f, { [ k ]: e.target.value } ) );
	// "fresh" asks for a new code (the old one ran out, or the email never came).
	const go = ( fresh = false ) => {
		const withCode = needCode && true !== fresh;
		if ( ! f.first_name.trim() || ! emailOk( f.email.trim() ) ) {
			setErr( text( 'errors.add_your_first_name_and_a', __( 'Add your first name and a valid email.', 'bookalia' ) ) );
			return;
		}
		if ( ! strong ) {
			setErr( text( 'errors.use_8_or_more_characters_with', __( 'Use 8 or more characters with letters and numbers.', 'bookalia' ) ) );
			return;
		}
		if ( withCode && code.trim().length < 6 ) {
			setErr( text( 'login.type_the_code_from_your_email', __( 'Type the 6 digit code from your email.', 'bookalia' ) ) );
			return;
		}
		setBusy( true );
		setErr( '' );
		api( 'portal/register', { method: 'POST', data: formData( 'register', Object.assign( {}, f, withCode ? { email_code: code.trim() } : {} ) ), auth: true } )
			.then( ( r ) => {
				if ( r && r.need_code ) {
					// A code is on its way (or, for an email that has an account, an email that says so).
					setNeedCode( true );
					setCode( '' );
					return;
				}
				if ( r && r.check_email ) {
					setSent( true );
					return;
				}
				window.location.href = pages[ 'my-account' ] || window.location.href;
			} )
			.catch( ( e ) => setErr( ( e.fields && e.fields.email_code ) || e.message ) )
			.finally( () => setBusy( false ) );
	};
	// Another email needs its own code.
	const setEmail = ( e ) => {
		setF( Object.assign( {}, f, { email: e.target.value } ) );
		setNeedCode( false );
		setCode( '' );
	};
	return (
		<section className="bkf-card bkf-done" style={ { maxWidth: 480 } }>
			<h2 className="bkf-title bkf-center">{ text( 'login.make_an_account', __( 'Make an account', 'bookalia' ) ) }</h2>
			{ applyFilters( 'bookalia.portal.signInWays', null, { mode: 'register' } ) }
			<div className="bkf-row2">
				<div className="bkf-field">
					<label htmlFor="bkf-r-f">{ text( 'login.first_name', __( 'First name', 'bookalia' ) ) }</label>
					<input id="bkf-r-f" className="bkf-in" type="text" value={ f.first_name } onChange={ set( 'first_name' ) } autoComplete="given-name" />
				</div>
				<div className="bkf-field">
					<label htmlFor="bkf-r-l">{ text( 'login.last_name', __( 'Last name', 'bookalia' ) ) }</label>
					<input id="bkf-r-l" className="bkf-in" type="text" value={ f.last_name } onChange={ set( 'last_name' ) } autoComplete="family-name" />
				</div>
			</div>
			<div className="bkf-field">
				<label htmlFor="bkf-r-e">{ text( 'login.email', __( 'Email', 'bookalia' ) ) }</label>
				<input id="bkf-r-e" className="bkf-in" type="email" value={ f.email } onChange={ setEmail } autoComplete="email" />
			</div>
			<div className="bkf-field">
				<label htmlFor="bkf-r-p">{ text( 'login.password', __( 'Password', 'bookalia' ) ) }</label>
				<input id="bkf-r-p" className="bkf-in" type="password" value={ f.password } onChange={ set( 'password' ) } autoComplete="new-password" />
				<span className="muted" style={ { fontSize: 13 } }>
					{ ! f.password ? text( 'login.at_least_8_characters_with_letters', __( 'At least 8 characters with letters and numbers.', 'bookalia' ) ) : strong ? text( 'login.strong_enough', __( 'Strong enough.', 'bookalia' ) ) : text( 'login.add_more_characters_letters_and_numbers', __( 'Add more characters, letters and numbers.', 'bookalia' ) ) }
				</span>
			</div>
			{ needCode && (
				<Fragment>
					<div className="bkf-ok" role="status">
						{ text( 'login.we_sent_a_code_to_your_email', __( 'We sent an email to this address. Type the 6 digit code from it here to finish.', 'bookalia' ) ) }
					</div>
					<div className="bkf-field">
						<label htmlFor="bkf-r-c">{ text( 'login.code_from_your_email', __( 'Code from your email', 'bookalia' ) ) }</label>
						<input id="bkf-r-c" className="bkf-in" type="text" inputMode="numeric" autoComplete="one-time-code" maxLength="6" dir="ltr" value={ code } onChange={ ( e ) => setCode( e.target.value.replace( /\D+/g, '' ) ) } />
					</div>
					<button type="button" className="bkf-link" disabled={ busy } onClick={ () => go( true ) }>
						{ text( 'login.send_a_new_code', __( 'Send a new code', 'bookalia' ) ) }
					</button>
				</Fragment>
			) }
			<FormExtras kind="register" error={ err } />
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			<button type="button" className="bkf-btn pri" disabled={ busy } onClick={ () => go() }>
				{ text( 'login.make_my_account', __( 'Make my account', 'bookalia' ) ) }
			</button>
			{ pages.login && (
				<p className="muted bkf-center" style={ { margin: 0, fontSize: 13 } }>
					<a href={ pages.login }>{ text( 'login.i_already_have_an_account', __( 'I already have an account', 'bookalia' ) ) }</a>
				</p>
			) }
		</section>
	);
}

// Set a new password from the emailed link (?key=…&login=…). Every other device is
// signed out, and this one is signed in.
function NewPassword( { login, resetKey, first } ) {
	const [ password, setPassword ] = useState( '' );
	const [ done, setDone ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const pages = front().pages || {};
	const strong = password.length >= 8 && /[A-Za-z]/.test( password ) && /\d/.test( password );
	// From the "Your account is ready" email: once the password is saved, open the dashboard.
	if ( done && first && pages[ 'my-account' ] ) {
		window.location.assign( pages[ 'my-account' ] );
		return <p className="bkf-loading">{ text( 'login.opening_your_account', __( 'Opening your account…', 'bookalia' ) ) }</p>;
	}
	if ( done ) {
		return (
			<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
				<h2 className="bkf-title bkf-center">{ text( 'login.your_password_is_changed', __( 'Your password is changed', 'bookalia' ) ) }</h2>
				<div className="bkf-ok" role="status">
					{ text( 'login.you_are_signed_in_here_every', __( 'You are signed in here. Every other device is signed out.', 'bookalia' ) ) }
				</div>
				<a className="bkf-btn pri" href={ pages[ 'my-account' ] || window.location.pathname }>
					{ text( 'login.go_to_my_account', __( 'Go to my account', 'bookalia' ) ) }
				</a>
			</section>
		);
	}
	const go = () => {
		if ( ! strong ) {
			setErr( text( 'errors.use_8_or_more_characters_with', __( 'Use 8 or more characters with letters and numbers.', 'bookalia' ) ) );
			return;
		}
		setBusy( true );
		setErr( '' );
		api( 'portal/reset/new', { method: 'POST', data: { login, key: resetKey, password }, auth: true } )
			.then( () => setDone( true ) )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
			<h2 className="bkf-title bkf-center">{ first ? text( 'login.set_your_password', __( 'Set your password', 'bookalia' ) ) : text( 'login.set_a_new_password', __( 'Set a new password', 'bookalia' ) ) }</h2>
			<p className="muted bkf-center" style={ { margin: 0 } }>
				{ first
					? sprintf(
							/* translators: %s: bookings word, like "bookings". */
							text( 'login.choose_a_password_to_see', __( 'Choose a password for your account. Then you can see and manage your %s any time.', 'bookalia' ) ),
							term( 'booking', 'plural' )
					  )
					: text( 'login.this_signs_you_out_on_every', __( 'This signs you out on every other device.', 'bookalia' ) ) }
			</p>
			<input type="text" className="bkf-hp" value={ login } autoComplete="username" readOnly tabIndex="-1" aria-hidden="true" />
			<div className="bkf-field">
				<label htmlFor="bkf-np">{ text( 'login.new_password', __( 'New password', 'bookalia' ) ) }</label>
				<input id="bkf-np" className="bkf-in" type="password" value={ password } onChange={ ( e ) => setPassword( e.target.value ) } autoComplete="new-password" onKeyDown={ ( e ) => 'Enter' === e.key && go() } />
				<span className="muted" style={ { fontSize: 13 } }>
					{ ! password ? text( 'login.at_least_8_characters_with_letters', __( 'At least 8 characters with letters and numbers.', 'bookalia' ) ) : strong ? text( 'login.strong_enough', __( 'Strong enough.', 'bookalia' ) ) : text( 'login.add_more_characters_letters_and_numbers', __( 'Add more characters, letters and numbers.', 'bookalia' ) ) }
				</span>
			</div>
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			<button type="button" className="bkf-btn pri" disabled={ busy } onClick={ go }>
				{ text( 'login.save_my_new_password', __( 'Save my new password', 'bookalia' ) ) }
			</button>
			{ pages[ 'reset-password' ] && (
				<p className="muted bkf-center" style={ { margin: 0, fontSize: 13 } }>
					<a href={ pages[ 'reset-password' ] }>{ text( 'login.ask_for_a_new_link', __( 'Ask for a new link', 'bookalia' ) ) }</a>
				</p>
			) }
		</section>
	);
}

export function Reset() {
	const [ email, setEmail ] = useState( '' );
	const [ msg, setMsg ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const params = new URLSearchParams( window.location.search );
	if ( ! loginWays().password ) {
		return <SignIn />;
	}
	if ( params.get( 'key' ) && params.get( 'login' ) ) {
		return <NewPassword login={ params.get( 'login' ) } resetKey={ params.get( 'key' ) } first={ '1' === params.get( 'first' ) } />;
	}
	return (
		<section className="bkf-card bkf-done" style={ { maxWidth: 440 } }>
			<h2 className="bkf-title bkf-center">{ text( 'login.reset_your_password', __( 'Reset your password', 'bookalia' ) ) }</h2>
			<p className="muted bkf-center" style={ { margin: 0 } }>
				{ text( 'login.we_email_you_a_link_to', __( 'We email you a link to set a new password. It works for 1 hour.', 'bookalia' ) ) }
			</p>
			<div className="bkf-field">
				<label htmlFor="bkf-rs-e">{ text( 'login.email', __( 'Email', 'bookalia' ) ) }</label>
				<input id="bkf-rs-e" className="bkf-in" type="email" value={ email } onChange={ ( e ) => setEmail( e.target.value ) } autoComplete="email" />
			</div>
			{ msg && <div className="bkf-ok">{ msg }</div> }
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
			{ ! msg && <FormExtras kind="reset" error={ err } /> }
			<button
				type="button"
				className="bkf-btn pri"
				disabled={ busy || !! msg }
				onClick={ () => {
					if ( ! emailOk( email.trim() ) ) {
						setErr( text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) ) );
						return;
					}
					setBusy( true );
					setErr( '' );
					api( 'portal/reset', { method: 'POST', data: formData( 'reset', { email: email.trim() } ), auth: true } )
						.then( ( r ) => setMsg( r.message ) )
						.catch( ( e ) => setErr( e.message ) )
						.finally( () => setBusy( false ) );
				} }
			>
				{ text( 'login.send_me_a_link', __( 'Send me a link', 'bookalia' ) ) }
			</button>
		</section>
	);
}

const ICONS = {
	home: 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
	bookings: 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z',
	payments: 'M3 6h18v12H3zM3 10h18M7 15h3',
	account: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
	out: 'M10 4H5v16h5M15 8l4 4-4 4M19 12H9',
	more: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
	qr: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2M14 18h2v2M18 18h2v2h-2',
	cal: 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zM12 11v6M9 14h6',
	pin: 'M12 21s7-6.3 7-12a7 7 0 0 0-14 0c0 5.7 7 12 7 12zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
	file: 'M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8zM14 3v5h5M9 13h6M9 17h6',
	chev: 'M9 6l6 6-6 6',
	back: 'M15 6l-6 6 6 6',
	plus: 'M12 5v14M5 12h14',
	bell: 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
	card: 'M3 6h18v12H3zM3 10h18M7 15h3',
	box: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
	star: 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z',
	key: 'M15 7a4 4 0 1 0-3.9 5L4 19v2h3v-2h2v-2h2l1.1-1.1A4 4 0 0 0 15 7z',
};
// Icons for the plus sheet's tiles (keys from the booking link page tiles).
// An icon path per tile. Add-ons give their tiles an icon with the filter.
const tileIcon = ( key ) => applyFilters( 'bookalia.portal.tileIcons', {}, ICONS )[ key ] || ICONS.cal;
const Ico = ( { d } ) => (
	<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
		<path d={ d }></path>
	</svg>
);

const TABS = () => [
	[ 'home', text( 'portal.home', __( 'Home', 'bookalia' ) ), ICONS.home ],
	[ 'bookings', term( 'booking', 'plural', true ), ICONS.bookings ],
	[ 'payments', text( 'portal.payments', __( 'Payments', 'bookalia' ) ), ICONS.payments ],
	[ 'account', text( 'portal.account', __( 'Account', 'bookalia' ) ), ICONS.account ],
];

// Sidebar groups on wide screens. Tabs an add-on adds land in the group that fits, else "Your account".
const GROUPS = () => [
	[ 'visits', term( 'booking', 'plural', true ) ],
	[ 'money', __( 'Money', 'bookalia' ) ],
	[ 'you', __( 'Your account', 'bookalia' ) ],
];
// Which group a tab is in: visits, money or you. Add-ons place their own tabs with the filter.
const groupOf = ( key ) => applyFilters( 'bookalia.portal.tabGroups', { home: 'visits', bookings: 'visits', payments: 'money' } )[ key ] || 'you';

/**
 * On phones the portal menu sits fixed at the bottom of the screen. The portal box is a CSS
 * container (and themes may add transforms), which would trap a fixed menu inside it, so the
 * menu is moved into its own holder on <body>. The holder copies the classes and inline style
 * of the nearest .bkf so the colours, corners and fonts stay the same.
 *
 * @param {Object}  root  Ref of the portal box.
 * @param {boolean} ready True once the portal box is on the page.
 * @return {Element|null} The holder while on a phone, else null.
 */
function usePhoneDock( root, ready ) {
	const [ dock, setDock ] = useState( null );
	useEffect( () => {
		if ( ! ready || ! window.matchMedia || ! root.current ) {
			return undefined;
		}
		const mq = window.matchMedia( '(max-width: 767px)' );
		let el = null;
		const sync = () => {
			if ( mq.matches && ! el ) {
				const host = root.current && root.current.closest( '.bkf' );
				el = document.createElement( 'div' );
				el.className = ( host ? host.className : 'bkf' ) + ' bkf-dock';
				if ( host && host.getAttribute( 'style' ) ) {
					el.setAttribute( 'style', host.getAttribute( 'style' ) );
				}
				if ( host && host.getAttribute( 'dir' ) ) {
					el.setAttribute( 'dir', host.getAttribute( 'dir' ) );
				}
				document.body.appendChild( el );
				document.body.classList.add( 'bkf-dock-on' );
				setDock( el );
			} else if ( ! mq.matches && el ) {
				el.remove();
				el = null;
				document.body.classList.remove( 'bkf-dock-on' );
				setDock( null );
			}
		};
		sync();
		if ( mq.addEventListener ) {
			mq.addEventListener( 'change', sync );
		}
		return () => {
			if ( mq.removeEventListener ) {
				mq.removeEventListener( 'change', sync );
			}
			if ( el ) {
				el.remove();
				document.body.classList.remove( 'bkf-dock-on' );
			}
		};
	}, [ ready ] );
	return dock;
}

export function Portal( { options } ) {
	const only = options && options.only;
	// A link can open a tab, like ?bk_portal=learning (an add-on's Learning tab).
	const [ asked, setTab ] = useState( () => new URLSearchParams( window.location.search ).get( 'bk_portal' ) || 'home' );
	const [ me, setMe ] = useState( null );
	const [ err, setErr ] = useState( '' );
	// The account's email must be confirmed once before the bookings under it open.
	const [ prove, setProve ] = useState( null );
	const [ stamp, setStamp ] = useState( 0 );
	const root = useRef( null );
	const [ more, setMore ] = useState( false );
	const [ adding, setAdding ] = useState( false );
	// A Book or buy tile opened inside the portal (the form shows here, not on its own page).
	const [ shop, setShop ] = useState( null );
	const [ home, setHome ] = useState( null );
	const dock = usePhoneDock( root, !! me && ! ( options && options.only ) );

	useEffect( () => {
		if ( ! front().signedIn ) {
			return;
		}
		api( 'portal/me', { auth: true } )
			.then( setMe )
			.catch( ( e ) => {
				if ( 'bookalia_prove_email' === e.code ) {
					setProve( { email: String( ( e.data && e.data.email ) || '' ), message: e.message } );
					return;
				}
				setErr( e.message );
			} );
		// The dashboard's live numbers, activity and the plus button's links.
		api( 'portal/home', { auth: true } )
			.then( setHome )
			.catch( () => setHome( { activity: [], add: [], active: [], tiles: [] } ) );
	}, [ stamp ] );

	if ( ! front().signedIn ) {
		return <SignIn />;
	}
	if ( prove ) {
		return <ProveEmail email={ prove.email } message={ prove.message } />;
	}
	if ( err ) {
		return <div className="bkf-err">{ err }</div>;
	}
	if ( ! me ) {
		return <p className="bkf-loading">{ text( 'portal.loading_your_account', __( 'Loading your account…', 'bookalia' ) ) }</p>;
	}
	const refresh = () => setStamp( stamp + 1 );
	const name = ( me.customer.first_name + ' ' + me.customer.last_name ).trim();
	// Each extra tab from an add-on: [ key, label, icon path, render ].
	const tabs = applyFilters( 'bookalia.portal.tabs', TABS(), me );
	const tab = tabs.some( ( t ) => t[ 0 ] === asked ) ? asked : 'home';
	const extra = tabs.find( ( t ) => t[ 0 ] === tab && t[ 3 ] );
	// [bookalia_my_bookings] shows just the list of bookings.
	if ( 'bookings' === only ) {
		return (
			<div className="bkf-portal bkf-only">
				<Bookings policy={ me.policy } onChanged={ refresh } />
			</div>
		);
	}
	// An add-on shortcode can show one extra tab on its own, like [bookalia_my_points].
	const alone = only ? tabs.find( ( t ) => t[ 0 ] === only && t[ 3 ] ) : null;
	if ( only ) {
		return (
			<div className={ 'bkf-portal bkf-only bkf-only-' + only }>
				{ alone ? alone[ 3 ]( me, options ) : <p className="bkf-none">{ text( 'portal.nothing_to_show_yet', __( 'Nothing to show yet.', 'bookalia' ) ) }</p> }
			</div>
		);
	}

	const nav = (
				<nav className="bkf-pnav" aria-label={ text( 'portal.my_account', __( 'My account', 'bookalia' ) ) }>
					<div className="bkf-who">
						<span className="bkf-av">{ initials( name ) }</span>
						<b>{ name }</b>
						<small>{ me.customer.email }</small>
					</div>
					{ GROUPS().map( ( g ) => {
						const inGroup = tabs.filter( ( t ) => groupOf( t[ 0 ] ) === g[ 0 ] );
						return inGroup.length ? (
							<div key={ g[ 0 ] } className="bkf-pgroup" role="group" aria-label={ g[ 1 ] }>
								<span className="bkf-pglab" aria-hidden="true">
									{ g[ 1 ] }
								</span>
								{ inGroup.map( ( t ) => (
									<button key={ t[ 0 ] } type="button" aria-current={ tab === t[ 0 ] ? 'page' : undefined } onClick={ () => goTab( t[ 0 ] ) }>
										<Ico d={ t[ 2 ] } />
										<span>{ t[ 1 ] }</span>
									</button>
								) ) }
							</div>
						) : null;
					} ) }
					<button type="button" className="bkf-pout" onClick={ () => api( 'portal/logout', { method: 'POST', auth: true } ).finally( reload ) }>
						<Ico d={ ICONS.out } />
						{ text( 'portal.sign_out', __( 'Sign out', 'bookalia' ) ) }
					</button>
				</nav>
	);
	const toTop = () => {
		if ( dock && root.current && root.current.scrollIntoView ) {
			root.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} else if ( root.current && root.current.getBoundingClientRect && root.current.getBoundingClientRect().top < 0 ) {
			root.current.scrollIntoView( { block: 'start' } );
		}
	};
	const openTile = ( t, e ) => {
		if ( ! canOpenHere( t ) ) {
			return;
		}
		if ( e ) {
			e.preventDefault();
		}
		setAdding( false );
		setMore( false );
		setShop( t );
		toTop();
	};
	// Add-ons (gift cards, packages, memberships, events) open their Buy and Book buttons here
	// too: window.bookaliaPortalOpen( 'gifts' ) opens that Book or buy tile in the portal and says
	// whether it did, so the button keeps its own link when it can not.
	// (Set on every render, after the early returns, so it always sees the latest tiles.)
	const tiles = ( home && home.add ) || [];
	window.bookaliaPortalOpen = ( key, pick ) => {
		const t = tiles.find( ( x ) => x.key === key || ( x.tab && x.tab === key ) );
		if ( ! t || ! canOpenHere( t ) ) {
			return false;
		}
		// pick.service: start the form on that service (Book again).
		openTile( pick && pick.service ? Object.assign( {}, t, { service: pick.service, key: t.key + '-' + pick.service } ) : t );
		return true;
	};
	const goTab = ( key ) => {
		setTab( key );
		setMore( false );
		setShop( null );
		if ( dock && root.current && root.current.scrollIntoView ) {
			root.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	};

	// Phones: a floating pill with Home, Bookings, Payments, Account and More, and a round plus
	// button beside it for booking or buying. More opens a list with the rest.
	// Messages stays in More, since the chat button already floats on the page.
	const phoneNav = () => {
		const first = [ 'home', 'bookings', 'payments', 'account' ];
		const main = first.map( ( k ) => tabs.find( ( t ) => t[ 0 ] === k ) ).filter( Boolean );
		const rest = tabs.filter( ( t ) => ! main.includes( t ) );
		const inRest = rest.some( ( t ) => t[ 0 ] === tab );
		const signOut = () => api( 'portal/logout', { method: 'POST', auth: true } ).finally( reload );
		const label = __( 'More', 'bookalia' );
		return (
			<Fragment>
				{ more && <button type="button" className="bkf-more-bg" aria-label={ __( 'Close', 'bookalia' ) } onClick={ () => setMore( false ) } /> }
				{ more && (
					<div className="bkf-more bkf-msheet" id="bkf-more" role="menu" aria-label={ label }>
						<div className="bkf-mhead">
							<span className="bkf-av">{ initials( name ) }</span>
							<span className="bkf-mwho">
								<b>{ name }</b>
								<small>{ me.customer.email }</small>
							</span>
						</div>
						{ GROUPS().map( ( g ) => {
							const inGroup = rest.filter( ( t ) => groupOf( t[ 0 ] ) === g[ 0 ] );
							return inGroup.length ? (
								<div key={ g[ 0 ] } className="bkf-mgroup" role="group" aria-label={ g[ 1 ] }>
									<span className="bkf-mglab" aria-hidden="true">
										{ g[ 1 ] }
									</span>
									<div className="bkf-mlist">
										{ inGroup.map( ( t ) => (
											<button key={ t[ 0 ] } type="button" role="menuitem" aria-current={ tab === t[ 0 ] ? 'page' : undefined } onClick={ () => goTab( t[ 0 ] ) }>
												<span className="bkf-mico">
													<Ico d={ t[ 2 ] } />
												</span>
												<span className="bkf-mtx">{ t[ 1 ] }</span>
												<span className="bkf-mchev" aria-hidden="true">
													<Ico d={ ICONS.chev } />
												</span>
											</button>
										) ) }
									</div>
								</div>
							) : null;
						} ) }
						<div className="bkf-mlist">
							<button type="button" role="menuitem" className="out" onClick={ signOut }>
								<span className="bkf-mico">
									<Ico d={ ICONS.out } />
								</span>
								<span className="bkf-mtx">{ text( 'portal.sign_out', __( 'Sign out', 'bookalia' ) ) }</span>
							</button>
						</div>
					</div>
				) }
				<div className="bkf-tabbar">
					<nav className="bkf-pnav bkf-pnav4" aria-label={ text( 'portal.my_account', __( 'My account', 'bookalia' ) ) }>
						{ main.map( ( t ) => (
							<button key={ t[ 0 ] } type="button" aria-label={ t[ 1 ] } aria-current={ tab === t[ 0 ] && ! more ? 'page' : undefined } onClick={ () => goTab( t[ 0 ] ) }>
								<Ico d={ t[ 2 ] } />
								<span aria-hidden="true">{ t[ 1 ] }</span>
							</button>
						) ) }
						<button type="button" aria-label={ label } aria-expanded={ more } aria-controls="bkf-more" aria-current={ inRest || more ? 'page' : undefined } onClick={ () => setMore( ! more ) }>
							<Ico d={ ICONS.more } />
							<span aria-hidden="true">{ label }</span>
						</button>
					</nav>
					{ home && ( home.add || [] ).length > 0 && (
						<button type="button" className="bkf-plus" aria-haspopup="dialog" aria-expanded={ adding } onClick={ () => {
								setMore( false );
								setAdding( true );
							} } aria-label={ __( 'Book or buy', 'bookalia' ) }>
							<Ico d={ ICONS.plus } />
						</button>
					) }
				</div>
				{ adding && <AddSheet items={ home.add } onOpen={ openTile } onClose={ () => setAdding( false ) } /> }
			</Fragment>
		);
	};

	return (
		<div className={ 'bkf-portal' + ( dock ? ' bkf-docked' : '' ) } ref={ root }>
			<div className="bkf-ptl">
				{ dock ? createPortal( phoneNav(), dock ) : nav }
				{ shop ? (
					// Not inside .bkf-pm: the portal's glass card rules would reach the form's own
					// cards and trap its phone sheets (a blur makes fixed panels stay in the card).
					<div className="bkf-pshop" key={ 'shop-' + shop.key }>
						<Shop tile={ shop } onBack={ () => {
								setShop( null );
								refresh();
							} } />
					</div>
				) : (
					<div className="bkf-pm" key={ tab }>
						{ 'home' === tab && <Home me={ me } home={ home } phone={ !! dock } tabs={ tabs } onChanged={ refresh } go={ goTab } onOpen={ openTile } /> }
						{ 'bookings' === tab && <Bookings policy={ me.policy } onChanged={ refresh } /> }
						{ 'payments' === tab && <Payments /> }
						{ 'account' === tab && <Account me={ me } onSaved={ refresh } /> }
						{ extra && extra[ 3 ]( me ) }
					</div>
				) }
			</div>
		</div>
	);
}

const daysAway = ( date ) => {
	const a = new Date( date + 'T12:00:00' );
	const b = new Date();
	b.setHours( 12, 0, 0, 0 );
	return Math.max( 0, Math.round( ( a - b ) / 86400000 ) );
};

/**
 * The plus button's sheet: big tiles to book or buy (book, memberships, gift cards, events and the
 * rest the business offers). Slides up over a dim backdrop; closes on the backdrop, Escape or a
 * swipe down. Focus stays inside while it is open.
 *
 * @param {Object}   props         Props.
 * @param {Array}    props.items   Tiles: key, title, hint, tab, view, url.
 * @param {Function} props.onOpen  Open a tile inside the portal.
 * @param {Function} props.onClose Close.
 */
function AddSheet( { items, onOpen, onClose } ) {
	const box = useRef( null );
	const startY = useRef( null );
	const [ drag, setDrag ] = useState( 0 );
	useEffect( () => {
		const was = document.activeElement;
		// The chat button would float over the tiles: hidden while the sheet is open.
		document.body.classList.add( 'bkf-sheet-open' );
		const first = box.current && box.current.querySelector( 'a,button' );
		if ( first ) {
			first.focus();
		}
		const onKey = ( e ) => {
			if ( 'Escape' === e.key ) {
				onClose();
			} else if ( 'Tab' === e.key && box.current ) {
				const all = [ ...box.current.querySelectorAll( 'a,button' ) ];
				const a = all[ 0 ];
				const z = all[ all.length - 1 ];
				if ( e.shiftKey && document.activeElement === a ) {
					e.preventDefault();
					z.focus();
				} else if ( ! e.shiftKey && document.activeElement === z ) {
					e.preventDefault();
					a.focus();
				}
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.body.classList.remove( 'bkf-sheet-open' );
			if ( was && was.focus ) {
				was.focus();
			}
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	return (
		<Fragment>
			<button type="button" className="bkf-sheet-bg" aria-label={ __( 'Close', 'bookalia' ) } onClick={ onClose } />
			<div
				className="bkf-sheet"
				role="dialog"
				aria-modal="true"
				aria-label={ __( 'Book or buy', 'bookalia' ) }
				ref={ box }
				style={ drag ? { transform: 'translateY(' + drag + 'px)' } : undefined }
				onTouchStart={ ( e ) => ( startY.current = e.touches[ 0 ].clientY ) }
				onTouchMove={ ( e ) => null !== startY.current && setDrag( Math.max( 0, e.touches[ 0 ].clientY - startY.current ) ) }
				onTouchEnd={ () => {
					startY.current = null;
					if ( drag > 90 ) {
						onClose();
					} else {
						setDrag( 0 );
					}
				} }
			>
				<span className="bkf-sheet-handle" aria-hidden="true"></span>
				<h3 className="bkf-sheet-t">{ __( 'Book or buy', 'bookalia' ) }</h3>
				<div className="bkf-sheet-grid">
					{ items.map( ( t ) => (
						<a key={ t.key } className="bkf-sheet-tile" href={ t.url } onClick={ ( e ) => onOpen( t, e ) }>
							<span className="bkf-sheet-ico" aria-hidden="true">
								<Ico d={ tileIcon( t.key ) } />
							</span>
							<b>{ t.title }</b>
							{ t.hint && <small>{ t.hint }</small> }
						</a>
					) ) }
				</div>
			</div>
		</Fragment>
	);
}

/**
 * Book again inside My account: opens the booking form here on the same service. Follows the
 * link when the portal can not open it.
 *
 * @param {string} url Rebook link (with ?service=).
 * @param {Event}  e   Click.
 */
function bookAgain( url, e ) {
	let service = 0;
	try {
		service = parseInt( new URL( url, window.location.href ).searchParams.get( 'service' ) || '0', 10 );
	} catch {
		service = 0;
	}
	if ( window.bookaliaPortalOpen && window.bookaliaPortalOpen( 'book', service ? { service } : null ) && e ) {
		e.preventDefault();
	}
}

/**
 * Whether a Book or buy tile can open inside the portal: the booking form, a booking form tab
 * (gift cards, packages and the rest) or a website part that is on this page.
 *
 * @param {Object} t Tile.
 * @return {boolean} It can.
 */
function canOpenHere( t ) {
	const ui = window.bookaliaFrontUI;
	if ( ! t || ! ui || ! ui.mount ) {
		return false;
	}
	const view = t.view || 'form';
	return 'form' === view || !! ui.has?.( view );
}

/**
 * A Book or buy tile opened inside the portal: a Back button, the title and the form itself,
 * the same one the website page or popup shows.
 *
 * @param {Object}   props        Props.
 * @param {Object}   props.tile   Tile: key, title, tab, view.
 * @param {Function} props.onBack Back to the portal.
 */
function Shop( { tile, onBack } ) {
	const box = useRef( null );
	useEffect( () => {
		const ui = window.bookaliaFrontUI;
		if ( ! box.current || ! ui || ! ui.mount ) {
			return;
		}
		const el = document.createElement( 'div' );
		// bkf-p: inside My account it takes the account panel's look (colours), not the booking form's.
		el.className = 'bkf bkf-p' + ( 'site' === ( window.bookaliaPopup || {} ).heading ? ' hsite' : '' );
		el.setAttribute( 'data-bookalia', tile.view || 'form' );
		// portal: parts can fit the portal, like packages as a grid instead of a slider.
		const opts = tile.tab ? { tab: tile.tab, alone: 1, portal: 1 } : { portal: 1 };
		if ( tile.service ) {
			opts.service = tile.service;
		}
		el.setAttribute( 'data-options', JSON.stringify( opts ) );
		box.current.appendChild( el );
		const off = ui.mount( el );
		const head = box.current.parentNode && box.current.parentNode.querySelector( 'h2' );
		if ( head ) {
			head.focus();
		}
		return () => {
			// Unmount after this render pass, so React never removes a root while it renders.
			window.setTimeout( () => {
				if ( off ) {
					off();
				}
				el.remove();
			} );
		};
	}, [ tile.key ] ); // eslint-disable-line react-hooks/exhaustive-deps
	return (
		<section className="bkf-shop">
			<div className="bkf-shop-h">
				<button type="button" className="bkf-link bkf-shop-back" onClick={ onBack }>
					<Ico d={ ICONS.back } />
					<span>{ text( 'portal.back', __( 'Back', 'bookalia' ) ) }</span>
				</button>
				<h2 tabIndex="-1">{ tile.title }</h2>
			</div>
			<div className="bkf-shop-b" ref={ box } />
		</section>
	);
}

// One activity row: a round icon, title and date, and the amount (green plus, red minus).
function ActivityRow( { a } ) {
	const icon = { booking: ICONS.cal, payment: ICONS.payments, refund: ICONS.payments, points: ICONS.star }[ a.kind ] || ICONS.file;
	const when = String( a.date || '' );
	return (
		<li className={ 'bkf-act-row is-' + a.kind }>
			<span className="bkf-act-ico" aria-hidden="true">
				<Ico d={ icon } />
			</span>
			<span className="bkf-act-tx">
				<b>{ a.title }</b>
				<small>{ when ? niceDay( when.slice( 0, 10 ) ) + ( when.length > 10 ? ', ' + fm( when.slice( 11, 16 ) ) : '' ) : '' }</small>
			</span>
			<span className="bkf-act-amt">
				<b className={ '+' === a.sign ? 'is-plus' : '-' === a.sign ? 'is-minus' : '' }>{ ( '-' === a.sign ? '-' : '' ) + a.amount }</b>
				{ a.label && <small>{ a.label }</small> }
			</span>
		</li>
	);
}

// The balance card an add-on fills in, like points or credit.
function Balance( { home, go } ) {
	const b = home && home.balance;
	if ( ! b ) {
		return null;
	}
	return (
		<section className="bkf-card bkf-bal">
			<div className="bkf-bal-main">
				<small className="bkf-bal-lab">{ text( 'portal.your_balance', __( 'Your balance', 'bookalia' ) ) }</small>
				<p className="bkf-bal-big">
					<b>{ b.value }</b>
					{ b.unit && <span>{ b.unit }</span> }
				</p>
				<small className="bkf-bal-note">{ b.note }</small>
			</div>
			{ home.credit && (
				<button type="button" className="bkf-bal-side" onClick={ () => go( home.credit.tab ) }>
					<small>{ home.credit.label }</small>
					<b>{ home.credit.value }</b>
				</button>
			) }
			{ b.tab && (
				<button type="button" className="bkf-bal-link" onClick={ () => go( b.tab ) }>
					{ b.link }
				</button>
			) }
		</section>
	);
}

function Activity( { home, go } ) {
	const list = ( home && home.activity ) || [];
	if ( ! list.length ) {
		return null;
	}
	return (
		<section className="bkf-card bkf-act">
			<div className="bkf-sech">
				<h3>{ text( 'portal.recent_activity', __( 'Recent activity', 'bookalia' ) ) }</h3>
				<button type="button" className="bkf-link" onClick={ () => go( 'payments' ) }>
					{ text( 'portal.see_all', __( 'See all', 'bookalia' ) ) }
				</button>
			</div>
			<ul className="bkf-act-list">
				{ list.map( ( a, i ) => (
					<ActivityRow key={ i } a={ a } />
				) ) }
			</ul>
		</section>
	);
}

function Home( { me, home, phone, tabs, onChanged, go, onOpen } ) {
	const n = me.next;
	const away = n ? daysAway( n.date ) : 0;
	const side = applyFilters( 'bookalia.portal.homeCards', [], me, go );
	const name = ( me.customer.first_name + ' ' + me.customer.last_name ).trim();
	const h = home || { activity: [], active: [], tiles: [] };
	// Book now and the other Book or buy buttons open inside the portal when they can.
	const openHere = ( key, e ) => {
		const t = ( h.add || [] ).find( ( x ) => x.key === key );
		if ( t && onOpen ) {
			onOpen( t, e );
		}
	};
	const hasMsgs = ( tabs || [] ).some( ( t ) => 'messages' === t[ 0 ] );
	// The bell opens the website chat when it is on the page, else the Messages tab.
	const hasChat = !! document.getElementById( 'bookalia-chat' );
	const openChat = () => {
		const fab = document.querySelector( '.bkc-fab' );
		if ( fab && 'false' === fab.getAttribute( 'aria-expanded' ) ) {
			fab.click();
		} else if ( ! fab && hasMsgs ) {
			go( 'messages' );
		}
	};
	const sub = (
		<p className="bkf-hisub">
			{ ! n && text( 'portal.you_have_no_visits_booked', __( 'You have no visits booked.', 'bookalia' ) ) }
			{ n && ( 0 === away ? text( 'portal.your_next_visit_is_today', __( 'Your next visit is today.', 'bookalia' ) ) : sprintf( /* translators: %d: days. */ _n( 'Your next visit is in %d day.', 'Your next visit is in %d days.', away, 'bookalia' ), away ) ) }
		</p>
	);
	const next = n ? (
		<NextCard b={ n } away={ away } onChanged={ onChanged } />
	) : (
		<section className="bkf-card bkf-empty">
			<span className="bkf-emico" aria-hidden="true">
				<Ico d={ ICONS.cal } />
			</span>
			<h3>{ text( 'portal.nothing_booked_yet', __( 'Nothing booked yet', 'bookalia' ) ) }</h3>
			<p className="muted">{ sprintf( text( 'portal.pick_a_time_that_suits_you', /* translators: %s: business word for service. */ __( 'Pick a %s and a time that suits you.', 'bookalia' ) ), term( 'service' ) ) }</p>
			{ me.book_url && (
				<a className="bkf-btn pri" href={ me.book_url } onClick={ ( e ) => openHere( 'book', e ) }>
					{ text( 'portal.book_now', __( 'Book now', 'bookalia' ) ) }
				</a>
			) }
		</section>
	);
	// Anything else going on: money to pay, and what add-ons add.
	const active = [];
	if ( h.due ) {
		active.push(
			<li key="due" className="bkf-arow is-due">
				<span className="bkf-act-ico" aria-hidden="true">
					<Ico d={ ICONS.payments } />
				</span>
				<span className="bkf-act-tx">
					<b>{ sprintf( text( 'portal.amount_to_pay', /* translators: %s: amount. */ __( '%s to pay', 'bookalia' ) ), h.due ) }</b>
					<small>{ text( 'portal.pay_online_or_at_the_shop', __( 'Pay online or at the shop', 'bookalia' ) ) }</small>
				</span>
				<button type="button" className="bkf-btn pri" onClick={ () => go( 'payments' ) }>
					{ text( 'portal.pay_now_button', __( 'Pay now', 'bookalia' ) ) }
				</button>
			</li>
		);
	}
	( h.active || [] ).forEach( ( x, i ) =>
		active.push(
			<li key={ 'a' + i } className="bkf-arow">
				<button type="button" className="bkf-arow-btn" onClick={ () => go( x.tab ) }>
					<span className="bkf-act-ico" aria-hidden="true">
						<Ico d={ ICONS[ x.icon ] || ICONS.box } />
					</span>
					<span className="bkf-act-tx">
						<b>{ x.title }</b>
						<small>{ x.text }</small>
					</span>
					<span className="bkf-mchev" aria-hidden="true">
						<Ico d={ ICONS.chev } />
					</span>
				</button>
			</li>
		)
	);
	const more = ( h.tiles || [] )[ 0 ]; // A tile from an add-on.
	const quick = [
		me.book_url && { key: 'book', icon: ICONS.cal, title: text( 'portal.book_now', __( 'Book now', 'bookalia' ) ), line: sprintf( /* translators: %s: business word for service. */ __( 'Pick a %s', 'bookalia' ), term( 'service' ) ), url: me.book_url, main: true },
		{ key: 'bookings', icon: ICONS.bookings, title: term( 'booking', 'plural', true ), line: h.upcoming ? sprintf( /* translators: %d: number coming up. */ _n( '%d coming up', '%d coming up', h.upcoming, 'bookalia' ), h.upcoming ) : __( 'None coming up', 'bookalia' ), tab: 'bookings' },
		{ key: 'payments', icon: ICONS.payments, title: text( 'portal.payments', __( 'Payments', 'bookalia' ) ), line: h.due ? sprintf( /* translators: %s: amount. */ __( '%s to pay', 'bookalia' ), h.due ) : __( 'All paid', 'bookalia' ), tab: 'payments' },
		more ? { key: more.key, icon: ICONS[ more.icon ] || ICONS.box, title: more.title, line: more.text, tab: more.tab } : { key: 'account', icon: ICONS.account, title: text( 'portal.account', __( 'Account', 'bookalia' ) ), line: __( 'Your details', 'bookalia' ), tab: 'account' },
	].filter( Boolean );
	const quickGrid = (
		<section className="bkf-qa">
			<div className="bkf-sech">
				<h3>{ text( 'portal.quick_actions', __( 'Quick actions', 'bookalia' ) ) }</h3>
			</div>
			<div className="bkf-qa-grid">
				{ quick.map( ( q ) =>
					q.url ? (
						<a key={ q.key } className={ 'bkf-qa-tile' + ( q.main ? ' is-main' : '' ) } href={ q.url } onClick={ ( e ) => openHere( q.key, e ) }>
							<span className="bkf-qa-ico" aria-hidden="true">
								<Ico d={ q.icon } />
							</span>
							<b>{ q.title }</b>
							<small>{ q.line }</small>
						</a>
					) : (
						<button key={ q.key } type="button" className="bkf-qa-tile" onClick={ () => go( q.tab ) }>
							<span className="bkf-qa-ico" aria-hidden="true">
								<Ico d={ q.icon } />
							</span>
							<b>{ q.title }</b>
							<small>{ q.line }</small>
						</button>
					)
				) }
			</div>
		</section>
	);

	if ( phone ) {
		return (
			<div className="bkf-home bkf-dash">
				<header className="bkf-dash-head">
					<span className="bkf-av">{ initials( name ) }</span>
					<span className="bkf-dash-who">
						<small>{ h.hello || __( 'Hello', 'bookalia' ) }</small>
						<b>{ me.customer.first_name }</b>
					</span>
					{ ( hasChat || hasMsgs ) && (
						<button type="button" className="bkf-dash-bell" onClick={ openChat } aria-label={ text( 'portal.messages', __( 'Messages', 'bookalia' ) ) }>
							<Ico d={ ICONS.bell } />
						</button>
					) }
				</header>
				<Balance home={ h } go={ go } />
				{ next }
				{ active.length > 0 && <ul className="bkf-alist">{ active }</ul> }
				{ quickGrid }
				<Activity home={ h } go={ go } />
				{ side }
			</div>
		);
	}

	return (
		<div className="bkf-home">
			<header className="bkf-hhead">
				<h2 className="bkf-hi">{ sprintf( text( 'portal.hi', /* translators: %s: first name. */ __( 'Hi %s', 'bookalia' ) ), me.customer.first_name ) }</h2>
				{ sub }
			</header>
			<div className="bkf-hgrid">
				<div className="bkf-hmain">
					{ next }
					{ active.length > 0 && <ul className="bkf-alist">{ active }</ul> }
					{ quickGrid }
					<Activity home={ h } go={ go } />
					{ me.again.length > 0 && (
						<section className="bkf-card bkf-again">
							<h3>{ text( 'portal.book_again', __( 'Book again', 'bookalia' ) ) }</h3>
							<div className="bkf-againl">
								{ me.again.map( ( a ) => (
									<a key={ a.id } className="bkf-againi" href={ a.url } onClick={ ( e ) => bookAgain( a.url, e ) }>
										<span className="bkf-againt">{ a.name }</span>
										<span className="bkf-againb">{ text( 'portal.book', __( 'Book', 'bookalia' ) ) }</span>
									</a>
								) ) }
							</div>
						</section>
					) }
				</div>
				<aside className="bkf-hside">
					<Balance home={ h } go={ go } />
					{ ( h.add || [] ).length > 1 && (
						<section className="bkf-card bkf-buy">
							<h3>{ __( 'Book or buy', 'bookalia' ) }</h3>
							<div className="bkf-buy-l">
								{ h.add.map( ( t ) => (
									<a key={ t.key } className="bkf-buy-i" href={ t.url } onClick={ ( e ) => onOpen( t, e ) }>
										<span className="bkf-act-ico" aria-hidden="true">
											<Ico d={ tileIcon( t.key ) } />
										</span>
										<span>{ t.title }</span>
										<span className="bkf-mchev" aria-hidden="true">
											<Ico d={ ICONS.chev } />
										</span>
									</a>
								) ) }
							</div>
						</section>
					) }
					<AppOffer who={ {} } />
					{ /* Cards from an add-on, like a birthday discount, a saved card or a passkey tip. */ }
					{ side }
				</aside>
			</div>
		</div>
	);
}

function NextCard( { b, away, onChanged } ) {
	const [ mode, setMode ] = useState( '' ); // "", "move", "cancel" or "qr".
	const [ days, setDays ] = useState( null );
	const [ day, setDay ] = useState( b.date );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const [ fields, extra, clearExtra ] = useChangeFields( b );
	const [ why, setWhy ] = useState( { reason: '', note: '' } );
	useEffect( () => {
		if ( 'move' !== mode || days ) {
			return;
		}
		const from = addDays( b.date, -3 ) > new Date().toISOString().slice( 0, 10 ) ? addDays( b.date, -3 ) : new Date().toISOString().slice( 0, 10 );
		api( 'public/booking/' + b.id + '/times', { query: { from, to: addDays( from, 20 ) }, token: b.token } )
			.then( ( d ) => {
				const map = {};
				d.days.forEach( ( x ) => ( map[ x.date ] = x.times ) );
				setDays( map );
			} )
			.catch( ( e ) => {
				setDays( {} );
				setErr( e.message );
			} );
	}, [ mode ] ); // eslint-disable-line react-hooks/exhaustive-deps
	const act = ( path, data ) => {
		setBusy( true );
		setErr( '' );
		api( 'public/booking/' + b.id + '/' + path, { method: 'POST', data: Object.assign( { token: b.token }, data, extra ) } )
			.then( () => {
				clearExtra();
				setMode( '' );
				setDays( null );
				onChanged();
			} )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<section className="bkf-next" aria-label={ text( 'portal.your_next_visit', __( 'Your next visit', 'bookalia' ) ) }>
			<div className="bkf-nx">
				<div className="bkf-cnt">
					<b>{ away }</b>
					<small>{ _n( 'day', 'days', away, 'bookalia' ) }</small>
				</div>
				<div style={ { minWidth: 0 } }>
					<h3>{ b.service }</h3>
					<p>{ niceDay( b.date ) + ', ' + fm( b.time ) }</p>
					{ b.staff && <p>{ sprintf( text( 'portal.with', /* translators: %s: staff name. */ __( 'With %s', 'bookalia' ) ), b.staff ) }</p> }
					{ b.due_cents > 0 && <p>{ sprintf( text( 'portal.to_pay_at_the_shop', /* translators: %s: amount. */ __( '%s to pay at the shop', 'bookalia' ) ), b.due ) }</p> }
					{ b.change_until && (
						<p className="bkf-small">
							{ b.can_change
								? sprintf( text( 'portal.free_to_change_until', /* translators: %s: day and time. */ __( 'Free to change until %s', 'bookalia' ) ), niceDay( b.change_until.slice( 0, 10 ) ) + ', ' + fm( b.change_until.slice( 11, 16 ) ) )
								: text( 'portal.too_close_to_change_online_please', __( 'Too close to change online. Please call us.', 'bookalia' ) ) }
						</p>
					) }
				</div>
			</div>
			<div className="bkf-perf"></div>
			{ err && (
				<div className="bkf-err" role="alert" style={ { margin: '12px 18px 0' } }>
					{ err }
				</div>
			) }
			{ 'cancel' === mode ? (
				<div className="bkf-nact">
					<span style={ { flex: '1 1 200px' } }>{ text( 'portal.cancel_this_visit_the_time_becomes', __( 'Cancel this visit? The time becomes free for others.', 'bookalia' ) ) }</span>
					{ fields( 'cancel' ) && <div style={ { flex: '1 1 100%' } }>{ fields( 'cancel' ) }</div> }
					{ showCancelWhy( b ) && (
						<div style={ { flex: '1 1 100%' } }>
							<CancelWhy value={ why } onChange={ setWhy } paid={ b.paid_cents } paidText={ b.paid } />
						</div>
					) }
					<button type="button" className="bkf-btn" onClick={ () => setMode( '' ) }>
						{ text( 'portal.keep_it', __( 'Keep it', 'bookalia' ) ) }
					</button>
					<button type="button" className="bkf-btn rd" disabled={ busy } onClick={ () => act( 'cancel', why ) }>
						{ text( 'portal.yes_cancel_it', __( 'Yes, cancel it', 'bookalia' ) ) }
					</button>
				</div>
			) : (
				<Fragment>
					{ /* Small tools in one row: QR, calendar, directions, invoice. */ }
					<div className="bkf-ntools">
						{ b.qr && (
							<button type="button" className="bkf-tool" aria-expanded={ 'qr' === mode } onClick={ () => setMode( 'qr' === mode ? '' : 'qr' ) }>
								<Ico d={ ICONS.qr } />
								<span>{ 'qr' === mode ? text( 'portal.hide_qr', __( 'Hide QR', 'bookalia' ) ) : text( 'portal.qr_code', __( 'QR code', 'bookalia' ) ) }</span>
							</button>
						) }
						<a className="bkf-tool" href={ b.links.google } target="_blank" rel="noopener noreferrer">
							<Ico d={ ICONS.cal } />
							<span>{ text( 'portal.calendar', __( 'Calendar', 'bookalia' ) ) }</span>
						</a>
						{ b.map && (
							<a className="bkf-tool" href={ b.map } target="_blank" rel="noopener noreferrer">
								<Ico d={ ICONS.pin } />
								<span>{ text( 'portal.directions', __( 'Directions', 'bookalia' ) ) }</span>
							</a>
						) }
						{ false !== b.invoices && (
							<a className="bkf-tool" href={ b.links.invoice }>
								<Ico d={ ICONS.file } />
								<span>{ text( 'portal.invoice', __( 'Invoice', 'bookalia' ) ) }</span>
							</a>
						) }
					</div>
					{ b.can_change && ( false !== b.can_move || false !== b.can_cancel ) && (
						<div className="bkf-nact">
							{ false !== b.can_move && (
								<button type="button" className="bkf-btn pri" aria-expanded={ 'move' === mode } onClick={ () => setMode( 'move' === mode ? '' : 'move' ) }>
									{ 'move' === mode ? text( 'portal.keep_this_time', __( 'Keep this time', 'bookalia' ) ) : text( 'portal.move', __( 'Move', 'bookalia' ) ) }
								</button>
							) }
							{ false !== b.can_cancel && (
								<button type="button" className="bkf-btn bkf-quiet rd" onClick={ () => setMode( 'cancel' ) }>
									{ text( 'portal.cancel', __( 'Cancel', 'bookalia' ) ) }
								</button>
							) }
						</div>
					) }
				</Fragment>
			) }
			{ /* An add-on adds notes here (booked together, products, for whom, review). */ }
			<div className="bkf-nparts">{ applyFilters( 'bookalia.portal.bookingParts', null, b ) }</div>
			{ 'qr' === mode && (
				<div className="bkf-mv bkf-qrbox">
					<Qr svg={ b.qr } label={ sprintf( text( 'portal.qr_code_for_booking', /* translators: %s: booking code. */ __( 'QR code for booking %s', 'bookalia' ) ), b.code ) } />
					<b>{ b.code }</b>
					<small className="muted">{ text( 'portal.show_this_at_the_shop', __( 'Show this at the shop.', 'bookalia' ) ) }</small>
				</div>
			) }
			{ 'move' === mode && (
				<div className="bkf-mv">
					{ ! days && <p className="muted">{ text( 'portal.finding_free_times', __( 'Finding free times…', 'bookalia' ) ) }</p> }
					{ days && (
						<Fragment>
							{ fields( 'move' ) }
							<div className="bkf-flab">{ text( 'portal.pick_a_new_day', __( 'Pick a new day', 'bookalia' ) ) }</div>
							<DayStrip days={ Object.keys( days ).sort() } map={ days } value={ day } onPick={ setDay } />
							{ ! ( days[ day ] || [] ).length && <p className="muted">{ text( 'portal.no_times_left_on_this_day', __( 'No times left on this day.', 'bookalia' ) ) }</p> }
							<Slots times={ days[ day ] || [] } value={ day === b.date ? b.time : '' } disabled={ ( t ) => busy || ( day === b.date && t.time === b.time ) } onPick={ ( t ) => act( 'move', { date: day, time: t.time } ) } />
						</Fragment>
					) }
				</div>
			) }
		</section>
	);
}

function Bookings( { policy, onChanged } ) {
	const [ tab, setTab ] = useState( 'upcoming' );
	const [ rows, setRows ] = useState( null );
	const [ stamp, setStamp ] = useState( 0 );
	useEffect( () => {
		let live = true;
		setRows( null );
		api( 'portal/bookings', { query: { tab }, auth: true } )
			.then( ( d ) => live && setRows( d.items ) )
			.catch( () => live && setRows( false ) );
		return () => {
			live = false;
		};
	}, [ tab, stamp ] );
	return (
		<Fragment>
			<h2 className="bkf-hi">{ term( 'booking', 'plural', true ) }</h2>
			<div className="bkf-chips">
				{ [
					[ 'upcoming', text( 'portal.coming_up', __( 'Coming up', 'bookalia' ) ) ],
					[ 'past', text( 'portal.past', __( 'Past', 'bookalia' ) ) ],
					[ 'cancelled', text( 'portal.cancelled', __( 'Cancelled', 'bookalia' ) ) ],
				].map( ( t ) => (
					<button key={ t[ 0 ] } type="button" className={ 'bkf-chip' + ( tab === t[ 0 ] ? ' on' : '' ) } aria-pressed={ tab === t[ 0 ] } onClick={ () => setTab( t[ 0 ] ) }>
						{ t[ 1 ] }
					</button>
				) ) }
			</div>
			{ null === rows && <p className="muted">{ text( 'portal.loading', __( 'Loading…', 'bookalia' ) ) }</p> }
			{ false === rows && <LoadAgain onClick={ () => setStamp( stamp + 1 ) } /> }
			{ rows && ! rows.length && <p className="muted">{ text( 'portal.nothing_here_yet', __( 'Nothing here yet.', 'bookalia' ) ) }</p> }
			{ ( rows || [] ).map( ( b ) =>
				'upcoming' === tab ? (
					<NextCard
						key={ b.id }
						b={ b }
						away={ daysAway( b.date ) }
						onChanged={ () => {
							setStamp( stamp + 1 );
							onChanged();
						} }
					/>
				) : (
					<div key={ b.id } className="bkf-rowc">
						<div className="g">
							<b>{ b.service }</b>
							<small>{ niceDay( b.date ) + ', ' + fm( b.time ) + ( b.staff ? ' · ' + b.staff : '' ) }</small>
						</div>
						{ /* An add-on adds "Rate this visit" or the stars given. */ }
						{ applyFilters( 'bookalia.portal.pastActions', null, b ) }
						{ b.again_url && (
							<a className="bkf-btn" href={ b.again_url } onClick={ ( e ) => bookAgain( b.again_url, e ) }>
								{ text( 'portal.book_again', __( 'Book again', 'bookalia' ) ) }
							</a>
						) }
						{ false !== b.invoices && (
							<a className="bkf-btn" href={ b.links.invoice }>
								{ text( 'portal.invoice', __( 'Invoice', 'bookalia' ) ) }
							</a>
						) }
					</div>
				)
			) }
			{ policy && policy.cancel_hours > 0 && (
				<p className="muted bkf-small">{ sprintf( text( 'portal.you_can_move_or_cancel_online', /* translators: %d: hours. */ __( 'You can move or cancel online up to %d hours before.', 'bookalia' ) ), policy.cancel_hours ) }</p>
			) }
		</Fragment>
	);
}

/**
 * One visit with money still to pay: what was paid (like a deposit), what is left, and how to
 * pay it (online now, or at the shop, as the owner allows).
 *
 * @param {Object} props     Props.
 * @param {Object} props.b   Booking from the portal.
 * @param {Object} props.pay online, shop, methods.
 */
function DueRow( { b, pay } ) {
	const methods = pay.methods || [];
	const [ method, setMethod ] = useState( methods[ 0 ] ? methods[ 0 ].key : '' );
	const [ open, setOpen ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const go = () => {
		setBusy( true );
		setErr( '' );
		api( 'portal/bookings/' + b.id + '/pay', { method: 'POST', auth: true, data: { method } } )
			.then( ( r ) => {
				window.location.href = r.checkout_url;
			} )
			.catch( ( e ) => {
				setErr( e.message );
				setBusy( false );
			} );
	};
	return (
		<div className="bkf-due">
			<div className="bkf-dueh">
				<div className="g">
					<b>{ b.service }</b>
					<small>{ niceDay( b.date ) + ', ' + fm( b.time ) }</small>
				</div>
				<b className="bkf-duea">{ b.due }</b>
			</div>
			{ b.paid_cents > 0 && (
				<div className="bkf-duepaid">
					<span>{ sprintf( text( 'portal.paid_so_far', /* translators: %s: amount. */ __( 'Paid so far: %s', 'bookalia' ) ), b.paid ) }</span>
					<span>{ sprintf( text( 'portal.left_to_pay', /* translators: %s: amount. */ __( 'Left to pay: %s', 'bookalia' ) ), b.due ) }</span>
				</div>
			) }
			{ pay.online && ! open && (
				<button type="button" className="bkf-btn pri" onClick={ () => ( methods.length > 1 ? setOpen( true ) : go() ) } disabled={ busy }>
					{ busy ? text( 'portal.one_moment', __( 'One moment…', 'bookalia' ) ) : sprintf( text( 'portal.pay_online', /* translators: %s: amount. */ __( 'Pay %s online', 'bookalia' ) ), b.due ) }
				</button>
			) }
			{ pay.online && open && (
				<div className="bkf-duepick">
					<div className="bkf-pays">
						{ methods.map( ( m ) => (
							<button key={ m.key } type="button" className="bkf-pay" aria-pressed={ method === m.key } onClick={ () => setMethod( m.key ) }>
								<span className="ra"></span>
								<span>
									<b>{ m.label }</b>
								</span>
							</button>
						) ) }
					</div>
					<button type="button" className="bkf-btn pri" onClick={ go } disabled={ busy || ! method }>
						{ busy ? text( 'portal.one_moment', __( 'One moment…', 'bookalia' ) ) : sprintf( text( 'portal.pay_now', /* translators: %s: amount. */ __( 'Pay %s now', 'bookalia' ) ), b.due ) }
					</button>
				</div>
			) }
			{ pay.shop && <small className="muted">{ pay.online ? text( 'portal.or_pay_at_the_shop', __( 'Or pay at the shop when you come in.', 'bookalia' ) ) : text( 'portal.pay_at_the_shop_when', __( 'Pay at the shop when you come in.', 'bookalia' ) ) }</small> }
			{ err && (
				<div className="bkf-err" role="alert">
					{ err }
				</div>
			) }
		</div>
	);
}

// A list that did not load is not the same as an empty list.
function LoadAgain( { onClick } ) {
	return (
		<Fragment>
			<div className="bkf-err" role="alert">
				{ text( 'errors.something_went_wrong_please_try_again', __( 'Something went wrong. Please try again.', 'bookalia' ) ) }
			</div>
			<div className="bkf-act">
				<button type="button" className="bkf-btn" onClick={ onClick }>
					{ text( 'portal.try_again', __( 'Try again', 'bookalia' ) ) }
				</button>
			</div>
		</Fragment>
	);
}

function Payments() {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const load = () => {
		setFailed( false );
		api( 'portal/payments', { auth: true } )
			.then( setData )
			.catch( () => setFailed( true ) );
	};
	useEffect( load, [] );
	if ( failed ) {
		return <LoadAgain onClick={ load } />;
	}
	if ( ! data ) {
		return <p className="muted">{ text( 'portal.loading', __( 'Loading…', 'bookalia' ) ) }</p>;
	}
	return (
		<Fragment>
			<h2 className="bkf-hi">{ text( 'portal.payments', __( 'Payments', 'bookalia' ) ) }</h2>
			{ data.due.length > 0 && (
				<section className="bkf-card">
					<h3>{ text( 'portal.to_pay', __( 'To pay', 'bookalia' ) ) }</h3>
					<div className="bkf-dues">
						{ data.due.map( ( b ) => (
							<DueRow key={ b.id } b={ b } pay={ data.pay || {} } />
						) ) }
					</div>
				</section>
			) }
			<section className="bkf-card">
				<h3>{ text( 'portal.paid', __( 'Paid', 'bookalia' ) ) }</h3>
				{ ! data.items.length && <p className="muted" style={ { margin: 0 } }>{ text( 'portal.no_payments_yet', __( 'No payments yet.', 'bookalia' ) ) }</p> }
				<div className="bkf-lines">
					{ data.items.map( ( p, i ) => (
						<div key={ i } className="bkf-line">
							<div className="g">
								<b>{ p.service || p.code }</b>
								<small>{ ( p.day ? niceDay( p.day ) : p.date.slice( 0, 10 ) ) + ' · ' + ( p.label || p.method ) + ( p.status_label ? ' · ' + p.status_label : '' ) }</small>
							</div>
							<span className="r">{ p.amount }</span>
							{ p.invoice && (
								<a className="bkf-btn" href={ p.invoice }>
									{ text( 'portal.invoice', __( 'Invoice', 'bookalia' ) ) }
								</a>
							) }
						</div>
					) ) }
				</div>
			</section>
		</Fragment>
	);
}

// The shop's own profile fields that customers can fill in (Settings, Customers, Profile fields).
function ProfileInputs( { fields, value, onChange } ) {
	const put = ( k, v ) => onChange( Object.assign( {}, value, { [ k ]: v } ) );
	return fields.map( ( fl ) => {
		const id = 'bkf-pf-' + fl.key;
		const v = value[ fl.key ] || '';
		const label = fl.label + ( fl.required ? '' : ' ' + __( '(optional)', 'bookalia' ) );
		if ( 'checkbox' === fl.type ) {
			return (
				<button key={ fl.key } type="button" className="bkf-check" aria-pressed={ !! v } onClick={ () => put( fl.key, v ? '' : '1' ) }>
					<span className={ 'bkf-ck' + ( v ? ' on' : '' ) }></span>
					<span>{ fl.label }</span>
				</button>
			);
		}
		let input;
		if ( 'textarea' === fl.type ) {
			input = <textarea id={ id } className="bkf-in" rows="3" value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) }></textarea>;
		} else if ( 'select' === fl.type ) {
			input = (
				<select id={ id } className="bkf-in" value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) }>
					<option value="">{ __( 'Pick one', 'bookalia' ) }</option>
					{ fl.options.map( ( o ) => (
						<option key={ o } value={ o }>
							{ o }
						</option>
					) ) }
				</select>
			);
		} else {
			input = <input id={ id } className="bkf-in" type={ 'number' === fl.type || 'date' === fl.type ? fl.type : 'text' } value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) } />;
		}
		return (
			<div key={ fl.key } className="bkf-field">
				<label htmlFor={ id }>{ label }</label>
				{ input }
			</div>
		);
	} );
}

/**
 * The address in parts: street, suburb, town or city, state, postcode and country.
 * The server joins them into one address for invoices and visits at the customer's address.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.value    Parts.
 * @param {Function} props.onChange Gets the new parts.
 */
function AddressParts( { value, onChange } ) {
	const put = ( k ) => ( e ) => onChange( Object.assign( {}, value, { [ k ]: e.target.value } ) );
	const field = ( key, label, auto ) => (
		<div className="bkf-field">
			<label htmlFor={ 'bkf-a-' + key }>{ label }</label>
			<input id={ 'bkf-a-' + key } className="bkf-in" type="text" value={ value[ key ] || '' } onChange={ put( key ) } autoComplete={ auto } />
		</div>
	);
	return (
		<fieldset className="bkf-addr">
			<legend className="bkf-flab">{ text( 'portal.address_optional', __( 'Address (optional)', 'bookalia' ) ) }</legend>
			{ field( 'street', text( 'portal.street_address', __( 'Street address', 'bookalia' ) ), 'address-line1' ) }
			<div className="bkf-row2">
				{ field( 'suburb', text( 'portal.suburb', __( 'Suburb', 'bookalia' ) ), 'address-level3' ) }
				{ field( 'city', text( 'portal.town_or_city', __( 'Town or city', 'bookalia' ) ), 'address-level2' ) }
			</div>
			<div className="bkf-row2">
				{ field( 'state', text( 'portal.state', __( 'State', 'bookalia' ) ), 'address-level1' ) }
				{ field( 'postcode', text( 'portal.postcode', __( 'Postcode', 'bookalia' ) ), 'postal-code' ) }
			</div>
			{ field( 'country', text( 'portal.country', __( 'Country', 'bookalia' ) ), 'country-name' ) }
		</fieldset>
	);
}

function Account( { me, onSaved } ) {
	const [ f, setF ] = useState( Object.assign( {}, me.customer ) );
	const [ msg, setMsg ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const [ confirm, setConfirm ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const set = ( k ) => ( e ) => setF( Object.assign( {}, f, { [ k ]: e.target.value } ) );
	return (
		<Fragment>
			<h2 className="bkf-hi">{ text( 'portal.account', __( 'Account', 'bookalia' ) ) }</h2>
			<section className="bkf-card">
				<h3>{ text( 'portal.your_details', __( 'Your details', 'bookalia' ) ) }</h3>
				<div className="bkf-row2">
					<div className="bkf-field">
						<label htmlFor="bkf-a-f">{ text( 'portal.first_name', __( 'First name', 'bookalia' ) ) }</label>
						<input id="bkf-a-f" className="bkf-in" type="text" value={ f.first_name } onChange={ set( 'first_name' ) } autoComplete="given-name" />
					</div>
					<div className="bkf-field">
						<label htmlFor="bkf-a-l">{ text( 'portal.last_name', __( 'Last name', 'bookalia' ) ) }</label>
						<input id="bkf-a-l" className="bkf-in" type="text" value={ f.last_name } onChange={ set( 'last_name' ) } autoComplete="family-name" />
					</div>
				</div>
				<div className="bkf-row2">
					<div className="bkf-field">
						<label htmlFor="bkf-a-e">{ text( 'portal.email', __( 'Email', 'bookalia' ) ) }</label>
						<input id="bkf-a-e" className="bkf-in" type="email" value={ f.email } disabled />
					</div>
					<div className="bkf-field">
						<label htmlFor="bkf-a-p">{ text( 'portal.mobile', __( 'Mobile', 'bookalia' ) ) }</label>
						<input id="bkf-a-p" className="bkf-in" type="tel" value={ f.phone } onChange={ set( 'phone' ) } autoComplete="tel-national" />
					</div>
				</div>
				<AddressParts value={ f.address_parts || {} } onChange={ ( parts ) => setF( Object.assign( {}, f, { address_parts: parts } ) ) } />
				<div className="bkf-field">
					<label htmlFor="bkf-a-b">{ text( 'portal.birthday_optional', __( 'Birthday (optional)', 'bookalia' ) ) }</label>
					<input id="bkf-a-b" className="bkf-in" type="date" value={ f.birthday || '' } max={ new Date().toISOString().slice( 0, 10 ) } onChange={ set( 'birthday' ) } autoComplete="bday" />
				</div>
				{ ( f.fields || [] ).length > 0 && (
					<div className="bkf-profile" data-testid="portal-profile">
						<ProfileInputs fields={ f.fields } value={ f.profile || {} } onChange={ ( pr ) => setF( Object.assign( {}, f, { profile: pr } ) ) } />
					</div>
				) }
				<div className="bkf-flab">{ text( 'portal.messages', __( 'Messages', 'bookalia' ) ) }</div>
				<button type="button" className="bkf-check" aria-pressed={ false !== f.reminders } onClick={ () => setF( Object.assign( {}, f, { reminders: false === f.reminders } ) ) }>
					<span className={ 'bkf-ck' + ( false !== f.reminders ? ' on' : '' ) }></span>
					<span>{ text( 'portal.reminders_by_email_before_each_visit', __( 'Reminders by email before each visit', 'bookalia' ) ) }</span>
				</button>
				<button type="button" className="bkf-check" aria-pressed={ f.marketing_ok } onClick={ () => setF( Object.assign( {}, f, { marketing_ok: ! f.marketing_ok } ) ) }>
					<span className={ 'bkf-ck' + ( f.marketing_ok ? ' on' : '' ) }></span>
					<span>{ text( 'portal.send_me_offers_and_news_now', __( 'Send me offers and news now and then', 'bookalia' ) ) }</span>
				</button>
				{ msg && <div className="bkf-ok">{ msg }</div> }
				{ err && <div className="bkf-err">{ err }</div> }
				<div className="bkf-act">
					<button
						type="button"
						className="bkf-btn pri"
						disabled={ busy }
						onClick={ () => {
							setBusy( true );
							setErr( '' );
							setMsg( '' );
							api( 'portal/me', { method: 'PUT', data: f, auth: true } )
								.then( () => {
									setMsg( text( 'portal.saved', __( 'Saved', 'bookalia' ) ) );
									onSaved();
								} )
								.catch( ( e ) => setErr( e.message ) )
								.finally( () => setBusy( false ) );
						} }
					>
						{ text( 'portal.save', __( 'Save', 'bookalia' ) ) }
					</button>
				</div>
			</section>
			{ /* Cards from an add-on, like Sign-in and security. */ }
			{ applyFilters( 'bookalia.portal.accountCards', [], me ) }
			<section className="bkf-card">
				<h3>{ text( 'portal.privacy', __( 'Privacy', 'bookalia' ) ) }</h3>
				<a className="bkf-btn" href={ ( front().restUrl || '' ) + 'portal/export' + ( String( front().restUrl ).indexOf( '?' ) >= 0 ? '&' : '?' ) + '_wpnonce=' + encodeURIComponent( front().nonce || '' ) }>
					{ text( 'portal.download_my_data', __( 'Download my data', 'bookalia' ) ) }
				</a>
				<button
					type="button"
					className="bkf-btn"
					disabled={ busy }
					onClick={ () => {
						setBusy( true );
						api( 'portal/logout', { method: 'POST', data: { everywhere: true }, auth: true } ).finally( reload );
					} }
				>
					{ text( 'portal.sign_out_everywhere', __( 'Sign out on all devices', 'bookalia' ) ) }
				</button>
				<small className="muted">{ text( 'portal.sign_out_everywhere_note', __( 'Lost a phone or used a shared computer? This signs you out everywhere, here too.', 'bookalia' ) ) }</small>
				<div className="bkf-field">
					<label htmlFor="bkf-a-del">{ text( 'portal.delete_my_account_type_delete_to', __( 'Delete my account. Type delete to confirm.', 'bookalia' ) ) }</label>
					<input id="bkf-a-del" className="bkf-in" type="text" value={ confirm } onChange={ ( e ) => setConfirm( e.target.value ) } autoComplete="off" />
				</div>
				<button
					type="button"
					className="bkf-btn rd"
					disabled={ busy || 'delete' !== confirm.trim().toLowerCase() }
					onClick={ () => {
						setBusy( true );
						api( 'portal/delete', { method: 'POST', data: { confirm }, auth: true } )
							.then( reload )
							.catch( ( e ) => {
								setErr( e.message );
								setBusy( false );
							} );
					} }
				>
					{ text( 'portal.delete_my_account', __( 'Delete my account', 'bookalia' ) ) }
				</button>
				<small className="muted">{ text( 'portal.upcoming_bookings_are_cancelled_past_bookings', __( 'Upcoming bookings are cancelled. Past bookings stay for our records without your details.', 'bookalia' ) ) }</small>
			</section>
		</Fragment>
	);
}
