/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Opening hours for each day of the week. Used by Business details (Free) and the
 * add-on drawers (through window.bookaliaAdminUI).
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { Switch } from './parts';
import { DAYS } from './locationHours';

export default function HoursEditor( { week, setDay, help } ) {
	const days = DAYS();
	const openDays = week.filter( ( d ) => d.open ).length;

	return (
		<Fragment>
			<div className="ilist">
				{ week.map( ( d, i ) => (
					<div key={ i } className="irow hrow" data-day={ i }>
						<Switch on={ d.open } onClick={ () => setDay( i, { open: ! d.open } ) } label={ sprintf( /* translators: %s: day name. */ __( 'Open on %s', 'bookalia' ), days[ i ][ 0 ] ) } />
						<div className="g">
							<div className="il">{ days[ i ][ 0 ] }</div>
							{ ! d.open && <div className="ihelp">{ __( 'Closed', 'bookalia' ) }</div> }
						</div>
						{ d.open ? (
							<div className="htimes">
								<input
									className="tin"
									type="time"
									step="900"
									value={ d.start }
									onChange={ ( e ) => setDay( i, { start: e.target.value } ) }
									aria-label={ sprintf( /* translators: %s: day name. */ __( '%s opens at', 'bookalia' ), days[ i ][ 0 ] ) }
								/>
								<span className="muted">{ __( 'to', 'bookalia' ) }</span>
								<input
									className="tin"
									type="time"
									step="900"
									value={ d.end }
									onChange={ ( e ) => setDay( i, { end: e.target.value } ) }
									aria-label={ sprintf( /* translators: %s: day name. */ __( '%s closes at', 'bookalia' ), days[ i ][ 0 ] ) }
								/>
							</div>
						) : (
							<span />
						) }
					</div>
				) ) }
			</div>
			<span className="ihelp">
				{ help ? help( openDays ) : openDays
					? sprintf( /* translators: %d: number of days. */ __( 'Open %d days a week. Working hours must fit inside these hours.', 'bookalia' ), openDays )
					: sprintf( /* translators: %s: business word, like service or client. */ __( 'Closed every day. %s cannot book here until you add hours.', 'bookalia' ), term( 'customer', 'plural', true ) ) }
			</span>
		</Fragment>
	);
}
