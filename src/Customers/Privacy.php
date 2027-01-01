<?php
/**
 * WordPress privacy tools: export and erase a customer's Bookalia data by email.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Rest\PortalController;
use Bookalia\Services\Money;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Bookalia to Tools › Export Personal Data and Tools › Erase Personal Data, a
 * suggested text for the privacy policy page, and the optional clean up that deletes the
 * details of customers who have not booked for a number of months (Settings, Privacy).
 */
final class Privacy {

	public const CLEANUP_HOOK = 'bookalia_privacy_cleanup';

	/**
	 * Bookings per export page.
	 */
	public const PER_PAGE = 50;

	/**
	 * Customers deleted per clean up round.
	 */
	public const BATCH = 50;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
		add_action( self::CLEANUP_HOOK, array( self::class, 'cleanup' ) );
		add_action( 'admin_init', array( self::class, 'plan_cleanup' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ): array {
		$exporters                      = is_array( $exporters ) ? $exporters : array();
		$exporters['bookalia-customer'] = array(
			'exporter_friendly_name' => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Bookalia %1$s and %2$s', 'bookalia' ), bookalia_term( 'customer' ), bookalia_term( 'booking', 'plural' ) ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ): array {
		$erasers                      = is_array( $erasers ) ? $erasers : array();
		$erasers['bookalia-customer'] = array(
			'eraser_friendly_name' => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Bookalia %1$s and %2$s', 'bookalia' ), bookalia_term( 'customer' ), bookalia_term( 'booking', 'plural' ) ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One name and value line, left out when empty.
	 *
	 * @param array  $data  Lines so far.
	 * @param string $name  Name.
	 * @param string $value Value.
	 * @return array
	 */
	private static function line( array $data, string $name, string $value ): array {
		if ( '' !== trim( $value ) ) {
			$data[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		return $data;
	}

	/**
	 * Export one person's data: their details on page 1, then their bookings, 50 a page.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public static function export( $email, $page = 1 ): array {
		$items = array();
		$done  = true;
		foreach ( ( new CustomerRepository() )->with_email( (string) $email ) as $id ) {
			list( $more, $all ) = self::export_one( $id, max( 1, (int) $page ) );
			$items              = array_merge( $items, $more );
			$done               = $done && $all;
		}
		return array(
			'data' => $items,
			'done' => $done,
		);
	}

	/**
	 * One page of one customer's data.
	 *
	 * @param int $id   Customer id.
	 * @param int $page Page.
	 * @return array{0: array[], 1: bool} Items, and whether that was the last page.
	 */
	private static function export_one( int $id, int $page ): array {
		$repo  = new CustomerRepository();
		$items = array();
		if ( 1 === $page ) {
			$c       = (array) $repo->find( $id );
			$data    = array();
			$data    = self::line( $data, __( 'Name', 'bookalia' ), trim( (string) ( $c['first_name'] ?? '' ) . ' ' . (string) ( $c['last_name'] ?? '' ) ) );
			$data    = self::line( $data, __( 'Email', 'bookalia' ), (string) ( $c['email'] ?? '' ) );
			$data    = self::line( $data, __( 'Mobile', 'bookalia' ), trim( (string) ( $c['phone_code'] ?? '' ) . ' ' . (string) ( $c['phone'] ?? '' ) ) );
			$data    = self::line( $data, __( 'Birthday', 'bookalia' ), (string) ( $c['birthday'] ?? '' ) );
			$data    = self::line( $data, __( 'Address', 'bookalia' ), (string) ( $c['address'] ?? '' ) );
			$data    = self::line( $data, __( 'Notes', 'bookalia' ), (string) ( $c['note'] ?? '' ) );
			$data    = self::line( $data, __( 'Allergies and health', 'bookalia' ), (string) ( $c['health_note'] ?? '' ) );
			$data    = self::line( $data, __( 'Tags', 'bookalia' ), implode( ', ', (array) ( $c['tags'] ?? array() ) ) );
			$data    = self::line( $data, __( 'Offers and news', 'bookalia' ), ! empty( $c['marketing_ok'] ) ? __( 'Yes', 'bookalia' ) : __( 'No', 'bookalia' ) );
			$account = AutoAccount::status( $c );
			if ( $account['has'] ) {
				$data = self::line( $data, __( 'Website account', 'bookalia' ), $account['login'] );
				$data = self::line( $data, __( 'Password chosen', 'bookalia' ), $account['password_set'] ? __( 'Yes', 'bookalia' ) : __( 'Not yet', 'bookalia' ) );
			}
			$answers = (array) ( $c['profile'] ?? array() );
			foreach ( ProfileFields::all() as $f ) {
				if ( isset( $answers[ $f['key'] ] ) ) {
					$data = self::line( $data, $f['label'], 'checkbox' === $f['type'] ? __( 'Yes', 'bookalia' ) : (string) $answers[ $f['key'] ] );
				}
			}
			$items[] = array(
				'group_id'    => 'bookalia-customer',
				'group_label' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Bookalia %s', 'bookalia' ), bookalia_term( 'customer' ) ),
				'item_id'     => 'bookalia-customer-' . $id,
				'data'        => $data,
			);
		}
		$list = ( new BookingRepository() )->list( array( 'customer' => $id ), $page, self::PER_PAGE );
		$rows = (array) ( $list['items'] ?? array() );
		foreach ( $rows as $b ) {
			$data = array();
			$data = self::line( $data, sprintf( /* translators: %s: business word, like service or client. */ __( '%s number', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), (string) ( $b['code'] ?? '' ) );
			$data = self::line( $data, __( 'What', 'bookalia' ), (string) ( $b['service'] ?? '' ) );
			$data = self::line( $data, __( 'When', 'bookalia' ), trim( (string) ( $b['date'] ?? '' ) . ' ' . (string) ( $b['time'] ?? '' ) ) );
			$data = self::line( $data, __( 'Status', 'bookalia' ), \Bookalia\Bookings\Statuses::label( (string) ( $b['status'] ?? '' ) ) );
			$data = self::line( $data, __( 'Total', 'bookalia' ), Money::format( (int) ( $b['total_cents'] ?? 0 ), (string) ( $b['currency'] ?? '' ) ) );
			$data = self::line( $data, __( 'Paid', 'bookalia' ), Money::format( (int) ( $b['paid_cents'] ?? 0 ), (string) ( $b['currency'] ?? '' ) ) );
			$data = self::line( $data, __( 'Address', 'bookalia' ), (string) ( $b['place_address'] ?? '' ) );
			$data = self::line( $data, __( 'Your note', 'bookalia' ), (string) ( $b['customer_note'] ?? '' ) );
			$data = self::line( $data, __( 'IP address', 'bookalia' ), (string) ( $b['ip'] ?? '' ) );
			foreach ( (array) ( $b['answers'] ?? array() ) as $a ) {
				$data = self::line( $data, (string) ( $a['label'] ?? '' ), (string) ( $a['value'] ?? '' ) );
			}
			$items[] = array(
				'group_id'    => 'bookalia-bookings',
				'group_label' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Bookalia %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
				'item_id'     => 'bookalia-booking-' . (int) ( $b['id'] ?? 0 ),
				'data'        => $data,
			);
		}
		return array( $items, count( $rows ) < self::PER_PAGE );
	}

	/**
	 * Erase one person's data.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ): array {
		$match = ( new CustomerRepository() )->with_email( (string) $email );
		foreach ( $match as $id ) {
			PortalController::erase( $id );
		}
		return array(
			'items_removed'  => (bool) $match,
			'items_retained' => (bool) $match,
			'messages'       => $match ? array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Past %s stay for the business records, without personal details.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested text for the privacy policy page.
	 *
	 * @return void
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$months   = PrivacySettings::months();
		$parts    = array(
			sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'When you book, we save your name, email, mobile, your %1$s, any note you add and your answers to our questions, so we can run your %2$s and send you emails about it.', 'bookalia' ), bookalia_term( 'booking' ), bookalia_term( 'booking' ) ),
			__( 'We only send you offers and news if you tick the box for them. You can take this back any time in your account.', 'bookalia' ),
			__( 'If you pay online, the payment service (for example Stripe or PayPal) gets what it needs to take the payment. We never see or keep your full card number.', 'bookalia' ),
			sprintf( /* translators: %s: business word, like service or client. */ __( 'If we connect our calendar or other tools, your %s time and name may be copied there so our team can see it.', 'bookalia' ), bookalia_term( 'booking' ) ),
			$months
				? sprintf( /* translators: 1: number of months, 2: business word for bookings. */ __( 'If you do not book with us for %1$d months, we delete your personal details. Past %2$s stay for our records, without your name or contact details.', 'bookalia' ), $months, bookalia_term( 'booking', 'plural' ) )
				: sprintf( /* translators: 1: business word for customers, 2: business word for bookings. */ __( 'We keep your details while you are one of our %1$s. Past %2$s stay for our records.', 'bookalia' ), bookalia_term( 'customer', 'plural' ), bookalia_term( 'booking', 'plural' ) ),
			__( 'You can see, change, download or delete your details in your account, or ask us to do it for you.', 'bookalia' ),
		);
		$services = array(
			array( 'Stripe', __( 'card payments', 'bookalia' ), 'https://stripe.com/privacy' ),
			array( 'PayPal', __( 'PayPal payments', 'bookalia' ), 'https://www.paypal.com/myaccount/privacy/privacyhub' ),
			array( 'Google', __( 'calendar sync, maps and the AI assistant if we picked Gemini', 'bookalia' ), 'https://policies.google.com/privacy' ),
			array( 'Gmail (Google)', __( 'sending our emails, if we send them with Gmail', 'bookalia' ), 'https://policies.google.com/privacy' ),
			array( 'Anthropic', __( 'the AI assistant if we picked Claude', 'bookalia' ), 'https://www.anthropic.com/legal/privacy' ),
			array( 'OpenAI', __( 'the AI assistant if we picked ChatGPT models', 'bookalia' ), 'https://openai.com/policies/privacy-policy/' ),
			array( 'xAI (SpaceX Super Intelligence)', __( 'the AI assistant if we picked Grok', 'bookalia' ), 'https://spacexsi.com/legal/privacy-policy' ),
			array( 'ByteDance (BytePlus or Volcano Engine)', __( 'the AI assistant if we picked Doubao', 'bookalia' ), 'https://docs.byteplus.com/en/legal/docs/privacy-policy' ),
			array( 'WordPress AI', __( 'the AI assistant if we picked the AI provider set up in WordPress. That provider\'s privacy policy applies', 'bookalia' ), 'https://wordpress.org/about/privacy/' ),
			array( 'GeoNames', __( 'address suggestions and time zones, with only the part of the address typed', 'bookalia' ), 'https://www.geonames.org/about.html' ),
			array( 'Pwned Passwords', __( 'the leaked password check. It only gets the first 5 characters of a hash, never your password', 'bookalia' ), 'https://haveibeenpwned.com/Privacy' ),
			array( 'Apple, Google, Mozilla, Microsoft', __( 'app notifications and reminders, through your own browser', 'bookalia' ), 'https://www.apple.com/legal/privacy/' ),
			array( 'Bookalia (getbookalia.com)', __( 'only to connect our Google Calendar the easy way', 'bookalia' ), 'https://getbookalia.com/privacy/' ),
			array( 'Bookalia support (getbookalia.com)', __( 'only when we send a support message, with what we chose to send', 'bookalia' ), 'https://getbookalia.com/privacy/' ),
		);
		$list     = '';
		foreach ( $services as $service ) {
			$list .= '<li>' . esc_html( $service[0] . ': ' . $service[1] ) . ' (<a href="' . esc_url( $service[2] ) . '">' . esc_html__( 'privacy policy', 'bookalia' ) . '</a>)</li>';
		}
		$html  = '<p>' . implode( '</p><p>', array_map( 'esc_html', $parts ) ) . '</p>';
		$html .= '<p>' . esc_html__( 'Outside services we may use, and what for. Remove the ones this site does not use:', 'bookalia' ) . '</p><ul>' . $list . '</ul>';
		$html .= '<p>' . esc_html__( 'Each one only gets what it needs for that job, and only after we turned it on.', 'bookalia' ) . '</p>';
		wp_add_privacy_policy_content( 'Bookalia', wp_kses_post( $html ) );
	}

	/**
	 * Run the clean up every day while it is on, and stop it when it is off.
	 *
	 * @return void
	 */
	public static function plan_cleanup(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$planned = as_has_scheduled_action( self::CLEANUP_HOOK, array(), 'bookalia' );
		if ( PrivacySettings::months() > 0 && ! $planned ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::CLEANUP_HOOK, array(), 'bookalia' );
		} elseif ( 0 === PrivacySettings::months() && $planned && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CLEANUP_HOOK, array(), 'bookalia' );
		}
	}

	/**
	 * Customers whose details are due to be deleted: made before the cut off, with no
	 * booking that ends after it, and not deleted yet.
	 *
	 * @param int $months Months.
	 * @param int $limit  Most rows.
	 * @return int[]
	 */
	public static function due( int $months, int $limit = self::BATCH ): array {
		global $wpdb;
		if ( $months <= 0 ) {
			return array();
		}
		$cut = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $months . ' months' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A batch read for the clean up.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT c.id FROM %i c WHERE ( c.email <> '' OR c.phone <> '' ) AND c.created_at < %s AND NOT EXISTS ( SELECT 1 FROM %i b WHERE b.customer_id = c.id AND b.end_utc >= %s ) ORDER BY c.id ASC LIMIT %d",
				Schema::table( 'customers' ),
				$cut,
				Schema::table( 'bookings' ),
				$cut,
				$limit
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Delete the details of customers who stopped booking. Runs again when there are more.
	 *
	 * @return int How many were deleted.
	 */
	public static function cleanup(): int {
		$ids = self::due( PrivacySettings::months() );
		foreach ( $ids as $id ) {
			PortalController::erase( $id );
		}
		if ( self::BATCH === count( $ids ) && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::CLEANUP_HOOK, array(), 'bookalia' );
		}
		return count( $ids );
	}
}
