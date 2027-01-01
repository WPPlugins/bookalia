/**
 * Links like #/settings?s=stripe&focus=stripe_secret open a screen and put the cursor in one field.
 * The AI assistant uses them so people paste keys in the field, never in the chat.
 */

const find = ( key ) => {
	const safe = key.replace( /[^a-z0-9_-]/gi, '' );
	if ( ! safe ) {
		return null;
	}
	return document.querySelector( `#bookalia-admin [name="${ safe }"], #bookalia-admin [data-field="${ safe }"], #bookalia-admin #bk-field-${ safe }` );
};

const run = () => {
	const m = window.location.hash.match( /[?&]focus=([a-z0-9_-]+)/i );
	if ( ! m ) {
		return;
	}
	let tries = 0;
	// The screen loads its settings first, so wait for the field for a few seconds.
	const timer = window.setInterval( () => {
		const field = find( m[ 1 ] );
		tries++;
		if ( field || tries > 30 ) {
			window.clearInterval( timer );
		}
		if ( ! field ) {
			return;
		}
		field.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		if ( 'function' === typeof field.focus ) {
			field.focus( { preventScroll: true } );
		}
		field.classList.add( 'bk-focus-ring' );
		window.setTimeout( () => field.classList.remove( 'bk-focus-ring' ), 2500 );
	}, 150 );
};

export default function startFocusField() {
	run();
	window.addEventListener( 'hashchange', run );
}
