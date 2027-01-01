/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Help and support: download a support file for Bookalia support, and
 * apply a signed fix file they send back (preview first, then Undo). Add-ons add
 * their own parts with the bookalia.admin.helpParts filter.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { downloadText } from './section';
import { term } from '../../term';
import { Select } from '../parts';

const MAX = 2 * 1024 * 1024;

function SupportFile( { flash } ) {
	const [ samples, setSamples ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const download = () => {
		setBusy( true );
		api( 'support/file', { query: { samples: samples ? 1 : 0 } } )
			.then( ( data ) => {
				downloadText( 'bookalia-support-' + new Date().toISOString().slice( 0, 10 ) + '.json', JSON.stringify( data, null, 1 ), 'application/json' );
				flash( __( 'Support file downloaded', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Support file', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Found a problem? Download this file and send it to Bookalia support. It has your site address, versions (WordPress, PHP, database, theme and active plugins), time zone, language, settings, recent errors and waiting background jobs, so we can find the cause fast.', 'bookalia' ) }
			</p>
			<p className="ihelp bk-note" style={ { margin: 0 } }>
				{ __( 'Passwords and secret keys are always removed. The file is made on your site and nothing leaves it until you send it.', 'bookalia' ) }
			</p>
			<label className="irow" style={ { cursor: 'pointer' } }>
				<input type="checkbox" checked={ samples } onChange={ () => setSamples( ! samples ) } style={ { width: 20, height: 20 } } />
				<span className="g">
					<span className="il" style={ { fontWeight: 600, display: 'block' } }>
						{ __( 'Include sample records', 'bookalia' ) }
					</span>
					<span className="ihelp">
						{ sprintf(
							/* translators: 1: business word for bookings, 2: for services, 3: for customers. */
							__( 'Adds your last 50 %1$s and %2$s, and the records of who works there and where. Names, emails, phones and addresses, also of %3$s, are replaced with placeholders.', 'bookalia' ),
							term( 'booking', 'plural' ),
							term( 'service', 'plural' ),
							term( 'customer', 'plural' )
						) }
					</span>
				</span>
			</label>
			<div>
				<button type="button" className="btn dk" disabled={ busy } onClick={ download }>
					{ busy ? __( 'Making the file...', 'bookalia' ) : __( 'Download support file', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

function FixFile( { flash } ) {
	const [ busy, setBusy ] = useState( false );
	const [ file, setFile ] = useState( null );
	const [ preview, setPreview ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ fixes, setFixes ] = useState( [] );
	const input = useRef();

	useEffect( () => {
		api( 'support/fix/history' )
			.then( ( r ) => setFixes( r.fixes || [] ) )
			.catch( () => {} );
	}, [] );

	const reset = () => {
		setFile( null );
		setPreview( null );
	};

	const pick = ( e ) => {
		const f = e.target.files && e.target.files[ 0 ];
		e.target.value = '';
		setError( '' );
		reset();
		if ( ! f ) {
			return;
		}
		if ( f.size > MAX ) {
			setError( __( 'This fix file is too big.', 'bookalia' ) );
			return;
		}
		const reader = new window.FileReader();
		reader.onload = () => {
			let data = null;
			try {
				data = JSON.parse( String( reader.result ) );
			} catch ( err ) {
				setError( __( 'This is not a Bookalia fix file.', 'bookalia' ) );
				return;
			}
			setBusy( true );
			api( 'support/fix/preview', { method: 'POST', data: { file: data } } )
				.then( ( r ) => {
					setFile( data );
					setPreview( r );
				} )
				.catch( ( err ) => setError( err.message ) )
				.finally( () => setBusy( false ) );
		};
		reader.readAsText( f );
	};

	const apply = () => {
		setBusy( true );
		setError( '' );
		api( 'support/fix/apply', { method: 'POST', data: { file } } )
			.then( ( r ) => {
				setFixes( r.fixes || [] );
				reset();
				flash( __( 'Fix applied', 'bookalia' ) );
			} )
			.catch( ( err ) => setError( err.message ) )
			.finally( () => setBusy( false ) );
	};

	const undo = ( id ) => {
		setBusy( true );
		setError( '' );
		api( 'support/fix/undo', { method: 'POST', data: { id } } )
			.then( ( r ) => {
				setFixes( r.fixes || [] );
				flash( __( 'Fix undone', 'bookalia' ) );
			} )
			.catch( ( err ) => setError( err.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Apply a fix file', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'If Bookalia support sends you a fix file, apply it here. You see every change first, your old values are saved, and you can undo it.', 'bookalia' ) }
			</p>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'A fix file only changes Bookalia settings and records. It can never add code to your site, and Bookalia refuses any file it did not sign.', 'bookalia' ) }
			</p>
			<div>
				<input ref={ input } type="file" accept=".json,application/json" onChange={ pick } hidden data-testid="fix-file-input" />
				<button type="button" className="btn gh" disabled={ busy } onClick={ () => input.current && input.current.click() }>
					{ busy && ! preview ? __( 'Reading the file...', 'bookalia' ) : __( 'Choose a fix file', 'bookalia' ) }
				</button>
			</div>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			{ preview && (
				<div className="bk-fix" style={ { display: 'flex', flexDirection: 'column', gap: 10 } }>
					<b>{ preview.title || __( 'Fix from Bookalia support', 'bookalia' ) }</b>
					{ preview.note && <p className="ihelp" style={ { margin: 0 } }>{ preview.note }</p> }
					<div className="il" style={ { fontWeight: 600 } }>
						{ __( 'This fix will:', 'bookalia' ) }
					</div>
					<ul className="bk-fix-list">
						{ preview.changes.map( ( c, i ) => (
							<li key={ i }>{ c.text }</li>
						) ) }
					</ul>
					{ preview.expires && (
						<p className="ihelp" style={ { margin: 0 } }>
							{ sprintf( /* translators: %s: date and time. */ __( 'This file can be used until %s.', 'bookalia' ), preview.expires ) }
						</p>
					) }
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" disabled={ busy } onClick={ apply }>
							{ busy ? __( 'Applying...', 'bookalia' ) : __( 'Apply fix', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ busy } onClick={ reset }>
							{ __( 'Cancel', 'bookalia' ) }
						</button>
					</div>
				</div>
			) }
			{ fixes.length > 0 && (
				<Fragment>
					<h3 className="ihead">{ __( 'Fixes on this site', 'bookalia' ) }</h3>
					<div className="ilist">
						{ fixes.map( ( f ) => (
							<div key={ f.id + f.applied } className="irow">
								<div className="g">
									<div className="il" style={ { fontWeight: 600 } }>
										{ f.title || f.id }
									</div>
									<div className="ihelp">
										{ f.undone
											? sprintf( /* translators: 1: date applied, 2: date undone. */ __( 'Applied %1$s UTC, undone %2$s UTC', 'bookalia' ), f.applied, f.undone )
											: sprintf( /* translators: %s: date applied. */ __( 'Applied %s UTC', 'bookalia' ), f.applied ) }
									</div>
								</div>
								{ f.can_undo && (
									<button type="button" className="btn gh" disabled={ busy } onClick={ () => undo( f.id ) }>
										{ __( 'Undo', 'bookalia' ) }
									</button>
								) }
							</div>
						) ) }
					</div>
				</Fragment>
			) }
		</Fragment>
	);
}

// Send a message or the support file to Bookalia support. Only on Send, after the box is ticked.
function SendToBookalia( { flash } ) {
	const boot = window.bookaliaAdmin || {};
	const [ what, setWhat ] = useState( 'message' );
	const [ kind, setKind ] = useState( 'contact' );
	const [ text, setText ] = useState( '' );
	const [ name, setName ] = useState( boot.userName || '' );
	const [ email, setEmail ] = useState( boot.email || '' );
	const [ samples, setSamples ] = useState( false );
	const [ allow, setAllow ] = useState( false );
	const [ consent, setConsent ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ sent, setSent ] = useState( '' );
	const send = () => {
		setBusy( true );
		const isFile = 'file' === what;
		api( isFile ? 'support/send-file' : 'support/message', {
			method: 'POST',
			data: isFile ? { message: text, name, email, consent, samples, allow } : { kind, message: text, name, email, consent },
		} )
			.then( ( r ) => {
				setSent( r.ref || '' );
				setText( '' );
				setConsent( false );
				flash( __( 'Sent to Bookalia. We answer by email.', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Write to Bookalia', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Ask a question, share an idea or send your support file. Bookalia answers by email.', 'bookalia' ) }{ ' ' }
				<a href="https://getbookalia.com/roadmap/" target="_blank" rel="noopener noreferrer">
					{ __( 'See the roadmap', 'bookalia' ) }
				</a>
			</p>
			{ sent && (
				<p className="ihelp bk-note" role="status" style={ { margin: 0 } }>
					{ sprintf( /* translators: %s: reference like R-12. */ __( 'Thank you. Your reference is %s.', 'bookalia' ), sent ) }
				</p>
			) }
			<div className="irow">
				<div className="g">
					<label className="il" htmlFor="sb-what" style={ { fontWeight: 600, display: 'block' } }>
						{ __( 'What do you want to send?', 'bookalia' ) }
					</label>
				</div>
				<Select
					id="sb-what"
					full
					value={ 'file' === what ? 'file' : kind }
					onChange={ ( v ) => {
						if ( 'file' === v ) {
							setWhat( 'file' );
						} else {
							setWhat( 'message' );
							setKind( v );
						}
					} }
					opts={ [
						[ 'contact', __( 'A question', 'bookalia' ) ],
						[ 'feature_request', __( 'An idea for a new feature', 'bookalia' ) ],
						[ 'feedback', __( 'Feedback', 'bookalia' ) ],
						[ 'beta', __( 'Join the beta testers', 'bookalia' ) ],
						[ 'file', __( 'My support file, for a problem', 'bookalia' ) ],
					] }
				/>
			</div>
			<label className="il" htmlFor="sb-text" style={ { fontWeight: 600 } }>
				{ 'file' === what ? __( 'What happened?', 'bookalia' ) : __( 'Your message', 'bookalia' ) }
			</label>
			<textarea id="sb-text" className="tin" style={ { width: '100%', minHeight: 96 } } maxLength={ 5000 } value={ text } onChange={ ( e ) => setText( e.target.value ) } />
			<div style={ { display: 'grid', gap: 10, gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))' } }>
				<div>
					<label className="il" htmlFor="sb-name" style={ { fontWeight: 600, display: 'block' } }>
						{ __( 'Your name', 'bookalia' ) }
					</label>
					<input id="sb-name" className="tin" style={ { width: '100%' } } value={ name } onChange={ ( e ) => setName( e.target.value ) } />
				</div>
				<div>
					<label className="il" htmlFor="sb-email" style={ { fontWeight: 600, display: 'block' } }>
						{ __( 'Email for the answer', 'bookalia' ) }
					</label>
					<input id="sb-email" className="tin" type="email" style={ { width: '100%' } } value={ email } onChange={ ( e ) => setEmail( e.target.value ) } />
				</div>
			</div>
			{ 'file' === what && (
				<label className="irow" htmlFor="sb-samples" style={ { cursor: 'pointer' } }>
					<input id="sb-samples" type="checkbox" checked={ samples } onChange={ () => setSamples( ! samples ) } style={ { width: 20, height: 20 } } />
					<span className="g">
						<span className="il" style={ { fontWeight: 600, display: 'block' } }>
							{ __( 'Include sample records', 'bookalia' ) }
						</span>
						<span className="ihelp">
							{ sprintf(
								/* translators: 1: business word for bookings, 2: for services. */
								__( 'Adds your last 50 %1$s and %2$s, and the records of who works there and where. Names, emails, phones and addresses are replaced with placeholders.', 'bookalia' ),
								term( 'booking', 'plural' ),
								term( 'service', 'plural' )
							) }
						</span>
					</span>
				</label>
			) }
			{ 'file' === what && samples && (
				<label className="irow" htmlFor="sb-allow" style={ { cursor: 'pointer' } }>
					<input id="sb-allow" type="checkbox" checked={ allow } onChange={ () => setAllow( ! allow ) } style={ { width: 20, height: 20 } } />
					<span className="g">
						<span className="il" style={ { fontWeight: 600, display: 'block' } }>
							{ __( 'Bookalia may use them on a test copy to find the problem', 'bookalia' ) }
						</span>
					</span>
				</label>
			) }
			<label className="irow" htmlFor="sb-consent" style={ { cursor: 'pointer' } }>
				<input id="sb-consent" type="checkbox" checked={ consent } onChange={ () => setConsent( ! consent ) } style={ { width: 20, height: 20 } } />
				<span className="g">
					<span className="il" style={ { fontWeight: 600, display: 'block' } }>
						{ __( 'Send this to Bookalia (getbookalia.com)', 'bookalia' ) }
					</span>
					<span className="ihelp">
						{ 'file' === what
							? __( 'Sent: your message, name and email, your site address, and the support file above (versions, settings without secrets, modules, record counts, recent errors and log lines, failed and waiting jobs, failed emails and payments, calendar errors and past fixes).', 'bookalia' )
							: __( 'Sent: your message, name and email, your site address and your Bookalia, WordPress and PHP versions.', 'bookalia' ) }{ ' ' }
						<a href="https://getbookalia.com/privacy/" target="_blank" rel="noopener noreferrer">
							{ __( 'Privacy policy', 'bookalia' ) }
						</a>
					</span>
				</span>
			</label>
			<div>
				<button type="button" className="btn dk" disabled={ busy || ! consent || ! email || ( 'beta' !== kind && 'file' !== what && ! text.trim() ) } onClick={ send }>
					{ busy ? __( 'Sending...', 'bookalia' ) : __( 'Send to Bookalia', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

export default function Help( { flash } ) {
	// Add-ons add parts: [ { id, body: ( flash ) => element } ].
	const extra = applyFilters( 'bookalia.admin.helpParts', [] );
	return (
		<Fragment>
			<SupportFile flash={ flash } />
			<SendToBookalia flash={ flash } />
			<FixFile flash={ flash } />
			{ extra.map( ( p ) => (
				<Fragment key={ p.id }>{ p.body( flash ) }</Fragment>
			) ) }
		</Fragment>
	);
}
