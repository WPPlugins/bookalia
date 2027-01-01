<?php
/**
 * Industry preset: Pet grooming.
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
	'name'     => __( 'Pet grooming', 'bookalia' ),
	'group'    => 'health',
	'icon'     => 'paw',
	'color'    => '#CA8A04',
	'sort'     => 2,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'groomer', 'bookalia' ), __( 'groomers', 'bookalia' ) ),
			'customer' => array( __( 'pet owner', 'bookalia' ), __( 'pet owners', 'bookalia' ) ),
			'booking'  => array( __( 'appointment', 'bookalia' ), __( 'appointments', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 15,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 120,
			'ahead'      => 60,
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
				'label'    => __( 'Pet name', 'bookalia' ),
				'type'     => 'text',
				'required' => true,
			),
			array(
				'label' => __( 'Breed and size', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(
			array(
				'label'   => __( 'Is your pet vaccinated?', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Yes', 'bookalia' ), __( 'No', 'bookalia' ) ),
			),
		),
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
			'days'  => '1111110',
			'open'  => '08:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'deposits', 'packages', 'recurring', 'staff_google_calendar', 'visit_tracking' ),
		'look'            => array(
			'accent' => '#CA8A04',
		),
	),
	'demo'     => array(
		'category' => __( 'Grooming', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Bath and brush', 'bookalia' ),
				'minutes' => 60,
				'price'   => 5000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Full groom', 'bookalia' ),
				'minutes' => 90,
				'price'   => 8000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Nail trim', 'bookalia' ),
				'minutes' => 15,
				'price'   => 1500,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Teeth cleaning', 'bookalia' ),
				'minutes' => 10,
				'price'   => 1500,
			),
			array(
				'name'    => __( 'Flea treatment', 'bookalia' ),
				'minutes' => 10,
				'price'   => 2000,
			),
		),
	),
);
