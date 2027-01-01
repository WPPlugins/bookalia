<?php
/**
 * Industry preset: Therapists and counsellors.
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
	'name'     => __( 'Therapists and counsellors', 'bookalia' ),
	'group'    => 'health',
	'icon'     => 'chat',
	'color'    => '#5B21B6',
	'sort'     => 5,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'therapist', 'bookalia' ), __( 'therapists', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'booking'  => array( __( 'session', 'bookalia' ), __( 'sessions', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'online' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 50,
			'before' => 0,
			'after'  => 10,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 1440,
			'ahead'      => 90,
			'step'       => 15,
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
				'label' => __( 'What would you like support with?', 'bookalia' ),
				'type'  => 'textarea',
			),
			array(
				'label' => __( 'Anything we should know before we meet?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Confirmed: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are confirmed', 'bookalia' ),
				'text'    => __( 'Please bring any notes or letters that may help.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'In 2 days: {service_name} on {booking_date}', 'bookalia' ),
				'title'   => __( 'See you in 2 days', 'bookalia' ),
				'text'    => __( 'Need to change the time? Please tell us as soon as you can.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'Today: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Thank you for visiting {business_name}', 'bookalia' ),
				'title'   => __( 'Thank you for your visit', 'bookalia' ),
				'text'    => __( 'We hope all went well. Tell us how your visit was.', 'bookalia' ),
			),
		),
		'reminders'       => array( 2880, 120 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111100',
			'open'  => '08:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'packages', 'recurring', 'visit_notes', 'consent_forms' ),
		'look'            => array(
			'accent' => '#5B21B6',
		),
	),
	'demo'     => array(
		'category' => __( 'Therapy', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Free intro call', 'bookalia' ),
				'minutes' => 15,
				'price'   => 0,
				'before'  => 0,
				'after'   => 5,
				'place'   => 'online',
			),
			array(
				'name'    => __( 'Therapy session', 'bookalia' ),
				'minutes' => 50,
				'price'   => 12000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Online session', 'bookalia' ),
				'minutes' => 50,
				'price'   => 11000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'online',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Extra 25 minutes', 'bookalia' ),
				'minutes' => 25,
				'price'   => 6000,
			),
		),
	),
);
