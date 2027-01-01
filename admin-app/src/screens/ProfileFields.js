/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Customers, Profile fields: the shop's own details about each customer, apart
 * from the booking questions. Staff fill them in the customer form; fields marked
 * "In the portal" are on the customer's Account tab too.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';
import { term } from '../term';
import { can, seesAll } from '../access';

const types = () => [
	[ 'text', __( 'Short text', 'bookalia' ) ],
	[ 'textarea', __( 'Long text', 'bookalia' ) ],
	[ 'number', __( 'Number', 'bookalia' ) ],
	[ 'date', __( 'Date', 'bookalia' ) ],
	[ 'select', __( 'List of choices', 'bookalia' ) ],
	[ 'checkbox', __( 'Tick box', 'bookalia' ) ],
];

export default function ProfileFields( { flash } ) {
	const saved = useLoad( 'settings/profile-fields' );
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( saved.data && ! list ) {
			setList( saved.data.fields.map( ( f ) => Object.assign( {}, f, { choices: ( f.options || [] ).join( '\n' ) } ) ) );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! list ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const put = ( i, patch ) => setList( list.map( ( f, j ) => ( j === i ? Object.assign( {}, f, patch ) : f ) ) );
	const move = ( i, by ) => {
		const next = list.slice();
		const [ f ] = next.splice( i, 1 );
		next.splice( i + by, 0, f );
		setList( next );
	};
	const save = () => {
		setBusy( true );
		setError( '' );
		const fields = list.map( ( f ) => ( { key: f.key || '', label: f.label, type: f.type, options: f.choices.split( '\n' ), required: f.required, portal: f.portal } ) );
		api( 'settings/profile-fields', { method: 'PUT', data: { fields } } )
			.then( ( r ) => {
				setList( r.fields.map( ( f ) => Object.assign( {}, f, { choices: ( f.options || [] ).join( '\n' ) } ) ) );
				saved.setData( r );
				flash( __( 'Profile fields saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Fragment>
			<p className="ihelp" style={ { margin: 0 } }>
				{ sprintf(
					/* translators: 1: customer word, like "customer". 2: booking word, like "booking". */
					__( 'Details you keep about each %1$s, like a skin type or a member number. They are not asked on every %2$s. Questions for each %2$s are in Form fields.', 'bookalia' ),
					term( 'customer', 'singular' ),
					term( 'booking', 'singular' )
				) }
			</p>
			{ list.length === 0 && <div className="ihelp">{ __( 'No profile fields yet.', 'bookalia' ) }</div> }
			{ list.map( ( f, i ) => (
				<div key={ i } className="inset" style={ { padding: 14, display: 'flex', flexDirection: 'column', gap: 10 } } data-testid="profile-field">
					<div className="row2">
						<div className="fl">
							<label className="lbl" htmlFor={ 'pf-l-' + i }>
								{ __( 'Name', 'bookalia' ) }
							</label>
							<input id={ 'pf-l-' + i } className="tin" type="text" maxLength="120" value={ f.label } onChange={ ( e ) => put( i, { label: e.target.value } ) } />
						</div>
						<div className="fl">
							<label className="lbl" htmlFor={ 'pf-t-' + i }>
								{ __( 'Type', 'bookalia' ) }
							</label>
							<select id={ 'pf-t-' + i } className="tin" value={ f.type } onChange={ ( e ) => put( i, { type: e.target.value } ) }>
								{ types().map( ( t ) => (
									<option key={ t[ 0 ] } value={ t[ 0 ] }>
										{ t[ 1 ] }
									</option>
								) ) }
							</select>
						</div>
					</div>
					{ 'select' === f.type && (
						<div className="fl">
							<label className="lbl" htmlFor={ 'pf-o-' + i }>
								{ __( 'Choices, one per line', 'bookalia' ) }
							</label>
							<textarea id={ 'pf-o-' + i } className="tin" rows="3" value={ f.choices } onChange={ ( e ) => put( i, { choices: e.target.value } ) }></textarea>
						</div>
					) }
					<div className="irow" style={ { padding: 0 } }>
						<div className="g">
							<div className="il">{ __( 'In the portal', 'bookalia' ) }</div>
							<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s see and change it on their Account tab.', 'bookalia' ), term( 'customer', 'plural', true ) ) }</div>
						</div>
						<SwitchEnd on={ !! f.portal } label={ __( 'In the portal', 'bookalia' ) } onClick={ () => put( i, { portal: ! f.portal } ) } />
					</div>
					{ f.portal && (
						<div className="irow" style={ { padding: 0 } }>
							<div className="g">
								<div className="il">{ __( 'Required in the portal', 'bookalia' ) }</div>
							</div>
							<SwitchEnd on={ !! f.required } label={ __( 'Required in the portal', 'bookalia' ) } onClick={ () => put( i, { required: ! f.required } ) } />
						</div>
					) }
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn gh" disabled={ 0 === i } onClick={ () => move( i, -1 ) }>
							{ __( 'Move up', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" disabled={ i === list.length - 1 } onClick={ () => move( i, 1 ) }>
							{ __( 'Move down', 'bookalia' ) }
						</button>
						<button type="button" className="btn gh" onClick={ () => setList( list.filter( ( x, j ) => j !== i ) ) }>
							{ __( 'Remove', 'bookalia' ) }
						</button>
					</div>
				</div>
			) ) }
			<div>
				<button type="button" className="btn gh" onClick={ () => setList( list.concat( [ { key: '', label: '', type: 'text', choices: '', required: false, portal: true } ] ) ) }>
					{ __( 'Add a field', 'bookalia' ) }
				</button>
			</div>
			{ error && <div className="err">{ error }</div> }
			<div>
				<button type="button" className="btn dk" disabled={ busy || ! can( 'customers', 'edit' ) || ! seesAll() } onClick={ save }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
