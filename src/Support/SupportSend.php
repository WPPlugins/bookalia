<?php
/**
 * Send a message or the support file to Bookalia support (getbookalia.com), only when the site
 * owner presses Send and ticks the box that says what is sent. Nothing runs in the background.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * What is sent: the message, the name and email typed in the form, the site address, the
 * Bookalia, WordPress and PHP versions and, for a support file, the file shown on the screen.
 */
final class SupportSend {

	/**
	 * Kinds of message the form can send.
	 */
	public const KINDS = array( 'feature_request', 'contact', 'feedback', 'beta' );

	/**
	 * Bookalia support's address.
	 *
	 * @return string
	 */
	public static function url(): string {
		/**
		 * Where Bookalia support lives (for test copies).
		 *
		 * @param string $url Base REST address, ending in a slash.
		 */
		return trailingslashit( (string) apply_filters( 'bookalia_support_url', 'https://getbookalia.com/wp-json/bookalia-hq/v1/' ) );
	}

	/**
	 * Versions sent along, so support knows what you run.
	 *
	 * @return array<string, string>
	 */
	public static function versions(): array {
		/**
		 * Versions sent with a message to Bookalia support. Add-ons can add their version.
		 *
		 * @param array $versions Name => version.
		 */
		return (array) apply_filters(
			'bookalia_support_versions',
			array(
				'bookalia' => defined( 'BOOKALIA_VERSION' ) ? BOOKALIA_VERSION : '',
				'wp'       => get_bloginfo( 'version' ),
				'php'      => PHP_VERSION,
			)
		);
	}

	/**
	 * Post JSON to Bookalia support.
	 *
	 * @param string $path Path, like intake.
	 * @param array  $body Body.
	 * @return array|\WP_Error Answer.
	 */
	private static function post( string $path, array $body ) {
		$res = wp_remote_post(
			self::url() . $path,
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 20,
				'headers'    => array( 'Content-Type' => 'application/json' ),
				'body'       => (string) wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'bookalia_support_send', __( 'Could not reach Bookalia support. Please try again, or download the file and email it.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 || ! is_array( $json ) ) {
			$msg = is_array( $json ) && ! empty( $json['message'] ) ? sanitize_text_field( (string) $json['message'] ) : __( 'Bookalia support could not take this. Please try again later.', 'bookalia' );
			return new \WP_Error( 'bookalia_support_send', $msg, array( 'status' => $code >= 400 ? $code : 502 ) );
		}
		return $json;
	}

	/**
	 * Check the form: consent, email, kind.
	 *
	 * @param array $in Form: kind, message, name, email, consent.
	 * @return \WP_Error|null
	 */
	public static function check( array $in ): ?\WP_Error {
		if ( true !== ( $in['consent'] ?? false ) ) {
			return new \WP_Error( 'bookalia_support_consent', __( 'Please tick the box to agree to send this to Bookalia.', 'bookalia' ), array( 'status' => 400 ) );
		}
		if ( ! is_email( (string) ( $in['email'] ?? '' ) ) ) {
			return new \WP_Error( 'bookalia_support_email', __( 'Please type your email so Bookalia can answer you.', 'bookalia' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/**
	 * Send a message (idea, question, feedback or beta sign-up).
	 *
	 * @param array $in kind, message, name, email, consent.
	 * @return array|\WP_Error Answer with ref.
	 */
	public static function message( array $in ) {
		$error = self::check( $in );
		if ( $error ) {
			return $error;
		}
		$kind = in_array( $in['kind'] ?? '', self::KINDS, true ) ? $in['kind'] : 'contact';
		$text = trim( mb_substr( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ), 0, 5000 ) );
		if ( '' === $text && 'beta' !== $kind ) {
			return new \WP_Error( 'bookalia_support_text', __( 'Please write your message first.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$labels = array(
			'feature_request' => __( 'Your idea', 'bookalia' ),
			'contact'         => __( 'Your question', 'bookalia' ),
			'feedback'        => __( 'Your feedback', 'bookalia' ),
			'beta'            => __( 'Anything to add', 'bookalia' ),
		);
		$body   = array(
			'type'     => $kind,
			'consent'  => true,
			'name'     => mb_substr( sanitize_text_field( (string) ( $in['name'] ?? '' ) ), 0, 120 ),
			'email'    => sanitize_email( (string) $in['email'] ),
			'site'     => home_url( '/' ),
			'versions' => self::versions(),
			'fields'   => array( $labels[ $kind ] => $text ),
		);
		/**
		 * Filters the message sent to Bookalia support after the owner presses Send.
		 *
		 * @param array $body Message.
		 */
		return self::post( 'intake', (array) apply_filters( 'bookalia_support_message', $body ) );
	}

	/**
	 * Send the support file.
	 *
	 * @param array $in message, name, email, consent, samples (add sample records), allow (support may use them).
	 * @return array|\WP_Error Answer with ref.
	 */
	public static function file( array $in ) {
		$error = self::check( $in );
		if ( $error ) {
			return $error;
		}
		$samples = ! empty( $in['samples'] );
		$file    = ( new SupportFile() )->build( $samples );
		/** This action is documented in src/Support/SupportFile.php */
		do_action( 'bookalia_support_log', 'support_file_sent', 'Support file sent to Bookalia support' );
		return self::post(
			'intake/support-file',
			array(
				'consent' => true,
				'name'    => mb_substr( sanitize_text_field( (string) ( $in['name'] ?? '' ) ), 0, 120 ),
				'email'   => sanitize_email( (string) $in['email'] ),
				'message' => mb_substr( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ), 0, 5000 ),
				'allow'   => $samples && ! empty( $in['allow'] ),
				'file'    => $file,
			)
		);
	}
}
