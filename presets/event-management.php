<?php
/**
 * Industry preset: Event management.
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
	'name'     => __( 'Event management', 'bookalia' ),
	'group'    => 'events',
	'icon'     => 'ticket',
	'color'    => '#8B5CF6',
	'sort'     => 3,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'event manager', 'bookalia' ), __( 'event managers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'booking'  => array( __( 'meeting', 'bookalia' ), __( 'meetings', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'online', 'business', 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 30,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 2880,
			'ahead'      => 365,
			'step'       => 30,
			'cancel'     => 72,
			'reschedule' => 72,
			'approve'    => true,
		),
		// Booking form steps in order. Steps a site does not have are left out.
		'form'            => array(
			'steps'  => array( 'service', 'time', 'details' ),
			'prices' => false,
			'extras' => true,
		),
		// Suggested questions. The owner can change or delete them in Form fields.
		'fields'          => array(
			array(
				'label'   => __( 'Event type', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Party', 'bookalia' ), __( 'Corporate', 'bookalia' ), __( 'Wedding', 'bookalia' ), __( 'Other', 'bookalia' ) ),
			),
			array(
				'label' => __( 'Event date', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Company name', 'bookalia' ),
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
			'days'  => '1111110',
			'open'  => '10:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'quotes', 'deposits', 'events', 'person_types', 'bank_transfer' ),
		'look'            => array(
			'accent' => '#8B5CF6',
		),
	),
	'demo'     => array(
		'category' => __( 'Event planning', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Event planning call', 'bookalia' ),
				'minutes' => 30,
				'price'   => 0,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'online',
			),
			array(
				'name'    => __( 'Planning meeting', 'bookalia' ),
				'minutes' => 60,
				'price'   => 15000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Site visit', 'bookalia' ),
				'minutes' => 120,
				'price'   => 30000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Event day support', 'bookalia' ),
				'minutes' => 0,
				'price'   => 50000,
			),
		),
	),
);
