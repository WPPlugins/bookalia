<?php
/**
 * Industry preset: Interior designers.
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
	'name'     => __( 'Interior designers', 'bookalia' ),
	'group'    => 'professional',
	'icon'     => 'home',
	'color'    => '#A16207',
	'sort'     => 4,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'designer', 'bookalia' ), __( 'designers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'booking'  => array( __( 'appointment', 'bookalia' ), __( 'appointments', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'customer', 'online', 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 15,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 1440,
			'ahead'      => 60,
			'step'       => 30,
			'cancel'     => 24,
			'reschedule' => 24,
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
				'label' => __( 'Which rooms?', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Rough budget', 'bookalia' ),
				'type'  => 'text',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Confirmed: {service_name}, {booking_date} at {booking_time}', 'bookalia' ),
				'title'   => __( 'You are confirmed', 'bookalia' ),
				'text'    => __( 'If you have papers that may help, please bring them or send them before.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} tomorrow.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'In 1 hour: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'Starting soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 1 hour.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Thank you for meeting {business_name}', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'Thank you for your time. Tell us how we did.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 60 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111100',
			'open'  => '09:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'quotes', 'deposits', 'travel_time', 'bank_transfer' ),
		'look'            => array(
			'accent' => '#A16207',
		),
	),
	'demo'     => array(
		'category' => __( 'Interior design', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Design visit at your home', 'bookalia' ),
				'minutes' => 60,
				'price'   => 15000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Online design call', 'bookalia' ),
				'minutes' => 45,
				'price'   => 9000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'online',
			),
			array(
				'name'    => __( 'Studio design session', 'bookalia' ),
				'minutes' => 120,
				'price'   => 40000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Mood board', 'bookalia' ),
				'minutes' => 0,
				'price'   => 15000,
			),
		),
	),
);
