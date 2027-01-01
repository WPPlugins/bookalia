<?php
/**
 * Industry preset: Handyman and trades.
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
	'name'     => __( 'Handyman and trades', 'bookalia' ),
	'group'    => 'home',
	'icon'     => 'tool',
	'color'    => '#B45309',
	'sort'     => 2,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'   => array( __( 'tradesperson', 'bookalia' ), __( 'tradespeople', 'bookalia' ) ),
			'booking' => array( __( 'job', 'bookalia' ), __( 'jobs', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 30,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 1440,
			'ahead'      => 60,
			'step'       => 30,
			'cancel'     => 24,
			'reschedule' => 24,
			'approve'    => false,
		),
		// Booking form steps in order. Steps a site does not have are left out.
		'form'            => array(
			'steps'  => array( 'service', 'details', 'time' ),
			'prices' => true,
			'extras' => true,
		),
		// Suggested questions. The owner can change or delete them in Form fields.
		'fields'          => array(
			array(
				'label' => __( 'Describe the job', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Parking or access notes', 'bookalia' ),
				'type'  => 'text',
			),
		),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Booked: {service_name}, {booking_date} at {booking_time}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'We come to your address. Tell us about parking or access before the day.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder that we come tomorrow. Please make sure we can get in.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'Soon: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'We arrive in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'How did we do?', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'Thank you for having us. Tell us how the job went.', 'bookalia' ),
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
		'suggest'         => array( 'quotes', 'deposits', 'address_autocomplete', 'travel_time', 'visit_tracking' ),
		'look'            => array(
			'accent' => '#B45309',
		),
	),
	'demo'     => array(
		'category' => __( 'Jobs', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Free quote visit', 'bookalia' ),
				'minutes' => 30,
				'price'   => 0,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Small job, 1 hour', 'bookalia' ),
				'minutes' => 60,
				'price'   => 8000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Half day job', 'bookalia' ),
				'minutes' => 240,
				'price'   => 30000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Extra hour', 'bookalia' ),
				'minutes' => 60,
				'price'   => 6000,
			),
		),
	),
);
