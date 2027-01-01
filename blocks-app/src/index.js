/**
 * Bookalia blocks in the block editor.
 *
 * The block list and every setting come from the server (window.bookaliaBlocks, built from
 * Bookalia\Builders\Catalog), so each block's settings match its shortcode. An add-on adds
 * its parts on the server; this script knows no Pro code.
 */
import { registerBlockType, createBlock, getBlockType } from '@wordpress/blocks';
import { next as nextShortcode } from '@wordpress/shortcode';
import { createElement } from '@wordpress/element';
import Edit from './Edit';
import './editor.css';

const data = window.bookaliaBlocks || { elements: [] };

// The shortcode text for a block's settings.
export const toShortcode = ( el, attributes ) => {
	const parts = el.fields
		.map( ( f ) => [ f.key, String( attributes[ f.key ] || '' ).replace( /[\[\]"]/g, '' ) ] )
		.filter( ( p ) => p[ 1 ] !== '' )
		.map( ( p ) => p[ 0 ] + '="' + p[ 1 ] + '"' );
	return '[' + el.tag + ( parts.length ? ' ' + parts.join( ' ' ) : '' ) + ']';
};

// Whether the block has a field for every setting of a shortcode, so changing it loses nothing.
const fits = ( el, attrs ) => {
	const { named = {}, numeric = [] } = attrs || {};
	return ! numeric.length && Object.keys( named ).every( ( key ) => el.fields.some( ( f ) => f.key === key ) );
};

// Settings found in a shortcode's attributes.
const fromNamed = ( el, named ) => {
	const out = {};
	el.fields.forEach( ( f ) => {
		if ( named && named[ f.key ] !== undefined ) {
			out[ f.key ] = String( named[ f.key ] );
		}
	} );
	return out;
};

const transforms = ( el ) => {
	const attributes = {};
	el.fields.forEach( ( f ) => {
		attributes[ f.key ] = {
			type: 'string',
			shortcode: ( { named } ) => ( named && named[ f.key ] !== undefined ? String( named[ f.key ] ) : '' ),
		};
	} );
	return {
		from: [
			// A pasted shortcode becomes the block.
			{ type: 'shortcode', tag: el.tag, attributes, isMatch: ( attrs ) => fits( el, attrs ) },
			// A Shortcode block holding this shortcode can turn into the block.
			{
				type: 'block',
				blocks: [ 'core/shortcode' ],
				isMatch: ( { text } ) => {
					const found = nextShortcode( el.tag, text || '' );
					return !! found && fits( el, found.shortcode.attrs );
				},
				transform: ( { text } ) => {
					const found = nextShortcode( el.tag, text || '' );
					return createBlock( el.name, found ? fromNamed( el, found.shortcode.attrs.named ) : {} );
				},
			},
		],
		to: [
			{
				type: 'block',
				blocks: [ 'core/shortcode' ],
				transform: ( attrs ) => createBlock( 'core/shortcode', { text: toShortcode( el, attrs ) } ),
			},
		],
	};
};

( data.elements || [] ).forEach( ( el ) => {
	if ( getBlockType( el.name ) ) {
		return;
	}
	registerBlockType( el.name, {
		title: el.title,
		description: el.text,
		edit: ( props ) => createElement( Edit, Object.assign( {}, props, { el, choicesPath: data.choices } ) ),
		save: () => null,
		transforms: transforms( el ),
	} );
} );
