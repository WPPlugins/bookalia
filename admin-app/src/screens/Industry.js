/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Words and business type (INDUSTRIES-PLAN I1 and I2).
 *
 * Words: the owner's own word for staff, service, customer, booking and location.
 * Business type: pick an industry. It sets up words, rules, form, messages and hours that fit,
 * with no sample data, and one Undo puts the old settings back. Demo data has its own button.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { Icon } from '../icons';
import { tileFor } from '../screens';
import { can } from '../access';
import { term, setTerms, capital } from '../term';
import { useLoad, Loading, LoadError } from './parts';
import DemoCard from '../setup/DemoCard';

const ORDER = [ 'staff', 'service', 'customer', 'booking', 'location' ];
const ICONS = { staff: 'idcard', service: 'tag', customer: 'users', booking: 'cal', location: 'pin' };

// Reload so the menu and every screen use the new words.
const reloadSoon = () => window.setTimeout( () => window.location.reload(), 700 );
// Whether the words changed, so the menu needs a reload to show them.
const wordsChanged = ( result ) => result.words > 0;

const placeName = ( place ) =>
	( {
		business: __( 'At the business', 'bookalia' ),
		online: __( 'Online', 'bookalia' ),
		/* translators: %s: the word for customer, like "client". */
		customer: sprintf( __( 'At the address of the %s', 'bookalia' ), term( 'customer' ) ),
	} )[ place ] || '';

/**
 * Settings, General, Words.
 *
 * @param {Object}   props
 * @param {Function} props.flash Show a message.
 */
export function Words( { flash } ) {
	const saved = useLoad( 'settings/terms' );
	const [ form, setForm ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data.custom );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const defaults = saved.data.defaults;
	const set = ( key, f, value ) => setForm( Object.assign( {}, form, { [ key ]: Object.assign( {}, form[ key ], { [ f ]: value } ) } ) );
	const word = ( key, f ) => String( ( form[ key ] && form[ key ][ f ] ) || '' ).trim() || defaults[ key ][ f ];
	const changed = ORDER.some( ( k ) => form[ k ] && ( form[ k ].singular || form[ k ].plural ) );

	const save = ( words ) => {
		setSaving( true );
		api( 'settings/terms', { method: 'PUT', data: { words } } )
			.then( ( json ) => {
				saved.setData( json );
				setForm( json.custom );
				setTerms( json.terms );
				setError( '' );
				flash( __( 'Words saved', 'bookalia' ) );
				reloadSoon();
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setSaving( false ) );
	};
	const reset = () => {
		const empty = {};
		ORDER.forEach( ( k ) => ( empty[ k ] = { singular: '', plural: '' } ) );
		save( empty );
	};

	return (
		<Fragment>
			<div className="inset" style={ { padding: '14px 16px', fontSize: 14 } }>
				<span className="muted">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Use the words your %s know. A gym can say trainer and member, a law firm lawyer and client. Leave a box empty to keep the word shown in grey.', 'bookalia' ), term( 'customer', 'plural' ) ) }</span>
			</div>
			<div className="wordl">
				{ ORDER.filter( ( k ) => defaults[ k ] ).map( ( k ) => (
					<div key={ k } className="wordr">
						<div className="wordh">
							<span className="tile" style={ tileFor( '#5F6079' ) }>
								<Icon d={ ICONS[ k ] } size={ 16 } width={ 2 } />
							</span>
							<span style={ { minWidth: 0 } }>
								<b style={ { display: 'block' } }>{ capital( defaults[ k ].plural ) }</b>
								<small className="muted">{ defaults[ k ].label }</small>
							</span>
						</div>
						<div className="field">
							<label htmlFor={ 'w-' + k + '-1' }>{ __( 'One', 'bookalia' ) }</label>
							<input id={ 'w-' + k + '-1' } className="tin" type="text" maxLength={ 40 } placeholder={ defaults[ k ].singular } value={ form[ k ].singular } onChange={ ( e ) => set( k, 'singular', e.target.value ) } autoComplete="off" />
						</div>
						<div className="field">
							<label htmlFor={ 'w-' + k + '-2' }>{ __( 'More than one', 'bookalia' ) }</label>
							<input id={ 'w-' + k + '-2' } className="tin" type="text" maxLength={ 40 } placeholder={ defaults[ k ].plural } value={ form[ k ].plural } onChange={ ( e ) => set( k, 'plural', e.target.value ) } autoComplete="off" />
						</div>
					</div>
				) ) }
			</div>
			<div className="inset" style={ { padding: '12px 16px', fontSize: 14 } } aria-live="polite">
				<b style={ { display: 'block', marginBottom: 4 } }>{ __( 'How it looks', 'bookalia' ) }</b>
				<span className="muted">
					{ [
						/* translators: %s: business word, like service or client. */
						sprintf( __( 'New %s', 'bookalia' ), word( 'booking', 'singular' ) ),
						/* translators: %s: business word, like service or client. */
						sprintf( __( 'All %s', 'bookalia' ), word( 'customer', 'plural' ) ),
						capital( word( 'staff', 'plural' ) ),
						/* translators: %s: business word, like service or client. */
						sprintf( __( 'Pick a %s', 'bookalia' ), word( 'service', 'singular' ) ),
					].join( ' · ' ) }
				</span>
			</div>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn dk" onClick={ () => save( form ) } disabled={ saving }>
					{ saving ? __( 'Saving...', 'bookalia' ) : __( 'Save words', 'bookalia' ) }
				</button>
				{ changed && (
					<button type="button" className="btn" onClick={ reset } disabled={ saving }>
						{ __( 'Use the usual words', 'bookalia' ) }
					</button>
				) }
			</div>
		</Fragment>
	);
}

/**
 * The industry picker: search, group chips and a grid of cards. Used in setup and Settings.
 *
 * @param {Object}   props
 * @param {Object}   props.data   GET /presets.
 * @param {string}   props.value  Picked preset id.
 * @param {Function} props.onPick Called with a preset id.
 */
export function TypePicker( { data, value, onPick } ) {
	const [ q, setQ ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const s = q.trim().toLowerCase();
	const items = data.items.filter( ( p ) => ( ! group || p.group === group ) && ( ! s || p.name.toLowerCase().indexOf( s ) >= 0 ) );
	const groupName = ( id ) => ( data.groups.find( ( g ) => g.id === id ) || {} ).name || '';

	return (
		<div className="typep">
			<div className="sbox">
				<Icon d="search" size={ 18 } width={ 2 } />
				<input type="search" placeholder={ __( 'Search, like gym or lawyer', 'bookalia' ) } aria-label={ __( 'Search business types', 'bookalia' ) } value={ q } onChange={ ( e ) => setQ( e.target.value ) } autoComplete="off" />
			</div>
			<div className="pick" role="group" aria-label={ __( 'Business groups', 'bookalia' ) }>
				<button type="button" className={ 'opt' + ( group ? '' : ' on' ) } aria-pressed={ ! group } onClick={ () => setGroup( '' ) }>
					{ __( 'All', 'bookalia' ) }
				</button>
				{ data.groups.map( ( g ) => (
					<button key={ g.id } type="button" className={ 'opt' + ( group === g.id ? ' on' : '' ) } aria-pressed={ group === g.id } onClick={ () => setGroup( g.id ) }>
						{ g.name }
					</button>
				) ) }
			</div>
			<div className="typeg" role="radiogroup" aria-label={ __( 'Business type', 'bookalia' ) }>
				{ items.map( ( p ) => {
					const on = p.id === value;
					const words = [ p.words.staff, p.words.customer, p.words.service ].filter( Boolean ).map( ( w ) => w.plural );
					return (
						<button key={ p.id } type="button" role="radio" aria-checked={ on } className={ 'typec' + ( on ? ' on' : '' ) } onClick={ () => onPick( p.id ) }>
							<span className="tile" style={ tileFor( p.color ) }>
								<Icon d={ p.icon } size={ 18 } width={ 2 } />
							</span>
							<span className="g">
								<b>{ p.name }</b>
								<small>{ words.length ? words.map( capital ).join( ', ' ) : groupName( p.group ) }</small>
							</span>
							{ on && (
								<span className="typeck" aria-hidden="true">
									<Icon d="tick" size={ 14 } width={ 3 } />
								</span>
							) }
						</button>
					);
				} ) }
				{ ! items.length && <div className="muted" style={ { padding: 12 } }>{ __( 'Nothing matches. Try another word, or pick Other later in Settings.', 'bookalia' ) }</div> }
			</div>
		</div>
	);
}

/**
 * What choosing a type sets up, with the words choice. It adds no samples.
 *
 * @param {Object}   props
 * @param {Object}   props.preset  Preset summary.
 * @param {Object}   props.opts    words.
 * @param {Function} props.setOpts Change the choices.
 */
export function TypePreview( { preset, opts, setOpts } ) {
	if ( ! preset ) {
		return null;
	}
	const w = preset.words;
	const pairs = ORDER.filter( ( k ) => w[ k ] ).map( ( k ) => capital( term( k, 'plural' ) ) + ' → ' + capital( w[ k ].plural ) );
	const rows = [
		[
			/* translators: %s: business word, like booking or appointment. */
			sprintf( __( '%s rules', 'bookalia' ), term( 'booking', 'singular', true ) ),
			preset.rules.text,
		],
		[
			/* translators: %s: business word, like service or lesson. */
			sprintf( __( 'New %s', 'bookalia' ), term( 'service', 'plural' ) ),
			sprintf(
				/* translators: 1: minutes, 2: minutes, 3: where. */
				__( 'Start at %1$d minutes with %2$d minutes free after. Where: %3$s.', 'bookalia' ),
				preset.service.length,
				preset.service.after,
				preset.places.slice( 0, 1 ).map( placeName ).join( ', ' )
			),
		],
		[ __( 'Opening hours', 'bookalia' ), preset.hoursText ],
		[
			__( 'Reminders', 'bookalia' ),
			/* translators: 1: time, like "1 day", 2: time, like "2 hours". */
			sprintf( __( '%1$s and %2$s before, with words that fit', 'bookalia' ), preset.reminders[ 0 ], preset.reminders[ 1 ] ),
		],
	];
	if ( preset.questions.length ) {
		rows.push( [ __( 'Form fields', 'bookalia' ), preset.questions.join( ', ' ) ] );
	}
	return (
		<div className="inset typev">
			<label className="typeo">
				<input type="checkbox" checked={ opts.words } onChange={ () => setOpts( Object.assign( {}, opts, { words: ! opts.words } ) ) } />
				<span>
					<b>{ __( 'Use these words', 'bookalia' ) }</b>
					<small className="muted">{ pairs.length ? pairs.join( ', ' ) : __( 'This type keeps the usual words.', 'bookalia' ) }</small>
				</span>
			</label>
			<div>
				<b style={ { display: 'block', fontSize: 14, marginBottom: 6 } }>{ __( 'We set up', 'bookalia' ) }</b>
				<ul className="typel" style={ { paddingInlineStart: 0 } }>
					{ rows.map( ( r ) => (
						<li key={ r[ 0 ] }>
							<b>{ r[ 0 ] }</b>
							<span className="muted">{ r[ 1 ] }</span>
						</li>
					) ) }
				</ul>
			</div>
			{ preset.suggest.length > 0 && (
				<div>
					<b style={ { display: 'block', fontSize: 14, marginBottom: 6 } }>{ __( 'Features that suit this type', 'bookalia' ) }</b>
					<div style={ { display: 'flex', flexWrap: 'wrap', gap: 6 } }>
						{ preset.suggest.map( ( f ) => (
							<span key={ f.id } className="pill p-done">
								{ f.name }
							</span>
						) ) }
					</div>
				</div>
			) }
			{ preset.notes.map( ( n ) => (
				<small key={ n } className="muted" style={ { display: 'block' } }>
					{ n }
				</small>
			) ) }
			<small className="muted" style={ { display: 'block' } }>
				{ sprintf( /* translators: 1, 2: business words, like services and clients. */ __( 'No sample %1$s or %2$s are added. Use Add demo data for that.', 'bookalia' ), term( 'service', 'plural' ), term( 'customer', 'plural' ) ) }
			</small>
		</div>
	);
}

/**
 * What changed after a type was picked, with Undo.
 *
 * @param {Object}   props
 * @param {Object}   props.result POST presets/apply added.
 * @param {boolean}  props.busy   Saving.
 * @param {Function} props.onUndo Undo. Leave out to hide the button.
 */
export function ApplyResult( { result, busy, onUndo } ) {
	if ( ! result ) {
		return null;
	}
	return (
		<div className="inset typev" role="status">
			<b style={ { fontSize: 14 } }>{ __( 'Done. Here is what changed:', 'bookalia' ) }</b>
			<ul className="typel" style={ { paddingInlineStart: 0 } }>
				{ result.changes.map( ( c ) => (
					<li key={ c.area }>
						<b>{ c.label }</b>
						<span className="muted">{ c.text }</span>
					</li>
				) ) }
			</ul>
			{ ( result.notes || [] ).map( ( n ) => (
				<small key={ n } className="muted" style={ { display: 'block' } }>
					{ n }
				</small>
			) ) }
			{ onUndo && (
				<div>
					<button type="button" className="btn sm" onClick={ onUndo } disabled={ busy }>
						{ __( 'Undo', 'bookalia' ) }
					</button>
				</div>
			) }
		</div>
	);
}

/**
 * Settings, General, Business type.
 *
 * @param {Object}   props
 * @param {Function} props.flash Show a message.
 */
export function BusinessType( { flash } ) {
	const data = useLoad( 'presets' );
	const [ pick, setPick ] = useState( '' );
	const [ opts, setOpts ] = useState( { words: true } );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ result, setResult ] = useState( null );

	useEffect( () => {
		if ( data.data && ! pick ) {
			setPick( data.data.current );
		}
	}, [ data.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	if ( ! data.data ) {
		return data.error ? <LoadError message={ data.error } retry={ data.reload } /> : <Loading />;
	}
	const preset = data.data.items.find( ( p ) => p.id === pick );
	const samples = data.data.samples || {};
	const sampleCount = ( samples.services || 0 ) + ( samples.form_fields || 0 );

	const apply = () => {
		setBusy( true );
		api( 'presets/apply', { method: 'POST', data: { id: pick, words: opts.words } } )
			.then( ( json ) => {
				data.setData( Object.assign( {}, data.data, { current: json.current, samples: json.samples, undo: json.undo } ) );
				setTerms( json.terms );
				setError( '' );
				setResult( json.added );
				flash( __( 'Business type saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const undo = () => {
		setBusy( true );
		api( 'presets/undo', { method: 'POST' } )
			.then( ( json ) => {
				setTerms( json.terms );
				setResult( null );
				flash( __( 'Your earlier settings are back', 'bookalia' ) );
				reloadSoon();
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const remove = () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Remove the suggested form fields and older samples? Anything you added yourself is not touched.', 'bookalia' ) ) ) {
			return;
		}
		setBusy( true );
		api( 'presets/samples', { method: 'DELETE' } )
			.then( ( json ) => {
				data.setData( Object.assign( {}, data.data, { samples: json.samples } ) );
				const n = json.removed.services + json.removed.form_fields + json.removed.categories;
				flash( sprintf( /* translators: %d: number of things removed. */ _n( '%d sample removed', '%d samples removed', n, 'bookalia' ), n ) );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Fragment>
			<div className="muted" style={ { fontSize: 14 } }>
				{ __( 'Pick what fits your business. It sets up words, rules, the form, messages and hours to match. It adds no sample data and never deletes anything. You can undo it.', 'bookalia' ) }
			</div>
			<TypePicker data={ data.data } value={ pick } onPick={ ( id ) => {
				setPick( id );
				setResult( null );
			} } />
			{ result ? <ApplyResult result={ result } busy={ busy } onUndo={ data.data.undo && can( 'services', 'edit' ) ? undo : null } /> : <TypePreview preset={ preset } opts={ opts } setOpts={ setOpts } /> }
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				{ ! result && (
					<button type="button" className="btn dk" onClick={ apply } disabled={ busy || ! pick || ! can( 'services', 'edit' ) }>
						{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Use this business type', 'bookalia' ) }
					</button>
				) }
				{ result && wordsChanged( result ) && (
					<button type="button" className="btn dk" onClick={ () => window.location.reload() }>
						{ __( 'Show the new words', 'bookalia' ) }
					</button>
				) }
				{ sampleCount > 0 && (
					<button type="button" className="btn gh rd" onClick={ remove } disabled={ busy || ! can( 'services', 'edit' ) || ! can( 'services', 'delete' ) }>
						{ sprintf( /* translators: %d: number of samples. */ _n( 'Remove %d sample', 'Remove %d samples', sampleCount, 'bookalia' ), sampleCount ) }
					</button>
				) }
			</div>
			{ /* A new business type has its own demo plan: load it again when the type changes. */ }
			<DemoCard key={ ( data.data && data.data.current ) || 'none' } flash={ flash } title={ __( 'Demo data', 'bookalia' ) } />
		</Fragment>
	);
}
