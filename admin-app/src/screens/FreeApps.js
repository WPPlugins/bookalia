/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Connected apps: the apps that come with Bookalia. Add-ons can swap this for their own
 * list, which has these cards too.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { FeatureIcon } from '../FeatureIcon';

const boot = () => window.bookaliaAdmin || {};

export const freeApps = () => [
	{ id: 'google_calendar', name: __( 'Google Calendar', 'bookalia' ), text: __( 'Two way sync with your calendar', 'bookalia' ), icon: 'cal', go: 'settings?s=calendar', on: () => !! ( ( boot().modules || {} ).google_calendar || {} ).on },
	{ id: 'geonames', name: __( 'GeoNames', 'bookalia' ), text: __( 'City and postcode suggestions, and time zones from an address', 'bookalia' ), icon: 'pin', go: 'settings?s=geonames', on: () => !! boot().geo },
];

export default function FreeApps( { go } ) {
	return (
		<div className="fapps">
			{ freeApps().map( ( a ) => {
				const on = a.on();
				return (
					<div key={ a.id } className="card glass fapp" data-app={ a.id }>
						<div className="hd">
							<FeatureIcon id={ a.id } icon={ a.icon } size={ 18 } />
							<b>{ a.name }</b>
						</div>
						<p className="muted">{ a.text }</p>
						<span className={ 'pill ' + ( on ? 'p-done' : 'p-mute' ) } style={ { alignSelf: 'flex-start' } }>
							{ on ? __( 'On', 'bookalia' ) : __( 'Off', 'bookalia' ) }
						</span>
						<button type="button" className={ 'btn sm' + ( on ? ' dk' : '' ) } style={ { minHeight: 40 } } onClick={ () => go( a.go ) }>
							{ __( 'Set up', 'bookalia' ) }
						</button>
					</div>
				);
			} ) }
		</div>
	);
}
