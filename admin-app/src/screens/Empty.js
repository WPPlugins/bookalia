/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * A list with nothing in it yet (or a short note when it could not load), with Lia.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import EmptyState from './EmptyState';

export default function Empty( { title, help, pose = 'sit' } ) {
	return <EmptyState pose={ pose } title={ title || __( 'Nothing here yet', 'bookalia' ) } text={ help } />;
}
