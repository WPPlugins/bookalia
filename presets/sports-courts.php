<?php
/**
 * Industry preset: Sports courts and clubs.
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
	'name'     => __( 'Sports courts and clubs', 'bookalia' ),
	'group'    => 'fitness',
	'icon'     => 'target',
	'color'    => '#15803D',
	'sort'     => 5,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'coach', 'bookalia' ), __( 'coaches', 'bookalia' ) ),
			'customer' => array( __( 'player', 'bookalia' ), __( 'players', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 0,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 60,
			'ahead'      => 30,
			'step'       => 30,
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
				'label' => __( 'How many players?', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Your level', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'You are booked in: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'Bring water and comfortable clothes.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} tomorrow. Bring water and a towel.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'In 1 hour: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 1 hour.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Great work today', 'bookalia' ),
				'title'   => __( 'Great work', 'bookalia' ),
				'text'    => __( 'Thank you for training with us. Tell us how it went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 60 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111111',
			'open'  => '07:00',
			'close' => '22:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'rentals', 'resources', 'person_types', 'memberships', 'packages' ),
		'look'            => array(
			'accent' => '#15803D',
		),
	),
	'demo'     => array(
		'category' => __( 'Courts and lessons', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Padel court', 'bookalia' ),
				'minutes' => 60,
				'price'   => 3000,
				'before'  => 0,
				'after'   => 0,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Tennis court', 'bookalia' ),
				'minutes' => 60,
				'price'   => 2500,
				'before'  => 0,
				'after'   => 0,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Private lesson', 'bookalia' ),
				'minutes' => 60,
				'price'   => 6000,
				'before'  => 0,
				'after'   => 0,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Racket hire', 'bookalia' ),
				'minutes' => 0,
				'price'   => 500,
			),
			array(
				'name'    => __( 'Can of balls', 'bookalia' ),
				'minutes' => 0,
				'price'   => 800,
			),
		),
	),
);
