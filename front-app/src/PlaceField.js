/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * An address field with city and postcode suggestions from GeoNames, used on the website form,
 * the portal and in the admin. It looks at the last part of the address (after the last comma or
 * line break), asks our own server for places that start with it, and puts the picked place in
 * that part. Any error just hides the list, so it works like a plain text field.
 *
 * GeoNames data is CC BY 4.0, so the list shows a small credit.
 */
import { createElement, useEffect, useRef, useState } from '@wordpress/element';

const lastPart = ( v ) => {
	const m = String( v || '' ).match( /([^,\n]*)$/ );
	return m ? m[ 1 ].trim() : '';
};

/**
 * @param {Object}   props
 * @param {string}   props.id          Input id.
 * @param {string}   props.value       Address.
 * @param {Function} props.onChange    Gets the new address.
 * @param {Function} props.search      q => Promise of [ { label, value } ].
 * @param {string}   props.credit      Data credit text.
 * @param {boolean}  props.multiline   A textarea instead of an input.
 * @param {string}   props.className   Input class.
 * @param {string}   props.placeholder Placeholder.
 * @param {number}   props.rows        Textarea rows.
 */
export default function PlaceField( { id, value, onChange, search, credit, multiline = false, className = '', placeholder = '', rows = 2 } ) {
	const [ list, setList ] = useState( [] );
	const [ open, setOpen ] = useState( false );
	const [ active, setActive ] = useState( -1 );
	const typed = useRef( false );
	const ask = useRef( 0 );

	useEffect( () => {
		const q = lastPart( value );
		if ( ! typed.current || q.length < 2 ) {
			setList( [] );
			return undefined;
		}
		const n = ++ask.current;
		const t = window.setTimeout( () => {
			Promise.resolve( search( q ) )
				.then( ( items ) => {
					if ( n === ask.current ) {
						setList( Array.isArray( items ) ? items.slice( 0, 8 ) : [] );
						setActive( -1 );
						setOpen( true );
					}
				} )
				.catch( () => n === ask.current && setList( [] ) );
		}, 300 );
		return () => window.clearTimeout( t );
	}, [ value ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const pick = ( item ) => {
		typed.current = false;
		const v = String( value || '' );
		const cut = v.length - v.match( /([^,\n]*)$/ )[ 1 ].length;
		const lead = v.slice( 0, cut ) + ( cut > 0 && ! /\n$/.test( v.slice( 0, cut ) ) ? ' ' : '' );
		onChange( lead + item.value );
		setOpen( false );
		setList( [] );
	};
	const shown = open && list.length > 0;
	const props = {
		id,
		className,
		value: value || '',
		placeholder,
		autoComplete: 'street-address',
		role: 'combobox',
		'aria-expanded': shown,
		'aria-controls': id + '-list',
		'aria-autocomplete': 'list',
		'aria-activedescendant': shown && active >= 0 ? id + '-o' + active : undefined,
		onChange: ( e ) => {
			typed.current = true;
			onChange( e.target.value );
		},
		onBlur: () => window.setTimeout( () => setOpen( false ), 150 ),
		onKeyDown: ( e ) => {
			if ( ! shown ) {
				return;
			}
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				setActive( Math.min( list.length - 1, active + 1 ) );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				setActive( Math.max( 0, active - 1 ) );
			} else if ( 'Enter' === e.key && active >= 0 ) {
				e.preventDefault();
				pick( list[ active ] );
			} else if ( 'Escape' === e.key ) {
				setOpen( false );
			}
		},
	};
	return (
		<div className="bk-plc">
			{ multiline ? createElement( 'textarea', Object.assign( props, { rows } ) ) : createElement( 'input', Object.assign( props, { type: 'text' } ) ) }
			{ shown && (
				<ul id={ id + '-list' } className="bk-plcl" role="listbox">
					{ list.map( ( s, i ) => (
						<li key={ s.label } id={ id + '-o' + i } role="option" aria-selected={ i === active } className={ i === active ? 'on' : '' } onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => pick( s ) }>
							{ s.label }
						</li>
					) ) }
					{ credit && (
						<li className="bk-plcg" aria-hidden="true">
							{ credit }
						</li>
					) }
				</ul>
			) }
		</div>
	);
}
