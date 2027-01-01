/**
 * Extension points for add-ons.
 *
 * This app never imports an add-on. Instead, an add-on's own script adds filters with
 * @wordpress/hooks before the admin app starts, and they run here once:
 *
 *   bookalia.admin.screens   Screen titles, help lines and buttons (see screens.js SCREENS).
 *   bookalia.admin.views     Screen components (see screens/registry.js VIEWS).
 *   bookalia.admin.drawers   Drawer components (see screens/registry.js DRAWERS).
 *   bookalia.admin.menu      Sidebar groups and their screens (see screens.js NAV_GROUPS).
 *   bookalia.admin.more      Items on the phone More page (see screens.js MORE_ITEMS).
 *   bookalia.admin.sidebar   Sections of the left menu with their items (see shell/Sidebar.js MENU).
 *   bookalia.admin.fileFormats  Import and export file types as [ ext, label ] (see
 *                            screens/customers/ui.js).
 *   bookalia.admin.serviceForm  Extra parts of the service form, like Deposit and Other
 *                            lengths (see screens/services/Services.js formParts). Run when
 *                            the drawer opens, with the boot data.
 *   bookalia.admin.chatPanel   The Inbox panel component.
 *   bookalia.admin.areas     Screen key => permission area (see screens/registry.js AREA), so an
 *                            add-on's screens follow its own area in boot.access instead of the
 *                            owner-only settings area.
 *   bookalia.admin.screenIcons  Screen key => icon name (see screens.js SCREEN_ICONS), for lists of
 *                            screens like the More page and search.
 *   bookalia.admin.tabs      The phone bottom tabs as [ screen, label, icon ] (see shell/BottomBar.js
 *                            TABS). More is always added at the end.
 *   bookalia.admin.home      The screen to open when the address names none (default dashboard),
 *                            for people whose access has no dashboard.
 *
 * Each filter gets a copy of this app's list and returns the list to use.
 */
import { applyFilters } from '@wordpress/hooks';
import { SCREENS, SCREEN_KEYS, NAV_GROUPS, MORE_ITEMS, SCREEN_ICONS } from './screens';
import { VIEWS, DRAWERS, AREA } from './screens/registry';

// Replace the contents of a shared object or array in place, so every module that imported it sees the change.
const refill = ( target, next ) => {
	if ( Array.isArray( target ) ) {
		target.splice( 0, target.length, ...( Array.isArray( next ) ? next : target ) );
		return;
	}
	if ( next && typeof next === 'object' ) {
		Object.keys( target ).forEach( ( k ) => delete target[ k ] );
		Object.assign( target, next );
	}
};

let done = false;

export default function applyAdminFilters( boot ) {
	if ( done ) {
		return;
	}
	done = true;

	refill( SCREENS, applyFilters( 'bookalia.admin.screens', { ...SCREENS }, boot ) );
	refill( SCREEN_KEYS, Object.keys( SCREENS ) );
	refill( VIEWS, applyFilters( 'bookalia.admin.views', { ...VIEWS }, boot ) );
	refill( DRAWERS, applyFilters( 'bookalia.admin.drawers', { ...DRAWERS }, boot ) );
	refill( NAV_GROUPS, applyFilters( 'bookalia.admin.menu', JSON.parse( JSON.stringify( NAV_GROUPS ) ), boot ) );
	refill( MORE_ITEMS, applyFilters( 'bookalia.admin.more', MORE_ITEMS.slice(), boot ) );
	refill( AREA, applyFilters( 'bookalia.admin.areas', { ...AREA }, boot ) );
	refill( SCREEN_ICONS, applyFilters( 'bookalia.admin.screenIcons', { ...SCREEN_ICONS }, boot ) );
}
