<?php
/**
 * Industry preset: Personal trainers.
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
	'name'     => __( 'Personal trainers', 'bookalia' ),
	'group'    => 'fitness',
	'icon'     => 'dumbbell',
	'color'    => '#F97316',
	'sort'     => 2,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'trainer', 'bookalia' ), __( 'trainers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'service'  => array( __( 'session', 'bookalia' ), __( 'sessions', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'online', 'customer' ),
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
				'label'   => __( 'Your main goal', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Lose weight', 'bookalia' ), __( 'Build strength', 'bookalia' ), __( 'Get fit', 'bookalia' ), __( 'Other', 'bookalia' ) ),
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Any injuries or health conditions?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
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
			'open'  => '06:00',
			'close' => '20:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'packages', 'recurring', 'memberships' ),
		'look'            => array(
			'accent' => '#F97316',
		),
	),
	'demo'     => array(
		'category' => __( 'Personal training', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Trial session', 'bookalia' ),
				'minutes' => 30,
				'price'   => 0,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Personal training', 'bookalia' ),
				'minutes' => 60,
				'price'   => 7000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Online coaching call', 'bookalia' ),
				'minutes' => 30,
				'price'   => 4000,
				'before'  => 0,
				'after'   => 0,
				'place'   => 'online',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Nutrition plan', 'bookalia' ),
				'minutes' => 0,
				'price'   => 4000,
			),
			array(
				'name'    => __( 'Body scan', 'bookalia' ),
				'minutes' => 15,
				'price'   => 3000,
			),
		),
	),
);
