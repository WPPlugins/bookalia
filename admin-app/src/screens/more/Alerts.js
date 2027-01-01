/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Apps, Pop-up alerts: live alerts at the top of the admin when something happens,
 * the chime, and which kinds pop up. Add-ons add their own kinds. Each person can still turn the sound off for themselves in the bell.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError } from '../parts';
import { useSection, SwitchRow, SaveBar } from './section';
import { term } from '../../term';
import { refreshAlerts } from '../../shell/alerts';

export default function AlertSettings( { flash } ) {
	const s = useSection( 'alerts', __( 'Pop-up alerts saved', 'bookalia' ) );
	if ( ! s.form ) {
		return s.saved.error ? (
			<LoadError message={ s.saved.error } retry={ s.saved.reload } />
		) : (
			<Loading />
		);
	}
	const off = String( s.form.off || '' )
		.split( ',' )
		.filter( Boolean );
	const toggle = ( key ) =>
		s.set( {
			off: ( off.indexOf( key ) >= 0
				? off.filter( ( k ) => k !== key )
				: off.concat( key )
			).join( ',' ),
		} );
	return (
		<Fragment>
			<div className="ilist">
				<SwitchRow
					label={ __( 'Pop-up alerts', 'bookalia' ) }
					help={ sprintf(
						/* translators: %s: business word, like booking or appointment. */
						__(
							'A short alert at the top of the screen for 10 seconds when something happens, like a new %s.',
							'bookalia'
						),
						term( 'booking' )
					) }
					on={ s.form.popups }
					onClick={ () => s.set( { popups: ! s.form.popups } ) }
				/>
				<SwitchRow
					label={ __( 'Sound', 'bookalia' ) }
					help={ __(
						'A soft chime when an alert comes in. Each person can turn it off in the bell menu.',
						'bookalia'
					) }
					on={ s.form.sound }
					disabled={ ! s.form.popups }
					onClick={ () => s.set( { sound: ! s.form.sound } ) }
				/>
			</div>
			<h3 style={ { margin: '6px 0 0', fontSize: 15 } }>
				{ __( 'Show alerts for', 'bookalia' ) }
			</h3>
			<div className="ilist">
				{ ( s.form.kinds || [] ).map( ( k ) => (
					<SwitchRow
						key={ k.key }
						label={ k.label }
						on={ off.indexOf( k.key ) < 0 }
						disabled={ ! s.form.popups }
						onClick={ () => toggle( k.key ) }
					/>
				) ) }
			</div>
			<SaveBar
				busy={ s.busy }
				error={ s.errors.form }
				onSave={ () => s.save( flash ).then( refreshAlerts ) }
			/>
		</Fragment>
	);
}
