/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Short messages at the top of the screen. Call flash( text ) from anywhere in the app, or
 * flash( text, 'error' ) when something went wrong: that one gets a red warning sign, not a tick.
 */
import { createElement, createContext, createPortal, useCallback, useContext, useEffect, useRef, useState, Fragment } from '@wordpress/element';
import { Icon } from '../icons';

const ToastContext = createContext( () => {} );

export const useToast = () => useContext( ToastContext );

// Draw the message inside the app root, so it gets the app's colours and sits above the header.
const toastAt = ( el ) => {
	const root = document.querySelector( '.bk' );
	return root ? createPortal( el, root ) : el;
};

export function ToastProvider( { children } ) {
	const [ msg, setMsg ] = useState( '' );
	const [ bad, setBad ] = useState( false );
	const timer = useRef( null );
	const flash = useCallback( ( text, kind ) => {
		const isBad = 'error' === kind;
		setMsg( text );
		setBad( isBad );
		clearTimeout( timer.current );
		// Errors stay a little longer: they usually say what to do next.
		timer.current = setTimeout( () => setMsg( '' ), isBad ? 6000 : 3400 );
	}, [] );
	useEffect( () => () => clearTimeout( timer.current ), [] );

	return (
		<ToastContext.Provider value={ flash }>
			<Fragment>
				{ children }
				{ msg && toastAt( (
					<div className={ bad ? 'toast toast-err' : 'toast' } role={ bad ? 'alert' : 'status' }>
						{ bad
							? <Icon d="alert" size={ 18 } width={ 2.4 } stroke="#EF4444" />
							: <Icon d="tick" size={ 18 } width={ 2.8 } stroke="#22C55E" /> }
						{ msg }
					</div>
				) ) }
			</Fragment>
		</ToastContext.Provider>
	);
}
