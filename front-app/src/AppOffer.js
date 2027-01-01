/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "Install the app" card after booking and in the account page: install the business's app
 * (Android and desktop Chrome), or the Add to Home Screen steps on iPhone, plus "Turn on
 * reminders" for app notifications. Hidden inside the installed app once reminders are on.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { text } from './texts';
import { front } from './util';
import { term } from './term';
import { installOffer, onInstallOffer, isStandalone, isIOS, pushSupported, linkManifest, remindersOnHere, turnOnReminders, turnOffReminders } from './app';

const ShareIcon = () => (
	<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
		<path d="M12 3v12M7 8l5-5 5 5" />
		<path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" />
	</svg>
);
const AddIcon = () => (
	<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
		<rect x="3" y="3" width="18" height="18" rx="4" />
		<path d="M12 8v8M8 12h8" />
	</svg>
);

/**
 * @param {Object} props     Props.
 * @param {Object} props.who { id, token } of the booking, or empty in the account page.
 */
export default function AppOffer( { who } ) {
	const app = front().app || {};
	const [ offer, setOffer ] = useState( installOffer() );
	const [ on, setOn ] = useState( remindersOnHere() );
	const [ busy, setBusy ] = useState( false );
	const [ note, setNote ] = useState( '' );
	const box = useRef( null );
	useEffect( () => {
		linkManifest();
		// Opened from the chat's "Install the app" button.
		if ( '#bookalia-app' === window.location.hash && box.current ) {
			box.current.scrollIntoView( { block: 'center' } );
		}
		return onInstallOffer( setOffer );
	}, [] );
	if ( ! app.manifest ) {
		return null;
	}
	const standalone = isStandalone();
	const ios = isIOS();
	// iPhone only allows notifications inside the app on the home screen.
	// Without a booking link (account page, booking link page) reminders need a signed in customer.
	const known = !! ( ( who && who.id ) || front().signedIn );
	const canRemind = !! ( known && app.reminders && app.key && pushSupported() && ( ! ios || standalone ) && 'denied' !== window.Notification.permission );
	const showInstall = ! standalone && ( !! offer || ios );
	if ( ! showInstall && ! canRemind ) {
		return null;
	}
	if ( standalone && on ) {
		return null;
	}
	const install = () => {
		if ( offer ) {
			offer.prompt();
			offer.userChoice.finally( () => setOffer( null ) );
		}
	};
	const remind = () => {
		setBusy( true );
		setNote( '' );
		( on ? turnOffReminders() : turnOnReminders( who ) )
			.then( () => setOn( ! on ) )
			.catch( ( e ) =>
				setNote(
					'blocked' === e.code
						? text( 'app.blocked', __( 'Notifications are blocked. Allow them for this site in your phone settings, then try again.', 'bookalia' ) )
						: e.message
				)
			)
			.finally( () => setBusy( false ) );
	};
	return (
		<div className="bkf-offer bkf-app" data-app-offer ref={ box } id="bookalia-app">
			<b>{ showInstall ? text( 'app.title', __( 'Get the app', 'bookalia' ) ) : text( 'app.reminders_title', __( 'Get reminders on this phone', 'bookalia' ) ) }</b>
			<span className="muted">
				{ showInstall
					? sprintf( text( 'app.why', /* translators: %s: business word for bookings. */ __( 'Add us to your home screen. Open your %s in one tap and get reminders before each visit.', 'bookalia' ) ), term( 'booking', 'plural' ) )
					: text( 'app.reminders_why', __( 'We send a reminder the day before and shortly before your visit. You can turn it off any time.', 'bookalia' ) ) }
			</span>
			{ showInstall && offer && (
				<div className="bkf-act" data-app-install>
					<button type="button" className="bkf-btn pri" onClick={ install }>
						{ text( 'app.install', __( 'Install the app', 'bookalia' ) ) }
					</button>
				</div>
			) }
			{ showInstall && ! offer && ios && (
				<ol className="bkf-app-steps" data-app-install>
					<li>
						<ShareIcon />
						<span>{ text( 'app.ios_share', __( 'Tap Share at the bottom of Safari.', 'bookalia' ) ) }</span>
					</li>
					<li>
						<AddIcon />
						<span>{ text( 'app.ios_add', __( 'Tap Add to Home Screen, then Add.', 'bookalia' ) ) }</span>
					</li>
					{ app.reminders && (
						<li>
							<span className="bkf-app-n" aria-hidden="true">
								3
							</span>
							<span>{ text( 'app.ios_open', __( 'Open the app from your home screen to turn on reminders.', 'bookalia' ) ) }</span>
						</li>
					) }
				</ol>
			) }
			{ canRemind && (
				<Fragment>
					{ on && (
						<span className="bkf-app-on" role="status">
							{ text( 'app.reminders_on', __( 'Reminders are on for this phone.', 'bookalia' ) ) }
						</span>
					) }
					<div className="bkf-act">
						<button type="button" className={ 'bkf-btn' + ( on || showInstall ? '' : ' pri' ) } onClick={ remind } disabled={ busy } data-app-remind>
							{ on ? text( 'app.reminders_off', __( 'Turn off reminders', 'bookalia' ) ) : text( 'app.reminders', __( 'Turn on reminders', 'bookalia' ) ) }
						</button>
					</div>
				</Fragment>
			) }
			{ note && (
				<div className="bkf-err" role="alert">
					{ note }
				</div>
			) }
		</div>
	);
}
