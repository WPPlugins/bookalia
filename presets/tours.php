<?php
/**
 * Industry preset: Tours and experiences.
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
	'name'     => __( 'Tours and experiences', 'bookalia' ),
	'group'    => 'events',
	'icon'     => 'globe',
	'color'    => '#0F766E',
	'sort'     => 7,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'guide', 'bookalia' ), __( 'guides', 'bookalia' ) ),
			'customer' => array( __( 'guest', 'bookalia' ), __( 'guests', 'bookalia' ) ),
			'service'  => array( __( 'tour', 'bookalia' ), __( 'tours', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 120,
			'before' => 0,
			'after'  => 30,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 240,
			'ahead'      => 180,
			'step'       => 30,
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
				'label' => __( 'How many guests?', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Any dietary needs?', 'bookalia' ),
				'type'  => 'text',
			),
		),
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
			'days'  => '1111111',
			'open'  => '08:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'person_types', 'group_booking', 'gift_cards', 'deposits' ),
		'look'            => array(
			'accent' => '#0F766E',
		),
	),
	'demo'     => array(
		'category' => __( 'Tours', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Old town walk', 'bookalia' ),
				'minutes' => 120,
				'price'   => 2500,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Food tour', 'bookalia' ),
				'minutes' => 180,
				'price'   => 6500,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Private tour', 'bookalia' ),
				'minutes' => 120,
				'price'   => 18000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Lunch included', 'bookalia' ),
				'minutes' => 0,
				'price'   => 2000,
			),
			array(
				'name'    => __( 'Photo pack', 'bookalia' ),
				'minutes' => 0,
				'price'   => 1500,
			),
		),
	),
);
