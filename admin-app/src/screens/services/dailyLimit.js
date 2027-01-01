/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "Most bookings in one day" in the service form: when the day is full, the service is not
 * offered any more that day. Added through the same list as other form parts
 * (bookalia.admin.serviceForm), so add-ons can place their parts around it.
 */
import { createElement } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../../term';
import { Field } from './parts';

const MAX = 500;

const dailyLimitPart = {
	id: 'daily-limit',
	place: 'section',
	title: __( 'Limits', 'bookalia' ),
	init: ( item ) => ( {
		maxDay: item && item.max_per_day ? String( item.max_per_day ) : '',
	} ),
	error: ( state ) => {
		const m = String( state.maxDay ).trim();
		if ( '' !== m && ! /^\d+$/.test( m ) ) {
			return sprintf( /* translators: %s: business word, like bookings. */ __( 'Most %s in one day must be a whole number. Leave it empty for no limit.', 'bookalia' ), term( 'booking', 'plural' ) );
		}
		if ( '' !== m && parseInt( m, 10 ) > MAX ) {
			return sprintf( /* translators: %s: business word, like bookings. */ __( 'Most %s in one day can be 500 at most.', 'bookalia' ), term( 'booking', 'plural' ) );
		}
		return '';
	},
	data: ( state ) => ( { max_per_day: String( state.maxDay ).trim() } ),
	render: ( { state, set } ) => (
		<Field id="sf-maxday" label={ sprintf( /* translators: %s: business word, like bookings. */ __( 'Most %s in one day', 'bookalia' ), term( 'booking', 'plural' ) ) } help={ __( 'When the day is full, it is not offered any more that day. Empty means no limit.', 'bookalia' ) }>
			<input id="sf-maxday" className="tin" type="number" min="0" max={ MAX } placeholder={ __( 'No limit', 'bookalia' ) } value={ state.maxDay } onChange={ ( e ) => set( { maxDay: e.target.value } ) } autoComplete="off" />
		</Field>
	),
};

addFilter( 'bookalia.admin.serviceForm', 'bookalia/daily-limit', ( parts ) => [ ...( Array.isArray( parts ) ? parts : [] ), dailyLimitPart ], 5 );
