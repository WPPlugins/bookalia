/**
 * Main categories and their subcategories (one level). Items come from GET /categories in the owner's order.
 */
import { __, sprintf } from '@wordpress/i18n';

// A category whose parent is missing counts as a main category.
const isMain = ( c, byId ) => ! c.parent_id || ! byId[ c.parent_id ];

export function byIds( items ) {
	const out = {};
	items.forEach( ( c ) => ( out[ c.id ] = c ) );
	return out;
}

// [ { cat, children: [] } ] in order.
export function catTree( items ) {
	const byId = byIds( items );
	return items
		.filter( ( c ) => isMain( c, byId ) )
		.map( ( c ) => ( { cat: c, children: items.filter( ( x ) => x.parent_id === c.id && ! isMain( x, byId ) ) } ) );
}

// Every category in tree order: each main category followed by its subcategories.
export function flatTree( items ) {
	const out = [];
	catTree( items ).forEach( ( n ) => {
		out.push( n.cat );
		n.children.forEach( ( c ) => out.push( c ) );
	} );
	return out;
}

// "Main › Sub" for a subcategory, the name for a main category.
export function catLabel( c, byId ) {
	if ( ! c ) {
		return '';
	}
	const parent = c.parent_id && byId[ c.parent_id ];
	/* translators: 1: main category, 2: subcategory. */
	return parent ? sprintf( __( '%1$s › %2$s', 'bookalia' ), parent.name, c.name ) : c.name;
}

// Ids that count as "in" a category: itself and its subcategories.
export function withChildren( id, items ) {
	return [ id ].concat( items.filter( ( c ) => c.parent_id === id ).map( ( c ) => c.id ) );
}
