/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Address fields on the website form and the portal. With GeoNames on, they suggest cities and
 * postcodes through Bookalia's own server (the GeoNames username never reaches the browser).
 * Off, or on any error, they are plain text fields.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api, front } from './util';
import { text } from './texts';
import PlaceField from './PlaceField';

const search = ( q ) =>
	api( 'geo/places', { query: { q } } )
		.then( ( r ) => r.items || [] )
		.catch( () => [] );

/**
 * @param {Object}   props
 * @param {string}   props.id        Input id.
 * @param {string}   props.value     Address.
 * @param {Function} props.onChange  Gets the new text.
 * @param {boolean}  props.multiline Textarea.
 */
export default function AddressField( { id, value, onChange, multiline = false } ) {
	if ( front().geo ) {
		return <PlaceField id={ id } value={ value } onChange={ onChange } search={ search } multiline={ multiline } className="bkf-in" credit={ text( 'form.places_credit', __( 'Places from GeoNames (CC BY 4.0)', 'bookalia' ) ) } />;
	}
	const props = { id, className: 'bkf-in', value: value || '', autoComplete: 'street-address', onChange: ( e ) => onChange( e.target.value ) };
	return multiline ? createElement( 'textarea', Object.assign( props, { rows: 2 } ) ) : createElement( 'input', Object.assign( props, { type: 'text' } ) );
}
