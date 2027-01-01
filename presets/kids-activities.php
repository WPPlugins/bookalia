<?php
/**
 * Industry preset: Kids activities.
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
	'name'     => __( 'Kids activities', 'bookalia' ),
	'group'    => 'education',
	'icon'     => 'smile',
	'color'    => '#DB2777',
	'sort'     => 7,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'    => array( __( 'leader', 'bookalia' ), __( 'leaders', 'bookalia' ) ),
			'customer' => array( __( 'parent', 'bookalia' ), __( 'parents', 'bookalia' ) ),
			'service'  => array( __( 'activity', 'bookalia' ), __( 'activities', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'business' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 60,
			'before' => 0,
			'after'  => 10,
		),
		// lead: minutes before the start, ahead: days, step: minutes between start times,
		// cancel and reschedule: hours before the start, approve: new bookings wait for a yes.
		'rules'           => array(
			'lead'       => 1440,
			'ahead'      => 60,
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
				'label' => __( 'Child\'s name and age', 'bookalia' ),
				'type'  => 'text',
			),
			array(
				'label' => __( 'Any allergies or needs?', 'bookalia' ),
				'type'  => 'textarea',
			),
		),
		'customer_fields' => array(),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Booked: {service_name}, {booking_date}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'Bring what you are working on, and any questions.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder of your {service_name} tomorrow.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'In 1 hour: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'Your {service_name} starts in about 1 hour.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'Thank you for learning with {business_name}', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'We hope it helped. Tell us how it went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 60 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111110',
			'open'  => '08:00',
			'close' => '18:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'classes', 'person_types', 'packages', 'family', 'waitlist' ),
		'look'            => array(
			'accent' => '#DB2777',
		),
	),
	'demo'     => array(
		'category' => __( 'Activities', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'After-school club', 'bookalia' ),
				'minutes' => 120,
				'price'   => 1500,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Holiday camp day', 'bookalia' ),
				'minutes' => 360,
				'price'   => 4500,
				'before'  => 0,
				'after'   => 15,
				'place'   => 'business',
			),
			array(
				'name'    => __( 'Birthday party', 'bookalia' ),
				'minutes' => 120,
				'price'   => 25000,
				'before'  => 0,
				'after'   => 30,
				'place'   => 'business',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Lunch box', 'bookalia' ),
				'minutes' => 0,
				'price'   => 800,
			),
			array(
				'name'    => __( 'Extra hour', 'bookalia' ),
				'minutes' => 60,
				'price'   => 1000,
			),
		),
	),
);
