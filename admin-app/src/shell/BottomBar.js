/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Phone only: the bottom tab bar and the floating add button.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { Icon } from '../icons';
import { term } from '../term';
import { hasScreen } from '../screens/registry';
import { useAlerts } from './alerts';

const TABS = [
	[ 'dashboard', __( 'Today', 'bookalia' ), 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z' ],
	[ 'calendar', __( 'Calendar', 'bookalia' ), 'cal' ],
	[ 'assistant', __( 'Assistant', 'bookalia' ), 'spark1' ],
	[ 'appointments', term( 'booking', 'plural', true ), 'check' ],
];

// Add-ons can swap the phone tabs with bookalia.admin.tabs: [ screen, label, icon ]. Run once.
let tabs = null;
const tabList = () => {
	if ( ! tabs ) {
		tabs = applyFilters( 'bookalia.admin.tabs', TABS.slice() );
	}
	return tabs;
};

export default function BottomBar( { screen, go, fabLabel, onFab } ) {
	const inTabs = tabList().some( ( t ) => t[ 0 ] === screen );
	// The same counts as the side menu: bookings to confirm, and add-on counts (like an inbox).
	const alerts = useAlerts();
	const badges = Object.assign( {}, alerts.more || {}, { appointments: alerts.pending } );
	return (
		<Fragment>
			<nav className="bottom glass" aria-label={ __( 'Main menu', 'bookalia' ) }>
				{ tabList().filter( ( t ) => hasScreen( t[ 0 ] ) ).map( ( [ key, label, icon ] ) => (
					<button key={ key } type="button" className={ 'bn' + ( screen === key ? ' on' : '' ) } onClick={ () => go( key ) } aria-current={ screen === key ? 'page' : undefined }>
						<span className="bnico">
							<Icon d={ icon } size={ 22 } />
							{ badges[ key ] > 0 && <span className="bnb">{ badges[ key ] > 99 ? '99+' : badges[ key ] }</span> }
						</span>
						{ label }
					</button>
				) ) }
				<button type="button" className={ 'bn' + ( inTabs ? '' : ' on' ) } onClick={ () => go( 'more' ) } aria-current={ screen === 'more' ? 'page' : undefined }>
					<Icon d="more" size={ 22 } />
					{ __( 'More', 'bookalia' ) }
				</button>
			</nav>
			{ onFab && (
				<button type="button" className="fab" onClick={ onFab } aria-label={ fabLabel }>
					<Icon d="plus" size={ 24 } width={ 2.4 } />
				</button>
			) }
		</Fragment>
	);
}
