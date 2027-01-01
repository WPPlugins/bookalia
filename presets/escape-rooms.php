<?php
/**
 * Industry preset: Escape rooms.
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
	'name'     => __( 'Escape rooms', 'bookalia' ),
	'group'    => 'events',
	'icon'     => 'lock',
	'color'    => '#7C2D12',
	'sort'     => 6,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'game host', 'bookalia' ), __( 'game hosts', 'bookalia' ) ),
			'customer' => array( __( 'player', 'bookalia' ), __( 'players', 'bookalia' ) ),
			'service'  => array( __( 'room', 'bookalia' ), __( 'rooms', 'bookalia' ) ),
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
				'label' => __( 'How many players?', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Any birthday or celebration?', 'bookalia' ),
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
			'days'  => '1111111',
			'open'  => '10:00',
			'close' => '22:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'person_types', 'group_booking', 'deposits', 'gift_cards' ),
		'look'            => array(
			'accent' => '#7C2D12',
		),
	),
	'demo'     => array(
		'category' => __( 'Rooms', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'The Vault', 'bookalia' ),
				'minutes' => 60,
				'price'   => 9000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Haunted Manor', 'bookalia' ),
				'minutes' => 75,
				'price'   => 11000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Kids mystery', 'bookalia' ),
				'minutes' => 45,
				'price'   => 6000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Photo pack', 'bookalia' ),
				'minutes' => 0,
				'price'   => 1500,
			),
			array(
				'name'    => __( 'Party room, 30 minutes', 'bookalia' ),
				'minutes' => 30,
				'price'   => 5000,
			),
		),
	),
);
