<?php
/**
 * Settings for the website booking form.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings module "booking_form". A hidden step always has something to use instead, so a
 * booking is never left without it. Add-ons can add their own steps with the filters here.
 */
final class FormSettings {

	public const MODULE = 'booking_form';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		$schema = array(
			'show_service'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			'default_service'   => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => PHP_INT_MAX,
			),
			'headings'          => array(
				'type'    => 'enum',
				'default' => 'bookalia',
				'choices' => array( 'bookalia', 'site' ),
			),
			'show_prices'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'show_extras'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'portal_move'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'portal_cancel'     => array(
				'type'    => 'bool',
				'default' => true,
			),
			'portal_invoices'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Payments tab: a Pay online button for money still owed, and "or pay at the shop".
			'portal_pay_online' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'portal_pay_shop'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Book buttons open the form in a popup or go to the booking page.
			'popup_mode'        => array(
				'type'    => 'enum',
				'default' => 'popup',
				'choices' => array( 'popup', 'page' ),
			),
			// The floating book button.
			'float_on'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'float_position'    => array(
				'type'    => 'enum',
				'default' => 'right',
				'choices' => array( 'right', 'left', 'top' ),
			),
			'float_text'        => array(
				'type'    => 'string',
				'default' => '',
			),
			'float_icon'        => array(
				'type'    => 'enum',
				'default' => 'calendar',
				'choices' => array( 'calendar', 'clock', 'sparkle', 'none' ),
			),
			'float_pages'       => array(
				'type'    => 'enum',
				'default' => 'all',
				'choices' => array( 'all', 'chosen' ),
			),
			'float_page_ids'    => array(
				'type'    => 'string',
				'default' => '',
			),
			'float_hide_book'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'float_phone_bar'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Step order: step keys with commas. Empty keeps the normal order. Add-on steps can be in it.
			'step_order'        => array(
				'type'    => 'string',
				'default' => '',
			),
			// A list of the steps beside the form on a computer: none (as now), left or top.
			'step_nav'          => array(
				'type'    => 'enum',
				'default' => 'none',
				'choices' => array( 'none', 'left', 'top' ),
			),
			// Time buttons: taken times greyed out, places left on group times, start and end.
			'slot_booked'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'slot_places'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'slot_end'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Service step: counts on category chips, lengths in minutes only, search box.
			'cat_count'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'dur_minutes'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'show_search'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			// The colour of the "You are booked" message.
			'confirm_style'     => array(
				'type'    => 'enum',
				'default' => 'theme',
				'choices' => array( 'theme', 'green', 'yellow' ),
			),
			// After booking: the built-in done screen, or a page with the booking code in the address.
			'after_booking'     => array(
				'type'    => 'enum',
				'default' => 'done',
				'choices' => array( 'done', 'page' ),
			),
			'after_page'        => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => PHP_INT_MAX,
			),
			// A page for when an online payment is not finished. 0 keeps the normal message.
			'fail_page'         => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => PHP_INT_MAX,
			),
		);

		/**
		 * Filter the booking form settings. Add-ons can add their steps.
		 *
		 * @param array $schema Settings schema.
		 */
		return (array) apply_filters( 'bookalia_form_settings_schema', $schema );
	}

	/**
	 * Every setting.
	 *
	 * @return array
	 */
	public static function all(): array {
		return self::store()->all( self::MODULE );
	}

	/**
	 * The settings store, with the schema as add-ons see it now. Settings can be read before an
	 * add-on has added its fields, so the schema is refreshed each time.
	 *
	 * @return \Bookalia\Core\Settings
	 */
	private static function store(): \Bookalia\Core\Settings {
		$settings = Plugin::instance()->settings();
		$settings->register( self::MODULE, self::schema() );
		return $settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * The steps that can be put in order, as key => name. Add-ons can add their own.
	 *
	 * @return array<string, string>
	 */
	public static function step_list(): array {
		$list = array(
			'service' => ucfirst( bookalia_term( 'service' ) ),
			'time'    => __( 'Date and time', 'bookalia' ),
			'details' => __( 'Your details', 'bookalia' ),
		);

		/**
		 * Filter the steps owners can put in order. Add-ons can add their own steps.
		 *
		 * @param array<string, string> $list Step key => name.
		 */
		return (array) apply_filters( 'bookalia_form_step_list', $list );
	}

	/**
	 * Clean a step order: known looking keys, each once.
	 *
	 * @param mixed $value Keys as a list or with commas.
	 * @return string Keys with commas.
	 */
	public static function clean_order( $value ): string {
		$keys = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
		$keys = array_filter( array_map( 'sanitize_key', array_filter( $keys, 'is_scalar' ) ) );
		return implode( ',', array_slice( array_values( array_unique( $keys ) ), 0, 20 ) );
	}

	/**
	 * Why a step order cannot work, or ''. The date and time and the details need the
	 * service first. Add-ons add the rules of their own steps (bookalia_form_order_rules).
	 *
	 * @param string $order Keys with commas.
	 * @return string
	 */
	public static function order_problem( string $order ): string {
		$keys  = array_values( array_filter( explode( ',', $order ) ) );
		$at    = array_flip( $keys );
		$rules = array(
			array( 'service', 'time' ),
			array( 'service', 'details' ),
		);
		/**
		 * Filters the step order rules. Each rule is a pair of step keys: the first step
		 * must come before the second when both are in the order.
		 *
		 * @param array<int, string[]> $rules Pairs of step keys.
		 */
		$rules = (array) apply_filters( 'bookalia_form_order_rules', $rules );
		$names = null;
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule[0], $rule[1] ) || ! is_string( $rule[0] ) || ! is_string( $rule[1] ) ) {
				continue;
			}
			if ( isset( $at[ $rule[0] ], $at[ $rule[1] ] ) && $at[ $rule[0] ] > $at[ $rule[1] ] ) {
				$names = null === $names ? self::step_list() : $names;
				return sprintf(
					/* translators: %1$s, %2$s: step names, like Service and Date and time. */
					__( 'This order does not work. Put the %1$s step before the %2$s step.', 'bookalia' ),
					(string) ( $names[ $rule[0] ] ?? $rule[0] ),
					(string) ( $names[ $rule[1] ] ?? $rule[1] )
				);
			}
		}
		return '';
	}

	/**
	 * Where people go after booking and when a payment is not finished. Empty means the
	 * built-in screens.
	 *
	 * @return array{done: string, fail: string}
	 */
	public static function after_urls(): array {
		$all  = self::all();
		$url  = static function ( int $id ): string {
			return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		};
		$done = 'page' === ( $all['after_booking'] ?? 'done' ) ? $url( (int) ( $all['after_page'] ?? 0 ) ) : '';
		return array(
			'done' => $done,
			'fail' => $url( (int) ( $all['fail_page'] ?? 0 ) ),
		);
	}

	/**
	 * Settings for the admin screen, with what can be picked.
	 *
	 * @return array
	 */
	public static function for_admin(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, settings screen.
		$rows = \Bookalia\Services\ServiceRepository::on_website( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, category_id FROM %i WHERE status = %s AND show_online = 1 ORDER BY name', Schema::table( 'services' ), 'active' ), ARRAY_A ) );
		$data = self::all();

		$data['services'] = array_map(
			static function ( array $row ): array {
				return array(
					'id'   => (int) $row['id'],
					'name' => (string) $row['name'],
				);
			},
			$rows
		);

		$data['step_list'] = array();
		foreach ( self::step_list() as $key => $name ) {
			$data['step_list'][] = array(
				'key'  => (string) $key,
				'name' => (string) $name,
			);
		}
		$data['home_url']       = home_url( '/' );
		$data['float_page_ids'] = implode( ',', Popup::ids( (string) ( $data['float_page_ids'] ?? '' ) ) );
		$data['site_pages']     = array_map(
			static function ( $page ): array {
				return array(
					'id'   => (int) $page->ID,
					'name' => '' !== $page->post_title ? (string) $page->post_title : '#' . (int) $page->ID,
				);
			},
			get_pages(
				array(
					'post_status' => 'publish',
					'sort_column' => 'post_title',
					'number'      => 200,
				)
			)
		);

		/**
		 * Filter what the admin screen gets. Add-ons can add staff and locations.
		 *
		 * @param array $data Settings and choices.
		 */
		return (array) apply_filters( 'bookalia_form_settings_admin', $data );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		$input = array_intersect_key( $input, self::schema() );
		if ( isset( $input['float_page_ids'] ) ) {
			$input['float_page_ids'] = implode( ',', Popup::ids( is_array( $input['float_page_ids'] ) ? implode( ',', array_filter( $input['float_page_ids'], 'is_scalar' ) ) : (string) $input['float_page_ids'] ) );
		}
		if ( isset( $input['float_text'] ) && is_scalar( $input['float_text'] ) ) {
			$input['float_text'] = mb_substr( trim( (string) $input['float_text'] ), 0, 40 );
		}
		if ( isset( $input['step_order'] ) ) {
			$input['step_order'] = self::clean_order( $input['step_order'] );
		}
		$next   = array_merge( self::all(), $input );
		$errors = array();
		$order  = self::order_problem( (string) ( $next['step_order'] ?? '' ) );
		if ( '' !== $order ) {
			$errors['step_order'] = $order;
		}
		if ( 'page' === ( $next['after_booking'] ?? 'done' ) && 'publish' !== get_post_status( (int) ( $next['after_page'] ?? 0 ) ) ) {
			$errors['after_page'] = __( 'Pick the page people go to after booking.', 'bookalia' );
		}
		if ( ! empty( $next['fail_page'] ) && 'publish' !== get_post_status( (int) $next['fail_page'] ) ) {
			$errors['fail_page'] = __( 'Pick a published page.', 'bookalia' );
		}
		if ( ! empty( $next['float_on'] ) && 'chosen' === ( $next['float_pages'] ?? 'all' ) && ! Popup::ids( (string) ( $next['float_page_ids'] ?? '' ) ) ) {
			$errors['float_page_ids'] = __( 'Pick at least one page for the button.', 'bookalia' );
		}
		if ( empty( $next['show_service'] ) && ! in_array( (int) $next['default_service'], wp_list_pluck( self::for_admin()['services'], 'id' ), true ) ) {
			$errors['default_service'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s everyone books.', 'bookalia' ), bookalia_term( 'service' ) );
		}

		/**
		 * Filter the problems with the settings. Add-ons can check their steps.
		 *
		 * @param array<string, string> $errors Field => message.
		 * @param array                 $next   Settings after saving.
		 */
		$errors = (array) apply_filters( 'bookalia_form_settings_errors', $errors, $next );
		if ( $errors ) {
			return $errors;
		}
		self::store()->update( self::MODULE, $input );
		return array();
	}

	/**
	 * Whether customers may do something from the portal and the booking links:
	 * move, cancel, invoices, pay_online or pay_shop.
	 *
	 * @param string $what move, cancel, invoices, pay_online or pay_shop.
	 * @return bool
	 */
	public static function customers_can( string $what ): bool {
		$all = self::all();
		return ! empty( $all[ 'portal_' . $what ] ?? true );
	}

	/**
	 * What the website form needs.
	 *
	 * @return array
	 */
	public static function for_form(): array {
		$all  = self::all();
		$data = array(
			'hide_service'    => empty( $all['show_service'] ),
			'default_service' => (int) $all['default_service'],
			'show_prices'     => ! empty( $all['show_prices'] ),
			'show_extras'     => ! empty( $all['show_extras'] ),
			'step_order'      => array_values( array_filter( explode( ',', (string) ( $all['step_order'] ?? '' ) ) ) ),
			'step_nav'        => (string) ( $all['step_nav'] ?? 'none' ),
			'slot_booked'     => ! empty( $all['slot_booked'] ),
			'slot_places'     => ! empty( $all['slot_places'] ),
			'slot_end'        => ! empty( $all['slot_end'] ),
			'cat_count'       => ! empty( $all['cat_count'] ),
			'dur_minutes'     => ! empty( $all['dur_minutes'] ),
			'show_search'     => ! empty( $all['show_search'] ),
			'confirm_style'   => (string) ( $all['confirm_style'] ?? 'theme' ),
		);

		/**
		 * Filter what the website form gets. Add-ons can add their steps.
		 *
		 * @param array $data Form settings.
		 */
		return (array) apply_filters( 'bookalia_public_form_settings', $data );
	}
}
