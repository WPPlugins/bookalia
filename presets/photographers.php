<?php
/**
 * Industry preset: Photographers.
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
	'name'     => __( 'Photographers', 'bookalia' ),
	'group'    => 'events',
	'icon'     => 'camera',
	'color'    => '#9333EA',
	'sort'     => 1,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'photographer', 'bookalia' ), __( 'photographers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'booking'  => array( __( 'shoot', 'bookalia' ), __( 'shoots', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'customer' ),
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
			'ahead'      => 180,
			'step'       => 30,
			'cancel'     => 48,
			'reschedule' => 48,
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
				'label' => __( 'What are the photos for?', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Confirmed: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are confirmed', 'bookalia' ),
				'text'    => __( 'We look forward to planning with you.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'In 2 days: {service_name} on {booking_date}', 'bookalia' ),
				'title'   => __( 'See you in 2 days', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} on {booking_date}.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'Your {service_name} is tomorrow at {booking_time}.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Thank you from {business_name}', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'It was a pleasure. We would love to hear how it went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 2880, 1440 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111110',
			'open'  => '10:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'deposits', 'quotes', 'bank_transfer' ),
		'look'            => array(
			'accent' => '#9333EA',
		),
	),
	'demo'     => array(
		'category' => __( 'Photo shoots', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Studio portrait', 'bookalia' ),
				'minutes' => 60,
				'price'   => 20000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Family shoot on location', 'bookalia' ),
				'minutes' => 90,
				'price'   => 35000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Headshots', 'bookalia' ),
				'minutes' => 30,
				'price'   => 12000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Extra edited photos', 'bookalia' ),
				'minutes' => 0,
				'price'   => 5000,
			),
			array(
				'name'    => __( 'Printed album', 'bookalia' ),
				'minutes' => 0,
				'price'   => 15000,
			),
		),
	),
);
