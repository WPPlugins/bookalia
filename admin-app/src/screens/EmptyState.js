/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The empty state every list uses: Lia, a short title, a friendly line and an optional button.
 * Add-on screens use the same one through window.bookaliaAdminUI.EmptyState.
 *
 *   <EmptyState pose="wave" title="No bookings yet" text="Lia is keeping your calendar ready." action={ <button … /> } />
 *
 * compact puts Lia beside the text, for small spaces like a calendar day or a search box.
 * Poses: wave, sit, point, sleep, cheer, search.
 */
import { createElement } from '@wordpress/element';
import Lia from '../Lia';

export default function EmptyState( { pose = 'wave', title, text, action, children, compact = false, card = true, className = '', role } ) {
	const cls = [ compact ? 'lia-empty compact' : 'lia-empty emptyc', card && ! compact ? 'card glass' : '', className ].filter( Boolean ).join( ' ' );
	return (
		<section className={ cls } role={ role }>
			<Lia pose={ pose } size={ compact ? 64 : 116 } />
			<div className="lia-txt">
				{ title && <b className="lia-t">{ title }</b> }
				{ text && <span className="muted lia-s">{ text }</span> }
				{ ( action || children ) && <div className="lia-act">{ action }{ children }</div> }
			</div>
		</section>
	);
}
