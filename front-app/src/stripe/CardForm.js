/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * React wrapper for the Stripe card form, used in the booking form and on booking pages.
 */
import { createElement, useEffect, useRef } from '@wordpress/element';
import { mountCard } from './card';

export default function CardForm( { cfg, onPaid, onCancel } ) {
	const box = useRef( null );
	useEffect( () => {
		if ( ! box.current || ! cfg ) {
			return undefined;
		}
		return mountCard( box.current, cfg, { onPaid, onCancel } );
	}, [ cfg && cfg.clientSecret ] ); // eslint-disable-line react-hooks/exhaustive-deps
	return <div ref={ box } />;
}
