/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * A side panel an add-on can draw next to the screens (bookalia.admin.chatPanel), opened from
 * the button it adds to the top bar (bookalia.admin.chatButton). Nothing shows without one.
 */
import { createElement } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';

export default function Chat( { onClose } ) {
	const Panel = applyFilters( 'bookalia.admin.chatPanel', null );
	return Panel ? <Panel onClose={ onClose } /> : null;
}
