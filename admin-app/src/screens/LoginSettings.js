/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Customers, Customer login: which sign in ways are on, where people go after
 * signing in, and whether the booking links work without signing in.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import { term } from '../term';

const rows = () => [
	[ 'password', __( 'Password', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( '%s sign in with their email and a password. They can reset it by email.', 'bookalia' ), term( 'customer', 'plural', true ) ) ],
	[ 'code', __( 'Email code', 'bookalia' ), __( 'We email a 6 digit code. No password to remember.', 'bookalia' ) ],
];

export default function LoginSettings( { flash } ) {
	const saved = useLoad( 'settings/customer-login' );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	// With no way to sign in, the booking links are the only way in, so they stay on.
	const set = ( patch ) => {
		const next = Object.assign( {}, form, patch );
		if ( ! next.password && ! next.code ) {
			next.open_links = true;
		}
		setForm( next );
	};
	const noLogin = ! form.password && ! form.code;
	const row = ( key, label, help, disabled ) => (
		<div key={ key } className="irow">
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ label }
				</div>
				<div className="ihelp">{ help }</div>
				{ errors[ key ] && <div className="err">{ errors[ key ] }</div> }
			</div>
			<SwitchEnd on={ !! form[ key ] } label={ label } disabled={ disabled } onClick={ () => set( { [ key ]: ! form[ key ] } ) } />
		</div>
	);
	const save = () => {
		setBusy( true );
		setErrors( {} );
		api( 'settings/customer-login', { method: 'PUT', data: form } )
			.then( ( next ) => {
				setForm( next );
				saved.setData( next );
				flash( sprintf( /* translators: %s: business word, like service or client. */ __( '%s login saved', 'bookalia' ), term( 'customer', 'singular', true ) ) );
			} )
			.catch( ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'How %s sign in', 'bookalia' ), term( 'customer', 'plural' ) ) }</h3>
			<div className="ilist">{ rows().map( ( r ) => row( r[ 0 ], r[ 1 ], r[ 2 ] ) ) }</div>
			{ noLogin && <div className="ihelp">{ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'With both off, there is no login. %1$s use the links in their %2$s emails.', 'bookalia' ), term( 'customer', 'plural', true ), term( 'booking' ) ) }</div> }
			<h3 className="ihead">{ __( 'After signing in', 'bookalia' ) }</h3>
			<div className="ilist">
				{ row( 'go_to_account', __( 'Go to My account', 'bookalia' ), __( 'Open the My account page after signing in. When off, people stay on the page they were on.', 'bookalia' ), noLogin ) }
				{ row( 'open_links', sprintf( /* translators: %s: business word, like service or client. */ __( '%s links work without signing in', 'bookalia' ), term( 'booking', 'singular', true ) ), sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Move and cancel from the link in the %1$s email. When off, %2$s sign in first.', 'bookalia' ), term( 'booking' ), term( 'customer', 'plural' ) ), noLogin ) }
			</div>
			<h3 className="ihead">{ __( 'Accounts', 'bookalia' ) }</h3>
			<div className="ilist">
				{ row(
					'register',
					sprintf( /* translators: %s: customer word, like "customers". */ __( '%s can make an account on the website', 'bookalia' ), term( 'customer', 'plural', true ) ),
					sprintf(
						/* translators: %s: customer word, like "customers". */
						__( 'Shows the Register page. The account can only see the %s portal, and the email is confirmed with a code first. WordPress\' own "Anyone can register" setting does not change this. When off, accounts are only made when people book.', 'bookalia' ),
						term( 'customer', 'singular' )
					),
					! form.password
				) }
				{ row(
					'auto_account',
					sprintf( /* translators: %s: customer word, like "customer". */ __( 'Create a website account for every new %s', 'bookalia' ), term( 'customer', 'singular' ) ),
					sprintf(
						/* translators: %1$s: booking word, like "booking". %2$s: customers word. */
						__( 'Anyone who books with an email gets an account: website form, pop-up, chat, call or your New %1$s. No password is asked. Paid ones are made after the payment. An email that already has an account is only linked. The account can only see the %2$s portal.', 'bookalia' ),
						term( 'booking', 'singular' ),
						term( 'customer', 'singular' )
					)
				) }
				{ row(
					'account_ask',
					__( 'Only when they ask', 'bookalia' ),
					sprintf(
						/* translators: %s: booking word, like "booking". */
						__( 'Show a "Make an account" tick box on the %s form, and make the account only when it is ticked.', 'bookalia' ),
						term( 'booking', 'singular' )
					),
					! form.auto_account
				) }
				{ row( 'auto_email', __( 'Send the set-password email', 'bookalia' ), __( 'Send "Your account is ready" with a Set your password button. The link works for 7 days. Edit the email in Notifications.', 'bookalia' ), ! form.auto_account ) }
				{ row( 'auto_login', __( 'Sign in after booking', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'When a website %s makes the account, the person is signed in straight away. Never for an account found only by its email.', 'bookalia' ), term( 'booking' ) ) ) }
				{ row( 'need_password', sprintf( /* translators: %s: customer word, like "customers". */ __( '%s must set a password when booking', 'bookalia' ), term( 'customer', 'plural', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Guests choose a password on the %s form, and their account is made with it. Needs Password sign in.', 'bookalia' ), term( 'booking' ) ), ! form.password ) }
				{ row( 'leak_check', __( 'Refuse leaked passwords', 'bookalia' ), __( 'New passwords are checked against known data leaks with the free Pwned Passwords service. Only the first 5 characters of a scrambled copy are sent, never the password.', 'bookalia' ), ! form.password ) }
				{ row( 'hide_offer', __( 'Hide the create account offer', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Do not offer guests an account on the done screen and the %s confirmed page.', 'bookalia' ), term( 'booking', 'singular', true ) ) ) }
			</div>
			<h3 className="ihead">{ sprintf( /* translators: %s: customer word, like "customers". */ __( 'Matching %s', 'bookalia' ), term( 'customer', 'plural' ) ) }</h3>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<label className="il" htmlFor="cl-match" style={ { fontWeight: 600 } }>
							{ __( 'Find an existing match by', 'bookalia' ) }
						</label>
						<div className="ihelp">
							{ sprintf( /* translators: 1: business word for booking, 2: business word for customer. */ __( 'A website %1$s that matches is added to that %2$s instead of making a new one.', 'bookalia' ), term( 'booking' ), term( 'customer', 'singular' ) ) }
						</div>
					</div>
					<select id="cl-match" className="tin" style={ { maxWidth: 220 } } value={ 'both' === form.match_by ? 'both' : 'email' } onChange={ ( e ) => set( { match_by: e.target.value } ) }>
						<option value="email">{ __( 'Email', 'bookalia' ) }</option>
						<option value="both">{ __( 'Email and mobile together', 'bookalia' ) }</option>
					</select>
				</div>
				{ row( 'new_code', __( 'Confirm the email before booking', 'bookalia' ), sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Everyone who is not signed in types a code from their email before the %1$s is saved. Stops fake %2$s.', 'bookalia' ), term( 'booking' ), term( 'booking', 'plural' ) ) ) }
			</div>
			{ errors.form && <div className="err">{ errors.form }</div> }
			<div>
				<button type="button" className="btn dk" disabled={ busy } onClick={ save }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
