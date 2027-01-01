/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Customers, Privacy: an optional privacy box on the booking form, and an
 * optional clean up that deletes the details of customers who stopped booking.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import { term } from '../term';

const MONTHS = [ 0, 6, 12, 24, 36, 60, 84, 120 ];

export default function PrivacySettings( { flash } ) {
	const saved = useLoad( 'settings/privacy' );
	const [ form, setForm ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const customers = term( 'customer', 'plural' );
	const save = () => {
		setBusy( true );
		setErrors( {} );
		api( 'settings/privacy', { method: 'PUT', data: { consent_box: form.consent_box, consent_text: form.consent_text, retention_months: form.retention_months, save_ip: form.save_ip } } )
			.then( ( next ) => {
				setForm( next );
				saved.setData( next );
				flash( __( 'Privacy saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } ) )
			.finally( () => setBusy( false ) );
	};
	const monthLabel = ( m ) => ( m ? sprintf( /* translators: %d: number of months. */ __( 'After %d months', 'bookalia' ), m ) : __( 'Keep details', 'bookalia' ) );

	return (
		<Fragment>
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), term( 'booking', 'singular', true ) ) }</h3>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'Ask to agree to the privacy policy', 'bookalia' ) }
						</div>
						<div className="ihelp">{ __( 'Adds a box people must tick before they book, with a link to your privacy policy page.', 'bookalia' ) }</div>
					</div>
					<SwitchEnd on={ !! form.consent_box } label={ __( 'Ask to agree to the privacy policy', 'bookalia' ) } onClick={ () => setForm( Object.assign( {}, form, { consent_box: ! form.consent_box } ) ) } />
				</div>
			</div>
			{ form.consent_box && (
				<div style={ { display: 'flex', flexDirection: 'column', gap: 6 } }>
					<label className="il" style={ { fontWeight: 600 } } htmlFor="pv-text">
						{ __( 'Text next to the box (optional)', 'bookalia' ) }
					</label>
					<input id="pv-text" className="tin" style={ { width: '100%' } } value={ form.consent_text } maxLength={ 300 } placeholder={ sprintf( /* translators: %s: business word, like service or client. */ __( 'I agree to the privacy policy and how my details are used for this %s.', 'bookalia' ), term( 'booking' ) ) } onChange={ ( e ) => setForm( Object.assign( {}, form, { consent_text: e.target.value } ) ) } />
				</div>
			) }
			<div className="ihelp">
				{ form.policy_url ? __( 'Your privacy policy page is set.', 'bookalia' ) + ' ' : __( 'You have no privacy policy page yet.', 'bookalia' ) + ' ' }
				<a href={ form.policy_edit }>{ __( 'Open Settings, Privacy in WordPress', 'bookalia' ) }</a>
				{ ' ' }
				{ __( 'There you can copy our suggested text into your policy.', 'bookalia' ) }
			</div>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Save the IP address of website %s', 'bookalia' ), term( 'booking', 'plural' ) ) }
						</div>
						<div className="ihelp">{ sprintf( /* translators: %1$s: business word for booking. */ __( 'A record of where each %1$s came from, shown in its details. Removed when you erase a person\'s data.', 'bookalia' ), term( 'booking' ) ) }</div>
					</div>
					<SwitchEnd on={ false !== form.save_ip } label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Save the IP address of website %s', 'bookalia' ), term( 'booking', 'plural' ) ) } onClick={ () => setForm( Object.assign( {}, form, { save_ip: false === form.save_ip } ) ) } />
				</div>
			</div>
			<h3 className="ihead">{ __( 'Delete old details', 'bookalia' ) }</h3>
			<div style={ { display: 'flex', flexDirection: 'column', gap: 6 } }>
				<label className="il" style={ { fontWeight: 600 } } htmlFor="pv-months">
					{ sprintf( /* translators: %s: business word for customers. */ __( 'Delete details of %s who stopped booking', 'bookalia' ), customers ) }
				</label>
				<select id="pv-months" className="tin" value={ form.retention_months } onChange={ ( e ) => setForm( Object.assign( {}, form, { retention_months: parseInt( e.target.value, 10 ) || 0 } ) ) }>
					{ MONTHS.map( ( m ) => (
						<option key={ m } value={ m }>
							{ monthLabel( m ) }
						</option>
					) ) }
				</select>
				{ errors.retention_months && <div className="err">{ errors.retention_months }</div> }
				<div className="ihelp">
					{ sprintf(
						/* translators: 1: business word for customers, 2: business word for one booking, 3: business word for bookings. */
						__( 'Once a day we delete the name, contact details, notes and answers of %1$s with no %2$s in that time. Their past %3$s stay for your records, without personal details. This cannot be undone.', 'bookalia' ),
						customers,
						term( 'booking' ),
						term( 'booking', 'plural' )
					) }
				</div>
			</div>
			<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s can also download or delete their own data in their account, and you can use Tools, Export and Erase Personal Data in WordPress.', 'bookalia' ), term( 'customer', 'plural', true ) ) }</div>
			{ errors.form && <div className="err">{ errors.form }</div> }
			<div>
				<button type="button" className="btn dk" disabled={ busy } onClick={ save }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
