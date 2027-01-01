/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Small pieces for My hours and its drawers: loading data, segmented buttons,
 * switches, chip pickers, time menus and date text.
 */
import {
	createElement,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { clockText } from '../../prefs';
import { Icon } from '../../icons';
import { loc } from '../../locale';

export const DAY_NAMES = [
	__( 'Monday', 'bookalia' ),
	__( 'Tuesday', 'bookalia' ),
	__( 'Wednesday', 'bookalia' ),
	__( 'Thursday', 'bookalia' ),
	__( 'Friday', 'bookalia' ),
	__( 'Saturday', 'bookalia' ),
	__( 'Sunday', 'bookalia' ),
];

/* translators: one letter for each day, Monday first, with commas between. */
export const DAY_LETTERS = __( 'M,T,W,T,F,S,S', 'bookalia' ).split( ',' );

/**
 * Load one REST path. Returns { data, error, reload }.
 *
 * @param {string} path  REST path after bookalia/v1/.
 * @param {Object} query Query args.
 */
export function useLoad( path, query ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const key = JSON.stringify( query || {} );
	// Only the newest request counts: a slow answer to an older one never replaces it.
	const last = useRef( 0 );
	const reload = useCallback( () => {
		const turn = ++last.current;
		const newest = ( fn ) => ( value ) => ( turn === last.current ? fn( value ) : undefined );
		return api( path, { query: JSON.parse( key ) } )
			.then(
				newest( ( json ) => {
					setData( json );
					setError( '' );
				} )
			)
			.catch( newest( ( e ) => setError( e.message ) ) );
	}, [ path, key ] );
	useEffect( () => {
		reload();
	}, [ reload ] );
	return { data, error, reload };
}

// "09:30" as "9:30 am", or 24 hour time when Settings, Formats says so. "24:00" is midnight at the end of the day.
export const fm = ( hm ) => clockText( hm );

// Every half hour of the day, and the end of the day.
const HALF_HOURS = [];
for ( let i = 0; i <= 48; i++ ) {
	const hm =
		String( Math.floor( i / 2 ) ).padStart( 2, '0' ) +
		':' +
		( i % 2 ? '30' : '00' );
	HALF_HOURS.push( [ hm, fm( hm ) ] );
}

export function TimeSelect( { value, onChange, label } ) {
	const opts = HALF_HOURS.some( ( o ) => o[ 0 ] === value )
		? HALF_HOURS
		: HALF_HOURS.concat( [ [ value, fm( value ) ] ] ).sort( ( a, b ) =>
				a[ 0 ] < b[ 0 ] ? -1 : 1
			);
	return (
		<div className="fsel">
			<select
				className="tin"
				style={ { width: 128 } }
				value={ value }
				onChange={ ( e ) => onChange( e.target.value ) }
				aria-label={ label }
			>
				{ opts.map( ( o ) => (
					<option key={ o[ 0 ] } value={ o[ 0 ] }>
						{ o[ 1 ] }
					</option>
				) ) }
			</select>
			<Icon d="down" size={ 14 } width={ 2.6 } />
		</div>
	);
}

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

export function Sw( { on, onClick, label } ) {
	return (
		<button
			type="button"
			className={ 'sw' + ( on ? ' on' : '' ) }
			onClick={ onClick }
			aria-pressed={ !! on }
			aria-label={ label }
		></button>
	);
}

// A switch row with a label and a help line, as in the design's lists.
export function SwitchRow( { label, help, on, onClick } ) {
	return (
		<div className="irow">
			<div className="g">
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<Sw on={ on } onClick={ onClick } label={ label } />
		</div>
	);
}

/**
 * Pick many from a list of { id, name } as chips, with "Select all" and a filter for long lists.
 * @param root0
 * @param root0.label
 * @param root0.all
 * @param root0.value
 * @param root0.onChange
 */
export function ChipPick( { label, all, value, onChange } ) {
	const [ q, setQ ] = useState( '' );
	const s = q.trim().toLowerCase();
	const shown = all.filter(
		( o ) => ! s || o.name.toLowerCase().indexOf( s ) >= 0
	);
	const allOn =
		all.length > 0 && all.every( ( o ) => value.indexOf( o.id ) >= 0 );
	const toggle = ( id ) =>
		onChange(
			value.indexOf( id ) >= 0
				? value.filter( ( x ) => x !== id )
				: value.concat( [ id ] )
		);
	let note = value.length
		? sprintf(
				/* translators: 1: picked, 2: all. */ __(
					'%1$d of %2$d picked',
					'bookalia'
				),
				value.length,
				all.length
			)
		: __( 'None picked yet', 'bookalia' );
	if ( s && ! shown.length ) {
		note +=
			'. ' +
			sprintf(
				/* translators: %s: what was typed. */ __(
					'Nothing matches "%s"',
					'bookalia'
				),
				q.trim()
			);
	}
	return (
		<div className="field" style={ { flexBasis: '100%' } }>
			<div className="lab2">
				<span className="flab">{ label }</span>
				<button
					type="button"
					className="btn sm gh"
					onClick={ () =>
						onChange( allOn ? [] : all.map( ( o ) => o.id ) )
					}
				>
					{ allOn
						? __( 'Clear all', 'bookalia' )
						: __( 'Select all', 'bookalia' ) }
				</button>
			</div>
			{ all.length > 8 && (
				<div className="sbox sm">
					<Icon d="search" size={ 18 } width={ 2 } />
					<input
						type="search"
						aria-label={ sprintf(
							/* translators: %s: the list, like Services they do. */ __(
								'Filter %s',
								'bookalia'
							),
							label.toLowerCase()
						) }
						placeholder={ __( 'Filter', 'bookalia' ) }
						value={ q }
						onChange={ ( e ) => setQ( e.target.value ) }
						autoComplete="off"
					/>
				</div>
			) }
			<div className="pick">
				{ shown.map( ( o ) => {
					const on = value.indexOf( o.id ) >= 0;
					return (
						<button
							key={ o.id }
							type="button"
							className={ 'opt' + ( on ? ' on' : '' ) }
							onClick={ () => toggle( o.id ) }
							aria-pressed={ on }
						>
							{ o.name }
						</button>
					);
				} ) }
			</div>
			<span className="ihelp">{ note }</span>
		</div>
	);
}

// Today as "Y-m-d" in this browser.
export const todayIso = () => {
	const d = new Date();
	return (
		d.getFullYear() +
		'-' +
		String( d.getMonth() + 1 ).padStart( 2, '0' ) +
		'-' +
		String( d.getDate() ).padStart( 2, '0' )
	);
};

// "2026-12-23" as "Wed, 23 Dec 2026". Read at noon UTC so no time zone moves the day.
export const prettyDate = ( iso ) => {
	const d = new Date( iso + 'T12:00:00Z' );
	if ( isNaN( d.getTime() ) ) {
		return iso;
	}
	return d.toLocaleDateString( loc(), {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
		year: 'numeric',
		timeZone: 'UTC',
	} );
};

export const rangeText = ( from, to ) =>
	! to || from === to
		? prettyDate( from )
		: sprintf(
				/* translators: 1: first date, 2: last date. */ __(
					'%1$s to %2$s',
					'bookalia'
				),
				prettyDate( from ),
				prettyDate( to )
			);

// A colour with some see-through, for avatar backgrounds.
export const tint = ( color ) =>
	/^#[0-9A-Fa-f]{6}$/.test( color || '' )
		? color + '29'
		: 'rgba(91,75,245,.16)';

export const fullName = ( s ) =>
	[ s.first_name, s.last_name ].filter( Boolean ).join( ' ' ) || s.name || '';
