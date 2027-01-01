<?php
/**
 * Where each thing is changed in the admin, for the assistant's "where do I change X"
 * answers. Each place has a name people see, the admin link after admin.php?page=bookalia,
 * and plain words that help find it (English words, the assistant matches meaning).
 *
 * Add-ons can add its own screens with the bookalia_navigation filter.
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

return array(
	'bookings'      => array( bookalia_term( 'booking', 'plural', true ), '#/appointments', 'booking list move cancel status confirm no-show paid' ),
	'calendar'      => array( __( 'Calendar', 'bookalia' ), '#/calendar', 'calendar day week month drag move' ),
	'customers'     => array( bookalia_term( 'customer', 'plural', true ), '#/customers', 'customer client details groups tags import export csv' ),
	'services'      => array( bookalia_term( 'service', 'plural', true ), '#/services', 'service price length duration buffer online picture' ),
	'categories'    => array( __( 'Categories', 'bookalia' ), '#/categories', 'category group of services' ),
	'extras'        => array( __( 'Extras', 'bookalia' ), '#/extras', 'extra add-on' ),
	'hours'         => array( __( 'My hours', 'bookalia' ), '#/staff', 'working hours breaks days off holidays shifts schedule' ),
	'forms'         => array( __( 'Form fields', 'bookalia' ), '#/forms', 'questions form fields custom answers' ),
	'notifications' => array( __( 'Notifications', 'bookalia' ), '#/notifications', 'email messages reminders templates sent log' ),
	'payments'      => array( __( 'Payments', 'bookalia' ), '#/payments', 'payments money paid list export' ),
	'pages'         => array( __( 'Website pages', 'bookalia' ), '#/pages', 'pages shortcode website booking page account page' ),
	'texts'         => array( __( 'Texts', 'bookalia' ), '#/texts', 'texts labels buttons messages wording errors change words' ),
	'sitelook'      => array( __( 'Website look', 'bookalia' ), '#/bookingform', 'website look font colour color button theme' ),
	'modules'       => array( __( 'Modules', 'bookalia' ), '#/modules', 'modules features switch on off' ),
	'business'      => array( __( 'Settings, Business', 'bookalia' ), '#/settings?s=business', 'business name address phone time zone currency logo opening hours' ),
	'type'          => array( __( 'Settings, Business type', 'bookalia' ), '#/settings?s=type', 'industry preset business type' ),
	'words'         => array( __( 'Settings, Words', 'bookalia' ), '#/settings?s=words', 'words vocabulary rename staff service customer booking' ),
	'rules'         => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Settings, %s rules', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), '#/settings?s=rules', 'rules notice cancel reschedule hours before policy max per day' ),
	'form'          => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Settings, %s form', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), '#/settings?s=form', 'booking form steps' ),
	'look'          => array( __( 'Settings, Look', 'bookalia' ), '#/settings?s=look', 'colour color accent dark light logo motion' ),
	'shop'          => array( __( 'Settings, Pay at the shop', 'bookalia' ), '#/settings?s=shop', 'pay at shop cash' ),
	'stripe'        => array( __( 'Settings, Stripe', 'bookalia' ), '#/settings?s=stripe', 'stripe card payment keys' ),
	'paypal'        => array( __( 'Settings, PayPal', 'bookalia' ), '#/settings?s=paypal', 'paypal payment' ),
	'emails'        => array( __( 'Settings, Emails', 'bookalia' ), '#/settings?s=emails', 'email look sender name' ),
	'sending'       => array( __( 'Settings, Sending', 'bookalia' ), '#/settings?s=sending', 'smtp email sending' ),
	'login'         => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Settings, %s login', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ), '#/settings?s=login', 'customer login password email code account' ),
	'calendar_sync' => array( __( 'Settings, Calendar sync', 'bookalia' ), '#/settings?s=calendar', 'google calendar sync' ),
	'statuses'      => array( __( 'Settings, Statuses', 'bookalia' ), '#/settings?s=statuses', 'booking statuses custom status colour' ),
	'assistant'     => array( __( 'AI assistant', 'bookalia' ), '#/assistant', 'ai assistant claude api key model' ),
);
