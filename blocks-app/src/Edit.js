/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * One editor for every Bookalia block: a settings panel made from the part's fields, and a
 * preview. "server" parts show their real HTML, "live" parts run the website script inside
 * the editor, and "card" parts (pages that need a private link) show a simple box.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { BaseControl, CheckboxControl, PanelBody, SelectControl, TextControl, ToggleControl, Spinner } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import apiFetch from '@wordpress/api-fetch';

// Field types that pick one id, and types that take several ids with the pick list each uses.
// They come from the server (Bookalia\Builders\Catalog), so add-ons can add their own lists.
const DATA = window.bookaliaBlocks || {};
const PICKERS = Array.isArray( DATA.pickers ) ? DATA.pickers : [ 'service', 'category' ];
const MULTI = DATA.multi && 'object' === typeof DATA.multi ? DATA.multi : { categories: 'category', services: 'service' };

// A list of tick boxes; the value is the ticked values joined with commas.
function Checks( { label, list, value, onChange } ) {
	const on = String( value || '' ).split( ',' ).filter( Boolean );
	return (
		<BaseControl __nextHasNoMarginBottom label={ label }>
			{ list.map( ( o ) => (
				<CheckboxControl
					__nextHasNoMarginBottom
					key={ o.value }
					label={ o.label }
					checked={ on.indexOf( o.value ) >= 0 }
					onChange={ ( yes ) => onChange( ( yes ? on.concat( [ o.value ] ) : on.filter( ( x ) => x !== o.value ) ).join( ',' ) ) }
				/>
			) ) }
		</BaseControl>
	);
}

// The pick lists, fetched once for all blocks.
let choicesPromise = null;
const loadChoices = ( path ) => {
	if ( ! choicesPromise ) {
		choicesPromise = apiFetch( { path } ).catch( () => ( {} ) );
	}
	return choicesPromise;
};

function useChoices( path, needed ) {
	const [ choices, setChoices ] = useState( null );
	useEffect( () => {
		let live = true;
		if ( needed && path ) {
			loadChoices( path ).then( ( c ) => live && setChoices( c || {} ) );
		}
		return () => {
			live = false;
		};
	}, [ path, needed ] );
	return choices;
}

function Field( { field, value, onChange, choices } ) {
	if ( field.type === 'switch' ) {
		return <ToggleControl __nextHasNoMarginBottom label={ field.label } checked={ value === 'yes' } onChange={ ( on ) => onChange( on ? 'yes' : '' ) } />;
	}
	if ( field.type === 'select' ) {
		return <SelectControl __nextHasNoMarginBottom label={ field.label } value={ value } options={ field.options } onChange={ onChange } />;
	}
	if ( field.type === 'checks' ) {
		return <Checks label={ field.label } list={ field.options } value={ value } onChange={ onChange } />;
	}
	if ( MULTI[ field.type ] ) {
		const list = ( ( choices && choices[ MULTI[ field.type ] ] ) || [] ).map( ( c ) => ( { value: String( c.id ), label: c.name } ) );
		return choices ? <Checks label={ field.label } list={ list } value={ value } onChange={ onChange } /> : <Spinner />;
	}
	if ( PICKERS.indexOf( field.type ) >= 0 ) {
		if ( ! choices ) {
			return <SelectControl __nextHasNoMarginBottom label={ field.label } value="" disabled options={ [ { value: '', label: __( 'Loading…', 'bookalia' ) } ] } onChange={ () => {} } />;
		}
		const list = ( choices[ field.type ] || [] ).map( ( c ) => ( { value: String( c.id ), label: c.name } ) );
		if ( value && ! list.some( ( o ) => o.value === value ) ) {
			list.push( { value, label: '#' + value } );
		}
		return <SelectControl __nextHasNoMarginBottom label={ field.label } value={ value } options={ [ { value: '', label: field.none } ].concat( list ) } onChange={ onChange } />;
	}
	return (
		<TextControl
			__nextHasNoMarginBottom
			label={ field.label }
			type={ field.type === 'number' ? 'number' : 'text' }
			min={ field.type === 'number' ? 0 : undefined }
			value={ value }
			onChange={ onChange }
		/>
	);
}

function Card( { el } ) {
	return (
		<div className="bookalia-block-card">
			<strong>{ el.title }</strong>
			<span>{ el.text }</span>
			<small>{ __( 'You see the real thing on the live page.', 'bookalia' ) }</small>
		</div>
	);
}

// Draw the part on the server, then let the website script fill it, like on the live page.
function Live( { el, attributes } ) {
	const ref = useRef( null );
	const [ state, setState ] = useState( 'loading' );
	const key = JSON.stringify( attributes );
	useEffect( () => {
		let undo = null;
		let live = true;
		const timer = window.setTimeout( () => {
			apiFetch( {
				path: '/wp/v2/block-renderer/' + el.name + '?context=edit',
				method: 'POST',
				data: { attributes, context: 'edit' },
			} )
				.then( ( res ) => {
					const box = ref.current;
					if ( ! live || ! box ) {
						return;
					}
					box.innerHTML = ( res && res.rendered ) || '';
					const win = box.ownerDocument.defaultView;
					const node = box.querySelector( '[data-bookalia]' );
					if ( node && win && win.bookaliaFrontUI && win.bookaliaFrontUI.mount ) {
						undo = win.bookaliaFrontUI.mount( node );
						setState( 'ready' );
					} else {
						setState( 'card' );
					}
				} )
				.catch( () => live && setState( 'card' ) );
		}, 400 );
		return () => {
			live = false;
			window.clearTimeout( timer );
			if ( undo ) {
				undo();
			}
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key ] );
	return (
		<Fragment>
			{ state === 'loading' && <Spinner /> }
			{ state === 'card' && <Card el={ el } /> }
			<div ref={ ref } className="bookalia-block-live" hidden={ state === 'card' } />
		</Fragment>
	);
}

export default function Edit( { attributes, setAttributes, el, choicesPath } ) {
	const blockProps = useBlockProps();
	// The preview is only to look at: no clicks and no keyboard focus inside it.
	const still = useRef( null );
	useEffect( () => {
		if ( still.current ) {
			still.current.inert = true;
		}
	}, [] );
	const needsChoices = el.fields.some( ( f ) => PICKERS.indexOf( f.type ) >= 0 || MULTI[ f.type ] );
	const choices = useChoices( choicesPath, needsChoices );
	const value = ( k ) => String( attributes[ k ] || '' );

	let preview = <Card el={ el } />;
	if ( el.preview === 'server' ) {
		preview = <ServerSideRender block={ el.name } attributes={ attributes } httpMethod="POST" />;
	} else if ( el.preview === 'live' ) {
		preview = <Live el={ el } attributes={ attributes } />;
	}

	return (
		<div { ...blockProps }>
			{ el.fields.length > 0 && (
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'bookalia' ) }>
						{ el.fields.map( ( f ) => (
							<div className="bookalia-block-field" key={ f.key }>
								<Field field={ f } value={ value( f.key ) } choices={ choices } onChange={ ( v ) => setAttributes( { [ f.key ]: String( v || '' ) } ) } />
							</div>
						) ) }
					</PanelBody>
				</InspectorControls>
			) }
			{ /* Clicks select the block; the preview itself is not used in the editor. */ }
			<div className="bookalia-block-preview" ref={ still }>{ preview }</div>
		</div>
	);
}
