/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Your details: the owner's name, contact, job title and the services they do.
 * This is the owner's own profile.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Icon } from '../../icons';
import Drawer, { Section } from '../../shell/Drawer';
import { ChipPick } from './ui';
import { phoneCode } from '../../prefs';
import { term } from '../../term';

const CODES = [ '+61', '+64', '+1', '+44', '+65', '+81', '+91', '+971' ];

const emailOk = ( v ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v );

export default function MyDetails( { staff, services, onClose, onSaved } ) {
	const [ f, setF ] = useState( () => ( {
		first: staff.first_name || '',
		last: staff.last_name || '',
		email: staff.email || '',
		cc: staff.phone_code || phoneCode(),
		phone: staff.phone || '',
		role: staff.role_title || '',
		svcs: staff.service_ids || [],
	} ) );
	const [ tried, setTried ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const set = ( patch ) => {
		setF( Object.assign( {}, f, patch ) );
		setServerError( '' );
	};
	const bind = ( key ) => ( e ) => set( { [ key ]: e.target.value } );

	const em = String( f.email ).trim().toLowerCase();
	let error = '';
	if ( ! String( f.first ).trim() ) {
		error = __( 'Add a first name', 'bookalia' );
	} else if ( ! em || ! emailOk( em ) ) {
		error = sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a valid email. %s alerts go here.', 'bookalia' ), term( 'booking', 'singular', true ) );
	} else if ( services.length && ! f.svcs.length ) {
		error = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s you do', 'bookalia' ), term( 'service' ) );
	}
	const shownError = serverError || ( tried ? error : '' );

	const save = () => {
		if ( error ) {
			setTried( true );
			return;
		}
		setBusy( true );
		api( 'my-schedule', {
			method: 'PUT',
			data: {
				first_name: String( f.first ).trim(),
				last_name: String( f.last ).trim(),
				email: em,
				phone_code: f.cc,
				phone: String( f.phone ).trim(),
				role_title: String( f.role ).trim(),
				service_ids: f.svcs,
			},
		} )
			.then( ( saved ) => onSaved( saved ) )
			.catch( ( err ) => setServerError( err.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Drawer
			title={ __( 'Your details', 'bookalia' ) }
			onClose={ onClose }
			footer={
				<Fragment>
					<div className="sum">
						<span
							className={ shownError ? 'err' : 'muted' }
							style={ { fontSize: 13 } }
							role={ shownError ? 'alert' : undefined }
						>
							{ shownError ||
								sprintf(
									/* translators: %s: business word, like Customers. */ __(
										'%s see your name when they book.',
										'bookalia'
									),
									term( 'customer', 'plural', true )
								) }
						</span>
					</div>
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn dk"
						onClick={ save }
						disabled={ busy }
					>
						{ __( 'Save changes', 'bookalia' ) }
					</button>
				</Fragment>
			}
		>
			<Section n={ 1 } title={ __( 'Profile', 'bookalia' ) }>
				<div className="row2">
					<div className="field">
						<label htmlFor="md-first">
							{ __( 'First name', 'bookalia' ) }
						</label>
						<input
							id="md-first"
							className="tin"
							type="text"
							value={ f.first }
							onChange={ bind( 'first' ) }
							autoComplete="given-name"
						/>
					</div>
					<div className="field">
						<label htmlFor="md-last">
							{ __( 'Last name', 'bookalia' ) }
						</label>
						<input
							id="md-last"
							className="tin"
							type="text"
							value={ f.last }
							onChange={ bind( 'last' ) }
							autoComplete="family-name"
						/>
					</div>
				</div>
				<div className="row2">
					<div className="field">
						<label htmlFor="md-email">
							{ __( 'Email', 'bookalia' ) }
						</label>
						<input
							id="md-email"
							className="tin"
							type="email"
							value={ f.email }
							onChange={ bind( 'email' ) }
							autoComplete="email"
						/>
					</div>
					<div className="field">
						<label htmlFor="md-phone">
							{ __( 'Mobile', 'bookalia' ) }
						</label>
						<div className="phw">
							<div className="fsel">
								<select
									className="tin"
									value={ f.cc }
									onChange={ bind( 'cc' ) }
									aria-label={ __(
										'Country code',
										'bookalia'
									) }
								>
									{ ( CODES.indexOf( f.cc ) >= 0
										? CODES
										: CODES.concat( [ f.cc ] )
									).map( ( c ) => (
										<option key={ c } value={ c }>
											{ c }
										</option>
									) ) }
								</select>
								<Icon d="down" size={ 14 } width={ 2.6 } />
							</div>
							<input
								id="md-phone"
								className="tin"
								type="tel"
								value={ f.phone }
								onChange={ bind( 'phone' ) }
								autoComplete="tel-national"
							/>
						</div>
					</div>
				</div>
				<div className="field">
					<label htmlFor="md-role">
						{ __( 'Job title', 'bookalia' ) }
					</label>
					<input
						id="md-role"
						className="tin"
						type="text"
						placeholder={ __( 'e.g. Head spa therapist', 'bookalia' ) }
						value={ f.role }
						onChange={ bind( 'role' ) }
						autoComplete="organization-title"
					/>
				</div>
			</Section>
			<Section n={ 2 } title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s you do', 'bookalia' ), term( 'service', 'plural', true ) ) }>
				{ services.length ? (
					<ChipPick
						label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s you do', 'bookalia' ), term( 'service', 'plural', true ) ) }
						all={ services }
						value={ f.svcs }
						onChange={ ( v ) => set( { svcs: v } ) }
					/>
				) : (
					<div className="inset cbe">
						{ sprintf(
							/* translators: %s: business word, like services. */ __(
								'Add %s first. Then pick the ones you do.',
								'bookalia'
							),
							term( 'service', 'plural' )
						) }
					</div>
				) }
			</Section>
		</Drawer>
	);
}
