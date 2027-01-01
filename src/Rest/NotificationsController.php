<?php
/**
 * REST routes for the Notifications page.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Notifications\EmailSettings;
use Bookalia\Notifications\Mailer;
use Bookalia\Notifications\Templates;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the Settings capability area. An add-on with its own messages area can move it (area()).
 * Changing a message needs Capabilities::can_share_bookings() too: a message can hold customer
 * details, codes and private links, and its copy addresses and pictures decide who gets them.
 */
final class NotificationsController extends Controller {

	/**
	 * The capability area of the Notifications page.
	 *
	 * @return string
	 */
	private static function area(): string {
		/**
		 * Filters the capability area of the Notifications page, for example to put it with
		 * an add-on's messages screens. Must be one of Capabilities::areas().
		 *
		 * @param string $area Area key.
		 */
		$area = (string) apply_filters( 'bookalia_notifications_area', 'settings' );
		return in_array( $area, Capabilities::areas(), true ) ? $area : 'settings';
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/notifications/log',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'log' ),
				// Each line tells what happened to a booking, so it is for people who may see all bookings.
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'view' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ) && \Bookalia\Core\Visible::everything(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/(?P<event>[a-z0-9_]+)/(?P<who>customer|staff|admin)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'reset_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'preview' ),
					// Read only: draws a preview of the email, saves nothing. POST because the draft can be long.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/daily-settings',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_daily' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/custom',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_custom' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/custom/(?P<key>c[0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_custom' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_custom' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/emails',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					// The callback also asks for the right to change how emails are sent and the review link.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/emails/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test_sending' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/gmail',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'gmail' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/gmail/save',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'gmail_save' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && EmailSettings::may_change_sending(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/gmail/connect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'gmail_connect' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && EmailSettings::may_change_sending(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/gmail/disconnect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'gmail_disconnect' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && EmailSettings::may_change_sending(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( self::area(), 'edit' ) ),
				),
			)
		);
	}

	/**
	 * Send with Gmail: state for the screen.
	 *
	 * @return \WP_REST_Response
	 */
	public function gmail() {
		return self::item_response( \Bookalia\Notifications\Gmail::status() );
	}

	/**
	 * Save the Gmail client and switch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function gmail_save( \WP_REST_Request $request ) {
		if ( ! EmailSettings::may_change_sending() ) {
			return self::no_sending_setup();
		}
		$errors = \Bookalia\Notifications\Gmail::save( (array) $request->get_json_params() );
		return $errors ? self::invalid( $errors ) : $this->gmail();
	}

	/**
	 * The Google sign in address.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function gmail_connect() {
		if ( ! EmailSettings::may_change_sending() ) {
			return self::no_sending_setup();
		}
		$url = \Bookalia\Notifications\Gmail::auth_url();
		return is_wp_error( $url ) ? $url : self::item_response( array( 'url' => $url ) );
	}

	/**
	 * Stop sending with Gmail.
	 *
	 * @return \WP_REST_Response
	 */
	public function gmail_disconnect() {
		if ( ! EmailSettings::may_change_sending() ) {
			return self::no_sending_setup();
		}
		\Bookalia\Notifications\Gmail::disconnect();
		return $this->gmail();
	}

	/**
	 * Every message, and the placeholders.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_items() {
		$groups = array();
		foreach ( Templates::placeholders() as $name => $keys ) {
			$groups[] = array(
				'name'  => $name,
				'items' => $keys,
			);
		}
		return self::item_response(
			array(
				'items'        => Templates::all(),
				'placeholders' => $groups,
				'daily'        => \Bookalia\Notifications\DailySchedule::settings(),
			)
		);
	}

	/**
	 * Save one message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$event  = self::str( $request['event'] );
		$who    = self::str( $request['who'] );
		$errors = Templates::save( $event, $who, (array) $request->get_params() );
		if ( $errors ) {
			return isset( $errors['event'] ) ? self::not_found( $errors['event'] ) : self::invalid( $errors );
		}
		return self::item_response( Templates::get( $event, $who ) );
	}

	/**
	 * Send a test with sample details. The email goes to the address typed in the screen
	 * (the logged in user's email by default). Without a subject and body, the saved message
	 * for that event and audience is sent, so any tab can be tested from one screen.
	 *
	 * @param WP_REST_Request $request Request with audience, email, and event or subject and body.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function test( WP_REST_Request $request ) {
		$audience = sanitize_key( self::str( $request->get_param( 'audience' ) ) );
		$audience = in_array( $audience, array( 'customer', 'staff', 'admin' ), true ) ? $audience : 'customer';
		$email    = trim( self::str( $request->get_param( 'email' ) ) );
		if ( '' === $email ) {
			$user  = wp_get_current_user();
			$email = $user ? (string) $user->user_email : '';
		}
		$email = sanitize_email( $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return self::invalid( array( 'email' => __( 'Write a valid email address', 'bookalia' ) ) );
		}
		$slow = self::test_limit();
		if ( $slow ) {
			return $slow;
		}
		$event   = sanitize_key( self::str( $request->get_param( 'event' ) ) );
		$subject = $request->get_param( 'subject' );
		$body    = $request->get_param( 'body' );
		if ( null === $subject && null === $body && '' !== $event ) {
			$events = Templates::events();
			if ( ! isset( $events[ $event ] ) || ! in_array( $audience, (array) $events[ $event ]['who'], true ) ) {
				return self::invalid( array( 'audience' => __( 'This message is not sent to them', 'bookalia' ) ) );
			}
			$saved   = Templates::get( $event, $audience );
			$subject = (string) ( $saved['subject'] ?? '' );
			$body    = (string) ( $saved['body'] ?? '' );
		} elseif ( ! Capabilities::can_share_bookings() ) {
			// Text that is not saved goes to other people only from someone who may change the messages.
			$email = (string) wp_get_current_user()->user_email;
		}
		$sent = Mailer::send(
			$email,
			array(
				'subject' => sanitize_text_field( self::str( $subject ) ),
				'body'    => Templates::clean_body( self::str( $body ) ),
				'cc'      => '',
				'ics'     => false,
			),
			Mailer::sample()
		);
		if ( ! $sent ) {
			return new WP_Error( 'bookalia_mail_failed', __( 'The test email could not be sent. Check that your site can send email.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return self::item_response(
			array(
				'sent'     => true,
				'to'       => $email,
				'audience' => $audience,
			)
		);
	}

	/**
	 * Put one message back to the default.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function reset_item( WP_REST_Request $request ) {
		Templates::reset( self::str( $request['event'] ), self::str( $request['who'] ) );
		return self::item_response( Templates::get( self::str( $request['event'] ), self::str( $request['who'] ) ) );
	}

	/**
	 * The email as it will look, with sample details.
	 *
	 * @param WP_REST_Request $request Request with subject and body.
	 * @return \WP_REST_Response
	 */
	public function preview( WP_REST_Request $request ) {
		$values  = Mailer::sample();
		$subject = Mailer::fill( sanitize_text_field( self::str( $request->get_param( 'subject' ) ) ), $values, false );
		$body    = Mailer::fill( Templates::clean_body( self::str( $request->get_param( 'body' ) ) ), $values, true );
		return self::item_response(
			array(
				'subject' => $subject,
				'html'    => Mailer::layout( $body, $subject ),
			)
		);
	}

	/**
	 * Save the daily schedule settings: send time, which days, cancelled bookings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function save_daily( WP_REST_Request $request ) {
		$errors = \Bookalia\Notifications\DailySchedule::save_settings( (array) $request->get_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( \Bookalia\Notifications\DailySchedule::settings() );
	}

	/**
	 * Add or change one of the owner's own messages.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function save_custom( WP_REST_Request $request ) {
		$result = Templates::save_custom( \Bookalia\Support\HookInput::raw( $request['key'] ?? '' ), (array) $request->get_params() );
		if ( isset( $result['errors'] ) ) {
			return self::invalid( $result['errors'] );
		}
		return self::item_response( $result, empty( $request['key'] ) ? 201 : 200 );
	}

	/**
	 * Remove one of the owner's own messages.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_custom( WP_REST_Request $request ) {
		if ( ! Templates::delete_custom( self::str( $request['key'] ) ) ) {
			return self::not_found( __( 'Pick a message from the list', 'bookalia' ) );
		}
		return self::item_response( array( 'deleted' => true ) );
	}

	/**
	 * Email look and sending settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return self::item_response( EmailSettings::for_admin() );
	}

	/**
	 * The answer when someone who is not a site admin tries to change how emails are sent.
	 *
	 * @return WP_Error
	 */
	public static function no_sending_setup(): WP_Error {
		return new WP_Error( 'bookalia_forbidden', __( 'Only a site admin can change how emails are sent.', 'bookalia' ), array( 'status' => 403 ) );
	}

	/**
	 * Save the email settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$params = (array) $request->get_params();
		if ( ! EmailSettings::may_change_sending() && EmailSettings::changes_sending( $params ) ) {
			return self::no_sending_setup();
		}
		// These go out in messages to customers, like the messages themselves.
		$shown = array_intersect( array( 'review_link', 'footer' ), array_keys( $params ) );
		if ( $shown && ! Capabilities::can_share_bookings() ) {
			$now  = EmailSettings::all();
			$next = \Bookalia\Core\Plugin::instance()->settings()->sanitize( EmailSettings::MODULE, array_merge( $now, $params ) );
			foreach ( $shown as $field ) {
				if ( (string) ( $now[ $field ] ?? '' ) !== (string) ( $next[ $field ] ?? '' ) ) {
					return self::invalid( array( $field => __( 'You do not have permission to change this', 'bookalia' ) ) );
				}
			}
		}
		$errors = EmailSettings::save( $params );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		return self::item_response( EmailSettings::for_admin() );
	}

	/**
	 * Count a test email. Up to 20 an hour for each person.
	 *
	 * @return WP_Error|null An error when there were too many.
	 */
	private static function test_limit(): ?WP_Error {
		$limit = 'bookalia_test_mail_' . get_current_user_id();
		$sends = (int) get_transient( $limit );
		if ( $sends >= 20 ) {
			return new WP_Error( 'bookalia_slow_down', __( 'You sent many test emails. Try again in an hour.', 'bookalia' ), array( 'status' => 429 ) );
		}
		set_transient( $limit, $sends + 1, HOUR_IN_SECONDS );
		return null;
	}

	/**
	 * Send a test email to check sending.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function test_sending() {
		$user = wp_get_current_user();
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return self::invalid( array( 'email' => __( 'Your WordPress user has no email address', 'bookalia' ) ) );
		}
		$slow = self::test_limit();
		if ( $slow ) {
			return $slow;
		}
		$result = EmailSettings::test( $user->user_email );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::item_response(
			array(
				'sent' => true,
				'to'   => $user->user_email,
			)
		);
	}

	/**
	 * The last messages sent.
	 *
	 * @return \WP_REST_Response
	 */
	public function log() {
		$items = \Bookalia\Notifications\MessageLog::latest();
		// Who got it is only for people who may see customers.
		if ( ! current_user_can( Capabilities::cap( 'customers', 'view' ) ) || ! \Bookalia\Core\Visible::everything() ) {
			$items = array_map(
				static function ( array $row ): array {
					$row['recipient'] = '';
					return $row;
				},
				$items
			);
		}
		return self::list_response( $items, count( $items ), count( $items ) );
	}
}
