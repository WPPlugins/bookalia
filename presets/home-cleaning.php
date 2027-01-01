<?php
/**
 * Industry preset: Home and cleaning.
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
	'name'     => __( 'Home and cleaning', 'bookalia' ),
	'group'    => 'home',
	'icon'     => 'home',
	'color'    => '#0891B2',
	'sort'     => 3,
	'settings' => array(
		// Booking types this business uses.
		'types'           => array( 'appointment' ),
		'words'           => array(
			'staff'   => array( __( 'cleaner', 'bookalia' ), __( 'cleaners', 'bookalia' ) ),
			'booking' => array( __( 'visit', 'bookalia' ), __( 'visits', 'bookalia' ) ),
		),
		// Where services happen. The first one is the default for new services.
		'places'          => array( 'customer' ),
		// New services start with these minutes.
		'service'         => array(
			'length' => 120,
			'before' => 0,
			'after'  => 30,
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
			'steps'  => array( 'service', 'details', 'time' ),
			'prices' => true,
			'extras' => true,
		),
		// Suggested questions. The owner can change or delete them in Form fields.
		'fields'          => array(
			array(
				'label'   => __( 'How many bedrooms?', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( '1', 'bookalia' ), __( '2', 'bookalia' ), __( '3', 'bookalia' ), __( '4', 'bookalia' ), __( '5 or more', 'bookalia' ) ),
			),
			array(
				'label'   => __( 'Do you have pets?', 'bookalia' ),
				'type'    => 'select',
				'options' => array( __( 'Yes', 'bookalia' ), __( 'No', 'bookalia' ) ),
			),
		),
		'customer_fields' => array(
			array(
				'label' => __( 'Parking or access notes', 'bookalia' ),
				'type'  => 'text',
			),
		),
		// Customer messages: subject, title and first line. Minutes before the start for the two reminders.
		'messages'        => array(
			'approved' => array(
				'subject' => __( 'Booked: {service_name}, {booking_date} at {booking_time}', 'bookalia' ),
				'title'   => __( 'You are booked in', 'bookalia' ),
				'text'    => __( 'We come to your address. Tell us about parking or access before the day.', 'bookalia' ),
			),
			'remind'   => array(
				'subject' => __( 'Tomorrow: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you tomorrow', 'bookalia' ),
				'text'    => __( 'A quick reminder that we come tomorrow. Please make sure we can get in.', 'bookalia' ),
			),
			'remind2'  => array(
				'subject' => __( 'Soon: {service_name} at {booking_time}', 'bookalia' ),
				'title'   => __( 'See you soon', 'bookalia' ),
				'text'    => __( 'We arrive in about 2 hours.', 'bookalia' ),
			),
			'follow'   => array(
				'subject' => __( 'How did we do?', 'bookalia' ),
				'title'   => __( 'Thank you', 'bookalia' ),
				'text'    => __( 'Thank you for having us. Tell us how the job went.', 'bookalia' ),
			),
		),
		'reminders'       => array( 1440, 120 ),
		// Opening hours: one letter per day from Monday, 1 for open.
		'hours'           => array(
			'days'  => '1111110',
			'open'  => '08:00',
			'close' => '17:00',
		),
		// Features that suit this business.
		'modules'         => array( 'service_extras' ),
		'suggest'         => array( 'staff', 'recurring', 'address_autocomplete', 'travel_time', 'quotes', 'staff_google_calendar', 'visit_tracking' ),
		'look'            => array(
			'accent' => '#0891B2',
		),
	),
	'demo'     => array(
		'category' => __( 'Cleaning', 'bookalia' ),
		'services' => array(
			array(
				'name'    => __( 'Regular clean', 'bookalia' ),
				'minutes' => 120,
				'price'   => 12000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Deep clean', 'bookalia' ),
				'minutes' => 240,
				'price'   => 25000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'End of lease clean', 'bookalia' ),
				'minutes' => 300,
				'price'   => 35000,
				'before'  => 30,
				'after'   => 30,
				'place'   => 'customer',
			),
			array(
				'name'    => __( 'Carpet cleaning', 'bookalia' ),
				'minutes' => 60,
				'price'   => 4900,
				'before'  => 15,
				'after'   => 15,
				'place'   => 'customer',
			),
		),
		'extras'   => array(
			array(
				'name'    => __( 'Inside the oven', 'bookalia' ),
				'minutes' => 30,
				'price'   => 3000,
			),
			array(
				'name'    => __( 'Inside the fridge', 'bookalia' ),
				'minutes' => 20,
				'price'   => 2000,
			),
			array(
				'name'    => __( 'Rooms', 'bookalia' ),
				'minutes' => 20,
				'price'   => 3500,
				'max'     => 10,
			),
		),
	),
);
