/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Import and export: download chosen parts of your Bookalia data as one
 * file, and bring a file back in with a preview first.
 */
import { createElement, Fragment, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Seg, downloadText } from './section';
import { term } from '../../term';

const MAX = 20 * 1024 * 1024;

const baseParts = () => [
	[ 'settings', __( 'Settings', 'bookalia' ), __( 'Everything in Settings and your own statuses. Passwords and secret keys are never included.', 'bookalia' ) ],
	[ 'services', term( 'service', 'plural', true ), __( 'With their categories and extras, and your own working details.', 'bookalia' ) ],
	[ 'customers', term( 'customer', 'plural', true ), __( 'With their groups.', 'bookalia' ) ],
	[ 'bookings', term( 'booking', 'plural', true ), sprintf( /* translators: 1: business word for bookings, 2: for service, 3: for customer. */ __( '%1$s come in only when their %2$s and %3$s are on the site.', 'bookalia' ), term( 'booking', 'plural', true ), term( 'service' ), term( 'customer' ) ) ],
	[ 'notifications', __( 'Notifications', 'bookalia' ), __( 'Your email messages.', 'bookalia' ) ],
	[ 'form_fields', __( 'Form fields', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Your own questions on the %s form.', 'bookalia' ), term( 'booking' ) ) ],
];

// Add-ons add their own parts.
const parts = () => applyFilters( 'bookalia.admin.transferParts', baseParts() );

function Picks( { value, onChange, only } ) {
	return (
		<div className="ilist">
			{ parts()
				.filter( ( p ) => ! only || only.indexOf( p[ 0 ] ) >= 0 )
				.map( ( p ) => (
					<label key={ p[ 0 ] } className="irow" style={ { cursor: 'pointer' } }>
						<input type="checkbox" checked={ value.indexOf( p[ 0 ] ) >= 0 } onChange={ () => onChange( value.indexOf( p[ 0 ] ) >= 0 ? value.filter( ( x ) => x !== p[ 0 ] ) : value.concat( [ p[ 0 ] ] ) ) } style={ { width: 20, height: 20 } } />
						<span className="g">
							<span className="il" style={ { fontWeight: 600, display: 'block' } }>
								{ p[ 1 ] }
							</span>
							<span className="ihelp">{ p[ 2 ] }</span>
						</span>
					</label>
				) ) }
		</div>
	);
}

export default function DataTransfer( { flash } ) {
	const [ out, setOut ] = useState( [ 'settings', 'services' ] );
	const [ busy, setBusy ] = useState( false );
	const [ file, setFile ] = useState( null );
	const [ preview, setPreview ] = useState( null );
	const [ reading, setReading ] = useState( false );
	const [ use, setUse ] = useState( [] );
	const [ mode, setMode ] = useState( 'skip' );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( null );
	const input = useRef();

	const exportNow = () => {
		setBusy( true );
		api( 'data/export', { query: { parts: out.join( ',' ) } } )
			.then( ( data ) => {
				downloadText( 'bookalia-export-' + new Date().toISOString().slice( 0, 10 ) + '.json', JSON.stringify( data, null, 1 ), 'application/json' );
				flash( __( 'Export downloaded', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const pick = ( e ) => {
		const f = e.target.files && e.target.files[ 0 ];
		e.target.value = '';
		setError( '' );
		setPreview( null );
		setDone( null );
		if ( ! f ) {
			return;
		}
		if ( f.size > MAX ) {
			setError( __( 'This file is too big. The most is 20 MB.', 'bookalia' ) );
			return;
		}
		const reader = new window.FileReader();
		reader.onload = () => {
			let data = null;
			try {
				data = JSON.parse( String( reader.result ) );
			} catch ( err ) {
				setError( __( 'This is not a Bookalia export file.', 'bookalia' ) );
				return;
			}
			setBusy( true );
			setReading( true );
			api( 'data/preview', { method: 'POST', data: { file: data } } )
				.then( ( r ) => {
					setFile( { name: f.name, data } );
					setPreview( r.parts );
					setUse( Object.keys( r.parts ) );
				} )
				.catch( ( err ) => setError( err.message ) )
				.finally( () => {
					setBusy( false );
					setReading( false );
				} );
		};
		reader.readAsText( f );
	};

	const importNow = () => {
		setBusy( true );
		setError( '' );
		api( 'data/import', { method: 'POST', data: { file: file.data, mode, parts: use } } )
			.then( ( r ) => {
				setDone( r.parts );
				setPreview( null );
				setFile( null );
				flash( __( 'Import finished', 'bookalia' ) );
			} )
			.catch( ( err ) => setError( err.message ) )
			.finally( () => setBusy( false ) );
	};

	const label = ( key ) => ( parts().find( ( p ) => p[ 0 ] === key ) || [ key, key ] )[ 1 ];

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Export', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Download a copy of your Bookalia data as one file. Use it as a backup or to move to another site.', 'bookalia' ) }
			</p>
			<Picks value={ out } onChange={ setOut } />
			<div>
				<button type="button" className="btn dk" disabled={ busy || ! out.length } onClick={ exportNow }>
					{ __( 'Download export file', 'bookalia' ) }
				</button>
			</div>

			<h3 className="ihead">{ __( 'Import', 'bookalia' ) }</h3>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Bring in a file made by Bookalia export. You see what is in it before anything changes.', 'bookalia' ) }
			</p>
			<div>
				<input ref={ input } type="file" accept=".json,application/json" onChange={ pick } hidden />
				<button type="button" className="btn gh" disabled={ busy } onClick={ () => input.current && input.current.click() }>
					{ reading ? __( 'Reading the file...', 'bookalia' ) : __( 'Choose a file', 'bookalia' ) }
				</button>
			</div>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			{ preview && (
				<Fragment>
					<div className="ihelp">{ sprintf( /* translators: %s: file name. */ __( 'In %s:', 'bookalia' ), file.name ) }</div>
					<div className="ilist">
						{ Object.keys( preview ).map( ( key ) => (
							<label key={ key } className="irow" style={ { cursor: 'pointer' } }>
								<input type="checkbox" checked={ use.indexOf( key ) >= 0 } onChange={ () => setUse( use.indexOf( key ) >= 0 ? use.filter( ( x ) => x !== key ) : use.concat( [ key ] ) ) } style={ { width: 20, height: 20 } } />
								<span className="g">
									<span className="il" style={ { fontWeight: 600, display: 'block' } }>
										{ label( key ) }
									</span>
									<span className="ihelp">
										{ sprintf( /* translators: 1: number in the file, 2: number already on this site. */ __( '%1$d in the file, %2$d already here', 'bookalia' ), preview[ key ].total, preview[ key ].matches ) }
									</span>
								</span>
							</label>
						) ) }
					</div>
					<div className="irow" style={ { padding: 0, border: 0 } }>
						<div className="g">
							<div className="il">{ __( 'When something is already here', 'bookalia' ) }</div>
						</div>
						<Seg
							label={ __( 'When something is already here', 'bookalia' ) }
							value={ mode }
							onChange={ setMode }
							opts={ [
								[ 'skip', __( 'Keep mine', 'bookalia' ) ],
								[ 'update', __( 'Use the file', 'bookalia' ) ],
							] }
						/>
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" disabled={ busy || ! use.length } onClick={ importNow }>
							{ busy ? __( 'Importing...', 'bookalia' ) : __( 'Import', 'bookalia' ) }
						</button>
						<button
							type="button"
							className="btn gh"
							disabled={ busy }
							onClick={ () => {
								setPreview( null );
								setFile( null );
							} }
						>
							{ __( 'Cancel', 'bookalia' ) }
						</button>
					</div>
				</Fragment>
			) }
			{ done && (
				<div className="ilist" role="status">
					{ Object.keys( done ).map( ( key ) => (
						<div key={ key } className="irow">
							<div className="g">
								<div className="il" style={ { fontWeight: 600 } }>
									{ label( key ) }
								</div>
							</div>
							<span className="muted">
								{ sprintf( /* translators: 1: added, 2: updated, 3: skipped. */ __( '%1$d added, %2$d updated, %3$d skipped', 'bookalia' ), done[ key ].added, done[ key ].updated, done[ key ].skipped ) }
							</span>
						</div>
					) ) }
				</div>
			) }
		</Fragment>
	);
}
