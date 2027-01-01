/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * GeoNames in the admin: an address field with city and postcode suggestions, and a
 * "Detect time zone" button. Both only do something when GeoNames is on in Settings, Apps.
 * An add-on uses the same parts through window.bookaliaAdminUI.
 */
import { createElement, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import api from './api';
import PlaceField from '../../front-app/src/PlaceField';

export const geoOn = () => !! ( window.bookaliaAdmin || {} ).geo;

export const geoCredit = () => __( 'Places from GeoNames (CC BY 4.0)', 'bookalia' );

const search = ( q ) =>
	api( 'geo/places', { query: { q } } )
		.then( ( r ) => r.items || [] )
		.catch( () => [] );

/**
 * An address field. With GeoNames off it is a plain input or textarea.
 *
 * @param {Object}   props
 * @param {string}   props.id           Input id.
 * @param {string}   props.value        Address.
 * @param {Function} props.onChange     Gets the new text.
 * @param {boolean}  props.multiline    Textarea.
 * @param {string}   props.placeholder  Placeholder.
 * @param {string}   props.autoComplete Browser autocomplete.
 * @param {string}   props.className    Input class.
 */
export function AddressInput( { id, value, onChange, multiline = false, placeholder = '', autoComplete = 'street-address', className = 'tin' } ) {
	if ( geoOn() ) {
		return <PlaceField id={ id } value={ value } onChange={ onChange } search={ search } credit={ geoCredit() } multiline={ multiline } className={ className + ( multiline ? ' ta' : '' ) } placeholder={ placeholder } />;
	}
	const props = { id, className: className + ( multiline ? ' ta' : '' ), value: value || '', placeholder, autoComplete, onChange: ( e ) => onChange( e.target.value ), style: { width: '100%' } };
	return multiline ? createElement( 'textarea', Object.assign( props, { rows: 2 } ) ) : createElement( 'input', Object.assign( props, { type: 'text' } ) );
}

/**
 * "Detect time zone": asks GeoNames for the address's time zone and hands it back.
 * Only a suggestion; the owner saves the form.
 *
 * @param {Object}   props
 * @param {string}   props.address Address to look up.
 * @param {Function} props.onFound Gets the time zone id.
 */
export function DetectTimezone( { address, onFound } ) {
	const [ busy, setBusy ] = useState( false );
	const [ note, setNote ] = useState( '' );
	const [ bad, setBad ] = useState( false );
	if ( ! geoOn() ) {
		return null;
	}
	const run = () => {
		if ( ! String( address || '' ).trim() ) {
			setBad( true );
			setNote( __( 'Add the address first.', 'bookalia' ) );
			return;
		}
		setBusy( true );
		setNote( '' );
		api( 'geonames/timezone', { query: { address } } )
			.then( ( r ) => {
				onFound( r.timezone );
				setBad( false );
				setNote( __( 'Time zone found. Save to keep it.', 'bookalia' ) );
			} )
			.catch( ( e ) => {
				setBad( true );
				setNote( e.message );
			} )
			.finally( () => setBusy( false ) );
	};
	return (
		<div style={ { display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginTop: 8 } }>
			<button type="button" className="btn gh sm" style={ { minHeight: 40 } } disabled={ busy } onClick={ run }>
				{ busy ? __( 'Looking...', 'bookalia' ) : __( 'Detect time zone', 'bookalia' ) }
			</button>
			{ note && (
				<span className={ bad ? 'err' : 'ihelp' } role="status">
					{ note }
				</span>
			) }
		</div>
	);
}
