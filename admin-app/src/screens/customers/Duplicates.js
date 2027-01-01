/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customers, "Possible duplicates": groups of customers who look like the same person (same
 * email, same mobile, or a very similar name with a mobile that ends the same). The owner picks
 * two or more, the one to keep and whose detail stays, and merges them. A merge log has Undo
 * for 30 days. There is also "Merge all exact email matches".
 */
import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../../api';
import Drawer from '../../shell/Drawer';
import { initials } from '../../screens';
import { avStyle } from './ui';
import { loc } from '../../locale';
import { term } from '../../term';
import { can, canMergeCustomers } from '../../access';

const REASONS = {
	email: __( 'Same email', 'bookalia' ),
	phone: __( 'Same mobile', 'bookalia' ),
	name_phone: __( 'Similar name and mobile', 'bookalia' ),
};

// The details the owner can pick, with how each one shows.
const yesNo = ( v ) => ( v ? __( 'Yes', 'bookalia' ) : __( 'No', 'bookalia' ) );
const FIELDS = [
	[ 'name', __( 'Name', 'bookalia' ), ( c ) => c.name ],
	[ 'email', __( 'Email', 'bookalia' ), ( c ) => c.email ],
	[ 'phone', __( 'Mobile', 'bookalia' ), ( c ) => c.mobile ],
	[ 'birthday', __( 'Birthday', 'bookalia' ), ( c ) => c.birthday ],
	[ 'gender', __( 'Gender', 'bookalia' ), ( c ) => c.gender ],
	[ 'group', __( 'Group', 'bookalia' ), ( c ) => c.group ],
	[
		'photo',
		__( 'Photo', 'bookalia' ),
		( c ) => ( c.photo_url ? __( 'Has a photo', 'bookalia' ) : '' ),
	],
	[ 'address', __( 'Address', 'bookalia' ), ( c ) => c.address ],
	[ 'account', __( 'Website login', 'bookalia' ), ( c ) => c.account_name ],
	[ 'note', __( 'Notes', 'bookalia' ), ( c ) => c.note ],
	[
		'health_note',
		__( 'Allergies and health', 'bookalia' ),
		( c ) => ( c.health ? __( 'Has health notes', 'bookalia' ) : '' ),
	],
	[
		'marketing_ok',
		__( 'Offers by email', 'bookalia' ),
		( c ) => yesNo( c.marketing_ok ),
	],
	[
		'reminders',
		__( 'Reminder emails', 'bookalia' ),
		( c ) => yesNo( c.reminders ),
	],
];

const when = ( s ) =>
	s
		? new Date( String( s ).replace( ' ', 'T' ) + 'Z' ).toLocaleDateString(
				loc(),
				{ day: 'numeric', month: 'short', year: 'numeric' }
			)
		: '';

function Person( { c, children } ) {
	return (
		<span className="dup-who">
			{ c.photo_url ? (
				<img
					className="av"
					src={ c.photo_url }
					alt=""
					style={ { width: 36, height: 36, objectFit: 'cover' } }
				/>
			) : (
				<span className="av" style={ avStyle( c.name, 36 ) }>
					{ initials( c.name ) }
				</span>
			) }
			<span className="g">
				<b>{ c.name || __( 'No name', 'bookalia' ) }</b>
				<span className="muted">
					{ [ c.email, c.mobile ].filter( Boolean ).join( ' · ' ) ||
						__( 'No email or mobile', 'bookalia' ) }
				</span>
				<span className="muted">
					{ sprintf(
						/* translators: 1: number, 2: business word for booking or bookings. */ __(
							'%1$d %2$s',
							'bookalia'
						),
						c.bookings,
						1 === c.bookings
							? term( 'booking' )
							: term( 'booking', 'plural' )
					) }
					{ c.created_at
						? ' · ' +
							sprintf(
								/* translators: %s: date. */ __(
									'added %s',
									'bookalia'
								),
								when( c.created_at )
							)
						: '' }
				</span>
			</span>
			{ children }
		</span>
	);
}

// Review one group: who to keep and whose detail stays.
function Review( { people, flash, onBack, onMerged } ) {
	const [ keep, setKeep ] = useState( people[ 0 ].id );
	const [ choices, setChoices ] = useState( {} );
	// What the owner picked by hand wins over the defaults that load from the server.
	const [ picks, setPicks ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ sure, setSure ] = useState( false );
	const [ err, setErr ] = useState( '' );

	useEffect( () => {
		const ids = [ keep ].concat(
			people.map( ( c ) => c.id ).filter( ( id ) => id !== keep )
		);
		api( 'customers/merge/preview', { method: 'POST', data: { ids } } )
			.then( ( json ) => setChoices( json.choices || {} ) )
			.catch( ( e ) => setErr( e.message ) );
		setSure( false );
	}, [ keep ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const all = Object.assign( {}, choices, picks );
	const kept = people.find( ( c ) => c.id === keep ) || people[ 0 ];
	const others = people.filter( ( c ) => c.id !== keep );
	const moving = others.reduce( ( n, c ) => n + c.bookings, 0 );
	const go = () => {
		if ( ! sure ) {
			setSure( true );
			return;
		}
		setBusy( true );
		setErr( '' );
		api( 'customers/merge', {
			method: 'POST',
			data: { keep, merge: others.map( ( c ) => c.id ), choices: all },
		} )
			.then( ( json ) => {
				flash( json.message );
				onMerged();
			} )
			.catch( ( e ) => {
				setErr( e.message );
				setBusy( false );
				setSure( false );
			} );
	};

	return (
		<div className="dup-review">
			<button
				type="button"
				className="btn sm dup-back"
				onClick={ onBack }
			>
				{ __( 'Back to the list', 'bookalia' ) }
			</button>
			<h3 className="h2 dup-h">
				{ sprintf(
					/* translators: %s: business word for customer. */ __(
						'Which %s do you keep?',
						'bookalia'
					),
					term( 'customer' )
				) }
			</h3>
			<div
				className="dup-list"
				role="radiogroup"
				aria-label={ sprintf(
					/* translators: %s: business word for customer. */ __(
						'Which %s do you keep?',
						'bookalia'
					),
					term( 'customer' )
				) }
			>
				{ people.map( ( c ) => (
					<label
						key={ c.id }
						className={
							'dup-pick' + ( keep === c.id ? ' on' : '' )
						}
					>
						<input
							type="radio"
							name="dup-keep"
							checked={ keep === c.id }
							onChange={ () => setKeep( c.id ) }
						/>
						<Person c={ c } />
					</label>
				) ) }
			</div>
			<h3 className="h2 dup-h">
				{ __( 'Pick what stays', 'bookalia' ) }
			</h3>
			<p className="muted dup-help">
				{ __(
					'Tags and form answers from everyone are kept. Details that are the same are not shown.',
					'bookalia'
				) }
			</p>
			{ FIELDS.map( ( f ) => {
				const vals = people.map( ( c ) => [ c.id, f[ 2 ]( c ) || '' ] );
				const distinct = vals.filter(
					( v, i ) =>
						vals.findIndex( ( w ) => w[ 1 ] === v[ 1 ] ) === i
				);
				if ( distinct.length < 2 ) {
					return null;
				}
				const opts = distinct.map( ( v ) => [
					v[ 0 ],
					v[ 1 ] || __( 'Empty', 'bookalia' ),
				] );
				if ( 'note' === f[ 0 ] ) {
					opts.push( [ 'both', __( 'Keep all notes', 'bookalia' ) ] );
				}
				const now = undefined !== all[ f[ 0 ] ] ? all[ f[ 0 ] ] : keep;
				// The pick shows on the option with the same value.
				const nowVal =
					'both' === now
						? 'both'
						: ( vals.find( ( v ) => v[ 0 ] === now ) ||
								vals[ 0 ] )[ 1 ];
				return (
					<fieldset key={ f[ 0 ] } className="dup-field">
						<legend>{ f[ 1 ] }</legend>
						{ opts.map( ( o ) => {
							const on =
								'both' === o[ 0 ]
									? 'both' === now
									: 'both' !== now &&
										( vals.find(
											( v ) => v[ 0 ] === o[ 0 ]
										) || [] )[ 1 ] === nowVal;
							return (
								<label
									key={ o[ 0 ] }
									className={
										'dup-opt' + ( on ? ' on' : '' )
									}
								>
									<input
										type="radio"
										name={ 'dup-' + f[ 0 ] }
										checked={ on }
										onChange={ () =>
											setPicks(
												Object.assign( {}, picks, {
													[ f[ 0 ] ]: o[ 0 ],
												} )
											)
										}
									/>
									<span>{ o[ 1 ] }</span>
								</label>
							);
						} ) }
					</fieldset>
				);
			} ) }
			<div className="inset dup-sum" role="status">
				{ sprintf(
					/* translators: 1: number, 2: business word for bookings, 3: name of the kept customer, 4: number of records removed. */
					_n(
						'%1$d %2$s and everything else move to %3$s. %4$d record is removed. You can undo this for 30 days.',
						'%1$d %2$s and everything else move to %3$s. %4$d records are removed. You can undo this for 30 days.',
						others.length,
						'bookalia'
					),
					moving,
					1 === moving
						? term( 'booking' )
						: term( 'booking', 'plural' ),
					kept.name,
					others.length
				) }
			</div>
			{ err && (
				<div className="err" role="alert">
					{ err }
				</div>
			) }
			<div className="dup-acts">
				<button
					type="button"
					className="btn dk"
					disabled={ busy }
					onClick={ go }
				>
					{ sure
						? __( 'Yes, merge them', 'bookalia' )
						: sprintf(
								/* translators: %d: number of customers. */ __(
									'Merge %d into 1',
									'bookalia'
								),
								people.length
							) }
				</button>
				{ sure && (
					<button
						type="button"
						className="btn"
						disabled={ busy }
						onClick={ () => setSure( false ) }
					>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
				) }
			</div>
		</div>
	);
}

function Group( { g, onReview, onDismiss } ) {
	const [ picked, setPicked ] = useState( () =>
		g.customers.map( ( c ) => c.id )
	);
	const toggle = ( id ) =>
		setPicked(
			picked.indexOf( id ) >= 0
				? picked.filter( ( x ) => x !== id )
				: picked.concat( [ id ] )
		);
	return (
		<section
			className="card glass dup-group"
			aria-label={ g.customers.map( ( c ) => c.name ).join( ', ' ) }
		>
			<div className="dup-why">
				{ g.reasons.map( ( r ) => (
					<span key={ r } className="pill p-in">
						{ REASONS[ r ] || r }
					</span>
				) ) }
			</div>
			<div className="dup-list">
				{ g.customers.map( ( c ) => (
					<label
						key={ c.id }
						className={
							'dup-pick' +
							( picked.indexOf( c.id ) >= 0 ? ' on' : '' )
						}
					>
						<input
							type="checkbox"
							checked={ picked.indexOf( c.id ) >= 0 }
							onChange={ () => toggle( c.id ) }
						/>
						<Person c={ c } />
					</label>
				) ) }
			</div>
			<div className="dup-acts">
				<button
					type="button"
					className="btn dk sm"
					disabled={ picked.length < 2 || ! canMergeCustomers() }
					onClick={ () =>
						onReview(
							g.customers.filter(
								( c ) => picked.indexOf( c.id ) >= 0
							)
						)
					}
				>
					{ __( 'Review and merge', 'bookalia' ) }
				</button>
				<button
					type="button"
					className="btn sm"
					disabled={ ! can( 'customers', 'edit' ) }
					onClick={ () => onDismiss( g ) }
				>
					{ __( 'Not the same person', 'bookalia' ) }
				</button>
			</div>
		</section>
	);
}

function Log( { flash, onChanged } ) {
	const [ items, setItems ] = useState( null );
	const [ busy, setBusy ] = useState( 0 );
	const load = () =>
		api( 'customers/merges' )
			.then( ( json ) => setItems( json.items ) )
			.catch( ( e ) => flash( e.message ) );
	useEffect( () => {
		load();
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	if ( ! items ) {
		return <p className="muted">{ __( 'Loading…', 'bookalia' ) }</p>;
	}
	if ( ! items.length ) {
		return <p className="muted">{ __( 'No merges yet.', 'bookalia' ) }</p>;
	}
	const undo = ( m ) => {
		setBusy( m.id );
		api( 'customers/merges/' + m.id + '/undo', { method: 'POST' } )
			.then( ( json ) => {
				flash( json.message );
				onChanged();
				load();
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( 0 ) );
	};
	return (
		<div className="dup-list">
			{ items.map( ( m ) => (
				<div key={ m.id } className="card glass dup-logrow">
					<div className="g">
						<b>
							{ sprintf(
								/* translators: 1: names merged, 2: name kept. */ __(
									'%1$s merged into %2$s',
									'bookalia'
								),
								m.merged.join( ', ' ),
								m.kept
							) }
						</b>
						<span className="muted">
							{ when( m.created_at ) }
							{ 'email' === m.how
								? ' · ' +
									__( 'Same email, all at once', 'bookalia' )
								: '' }
						</span>
					</div>
					{ m.undone && (
						<span className="pill p-mute">
							{ __( 'Undone', 'bookalia' ) }
						</span>
					) }
					{ ! m.undone && m.can_undo && canMergeCustomers() && (
						<button
							type="button"
							className="btn sm"
							disabled={ busy === m.id }
							onClick={ () => undo( m ) }
						>
							{ __( 'Undo', 'bookalia' ) }
						</button>
					) }
					{ ! m.undone && ! m.can_undo && (
						<span className="pill p-mute">
							{ __( 'Final', 'bookalia' ) }
						</span>
					) }
				</div>
			) ) }
		</div>
	);
}

export default function DuplicatesDrawer( { flash, onClose, onChanged } ) {
	const [ tab, setTab ] = useState( 'groups' );
	const [ data, setData ] = useState( null );
	const [ review, setReview ] = useState( null );
	const [ err, setErr ] = useState( '' );
	const [ sureAll, setSureAll ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	const load = () => {
		setData( null );
		api( 'customers/duplicates' )
			.then( setData )
			.catch( ( e ) => setErr( e.message ) );
	};
	useEffect( load, [] );

	const changed = () => {
		setReview( null );
		load();
		onChanged();
	};
	const dismiss = ( g ) =>
		api( 'customers/duplicates/dismiss', {
			method: 'POST',
			data: { ids: g.customers.map( ( c ) => c.id ) },
		} )
			.then( load )
			.catch( ( e ) => flash( e.message ) );
	const mergeAll = () => {
		if ( ! sureAll ) {
			setSureAll( true );
			return;
		}
		setBusy( true );
		api( 'customers/merge/email', { method: 'POST' } )
			.then( ( json ) => {
				flash( json.message );
				setSureAll( false );
				changed();
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const groups = data ? data.groups : [];
	return (
		<Drawer
			title={ __( 'Possible duplicates', 'bookalia' ) }
			help={ sprintf(
				/* translators: %s: business word for customers. */ __(
					'%s who look like the same person',
					'bookalia'
				),
				term( 'customer', 'plural', true )
			) }
			wide
			onClose={ onClose }
			footer={
				<button type="button" className="btn" onClick={ onClose }>
					{ __( 'Close', 'bookalia' ) }
				</button>
			}
		>
			<div className="dbody dup">
				<div className="dup-tabs" role="tablist">
					{ [
						[ 'groups', __( 'Possible duplicates', 'bookalia' ) ],
						[ 'log', __( 'Merge log', 'bookalia' ) ],
					].map( ( t ) => (
						<button
							key={ t[ 0 ] }
							type="button"
							role="tab"
							aria-selected={ tab === t[ 0 ] }
							className={
								'dup-tab' + ( tab === t[ 0 ] ? ' on' : '' )
							}
							onClick={ () => {
								setTab( t[ 0 ] );
								setReview( null );
							} }
						>
							{ t[ 1 ] }
						</button>
					) ) }
				</div>
				{ 'log' === tab && (
					<Log
						flash={ flash }
						onChanged={ () => {
							load();
							onChanged();
						} }
					/>
				) }
				{ 'groups' === tab && review && (
					<Review
						people={ review }
						flash={ flash }
						onBack={ () => setReview( null ) }
						onMerged={ changed }
					/>
				) }
				{ 'groups' === tab && ! review && (
					<Fragment>
						{ err && (
							<div className="err" role="alert">
								{ err }
							</div>
						) }
						{ ! data && ! err && (
							<p className="muted">
								{ __( 'Looking for duplicates…', 'bookalia' ) }
							</p>
						) }
						{ data && data.email_groups > 0 && canMergeCustomers() && (
							<div className="inset dup-bulk">
								<span>
									{ sprintf(
										/* translators: %d: number of groups. */ _n(
											'%d group has exactly the same email.',
											'%d groups have exactly the same email.',
											data.email_groups,
											'bookalia'
										),
										data.email_groups
									) }{ ' ' }
									{ sureAll
										? __(
												'The one with the most visits is kept. Empty details are filled from the others.',
												'bookalia'
											)
										: '' }
								</span>
								<span className="dup-acts">
									<button
										type="button"
										className="btn dk sm"
										disabled={ busy }
										onClick={ mergeAll }
									>
										{ sureAll
											? __(
													'Yes, merge them all',
													'bookalia'
												)
											: __(
													'Merge all exact email matches',
													'bookalia'
												) }
									</button>
									{ sureAll && (
										<button
											type="button"
											className="btn sm"
											disabled={ busy }
											onClick={ () =>
												setSureAll( false )
											}
										>
											{ __( 'Cancel', 'bookalia' ) }
										</button>
									) }
								</span>
							</div>
						) }
						{ data && ! groups.length && (
							<p className="muted dup-none">
								{ sprintf(
									/* translators: %s: business word for customers. */ __(
										'No duplicates found. Your %s list looks tidy.',
										'bookalia'
									),
									term( 'customer' )
								) }
							</p>
						) }
						{ groups.map( ( g ) => (
							<Group
								key={ g.key }
								g={ g }
								onReview={ setReview }
								onDismiss={ dismiss }
							/>
						) ) }
					</Fragment>
				) }
			</div>
		</Drawer>
	);
}
