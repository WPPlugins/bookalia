/**
 * Real screens, keyed by the screen id used in screens.js and the sidebar.
 * Any screen not listed here shows the empty placeholder.
 *
 * Each step adds ONE import and ONE line below, so parallel work merges cleanly.
 * A screen component gets: { screen, cfg, openDrawer, flash, go, boot, stamp, drawer, closeDrawer }.
 *
 * Two ways to have a drawer:
 * 1. Register it in DRAWERS. openDrawer( id, item ) opens DRAWERS[ id ], which gets
 *    { item, close, done, flash, go, boot }. done( screen ) closes it, changes stamp
 *    so screens load again, and goes to the screen when one is given.
 * 2. Set Screen.ownsDrawer = true to draw it inside the screen: `drawer` is then the
 *    open drawer's key (the screen key for its add button) and closeDrawer() closes it.
 *
 * Set Screen.ownsToolbar = true to draw its own search and filters (with Toolbar from
 * shell/PageHeader).
 */
import Assistant from './Assistant';
import Bookings from './bookings/Bookings';
import Calendar from './bookings/Calendar';
import NewBooking from './bookings/NewBooking';
import Customers from './customers/Customers';
import Dashboard from './Dashboard';
import FormFields from './FormFields';
import Notifications from './Notifications';
import Pages from './Pages';
import Settings from './Settings';
import Services, { ServiceDrawer } from './services/Services';
import Categories, { CategoryDrawer } from './services/Categories';
import Extras, { ExtraDrawer } from './services/Extras';
import MySchedule from './staff/MySchedule';
import Modules from './Modules';
import Upgrade from './Upgrade';
import Payments from './Payments';
import BookingFormScreen from './BookingFormScreen';
import CheckIn from './CheckIn';
import Texts from './Texts';
import PushScreen from './PushScreen';
import { can } from '../access';

export const VIEWS = {
	assistant: Assistant,
	appointments: Bookings,
	calendar: Calendar,
	customers: Customers,
	dashboard: Dashboard,
	forms: FormFields,
	notifications: Notifications,
	pages: Pages,
	settings: Settings,
	services: Services,
	categories: Categories,
	extras: Extras,
	staff: MySchedule,
	modules: Modules,
	upgrade: Upgrade,
	payments: Payments,
	bookingform: BookingFormScreen,
	checkin: CheckIn,
	texts: Texts,
	devicealerts: PushScreen,
};

// Which permission area each screen belongs to. Add-ons add their own screens with
// bookalia.admin.areas; an empty area means the screen is for the site owner only.
const AREA = {
	dashboard: 'dashboard',
	assistant: 'dashboard',
	devicealerts: 'dashboard',
	calendar: 'calendar',
	appointments: 'bookings',
	checkin: 'bookings',
	customers: 'customers',
	services: 'services',
	categories: 'services',
	extras: 'services',
	staff: 'staff',
	payments: 'payments',
	notifications: 'settings',
};

export { can, AREA };

// Whether a screen exists and this person may open it. Screens with no area follow Settings.
export const hasScreen = ( key ) => !! VIEWS[ key ] && can( key in AREA ? AREA[ key ] : 'settings', 'view' );

export const DRAWERS = {
	newBooking: NewBooking,
	services: ServiceDrawer,
	categories: CategoryDrawer,
	extras: ExtraDrawer,
};
