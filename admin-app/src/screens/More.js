/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The More page on phones: every screen that is not in the bottom tab bar.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon } from '../icons';
import { MORE_ITEMS, screenIcon, tileFor } from '../screens';
import { hasScreen } from './registry';
import { iconFor } from '../shell/Sidebar';

export default function More( { go } ) {
	const boot = window.bookaliaAdmin || {};
	return (
		<div className="cgrid" style={ { gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: 10 } }>
			{ MORE_ITEMS.filter( ( m ) => hasScreen( m[ 0 ] ) ).map( ( m ) => (
				<button key={ m[ 0 ] } type="button" className="morebtn" onClick={ () => go( m[ 0 ] ) }>
					<span className="tile" style={ tileFor( m[ 4 ] ) }>
						<Icon d={ iconFor( m[ 0 ] ) || screenIcon( m[ 0 ], m[ 3 ] ) } size={ 16 } width={ 2.2 } />
					</span>
					{ m[ 1 ] }
					<span className="muted" style={ { fontSize: 12, fontWeight: 500 } }>
						{ m[ 2 ] }
					</span>
				</button>
			) ) }
			{ boot.adminUrl && (
				<a className="morebtn wpback" href={ boot.adminUrl } style={ { gridColumn: '1 / -1', flexDirection: 'row', alignItems: 'center' } }>
					<Icon d="wpback" size={ 20 } />
					{ __( 'Back to WordPress', 'bookalia' ) }
				</a>
			) }
		</div>
	);
}
