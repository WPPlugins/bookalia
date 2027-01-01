/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Small pieces for the Customers screen and its drawers: avatars, segmented buttons,
 * switches, menus, and file upload and download with the REST nonce.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { Icon } from '../../icons';

const boot = () => window.bookaliaAdmin || {};

/*
 * Import and export file types as [ ext, label ]: CSV. Add-ons can add file types
 * with the bookalia.admin.fileFormats filter. The last one is picked first.
 */
export const fileFormats = () => {
	const list = applyFilters( 'bookalia.admin.fileFormats', [ [ 'csv', __( 'CSV', 'bookalia' ) ] ], boot() );
	return Array.isArray( list ) && list.length ? list : [ [ 'csv', __( 'CSV', 'bookalia' ) ] ];
};

// Avatar colours from the design: soft background, strong letter.
const PAL = [
	[ 'rgba(91,75,245,.16)', '#5B4BF5' ],
	[ 'rgba(224,101,42,.18)', '#C2531F' ],
	[ 'rgba(219,39,119,.15)', '#BE185D' ],
	[ 'rgba(34,160,75,.17)', '#15803D' ],
	[ 'rgba(214,140,20,.2)', '#A16207' ],
	[ 'rgba(37,99,235,.15)', '#1D4ED8' ],
];

export const avStyle = ( name, size = 32 ) => {
	let h = 0;
	const n = String( name || '?' );
	for ( let i = 0; i < n.length; i++ ) {
		h = ( h + n.charCodeAt( i ) ) % PAL.length;
	}
	return {
		width: size,
		height: size,
		background: PAL[ h ][ 0 ],
		color: PAL[ h ][ 1 ],
		fontSize: Math.round( size * 0.36 ),
	};
};

export function Seg( { value, options, onChange, label } ) {
	return (
		<div className="seg" role="group" aria-label={ label }>
			{ options.map( ( o ) => (
				<button
					key={ o[ 0 ] }
					type="button"
					className={ 'sb' + ( value === o[ 0 ] ? ' on' : '' ) }
					onClick={ () => onChange( o[ 0 ] ) }
					aria-pressed={ value === o[ 0 ] }
				>
					{ o[ 1 ] }
				</button>
			) ) }
		</div>
	);
}

export function SwitchRow( { label, help, on, onChange } ) {
	return (
		<div className="irow">
			<div className="g">
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<button
				type="button"
				className={ 'sw' + ( on ? ' on' : '' ) }
				onClick={ () => onChange( ! on ) }
				aria-pressed={ on }
				aria-label={ label }
			></button>
		</div>
	);
}

export function Select( { id, value, options, onChange, label, full = true } ) {
	return (
		<div className={ 'fsel' + ( full ? ' full' : '' ) }>
			<select
				id={ id }
				className="tin"
				value={ value }
				onChange={ ( e ) => onChange( e.target.value ) }
				aria-label={ label }
			>
				{ options.map( ( o ) => (
					<option key={ o[ 0 ] } value={ o[ 0 ] }>
						{ o[ 1 ] }
					</option>
				) ) }
			</select>
			<Icon d="down" size={ 14 } width={ 2.6 } />
		</div>
	);
}

const fail = async ( res ) => {
	const json = await res.json().catch( () => null );
	const err = new Error(
		( json && json.message ) ||
			__( 'Something went wrong. Please try again.', 'bookalia' )
	);
	err.status = res.status;
	err.fields = ( json && json.data && json.data.errors ) || {};
	return err;
};

/**
 * Send a file to a REST route as a form upload.
 *
 * @param {string} url  Full REST url.
 * @param {File}   file The file.
 */
export async function uploadFile( url, file ) {
	const body = new window.FormData();
	body.append( 'file', file, file.name );
	const res = await window.fetch( url, {
		method: 'POST',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': boot().nonce || '' },
		body,
	} );
	if ( ! res.ok ) {
		throw await fail( res );
	}
	return res.json();
}

/**
 * Download a file from a Bookalia REST route and save it.
 *
 * @param {string} path  Path after bookalia/v1/.
 * @param {Object} query Query args.
 * @return {Promise<{name: string, rows: number}>} File name and rows.
 */
export async function downloadFile( path, query ) {
	const url = new URL(
		String( boot().restUrl || '' ) + path,
		window.location.origin
	);
	Object.entries( query || {} ).forEach( ( [ k, v ] ) => {
		if ( v !== undefined && v !== null && v !== '' ) {
			url.searchParams.set( k, v );
		}
	} );
	const res = await window.fetch( url.toString(), {
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': boot().nonce || '' },
	} );
	if ( ! res.ok ) {
		throw await fail( res );
	}
	const blob = await res.blob();
	const m = /filename="([^"]+)"/.exec(
		res.headers.get( 'Content-Disposition' ) || ''
	);
	const name = m ? m[ 1 ] : 'bookalia-download';
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL( blob );
	link.download = name;
	document.body.appendChild( link );
	link.click();
	link.remove();
	window.setTimeout( () => URL.revokeObjectURL( link.href ), 4000 );
	return {
		name,
		rows: parseInt( res.headers.get( 'X-Bookalia-Rows' ) || '0', 10 ),
	};
}

// Open a file from the REST API (like an invoice PDF) in a new tab. The tab opens first, so
// phones and pop-up blockers allow it, then shows the file when it arrives.
export async function openFile( path, query ) {
	const tab = window.open( '', '_blank' );
	const url = new URL( String( boot().restUrl || '' ) + path, window.location.origin );
	Object.entries( query || {} ).forEach( ( [ k, v ] ) => {
		if ( v !== undefined && v !== null && v !== '' ) {
			url.searchParams.set( k, v );
		}
	} );
	try {
		const res = await window.fetch( url.toString(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': boot().nonce || '' } } );
		if ( ! res.ok ) {
			throw await fail( res );
		}
		const link = URL.createObjectURL( await res.blob() );
		if ( tab ) {
			tab.location.href = link;
		} else {
			window.location.href = link;
		}
		window.setTimeout( () => URL.revokeObjectURL( link ), 60000 );
	} catch ( e ) {
		if ( tab ) {
			tab.close();
		}
		throw e;
	}
}

// The site's REST root, for core routes like wp/v2/media.
export const restRoot = () =>
	String( boot().restUrl || '' ).replace( /bookalia\/v1\/?$/, '' );
