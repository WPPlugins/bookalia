/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Small pieces the real screens share: loading data, a select with the design arrow,
 * an on/off switch, and the loading and error cards.
 */
import { createElement, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import api from '../api';
import { Icon } from '../icons';

/**
 * Load one REST path. Returns { data, setData, error, loading, reload }.
 *
 * @param {string} path  REST path after bookalia/v1/.
 * @param {Object} query Query args. A change loads again.
 */
export function useLoad( path, query ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( true );
	const key = JSON.stringify( query || {} );
	// Only the newest request counts: a slow answer to an older one never replaces it.
	const last = useRef( 0 );

	const reload = useCallback( () => {
		// No path: nothing to load.
		if ( ! path ) {
			setLoading( false );
			return Promise.resolve();
		}
		const turn = ++last.current;
		const newest = ( fn ) => ( value ) => ( turn === last.current ? fn( value ) : undefined );
		setLoading( true );
		return api( path, { query: JSON.parse( key ) } )
			.then(
				newest( ( json ) => {
					setData( json );
					setError( '' );
				} )
			)
			.catch( newest( ( e ) => setError( e.message ) ) )
			.finally( newest( () => setLoading( false ) ) );
	}, [ path, key ] );

	useEffect( () => {
		reload();
	}, [ reload ] );

	return { data, setData, error, loading, reload };
}

export function Select( { id, label, value, onChange, opts, full, className = 'tin' } ) {
	return (
		<div className={ 'fsel' + ( full ? ' full' : '' ) }>
			<select id={ id } className={ className } aria-label={ id ? undefined : label } value={ value } onChange={ ( e ) => onChange( e.target.value ) }>
				{ opts.map( ( o ) => (
					<option key={ o[ 0 ] } value={ o[ 0 ] }>
						{ o[ 1 ] }
					</option>
				) ) }
			</select>
			<Icon d="down" size={ 14 } width={ 2.6 } />
		</div>
	);
}

export function Switch( { on, onClick, label, disabled } ) {
	return <button type="button" className={ 'sw' + ( on ? ' on' : '' ) } onClick={ onClick } aria-pressed={ on } aria-label={ label } disabled={ disabled }></button>;
}

// A switch in a settings row, at the end of the row like the fields above and below it.
export function SwitchEnd( props ) {
	return (
		<div className="swend">
			<Switch { ...props } />
		</div>
	);
}

export function Loading() {
	return (
		<section className="card glass emptyc" aria-busy="true">
			<span className="muted">{ __( 'Loading...', 'bookalia' ) }</span>
		</section>
	);
}

export function LoadError( { message, retry } ) {
	return (
		<section className="card glass emptyc" role="alert">
			<b style={ { fontSize: 17 } }>{ __( 'We could not load this', 'bookalia' ) }</b>
			<span className="muted" style={ { fontSize: 14 } }>
				{ message }
			</span>
			<button type="button" className="btn" onClick={ retry }>
				{ __( 'Try again', 'bookalia' ) }
			</button>
		</section>
	);
}

// Lower case text for search, so "Bondi" matches "bondi".
export const hit = ( q, parts ) => {
	const s = String( q || '' ).trim().toLowerCase();
	return ! s || parts.some( ( p ) => String( p || '' ).toLowerCase().indexOf( s ) >= 0 );
};
