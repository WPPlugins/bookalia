/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Shared pieces for the small settings sections: load and save one /settings/{slug},
 * a labelled row, a switch row and the Save button.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import api from '../../api';
import { useLoad, SwitchEnd } from '../parts';

// Load a section, keep a draft, and save it. After a save the formats the app uses update too.
export function useSection( slug, savedMessage ) {
	const saved = useLoad( 'settings/' + slug );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const save = ( flash, data ) => {
		setBusy( true );
		setErrors( {} );
		return api( 'settings/' + slug, { method: 'PUT', data: data || form } )
			.then( ( next ) => {
				if ( next._prefs && window.bookaliaAdmin ) {
					window.bookaliaAdmin.prefs = next._prefs;
				}
				delete next._prefs;
				setForm( next );
				saved.setData( next );
				flash( savedMessage );
			} )
			.catch( ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } ) )
			.finally( () => setBusy( false ) );
	};
	return { saved, form, set, errors, busy, save };
}

export function Row( { id, label, help, error, children } ) {
	return (
		<div className="irow">
			<div className="g">
				<label className="il" htmlFor={ id }>
					{ label }
				</label>
				{ help && <div className="ihelp">{ help }</div> }
				{ error && (
					<div className="err" id={ id + '-err' } role="alert">
						{ error }
					</div>
				) }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

export function SwitchRow( { label, help, on, onClick, error, disabled } ) {
	return (
		<div className="irow">
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ label }
				</div>
				{ help && <div className="ihelp">{ help }</div> }
				{ error && <div className="err">{ error }</div> }
			</div>
			<SwitchEnd on={ !! on } label={ label } disabled={ disabled } onClick={ onClick } />
		</div>
	);
}

export function SaveBar( { busy, onSave, error } ) {
	return (
		<div style={ { display: 'flex', flexDirection: 'column', gap: 8 } }>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			<div>
				<button type="button" className="btn dk" disabled={ busy } onClick={ onSave }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</div>
	);
}

// A segmented choice: opts is [ [ value, label ], ... ].
export function Seg( { label, value, opts, onChange } ) {
	return (
		<div className="seg" role="group" aria-label={ label }>
			{ opts.map( ( o ) => (
				<button key={ o[ 0 ] } type="button" className={ 'sb' + ( value === o[ 0 ] ? ' on' : '' ) } aria-pressed={ value === o[ 0 ] } onClick={ () => onChange( o[ 0 ] ) }>
					{ o[ 1 ] }
				</button>
			) ) }
		</div>
	);
}

// Save a text as a file the browser downloads.
export function downloadText( name, text, type ) {
	const blob = new window.Blob( [ text ], { type: type || 'text/plain;charset=utf-8' } );
	const url = window.URL.createObjectURL( blob );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = name;
	document.body.appendChild( a );
	a.click();
	a.remove();
	window.setTimeout( () => window.URL.revokeObjectURL( url ), 1000 );
}
