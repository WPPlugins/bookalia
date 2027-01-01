/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customize, Texts: every label and message on the website, grouped by place. Each text shows
 * its default, a field for your own words and a reset button. A field saves when you leave it.
 * An add-on adds its own places from the server.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, Loading, LoadError, hit } from './parts';

function TextRow( { item, onSave } ) {
	const [ value, setValue ] = useState( item.value || '' );
	useEffect( () => setValue( item.value || '' ), [ item.value ] );
	const changed = value !== ( item.value || '' );
	const save = () => changed && onSave( item.key, value );
	const id = 'bkt-' + item.key.replace( /[^a-z0-9]/gi, '-' );
	const hasDefault = '' !== item.default;
	return (
		<div className="irow bkt-row" data-key={ item.key }>
			<div className="g" style={ { flex: '1 1 240px', minWidth: 0 } }>
				<label className="il" htmlFor={ id }>
					{ item.label || item.default }
				</label>
				{ /%(\d\$)?[sd]/.test( item.default ) && (
					<div className="ihelp">{ /* translators: Do not translate %s and %d: they are written in the text like that. */ __( 'Keep the %s or %d in your text. The name, time or number goes there.', 'bookalia' ) }</div>
				) }
			</div>
			<div className="bkt-edit">
				<input
					id={ id }
					className="tin"
					type="text"
					maxLength="500"
					value={ value }
					placeholder={ hasDefault ? item.default : __( 'Add your text', 'bookalia' ) }
					onChange={ ( e ) => setValue( e.target.value ) }
					onBlur={ save }
					onKeyDown={ ( e ) => 'Enter' === e.key && e.currentTarget.blur() }
				/>
				<button
					type="button"
					className="btn sm gh"
					disabled={ ! item.value && ! value }
					onMouseDown={ ( e ) => e.preventDefault() }
					onClick={ () => {
						setValue( '' );
						onSave( item.key, '' );
					} }
				>
					{ __( 'Reset', 'bookalia' ) }
				</button>
			</div>
		</div>
	);
}

export default function Texts( { flash } ) {
	const load = useLoad( 'settings/texts' );
	const [ q, setQ ] = useState( '' );
	const [ place, setPlace ] = useState( '' );
	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : <Loading />;
	}
	const save = ( key, value ) => {
		api( 'settings/texts', { method: 'PUT', data: { texts: { [ key ]: value } } } )
			.then( ( json ) => {
				load.setData( json );
				flash( '' === value ? __( 'Back to the default', 'bookalia' ) : __( 'Saved', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) );
	};
	const groups = load.data.groups || [];
	const changed = groups.reduce( ( n, g ) => n + g.items.filter( ( i ) => i.value ).length, 0 );
	const shown = groups
		.filter( ( g ) => ! place || g.key === place )
		.map( ( g ) => Object.assign( {}, g, { items: g.items.filter( ( i ) => ! q || hit( q, [ i.label, i.default, i.value, g.label ] ) ) } ) )
		.filter( ( g ) => g.items.length );

	return (
		<section className="card glass" style={ { display: 'flex', flexDirection: 'column', gap: 16 } }>
			<div>
				<h2 className="h2" style={ { fontSize: 20 } }>
					{ __( 'Texts on your website', 'bookalia' ) }
				</h2>
				<p className="muted" style={ { margin: '4px 0 0' } }>
					{ __( 'Change any label, button or message. Leave a field empty to keep the default, which follows the visitor’s language.', 'bookalia' ) }
				</p>
			</div>
			<div className="bkt-tools">
				<input
					className="tin"
					type="search"
					value={ q }
					onChange={ ( e ) => setQ( e.target.value ) }
					placeholder={ __( 'Search texts', 'bookalia' ) }
					aria-label={ __( 'Search texts', 'bookalia' ) }
				/>
				<div className="fsel">
					<select className="tin" value={ place } onChange={ ( e ) => setPlace( e.target.value ) } aria-label={ __( 'Place', 'bookalia' ) }>
						<option value="">{ __( 'Every place', 'bookalia' ) }</option>
						{ groups.map( ( g ) => (
							<option key={ g.key } value={ g.key }>
								{ g.label }
							</option>
						) ) }
					</select>
				</div>
			</div>
			{ changed > 0 && (
				<p className="muted" style={ { margin: 0 } }>
					{ sprintf( /* translators: %d: number of texts. */ __( 'Your own text: %d', 'bookalia' ), changed ) }
				</p>
			) }
			{ ! shown.length && <p className="muted">{ __( 'No texts match. Try another word.', 'bookalia' ) }</p> }
			{ shown.map( ( g ) => (
				<Fragment key={ g.key }>
					<h3 className="ihead">{ g.label }</h3>
					{ 'steps' === g.key && (
						<p className="muted" style={ { margin: '-6px 0 0' } }>
							{ __( 'A title, a short description and a help line above each step, for example "Questions? Call us on 0400 000 000".', 'bookalia' ) }
						</p>
					) }
					<div className="ilist">
						{ g.items.map( ( item ) => (
							<TextRow key={ item.key } item={ item } onSave={ save } />
						) ) }
					</div>
				</Fragment>
			) ) }
		</section>
	);
}
