/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings › Emails: how emails look (logo, name, colours, footer, review link) and how
 * they are sent (sender name and address, SMTP). Logo and name start from the site's own
 * settings, and the owner can change them.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import { PhotoField } from './services/Services';

function Row( { label, help, children } ) {
	return (
		<div className="irow" style={ { flexWrap: 'wrap' } }>
			<div className="g" style={ { flex: '1 1 220px' } }>
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function useEmails() {
	const saved = useLoad( 'settings/emails' );
	const [ form, setForm ] = useState( null );
	useEffect( () => {
		if ( saved.data ) {
			setForm( Object.assign( {}, saved.data, { smtp_pass: '' } ) );
		}
	}, [ saved.data ] );
	return { saved, form, setForm };
}

function Section( { flash, keys, render } ) {
	const { saved, form, setForm } = useEmails();
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const save = () => {
		const data = {};
		keys.forEach( ( k ) => ( data[ k ] = form[ k ] ) );
		setBusy( true );
		return api( 'settings/emails', { method: 'POST', data } )
			.then( ( json ) => {
				saved.setData( json );
				setErrors( {} );
				flash( __( 'Email settings saved', 'bookalia' ) );
				return true;
			} )
			.catch( ( e ) => {
				setErrors( e.fields || {} );
				flash( e.message );
				return false;
			} )
			.finally( () => setBusy( false ) );
	};
	// Who emails come from is for people who may change how the site sends email.
	const locked = ( key ) => ! form.can_send_setup && [ 'from_name', 'from_email' ].includes( key );
	const input = ( key, ph, type = 'text', label = '' ) => (
		<Fragment>
			<input className="tin" type={ type } disabled={ locked( key ) } value={ form[ key ] || '' } placeholder={ ph } onChange={ ( e ) => set( { [ key ]: e.target.value } ) } autoComplete="off" style={ { width: '100%' } } aria-label={ label || ph } />
			{ errors[ key ] && (
				<div className="err" style={ { fontSize: 13 } }>
					{ errors[ key ] }
				</div>
			) }
		</Fragment>
	);
	return render( { form, set, save, busy, setBusy, errors, input } );
}

// The email colour follows the website accent until the owner picks one (empty or the old
// default means "not picked").
const OLD_ACCENT = '#5B4BF5';
const shown = ( form, key ) => {
	const v = form[ key ] || '';
	if ( 'accent' === key && ( ! v || v.toUpperCase() === OLD_ACCENT ) ) {
		return form.site_accent || '#F26B1D';
	}
	return v || '#F26B1D';
};
const color = ( form, set, key, label ) => (
	<span style={ { display: 'inline-flex', alignItems: 'center', gap: 10 } }>
		<input type="color" value={ shown( form, key ) } onChange={ ( e ) => set( { [ key ]: e.target.value } ) } aria-label={ label } style={ { width: 44, height: 40, border: 0, background: 'transparent', padding: 0, cursor: 'pointer' } } />
		<code style={ { fontSize: 13 } }>{ shown( form, key ) }</code>
	</span>
);

export function EmailDesign( { flash, boot } ) {
	const [ preview, setPreview ] = useState( '' );
	return (
		<Section
			flash={ flash }
			keys={ [ 'style', 'logo_id', 'show_logo', 'name', 'accent', 'background', 'footer', 'review_link', 'credit' ] }
			render={ ( { form, set, save, busy, setBusy, input } ) => {
				const show = () =>
					save().then( ( ok ) => {
						if ( ! ok ) {
							return;
						}
						setBusy( true );
						api( 'notifications' )
							.then( ( all ) => {
								const t = all.items[ 0 ].templates.customer;
								return api( 'notifications/preview', { method: 'POST', data: { subject: t.subject, body: t.body } } );
							} )
							.then( ( r ) => setPreview( r.html ) )
							.catch( ( e ) => flash( e.message ) )
							.finally( () => setBusy( false ) );
					} );
				return (
					<Fragment>
						<p className="muted" style={ { margin: 0, fontSize: 13 } }>
							{ __( 'Every email uses this look. Empty fields use your site’s own logo, name and details.', 'bookalia' ) }
						</p>
						<div className="ilist">
							<Row label={ __( 'Email style', 'bookalia' ) } help={ __( 'Simple emails look like a normal message and land in the main inbox more often.', 'bookalia' ) }>
								<div className="seg" role="group" aria-label={ __( 'Email style', 'bookalia' ) }>
									{ [
										[ 'designed', __( 'Designed', 'bookalia' ) ],
										[ 'simple', __( 'Simple', 'bookalia' ) ],
									].map( ( o ) => (
										<button key={ o[ 0 ] } type="button" className={ 'sb' + ( ( form.style || 'designed' ) === o[ 0 ] ? ' on' : '' ) } aria-pressed={ ( form.style || 'designed' ) === o[ 0 ] } onClick={ () => set( { style: o[ 0 ] } ) }>
											{ o[ 1 ] }
										</button>
									) ) }
								</div>
							</Row>
						</div>
						{ 'simple' !== form.style && (
							<Fragment>
								<div className="ilist">
									<Row label={ __( 'Show a logo', 'bookalia' ) } help={ __( 'At the top of every email', 'bookalia' ) }>
										<SwitchEnd on={ !! form.show_logo } onClick={ () => set( { show_logo: ! form.show_logo } ) } label={ __( 'Show a logo', 'bookalia' ) } />
									</Row>
								</div>
								{ form.show_logo && (
									<PhotoField
										url={ form.logo_url }
										name={ form.site_name }
										boot={ boot || window.bookaliaAdmin || {} }
										flash={ flash }
										label={ __( 'Email logo', 'bookalia' ) }
										help={ form.logo_id ? __( 'Your own logo for emails', 'bookalia' ) : __( 'Now using your site logo or site icon. Upload one to change it.', 'bookalia' ) }
										onChange={ ( id, url ) => set( { logo_id: id, logo_url: url } ) }
									/>
								) }
							</Fragment>
						) }
						<div className="ilist">
							<Row label={ __( 'Name in emails', 'bookalia' ) } help={ __( 'Shown when there is no logo, and in the footer', 'bookalia' ) }>
								{ input( 'name', form.site_name, 'text', __( 'Name in emails', 'bookalia' ) ) }
							</Row>
							{ 'simple' !== form.style && <Row label={ __( 'Button and line colour', 'bookalia' ) }>{ color( form, set, 'accent', __( 'Button and line colour', 'bookalia' ) ) }</Row> }
							{ 'simple' !== form.style && <Row label={ __( 'Background colour', 'bookalia' ) }>{ color( form, set, 'background', __( 'Background colour', 'bookalia' ) ) }</Row> }
							<Row label={ __( 'Footer', 'bookalia' ) } help={ __( 'Empty shows your address and phone from Business details', 'bookalia' ) }>
								<textarea className="tin ta" rows="3" value={ form.footer || '' } onChange={ ( e ) => set( { footer: e.target.value } ) } style={ { width: '100%' } } aria-label={ __( 'Footer', 'bookalia' ) }></textarea>
							</Row>
							<Row label={ __( 'Review link', 'bookalia' ) } help={ __( 'For the thank you email, like your Google review page', 'bookalia' ) }>
								{ input( 'review_link', 'https://', 'url', __( 'Review link', 'bookalia' ) ) }
							</Row>
							<Row label={ __( 'Show a small “Made with Bookalia” line in emails', 'bookalia' ) } help={ __( 'A short grey line at the very bottom. It is off unless you turn it on, and it helps others find Bookalia.', 'bookalia' ) }>
								<SwitchEnd on={ !! form.credit } onClick={ () => set( { credit: ! form.credit } ) } label={ __( 'Show a small “Made with Bookalia” line in emails', 'bookalia' ) } />
							</Row>
						</div>
						<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
							<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
								{ __( 'Save changes', 'bookalia' ) }
							</button>
							<button type="button" className="btn" onClick={ show } disabled={ busy }>
								{ __( 'Save and preview', 'bookalia' ) }
							</button>
						</div>
						{ preview && <iframe title={ __( 'Preview', 'bookalia' ) } srcDoc={ preview } sandbox="" style={ { width: '100%', height: 620, border: 0, borderRadius: 16, background: '#fff' } }></iframe> }
					</Fragment>
				);
			} }
		/>
	);
}

// Send with Gmail: the owner's own Google OAuth client, the same kind as for Google Calendar.
function GmailBox( { flash } ) {
	const [ g, setG ] = useState( null );
	const [ id, setId ] = useState( '' );
	const [ secret, setSecret ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	useEffect( () => {
		api( 'settings/gmail' )
			.then( ( r ) => {
				setG( r );
				setId( r.client_id );
			} )
			.catch( ( e ) => setErr( e.message ) );
	}, [] );
	if ( ! g ) {
		return err ? <div className="err">{ err }</div> : null;
	}
	const run = ( path, data ) => {
		setBusy( true );
		setErr( '' );
		return api( path, { method: 'POST', data } )
			.then( ( r ) => {
				if ( r.url ) {
					window.location.href = r.url;
					return;
				}
				setG( r );
				setSecret( '' );
				flash( __( 'Gmail settings saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Send with Gmail', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Send every email from your own Gmail or Google Workspace account with the Gmail API. Make an OAuth client in Google Cloud (Web application), turn on the Gmail API, and add the address below as a redirect address. If Gmail can not send, the email goes out the normal way.', 'bookalia' ) }
			</p>
			<div className="ilist">
				<Row label={ __( 'Redirect address', 'bookalia' ) } help={ __( 'Copy this into your OAuth client', 'bookalia' ) }>
					<input className="tin" type="text" readOnly dir="ltr" value={ g.redirect_uri } onFocus={ ( e ) => e.target.select() } aria-label={ __( 'Redirect address', 'bookalia' ) } />
				</Row>
				<Row label={ __( 'Client ID', 'bookalia' ) }>
					<input className="tin" type="text" dir="ltr" value={ id } onChange={ ( e ) => setId( e.target.value ) } aria-label={ __( 'Client ID', 'bookalia' ) } autoComplete="off" />
				</Row>
				<Row label={ __( 'Client secret', 'bookalia' ) } help={ g.has_secret ? __( 'Saved. Type a new one to change it.', 'bookalia' ) : '' }>
					<input className="tin" type="password" dir="ltr" value={ secret } placeholder={ g.has_secret ? '••••••••' : '' } onChange={ ( e ) => setSecret( e.target.value ) } aria-label={ __( 'Client secret', 'bookalia' ) } autoComplete="new-password" />
				</Row>
				{ g.connected && (
					<Row label={ __( 'Send with Gmail', 'bookalia' ) } help={ g.account ? sprintf( /* translators: %s: Gmail address. */ __( 'Connected as %s', 'bookalia' ), g.account ) : __( 'Connected', 'bookalia' ) }>
						<SwitchEnd on={ !! g.on } disabled={ busy } onClick={ () => run( 'settings/gmail/save', { on: ! g.on } ) } label={ __( 'Send with Gmail', 'bookalia' ) } />
					</Row>
				) }
			</div>
			{ g.error && <div className="err">{ g.error }</div> }
			{ err && <div className="err">{ err }</div> }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn" disabled={ busy } onClick={ () => run( 'settings/gmail/save', Object.assign( { client_id: id }, secret ? { client_secret: secret } : {} ) ) }>
					{ __( 'Save client', 'bookalia' ) }
				</button>
				{ ! g.connected && (
					<button type="button" className="btn dk" disabled={ busy || ! id || ! g.has_secret } onClick={ () => run( 'settings/gmail/connect', {} ) }>
						{ __( 'Connect Gmail', 'bookalia' ) }
					</button>
				) }
				{ g.connected && (
					<button type="button" className="btn gh" disabled={ busy } onClick={ () => run( 'settings/gmail/disconnect', {} ) }>
						{ __( 'Disconnect', 'bookalia' ) }
					</button>
				) }
			</div>
		</Fragment>
	);
}

export function EmailSending( { flash } ) {
	return (
		<Fragment>
			<Section
			flash={ flash }
			keys={ [ 'from_name', 'from_email', 'smtp_on', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_auth', 'smtp_user', 'smtp_pass' ] }
			render={ ( { form, set, save, busy, setBusy, input } ) => {
				const test = () =>
					save().then( ( ok ) => {
						if ( ! ok ) {
							return;
						}
						setBusy( true );
						api( 'settings/emails/test', { method: 'POST' } )
							.then( ( r ) => flash( sprintf( /* translators: %s: email address. */ __( 'Test email sent to %s', 'bookalia' ), r.to ) ) )
							.catch( ( e ) => flash( e.message ) )
							.finally( () => setBusy( false ) );
					} );
				return (
					<Fragment>
						<div className="ilist">
							<Row label={ __( 'Sender name', 'bookalia' ) } help={ __( 'Who the email is from', 'bookalia' ) }>
								{ input( 'from_name', form.site_name, 'text', __( 'Sender name', 'bookalia' ) ) }
							</Row>
							<Row label={ __( 'Sender email', 'bookalia' ) } help={ __( 'Use an address on your own domain so emails do not land in spam', 'bookalia' ) }>
								{ input( 'from_email', form.site_from, 'email', __( 'Sender email', 'bookalia' ) ) }
							</Row>
							<Row label={ __( 'Send with SMTP', 'bookalia' ) } help={ __( 'Sends all your site’s email through your email provider, so it arrives more often. Leave it off if another plugin already does this.', 'bookalia' ) }>
								<SwitchEnd on={ !! form.smtp_on } onClick={ () => set( { smtp_on: ! form.smtp_on } ) } label={ __( 'Send with SMTP', 'bookalia' ) } />
							</Row>
							{ form.smtp_on && (
								<Fragment>
									<Row label={ __( 'SMTP server', 'bookalia' ) } help={ __( 'From your email provider, like smtp.gmail.com', 'bookalia' ) }>
										{ input( 'smtp_host', 'smtp.example.com', 'text', __( 'SMTP server', 'bookalia' ) ) }
									</Row>
									<Row label={ __( 'Port', 'bookalia' ) } help={ __( 'Usually 587 with TLS or 465 with SSL', 'bookalia' ) }>
										{ input( 'smtp_port', '587', 'number', __( 'Port', 'bookalia' ) ) }
									</Row>
									<Row label={ __( 'Encryption', 'bookalia' ) }>
										<div className="seg" role="group" aria-label={ __( 'Encryption', 'bookalia' ) }>
											{ [
												[ 'tls', 'TLS' ],
												[ 'ssl', 'SSL' ],
												[ 'none', __( 'None', 'bookalia' ) ],
											].map( ( o ) => (
												<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.smtp_secure === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.smtp_secure === o[ 0 ] } onClick={ () => set( { smtp_secure: o[ 0 ] } ) }>
													{ o[ 1 ] }
												</button>
											) ) }
										</div>
									</Row>
									<Row label={ __( 'Needs a login', 'bookalia' ) }>
										<SwitchEnd on={ !! form.smtp_auth } onClick={ () => set( { smtp_auth: ! form.smtp_auth } ) } label={ __( 'Needs a login', 'bookalia' ) } />
									</Row>
									{ form.smtp_auth && (
										<Fragment>
											<Row label={ __( 'Username', 'bookalia' ) }>{ input( 'smtp_user', 'name@example.com', 'text', __( 'Username', 'bookalia' ) ) }</Row>
											<Row label={ __( 'Password', 'bookalia' ) } help={ form.has_pass ? __( 'Saved. Type a new one to change it.', 'bookalia' ) : __( 'For Gmail, use an app password.', 'bookalia' ) }>
												{ input( 'smtp_pass', form.has_pass ? '••••••••' : '', 'password', __( 'Password', 'bookalia' ) ) }
											</Row>
										</Fragment>
									) }
								</Fragment>
							) }
						</div>
						<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
							<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
								{ __( 'Save changes', 'bookalia' ) }
							</button>
							<button type="button" className="btn" onClick={ test } disabled={ busy }>
								{ __( 'Save and send a test', 'bookalia' ) }
							</button>
						</div>
					</Fragment>
				);
			} }
			/>
			<GmailBox flash={ flash } />
		</Fragment>
	);
}
