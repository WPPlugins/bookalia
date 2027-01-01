/**
 * The plans and the compare table for the Upgrade page, with no imports so node can test them.
 *
 * This is the free plugin's page, so Free is always the current plan and every paid plan shows.
 * The page passes in the translate helpers and term(), so every string stays translatable and
 * business words follow the chosen industry. Each row names the lowest plan that has it.
 */

/**
 * Which plans have a feature, by the lowest plan that has it. A fixed list for the compare table.
 */
export const INCLUDED = {
	free: [ 'free', 'pro', 'business', 'academy' ],
	pro: [ 'pro', 'business', 'academy' ],
	business: [ 'business', 'academy' ],
	academy: [ 'academy' ],
};

// The plan whose reasons show under the plan cards.
export const FEATURED = 'pro';

/**
 * Every plan with its card points and reasons.
 *
 * @param {Object} t Helpers: __, sprintf and term.
 * @return {Array} Plans, smallest first.
 */
export const PLANS = ( t ) => {
	const { __, sprintf, term } = t;
	const S = ( w ) => term( w, 'plural' );
	return [
		{
			id: 'free',
			name: __( 'Free', 'bookalia' ),
			color: '#5F6079',
			icon: 'home',
			line: sprintf( /* translators: %s: business word, like bookings. */ __( 'Everything one person needs to take %s.', 'bookalia' ), S( 'booking' ) ),
			items: [
				__( 'Your own calendar, hours, breaks and days off', 'bookalia' ),
				sprintf( /* translators: %1$s, %2$s: business words, like services or booking. */ __( '%1$s, categories, extras and %2$s rules', 'bookalia' ), term( 'service', 'plural', true ), term( 'booking' ) ),
				sprintf( /* translators: %1$s, %2$s: business words, like booking or customer. */ __( 'Website %1$s form, link-in-bio page and %2$s portal', 'bookalia' ), term( 'booking' ), term( 'customer' ) ),
				__( 'Emails, reminders, invoices and QR codes', 'bookalia' ),
				__( 'Stripe, PayPal and pay at the shop', 'bookalia' ),
				__( 'Google Calendar two-way sync', 'bookalia' ),
				__( 'An assistant that reads your data, with your own AI key', 'bookalia' ),
			],
		},
		{
			id: 'pro',
			name: __( 'Pro', 'bookalia' ),
			color: '#5B4BF5',
			icon: 'users',
			line: __( 'Everything in Free, for a team.', 'bookalia' ),
			items: [
				sprintf( /* translators: %s: business word, like staff. */ __( 'A team of %s with their own logins and shifts', 'bookalia' ), S( 'staff' ) ),
				__( 'Deposits, coupons, gift cards, packages and tips', 'bookalia' ),
				__( 'Tax, commission, refunds and payment links', 'bookalia' ),
				__( 'Square, WooCommerce and many more ways to pay', 'bookalia' ),
				__( 'SMS, WhatsApp and Telegram messages', 'bookalia' ),
				sprintf( /* translators: %s: business word, like bookings. */ __( 'Recurring and multi-day %s, rentals and quotes', 'bookalia' ), S( 'booking' ) ),
				__( 'Rooms and equipment, cart and waiting list', 'bookalia' ),
				__( 'Reports, Xero and QuickBooks export, and an assistant that makes changes', 'bookalia' ),
			],
			why: [
				[ 'users', sprintf( /* translators: %s: business word, like staff. */ __( 'Add your %s', 'bookalia' ), S( 'staff' ) ), __( 'Each person gets a calendar, hours, shifts and their own login.', 'bookalia' ) ],
				[ 'card', __( 'Get paid your way', 'bookalia' ), __( 'Deposits, tips, refunds, payment links and many more ways to pay.', 'bookalia' ) ],
				[ 'gift', __( 'Sell more', 'bookalia' ), __( 'Gift cards, packages, coupons, a cart and product stock.', 'bookalia' ) ],
				[ 'chat', __( 'Text reminders', 'bookalia' ), __( 'SMS, WhatsApp and Telegram messages that people actually read.', 'bookalia' ) ],
				[ 'cal', __( 'Every way to book', 'bookalia' ), sprintf( /* translators: %s: business word, like bookings. */ __( 'Recurring and multi-day %s, rentals, quotes and a waiting list.', 'bookalia' ), S( 'booking' ) ) ],
				[ 'chart', __( 'Know your numbers', 'bookalia' ), __( 'Reports to download, a no-show score with reasons, and Xero and QuickBooks export.', 'bookalia' ) ],
			],
		},
		{
			id: 'business',
			name: __( 'Business', 'bookalia' ),
			color: '#0E7C86',
			icon: 'brief',
			line: __( 'Everything in Pro, for growing businesses.', 'bookalia' ),
			items: [
				sprintf( /* translators: %s: business word, like location. */ __( 'More than one %s', 'bookalia' ), term( 'location' ) ),
				__( 'Events and tickets, halls and seats', 'bookalia' ),
				__( 'Memberships, loyalty and refer a friend', 'bookalia' ),
				__( 'Workflows, chat inbox and activity log', 'bookalia' ),
				sprintf( /* translators: %s: business word, like staff. */ __( 'Roles, %s panel and two step login', 'bookalia' ), term( 'staff' ) ),
				__( 'Company accounts and family members', 'bookalia' ),
				__( 'API keys, webhooks, Zapier and marketing apps', 'bookalia' ),
				__( 'The Claude connector (MCP)', 'bookalia' ),
			],
			why: [
				[ 'pin', sprintf( /* translators: %s: business word, like locations. */ __( 'More %s', 'bookalia' ), term( 'location', 'plural' ) ), __( 'Run every branch from one place, each with its own hours.', 'bookalia' ) ],
				[ 'ticket', __( 'Events and tickets', 'bookalia' ), __( 'Sell seats, send e-tickets with QR codes and check people in.', 'bookalia' ) ],
				[ 'crown', __( 'Steady money', 'bookalia' ), __( 'Memberships, loyalty points and refer a friend.', 'bookalia' ) ],
				[ 'zap', __( 'Work on autopilot', 'bookalia' ), __( 'Workflows with a run log and one inbox for every chat.', 'bookalia' ) ],
				[ 'shield', __( 'Roles and safety', 'bookalia' ), __( 'Decide who sees what. Two step login and an activity log.', 'bookalia' ) ],
				[ 'link', __( 'Connect everything', 'bookalia' ), __( 'Zapier, Make, n8n, webhooks, API keys and the Claude connector.', 'bookalia' ) ],
			],
		},
		{
			id: 'academy',
			name: __( 'Elite', 'bookalia' ),
			color: '#BE185D',
			icon: 'book',
			line: __( 'Everything in Business, for teaching.', 'bookalia' ),
			items: [
				__( 'Everything in Business', 'bookalia' ),
				__( 'Class timetable, whole courses and class passes', 'bookalia' ),
				__( 'Courses and lessons', 'bookalia' ),
				__( 'Student and instructor portals', 'bookalia' ),
				__( 'Certificates and progress', 'bookalia' ),
			],
			why: [
				[ 'cal', __( 'Classes', 'bookalia' ), __( 'A timetable of sessions, whole courses and class passes.', 'bookalia' ) ],
				[ 'book', __( 'Courses', 'bookalia' ), __( 'Lessons people work through at their own pace.', 'bookalia' ) ],
				[ 'idcard', __( 'Portals', 'bookalia' ), __( 'Students see their courses. Instructors see their classes.', 'bookalia' ) ],
				[ 'star', __( 'Certificates', 'bookalia' ), __( 'Reward people when they finish a course.', 'bookalia' ) ],
			],
		},
	];
};

/**
 * The compare table in groups. Each row is [ label, lowest plan that has it ].
 *
 * @param {Object} t Helpers: __, sprintf and term.
 * @return {Array} Groups: { id, name, rows }.
 */
export const ROWS = ( t ) => {
	const { __, sprintf, term } = t;
	const P = ( w ) => term( w, 'plural' );
	const C = ( w ) => term( w, 'singular', true );
	return [
		{
			id: 'bookings',
			name: term( 'booking', 'plural', true ),
			rows: [
				[ sprintf( /* translators: %1$s, %2$s: business words, like bookings or booking. */ __( 'Calendar, %1$s list and New %2$s drawer', 'bookalia' ), P( 'booking' ), term( 'booking' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like Services. */ __( '%s, categories and simple extras', 'bookalia' ), term( 'service', 'plural', true ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like Booking. */ __( '%s rules and custom statuses', 'bookalia' ), C( 'booking' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like customer. */ __( 'Appointments at your place, online or at the %s\'s address', 'bookalia' ), term( 'customer' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like bookings. */ __( 'Recurring and multi-day %s', 'bookalia' ), P( 'booking' ) ), 'pro' ],
				[ sprintf( /* translators: %s: business word, like bookings. */ __( 'One %s for several people, group prices and discounts', 'bookalia' ), term( 'booking' ) ), 'pro' ],
				[ __( 'Custom lengths and special pricing', 'bookalia' ), 'pro' ],
				[ sprintf( /* translators: %s: business word, like services. */ __( 'Cart to book more than one %s at once', 'bookalia' ), term( 'service' ) ), 'pro' ],
				[ __( 'Waiting list', 'bookalia' ), 'pro' ],
				[ __( 'Rentals by the hour, day, night or week', 'bookalia' ), 'pro' ],
				[ __( 'Quote requests', 'bookalia' ), 'pro' ],
				[ sprintf( /* translators: %s: business word, like booking. */ __( 'A no-show score with reasons for every %s', 'bookalia' ), term( 'booking' ) ), 'pro' ],
				[ __( 'Family members: book for children, partners or pets', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'money',
			name: __( 'Payments and money', 'bookalia' ),
			rows: [
				[ __( 'Stripe, PayPal and pay at the shop', 'bookalia' ), 'free' ],
				[ sprintf( /* translators: %s: business word, like booking. */ __( 'Mark a %s as paid by cash or card', 'bookalia' ), term( 'booking' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like booking. */ __( 'An invoice with PDF for every %s', 'bookalia' ), term( 'booking' ) ), 'free' ],
				[ __( 'Deposits and tips', 'bookalia' ), 'pro' ],
				[ __( 'Coupons, gift cards and packages', 'bookalia' ), 'pro' ],
				[ __( 'Tax, commission and refunds', 'bookalia' ), 'pro' ],
				[ __( 'Part payments, payment requests and payment links', 'bookalia' ), 'pro' ],
				[ __( 'Square, WooCommerce and many more ways to pay', 'bookalia' ), 'pro' ],
				[ __( 'Product stock', 'bookalia' ), 'pro' ],
				[ __( 'Memberships', 'bookalia' ), 'business' ],
				[ __( 'Company accounts', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'messages',
			name: __( 'Messages', 'bookalia' ),
			rows: [
				[ __( 'Email notifications and reminders', 'bookalia' ), 'free' ],
				[ __( 'SMS, WhatsApp and Telegram', 'bookalia' ), 'pro' ],
				[ __( 'Chat inbox', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'calendars',
			name: __( 'Calendars and meetings', 'bookalia' ),
			rows: [
				[ __( 'Google Calendar two-way sync', 'bookalia' ), 'free' ],
				[ sprintf( /* translators: %s: business word for bookings. */ __( 'New %s shown in Outlook and Apple Calendar', 'bookalia' ), P( 'booking' ) ), 'pro' ],
				[ __( 'Zoom, Meet and Teams links', 'bookalia' ), 'pro' ],
			],
		},
		{
			id: 'team',
			name: __( 'Team and locations', 'bookalia' ),
			rows: [
				[ __( 'Your own calendar, hours, breaks and days off', 'bookalia' ), 'free' ],
				[ __( 'Your business address and opening hours', 'bookalia' ), 'free' ],
				[ sprintf( /* translators: %s: business word, like staff. */ __( 'A team of %s with logins and shifts', 'bookalia' ), P( 'staff' ) ), 'pro' ],
				[ __( 'Rooms and equipment', 'bookalia' ), 'pro' ],
				[ sprintf( /* translators: %s: business word, like location. */ __( 'More than one %s', 'bookalia' ), term( 'location' ) ), 'business' ],
				[ __( 'Roles and permissions', 'bookalia' ), 'business' ],
				[ sprintf( /* translators: %s: business word, like Staff. */ __( '%s panel', 'bookalia' ), C( 'staff' ) ), 'business' ],
			],
		},
		{
			id: 'website',
			name: __( 'Website', 'bookalia' ),
			rows: [
				[ sprintf( /* translators: %s: business word, like booking. */ __( 'Website %s form and shortcode', 'bookalia' ), term( 'booking' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like Customer. */ __( '%s portal with password or email code', 'bookalia' ), C( 'customer' ) ), 'free' ],
				[ sprintf( /* translators: %s: business word, like booking. */ __( 'A slip and QR code for every %s', 'bookalia' ), term( 'booking' ) ), 'free' ],
				[ __( 'Link-in-bio page', 'bookalia' ), 'free' ],
				[ __( 'Website pages, blocks and Elementor widgets', 'bookalia' ), 'free' ],
				[ __( 'Custom form fields, light and dark mode', 'bookalia' ), 'free' ],
				[ __( 'Many languages with your translation plugin', 'bookalia' ), 'free' ],
				[ __( 'Elementor widgets for paid features and the shortcode builder', 'bookalia' ), 'pro' ],
				[ __( 'Google and Facebook login', 'bookalia' ), 'pro' ],
			],
		},
		{
			id: 'growth',
			name: __( 'Marketing and growth', 'bookalia' ),
			rows: [
				[ __( 'Dashboard with today, this week and money', 'bookalia' ), 'free' ],
				[ __( 'Reports for any dates, to download', 'bookalia' ), 'pro' ],
				[ __( 'Loyalty program and birthday discount', 'bookalia' ), 'business' ],
				[ __( 'Refer a friend', 'bookalia' ), 'business' ],
				[ __( 'Ratings and reviews', 'bookalia' ), 'business' ],
				[ __( 'Mailchimp and other marketing apps', 'bookalia' ), 'business' ],
				[ __( 'Conversion tracking', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'apps',
			name: __( 'Apps and data', 'bookalia' ),
			rows: [
				[ sprintf( /* translators: %s: business word, like Customer. */ __( '%s groups, CSV import and export', 'bookalia' ), C( 'customer' ) ), 'free' ],
				[ __( 'Assistant that reads your data, with your own AI key', 'bookalia' ), 'free' ],
				[ __( 'Assistant that can make changes, always asks first', 'bookalia' ), 'pro' ],
				[ __( 'Excel import and export', 'bookalia' ), 'pro' ],
				[ __( 'Xero and QuickBooks export', 'bookalia' ), 'pro' ],
				[ __( 'Workflows with a run log', 'bookalia' ), 'business' ],
				[ __( 'API keys, webhooks, Zapier, Make and n8n', 'bookalia' ), 'business' ],
				[ __( 'Claude connector (MCP) and assistant in the portal', 'bookalia' ), 'business' ],
				[ __( 'Import from other plugins', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'safety',
			name: __( 'Safety', 'bookalia' ),
			rows: [
				[ __( 'Spam check on forms', 'bookalia' ), 'free' ],
				[ __( 'Download and delete my data in the portal', 'bookalia' ), 'free' ],
				[ __( 'Activity log for all of Bookalia', 'bookalia' ), 'business' ],
				[ __( 'Two step login', 'bookalia' ), 'business' ],
			],
		},
		{
			id: 'teaching',
			name: __( 'Teaching', 'bookalia' ),
			rows: [
				[ __( 'Class timetable, whole courses and class passes', 'bookalia' ), 'academy' ],
				[ __( 'Courses and lessons', 'bookalia' ), 'academy' ],
				[ __( 'Student and instructor portals', 'bookalia' ), 'academy' ],
				[ __( 'Certificates and progress', 'bookalia' ), 'academy' ],
			],
		},
	];
};
