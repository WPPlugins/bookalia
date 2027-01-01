/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Add or edit a customer: about them, the portal login, notes and messages.
 * A login is created or linked here. The welcome email goes out when the switch is on.
 */
import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../../api';
import { Icon } from '../../icons';
import Drawer, { Section } from '../../shell/Drawer';
import { initials } from '../../screens';
import { Seg, Select, SwitchRow, restRoot, uploadFile } from './ui';
import { phoneCode } from '../../prefs';
import { term } from '../../term';
import { canDeleteCustomer } from '../../access';
import { AddressInput } from '../../geo';

export const CODES = [
	[ '+61', 'AU +61' ],
	[ '+64', 'NZ +64' ],
	[ '+1', 'US +1' ],
	[ '+44', 'UK +44' ],
	[ '+86', 'CN +86' ],
	[ '+852', 'HK +852' ],
	[ '+65', 'SG +65' ],
	[ '+971', 'AE +971' ],
	[ '+91', 'IN +91' ],
	[ '+92', 'PK +92' ],
];

const blank = () => ( {
	id: 0,
	photo_id: 0,
	photo_url: '',
	first: '',
	last: '',
	email: '',
	cc: phoneCode(),
	phone: '',
	dob: '',
	group: '0',
	wpMode: 'create',
	wpUser: null,
	username: '',
	userEdited: false,
	pass: '',
	showPass: false,
	note: '',
	health: '',
	welcome: true,
	marketing: false,
	address: '',
	tags: [],
	profile: {},
} );

const fromItem = ( c ) =>
	Object.assign( blank(), {
		id: c.id,
		photo_id: c.photo_id,
		photo_url: c.photo_url,
		first: c.first_name,
		last: c.last_name,
		email: c.email,
		cc: c.phone_code || ( c.phone ? '' : phoneCode() ),
		phone: c.phone,
		dob: c.birthday,
		group: String( c.group_id || 0 ),
		wpMode: c.wp_user ? 'link' : 'none',
		wpUser: c.wp_user,
		account: c.account || null,
		note: c.note,
		health: c.health_note || '',
		welcome: c.welcome,
		marketing: c.marketing_ok,
		address: c.address || '',
		tags: c.tags || [],
		profile: Object.assign( {}, c.profile || {} ),
	} );

// The shop's own profile fields (Settings, Customers, Profile fields).
function ProfileInputs( { value, onChange } ) {
	const [ fields, setFields ] = useState( null );
	useEffect( () => {
		api( 'settings/profile-fields' )
			.then( ( r ) => setFields( r.fields ) )
			.catch( () => setFields( [] ) );
	}, [] );
	if ( ! fields || ! fields.length ) {
		return null;
	}
	const put = ( k, v ) => onChange( Object.assign( {}, value, { [ k ]: v } ) );
	return fields.map( ( fl ) => {
		const id = 'cu-pf-' + fl.key;
		const v = value[ fl.key ] || '';
		if ( 'checkbox' === fl.type ) {
			return (
				<label key={ fl.key } className="field" style={ { flexDirection: 'row', alignItems: 'center', gap: 8 } }>
					<input type="checkbox" checked={ !! v } onChange={ () => put( fl.key, v ? '' : '1' ) } style={ { width: 20, height: 20 } } />
					<span>{ fl.label }</span>
				</label>
			);
		}
		let input;
		if ( 'textarea' === fl.type ) {
			input = <textarea id={ id } className="tin ta" rows="2" value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) }></textarea>;
		} else if ( 'select' === fl.type ) {
			input = (
				<select id={ id } className="tin" value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) }>
					<option value="">{ __( 'Not set', 'bookalia' ) }</option>
					{ fl.options.map( ( o ) => (
						<option key={ o } value={ o }>
							{ o }
						</option>
					) ) }
				</select>
			);
		} else {
			input = <input id={ id } className="tin" type={ 'number' === fl.type || 'date' === fl.type ? fl.type : 'text' } value={ v } onChange={ ( e ) => put( fl.key, e.target.value ) } />;
		}
		return (
			<div key={ fl.key } className="field">
				<label htmlFor={ id }>{ fl.label }</label>
				{ input }
			</div>
		);
	} );
}

const emailOk = ( e ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( e );

const genPass = () => {
	const ch = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#';
	const arr = new Uint32Array( 14 );
	window.crypto.getRandomValues( arr );
	return Array.from( arr, ( n ) => ch[ n % ch.length ] ).join( '' );
};

// The owner's own tags: type one and press Enter or a comma. Used tags are suggested.
function TagInput( { value, onChange, suggest } ) {
	const [ draft, setDraft ] = useState( '' );
	const add = ( text ) => {
		const tag = String( text || '' ).replace( /,/g, ' ' ).trim().slice( 0, 40 );
		setDraft( '' );
		if ( ! tag || value.length >= 10 || value.some( ( t ) => t.toLowerCase() === tag.toLowerCase() ) ) {
			return;
		}
		onChange( value.concat( [ tag ] ) );
	};
	return (
		<div>
			{ value.length > 0 && (
				<div className="pick" style={ { marginBottom: 8 } }>
					{ value.map( ( t ) => (
						<span key={ t } className="pill p-in" style={ { gap: 6 } }>
							{ t }
							<button
								type="button"
								onClick={ () => onChange( value.filter( ( x ) => x !== t ) ) }
								aria-label={ sprintf( /* translators: %s: tag. */ __( 'Remove tag %s', 'bookalia' ), t ) }
								style={ { border: 0, background: 'transparent', color: 'inherit', cursor: 'pointer', padding: 0, font: 'inherit', lineHeight: 1 } }
							>
								×
							</button>
						</span>
					) ) }
				</div>
			) }
			<input
				id="cu-tags"
				className="tin"
				type="text"
				list="cu-tag-list"
				value={ draft }
				placeholder={ __( 'e.g. VIP, Prefers mornings', 'bookalia' ) }
				onChange={ ( e ) => ( /,$/.test( e.target.value ) ? add( e.target.value ) : setDraft( e.target.value ) ) }
				onKeyDown={ ( e ) => {
					if ( 'Enter' === e.key ) {
						e.preventDefault();
						add( draft );
					}
				} }
				onBlur={ () => draft && add( draft ) }
				autoComplete="off"
			/>
			<datalist id="cu-tag-list">
				{ suggest.filter( ( t ) => ! value.includes( t.name ) ).map( ( t ) => (
					<option key={ t.name } value={ t.name } />
				) ) }
			</datalist>
		</div>
	);
}

function UserFinder( { value, onPick, onClear } ) {
	const [ q, setQ ] = useState( '' );
	const [ items, setItems ] = useState( null );
	const [ err, setErr ] = useState( '' );

	useEffect( () => {
		if ( ! q.trim() ) {
			setItems( null );
			return undefined;
		}
		let live = true;
		const t = window.setTimeout( () => {
			api( 'customers/wp-users', { query: { search: q.trim() } } )
				.then(
					( json ) => live && ( setItems( json.items ), setErr( '' ) )
				)
				.catch( ( e ) => live && setErr( e.message ) );
		}, 250 );
		return () => {
			live = false;
			window.clearTimeout( t );
		};
	}, [ q ] );

	if ( value ) {
		return (
			<div className="cbsel">
				<span className="tile" style={ { background: '#35344F' } }>
					{ initials( value.name || value.login ) }
				</span>
				<span className="g">
					<b>{ value.name || value.login }</b>
					<small>{ value.login + ' · ' + value.email }</small>
				</span>
				<button type="button" className="btn sm" onClick={ onClear }>
					{ __( 'Change', 'bookalia' ) }
				</button>
			</div>
		);
	}
	return (
		<Fragment>
			<div className="sbox">
				<Icon d="search" size={ 18 } width={ 2 } />
				<input
					id="cu-wp"
					type="search"
					placeholder={ __(
						'Search by name, username or email',
						'bookalia'
					) }
					value={ q }
					onChange={ ( e ) => setQ( e.target.value ) }
					autoComplete="off"
				/>
			</div>
			{ items && (
				<div
					className="cbl"
					aria-label={ __( 'Find a WordPress user', 'bookalia' ) }
				>
					{ items.map( ( u ) => (
						<button
							key={ u.id }
							type="button"
							className="cbo"
							onClick={ () => onPick( u ) }
						>
							<span
								className="tile"
								style={ { background: '#35344F' } }
							>
								{ initials( u.name || u.login ) }
							</span>
							<span className="g">
								<b>{ u.name || u.login }</b>
								<small>
									{ u.login +
										' · ' +
										u.email +
										( u.linked
											? ' · ' +
												sprintf(
													/* translators: %s: customer name. */ __(
														'linked to %s',
														'bookalia'
													),
													u.linked
												)
											: '' ) }
								</small>
							</span>
						</button>
					) ) }
					{ ! items.length && (
						<div className="cbe">
							{ __( 'No WordPress user found', 'bookalia' ) }
						</div>
					) }
				</div>
			) }
			<span className="ihelp">
				{ err || __( 'Type at least one letter', 'bookalia' ) }
			</span>
		</Fragment>
	);
}

export default function CustomerForm( {
	id,
	groups,
	allTags,
	flash,
	onClose,
	onSaved,
	onDeleted,
} ) {
	const [ f, setF ] = useState( id ? null : blank() );
	const [ tried, setTried ] = useState( false );
	const [ serverErr, setServerErr ] = useState( '' );
	const [ acctBusy, setAcctBusy ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	// Add-on parts of the form keep their values here and send them as `ext`.
	const [ ext, setExt ] = useState( {} );

	useEffect( () => {
		if ( id ) {
			api( 'customers/' + id )
				.then( ( c ) => setF( fromItem( c ) ) )
				.catch( ( e ) => {
					flash( e.message );
					onClose();
				} );
		}
	}, [ id ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! f ) {
		return (
			<Drawer
				title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Edit %s', 'bookalia' ), term( 'customer' ) ) }
				wide
				onClose={ onClose }
				footer={ null }
			>
				<div aria-busy="true" style={ { minHeight: 200 } }></div>
			</Drawer>
		);
	}

	const set = ( p ) => {
		setF( ( old ) => Object.assign( {}, old, p ) );
		setServerErr( '' );
	};
	const bind = ( k ) => ( e ) => set( { [ k ]: e.target.value } );
	const full = ( f.first.trim() + ' ' + f.last.trim() ).trim();
	const em = f.email.trim().toLowerCase();
	const phd = f.phone.replace( /[^0-9]/g, '' );
	const autoUser = (
		em
			? em.split( '@' )[ 0 ]
			: full.toLowerCase().replace( /[^a-z0-9]+/g, '.' )
	).replace( /^\.+|\.+$/g, '' );
	const username = f.userEdited ? f.username : autoUser;
	const editing = !! f.id;
	const changingLogin = f.wpMode === 'create';

	let error = '';
	if ( ! f.first.trim() ) {
		error = __( 'Add a first name', 'bookalia' );
	} else if ( ! em && ! phd ) {
		error = __( 'Add an email or a mobile number', 'bookalia' );
	} else if ( em && ! emailOk( em ) ) {
		error = __( 'Check the email address', 'bookalia' );
	} else if ( phd && phd.length < 8 ) {
		error = __( 'Check the mobile number', 'bookalia' );
	} else if ( changingLogin && ! em ) {
		error = __( 'A login needs an email address', 'bookalia' );
	} else if ( changingLogin && username.length < 3 ) {
		error = __( 'The username needs 3 characters or more', 'bookalia' );
	} else if ( changingLogin && f.pass.length < 8 ) {
		error = __(
			'The password needs 8 characters or more, or tap Generate',
			'bookalia'
		);
	} else if ( f.wpMode === 'link' && ! f.wpUser ) {
		error = __( 'Pick the WordPress user to link', 'bookalia' );
	}
	const shownErr = serverErr || ( tried ? error : '' );

	const onPhoto = ( e ) => {
		const file = e.target.files && e.target.files[ 0 ];
		if ( ! file ) {
			return;
		}
		// Saving waits for the photo, so it is not left out.
		setBusy( true );
		uploadFile( restRoot() + 'wp/v2/media', file )
			.then( ( media ) =>
				set( {
					photo_id: media.id,
					photo_url:
						( media.media_details &&
							media.media_details.sizes &&
							media.media_details.sizes.thumbnail &&
							media.media_details.sizes.thumbnail.source_url ) ||
						media.source_url,
				} )
			)
			.catch( ( err ) => flash( err.message ) )
			.finally( () => setBusy( false ) );
	};

	const save = () => {
		if ( error ) {
			setTried( true );
			return;
		}
		const data = {
			first_name: f.first,
			last_name: f.last,
			email: em,
			phone_code: phd ? f.cc : '',
			phone: f.phone.trim(),
			birthday: f.dob,
			group_id: parseInt( f.group, 10 ) || 0,
			photo_id: f.photo_id || 0,
			note: f.note,
			health_note: f.health,
			welcome: f.welcome,
			marketing_ok: f.marketing,
			wp_mode: f.wpMode,
			address: f.address,
			tags: f.tags,
			profile: f.profile,
			ext,
		};
		if ( f.wpMode === 'create' ) {
			data.username = username;
			data.password = f.pass;
		}
		if ( f.wpMode === 'link' ) {
			data.wp_user_id = f.wpUser.id;
		}
		setBusy( true );
		api( editing ? 'customers/' + f.id : 'customers', {
			method: editing ? 'PATCH' : 'POST',
			data,
		} )
			.then( ( c ) => {
				flash(
					editing
						? sprintf(
								/* translators: %s: customer name. */ __(
									"Saved %s's profile",
									'bookalia'
								),
								c.name
							)
						: sprintf(
								/* translators: %s: customer name. */ __(
									'%s added.',
									'bookalia'
								),
								c.name
							)
				);
				onSaved( c );
			} )
			.catch( ( e ) => {
				setBusy( false );
				setServerErr( e.message );
			} );
	};

	const remove = () => {
		if (
			busy ||
			! window.confirm(
				sprintf(
					/* translators: 1: customer name, 2: business word, like bookings, 3: business word, like customer. */ __(
						'Delete %1$s? Their %2$s stay, without a %3$s.',
						'bookalia'
					),
					full,
					term( 'booking', 'plural' ),
					term( 'customer' )
				)
			)
		) {
			return;
		}
		// A website account made for this person can go too (only a customer-only account).
		const withUser =
			f.account &&
			f.account.has &&
			window.confirm(
				sprintf(
					/* translators: %s: customer name. */
					__( 'Also delete the website account of %s? Press OK to delete it, or Cancel to keep it.', 'bookalia' ),
					full
				)
			);
		api( 'customers/' + f.id + ( withUser ? '?delete_user=1' : '' ), { method: 'DELETE' } )
			.then( () => {
				flash(
					sprintf(
						/* translators: %s: customer name. */ __(
							'%s deleted',
							'bookalia'
						),
						full
					)
				);
				onDeleted();
			} )
			.catch( ( e ) => setServerErr( e.message ) );
	};

	const modes = [
		[ 'create', __( 'Create a login', 'bookalia' ) ],
		[ 'link', __( 'Link existing user', 'bookalia' ) ],
		[ 'none', __( 'No login', 'bookalia' ) ],
	];
	const wpHelp = {
		create: sprintf(
			/* translators: %s: business word, like bookings. */ __(
				'They get a WordPress login for the portal. In the portal they can see, move and cancel their %s.',
				'bookalia'
			),
			term( 'booking', 'plural' )
		),
		link: sprintf(
			/* translators: %s: business word, like Bookings. */ __(
				'%s of this person show in the portal of this WordPress account.',
				'bookalia'
			),
			term( 'booking', 'plural', true )
		),
		none: __(
			'They can still book as a guest. You can add a login later.',
			'bookalia'
		),
	}[ f.wpMode ];
	const loginWord = {
		create: __( 'new login', 'bookalia' ),
		link: __( 'linked login', 'bookalia' ),
		none: __( 'no login', 'bookalia' ),
	}[ f.wpMode ];
	const contact =
		[ em, phd ? f.cc + ' ' + f.phone.trim() : '' ]
			.filter( Boolean )
			.join( ' · ' ) || __( 'Add an email or mobile', 'bookalia' );

	return (
		<Drawer
			title={
				editing
					? sprintf( /* translators: %s: business word, like service or client. */ __( 'Edit %s', 'bookalia' ), term( 'customer' ) )
					: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a %s', 'bookalia' ), term( 'customer' ) )
			}
			wide
			onClose={ onClose }
			footer={
				<Fragment>
					<div className="sum">
						<b style={ { display: 'block' } }>
							{ full || sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'customer' ) ) }
						</b>
						<span
							className={ shownErr ? 'err' : 'muted' }
							style={ { fontSize: 13 } }
							role={ shownErr ? 'alert' : undefined }
						>
							{ shownErr || contact + ' · ' + loginWord }
						</span>
					</div>
					{ editing && canDeleteCustomer() && (
						<button
							type="button"
							className="btn gh rd"
							onClick={ remove }
						>
							{ __( 'Delete', 'bookalia' ) }
						</button>
					) }
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn dk"
						onClick={ save }
						disabled={ busy }
					>
						{ editing
							? __( 'Save changes', 'bookalia' )
							: sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s', 'bookalia' ), term( 'customer' ) ) }
					</button>
				</Fragment>
			}
		>
			<Section n={ 1 } title={ __( 'About them', 'bookalia' ) }>
				<div className="upl">
					<label
						className={ 'uplbox' + ( f.photo_url ? ' has' : '' ) }
					>
						<input
							type="file"
							accept="image/*"
							className="vh"
							onChange={ onPhoto }
							aria-label={ __( 'Profile photo', 'bookalia' ) }
						/>
						{ f.photo_url ? (
							<img src={ f.photo_url } alt="" />
						) : (
							<span>{ full ? initials( full ) : '+' }</span>
						) }
					</label>
					<div style={ { minWidth: 0 } }>
						<b style={ { display: 'block' } }>
							{ __( 'Profile photo', 'bookalia' ) }
						</b>
						<span className="muted" style={ { fontSize: 12 } }>
							{ __(
								'Optional. Helps you greet them by name.',
								'bookalia'
							) }
						</span>
						{ f.photo_url && (
							<div style={ { marginTop: 6 } }>
								<button
									type="button"
									className="btn sm gh rd"
									onClick={ () =>
										set( { photo_id: 0, photo_url: '' } )
									}
								>
									{ __( 'Remove', 'bookalia' ) }
								</button>
							</div>
						) }
					</div>
				</div>
				<div className="row2">
					<div className="field">
						<label htmlFor="cu-first">
							{ __( 'First name', 'bookalia' ) }
						</label>
						<input
							id="cu-first"
							className="tin"
							type="text"
							placeholder={ __( 'e.g. Hana', 'bookalia' ) }
							value={ f.first }
							onChange={ bind( 'first' ) }
							autoComplete="off"
						/>
					</div>
					<div className="field">
						<label htmlFor="cu-last">
							{ __( 'Last name', 'bookalia' ) }
						</label>
						<input
							id="cu-last"
							className="tin"
							type="text"
							placeholder={ __( 'e.g. Sato', 'bookalia' ) }
							value={ f.last }
							onChange={ bind( 'last' ) }
							autoComplete="off"
						/>
					</div>
				</div>
				<div className="row2">
					<div className="field">
						<label htmlFor="cu-email">
							{ __( 'Email', 'bookalia' ) }
						</label>
						<input
							id="cu-email"
							className="tin"
							type="email"
							placeholder="name@example.com"
							value={ f.email }
							onChange={ bind( 'email' ) }
							autoComplete="off"
						/>
					</div>
					<div className="field">
						<label htmlFor="cu-phone">
							{ __( 'Mobile', 'bookalia' ) }
						</label>
						<div className="phw">
							<Select
								value={ f.cc }
								options={
									CODES.some( ( c ) => c[ 0 ] === f.cc )
										? CODES
										: [ [ f.cc, f.cc || '-' ] ].concat(
												CODES
											)
								}
								onChange={ ( v ) => set( { cc: v } ) }
								label={ __( 'Country code', 'bookalia' ) }
								full={ false }
							/>
							<input
								id="cu-phone"
								className="tin"
								type="tel"
								placeholder="412 345 678"
								value={ f.phone }
								onChange={ bind( 'phone' ) }
								autoComplete="off"
							/>
						</div>
					</div>
				</div>
				<div className="row2">
					<div className="field">
						<label htmlFor="cu-dob">
							{ __( 'Birthday (optional)', 'bookalia' ) }
						</label>
						<input
							id="cu-dob"
							className="tin"
							type="date"
							value={ f.dob }
							onChange={ bind( 'dob' ) }
							autoComplete="off"
						/>
					</div>
					<div className="field">
						<label htmlFor="cu-group">
							{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s group', 'bookalia' ), term( 'customer', 'singular', true ) ) }
						</label>
						<Select
							id="cu-group"
							value={ f.group }
							options={ [
								[ '0', __( 'None', 'bookalia' ) ],
							].concat(
								groups.map( ( g ) => [
									String( g.id ),
									g.name,
								] )
							) }
							onChange={ ( v ) => set( { group: v } ) }
						/>
					</div>
				</div>
				<div className="field">
					<label htmlFor="cu-tags">{ __( 'Tags', 'bookalia' ) }</label>
					<TagInput value={ f.tags } onChange={ ( tags ) => set( { tags } ) } suggest={ allTags || [] } />
					<span className="ihelp">{ __( 'Your own labels. Press Enter after each one. Filter the list by them.', 'bookalia' ) }</span>
				</div>
				<div className="field">
					<label htmlFor="cu-address">{ __( 'Address', 'bookalia' ) }</label>
					<AddressInput id="cu-address" multiline value={ f.address } onChange={ ( address ) => set( { address } ) } />
				</div>
				<ProfileInputs value={ f.profile } onChange={ ( profile ) => set( { profile } ) } />
			</Section>

			<Section
				n={ 2 }
				title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Login for the %s portal', 'bookalia' ), term( 'customer' ) ) }
			>
				<div>
					<div className="flab" style={ { marginBottom: 8 } }>
						{ __( 'WordPress account', 'bookalia' ) }
					</div>
					<Seg
						value={ f.wpMode }
						options={ modes }
						onChange={ ( v ) => set( { wpMode: v } ) }
						label={ __( 'WordPress account', 'bookalia' ) }
					/>
				</div>
				{ f.wpMode === 'create' && (
					<div className="row2">
						<div className="field">
							<label htmlFor="cu-user">
								{ __( 'Username', 'bookalia' ) }
							</label>
							<input
								id="cu-user"
								className="tin"
								type="text"
								placeholder={ __(
									'e.g. hana.sato',
									'bookalia'
								) }
								value={ username }
								onChange={ ( e ) =>
									set( {
										username: e.target.value.replace(
											/\s/g,
											''
										),
										userEdited: true,
									} )
								}
								autoComplete="off"
							/>
						</div>
						<div className="field">
							<label htmlFor="cu-pass">
								{ __( 'Password', 'bookalia' ) }
							</label>
							<div style={ { display: 'flex', gap: 8 } }>
								<input
									id="cu-pass"
									className="tin mono"
									type={ f.showPass ? 'text' : 'password' }
									value={ f.pass }
									onChange={ bind( 'pass' ) }
									autoComplete="new-password"
									placeholder={ __(
										'8 characters or more',
										'bookalia'
									) }
									style={ { minWidth: 0 } }
								/>
								<button
									type="button"
									className="btn"
									onClick={ () =>
										set( { showPass: ! f.showPass } )
									}
								>
									{ f.showPass
										? __( 'Hide', 'bookalia' )
										: __( 'Show', 'bookalia' ) }
								</button>
								<button
									type="button"
									className="btn"
									onClick={ () =>
										set( {
											pass: genPass(),
											showPass: true,
										} )
									}
								>
									{ __( 'Generate', 'bookalia' ) }
								</button>
							</div>
						</div>
					</div>
				) }
				{ f.wpMode === 'link' && (
					<div className="field">
						<label htmlFor="cu-wp">
							{ __( 'Find a WordPress user', 'bookalia' ) }
						</label>
						<UserFinder
							value={ f.wpUser }
							onPick={ ( u ) => set( { wpUser: u } ) }
							onClear={ () => set( { wpUser: null } ) }
						/>
					</div>
				) }
				<span className="ihelp">{ wpHelp }</span>
				{ f.account && f.account.has && (
					<div className="acctline" data-account={ f.account.password_set ? 'set' : 'unset' }>
						<span>
							<b>{ __( 'Website account: yes', 'bookalia' ) }</b>
							{ ', ' }
							{ f.account.password_set ? __( 'password set', 'bookalia' ) : __( 'password not set yet', 'bookalia' ) }
						</span>
						<button
							type="button"
							className="btn sm"
							disabled={ acctBusy }
							onClick={ () => {
								setAcctBusy( true );
								api( 'customers/' + f.id + '/account-email', { method: 'POST' } )
									.then( ( c ) => {
										set( { account: c.account } );
										flash( __( 'Set-password email sent', 'bookalia' ) );
									} )
									.catch( ( e ) => setServerErr( e.message ) )
									.finally( () => setAcctBusy( false ) );
							} }
						>
							{ __( 'Send the set-password email again', 'bookalia' ) }
						</button>
					</div>
				) }
			</Section>

			<Section n={ 3 } title={ __( 'Notes and messages', 'bookalia' ) }>
				<div className="field" style={ { flexBasis: '100%' } }>
					<label htmlFor="cu-note">
						{ __( 'Private note', 'bookalia' ) }
					</label>
					<textarea
						id="cu-note"
						className="tin ta"
						rows="3"
						placeholder={ __(
							'e.g. Sensitive scalp, use the mild oil',
							'bookalia'
						) }
						value={ f.note }
						onChange={ bind( 'note' ) }
					></textarea>
				</div>
				<div className="field" style={ { flexBasis: '100%' } }>
					<label htmlFor="cu-health">
						{ __( 'Allergies and health (private)', 'bookalia' ) }
					</label>
					<textarea
						id="cu-health"
						className="tin ta"
						rows="2"
						placeholder={ __(
							'e.g. Allergic to nut oils',
							'bookalia'
						) }
						value={ f.health }
						onChange={ bind( 'health' ) }
					></textarea>
					<span className="ihelp">
						{ __(
							'Not shown in their account. It is left out of downloads unless you turn it on.',
							'bookalia'
						) }
					</span>
				</div>
				<div className="ilist">
					<SwitchRow
						label={ __( 'Send a welcome email', 'bookalia' ) }
						help={ sprintf(
							/* translators: %s: business word, like customer. */ __(
								'With a link to the %s portal',
								'bookalia'
							),
							term( 'customer' )
						) }
						on={ f.welcome }
						onChange={ ( v ) => set( { welcome: v } ) }
					/>
					<SwitchRow
						label={ __( 'They agreed to get offers', 'bookalia' ) }
						help={ __(
							'Used for birthday messages and offers',
							'bookalia'
						) }
						on={ f.marketing }
						onChange={ ( v ) => set( { marketing: v } ) }
					/>
				</div>
			</Section>
			{ applyFilters( 'bookalia.admin.customerFormParts', null, { id: f.id || 0, ext, setExt: ( patch ) => setExt( ( e ) => Object.assign( {}, e, patch ) ) } ) }
		</Drawer>
	);
}
