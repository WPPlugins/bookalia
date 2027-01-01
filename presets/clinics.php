<?php
/**
 * Industry preset: Clinics and therapists.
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
	'name'     => __( 'Clinics and therapists', 'bookalia' ),
	'group'    => 'health',
	'icon'     => 'heart',
	'color'    => '#0F766E',
	'sort'     => 3,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'practitioner', 'bookalia' ), __( 'practitioners', 'bookalia' ) ),
			'customer' => array( __( 'patient', 'bookalia' ), __( 'patients', 'bookalia' ) ),
			'booking'  => array( __( 'appointment', 'bookalia' ), __( 'appointments', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business', 'online' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 45,
			'before' => 0,
			'after'  => 15,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 240,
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
				'label' => __( 'Reason for your visit', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Date of birth', 'bookalia' ),
				'type'  => 'date',
			),
			array(
				'label' => __( 'Any medical conditions or medicines?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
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
		'suggest'         => array( 'staff', 'consent_forms', 'visit_notes', 'body_chart', 'packages', 'staff_google_calendar' ),
		'look'            => array(
			'accent' => '#0F766E',
		),
	),
	'demo'     => array(
		'category' => __( 'Treatments', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'First assessment', 'bookalia' ),
				'minutes' => 60,
				'price'   => 12000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Follow up treatment', 'bookalia' ),
				'minutes' => 45,
				'price'   => 9000,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Online session', 'bookalia' ),
				'minutes' => 45,
				'price'   => 8000,
				'before'  => 0,
				'after'   => 10,
				'place'   => 'online',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Take home exercise plan', 'bookalia' ),
				'minutes' => 0,
				'price'   => 2000,
			),
		),
	),
);
