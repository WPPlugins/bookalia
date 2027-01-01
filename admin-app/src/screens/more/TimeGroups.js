/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, General, Booking form times: when Morning, Afternoon, Evening and Night start.
 * The website form and the New booking drawer group free times this way.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError, SwitchEnd } from '../parts';
import { clockText, groupNames } from '../../prefs';
import { useSection, SaveBar } from './section';
import { term } from '../../term';

const KEYS = [ 'morning', 'afternoon', 'evening', 'night' ];

export default function TimeGroups( { flash } ) {
	const s = useSection( 'time-groups', sprintf( /* translators: %s: business word, like service or client. */ __( '%s form times saved', 'bookalia' ), term( 'booking', 'singular', true ) ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const names = groupNames();
	const on = ( k ) => k === 'morning' || !! s.form[ k + '_on' ];
	const shown = KEYS.filter( on );

	return (
		<Fragment>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Free times are shown in groups so they are easy to scan. Pick when each group starts. A group that is off joins the one before it.', 'bookalia' ) }
			</p>
			<div className="ilist">
				{ KEYS.map( ( k ) => (
					<div key={ k } className="irow">
						<div className="g">
							<label className="il" htmlFor={ 'tg-' + k } style={ { fontWeight: 600 } }>
								{ names[ k ] }
							</label>
							<div className="ihelp">
								{ k === 'morning' ? __( 'Always on. Times before Morning starts go to Night when Night is on.', 'bookalia' ) : __( 'Starts at', 'bookalia' ) }
							</div>
							{ s.errors[ k ] && (
								<div className="err" role="alert">
									{ s.errors[ k ] }
								</div>
							) }
						</div>
						<div style={ { display: 'flex', alignItems: 'center', gap: 12 } }>
							<input id={ 'tg-' + k } className="tin" type="time" step="900" value={ s.form[ k ] } disabled={ ! on( k ) } onChange={ ( e ) => s.set( { [ k ]: e.target.value } ) } style={ { width: 130 } } />
							{ k !== 'morning' && <SwitchEnd on={ on( k ) } label={ names[ k ] } onClick={ () => s.set( { [ k + '_on' ]: ! on( k ) } ) } /> }
						</div>
					</div>
				) ) }
			</div>
			<div className="ihelp" aria-live="polite">
				{ shown
					.map( ( k, i ) => {
						const end = shown[ i + 1 ];
						return end
							? sprintf( /* translators: 1: group name, 2: start time, 3: end time. */ __( '%1$s %2$s to %3$s', 'bookalia' ), names[ k ], clockText( s.form[ k ] ), clockText( s.form[ end ] ) )
							: sprintf( /* translators: 1: group name, 2: start time. */ __( '%1$s from %2$s', 'bookalia' ), names[ k ], clockText( s.form[ k ] ) );
					} )
					.join( ' · ' ) }
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash ) } />
		</Fragment>
	);
}
