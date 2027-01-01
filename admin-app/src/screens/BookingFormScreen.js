/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customize, Booking form and portal: what customers see, with the real page in a phone
 * frame next to the switches. Saving reloads the phone.
 */
import {
	createElement,
	Fragment,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { term } from '../term';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import PopupSettings from './PopupSettings';
import FormOptions from './FormOptions';
import StepTexts from './StepTexts';
import SiteLookSettings from './SiteLookSettings';
import ShareButton from './bookings/ShareLink';

const TABS = () => [
	[ 'form', sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), term( 'booking', 'singular', true ) ), 'book', '[bookalia_form]' ],
	[
		'portal',
		sprintf( /* translators: %s: business word, like service or client. */ __( '%s portal', 'bookalia' ), term( 'customer', 'singular', true ) ),
		'my-account',
		'[bookalia_portal]',
	],
	[ 'button', __( 'Book button', 'bookalia' ), '', '' ],
	[ 'look', __( 'Look', 'bookalia' ), 'book', '' ],
];

const OPTIONS = () => ( {
	form: [
		[
			'show_prices',
			__( 'Show prices', 'bookalia' ),
			__(
				'Prices on each card. The total still shows before they book.',
				'bookalia'
			),
		],
		[
			'show_extras',
			sprintfTerm( /* translators: %s: business word, like service or client. */ __( 'Offer %s extras', 'bookalia' ), 'service' ),
			sprintf( /* translators: %s: business word, like service or client. */ __( 'Let %s add extras to what they book.', 'bookalia' ), term( 'customer', 'plural' ) ),
		],
	],
	portal: [
		[
			'portal_move',
			sprintf( /* translators: %s: business word, like service or client. */ __( '%s can reschedule', 'bookalia' ), term( 'customer', 'plural', true ) ),
			__(
				'From their account and the link in their emails, inside your booking rules.',
				'bookalia'
			),
		],
		[
			'portal_cancel',
			sprintf( /* translators: %s: business word, like service or client. */ __( '%s can cancel', 'bookalia' ), term( 'customer', 'plural', true ) ),
			__(
				'From their account and the link in their emails, inside your booking rules.',
				'bookalia'
			),
		],
		[
			'portal_invoices',
			__( 'Show invoices', 'bookalia' ),
			__( 'A download button for each visit and payment.', 'bookalia' ),
		],
		[
			'portal_pay_online',
			__( 'Pay online from their account', 'bookalia' ),
			__( 'A Pay online button for any money still owed. Needs an online payment set up in Payments.', 'bookalia' ),
		],
		[
			'portal_pay_shop',
			__( 'Pay the rest at the shop', 'bookalia' ),
			__( 'Tells them they can also pay what is left when they come in.', 'bookalia' ),
		],
	],
} );

// "Offer service extras" with the business word.
function sprintfTerm( text, word ) {
	return text.replace( '%s', term( word ) );
}

function FormTab( { tab, now, form, toggle, save, copy, flash, reload } ) {
	return (
		<Fragment>
			<div>
				<h2 className="h2" style={ { fontSize: 20 } }>
					{ now[ 1 ] }
				</h2>
				<p className="muted" style={ { margin: '4px 0 0' } }>
					{ 'form' === tab
						? __(
								'Choose what customers see when they book. The phone shows the real page.',
								'bookalia'
							)
						: __(
								'Where customers see, move and cancel their bookings.',
								'bookalia'
							) }
				</p>
			</div>
			<div className="ilist">
				{ OPTIONS()[ tab ].map( ( o ) => (
					<div key={ o[ 0 ] } className="irow">
						<div className="g">
							<div className="il">{ o[ 1 ] }</div>
							<div className="ihelp">{ o[ 2 ] }</div>
						</div>
						<SwitchEnd
							on={ false !== form[ o[ 0 ] ] }
							onClick={ () => toggle( o[ 0 ] ) }
							label={ o[ 1 ] }
						/>
					</div>
				) ) }
			</div>
			{ 'form' === tab && <FormOptions form={ form } save={ save } /> }
			{ 'form' === tab && <StepTexts form={ form } flash={ flash } onSaved={ reload } /> }
			<div
				className="inset"
				style={ {
					padding: 14,
					display: 'flex',
					gap: 10,
					alignItems: 'center',
					flexWrap: 'wrap',
				} }
			>
				<div className="g" style={ { flex: '1 1 180px' } }>
					<div className="il">
						{ __( 'Copy this on to any page', 'bookalia' ) }
					</div>
					<code>{ now[ 3 ] }</code>
				</div>
				<button type="button" className="btn sm" onClick={ copy }>
					{ __( 'Copy', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

export default function BookingFormScreen( { flash } ) {
	const saved = useLoad( 'settings/form' );
	const pages = useLoad( 'pages' );
	const [ tab, setTab ] = useState( 'form' );
	const [ form, setForm ] = useState( null );
	const [ stamp, setStamp ] = useState( 0 );
	// Look tab: which part's colours are open, the booking form or the account panel.
	const [ lookPart, setLookPart ] = useState( 'form' );
	const frame = useRef( null );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? (
			<LoadError message={ saved.error } retry={ saved.reload } />
		) : (
			<Loading />
		);
	}
	const now = TABS().find( ( t ) => t[ 0 ] === tab );
	const rows = ( pages.data && pages.data.items ) || [];
	const pageKey = 'look' === tab && 'portal' === lookPart ? 'my-account' : now[ 2 ];
	const page = rows.find( ( p ) => p.key === pageKey );
	// The Book button tab shows the home page with the floating button.
	const url =
		'button' === tab
			? form.home_url || ''
			: page && 'published' === page.status
				? page.url
				: '';
	const preview = 'button' === tab ? 'float' : '1';

	// Save some settings at once and reload the phone.
	const save = ( patch ) => {
		setForm( Object.assign( {}, form, patch ) );
		api( 'settings/form', {
			method: 'PUT',
			data: patch,
		} )
			.then( ( fresh ) => {
				setForm( fresh );
				setStamp( stamp + 1 );
				flash( __( 'Saved', 'bookalia' ) );
			} )
			.catch( ( e ) => {
				setForm( form );
				const fields = e.fields ? Object.values( e.fields ) : [];
				flash( fields.length ? fields[ 0 ] : e.message );
			} );
	};
	const toggle = ( key ) => save( { [ key ]: false === form[ key ] } );
	const copy = () => {
		const done = () => flash( __( 'Shortcode copied', 'bookalia' ) );
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard
				.writeText( now[ 3 ] )
				.then( done )
				.catch( () => flash( now[ 3 ] ) );
		} else {
			flash( now[ 3 ] );
		}
	};

	return (
		<div className="bfgrid">
			<section
				className="card glass"
				style={ { display: 'flex', flexDirection: 'column', gap: 16 } }
			>
				<div
					className="seg"
					role="group"
					aria-label={ __( 'What to change', 'bookalia' ) }
				>
					{ TABS().map( ( t ) => (
						<button
							key={ t[ 0 ] }
							type="button"
							className={ 'sb' + ( tab === t[ 0 ] ? ' on' : '' ) }
							aria-pressed={ tab === t[ 0 ] }
							onClick={ () => setTab( t[ 0 ] ) }
						>
							{ t[ 1 ] }
						</button>
					) ) }
				</div>
				{ 'look' === tab && (
					<SiteLookSettings
						flash={ flash }
						frame={ frame }
						part={ lookPart }
						setPart={ setLookPart }
						onSaved={ () => setStamp( stamp + 1 ) }
					/>
				) }
				{ 'look' === tab ? null : 'button' === tab ? (
					<PopupSettings
						form={ form }
						setForm={ setForm }
						flash={ flash }
						onSaved={ () => setStamp( stamp + 1 ) }
					/>
				) : (
					<FormTab
						tab={ tab }
						now={ now }
						form={ form }
						toggle={ toggle }
						save={ save }
						copy={ copy }
						flash={ flash }
						reload={ () => setStamp( ( n ) => n + 1 ) }
					/>
				) }
				<div>
					<ShareButton flash={ flash } />
				</div>
			</section>
			<div className="bfphone-wrap">
				<div className="bfphone">
					{ url ? (
						<iframe
							ref={ frame }
							key={ tab + stamp + ( 'look' === tab ? lookPart : '' ) }
							title={ __( 'Preview on a phone', 'bookalia' ) }
							src={
								url +
								( url.indexOf( '?' ) >= 0 ? '&' : '?' ) +
								'bookalia_preview=' +
								preview
							}
							loading="lazy"
						></iframe>
					) : (
						<div className="bfphone-empty muted">
							{ pages.loading
								? __( 'Loading…', 'bookalia' )
								: __(
										'This page is missing. Make it again in Website pages.',
										'bookalia'
									) }
						</div>
					) }
				</div>
				{ url && (
					<a
						className="btn sm gh"
						href={ url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'Open the page', 'bookalia' ) }
					</a>
				) }
			</div>
		</div>
	);
}
