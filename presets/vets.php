<?php
/**
 * Industry preset: Vet clinics.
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
	'name'     => __( 'Vet clinics', 'bookalia' ),
	'group'    => 'health',
	'icon'     => 'paw',
	'color'    => '#0E7490',
	'sort'     => 7,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'vet', 'bookalia' ), __( 'vets', 'bookalia' ) ),
			'customer' => array( __( 'owner', 'bookalia' ), __( 'owners', 'bookalia' ) ),
			'booking'  => array( __( 'appointment', 'bookalia' ), __( 'appointments', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 20,
			'before' => 0,
			'after'  => 10,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 240,
			'ahead'      => 90,
			'step'       => 15,
			'cancel'     => 24,
			'reschedule' => 24,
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
				'label' => __( 'Pet\'s name, species and age', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'What is the visit for?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Confirmed: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are confirmed', 'bookalia' ),
				'text'    => __( 'Please bring any notes or letters that may help.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'In 2 days: {service_name} on {booking_date}', 'bookalia' ),
				'title'   => __( 'See you in 2 days', 'bookalia' ),
				'text'    => __( 'Need to change the time? Please tell us as soon as you can.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'Today: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Thank you for visiting {business_name}', 'bookalia' ),
				'title'   => __( 'Thank you for your visit', 'bookalia' ),
				'text'    => __( 'We hope all went well. Tell us how your visit was.', 'bookalia' ),
			),
		),
		'reminders'       => array( 2880, 120 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111110',
			'open'  => '08:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'visit_notes', 'family', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#0E7490',
		),
	),
	'demo'     => array(
		'category' => __( 'Vet care', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Check-up', 'bookalia' ),
				'minutes' => 20,
				'price'   => 5500,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Vaccination', 'bookalia' ),
				'minutes' => 15,
				'price'   => 4500,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Dental clean', 'bookalia' ),
				'minutes' => 240,
				'price'   => 25000,
				'before'  => 0,
				'after'   => 30,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Nail trim', 'bookalia' ),
				'minutes' => 10,
				'price'   => 1500,
			),
			array(
				'name'    => __( 'Microchip', 'bookalia' ),
				'minutes' => 10,
				'price'   => 4000,
			),
		),
	),
);
