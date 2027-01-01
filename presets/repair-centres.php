<?php
/**
 * Industry preset: Repair centres.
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
	'name'     => __( 'Repair centres', 'bookalia' ),
	'group'    => 'home',
	'icon'     => 'tool',
	'color'    => '#0F766E',
	'sort'     => 1,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'   => array( __( 'technician', 'bookalia' ), __( 'technicians', 'bookalia' ) ),
			'service' => array( __( 'repair', 'bookalia' ), __( 'repairs', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 10,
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
				'label'    => __( 'Device make and model', 'bookalia' ),
				'type'     => 'text',
				'required' => true,
			),
			array(
				'label' => __( 'What is wrong with it?', 'bookalia' ),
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
			'days'  => '1111110',
			'open'  => '09:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'quotes', 'job_tracking', 'deposits', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#0F766E',
		),
	),
	'demo'     => array(
		'category' => __( 'Repairs', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Free check', 'bookalia' ),
				'minutes' => 15,
				'price'   => 0,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Phone screen repair', 'bookalia' ),
				'minutes' => 60,
				'price'   => 12000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Laptop check and clean', 'bookalia' ),
				'minutes' => 60,
				'price'   => 8000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Screen protector', 'bookalia' ),
				'minutes' => 0,
				'price'   => 1500,
			),
			array(
				'name'    => __( 'Express repair', 'bookalia' ),
				'minutes' => 0,
				'price'   => 2500,
			),
		),
	),
);
