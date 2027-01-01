/**
 * One drawn icon for each module (24x24, stroke only), so the Features page and its badges never
 * repeat a generic tile. Payment gateways share a few money icons by kind (card, wallet, bank).
 * An add-on can add or change icons with the `bookalia.admin.moduleIcons` filter.
 */
import { applyFilters } from '@wordpress/hooks';

const CARD = 'M2 5h20v14H2zM2 10h20M6 15h4';
const WALLET = 'M3 7a2 2 0 0 1 2-2h13v4M3 7v12h18V9H5a2 2 0 0 1-2-2zM16 14h.01';
const BANK = 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18';
const SPLIT = 'M2 5h20v14H2zM2 10h20M6 15h2M11 15h2M16 15h2';
const CAL = 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18';
const SHIELD = 'M12 3l8 3v6c0 4.6-3.4 7.9-8 9-4.6-1.1-8-4.4-8-9V6z';
const BUBBLE = 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z';

const ICONS = {
	// Booking features.
	staff: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
	service_extras: 'M4 4h16v16H4zM12 8v8M8 12h8',
	coupons: 'M3 7a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-3a2 2 0 0 0 0-4zM9 15l6-6M9.5 9.5h.01M14.5 14.5h.01',
	deposits: 'M12 2v8M8 6l4 4 4-4M4 14h16v7H4zM8 17.5h8',
	group_booking: 'M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3',
	commission: 'M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
	resources: 'M5 21V3h11v18M16 21h3M3 21h2M12.5 12h.01',
	tax: 'M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2zM9 14l6-6M9.5 8.5h.01M14.5 13.5h.01',
	base_fee: 'M2 9l10-5 10 5-10 5zM2 15l10 5 10-5',
	invoices: 'M6 2h9l5 5v15H6zM14 2v6h6M9 13h6M9 17h6',
	cart: 'M3 3h2l2.4 12.2a2 2 0 0 0 2 1.8h8.2a2 2 0 0 0 2-1.6L21 8H6M10 21h.01M18 21h.01',
	custom_length: 'M6 2h12M6 22h12M7 2v3a5 5 0 0 0 10 0V2M7 22v-3a5 5 0 0 1 10 0v3',
	smart_pricing: 'M3 17l6-6 4 4 8-8M15 7h6v6',
	locations: 'M12 21s-7-6.3-7-12a7 7 0 0 1 14 0c0 5.7-7 12-7 12zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
	languages: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18',
	advanced_discounts: 'M19 5L5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
	gift_cards: 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8c-2-4-6-4-6-1.5S10 8 12 8zM12 8c2-4 6-4 6-1.5S14 8 12 8z',
	multi_staff: 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM16 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20a6 6 0 0 1 12 0M10 20a6 6 0 0 1 12 0',
	packages: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
	recurring: 'M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3',
	daily_limit: 'M12 14l4-4M3.5 18a10 10 0 1 1 17 0zM12 14h.01',
	slot_capacity: 'M3 4h18v16H3zM3 10h18M9 4v16M15 4v16',
	change_reasons: BUBBLE + 'M9.5 8a2.5 2.5 0 0 1 4.8 1c0 1.6-2.3 1.8-2.3 3.2M12 14.5h.01',
	url_prefill: 'M4 4h16v6H4zM4 14h9M4 18h6M16 15l3 3-3 3',
	link_shortener: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
	waitlist: 'M3 6h11M3 12h7M3 18h7M17 21a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM17 15.5V17l1 1',
	tips: 'M12 21s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.5-8 11-8 11zM12 9v5M10 11.5h4',
	reviews: 'M12 2l3 6.5 7 1-5 5 1.2 7L12 18l-6.2 3.5L7 14.5l-5-5 7-1z',
	import: 'M12 3v12M7 10l5 5 5-5M4 17v4h16v-4',
	roles: 'M7.5 20a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM10.3 13.2L20 3.5M16 7.5l3 3M13.5 10l2 2',
	two_factor: 'M7 2h10v20H7zM11 18.5h2M12 6l3 1.2V10c0 1.8-1.3 3-3 3.5-1.7-.5-3-1.7-3-3.5V7.2z',
	rest_api: 'M8 6l-6 6 6 6M16 6l6 6-6 6M14 4l-4 16',
	webhooks: 'M18 16.5a3.5 3.5 0 1 1-3.3 4.6M9 8.4a3.5 3.5 0 1 1 5.2 3L18 17M6.5 13.4A3.5 3.5 0 1 0 11 18h7',
	address_autocomplete: 'M12 21s-7-6.3-7-12a7 7 0 0 1 13.6-2.3M12 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 21a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM21.5 22.5l-2.3-2.3',
	loyalty: 'M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM8.5 14l-1.5 8 5-3 5 3-1.5-8',
	memberships: 'M3 7l4.5 4L12 4l4.5 7L21 7l-2 12H5z',
	events: 'M3 7a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-3a2 2 0 0 0 0-4zM14 5v14',
	halls: 'M4 18v-6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v6M4 14h16M6 18v3M18 18v3M7 10V5h10v5',
	social_login: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M19 8v6M16 11h6',
	passkeys: 'M12 3a5 5 0 0 0-5 5v1M17 9V8a5 5 0 0 0-3-4.6M5 13a7 7 0 0 0 14 0M9 13a3 3 0 0 0 6 0M12 13v8',
	birthday_discount: 'M4 21h16v-8H4zM4 16c2 1.5 4 1.5 6 0s4-1.5 6 0 3 1.5 4 0M12 13V8M12 5.5c.8 0 1.2-.7 1.2-1.4S12 2 12 2s-1.2 1.4-1.2 2.1.4 1.4 1.2 1.4z',
	travel_time: 'M5 17h14v-5l-2-5H7l-2 5zM5 12h14M7.5 17v2.5M16.5 17v2.5M8 14.5h.01M16 14.5h.01',
	rentals: 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 7.5h.01',
	quotes: 'M6 2h9l5 5v15H6zM14 2v6h6M8.5 15h2l1.5-3 2 5 1.5-2h1',
	location_categories: 'M3 6h6l2 2h10v12H3zM14 14.5a2 2 0 1 0-4 0c0 1.5 2 3 2 3s2-1.5 2-3z',
	reports: 'M3 3v18h18M7 15l4-4 3 3 5-6',
	ai_actions: 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z',
	custom_fields: 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h4',
	sensitive_data: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4M12 15v2',
	wallet_passes: 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M12 12a2 2 0 1 0 0 .01',
	card_on_file: 'M2 5h20v14H2zM2 10h20M13 15l2 2 4-4',
	booking_recovery: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 8v4l3 2',
	smart_upsell: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16V8M8 12l4-4 4 4',
	patch_tests: 'M9 2h6M10 2v6L4 19a2 2 0 0 0 1.8 3h12.4a2 2 0 0 0 1.8-3L14 8V2M7 15h10',
	customer_alerts: 'M12 3l10 18H2zM12 10v5M12 18h.01',
	customer_sources: 'M12 3v18M5 5h11l3 3-3 3H5zM19 13H8l-3 3 3 3h11',
	smart_groups: 'M3 4h18l-7 8v6l-4 2v-8z',
	front_desk: 'M4 18h16M6 18a6 6 0 0 1 12 0M12 12V9M10 9h4M2 21h20',
	consent_forms: 'M3 21c3-3 4-6 6-6s1 4 3 4 3-3 5-3 2 2 4 2M14 3l4 4-8 8H6v-4z',
	visit_notes: 'M5 3h14v18H5zM9 3v2M15 3v2M8 10h8M8 14h8M8 18h5',
	family: 'M8 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 21v-4a5 5 0 0 1 10 0v4M17 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM14 21v-2.5a3 3 0 0 1 6 0V21',
	open_shifts: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M12 13v4M10 15h4',
	body_chart: 'M12 7a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM5 10h14M12 10v5M9 22l3-7 3 7',
	products: 'M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2',
	stock: 'M9 3h6v4l3 3v11H6V10l3-3zM6 14h12',
	noshow_risk: 'M12 3l9 16H3zM12 10v4M12 17h.01',
	job_tracking: 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
	visit_tracking: 'M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21zM9 9.5l2 2 4-4',
	activity_log: 'M12 8v4l3 2M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5',
	day_windows: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M8 15a4 4 0 0 1 8 0',
	extra_tiers: 'M4 20h4v-5H4zM10 20h4v-9h-4zM16 20h4V6h-4z',
	google_reviews: BUBBLE + 'M12 6.5l1.2 2.5 2.8.4-2 2 .5 2.8-2.5-1.3-2.5 1.3.5-2.8-2-2 2.8-.4z',
	campaigns: 'M3 11v2l13 5V6zM16 8a4 4 0 0 1 0 8M6 13.6V19h3v-4.3',
	automations: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1A1.7 1.7 0 0 0 9 19.4a1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
	workflows: 'M13 2L3 14h9l-1 8 10-12h-9z',
	flash_sales: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM13 6l-4 7h4l-1 5 4-7h-4z',
	early_bird: 'M12 3v4M4.2 10.2L7 13M19.8 10.2L17 13M2 18h20M7 18a5 5 0 0 1 10 0',
	support_access: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM5.6 5.6l3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6',
	push_notifications: 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
	// Settings sections without a module of their own.
	shop: 'M3 9l1.5-5h15L21 9M3 9h18M3 9v11h18V9M9 20v-6h6v6M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0',
	pay_order: 'M8 6h13M8 12h13M8 18h13M3 4v4M1.5 6.5L3 8l1.5-1.5M3 20v-4M1.5 17.5L3 16l1.5 1.5',
	pay_options: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M7 16h4',
	owed: 'M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6M20 3l2 2-2 2',
	apikeys: 'M15 7a4 4 0 1 1-3.9 5H3v3h3v3h3v-3h2.1A4 4 0 0 1 15 7zM16 11h.01',
	outlook: 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18M7 14l5 3 5-3',
	video: 'M2 6h13v12H2zM15 10l7-4v12l-7-4',
	// Payments.
	stripe: CARD,
	paypal: WALLET,
	square: 'M4 4h16v16H4zM9 9h6v6H9z',
	woocommerce: 'M3 3h2l2.4 12.2a2 2 0 0 0 2 1.8h8.2a2 2 0 0 0 2-1.6L21 8H6M13 10.5l1.5 1.5 3-3',
	wechat_pay: WALLET,
	alipay: WALLET,
	authorize_net: CARD,
	mollie: BANK,
	razorpay: BANK,
	paystack: BANK,
	klarna: SPLIT,
	afterpay: SPLIT,
	braintree: CARD,
	mercado_pago: BANK,
	airwallex: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M8 8l-3 4 3 4M16 8l3 4-3 4',
	barion: WALLET,
	twocheckout: CARD,
	pagseguro: BANK,
	payu: BANK,
	payfast: BANK,
	paddle: WALLET,
	worldpay: CARD,
	skrill: WALLET,
	ecpay: BANK,
	paymongo: BANK,
	flutterwave: BANK,
	surecart: 'M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2M10 14l2 2 3-3',
	paypal_card: CARD,
	online_discount: 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM9 13l4-4M9.5 9.5h.01M12.5 12.5h.01',
	tap_to_pay: 'M8 2h8v20H8zM11 18.5h2M3.5 9a5 5 0 0 1 0 6M1 7a8 8 0 0 1 0 10',
	payment_tools: 'M2 6h20v12H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 12h.01M18 12h.01',
	// Calendars and meetings.
	google_calendar: CAL + 'M9 15l2 2 4-4',
	apple_calendar: CAL + 'M12 13v3l2 1.5',
	outlook_calendar: CAL + 'M7 14l5 3 5-3',
	zoom: 'M2 6h13v12H2zM15 10l7-4v12l-7-4',
	google_meet: 'M2 6h13v12H2zM15 10l7-4v12l-7-4M8.5 9v6M5.5 12h6',
	teams: 'M3 4h18v12H3zM8 20h8M12 16v4M12 10a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM8.5 14a3.5 3.5 0 0 1 7 0',
	// Apps.
	zapier: 'M13 2L3 14h9l-1 8 10-12h-9z',
	make: 'M5 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM19 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM5 8v2a4 4 0 0 0 4 4h6a4 4 0 0 1 4 4',
	n8n: 'M5 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM19 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM19 21a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM7 12h4l6-7M11 12l6 7',
	mailchimp: 'M3 5h18v14H3zM3 5l9 7 9-7',
	omnisend: 'M22 2L11 13M22 2l-7 20-4-9-9-4z',
	fluentcrm: 'M5 3h14v18H5zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM8.5 17a3.5 3.5 0 0 1 7 0M3 7h2M3 12h2M3 17h2',
	aweber: 'M3 5h18v14H3zM3 5l9 7 9-7M7 15h4',
	sms: BUBBLE + 'M7 8h10M7 12h6',
	whatsapp: 'M3 21l1.6-4.8A9 9 0 1 1 7.8 19.4zM9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 1a3 3 0 0 1-2-2l1-1-1-2z',
	telegram: 'M22 3L2 11l7 2 2 7 4-5 5 4z',
	reply_confirm: BUBBLE + 'M8 10l3 3 5-5',
	turnstile: SHIELD + 'M9 11h6v4H9zM12 9v2',
	conversion_tracking: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
	google_sheets: 'M4 3h16v18H4zM4 9h16M4 15h16M10 3v18',
	accounting: 'M4 3h16v18H4zM8 8h8M8 12h8M8 16h3M15 15l2 2 3-3',
	geonames: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18',
	claude_connector: 'M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8',
	ai_chat: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h8M18 2l1 2.5L21.5 5 19 6l-1 2.5L17 6l-2.5-1L17 4z',
	// Classes and courses.
	classes: 'M3 4h18v12H3zM7 20l3-4M17 20l-3-4M7 8h6M7 12h4',
	courses: 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5',
};

let merged = null;

/**
 * The drawn path for a module, or '' when it has none.
 *
 * @param {string} id Module id.
 * @return {string} SVG path data.
 */
export function moduleIcon( id ) {
	if ( ! merged ) {
		merged = applyFilters( 'bookalia.admin.moduleIcons', Object.assign( {}, ICONS ) );
	}
	return merged[ id ] || '';
}
