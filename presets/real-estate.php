<?php
/**
 * Industry preset: Real estate agents.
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
	'name'     => __( 'Real estate agents', 'bookalia' ),
	'group'    => 'professional',
	'icon'     => 'key',
	'color'    => '#0F766E',
	'sort'     => 5,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'agent', 'bookalia' ), __( 'agents', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'booking'  => array( __( 'viewing', 'bookalia' ), __( 'viewings', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 30,
			'before' => 0,
			'after'  => 15,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 240,
			'ahead'      => 60,
			'step'       => 15,
			'cancel'     => 24,
			'reschedule' => 24,
			'approve'    => false,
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
				'label' => __( 'Which property?', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label'   => __( 'Buying or renting?', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Buying', 'bookalia' ), __( 'Renting', 'bookalia' ) ),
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
			'days'  => '1111110',
			'open'  => '09:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'travel_time', 'address_autocomplete', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#0F766E',
		),
	),
	'demo'     => array(
		'category' => __( 'Viewings and valuations', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Property viewing', 'bookalia' ),
				'minutes' => 20,
				'price'   => 0,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Free valuation', 'bookalia' ),
				'minutes' => 45,
				'price'   => 0,
				'before'  => 0,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Open house', 'bookalia' ),
				'minutes' => 120,
				'price'   => 0,
				'before'  => 0,
				'after'   => 0,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Market report', 'bookalia' ),
				'minutes' => 0,
				'price'   => 0,
			),
		),
	),
);
