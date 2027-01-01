/**
 * Hash routing: admin.php?page=bookalia#/calendar opens the Calendar screen.
 */
import { useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { SCREENS } from './screens';
import { hasScreen } from './screens/registry';

const read = () => {
	const key = window.location.hash.replace( /^#\/?/, '' ).split( /[/?]/ )[ 0 ];
	const known = Object.prototype.hasOwnProperty.call( SCREENS, key );
	if ( known && ( 'more' === key || hasScreen( key ) ) ) {
		return key;
	}
	// Add-ons can send people without the dashboard somewhere they may go (bookalia.admin.home).
	const home = applyFilters( 'bookalia.admin.home', 'dashboard' );
	return 'dashboard' !== home && hasScreen( home ) ? home : 'dashboard';
};

export default function useRoute() {
	const [ screen, setScreen ] = useState( read );

	useEffect( () => {
		const onHash = () => setScreen( read() );
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] );

	const go = ( key ) => {
		if ( '#/' + key === window.location.hash ) {
			setScreen( key );
			return;
		}
		window.location.hash = '/' + key;
	};

	return [ screen, go ];
}
