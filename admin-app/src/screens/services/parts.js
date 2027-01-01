/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Small pieces shared by the Services, Categories and Service extras screens:
 * money and length text, the setup data, and the form controls from the design.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Icon } from '../../icons';
import { formatMoney } from '../../prefs';

// ---- Text

export const fmtDur = ( m ) => {
	m = Math.round( m );
	if ( m < 60 ) {
		return sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), m );
	}
	const h = Math.floor( m / 60 );
	const r = m % 60;
	const hours = sprintf( /* translators: %d: hours. */ _n( '%d hour', '%d hours', h, 'bookalia' ), h );
	return r ? hours + ' ' + sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), r ) : hours;
};

// Cents to "$120" or "$99.50", with the currency from general settings and the marks from Settings, Formats.
export const money = ( cents, setup ) => formatMoney( cents, setup );

// A typed amount ("120", "99.5") to cents, or NaN. Same rounding as the server.
export const toCents = ( text, setup ) => {
	const t = String( text === undefined || text === null ? '' : text )
		.trim()
		// "12,50" and "1.234,50": a comma before the cents.
		.replace( /^([\d.\s]*),(\d{1,2})$/, ( all, whole, part ) => whole.replace( /\./g, '' ) + '.' + part )
		.replace( /[,\s]/g, '' );
	if ( ! /^\d*(\.\d*)?$/.test( t ) || t === '' || t === '.' ) {
		return NaN;
	}
	const places = setup && setup.decimals === 0 ? 0 : 2;
	const [ w, f = '' ] = t.split( '.' );
	const frac = ( f + '000' ).slice( 0, places + 1 );
	let cents = ( parseInt( w || '0', 10 ) * Math.pow( 10, places ) ) + ( places ? parseInt( frac.slice( 0, places ), 10 ) : 0 );
	if ( parseInt( frac.charAt( places ), 10 ) >= 5 ) {
		cents += 1;
	}
	return cents;
};

export const currencyLabel = ( label, setup ) => label + ' (' + ( ( setup && setup.symbol ) || '$' ) + ')';

// Soft tint and strong colour for a staff avatar, from the staff colour or a fixed set.
const AV = [ '#5B4BF5', '#E0457B', '#2563EB', '#A16207', '#0E7C86', '#16A34A' ];
export const avStyle = ( person, j ) => {
	const c = ( person && /^#[0-9a-f]{6}$/i.test( person.color || '' ) && person.color ) || AV[ ( ( person && person.id ) || 0 ) % AV.length ];
	return { background: c + '29', color: c, border: '2px solid var(--glass2)', marginInlineStart: j ? -8 : 0 };
};

// ---- Data

let setupCache = null;

// Currency, modules on, and the extras to pick from. Add-ons can add more.
export function useSetup( stamp ) {
	const [ setup, setSetup ] = useState( setupCache );
	useEffect( () => {
		let live = true;
		api( 'services/setup' )
			.then( ( d ) => {
				setupCache = d;
				if ( live ) {
					setSetup( d );
				}
			} )
			.catch( () => {} );
		return () => {
			live = false;
		};
	}, [ stamp ] );
	return setup;
}

// ---- Controls

export function Field( { id, label, help, children } ) {
	return (
		<div className="field">
			{ label && <label htmlFor={ id }>{ label }</label> }
			{ children }
			{ help && <span className="ihelp">{ help }</span> }
		</div>
	);
}

export function Stepper( { id, value, onChange, step = 1, min = 0, max = 999, unit, help, label } ) {
	const n = parseInt( value, 10 ) || 0;
	return (
		<Field id={ id } label={ label } help={ help }>
			<div className="stp">
				<button type="button" onClick={ () => onChange( Math.max( min, n - step ) ) } aria-label={ __( 'Less', 'bookalia' ) }>
					−
				</button>
				<input id={ id } type="number" value={ String( value ) } onChange={ ( e ) => onChange( parseInt( e.target.value, 10 ) || 0 ) } />
				{ unit && <span>{ unit }</span> }
				<button type="button" onClick={ () => onChange( Math.min( max, n + step ) ) } aria-label={ __( 'More', 'bookalia' ) }>
					+
				</button>
			</div>
		</Field>
	);
}

export function Select( { id, label, value, options, onChange } ) {
	return (
		<Field id={ id } label={ label }>
			<div className="fsel full">
				<select id={ id } className="tin" value={ String( value ) } onChange={ ( e ) => onChange( e.target.value ) }>
					{ options.map( ( o ) => (
						<option key={ String( o[ 0 ] ) } value={ String( o[ 0 ] ) }>
							{ o[ 1 ] }
						</option>
					) ) }
				</select>
				<Icon d="down" size={ 14 } width={ 2.6 } />
			</div>
		</Field>
	);
}

export function Toggles( { items } ) {
	return (
		<div className="ilist">
			{ items.map( ( x ) => (
				<div className="irow" key={ x.label }>
					<div className="g">
						<div className="il">{ x.label }</div>
						{ x.help && <div className="ihelp">{ x.help }</div> }
					</div>
					<button type="button" className={ 'sw' + ( x.on ? ' on' : '' ) } onClick={ x.toggle } aria-pressed={ x.on } aria-label={ x.label }></button>
				</div>
			) ) }
		</div>
	);
}

export function Seg( { labels, value, onChange } ) {
	return (
		<div className="seg">
			{ labels.map( ( l, i ) => (
				<button type="button" key={ l } className={ 'sb' + ( value === i ? ' on' : '' ) } onClick={ () => onChange( i ) } aria-pressed={ value === i }>
					{ l }
				</button>
			) ) }
		</div>
	);
}

// Chips with Select all and a filter box when the list is long, as in the design.
export function ChipPick( { label, all, sel, onChange, empty } ) {
	const [ q, setQ ] = useState( '' );
	const needle = q.trim().toLowerCase();
	const shown = all.filter( ( o ) => ! needle || o.label.toLowerCase().indexOf( needle ) >= 0 );
	const allOn = all.length > 0 && all.every( ( o ) => sel.indexOf( o.v ) >= 0 );
	const flip = ( v ) => onChange( sel.indexOf( v ) >= 0 ? sel.filter( ( x ) => x !== v ) : sel.concat( [ v ] ) );
	let note = sel.length
		? sprintf( /* translators: 1: how many are picked, 2: how many there are. */ __( '%1$d of %2$d picked', 'bookalia' ), sel.length, all.length )
		: __( 'None picked yet', 'bookalia' );
	if ( needle && ! shown.length ) {
		note += '. ' + sprintf( /* translators: %s: filter text. */ __( 'Nothing matches "%s"', 'bookalia' ), q.trim() );
	}
	if ( ! all.length ) {
		note = empty;
	}
	return (
		<div className="field">
			<div className="lab2">
				<span className="flab">{ label }</span>
				{ all.length > 0 && (
					<button type="button" className="btn sm gh" onClick={ () => onChange( allOn ? [] : all.map( ( o ) => o.v ) ) }>
						{ allOn ? __( 'Clear all', 'bookalia' ) : __( 'Select all', 'bookalia' ) }
					</button>
				) }
			</div>
			{ all.length > 8 && (
				<div className="sbox sm">
					<Icon d="search" size={ 15 } width={ 2 } />
					<input type="search" aria-label={ sprintf( /* translators: %s: what is filtered. */ __( 'Filter %s', 'bookalia' ), label.toLowerCase() ) } placeholder={ __( 'Filter', 'bookalia' ) } value={ q } onChange={ ( e ) => setQ( e.target.value ) } autoComplete="off" />
				</div>
			) }
			{ shown.length > 0 && (
				<div className="pick">
					{ shown.map( ( o ) => {
						const on = sel.indexOf( o.v ) >= 0;
						return (
							<button type="button" key={ o.v } className={ 'opt' + ( on ? ' on' : '' ) } onClick={ () => flip( o.v ) } aria-pressed={ on }>
								{ o.label }
							</button>
						);
					} ) }
				</div>
			) }
			<span className="ihelp">{ note }</span>
		</div>
	);
}

// Footer of a form drawer: summary, note or error, Cancel and Save.
export function Foot( { summary, note, error, onClose, onSave, saveLabel, busy } ) {
	return (
		<Fragment>
			<div className="sum">
				<b>{ summary }</b>
				<span className={ error ? 'err' : 'muted' } role={ error ? 'alert' : undefined }>
					{ error || note }
				</span>
			</div>
			<button type="button" className="btn" onClick={ onClose }>
				{ __( 'Cancel', 'bookalia' ) }
			</button>
			<button type="button" className="btn dk" onClick={ onSave } disabled={ busy }>
				{ saveLabel }
			</button>
		</Fragment>
	);
}
