/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Notifications on your devices, as its own screen (from the profile menu), so team members who
 * cannot open Settings can turn on alerts too.
 */
import { createElement } from '@wordpress/element';
import PushSettings from './PushSettings';

export default function PushScreen( { flash } ) {
	return (
		<div className="col">
			<section className="card glass" style={ { display: 'flex', flexDirection: 'column', gap: 16 } }>
				<PushSettings flash={ flash } />
			</section>
		</div>
	);
}
