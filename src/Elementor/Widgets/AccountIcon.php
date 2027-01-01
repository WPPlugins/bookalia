<?php
/**
 * Account icon widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Account icon.
 */
final class AccountIcon extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-account-icon';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Account icon', 'bookalia' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-user-circle-o';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'account';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function fields(): array {
		return array(
			'text' => array( __( 'Text (optional)', 'bookalia' ), 'text' ),
		);
	}

	/**
	 * Drawn on the server, so the editor shows the real thing.
	 *
	 * @return bool
	 */
	protected function scripted(): bool {
		return false;
	}

	/**
	 * Parts with their own Style section.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array( 'button' );
	}

	/**
	 * No show switches: every part of this screen is needed.
	 *
	 * @return string[]
	 */
	public function toggles(): array {
		return array();
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array( 'account', 'login', 'user', 'icon' );
	}

	/**
	 * What the Style sections change in this widget.
	 *
	 * @return array<string, string>
	 */
	protected function selectors(): array {
		return array(
			'button' => '.bkf-acct',
		);
	}

	/**
	 * A link with an icon: its colours and corners are in the Button section.
	 *
	 * @return string[]
	 */
	protected function looks(): array {
		return array();
	}
}
