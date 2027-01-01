/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Check in: scan a booking's QR code with the phone camera, or type the booking code, then
 * mark the customer as arrived. Today's check ins show below, with Undo.
 *
 * The camera uses the browser's own QR reader (BarcodeDetector) when there is one, else the
 * bundled jsQR decoder reads frames from a canvas. Nothing leaves the site.
 */
import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import jsQR from 'jsqr';
import api from '../api';
import { initials } from '../screens';
import { avStyle } from './customers/ui';
import { useLoad, Loading, LoadError } from './parts';
import { StatusPill, dayLabel, fm, useBookingSetup } from './bookings/shared';
import BookingDetail from './bookings/BookingDetail';
import { term } from '../term';

export const hasCamera = () => typeof window !== 'undefined' && !! ( window.navigator.mediaDevices && window.navigator.mediaDevices.getUserMedia );

// Read a QR code from a video frame: the browser's reader first, else jsQR on a small canvas.
const makeReader = () => {
	if ( 'BarcodeDetector' in window ) {
		try {
			const detector = new window.BarcodeDetector( { formats: [ 'qr_code' ] } );
			return ( video ) => detector.detect( video ).then( ( codes ) => ( codes.length ? codes[ 0 ].rawValue : '' ) );
		} catch ( e ) {
			// Fall through to jsQR.
		}
	}
	const canvas = document.createElement( 'canvas' );
	const draw = canvas.getContext( '2d', { willReadFrequently: true } );
	return ( video ) => {
		const w = video.videoWidth;
		const h = video.videoHeight;
		if ( ! w || ! h ) {
			return Promise.resolve( '' );
		}
		const scale = Math.min( 1, 640 / Math.max( w, h ) );
		canvas.width = Math.round( w * scale );
		canvas.height = Math.round( h * scale );
		draw.drawImage( video, 0, 0, canvas.width, canvas.height );
		const img = draw.getImageData( 0, 0, canvas.width, canvas.height );
		const hit = jsQR( img.data, img.width, img.height, { inversionAttempts: 'dontInvert' } );
		return Promise.resolve( hit ? hit.data : '' );
	};
};

function Scanner( { onCode, onClose } ) {
	const video = useRef( null );
	const [ err, setErr ] = useState( '' );
	useEffect( () => {
		let stream = null;
		let stop = false;
		let timer = 0;
		const read = makeReader();
		window.navigator.mediaDevices
			.getUserMedia( { video: { facingMode: 'environment' }, audio: false } )
			.then( ( s ) => {
				stream = s;
				if ( stop || ! video.current ) {
					s.getTracks().forEach( ( t ) => t.stop() );
					return;
				}
				video.current.srcObject = s;
				video.current.play().catch( () => {} );
				const tick = () => {
					if ( stop || ! video.current ) {
						return;
					}
					read( video.current )
						.then( ( text ) => {
							if ( text && ! stop ) {
								stop = true;
								onCode( text );
								return;
							}
							timer = setTimeout( tick, 250 );
						} )
						.catch( () => {
							timer = setTimeout( tick, 400 );
						} );
				};
				tick();
			} )
			.catch( () => setErr( __( 'We could not open the camera. Allow camera use, or type the code.', 'bookalia' ) ) );
		return () => {
			stop = true;
			clearTimeout( timer );
			if ( stream ) {
				stream.getTracks().forEach( ( t ) => t.stop() );
			}
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	return (
		<div className="ciscan">
			{ err ? (
				<p className="err" role="alert">
					{ err }
				</p>
			) : (
				<div className="cicam">
					<video ref={ video } playsInline muted aria-label={ __( 'Camera', 'bookalia' ) }></video>
					<span className="ciframe" aria-hidden="true"></span>
				</div>
			) }
			<button type="button" className="btn gh" onClick={ onClose }>
				{ __( 'Stop the camera', 'bookalia' ) }
			</button>
		</div>
	);
}

export default function CheckIn( { flash } ) {
	const { setup } = useBookingSetup();
	const today = setup ? setup.today : '';
	const [ code, setCode ] = useState( '' );
	const [ scan, setScan ] = useState( false );
	const [ res, setRes ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const [ open, setOpen ] = useState( 0 );
	const list = useLoad( 'checkin' );

	const look = ( text, via ) => {
		const value = String( text ).trim();
		if ( ! value ) {
			setErr( sprintf( /* translators: %s: business word, like service or client. */ __( 'Type the %s code, like BK7F3K9Q.', 'bookalia' ), term( 'booking' ) ) );
			return;
		}
		setErr( '' );
		setRes( null );
		setBusy( true );
		api( 'checkin/look', { query: { scan: value } } )
			.then( ( r ) => setRes( Object.assign( {}, r, { via } ) ) )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const act = ( path, then ) => {
		setBusy( true );
		setErr( '' );
		api( path, { method: 'POST', data: { id: res.booking.id, via: res.via } } )
			.then( ( r ) => {
				setRes( Object.assign( {}, r, { via: res.via } ) );
				then( r );
				list.reload();
			} )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const undoRow = ( id ) =>
		api( 'checkin/undo', { method: 'POST', data: { id } } )
			.then( () => {
				flash( __( 'Check in undone', 'bookalia' ) );
				list.reload();
				if ( res && res.booking.id === id ) {
					setRes( null );
				}
			} )
			.catch( ( e ) => flash( e.message ) );

	const b = res && ! res.kind && res.booking;
	// Add-ons show their own result for a scan that is not a booking.
	const other =
		res && res.kind
			? applyFilters( 'bookalia.admin.checkinResult', null, {
					res,
					setRes,
					flash,
					reload: list.reload,
					next: () => {
						setRes( null );
						setCode( '' );
						if ( hasCamera() ) {
							setScan( true );
						}
					},
			  } )
			: null;
	const rows = list.data ? list.data.items : [];
	const inNow = {};
	// Newest first: the first line for a booking is its current state.
	rows.forEach( ( r ) => {
		if ( ! r.kind && ! ( r.id in inNow ) ) {
			inNow[ r.id ] = 'checked_in' === r.action;
		}
	} );
	const atTime = ( utc ) => {
		const d = new Date( String( utc ).replace( ' ', 'T' ) + 'Z' );
		return isNaN( d.getTime() ) ? '' : d.toLocaleTimeString( [], { hour: 'numeric', minute: '2-digit' } );
	};

	return (
		<div className="ciwrap">
			<div className="dsec">
				<div className="ain">
					<input
						id="ci-code"
						type="text"
						aria-label={ sprintf( /* translators: %s: business word, like booking. */ __( '%s code', 'bookalia' ), term( 'booking', 'singular', true ) ) }
						placeholder={ __( 'Type the code, like BK7F3K9Q', 'bookalia' ) }
						value={ code }
						onChange={ ( e ) => setCode( e.target.value.toUpperCase() ) }
						onKeyDown={ ( e ) => {
							if ( 'Enter' === e.key ) {
								e.preventDefault();
								look( code, 'code' );
							}
						} }
						autoComplete="off"
						autoCapitalize="characters"
						spellCheck="false"
					/>
					<button type="button" className="send" onClick={ () => look( code, 'code' ) } disabled={ busy } aria-label={ __( 'Find', 'bookalia' ) }>
						→
					</button>
				</div>
				{ hasCamera() && ! scan && (
					<button type="button" className="btn dk ciopen" onClick={ () => setScan( true ) }>
						{ __( 'Scan the QR code', 'bookalia' ) }
					</button>
				) }
				{ ! hasCamera() && <p className="muted" style={ { margin: 0, fontSize: 13 } }>{ __( 'This browser cannot use the camera here. Type the code instead.', 'bookalia' ) }</p> }
				{ scan && (
					<Scanner
						onCode={ ( text ) => {
							setScan( false );
							look( text, 'qr' );
						} }
						onClose={ () => setScan( false ) }
					/>
				) }
				{ busy && ! res && <span className="muted">{ __( 'Looking…', 'bookalia' ) }</span> }
				{ err && (
					<p className="err" role="alert" style={ { margin: 0 } }>
						{ err }
					</p>
				) }
			</div>

			{ other }
			{ b && (
				<div className={ 'dsec ciresult' + ( res.checked_in ? ' in' : '' ) } role="status" aria-live="polite">
					<div className="cihead">
						<span className="av" style={ avStyle( b.customer || '?', 44 ) }>
							{ initials( b.customer || '?' ) }
						</span>
						<div style={ { flex: 1, minWidth: 0 } }>
							<b style={ { fontSize: 16 } }>{ b.customer }</b>
							<div className="muted" style={ { fontSize: 13 } }>
								{ b.service + ' · ' + dayLabel( b.date, today ) + ', ' + fm( b.time ) }
							</div>
							<div className="muted mono" style={ { fontSize: 12 } }>
								{ b.code }
							</div>
						</div>
						<StatusPill b={ b } />
					</div>
					{ res.warning && <span className="pill p-pend">{ res.warning }</span> }
					{ b.due_cents > 0 && <span className="pill p-pend">{ sprintf( /* translators: %s: amount. */ __( '%s still to pay', 'bookalia' ), b.due_display ) }</span> }
					{ res.checked_in ? (
						<p className="ciok">
							{ res.already
								? sprintf( /* translators: %s: time. */ __( 'Already checked in at %s.', 'bookalia' ), atTime( res.checked_in.at ) )
								: sprintf( /* translators: %s: time. */ __( 'Checked in at %s.', 'bookalia' ), atTime( res.checked_in.at ) ) }
						</p>
					) : null }
					<div className="cibtns">
						{ ! res.checked_in && res.can && (
							<button type="button" className="btn dk" disabled={ busy } onClick={ () => act( 'checkin', ( r ) => flash( sprintf( /* translators: %s: customer. */ __( '%s checked in', 'bookalia' ), r.booking.customer ) ) ) }>
								{ __( 'Check in now', 'bookalia' ) }
							</button>
						) }
						{ res.checked_in && (
							<button type="button" className="btn" disabled={ busy } onClick={ () => act( 'checkin/undo', () => flash( __( 'Check in undone', 'bookalia' ) ) ) }>
								{ __( 'Undo', 'bookalia' ) }
							</button>
						) }
						<button type="button" className="btn gh" onClick={ () => setOpen( b.id ) }>
							{ __( 'Open', 'bookalia' ) }
						</button>
						<button
							type="button"
							className="btn gh"
							onClick={ () => {
								setRes( null );
								setCode( '' );
								if ( hasCamera() ) {
									setScan( true );
								}
							} }
						>
							{ __( 'Next', 'bookalia' ) }
						</button>
					</div>
				</div>
			) }

			<div className="dsec">
				<div className="stl" style={ { margin: 0 } }>
					{ __( 'Checked in today', 'bookalia' ) }
				</div>
				{ ! list.data && ( list.error ? <LoadError message={ list.error } retry={ list.reload } /> : <Loading /> ) }
				{ list.data && ! rows.length && (
					<p className="muted" style={ { margin: 0 } }>
						{ __( 'Nobody checked in yet today.', 'bookalia' ) }
					</p>
				) }
				{ rows.map( ( r, i ) => (
					<div key={ ( r.kind || 'b' ) + r.id + '-' + i } className="cirow">
						<span className="av" style={ avStyle( r.customer || '?' ) }>
							{ initials( r.customer || '?' ) }
						</span>
						<div style={ { flex: 1, minWidth: 0 } }>
							<b>{ r.customer || r.code }</b>
							<div className="muted" style={ { fontSize: 12 } }>
								{ r.service + ' · ' + dayLabel( r.date, today ) + ', ' + fm( r.time ) }
							</div>
							<div className="muted" style={ { fontSize: 12 } }>
								{ 'checked_in' === r.action
									? sprintf( /* translators: 1: time, 2: person. */ __( 'Checked in at %1$s by %2$s', 'bookalia' ), atTime( r.at ), r.by || '-' )
									: sprintf( /* translators: 1: time, 2: person. */ __( 'Undone at %1$s by %2$s', 'bookalia' ), atTime( r.at ), r.by || '-' ) }
							</div>
						</div>
						{ ! r.kind && 'checked_in' === r.action && inNow[ r.id ] && rows.findIndex( ( x ) => ! x.kind && x.id === r.id ) === i && (
							<button type="button" className="btn sm gh" onClick={ () => undoRow( r.id ) }>
								{ __( 'Undo', 'bookalia' ) }
							</button>
						) }
					</div>
				) ) }
			</div>

			{ !! open && <BookingDetail id={ open } setup={ setup } flash={ flash } onClose={ () => setOpen( 0 ) } onChanged={ () => list.reload() } /> }
		</div>
	);
}
