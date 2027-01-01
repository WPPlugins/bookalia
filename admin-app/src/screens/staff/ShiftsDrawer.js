/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The Shifts drawer: weekly hours with breaks, special days (with "repeat every week")
 * and holidays. All times are wall-clock times at the business. Nothing is saved until
 * "Save shifts".
 */
import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Icon } from '../../icons';
import { tileFor } from '../../screens';
import Drawer from '../../shell/Drawer';
import {
	ChipPick,
	DAY_NAMES,
	Seg,
	Sw,
	SwitchRow,
	TimeSelect,
	fm,
	rangeText,
	todayIso,
} from './ui';
import { term } from '../../term';

const MAX_WEEKS = 52;

// What is wrong with one working day, or ''. Same rules as the server.
export const dayErr = ( d ) => {
	if ( ! d.on ) {
		return '';
	}
	if ( d.end <= d.start ) {
		return __( 'The end time must be after the start time', 'bookalia' );
	}
	const br = d.breaks
		.slice()
		.sort( ( a, b ) => ( a.start < b.start ? -1 : 1 ) );
	for ( let j = 0; j < br.length; j++ ) {
		if ( br[ j ].end <= br[ j ].start ) {
			return __( 'A break must end after it starts', 'bookalia' );
		}
		if ( br[ j ].start < d.start || br[ j ].end > d.end ) {
			return __( 'Breaks must be inside working hours', 'bookalia' );
		}
		if ( j > 0 && br[ j ].start < br[ j - 1 ].end ) {
			return __( 'Breaks must not overlap', 'bookalia' );
		}
	}
	return '';
};

const addDays = ( iso, n ) => {
	const d = new Date( iso + 'T12:00:00Z' );
	d.setUTCDate( d.getUTCDate() + n );
	return d.toISOString().slice( 0, 10 );
};

// Half an hour later, as "HH:MM".
const plus30 = ( hm ) => {
	const [ h, m ] = hm.split( ':' ).map( Number );
	const t = Math.min( 24 * 60, h * 60 + m + 30 );
	return (
		String( Math.floor( t / 60 ) ).padStart( 2, '0' ) +
		':' +
		String( t % 60 ).padStart( 2, '0' )
	);
};

function DayRow( { d, onChange } ) {
	const err = dayErr( d );
	const name = DAY_NAMES[ d.weekday ];
	const setBreak = ( j, patch ) =>
		onChange( {
			breaks: d.breaks.map( ( b, k ) =>
				k === j ? Object.assign( {}, b, patch ) : b
			),
		} );
	const addBreak = () => {
		const last = d.breaks[ d.breaks.length - 1 ];
		let start = last ? plus30( plus30( plus30( last.end ) ) ) : '12:30';
		if ( start < d.start || start >= d.end ) {
			start = d.start;
		}
		onChange( {
			breaks: d.breaks.concat( [ { start, end: plus30( start ) } ] ),
		} );
	};
	return (
		<div className="shrow">
			<div className="shtop">
				<span className="shday">{ name }</span>
				<Sw
					on={ d.on }
					onClick={ () => onChange( { on: ! d.on } ) }
					label={
						d.on
							? sprintf(
									/* translators: %s: day name. */ __(
										'Make %s a day off',
										'bookalia'
									),
									name
								)
							: sprintf(
									/* translators: %s: day name. */ __(
										'Make %s a working day',
										'bookalia'
									),
									name
								)
					}
				/>
				{ d.on ? (
					<div className="shtimes">
						<TimeSelect
							value={ d.start }
							onChange={ ( v ) => onChange( { start: v } ) }
							label={ sprintf(
								/* translators: %s: day name. */ __(
									'%s start',
									'bookalia'
								),
								name
							) }
						/>
						<span className="muted">
							{ __( 'to', 'bookalia' ) }
						</span>
						<TimeSelect
							value={ d.end }
							onChange={ ( v ) => onChange( { end: v } ) }
							label={ sprintf(
								/* translators: %s: day name. */ __(
									'%s end',
									'bookalia'
								),
								name
							) }
						/>
						<button
							type="button"
							className="btn sm gh"
							onClick={ addBreak }
						>
							{ __( '+ Break', 'bookalia' ) }
						</button>
					</div>
				) : (
					<span className="offtxt">
						{ __( 'Day off', 'bookalia' ) }
					</span>
				) }
			</div>
			{ d.on &&
				d.breaks.map( ( b, j ) => (
					<div className="brk" key={ j }>
						<span
							className="muted"
							style={ { fontSize: 13, width: 44 } }
						>
							{ __( 'Break', 'bookalia' ) }
						</span>
						<TimeSelect
							value={ b.start }
							onChange={ ( v ) => setBreak( j, { start: v } ) }
							label={ __( 'Break start', 'bookalia' ) }
						/>
						<span className="muted">
							{ __( 'to', 'bookalia' ) }
						</span>
						<TimeSelect
							value={ b.end }
							onChange={ ( v ) => setBreak( j, { end: v } ) }
							label={ __( 'Break end', 'bookalia' ) }
						/>
						<button
							type="button"
							className="arw"
							onClick={ () =>
								onChange( {
									breaks: d.breaks.filter(
										( x, k ) => k !== j
									),
								} )
							}
							aria-label={ __( 'Remove break', 'bookalia' ) }
						>
							<Icon
								d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"
								size={ 15 }
								width={ 2.2 }
							/>
						</button>
					</div>
				) ) }
			{ !! err && <span className="err">{ err }</span> }
		</div>
	);
}

// The "New special day" form inside the drawer.
function SpecialForm( { form, set, myServices, onCancel, onSave } ) {
	const p = ( patch ) => set( Object.assign( {}, form, patch, { err: '' } ) );
	return (
		<div className="dsec">
			<h3>
				{ form.editIdx >= 0
					? __( 'Edit special day', 'bookalia' )
					: __( 'New special day', 'bookalia' ) }
			</h3>
			<div className="row2">
				<div className="field">
					<label htmlFor="spd-from">
						{ __( 'From', 'bookalia' ) }
					</label>
					<input
						id="spd-from"
						className="tin"
						type="date"
						value={ form.from }
						onChange={ ( e ) =>
							p( {
								from: e.target.value,
								to:
									! form.to ||
									form.to < e.target.value ||
									form.to === form.from
										? e.target.value
										: form.to,
							} )
						}
					/>
				</div>
				<div className="field">
					<label htmlFor="spd-to">{ __( 'To', 'bookalia' ) }</label>
					<input
						id="spd-to"
						className="tin"
						type="date"
						value={ form.to }
						onChange={ ( e ) => p( { to: e.target.value } ) }
					/>
				</div>
			</div>
			<div className="row2" style={ { alignItems: 'center' } }>
				<span className="flab">{ __( 'Hours', 'bookalia' ) }</span>
				<TimeSelect
					value={ form.start }
					onChange={ ( v ) => p( { start: v } ) }
					label={ __( 'Start', 'bookalia' ) }
				/>
				<span className="muted">{ __( 'to', 'bookalia' ) }</span>
				<TimeSelect
					value={ form.end }
					onChange={ ( v ) => p( { end: v } ) }
					label={ __( 'End', 'bookalia' ) }
				/>
			</div>
			<div className="ilist">
				<SwitchRow
					label={ __( 'Add a break', 'bookalia' ) }
					on={ form.break }
					onClick={ () => p( { break: ! form.break } ) }
				/>
				{ form.break && (
					<div className="irow">
						<TimeSelect
							value={ form.break_start }
							onChange={ ( v ) => p( { break_start: v } ) }
							label={ __( 'Break start', 'bookalia' ) }
						/>
						<span className="muted">
							{ __( 'to', 'bookalia' ) }
						</span>
						<TimeSelect
							value={ form.break_end }
							onChange={ ( v ) => p( { break_end: v } ) }
							label={ __( 'Break end', 'bookalia' ) }
						/>
					</div>
				) }
				{ form.editIdx < 0 && (
					<SwitchRow
						label={ __( 'Repeat every week', 'bookalia' ) }
						help={ __(
							'Use the same special hours for many weeks in a row',
							'bookalia'
						) }
						on={ form.repeat }
						onClick={ () => p( { repeat: ! form.repeat } ) }
					/>
				) }
				{ form.editIdx < 0 && form.repeat && (
					<div className="irow">
						<div className="field">
							<label htmlFor="spd-weeks">
								{ __( 'For how many weeks', 'bookalia' ) }
							</label>
							<input
								id="spd-weeks"
								className="tin"
								type="number"
								min="2"
								max={ MAX_WEEKS }
								value={ form.weeks }
								onChange={ ( e ) =>
									p( { weeks: e.target.value } )
								}
							/>
						</div>
					</div>
				) }
			</div>
			<div>
				<div className="flab" style={ { marginBottom: 8 } }>
					{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s on these days', 'bookalia' ), term( 'service', 'plural', true ) ) }
				</div>
				<Seg
					label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s on these days', 'bookalia' ), term( 'service', 'plural', true ) ) }
					value={ form.all_services ? 'all' : 'some' }
					onChange={ ( v ) => p( { all_services: 'all' === v } ) }
					options={ [
						[ 'all', sprintf( /* translators: %s: business word, like service or client. */ __( 'All my %s', 'bookalia' ), term( 'service', 'plural' ) ) ],
						[ 'some', sprintf( /* translators: %s: business word, like service or client. */ __( 'Only some %s', 'bookalia' ), term( 'service', 'plural' ) ) ],
					] }
				/>
			</div>
			{ ! form.all_services && (
				<ChipPick
					label={ term( 'service', 'plural', true ) }
					all={ myServices }
					value={ form.service_ids }
					onChange={ ( v ) => p( { service_ids: v } ) }
				/>
			) }
			<div
				style={ {
					display: 'flex',
					gap: 8,
					alignItems: 'center',
					flexWrap: 'wrap',
				} }
			>
				<span
					className="err"
					style={ { marginInlineEnd: 'auto' } }
					role={ form.err ? 'alert' : undefined }
				>
					{ form.err }
				</span>
				<button type="button" className="btn sm" onClick={ onCancel }>
					{ __( 'Cancel', 'bookalia' ) }
				</button>
				<button type="button" className="btn sm dk" onClick={ onSave }>
					{ __( 'Save special day', 'bookalia' ) }
				</button>
			</div>
		</div>
	);
}

// `path` is the REST route the hours are read from and saved to.
export default function ShiftsDrawer( {
	staff,
	path,
	services,
	title = __( 'Your shifts', 'bookalia' ),
	sub,
	onClose,
	onSaved,
} ) {
	const [ F, setF ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ tab, setTab ] = useState( 0 );
	const [ spf, setSpf ] = useState( null );
	const [ hf, setHf ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ saveError, setSaveError ] = useState( '' );
	const shiftsPath = path;

	useEffect( () => {
		api( shiftsPath )
			.then( ( s ) =>
				setF( {
					custom: s.custom_hours,
					max: s.max_per_day ? String( s.max_per_day ) : '',
					days: s.days,
					special: s.special_days,
					hol: s.days_off,
				} )
			)
			.catch( ( e ) => setLoadError( e.message ) );
	}, [ shiftsPath ] );

	const about = sub || staff.role_title || __( 'No job title', 'bookalia' );

	if ( ! F ) {
		return (
			<Drawer
				title={ title }
				help={ about }
				onClose={ onClose }
				footer={
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Close', 'bookalia' ) }
					</button>
				}
			>
				<div
					className={ loadError ? 'err' : 'muted' }
					role={ loadError ? 'alert' : undefined }
				>
					{ loadError || __( 'Loading…', 'bookalia' ) }
				</div>
			</Drawer>
		);
	}

	const set = ( patch ) => {
		setF( Object.assign( {}, F, patch ) );
		setSaveError( '' );
	};
	const setDay = ( i, patch ) =>
		set( {
			days: F.days.map( ( d, k ) =>
				k === i ? Object.assign( {}, d, patch ) : d
			),
		} );
	const errIdx = F.custom ? F.days.findIndex( ( d ) => !! dayErr( d ) ) : -1;
	const workDays = F.days.filter( ( d ) => d.on ).length;
	const maxBad = F.max !== '' && ! /^\d{1,3}$/.test( String( F.max ).trim() );
	const myServices = services.filter(
		( s ) => staff.service_ids.indexOf( s.id ) >= 0
	);

	const copyMonday = () => {
		const m = F.days[ 0 ];
		set( {
			days: F.days.map( ( d, i ) =>
				0 === i || ! d.on
					? d
					: Object.assign( {}, d, {
							start: m.start,
							end: m.end,
							breaks: m.breaks.map( ( b ) =>
								Object.assign( {}, b )
							),
						} )
			),
		} );
	};

	// The list with what is typed in the form, or null when the form has a mistake.
	const withSpecial = () => {
		const s = spf;
		const weeks = s.repeat && s.editIdx < 0 ? parseInt( s.weeks, 10 ) : 1;
		let err = '';
		if ( ! s.from || ! s.to ) {
			err = __( 'Pick the dates', 'bookalia' );
		} else if ( s.to < s.from ) {
			err = __(
				'The end date must be on or after the start date',
				'bookalia'
			);
		} else if ( s.end <= s.start ) {
			err = __( 'The end time must be after the start time', 'bookalia' );
		} else if (
			s.break &&
			( s.break_end <= s.break_start ||
				s.break_start < s.start ||
				s.break_end > s.end )
		) {
			err = __( 'The break must be inside the hours', 'bookalia' );
		} else if ( ! s.all_services && ! s.service_ids.length ) {
			err = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s', 'bookalia' ), term( 'service' ) );
		} else if ( isNaN( weeks ) || weeks < 1 || weeks > MAX_WEEKS ) {
			err = sprintf(
				/* translators: %d: most weeks. */ __(
					'Repeat it for 1 to %d weeks',
					'bookalia'
				),
				MAX_WEEKS
			);
		}
		const items = [];
		for ( let w = 0; ! err && w < weeks; w++ ) {
			items.push( {
				id: s.editIdx >= 0 ? s.id : 0,
				from: addDays( s.from, 7 * w ),
				to: addDays( s.to, 7 * w ),
				start: s.start,
				end: s.end,
				break: s.break,
				break_start: s.break ? s.break_start : '',
				break_end: s.break ? s.break_end : '',
				all_services: s.all_services,
				service_ids: s.all_services ? [] : s.service_ids,
			} );
		}
		const others = F.special.filter( ( x, i ) => i !== s.editIdx );
		if (
			! err &&
			items.some( ( it ) =>
				others.some( ( x ) => ! ( it.to < x.from || it.from > x.to ) )
			)
		) {
			err = __( 'These dates overlap another special day', 'bookalia' );
		}
		if ( err ) {
			setSpf( Object.assign( {}, s, { err } ) );
			return null;
		}
		return others.concat( items ).sort( ( a, b ) => ( a.from < b.from ? -1 : 1 ) );
	};

	const saveSpecial = () => {
		const special = withSpecial();
		if ( special ) {
			set( { special } );
			setSpf( null );
		}
	};

	const withHoliday = () => {
		let err = '';
		if ( ! String( hf.name ).trim() ) {
			err = __( 'Give it a name, like Annual leave', 'bookalia' );
		} else if ( ! hf.from || ! hf.to ) {
			err = __( 'Pick the dates', 'bookalia' );
		} else if ( hf.to < hf.from ) {
			err = __(
				'The end date must be on or after the start date',
				'bookalia'
			);
		}
		if ( err ) {
			setHf( Object.assign( {}, hf, { err } ) );
			return null;
		}
		return F.hol
				.concat( [
					{
						id: 0,
						name: String( hf.name ).trim(),
						from: hf.from,
						to: hf.to,
						repeat: hf.repeat,
					},
				] )
				.sort( ( a, b ) => ( a.from < b.from ? -1 : 1 ) );
	};

	const saveHoliday = () => {
		const hol = withHoliday();
		if ( hol ) {
			set( { hol } );
			setHf( null );
		}
	};

	const save = () => {
		if ( errIdx >= 0 ) {
			setTab( 0 );
			setSaveError(
				DAY_NAMES[ F.days[ errIdx ].weekday ] +
					': ' +
					dayErr( F.days[ errIdx ] )
			);
			return;
		}
		if ( F.custom && ! workDays ) {
			setTab( 0 );
			setSaveError(
				__( 'Turn on at least one working day', 'bookalia' )
			);
			return;
		}
		if ( maxBad ) {
			setTab( 0 );
			setSaveError(
				sprintf( /* translators: %s: business word, like bookings. */ __( 'Most %s in one day must be a whole number, or empty for no limit', 'bookalia' ), term( 'booking', 'plural' ) )
			);
			return;
		}
		// A form that is still open counts too, so nothing typed gets lost.
		const special = spf ? withSpecial() : F.special;
		const hol = hf ? withHoliday() : F.hol;
		if ( ! special || ! hol ) {
			setTab( special ? 2 : 1 );
			setSaveError( __( 'Finish or cancel the open form first', 'bookalia' ) );
			return;
		}
		setBusy( true );
		api( shiftsPath, {
			method: 'PUT',
			data: {
				custom_hours: F.custom,
				max_per_day: String( F.max ).trim(),
				days: F.days,
				days_off: hol,
				special_days: special,
			},
		} )
			.then( onSaved )
			.catch( ( e ) => setSaveError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	let note = sprintf( /* translators: %s: business word, like bookings. */ __( 'New %s follow these hours straight away.', 'bookalia' ), term( 'booking', 'plural' ) );
	if ( saveError ) {
		note = saveError;
	} else if ( errIdx >= 0 ) {
		note =
			DAY_NAMES[ F.days[ errIdx ].weekday ] +
			': ' +
			dayErr( F.days[ errIdx ] );
	}
	const noteBad = !! saveError || errIdx >= 0;
	const summary = [
		F.custom
			? sprintf(
					/* translators: %d: number of days. */ _n( '%d working day', '%d working days', workDays, 'bookalia' ),
					workDays
				)
			: __( 'Business hours', 'bookalia' ),
		sprintf(
			/* translators: %d: number of special days. */ __(
				'%d special',
				'bookalia'
			),
			F.special.length
		),
		sprintf(
			/* translators: %d: number of holidays. */ _n(
				'%d holiday',
				'%d holidays',
				F.hol.length,
				'bookalia'
			),
			F.hol.length
		),
	].join( ' · ' );

	return (
		<Drawer
			title={ title }
			help={ about }
			onClose={ onClose }
			footer={
				<Fragment>
					<div className="sum">
						<b style={ { display: 'block' } }>{ summary }</b>
						<span
							className={ noteBad ? 'err' : 'muted' }
							style={ { fontSize: 13 } }
							role={ noteBad ? 'alert' : undefined }
						>
							{ note }
						</span>
					</div>
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn dk"
						onClick={ save }
						disabled={ busy }
					>
						{ __( 'Save shifts', 'bookalia' ) }
					</button>
				</Fragment>
			}
		>
			<Seg
				label={ __( 'Shift sections', 'bookalia' ) }
				value={ tab }
				onChange={ setTab }
				options={ [
					[ 0, __( 'Working hours', 'bookalia' ) ],
					[
						1,
						sprintf(
							/* translators: %d: number of special days. */ __(
								'Special days (%d)',
								'bookalia'
							),
							F.special.length
						),
					],
					[
						2,
						sprintf(
							/* translators: %d: number of holidays. */ __(
								'Holidays (%d)',
								'bookalia'
							),
							F.hol.length
						),
					],
				] }
			/>

			{ 0 === tab && (
				<Fragment>
					<div className="ilist">
						<SwitchRow
							label={ __( 'Own working hours', 'bookalia' ) }
							help={
								F.custom
									? __(
											'Set the hours for each day, with breaks.',
											'bookalia'
										)
									: __(
											'Off: the business hours count, on the days the business is open.',
											'bookalia'
										)
							}
							on={ F.custom }
							onClick={ () => set( { custom: ! F.custom } ) }
						/>
					</div>
					{ F.custom && (
						<Fragment>
							<div className="ilist">
								{ F.days.map( ( d, i ) => (
									<DayRow
										key={ d.weekday }
										d={ d }
										onChange={ ( patch ) =>
											setDay( i, patch )
										}
									/>
								) ) }
							</div>
							<div>
								<button
									type="button"
									className="btn sm"
									onClick={ copyMonday }
								>
									{ __(
										'Copy Monday to every working day',
										'bookalia'
									) }
								</button>
							</div>
						</Fragment>
					) }
					<div className="field">
						<label htmlFor="sh-max">
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Most %s in one day', 'bookalia' ), term( 'booking', 'plural' ) ) }
						</label>
						<input
							id="sh-max"
							className="tin"
							type="number"
							min="0"
							max="999"
							placeholder={ __( 'No limit', 'bookalia' ) }
							value={ F.max }
							onChange={ ( e ) => set( { max: e.target.value } ) }
							autoComplete="off"
						/>
						<span className={ maxBad ? 'err' : 'ihelp' }>
							{ maxBad
								? sprintf( /* translators: %s: business word, like bookings. */ __( 'Most %s in one day must be a whole number, or empty for no limit', 'bookalia' ), term( 'booking', 'plural' ) )
								: sprintf( /* translators: %s: business word, like bookings. */ __( 'A day with this many %s is full. Leave it empty for no limit.', 'bookalia' ), term( 'booking', 'plural' ) ) }
						</span>
					</div>
				</Fragment>
			) }

			{ 1 === tab && (
				<Fragment>
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ __(
							'Different hours on certain dates, like a late night before Christmas or a short Saturday.',
							'bookalia'
						) }
					</p>
					{ F.special.length ? (
						<div className="ilist">
							{ F.special.map( ( x, i ) => (
								<div className="lcard" key={ x.from + '-' + i }>
									<span
										className="tile"
										style={ tileFor( '#2563EB' ) }
									>
										{ String(
											parseInt(
												String( x.from ).slice( 8 ),
												10
											) || '?'
										) }
									</span>
									<div className="g">
										<b style={ { display: 'block' } }>
											{ rangeText( x.from, x.to ) }
										</b>
										<span
											className="muted"
											style={ { fontSize: 13 } }
										>
											{ [
												sprintf( /* translators: 1: start time, 2: end time. */ __( '%1$s to %2$s', 'bookalia' ), fm( x.start ), fm( x.end ) ),
												x.break
													? sprintf( /* translators: 1: start time, 2: end time of a break. */ __( 'break %1$s to %2$s', 'bookalia' ), fm( x.break_start ), fm( x.break_end ) )
													: '',
												x.all_services
													? sprintf( /* translators: %s: business word, like services. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) )
													: x.service_ids.length + ' ' + term( 'service', 1 === x.service_ids.length ? 'singular' : 'plural' ),
											]
												.filter( Boolean )
												.join( ' · ' ) }
										</span>
									</div>
									<button
										type="button"
										className="btn sm"
										onClick={ () =>
											setSpf(
												Object.assign( {}, x, {
													editIdx: i,
													repeat: false,
													weeks: '4',
													break_start:
														x.break_start ||
														'12:00',
													break_end:
														x.break_end || '12:30',
													err: '',
												} )
											)
										}
									>
										{ __( 'Edit', 'bookalia' ) }
									</button>
									<button
										type="button"
										className="arw"
										onClick={ () =>
											set( {
												special: F.special.filter(
													( y, k ) => k !== i
												),
											} )
										}
										aria-label={ sprintf(
											/* translators: %s: dates. */ __(
												'Remove special day %s',
												'bookalia'
											),
											rangeText( x.from, x.to )
										) }
									>
										<Icon
											d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"
											size={ 15 }
											width={ 2.2 }
										/>
									</button>
								</div>
							) ) }
						</div>
					) : (
						<div className="inset cbe">
							{ __( 'No special days yet.', 'bookalia' ) }
						</div>
					) }
					{ spf ? (
						<SpecialForm
							form={ spf }
							set={ setSpf }
							myServices={
								myServices.length ? myServices : services
							}
							onCancel={ () => setSpf( null ) }
							onSave={ saveSpecial }
						/>
					) : (
						<div>
							<button
								type="button"
								className="btn sm dk"
								onClick={ () =>
									setSpf( {
										editIdx: -1,
										id: 0,
										from: todayIso(),
										to: todayIso(),
										start: '10:00',
										end: '14:00',
										break: false,
										break_start: '12:00',
										break_end: '12:30',
										all_services: true,
										service_ids: [],
										repeat: false,
										weeks: '4',
										err: '',
									} )
								}
							>
								{ __( '+ Add special day', 'bookalia' ) }
							</button>
						</div>
					) }
				</Fragment>
			) }

			{ 2 === tab && (
				<Fragment>
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ __(
							'Days off. Nobody can book on these days.',
							'bookalia'
						) }
					</p>
					{ F.hol.length ? (
						<div className="ilist">
							{ F.hol.map( ( h, i ) => (
								<div className="lcard" key={ h.from + '-' + i }>
									<span
										className="tile"
										style={ tileFor( '#DC2626' ) }
									>
										{ __( 'Off', 'bookalia' ) }
									</span>
									<div className="g">
										<b style={ { display: 'block' } }>
											{ h.name }
										</b>
										<span
											className="muted"
											style={ { fontSize: 13 } }
										>
											{ rangeText( h.from, h.to ) }
										</span>
									</div>
									{ h.repeat && (
										<span className="pill p-in">
											{ __( 'Every year', 'bookalia' ) }
										</span>
									) }
									<button
										type="button"
										className="arw"
										onClick={ () =>
											set( {
												hol: F.hol.filter(
													( y, k ) => k !== i
												),
											} )
										}
										aria-label={ sprintf(
											/* translators: %s: holiday name. */ __(
												'Remove %s',
												'bookalia'
											),
											h.name
										) }
									>
										<Icon
											d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"
											size={ 15 }
											width={ 2.2 }
										/>
									</button>
								</div>
							) ) }
						</div>
					) : (
						<div className="inset cbe">
							{ __( 'No holidays yet.', 'bookalia' ) }
						</div>
					) }
					{ hf ? (
						<div className="dsec">
							<h3>{ __( 'New holiday', 'bookalia' ) }</h3>
							<div className="field">
								<label htmlFor="hol-name">
									{ __( 'Name', 'bookalia' ) }
								</label>
								<input
									id="hol-name"
									className="tin"
									type="text"
									placeholder={ __(
										'e.g. Annual leave',
										'bookalia'
									) }
									value={ hf.name }
									onChange={ ( e ) =>
										setHf(
											Object.assign( {}, hf, {
												name: e.target.value,
												err: '',
											} )
										)
									}
									autoComplete="off"
								/>
							</div>
							<div className="row2">
								<div className="field">
									<label htmlFor="hol-from">
										{ __( 'From', 'bookalia' ) }
									</label>
									<input
										id="hol-from"
										className="tin"
										type="date"
										value={ hf.from }
										onChange={ ( e ) =>
											setHf(
												Object.assign( {}, hf, {
													from: e.target.value,
													to:
														! hf.to ||
														hf.to <
															e.target.value ||
														hf.to === hf.from
															? e.target.value
															: hf.to,
													err: '',
												} )
											)
										}
									/>
								</div>
								<div className="field">
									<label htmlFor="hol-to">
										{ __( 'To', 'bookalia' ) }
									</label>
									<input
										id="hol-to"
										className="tin"
										type="date"
										value={ hf.to }
										onChange={ ( e ) =>
											setHf(
												Object.assign( {}, hf, {
													to: e.target.value,
													err: '',
												} )
											)
										}
									/>
								</div>
							</div>
							<div className="ilist">
								<SwitchRow
									label={ __(
										'Repeat every year',
										'bookalia'
									) }
									help={ __(
										'Good for Christmas and birthdays',
										'bookalia'
									) }
									on={ hf.repeat }
									onClick={ () =>
										setHf(
											Object.assign( {}, hf, {
												repeat: ! hf.repeat,
											} )
										)
									}
								/>
							</div>
							<div
								style={ {
									display: 'flex',
									gap: 8,
									alignItems: 'center',
									flexWrap: 'wrap',
								} }
							>
								<span
									className="err"
									style={ { marginInlineEnd: 'auto' } }
									role={ hf.err ? 'alert' : undefined }
								>
									{ hf.err }
								</span>
								<button
									type="button"
									className="btn sm"
									onClick={ () => setHf( null ) }
								>
									{ __( 'Cancel', 'bookalia' ) }
								</button>
								<button
									type="button"
									className="btn sm dk"
									onClick={ saveHoliday }
								>
									{ __( 'Save holiday', 'bookalia' ) }
								</button>
							</div>
						</div>
					) : (
						<div>
							<button
								type="button"
								className="btn sm dk"
								onClick={ () =>
									setHf( {
										name: '',
										from: todayIso(),
										to: todayIso(),
										repeat: false,
										err: '',
									} )
								}
							>
								{ __( '+ Add holiday', 'bookalia' ) }
							</button>
						</div>
					) }
				</Fragment>
			) }
		</Drawer>
	);
}
