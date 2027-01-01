/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customize, Booking form: side text for each step, next to the step order. An optional title,
 * description and help line, like "Questions? Call us on 0400 000 000". Saved as texts
 * (steps.<step>.title, .desc and .help), so they are also in Customize, Texts.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, LoadError } from './parts';

const PARTS = () => [
	[ 'title', __( 'Title', 'bookalia' ), 120 ],
	[ 'desc', __( 'Description', 'bookalia' ), 500 ],
	[ 'help', __( 'Help line', 'bookalia' ), 200 ],
];

function Field( { id, label, max, saved, onSave } ) {
	const [ value, setValue ] = useState( saved );
	useEffect( () => setValue( saved ), [ saved ] );
	return (
		<div className="g">
			<label className="ihelp" htmlFor={ id }>
				{ label }
			</label>
			<input id={ id } className="tin" type="text" maxLength={ max } value={ value } onChange={ ( e ) => setValue( e.target.value ) } onBlur={ () => value !== saved && onSave( value ) } style={ { width: '100%' } } />
		</div>
	);
}

export default function StepTexts( { form, flash, onSaved } ) {
	const load = useLoad( 'settings/texts' );
	const [ open, setOpen ] = useState( '' );
	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : null;
	}
	const items = {};
	( load.data.groups || [] ).forEach( ( g ) => g.items.forEach( ( i ) => ( items[ i.key ] = i.value || '' ) ) );
	const steps = ( form.step_list || [] ).concat( [ { key: 'pay', name: __( 'How to pay', 'bookalia' ) } ] );
	const save = ( key, value ) =>
		api( 'settings/texts', { method: 'PUT', data: { texts: { [ key ]: value } } } )
			.then( ( json ) => {
				load.setData( json );
				flash( __( 'Saved', 'bookalia' ) );
				onSaved();
			} )
			.catch( ( e ) => flash( e.message ) );

	return (
		<div className="irow" style={ { flexDirection: 'column', alignItems: 'stretch' } }>
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ __( 'Side text for each step', 'bookalia' ) }
				</div>
				<div className="ihelp">{ __( 'Optional. A title, a description and a help line above the step, for example "Questions? Call us on 0400 000 000".', 'bookalia' ) }</div>
			</div>
			<div className="bks-steps">
				{ steps.map( ( s ) => {
					const has = PARTS().some( ( p ) => items[ 'steps.' + s.key + '.' + p[ 0 ] ] );
					return (
						<div key={ s.key } className={ 'bks-step' + ( open === s.key ? ' open' : '' ) } data-step={ s.key }>
							<button type="button" className="bks-head" aria-expanded={ open === s.key } onClick={ () => setOpen( open === s.key ? '' : s.key ) }>
								<span>{ s.name }</span>
								<small className="muted">{ has ? __( 'Has side text', 'bookalia' ) : __( 'None', 'bookalia' ) }</small>
							</button>
							{ open === s.key && (
								<div className="bks-body">
									{ PARTS().map( ( p ) => {
										const key = 'steps.' + s.key + '.' + p[ 0 ];
										return (
											<Field
												key={ key }
												id={ 'bks-' + s.key + '-' + p[ 0 ] }
												label={ sprintf( /* translators: 1: step name, 2: title, description or help line. */ __( '%1$s: %2$s', 'bookalia' ), s.name, p[ 1 ] ) }
												max={ p[ 2 ] }
												saved={ items[ key ] || '' }
												onSave={ ( v ) => save( key, v ) }
											/>
										);
									} ) }
								</div>
							) }
						</div>
					);
				} ) }
			</div>
		</div>
	);
}
