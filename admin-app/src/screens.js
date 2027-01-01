/**
 * Every admin screen, with the title, help line, buttons and toolbar from the design.
 */
import { __, sprintf } from '@wordpress/i18n';
import { term } from './term';

// Toolbar: search placeholder, what the count counts, and the filter menus (first option only, until data comes).
const tb = ( ph, noun, sels = [] ) => ( { ph, noun, sels } );

export const SCREENS = {
	dashboard: { title: '', help: '', newBooking: true, customizeBtn: true },
	assistant: {
		title: __( 'AI assistant', 'bookalia' ),
		help: __( 'Ask in plain words. It checks your calendar and answers.', 'bookalia' ),
	},
	calendar: {
		title: __( 'Calendar', 'bookalia' ),
		help: __( 'Day, week or month. Tap a free time to book it.', 'bookalia' ),
		newBooking: true,
	},
	appointments: {
		title: term( 'booking', 'plural', true ),
		help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Every %s in one list. Open one to change it.', 'bookalia' ), term( 'booking' ) ),
		newBooking: true,
		exportLabel: __( 'Download', 'bookalia' ),
		tb: tb( sprintf( /* translators: %1$s, %2$s, %3$s: business words, like service or client. */ __( 'Search by %1$s, %2$s ID, phone or %3$s', 'bookalia' ), term( 'customer' ), term( 'booking' ), term( 'service' ) ), term( 'booking', 'plural' ), [
			sprintf( /* translators: %s: business word, like service or client. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) ),
			__( 'Any date', 'bookalia' ),
			__( 'Any payment', 'bookalia' ),
		] ),
	},
	checkin: {
		title: __( 'Check in', 'bookalia' ),
		help: sprintf( /* translators: %s: business word, like booking. */ __( 'Scan the QR code on a %s, or type its code, to mark who has arrived', 'bookalia' ), term( 'booking' ) ),
	},
	customers: {
		title: term( 'customer', 'plural', true ),
		help: __( 'Profiles, visit history and groups', 'bookalia' ),
		addLabel: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'customer' ) ),
		importBtn: true,
		exportLabel: __( 'Download', 'bookalia' ),
		tb: tb( __( 'Search by name, email or phone', 'bookalia' ), term( 'customer', 'plural' ), [
			__( 'All groups', 'bookalia' ),
			__( 'Any tag', 'bookalia' ),
			__( 'Default order', 'bookalia' ),
		] ),
	},
	services: {
		title: term( 'service', 'plural', true ),
		help: sprintf( /* translators: %s: business word, like clients. */ __( 'What %s can book, with prices', 'bookalia' ), term( 'customer', 'plural' ) ),
		addLabel: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'service' ) ),
		exportLabel: __( 'Download', 'bookalia' ),
		tb: tb( sprintf( /* translators: %s: business word, like service or client. */ __( 'Search %s', 'bookalia' ), term( 'service', 'plural' ) ), term( 'service', 'plural' ), [
			__( 'Any length', 'bookalia' ),
			__( 'Any price', 'bookalia' ),
		] ),
	},
	categories: {
		title: sprintf( /* translators: %s: business word, like service or client. */ __( '%s categories', 'bookalia' ), term( 'service', 'singular', true ) ),
		help: sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Group your %1$s. The order here is the order on the %2$s page.', 'bookalia' ), term( 'service', 'plural' ), term( 'booking' ) ),
		addLabel: __( 'Add category', 'bookalia' ),
		tb: tb( __( 'Search categories', 'bookalia' ), __( 'categories', 'bookalia' ) ),
	},
	extras: {
		title: sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras', 'bookalia' ), term( 'service', 'singular', true ) ),
		help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add-ons %s can pick when they book', 'bookalia' ), term( 'customer', 'plural' ) ),
		addLabel: __( 'Add extra', 'bookalia' ),
		tb: tb( __( 'Search extras', 'bookalia' ), __( 'extras', 'bookalia' ), [
			sprintf( /* translators: %s: business word, like service or client. */ __( 'Any %s type', 'bookalia' ), term( 'service' ) ),
			__( 'On and off', 'bookalia' ),
		] ),
	},
	// The owner's own working hours. Add-ons can replace this screen with bookalia.admin.screens.
	staff: {
		title: __( 'My hours', 'bookalia' ),
		help: __( 'Your working days, hours, breaks and days off', 'bookalia' ),
	},
	payments: {
		title: __( 'Payments', 'bookalia' ),
		help: __( 'Money in and out', 'bookalia' ),
		exportLabel: __( 'Download', 'bookalia' ),
		tb: tb( sprintf( /* translators: %s: business word, like service or client. */ __( 'Search by %s or what they paid for', 'bookalia' ), term( 'customer' ) ), __( 'payments', 'bookalia' ), [
			__( 'Any method', 'bookalia' ),
			__( 'Any status', 'bookalia' ),
			__( 'Any amount', 'bookalia' ),
			__( 'Any day', 'bookalia' ),
		] ),
	},
	forms: {
		title: __( 'Form fields', 'bookalia' ),
		help: sprintf( /* translators: %s: business word, like service or client. */ __( 'The questions %s answer when they book', 'bookalia' ), term( 'customer', 'plural' ) ),
		addLabel: __( 'Add field', 'bookalia' ),
		tb: tb( __( 'Search questions', 'bookalia' ), __( 'questions', 'bookalia' ), [
			__( 'Any answer type', 'bookalia' ),
			__( 'Required or not', 'bookalia' ),
		] ),
	},
	bookingform: {
		title: sprintf( /* translators: %s: business word, like service or client. */ __( '%s form and portal', 'bookalia' ), term( 'booking', 'singular', true ) ),
		help: sprintf( /* translators: %s: business word, like service or client. */ __( 'What your %s see. Try it on the phone.', 'bookalia' ), term( 'customer', 'plural' ) ),
	},
	texts: {
		title: __( 'Texts', 'bookalia' ),
		help: __( 'Change any label, button or message on your website', 'bookalia' ),
	},
	pages: {
		title: __( 'Website pages', 'bookalia' ),
		help: __( 'Pages Bookalia made for you on install, with the widgets already on them', 'bookalia' ),
		tb: tb( __( 'Search pages', 'bookalia' ), __( 'pages', 'bookalia' ), [ __( 'Any status', 'bookalia' ) ] ),
	},
	notifications: {
		title: __( 'Notifications', 'bookalia' ),
		help: __( 'Every email Bookalia sends, and when', 'bookalia' ),
	},
	modules: {
		title: __( 'Features', 'bookalia' ),
		help: __( 'Turn on what you need and connect your apps', 'bookalia' ),
		tb: tb( __( 'Search features', 'bookalia' ), __( 'features', 'bookalia' ), [ __( 'On and off', 'bookalia' ) ] ),
	},
	upgrade: {
		title: __( 'Upgrade', 'bookalia' ),
		help: __( 'What Bookalia Pro adds, plan by plan', 'bookalia' ),
	},
	devicealerts: {
		title: __( 'Notifications on your devices', 'bookalia' ),
		help: __( 'Alerts on your phone or computer, also when the app is closed', 'bookalia' ),
	},
	settings: {
		title: __( 'Settings', 'bookalia' ),
		help: __( 'Every feature in Bookalia. Turn it on, then fine tune it.', 'bookalia' ),
	},
	more: {
		title: __( 'More', 'bookalia' ),
		help: __( 'Everything else in Bookalia', 'bookalia' ),
	},
};

export const SCREEN_KEYS = Object.keys( SCREENS );

// Sidebar groups and the screens inside them. Add-ons add groups and screens with bookalia.admin.menu.
export const NAV_GROUPS = {
	bookings: [ 'appointments', 'checkin' ],
	services: [ 'services', 'categories', 'extras' ],
	customize: [ 'bookingform', 'texts', 'pages', 'forms', 'notifications' ],
	apps: [ 'modules', 'upgrade' ],
};

// The More page on phones: screen, label, short line, tile icon, tile colour.
export const MORE_ITEMS = [
	[ 'assistant', __( 'AI assistant', 'bookalia' ), __( 'Ask in plain words', 'bookalia' ), 'spark', '#D97757' ],
	[ 'customers', term( 'customer', 'plural', true ), __( 'Profiles and history', 'bookalia' ), 'users', '#BE185D' ],
	[ 'services', term( 'service', 'plural', true ), __( 'Prices and durations', 'bookalia' ), 'tag', '#2563EB' ],
	[ 'categories', __( 'Categories', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Group your %s', 'bookalia' ), term( 'service', 'plural' ) ), 'folder', '#2563EB' ],
	[ 'checkin', __( 'Check in', 'bookalia' ), __( 'Scan QR codes', 'bookalia' ), 'qr', '#0D9488' ],
	[ 'notifications', __( 'Notifications', 'bookalia' ), __( 'Emails', 'bookalia' ), 'bell', '#E0652A' ],
	[ 'extras', sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras', 'bookalia' ), term( 'service', 'singular', true ) ), __( 'Add-ons', 'bookalia' ), 'zap', '#2563EB' ],
	[ 'staff', __( 'My hours', 'bookalia' ), __( 'Hours and days off', 'bookalia' ), 'idcard', '#8B5CF6' ],
	[ 'payments', __( 'Payments', 'bookalia' ), __( 'Money in and out', 'bookalia' ), 'card', '#16A34A' ],
	[ 'forms', __( 'Form fields', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( '%s questions', 'bookalia' ), term( 'booking', 'singular', true ) ), 'clipboard', '#E0652A' ],
	[ 'bookingform', sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'And %s portal', 'bookalia' ), term( 'customer' ) ), 'phone', '#E0652A' ],
	[ 'texts', __( 'Texts', 'bookalia' ), __( 'Labels and messages', 'bookalia' ), 'type', '#E0652A' ],
	[ 'pages', __( 'Website pages', 'bookalia' ), __( 'Made on install', 'bookalia' ), 'doc', '#E0652A' ],
	[ 'modules', __( 'Features', 'bookalia' ), __( 'Turn on and connect apps', 'bookalia' ), 'grid', '#D97757' ],
	[ 'settings', __( 'Settings', 'bookalia' ), __( 'Every feature', 'bookalia' ), 'gear', '#5F6079' ],
	[ 'upgrade', __( 'Upgrade', 'bookalia' ), __( 'What Pro adds', 'bookalia' ), 'trend', '#5B4BF5' ],
];

export const SEARCH_SCOPES = [
	__( 'All', 'bookalia' ),
	term( 'customer', 'plural', true ),
	term( 'booking', 'plural', true ),
	term( 'service', 'plural', true ),
	__( 'Settings', 'bookalia' ),
	__( 'Pages', 'bookalia' ),
];

// One icon for each screen, for every list that shows screens (More page, search, quick links).
// Add-ons add the icons of their own screens with bookalia.admin.screenIcons.
export const SCREEN_ICONS = {
	dashboard: 'dash',
	calendar: 'cal',
	bookings: 'check',
	appointments: 'list',
	assistant: 'spark',
	customers: 'users',
	services: 'tag',
	categories: 'folder',
	checkin: 'qr',
	notifications: 'bell',
	modules: 'grid',
	extras: 'zap',
	staff: 'idcard',
	payments: 'card',
	forms: 'clipboard',
	bookingform: 'phone',
	texts: 'type',
	pages: 'doc',
	settings: 'gear',
	upgrade: 'trend',
	customize: 'palette',
	apps: 'grid',
	more: 'more',
};

/**
 * The icon for a screen key, or the given icon when it is a real icon name, else ''.
 *
 * @param {string} key   Screen key.
 * @param {string} given Icon name from the item (old items may still hold letters).
 * @return {string} Icon name.
 */
export const screenIcon = ( key, given ) => SCREEN_ICONS[ key ] || ( given && /^[a-z0-9]{2,}$/.test( given ) ? given : '' );

// Brand purples follow the owner's accent colour, so tiles match the theme.
const BRAND = /^#(5B4BF5|8B5CF6|7C3AED|6366F1|A78BFA)$/i;
export const tileFor = ( c ) =>
	BRAND.test( String( c ) )
		? { background: 'linear-gradient(140deg,color-mix(in srgb,var(--ac, #F26B1D) 70%,transparent),var(--ac, #F26B1D))', color: 'var(--ac-on,#fff)' }
		: { background: 'linear-gradient(140deg,' + c + 'B3,' + c + ')' };

export const initials = ( n ) =>
	String( n )
		.split( ' ' )
		.filter( ( w ) => w && /[A-Za-z0-9$%]/.test( w[ 0 ] ) )
		.map( ( w ) => w[ 0 ].toUpperCase() )
		.join( '' )
		.slice( 0, 2 ) || '?';
