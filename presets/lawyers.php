<?php
/**
 * Industry preset: Lawyers.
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
	'name'     => __( 'Lawyers', 'bookalia' ),
	'group'    => 'professional',
	'icon'     => 'brief',
	'color'    => '#1E3A8A',
	'sort'     => 3,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'lawyer', 'bookalia' ), __( 'lawyers', 'bookalia' ) ),
			'customer' => array( __( 'client', 'bookalia' ), __( 'clients', 'bookalia' ) ),
			'service'  => array( __( 'consultation', 'bookalia' ), __( 'consultations', 'bookalia' ) ),
			'booking'  => array( __( 'appointment', 'bookalia' ), __( 'appointments', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'online' ),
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
				'label'   => __( 'Area of law', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Family', 'bookalia' ), __( 'Property', 'bookalia' ), __( 'Business', 'bookalia' ), __( 'Work', 'bookalia' ), __( 'Other', 'bookalia' ) ),
			),
			array(
				'label' => __( 'Tell us briefly about your matter', 'bookalia' ),
				'type'  => 'textarea',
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
		'suggest'         => array( 'deposits', 'consent_forms', 'bank_transfer' ),
		'look'            => array(
			'accent' => '#1E3A8A',
		),
	),
	'demo'     => array(
		'category' => __( 'Legal advice', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'First consultation', 'bookalia' ),
				'minutes' => 30,
				'price'   => 0,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Legal advice session', 'bookalia' ),
				'minutes' => 60,
				'price'   => 30000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Video consultation', 'bookalia' ),
				'minutes' => 60,
				'price'   => 25000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'online',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Written advice letter', 'bookalia' ),
				'minutes' => 0,
				'price'   => 25000,
			),
		),
	),
);
