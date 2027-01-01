/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Booking form: which steps customers see and which font headings use. A hidden
 * step needs something to use instead. An add-on adds its own rows with the
 * bookalia.admin.formSettings filter: { key, label, help, pick, field, options }.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import api from '../api';
import { useLoad, Select, SwitchEnd, Loading, LoadError } from './parts';

export default function FormSettings( { flash } ) {
	const saved = useLoad( 'settings/form' );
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
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const rows = applyFilters(
		'bookalia.admin.formSettings',
		[
			{
				key: 'show_service',
				label: sprintf( /* translators: %s: business word, like service or client. */ __( '%s step', 'bookalia' ), term( 'service', 'singular', true ) ),
				help: sprintf( /* translators: %s: business word, like service or client. */ __( 'Let %s pick what they book.', 'bookalia' ), term( 'customer', 'plural' ) ),
				pick: __( 'Everyone books', 'bookalia' ),
				field: 'default_service',
				options: form.services.map( ( s ) => [ String( s.id ), s.name ] ),
			},
		],
		form
	);
	const save = () => {
		setBusy( true );
		setErrors( {} );
		const data = {};
		Object.keys( form ).forEach( ( k ) => {
			if ( ! Array.isArray( form[ k ] ) ) {
				data[ k ] = form[ k ];
			}
		} );
		api( 'settings/form', { method: 'PUT', data } )
			.then( ( next ) => {
				setForm( next );
				flash( sprintf( /* translators: %s: business word, like service or client. */ __( '%s form saved', 'bookalia' ), term( 'booking', 'singular', true ) ) );
			} )
			.catch( ( e ) => setErrors( e.fields && Object.keys( e.fields ).length ? e.fields : { form: e.message } ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Steps', 'bookalia' ) }</h3>
			<div className="ilist">
				{ rows.map( ( r ) => {
					const on = false !== form[ r.key ];
					return (
						<div key={ r.key } className="irow" style={ { flexWrap: 'wrap' } }>
							<div className="g">
								<div className="il" style={ { fontWeight: 600 } }>
									{ r.label }
								</div>
								<div className="ihelp">{ r.help }</div>
							</div>
							<SwitchEnd on={ on } label={ r.label } onClick={ () => set( { [ r.key ]: ! on } ) } />
							{ ! on && (
								<div style={ { flex: '1 1 100%', display: 'flex', flexDirection: 'column', gap: 6 } }>
									<label className="flab" htmlFor={ 'fs-' + r.field }>
										{ r.pick }
									</label>
									<Select id={ 'fs-' + r.field } full value={ String( form[ r.field ] || '' ) } onChange={ ( v ) => set( { [ r.field ]: 'any' === v ? 0 : Number( v ) } ) } opts={ [ [ '', __( 'Pick one', 'bookalia' ) ] ].concat( r.options ) } />
									{ errors[ r.field ] && <span className="err">{ errors[ r.field ] }</span> }
								</div>
							) }
						</div>
					);
				} ) }
			</div>
			<h3 className="ihead">{ __( 'Headings', 'bookalia' ) }</h3>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'Heading font', 'bookalia' ) }
						</div>
						<div className="ihelp">{ __( 'The Bookalia font looks good on any theme. Text, colours and corners follow the Look settings.', 'bookalia' ) }</div>
					</div>
					<div className="seg" role="group" aria-label={ __( 'Heading font', 'bookalia' ) }>
						{ [
							[ 'bookalia', __( 'Bookalia font', 'bookalia' ) ],
							[ 'site', __( 'Site font', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.headings === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.headings === o[ 0 ] } onClick={ () => set( { headings: o[ 0 ] } ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</div>
			</div>
			{ errors.form && <div className="err">{ errors.form }</div> }
			<div>
				<button type="button" className="btn dk" disabled={ busy } onClick={ save }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
