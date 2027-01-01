<?php
/**
 * The mailer for an email that Gmail already sent.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || exit;

/**
 * Takes the place of wp_mail's mailer for one email, after Gmail::deliver() sent it with the
 * Gmail API, so WordPress does not send it a second time. WordPress may keep this object for
 * its next email: that one goes out the normal way, as with its own mailer. Only used inside
 * phpmailer_init, when WordPress has loaded PHPMailer itself.
 */
final class GmailMailer extends PHPMailer {

	/**
	 * Whether the current email went out already.
	 *
	 * @var bool
	 */
	private bool $sent = true;

	/**
	 * Say yes once for the email that Gmail sent. Any later email goes out the normal way.
	 *
	 * @return bool
	 */
	public function send() {
		if ( $this->sent ) {
			$this->sent = false;
			return true;
		}
		return parent::send();
	}
}
