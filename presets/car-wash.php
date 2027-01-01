<?php
/**
 * Industry preset: Car wash and detailing.
 *
 * `settings` is what choosing this industry sets up: words, booking rules, form, messages,
 * hours and features. It adds no services or other rows except the suggested form fields.
 * `demo` is only added with the separate "Add demo data" button. See Bookalia\Setup\Presets
 * and Bookalia\Setup\DemoData.
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

return array(
	'name'     => __( 'Car wash and detailing', 'bookalia' ),
	'group'    => 'home',
	'icon'     => 'car',
	'color'    => '#0369A1',
	'sort'     => 4,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'detailer', 'bookalia' ), __( 'detailers', 'bookalia' ) ),
			'customer' => array( __( 'driver', 'bookalia' ), __( 'drivers', 'bookalia' ) ),
			'service'  => array( __( 'wash', 'bookalia' ), __( 'washes', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 10,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 30,
			'ahead'      => 30,
			'step'       => 15,
			'cancel'     => 12,
			'reschedule' => 12,
			'approve'    => false,
		),
		// Booking form steps in order. Steps a site does not have are left out.
		'form'            => array(
			'steps'  => array( 'service', 'time', 'details' ),
			'prices' => true,
			'extras' => true,
		),
		// Suggested questions. The owner can change or delete them in Form fields.
		'fields'          => array(
			array(
				'label' => __( 'Car make and size', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Anything to watch out for?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Booked: {service_name}, {booking_date} at {booking_time}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'Bring the item and anything it needs, like keys or a charger.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} tomorrow.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'See you soon: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'How did we do?', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'Thank you for coming in. Tell us how it went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 120 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111111',
			'open'  => '08:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'packages', 'recurring', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#0369A1',
		),
	),
	'demo'     => array(
		'category' => __( 'Washes and detailing', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Express wash', 'bookalia' ),
				'minutes' => 20,
				'price'   => 1500,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Full valet', 'bookalia' ),
				'minutes' => 120,
				'price'   => 9000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Mobile detail', 'bookalia' ),
				'minutes' => 180,
				'price'   => 15000,
				'before'  => 0,
				'after'   => 30,
				'place'   => 'customer',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Interior vacuum', 'bookalia' ),
				'minutes' => 20,
				'price'   => 2500,
			),
			array(
				'name'    => __( 'Wax polish', 'bookalia' ),
				'minutes' => 30,
				'price'   => 4000,
			),
		),
	),
);
