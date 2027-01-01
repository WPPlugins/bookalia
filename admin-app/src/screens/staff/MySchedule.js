/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * My hours: the owner's own working days, hours, breaks and days off.
 *
 * This is the owner's own calendar. Add-ons can show their own screen here instead
 * (bookalia.admin.views).
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../../term';
import { useLoad } from './ui';
import StaffCard from './StaffCard';
import ShiftsDrawer from './ShiftsDrawer';
import MyDetails from './MyDetails';

export default function MySchedule( { flash, drawer, openDrawer, closeDrawer } ) {
	const mine = useLoad( 'my-schedule' );
	const [ open, setOpen ] = useState( '' );

	if ( ! mine.data ) {
		return (
			<section
				className="card glass emptyc"
				role={ mine.error ? 'alert' : undefined }
				aria-busy={ ! mine.error }
			>
				{ mine.error ? (
					<Fragment>
						<b style={ { fontSize: 17 } }>
							{ __( 'We could not load this', 'bookalia' ) }
						</b>
						<span className="muted">{ mine.error }</span>
						<button
							type="button"
							className="btn"
							onClick={ mine.reload }
						>
							{ __( 'Try again', 'bookalia' ) }
						</button>
					</Fragment>
				) : (
					<span className="muted">
						{ __( 'Loading…', 'bookalia' ) }
					</span>
				) }
			</section>
		);
	}

	const { staff, services, open_days: openDays } = mine.data;
	const show = ( kind ) => {
		setOpen( kind );
		openDrawer( 'staff' );
	};
	const close = () => {
		setOpen( '' );
		closeDrawer();
	};
	const current = 'staff' === drawer ? open || 'shifts' : '';

	return (
		<Fragment>
			<div
				className="cgrid"
				style={ {
					gridTemplateColumns:
						'repeat(auto-fill, minmax(min(290px, 100%), 1fr))',
				} }
			>
				<StaffCard
					st={ staff }
					openDays={ openDays }
					onEdit={ () => show( 'details' ) }
					onShifts={ () => show( 'shifts' ) }
				/>
			</div>

			<div
				className="inset"
				style={ { padding: '12px 14px', fontSize: 13 } }
			>
				{ __( 'Your hours decide when people can book you.', 'bookalia' ) }
			</div>

			{ 'details' === current && (
				<MyDetails
					staff={ staff }
					services={ services }
					onClose={ close }
					onSaved={ () => {
						close();
						mine.reload();
						flash( __( 'Your details are saved', 'bookalia' ) );
					} }
				/>
			) }
			{ 'shifts' === current && (
				<ShiftsDrawer
					staff={ staff }
					path="my-schedule/shifts"
					services={ services }
					onClose={ close }
					onSaved={ () => {
						close();
						mine.reload();
						flash(
							sprintf(
								/* translators: %s: business word, like bookings. */ __(
									'Your hours are saved. New %s follow them.',
									'bookalia'
								),
								term( 'booking', 'plural' )
							)
						);
					} }
				/>
			) }
		</Fragment>
	);
}

MySchedule.ownsDrawer = true;
