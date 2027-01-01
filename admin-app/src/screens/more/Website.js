/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Website options: visitor time zone, mobile number check, and
 * loading the website script on every page.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError } from '../parts';
import { useSection, SwitchRow, SaveBar } from './section';
import { term } from '../../term';

export default function Website( { flash } ) {
	const s = useSection( 'website', __( 'Website options saved', 'bookalia' ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const toggle = ( k ) => () => s.set( { [ k ]: ! s.form[ k ] } );
	return (
		<Fragment>
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), term( 'booking', 'singular', true ) ) }</h3>
			<div className="ilist">
				<SwitchRow
					label={ __( "Show times in the visitor's time zone", 'bookalia' ) }
					help={ sprintf( /* translators: 1: business word for services, 2: business word for bookings. */ __( 'For online %1$s and visitors from other places. The form uses the time zone of their device and says so under the times. %2$s are still saved in your time zone.', 'bookalia' ), term( 'service', 'plural' ), term( 'booking', 'plural', true ) ) }
					on={ s.form.customer_timezone }
					onClick={ toggle( 'customer_timezone' ) }
				/>
				<SwitchRow label={ __( 'Ask for a mobile number', 'bookalia' ) } help={ __( 'The mobile number becomes required and must have at least 8 digits.', 'bookalia' ) } on={ s.form.phone_check } onClick={ toggle( 'phone_check' ) } />
			</div>
			<h3 className="ihead">{ __( 'Page builders', 'bookalia' ) }</h3>
			<div className="ilist">
				<SwitchRow
					label={ __( 'Load Bookalia on every page', 'bookalia' ) }
					help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Turn on if the %s form does not show inside a popup, tab or builder block. When off, Bookalia only loads on pages that use it, which keeps other pages fast.', 'bookalia' ), term( 'booking' ) ) }
					on={ s.form.load_everywhere }
					onClick={ toggle( 'load_everywhere' ) }
				/>
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash ) } />
		</Fragment>
	);
}
