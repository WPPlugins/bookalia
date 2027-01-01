/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Right side drawer with a scrim, sticky header, numbered sections and a sticky footer.
 * On phones the same drawer slides up from the bottom (see admin.css).
 */
import { createElement, Fragment, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon } from '../icons';

export function Section( { n, title, children } ) {
	return (
		<div className="dsec">
			<h3>
				<span className="stn">{ n }</span>
				{ title }
			</h3>
			{ children }
		</div>
	);
}

export default function Drawer( { title, help, wide, onClose, footer, actions, children } ) {
	const ref = useRef( null );

	useEffect( () => {
		const before = ref.current ? ref.current.ownerDocument.activeElement : null;
		const first = ref.current && ref.current.querySelector( 'button, input, select, textarea, [tabindex]' );
		if ( first ) {
			first.focus();
		}
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
				return;
			}
			// Tab goes round inside the drawer, not to the page behind it.
			const box = ref.current;
			const at = box ? box.ownerDocument.activeElement : null;
			if ( e.key !== 'Tab' || ! box || ! box.contains( at ) ) {
				return;
			}
			const stops = Array.from( box.querySelectorAll( 'a[href], button, input, select, textarea, [tabindex]' ) ).filter(
				( el ) => ! el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0
			);
			const end = stops[ e.shiftKey ? 0 : stops.length - 1 ];
			if ( stops.length && at === end ) {
				e.preventDefault();
				stops[ e.shiftKey ? stops.length - 1 : 0 ].focus();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => {
			window.removeEventListener( 'keydown', onKey );
			if ( before && before.focus ) {
				before.focus();
			}
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	return (
		<Fragment>
			<button type="button" className="scrim" onClick={ onClose } aria-label={ __( 'Close', 'bookalia' ) } tabIndex="-1"></button>
			<section ref={ ref } className={ 'sheet drawer' + ( wide ? ' wide' : '' ) } role="dialog" aria-modal="true" aria-labelledby="bk-drawer-title">
				<div className="dhead">
					<div style={ { minWidth: 0 } }>
						<h2 id="bk-drawer-title" className="h2" style={ { fontSize: 22 } }>
							{ title }
						</h2>
						{ help && (
							<div className="muted" style={ { fontSize: 13 } }>
								{ help }
							</div>
						) }
					</div>
					{ actions && <div className="dacts">{ actions }</div> }
					<button type="button" className="hb" onClick={ onClose } aria-label={ __( 'Close', 'bookalia' ) }>
						<Icon d="close" size={ 18 } width={ 2.2 } />
					</button>
				</div>
				{ children }
				<div className="dfoot">{ footer }</div>
			</section>
		</Fragment>
	);
}
