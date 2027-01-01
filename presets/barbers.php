<?php
/**
 * Industry preset: Barbers.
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
	'name'     => __( 'Barbers', 'bookalia' ),
	'group'    => 'beauty',
	'icon'     => 'scissors',
	'color'    => '#1F2937',
	'sort'     => 2,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'barber', 'bookalia' ), __( 'barbers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 30,
			'before' => 0,
			'after'  => 5,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 30,
			'ahead'      => 60,
			'step'       => 15,
			'cancel'     => 4,
			'reschedule' => 4,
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
				'label' => __( 'Usual style or clipper number', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'You are booked in: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'We look forward to seeing you at {business_name}.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'See you tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} tomorrow. Please come a few minutes early.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'See you soon: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'How was your {service_name}?', 'bookalia' ),
				'title'   => __( 'Thank you for your visit', 'bookalia' ),
				'text'    => __( 'We hope you love the result. We would be glad to hear how it went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 120 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '0111111',
			'open'  => '09:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'tips', 'loyalty', 'waitlist', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#1F2937',
		),
	),
	'demo'     => array(
		'category' => __( 'Barber services', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Haircut', 'bookalia' ),
				'minutes' => 30,
				'price'   => 3500,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Beard trim', 'bookalia' ),
				'minutes' => 20,
				'price'   => 2000,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Haircut and beard', 'bookalia' ),
				'minutes' => 45,
				'price'   => 5000,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Hot towel finish', 'bookalia' ),
				'minutes' => 10,
				'price'   => 1000,
			),
			array(
				'name'    => __( 'Hair wash', 'bookalia' ),
				'minutes' => 10,
				'price'   => 800,
			),
		),
	),
);
