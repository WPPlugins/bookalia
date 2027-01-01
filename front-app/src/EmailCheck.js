/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "Check your email": a guest's booking waits until they type the 6 digit code from the
 * email or tap its link (Booking rules, "Guests confirm their email"). Used by the booking
 * form right after booking and by the booking page opened from the email link.
 */
import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { api } from './util';
import { term } from './term';

// Seconds as m:ss.
const clock = ( s ) =>
	Math.floor( s / 60 ) + ':' + String( s % 60 ).padStart( 2, '0' );

export default function EmailCheck( { b, autoKey, onDone, onChange, refEl } ) {
	const info = b.email_check || {};
	const [ code, setCode ] = useState( '' );
	const [ busy, setBusy ] = useState( !! autoKey );
	const [ error, setError ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ left, setLeft ] = useState( info.left || 0 );
	const [ wait, setWait ] = useState( info.resend_in || 0 );
	const tried = useRef( false );

	// Count down the held time and the wait before a new code.
	useEffect( () => {
		const t = window.setInterval( () => {
			setLeft( ( s ) => Math.max( 0, s - 1 ) );
			setWait( ( s ) => Math.max( 0, s - 1 ) );
		}, 1000 );
		return () => window.clearInterval( t );
	}, [] );

	const verify = ( data ) => {
		setBusy( true );
		setError( '' );
		api( 'public/booking/' + b.id + '/verify', {
			method: 'POST',
			data: Object.assign( { token: b.token }, data ),
		} )
			.then( ( fresh ) => onDone( fresh ) )
			.catch( ( e ) => {
				setError( e.message );
				setBusy( false );
			} );
	};

	// Opened from the email link: confirm straight away.
	useEffect( () => {
		if ( autoKey && ! tried.current ) {
			tried.current = true;
			verify( { key: autoKey } );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const resend = () => {
		setBusy( true );
		setError( '' );
		setNote( '' );
		api( 'public/booking/' + b.id + '/verify/resend', {
			method: 'POST',
			data: { token: b.token },
		} )
			.then( ( fresh ) => {
				const i = fresh.email_check || {};
				setWait( i.resend_in || 60 );
				setLeft( i.left || left );
				setCode( '' );
				setNote(
					text(
						'check.new_code_sent',
						__(
							'We sent a new code. The old one does not work any more.',
							'bookalia'
						)
					)
				);
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const change = () => {
		setBusy( true );
		api( 'public/booking/' + b.id + '/verify/cancel', {
			method: 'POST',
			data: { token: b.token },
		} )
			.catch( () => {} )
			.finally( () => {
				setBusy( false );
				onChange();
			} );
	};

	const over = left <= 0;
	return (
		<div className="bkf-card bkf-check" ref={ refEl } aria-live="polite">
			<div className="bkf-seal wait" aria-hidden="true">
				<svg
					width="30"
					height="30"
					viewBox="0 0 24 24"
					fill="none"
					stroke="currentColor"
					strokeWidth="2.2"
					strokeLinecap="round"
					strokeLinejoin="round"
				>
					<rect x="3" y="5" width="18" height="14" rx="2"></rect>
					<path d="M3 7l9 6 9-6"></path>
				</svg>
			</div>
			<h2 className="bkf-title">
				{ text( 'check.title', __( 'Check your email', 'bookalia' ) ) }
			</h2>
			{ info.masked ? (
				<p className="muted">
					{ text(
						'check.sent_to_mobile_email',
						__(
							'We sent a code to the email we have for this mobile.',
							'bookalia'
						)
					) }{ ' ' }
					<span dir="ltr">{ info.email || b.email }</span>
					{ '. ' }
					{ sprintf(
						text(
							'check.type_it_here',
							/* translators: %s: business word for booking. */ __(
								'Type it here, or tap the link in the email, to finish your %s.',
								'bookalia'
							)
						),
						term( 'booking' )
					) }
				</p>
			) : (
				<p className="muted">
					{ sprintf(
						text(
							'check.we_sent_a_code',
							/* translators: 1: email, 2: business word for booking. */ __(
								'We sent a 6 digit code to %1$s. Type it here, or tap the link in the email, to finish your %2$s.',
								'bookalia'
							)
						),
						info.email || b.email,
						term( 'booking' )
					) }
				</p>
			) }
			{ ! over && (
				<p className="bkf-small bkf-held" role="timer">
					{ sprintf(
						text(
							'check.time_held',
							/* translators: %s: time left, like 29:30. */ __(
								'We hold your time for %s',
								'bookalia'
							)
						),
						clock( left )
					) }
				</p>
			) }
			{ over && (
				<div className="bkf-err" role="alert">
					{ text(
						'check.time_ran_out',
						__(
							'The time ran out. If the time is still free, the code still works. Otherwise book again.',
							'bookalia'
						)
					) }
				</div>
			) }
			<div className="bkf-field">
				<label htmlFor="bkf-check-code">
					{ text(
						'form.6_digit_code',
						__( '6 digit code', 'bookalia' )
					) }
				</label>
				<input
					id="bkf-check-code"
					className="bkf-in bkf-code"
					type="text"
					inputMode="numeric"
					autoComplete="one-time-code"
					maxLength="6"
					dir="ltr"
					value={ code }
					onChange={ ( e ) =>
						setCode( e.target.value.replace( /\D/g, '' ) )
					}
					onKeyDown={ ( e ) => {
						if (
							'Enter' === e.key &&
							6 === code.length &&
							! busy
						) {
							verify( { code } );
						}
					} }
				/>
			</div>
			{ error && (
				<div className="bkf-err" role="alert">
					{ error }
				</div>
			) }
			{ note && ! error && (
				<p className="bkf-small muted" role="status">
					{ note }
				</p>
			) }
			<div className="bkf-act">
				<button
					type="button"
					className="bkf-btn pri grow"
					disabled={ busy || 6 !== code.length }
					onClick={ () => verify( { code } ) }
				>
					{ busy
						? text(
								'check.checking',
								__( 'Checking…', 'bookalia' )
							)
						: text( 'check.confirm', __( 'Confirm', 'bookalia' ) ) }
				</button>
			</div>
			<div className="bkf-act bkf-check-more">
				<button
					type="button"
					className="bkf-btn"
					disabled={ busy || wait > 0 || 0 === info.sends_left }
					onClick={ resend }
				>
					{ wait > 0
						? sprintf(
								text(
									'check.send_again_in',
									/* translators: %d: seconds. */ _n(
										'Send again in %d second',
										'Send again in %d seconds',
										wait,
										'bookalia'
									)
								),
								wait
							)
						: text(
								'check.send_again',
								__( 'Send the code again', 'bookalia' )
							) }
				</button>
				{ onChange && (
					<button
						type="button"
						className="bkf-btn"
						disabled={ busy }
						onClick={ change }
					>
						{ text(
							'check.change_email',
							__( 'Change email', 'bookalia' )
						) }
					</button>
				) }
			</div>
			<p className="bkf-small muted">
				{ text(
					'check.spam',
					__( 'No email? Check your spam folder.', 'bookalia' )
				) }
			</p>
		</div>
	);
}
