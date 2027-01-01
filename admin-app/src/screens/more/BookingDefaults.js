/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, General, Booking defaults: the status of new website bookings (the same
 * setting as in Booking rules), the status for pay at the shop, and the length of new services.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError, Select } from '../parts';
import { useSection, Row, SaveBar } from './section';
import { term } from '../../term';

export default function BookingDefaults( { flash } ) {
	const s = useSection( 'booking-defaults', sprintf( /* translators: %s: business word, like service or client. */ __( '%s defaults saved', 'bookalia' ), term( 'booking', 'singular', true ) ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const statuses = [
		[ 'confirmed', __( 'Confirmed straight away', 'bookalia' ) ],
		[ 'pending', __( 'Waiting for you to approve', 'bookalia' ) ],
	];

	return (
		<Fragment>
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'New website %s', 'bookalia' ), term( 'booking', 'plural' ) ) }</h3>
			<div className="ilist">
				<Row id="bd-new" label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Status of new %s', 'bookalia' ), term( 'booking', 'plural' ) ) } help={ sprintf( /* translators: 1: business word for bookings, 2: business word for booking. */ __( '%1$s paid online wait until the payment comes in. This is the same setting as in %2$s rules.', 'bookalia' ), term( 'booking', 'plural', true ), term( 'booking', 'singular', true ) ) } error={ s.errors.new_status }>
					<Select id="bd-new" full value={ s.form.new_status } onChange={ ( v ) => s.set( { new_status: v } ) } opts={ statuses } />
				</Row>
				<Row id="bd-shop" label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'When the %s picks pay at the shop', 'bookalia' ), term( 'customer' ) ) } error={ s.errors.shop_status }>
					<Select id="bd-shop" full value={ s.form.shop_status } onChange={ ( v ) => s.set( { shop_status: v } ) } opts={ [ [ 'same', __( 'Same as above', 'bookalia' ) ] ].concat( statuses ) } />
				</Row>
			</div>
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'service', 'plural' ) ) }</h3>
			<div className="ilist">
				<Row id="bd-len" label={ __( 'Length to start with', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'In minutes. You can change it on each %s.', 'bookalia' ), term( 'service' ) ) } error={ s.errors.service_length }>
					<input id="bd-len" className="tin" type="number" min="5" max="600" step="5" value={ s.form.service_length } onChange={ ( e ) => s.set( { service_length: e.target.value } ) } style={ { width: 110 } } />
				</Row>
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash ) } />
		</Fragment>
	);
}
