<?php
/**
 * Industry preset: Car service and detailing.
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
	'name'     => __( 'Car service and detailing', 'bookalia' ),
	'group'    => 'home',
	'icon'     => 'tool',
	'color'    => '#B91C1C',
	'sort'     => 4,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'mechanic', 'bookalia' ), __( 'mechanics', 'bookalia' ) ),
			'customer' => array( __( 'driver', 'bookalia' ), __( 'drivers', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 90,
			'before' => 0,
			'after'  => 15,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 60,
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
				'label' => __( 'Car make, model and year', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Number plate', 'bookalia' ),
				'type'  => 'text',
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
			'days'  => '1111110',
			'open'  => '08:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'quotes', 'job_tracking', 'deposits', 'resources', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#B91C1C',
		),
	),
	'demo'     => array(
		'category' => __( 'Car services', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Basic service', 'bookalia' ),
				'minutes' => 90,
				'price'   => 15000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Full car detail', 'bookalia' ),
				'minutes' => 180,
				'price'   => 22000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Mobile wash at your place', 'bookalia' ),
				'minutes' => 60,
				'price'   => 7000,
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
				'name'    => __( 'Tyre check', 'bookalia' ),
				'minutes' => 10,
				'price'   => 1000,
			),
		),
	),
);
