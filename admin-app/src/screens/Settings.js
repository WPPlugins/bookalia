/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings: General (Business details, Booking rules) and Scheduling (Custom appointment
 * statuses). The other groups join as their steps are built.
 */
import { FeatureIcon, FeatureGlyph } from '../FeatureIcon';
import { brandOf } from '../brandIcons';
import { moduleIcon } from '../moduleIcons';
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { Icon } from '../icons';
import { tileFor } from '../screens';
import { useLoad, Select, Loading, LoadError } from './parts';
import { toWeek, toRows, weekOk } from './locationHours';
import HoursEditor from './HoursEditor';
import { BookingRules, BookingStatuses } from './BookingSettings';
import { PayAtShop, StripeSettings, PayPalSettings } from './PaymentSettings';
import FormSettings from './FormSettings';
import { EmailDesign, EmailSending } from './EmailSettings';
import { LanguageSettings } from './Language';
import LookSettings from './LookSettings';
import LoginSettings from './LoginSettings';
import PrivacySettings from './PrivacySettings';
import ProfileFields from './ProfileFields';
import TimeGroups from './more/TimeGroups';
import FormatSettings from './more/Formats';
import BookingDefaults from './more/BookingDefaults';
import ListSettings from './more/Lists';
import AlertSettings from './more/Alerts';
import WebsiteSettings from './more/Website';
import BookingLinkSettings from './more/BookingLink';
import DebugLogs from './more/DebugLogs';
import DataTransfer from './more/DataTransfer';
import Help from './more/Help';
import Version from './more/Version';
import { Words, BusinessType } from './Industry';
import { term } from '../term';
import { CalendarSync, PhoneApp, GeoNamesApp } from './AppsSettings';
import { AddressInput, DetectTimezone } from '../geo';
import PushSettings from './PushSettings';

const FIELDS = [ 'business_name', 'address', 'phone', 'email', 'timezone', 'currency', 'week_start' ];

// "AUD, Australian dollar", using the browser's own names when it has them.
const currencyLabel = ( code ) => {
	try {
		const name = new window.Intl.DisplayNames( [ ( ( window.bookaliaAdmin && window.bookaliaAdmin.lang ) || document.documentElement.lang ) || 'en' ], { type: 'currency' } ).of( code );
		return name && name !== code ? code + ', ' + ( /^[A-Z][a-z]/.test( name ) ? name.charAt( 0 ).toLowerCase() + name.slice( 1 ) : name ) : code;
	} catch ( e ) {
		return code;
	}
};

function Row( { id, label, help, error, children } ) {
	return (
		<div className="irow">
			<div className="g">
				<label className="il" htmlFor={ id }>
					{ label }
				</label>
				{ help && <div className="ihelp">{ help }</div> }
				{ error && (
					<div className="err" id={ id + '-err' } style={ { fontSize: 13 } }>
						{ error }
					</div>
				) }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function BusinessDetails( { flash } ) {
	const saved = useLoad( 'settings/general' );
	const choices = useLoad( 'settings/general/choices' );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}

	const set = ( key ) => ( value ) => setForm( Object.assign( {}, form, { [ key ]: value } ) );
	const bind = ( key ) => ( e ) => set( key )( e.target.value );
	const input = ( key, type, ph, auto ) => (
		<input
			id={ 'bd-' + key }
			className="tin"
			type={ type }
			placeholder={ ph }
			value={ form[ key ] || '' }
			onChange={ bind( key ) }
			autoComplete={ auto || 'off' }
			aria-invalid={ !! errors[ key ] }
			aria-describedby={ errors[ key ] ? 'bd-' + key + '-err' : undefined }
			style={ { width: '100%' } }
		/>
	);

	const zones = ( choices.data && choices.data.timezones ) || [ form.timezone ];
	const codes = ( choices.data && choices.data.currencies ) || [ form.currency ];
	const changed = FIELDS.some( ( k ) => String( form[ k ] || '' ) !== String( saved.data[ k ] || '' ) );

	const save = () => {
		const data = {};
		FIELDS.forEach( ( k ) => ( data[ k ] = form[ k ] ) );
		setSaving( true );
		api( 'settings/general', { method: 'POST', data } )
			.then( ( json ) => {
				saved.setData( json );
				setForm( json );
				setErrors( {} );
				flash( __( 'Business details saved', 'bookalia' ) );
			} )
			.catch( ( e ) => {
				setErrors( e.fields || {} );
				flash( e.message );
			} )
			.finally( () => setSaving( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Business', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row id="bd-business_name" label={ __( 'Business name', 'bookalia' ) } error={ errors.business_name }>
					{ input( 'business_name', 'text', __( 'e.g. Kumo Head Spa', 'bookalia' ), 'organization' ) }
				</Row>
				<Row id="bd-address" label={ __( 'Address', 'bookalia' ) } error={ errors.address }>
					<AddressInput id="bd-address" value={ form.address || '' } onChange={ set( 'address' ) } placeholder={ __( 'Street, suburb, postcode', 'bookalia' ) } />
				</Row>
				<Row id="bd-phone" label={ __( 'Phone', 'bookalia' ) } error={ errors.phone }>
					{ input( 'phone', 'tel', __( 'e.g. 02 9000 0000', 'bookalia' ), 'tel' ) }
				</Row>
				<Row id="bd-email" label={ __( 'Email', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s reply to this address.', 'bookalia' ), term( 'customer', 'plural', true ) ) } error={ errors.email }>
					{ input( 'email', 'email', __( 'name@example.com', 'bookalia' ), 'email' ) }
				</Row>
				<Row id="bd-timezone" label={ __( 'Time zone', 'bookalia' ) } error={ errors.timezone }>
					<Select id="bd-timezone" full value={ form.timezone } onChange={ set( 'timezone' ) } opts={ zones.map( ( z ) => [ z, z.replace( /_/g, ' ' ) ] ) } />
					<DetectTimezone address={ form.address } onFound={ set( 'timezone' ) } />
				</Row>
				<Row id="bd-currency" label={ __( 'Currency', 'bookalia' ) } error={ errors.currency }>
					<Select id="bd-currency" full value={ form.currency } onChange={ set( 'currency' ) } opts={ codes.map( ( c ) => [ c, currencyLabel( c ) ] ) } />
				</Row>
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'Week starts on', 'bookalia' ) }</div>
						{ errors.week_start && <div className="err">{ errors.week_start }</div> }
					</div>
					<div className="seg" role="group" aria-label={ __( 'Week starts on', 'bookalia' ) }>
						{ [
							[ 'monday', __( 'Monday', 'bookalia' ) ],
							[ 'sunday', __( 'Sunday', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.week_start === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.week_start === o[ 0 ] } onClick={ () => set( 'week_start' )( o[ 0 ] ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</div>
			</div>
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn dk" onClick={ save } disabled={ saving }>
					{ saving ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
				{ changed && (
					<button
						type="button"
						className="btn gh"
						onClick={ () => {
							setForm( saved.data );
							setErrors( {} );
						} }
					>
						{ __( 'Undo changes', 'bookalia' ) }
					</button>
				) }
			</div>
		</Fragment>
	);
}

/**
 * Opening hours of the business. Customers can only book inside these hours.
 */
function OpeningHours( { flash } ) {
	const saved = useLoad( 'business-location' );
	const [ week, setWeek ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! week ) {
			setWeek( toWeek( saved.data.hours ) );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! week ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}

	const setDay = ( i, p ) => setWeek( week.map( ( d, j ) => ( j === i ? Object.assign( {}, d, p ) : d ) ) );
	const save = () => {
		if ( ! weekOk( week ) ) {
			setError( __( 'Check the opening hours', 'bookalia' ) );
			return;
		}
		setSaving( true );
		api( 'business-location', { method: 'POST', data: { hours: toRows( week ) } } )
			.then( ( json ) => {
				saved.setData( json );
				setError( '' );
				flash( __( 'Opening hours saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Opening hours', 'bookalia' ) }</h3>
			<HoursEditor week={ week } setDay={ setDay } />
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn dk" onClick={ save } disabled={ saving }>
					{ saving ? __( 'Saving...', 'bookalia' ) : __( 'Save opening hours', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

// Settings groups and their sections. Each section: id, name, help, icon and what it shows.
const groups = () => [
	{
		name: __( 'General', 'bookalia' ),
		color: '#5F6079',
		icon: 'gear',
		items: [
			{
				id: 'business',
				name: __( 'Business details', 'bookalia' ),
				help: __( 'Name, address, time zone and currency', 'bookalia' ),
				icon: 'idcard',
				body: ( flash ) => (
					<Fragment>
						<BusinessDetails flash={ flash } />
						<OpeningHours flash={ flash } />
					</Fragment>
				),
			},
			{
				id: 'language',
				name: __( 'Language', 'bookalia' ),
				help: __( 'The language of Bookalia, the website parts and emails', 'bookalia' ),
				icon: 'chat',
				body: ( flash ) => <LanguageSettings flash={ flash } />,
			},
			{
				id: 'type',
				name: __( 'Business type', 'bookalia' ),
				help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Words, rules and questions for your kind of business, and ideas for %s', 'bookalia' ), term( 'service', 'plural' ) ),
				icon: 'brief',
				body: ( flash ) => <BusinessType flash={ flash } />,
			},
			{
				id: 'words',
				name: __( 'Words', 'bookalia' ),
				/* translators: 1: word for staff, 2: word for customers. */
				help: sprintf( __( 'Your own words for %1$s, %2$s and more', 'bookalia' ), term( 'staff', 'plural' ), term( 'customer', 'plural' ) ),
				icon: 'chat',
				body: ( flash ) => <Words flash={ flash } />,
			},
			{
				id: 'rules',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s rules', 'bookalia' ), term( 'booking', 'singular', true ) ),
				help: __( 'How early, how far ahead and how to cancel', 'bookalia' ),
				icon: 'clock',
				body: ( flash ) => <BookingRules flash={ flash } />,
			},
			{
				id: 'form',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), term( 'booking', 'singular', true ) ),
				help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Which steps %s see, and the heading font', 'bookalia' ), term( 'customer', 'plural' ) ),
				icon: 'list',
				body: ( flash ) => <FormSettings flash={ flash } />,
			},
			{
				id: 'link',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s link', 'bookalia' ), term( 'booking', 'singular', true ) ),
				help: __( 'A clean page for Instagram and Google', 'bookalia' ),
				icon: 'link',
				body: ( flash ) => <BookingLinkSettings flash={ flash } />,
			},
			{
				id: 'look',
				name: __( 'Look', 'bookalia' ),
				help: __( 'Brand colour, logo, light or dark, and demo data', 'bookalia' ),
				icon: 'palette',
				body: ( flash ) => <LookSettings flash={ flash } />,
			},
			{
				id: 'formats',
				name: __( 'Formats', 'bookalia' ),
				help: __( 'Phone code, dates, times and prices', 'bookalia' ),
				icon: 'tag',
				body: ( flash ) => <FormatSettings flash={ flash } />,
			},
		],
	},
	{
		name: __( 'Payments', 'bookalia' ),
		color: '#16A34A',
		icon: 'card',
		items: [
			{
				id: 'shop',
				name: __( 'Pay at the shop', 'bookalia' ),
				help: __( 'Book now, pay on the day', 'bookalia' ),
				icon: 'card',
				body: ( flash ) => <PayAtShop flash={ flash } />,
			},
			{
				id: 'stripe',
				name: __( 'Stripe', 'bookalia' ),
				help: __( 'Cards, Apple Pay, Google Pay and more', 'bookalia' ),
				icon: 'card',
				body: ( flash ) => <StripeSettings flash={ flash } />,
			},
			{
				id: 'paypal',
				name: __( 'PayPal', 'bookalia' ),
				help: __( 'PayPal balance and Pay Later', 'bookalia' ),
				icon: 'card',
				body: ( flash ) => <PayPalSettings flash={ flash } />,
			},
		],
	},
	{
		name: __( 'Emails', 'bookalia' ),
		color: '#D97706',
		icon: 'mail',
		items: [
			{
				id: 'emails',
				name: __( 'Email design', 'bookalia' ),
				help: __( 'Logo, name, colours and footer', 'bookalia' ),
				icon: 'mail',
				body: ( flash ) => <EmailDesign flash={ flash } />,
			},
			{
				id: 'sending',
				name: __( 'Email sending', 'bookalia' ),
				help: __( 'Sender and SMTP', 'bookalia' ),
				icon: 'send',
				body: ( flash ) => <EmailSending flash={ flash } />,
			},
		],
	},
	{
		name: term( 'customer', 'plural', true ),
		color: '#8B5CF6',
		icon: 'users',
		items: [
			{
				id: 'login',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s login', 'bookalia' ), term( 'customer', 'singular', true ) ),
				help: __( 'Password, email code or no login', 'bookalia' ),
				icon: 'idcard',
				body: ( flash ) => <LoginSettings flash={ flash } />,
			},
			{
				id: 'profile',
				name: __( 'Profile fields', 'bookalia' ),
				help: __( 'Your own details about each person', 'bookalia' ),
				icon: 'list',
				body: ( flash ) => <ProfileFields flash={ flash } />,
			},
			{
				id: 'privacy',
				name: __( 'Privacy', 'bookalia' ),
				help: __( 'Consent box and deleting old details', 'bookalia' ),
				icon: 'shield',
				body: ( flash ) => <PrivacySettings flash={ flash } />,
			},
		],
	},
	{
		name: __( 'Apps', 'bookalia' ),
		color: '#0EA5E9',
		icon: 'grid',
		items: [
			{
				id: 'calendar',
				name: __( 'Calendar sync', 'bookalia' ),
				help: __( 'Two way sync with Google Calendar', 'bookalia' ),
				icon: 'cal',
				body: ( flash ) => <CalendarSync flash={ flash } />,
			},
			{
				id: 'geonames',
				name: __( 'GeoNames', 'bookalia' ),
				help: __( 'City and postcode suggestions and time zones', 'bookalia' ),
				icon: 'pin',
				body: ( flash ) => <GeoNamesApp flash={ flash } />,
			},
			{
				id: 'phone',
				name: __( 'Phone app', 'bookalia' ),
				help: __( 'Add Bookalia to your home screen', 'bookalia' ),
				icon: 'phone',
				body: () => <PhoneApp />,
			},
			{
				id: 'push',
				name: __( 'Notifications on your devices', 'bookalia' ),
				help: __( 'Alerts on your phone, also when the app is closed', 'bookalia' ),
				icon: 'bell',
				body: ( flash ) => <PushSettings flash={ flash } />,
			},
			{
				id: 'alerts',
				name: __( 'Pop-up alerts', 'bookalia' ),
				help: __( 'Live alerts in the admin, with a sound', 'bookalia' ),
				icon: 'bell',
				body: ( flash ) => <AlertSettings flash={ flash } />,
			},
		],
	},
	{
		name: __( 'Scheduling', 'bookalia' ),
		color: '#2563EB',
		icon: 'cal',
		items: [
			{
				id: 'statuses',
				name: sprintf( /* translators: %s: business word, like booking. */ __( 'Custom %s statuses', 'bookalia' ), term( 'booking' ) ),
				help: __( 'Your own steps like Checked in or Running late', 'bookalia' ),
				icon: 'list',
				body: ( flash ) => <BookingStatuses flash={ flash } />,
			},
			{
				id: 'defaults',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s defaults', 'bookalia' ), term( 'booking', 'singular', true ) ),
				help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Status of new ones and the length of new %s', 'bookalia' ), term( 'service', 'plural' ) ),
				icon: 'check',
				body: ( flash ) => <BookingDefaults flash={ flash } />,
			},
			{
				id: 'times',
				name: sprintf( /* translators: %s: business word, like service or client. */ __( '%s form times', 'bookalia' ), term( 'booking', 'singular', true ) ),
				help: __( 'When morning, afternoon, evening and night start', 'bookalia' ),
				icon: 'clock',
				body: ( flash ) => <TimeGroups flash={ flash } />,
			},
		],
	},
	{
		name: __( 'Advanced', 'bookalia' ),
		color: '#0E7C86',
		icon: 'sliders',
		items: [
			{
				id: 'website',
				name: __( 'Website options', 'bookalia' ),
				help: __( 'Time zone, mobile number and page builders', 'bookalia' ),
				icon: 'grid',
				body: ( flash ) => <WebsiteSettings flash={ flash } />,
			},
			{
				id: 'lists',
				name: __( 'Lists and downloads', 'bookalia' ),
				help: __( 'Rows per page and the CSV separator', 'bookalia' ),
				icon: 'list',
				body: ( flash ) => <ListSettings flash={ flash } />,
			},
			{
				id: 'logs',
				name: __( 'Debug logs', 'bookalia' ),
				help: __( 'Private logs for payments, emails and more', 'bookalia' ),
				icon: 'layers',
				body: ( flash ) => <DebugLogs flash={ flash } />,
			},
			{
				id: 'transfer',
				name: __( 'Import and export', 'bookalia' ),
				help: __( 'Move your Bookalia data in one file', 'bookalia' ),
				icon: 'download',
				body: ( flash ) => <DataTransfer flash={ flash } />,
			},
			{
				id: 'help',
				name: __( 'Help and support', 'bookalia' ),
				help: __( 'Support file, fix files and getting help', 'bookalia' ),
				icon: 'help',
				body: ( flash ) => <Help flash={ flash } />,
			},
			{
				id: 'version',
				name: __( 'Version', 'bookalia' ),
				help: __( 'Installed versions and what is new', 'bookalia' ),
				icon: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2',
				body: ( flash ) => <Version flash={ flash } />,
			},
		],
	},
];

// Every Settings section by name and help, for the search box in the top bar.
export const settingsIndex = () =>
	applyFilters( 'bookalia.admin.settings', groups() ).flatMap( ( g ) => g.items.map( ( i ) => ( { id: i.id, name: i.name, help: i.help || '', group: g.name, icon: i.icon || g.icon } ) ) );

export default function Settings( { flash } ) {
	// An add-on adds its own sections with this filter.
	const all = applyFilters( 'bookalia.admin.settings', groups() );
	// #/settings?s=emails opens that section.
	const [ pick, setPick ] = useState( () => {
		const m = window.location.hash.match( /[?&]s=([a-z_-]+)/ );
		return m ? m[ 1 ] : 'business';
	} );
	// The search box opens a section with #/settings?s=id, also while Settings is open.
	useEffect( () => {
		const onHash = () => {
			const m = window.location.hash.match( /[?&]s=([a-z_-]+)/ );
			if ( m ) {
				setPick( m[ 1 ] );
			}
		};
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] );
	const group = all.find( ( g ) => g.items.some( ( i ) => i.id === pick ) ) || all[ 0 ];
	const section = group.items.find( ( i ) => i.id === pick ) || group.items[ 0 ];
	const tile = tileFor( group.color );

	return (
		<div className="setgrid">
			<nav className="setnav glass" aria-label={ __( 'Settings groups', 'bookalia' ) }>
				{ all.map( ( g ) => {
					const on = g === group;
					return (
						<Fragment key={ g.name }>
							<button type="button" className={ 'grp' + ( on ? ' on' : '' ) } aria-current={ on ? 'true' : undefined } onClick={ () => setPick( g.items[ 0 ].id ) }>
								<span className="tile" style={ tileFor( g.color ) }>
									<Icon d={ g.icon } size={ 16 } width={ 2 } />
								</span>
								<span className="g">
									<b>{ g.name }</b>
									<small>{ sprintf( /* translators: %d: number of sections. */ _n( '%d section', '%d sections', g.items.length, 'bookalia' ), g.items.length ) }</small>
								</span>
							</button>
							{ on && (
								<div className="setsub">
									{ g.items.map( ( i ) => (
										<button key={ i.id } type="button" className={ i.id === section.id ? 'on' : '' } aria-current={ i.id === section.id ? 'true' : undefined } onClick={ () => setPick( i.id ) }>
											<span className="sic">
												<FeatureGlyph id={ i.id } icon={ i.icon } />
											</span>
											<span>{ i.name }</span>
											<span className="d-on"></span>
										</button>
									) ) }
								</div>
							) }
						</Fragment>
					);
				} ) }
			</nav>
			{ group.items.length > 1 && (
				<div className="tabs setsubm" role="group" aria-label={ group.name }>
					{ group.items.map( ( i ) => (
						<button key={ i.id } type="button" className={ 'tab' + ( i.id === section.id ? ' on' : '' ) } aria-pressed={ i.id === section.id } onClick={ () => setPick( i.id ) }>
							{ i.name }
						</button>
					) ) }
				</div>
			) }
			<div className="col">
				<section className="card glass" style={ { display: 'flex', flexDirection: 'column', gap: 16 } }>
					<div style={ { display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' } }>
						{ brandOf( section.id ) || moduleIcon( section.id ) ? (
							<FeatureIcon id={ section.id } icon={ section.icon } size={ 26 } className="tile big" />
						) : (
							<span className="tile big" style={ tile }>
								<Icon d={ section.icon } size={ 26 } width={ 2 } />
							</span>
						) }
						<div style={ { flex: '1 1 220px', minWidth: 0 } }>
							<h2 className="h2" style={ { fontSize: 24 } }>
								{ section.name }
							</h2>
							<div className="muted" style={ { fontSize: 14 } }>
								{ section.help }
							</div>
						</div>
					</div>
					{ section.body( flash ) }
				</section>
			</div>
		</div>
	);
}
