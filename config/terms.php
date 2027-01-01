<?php
/**
 * Business words people see. Each word has a form for one and a form for many,
 * written the way it looks in the middle of a sentence. The owner can change them in
 * Settings, General, Words, and an industry preset can set them.
 *
 * Add a word here, then use bookalia_term( 'key' ) in PHP and term( 'key' ) in JS.
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

return array(
	'staff'    => array(
		'singular' => __( 'staff member', 'bookalia' ),
		'plural'   => __( 'staff', 'bookalia' ),
		'label'    => __( 'The people who do the work', 'bookalia' ),
	),
	'service'  => array(
		'singular' => __( 'service', 'bookalia' ),
		'plural'   => __( 'services', 'bookalia' ),
		'label'    => __( 'What people can book', 'bookalia' ),
	),
	'customer' => array(
		'singular' => __( 'customer', 'bookalia' ),
		'plural'   => __( 'customers', 'bookalia' ),
		'label'    => __( 'The people who book', 'bookalia' ),
	),
	'booking'  => array(
		'singular' => __( 'booking', 'bookalia' ),
		'plural'   => __( 'bookings', 'bookalia' ),
		'label'    => __( 'One booked time', 'bookalia' ),
	),
	'location' => array(
		'singular' => __( 'location', 'bookalia' ),
		'plural'   => __( 'locations', 'bookalia' ),
		'label'    => __( 'Where it happens', 'bookalia' ),
	),
);
