/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Spoken guide for each setup step, with subtitles.
 *
 * The voice is the browser's own (Web Speech API), so nothing is sent to an outside
 * server by Bookalia and it speaks the language the site is set to. When the device has
 * no voice for that language, the subtitles still play on their own.
 */
import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { pickVoice, lineLang } from './voice';

/**
 * Guide text per step id. Every line is one subtitle.
 *
 * @param {string} id Step id.
 * @return {string[]} Lines.
 */
export function guideLines( id ) {
	const lines = {
		language: [
			__( 'Welcome to Bookalia. I will guide you through every step.', 'bookalia' ),
			__( 'First, pick the language for your dashboard and your website.', 'bookalia' ),
			__( 'Then press the button at the bottom to go on.', 'bookalia' ),
		],
		type: [
			__( 'Now pick the kind of business you run.', 'bookalia' ),
			__( 'Bookalia then uses words and settings that fit your work.', 'bookalia' ),
			__( 'You can change it later, or skip this step.', 'bookalia' ),
		],
		start: [
			__( 'How do you want to start?', 'bookalia' ),
			__( 'Pick step by step to fill in your details now. I will help on every screen.', 'bookalia' ),
			__( 'Pick demo data to look around with samples first. You can remove it any time.', 'bookalia' ),
			__( 'Or skip setup and do it later from the Help menu.', 'bookalia' ),
		],
		business: [
			__( 'Tell us about your business.', 'bookalia' ),
			__( 'Type the name people know you by, and an email where you want to get messages.', 'bookalia' ),
			__( 'Add your address, so people can find you. The phone number is optional.', 'bookalia' ),
			__( 'Check the time zone and the currency. Times and prices follow them.', 'bookalia' ),
		],
		hours: [
			__( 'Now set your opening hours.', 'bookalia' ),
			__( 'Tap the days you are open, then pick the opening and closing time.', 'bookalia' ),
			__( 'People can only book inside these hours. Add a break, like lunch, if you take one. Days off come later in My hours.', 'bookalia' ),
		],
		rules: [
			__( 'Now three booking rules.', 'bookalia' ),
			__( 'Pick how soon before the start people can still book, and how far ahead they can book.', 'bookalia' ),
			__( 'Then pick until when people can move or cancel online. You can change all of this later.', 'bookalia' ),
		],
		features: [
			__( 'Now turn on what you want to use.', 'bookalia' ),
			sprintf( /* translators: %s: business word, like bookings. */ __( 'Email reminders help people remember. Accounts let people manage their own %s.', 'bookalia' ), term( 'booking', 'plural' ) ),
			sprintf( /* translators: %s: business word, like bookings. */ __( 'Google Calendar shows your %s in your own calendar. You connect it after setup.', 'bookalia' ), term( 'booking', 'plural' ) ),
		],
		services: [
			/* translators: %s: the business word for services, for example services or classes. */
			sprintf( __( 'Add the %s people can book with you.', 'bookalia' ), term( 'service', 'plural' ) ),
			__( 'Type a name, how long it takes in minutes, and the price.', 'bookalia' ),
			__( 'Add as many rows as you like. You can add extras and more details later.', 'bookalia' ),
		],
		payment: [
			__( 'Choose how people pay.', 'bookalia' ),
			__( 'Pay at the shop is on, so people pay when they come.', 'bookalia' ),
			__( 'To take card payments online, connect Stripe or PayPal later in Settings, Payments.', 'bookalia' ),
		],
		look: [
			__( 'Make Bookalia yours.', 'bookalia' ),
			sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick your colour and add your logo. The preview shows how your %s page looks.', 'bookalia' ), term( 'booking' ) ),
			__( 'Choose light or dark mode for your dashboard. You can change all of this in Settings, Look.', 'bookalia' ),
		],
		done: [
			__( 'You are ready.', 'bookalia' ),
			sprintf( /* translators: %s: business word, like service or client. */ __( 'Your website pages are made, and your %s page is live.', 'bookalia' ), term( 'booking' ) ),
			__( 'Try your booking page, and send yourself a test email to check that emails arrive.', 'bookalia' ),
			__( 'A few next steps are listed. Tap one to go there, or go to your dashboard.', 'bookalia' ),
		],
	};
	return lines[ id ] || [];
}

const speech = () => ( 'undefined' !== typeof window && window.speechSynthesis && window.SpeechSynthesisUtterance ? window.speechSynthesis : null );

/**
 * Play button and subtitles for one step.
 *
 * @param {Object}   props       Props.
 * @param {string}   props.step  Step id.
 * @param {string[]} props.extra Lines for a step an add-on gave.
 * @return {Element} Guide.
 */
export default function Guide( { step, extra } ) {
	const [ line, setLine ] = useState( -1 );
	const run = useRef( 0 );
	const timer = useRef( 0 );
	const lines = extra && extra.length ? extra : guideLines( step );
	const lang = ( ( ( window.bookaliaAdmin && window.bookaliaAdmin.lang ) || document.documentElement.lang ) || 'en' ).replace( '_', '-' );

	const stop = () => {
		run.current++;
		window.clearTimeout( timer.current );
		const s = speech();
		if ( s ) {
			s.cancel();
		}
		setLine( -1 );
	};

	// A new step stops the old guide.
	useEffect( () => stop, [ step ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const play = () => {
		stop();
		const id = run.current;
		const s = speech();
		const say = ( i ) => {
			if ( id !== run.current ) {
				return;
			}
			if ( i >= lines.length ) {
				setLine( -1 );
				return;
			}
			setLine( i );
			// A short breath between lines, like a person would take.
			const nextLine = () => {
				timer.current = window.setTimeout( () => say( i + 1 ), 450 );
			};
			const voice = pickVoice( lineLang( lines[ i ], lang ) );
			if ( s && voice ) {
				const u = new window.SpeechSynthesisUtterance( lines[ i ] );
				u.voice = voice;
				u.lang = voice.lang;
				// A little slower and warmer than the default, which sounds rushed.
				u.rate = 0.93;
				u.pitch = 1.04;
				u.onend = nextLine;
				u.onerror = nextLine;
				s.speak( u );
			} else {
				// No voice for this language: show each subtitle long enough to read.
				timer.current = window.setTimeout( nextLine, Math.max( 2600, lines[ i ].length * 65 ) );
			}
		};
		say( 0 );
	};

	if ( ! lines.length ) {
		return null;
	}
	const playing = line >= 0;
	return (
		<div className="wzguide">
			<button type="button" className={ 'wzplay' + ( playing ? ' on' : '' ) } onClick={ playing ? stop : play } aria-pressed={ playing }>
				<span className="wzplayi" aria-hidden="true">
					{ playing ? (
						<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
							<rect x="6" y="5" width="4" height="14" rx="1"></rect>
							<rect x="14" y="5" width="4" height="14" rx="1"></rect>
						</svg>
					) : (
						<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
							<path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"></path>
						</svg>
					) }
				</span>
				{ playing ? __( 'Stop guide', 'bookalia' ) : __( 'Play guide', 'bookalia' ) }
				{ playing && (
					<span className="wzwave" aria-hidden="true">
						<i></i>
						<i></i>
						<i></i>
					</span>
				) }
			</button>
			{ playing && (
				<p className="wzsub" aria-live="polite" key={ line }>
					{ lines[ line ] }
				</p>
			) }
		</div>
	);
}
