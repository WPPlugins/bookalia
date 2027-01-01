/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The owner's card on My hours: working days, hours, today's bookings and the Edit and Shifts buttons.
 */
import { createElement } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { initials } from '../../screens';
import { rowOpen } from '../../table';
import { term } from '../../term';
import { DAY_LETTERS, DAY_NAMES, fm, fullName, tint } from './ui';

// Weekdays (0 is Monday) you work. Without own hours: the days the business opens.
export const workDays = ( st, openDays ) => {
	if ( st.custom_hours ) {
		return st.days.filter( ( d ) => d.on ).map( ( d ) => d.weekday );
	}
	return openDays && openDays.length ? openDays : [ 0, 1, 2, 3, 4, 5, 6 ];
};

// `openDays` are the days the business opens.
export default function StaffCard( { st, openDays, onEdit, onShifts } ) {
	const days = workDays( st, openDays );
	const first = st.days.filter( ( d ) => d.on )[ 0 ];
	const hours =
		st.custom_hours && first
			? sprintf(
					/* translators: 1: start time, 2: end time. */ __(
						'%1$s to %2$s',
						'bookalia'
					),
					fm( first.start ),
					fm( first.end )
				)
			: __( 'Business hours', 'bookalia' );
	const shiftInfo = [
		st.custom_hours
			? __( 'Own hours', 'bookalia' )
			: __( 'Business hours', 'bookalia' ),
		sprintf(
			/* translators: %d: number of special days. */ __(
				'%d special',
				'bookalia'
			),
			st.counts.special_days
		),
		sprintf(
			/* translators: %d: number of holidays. */ _n( '%d holiday', '%d holidays', st.counts.days_off, 'bookalia' ),
			st.counts.days_off
		),
	].join( ' · ' );
	const name = fullName( st );

	return (
		<div
			className="card glass"
			style={ { display: 'flex', flexDirection: 'column', gap: 14 } }
			data-staff={ st.id }
			tabIndex={ onEdit ? 0 : undefined }
			data-open={ onEdit ? '1' : undefined }
			onClick={ rowOpen( onEdit ).onClick }
			onKeyDown={ rowOpen( onEdit ).onKeyDown }
		>
			<div style={ { display: 'flex', gap: 12, alignItems: 'center' } }>
				<span
					className="av"
					style={ {
						width: 48,
						height: 48,
						fontSize: 15,
						background: tint( st.color ),
						color: st.color || '#5B4BF5',
						overflow: 'hidden',
					} }
				>
					{ initials( name ) }
				</span>
				<div style={ { flex: 1, minWidth: 0 } }>
					<div style={ { fontWeight: 700, fontSize: 17 } }>
						{ name }
					</div>
					<div className="muted" style={ { fontSize: 13 } }>
						{ st.role_title || __( 'No job title', 'bookalia' ) }
					</div>
				</div>
			</div>
			<div>
				<div className="kn" style={ { marginBottom: 8 } }>
					{ __( 'Working days', 'bookalia' ) }
				</div>
				<div
					style={ {
						display: 'grid',
						gridTemplateColumns: 'repeat(7, minmax(0, 1fr))',
						gap: 6,
					} }
				>
					{ DAY_LETTERS.map( ( l, i ) => {
						const on = days.indexOf( i ) >= 0;
						return (
							<span
								key={ i }
								title={ DAY_NAMES[ i ] }
								aria-label={
									DAY_NAMES[ i ] +
									': ' +
									( on
										? __( 'works', 'bookalia' )
										: __( 'day off', 'bookalia' ) )
								}
								style={ {
									height: 30,
									borderRadius: 10,
									display: 'flex',
									alignItems: 'center',
									justifyContent: 'center',
									fontSize: 12,
									fontWeight: 800,
									background: on
										? tint( st.color )
										: 'var(--fill)',
									color: on
										? st.color || '#5B4BF5'
										: 'var(--mut)',
								} }
							>
								{ l }
							</span>
						);
					} ) }
				</div>
				<div className="muted" style={ { fontSize: 13, marginTop: 8 } }>
					{ hours }
				</div>
			</div>
			<div
				style={ {
					display: 'flex',
					justifyContent: 'space-between',
					alignItems: 'center',
					gap: 8,
					flexWrap: 'wrap',
					paddingTop: 12,
					borderTop: '1px solid var(--line)',
				} }
			>
				<span style={ { fontSize: 13 } }>
					<b>
						{ st.today || 0 } { term( 'booking', 1 === st.today ? 'singular' : 'plural' ) }
					</b>{ ' ' }
					{ __( 'today', 'bookalia' ) } · { shiftInfo }
				</span>
				<div style={ { display: 'flex', gap: 6 } }>
					<button
						type="button"
						className="btn sm gh"
						onClick={ onEdit }
						aria-label={ __( 'Edit your details', 'bookalia' ) }
					>
						{ __( 'Edit', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn sm dk"
						onClick={ onShifts }
						aria-label={ __( 'Your shifts', 'bookalia' ) }
					>
						{ __( 'Shifts', 'bookalia' ) }
					</button>
				</div>
			</div>
		</div>
	);
}
