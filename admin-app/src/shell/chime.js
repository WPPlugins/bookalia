/**
 * A short, soft two note chime for pop-up alerts, made with the browser's WebAudio (no sound
 * file, nothing downloaded). Browsers only allow sound after the person has used the page,
 * so the chime is ready after the first click, tap or key press, and stays quiet before.
 */
let ctx = null;
let ready = false;

const make = () => {
	if ( ctx ) {
		return ctx;
	}
	const Ctx = window.AudioContext || window.webkitAudioContext;
	if ( ! Ctx ) {
		return null;
	}
	try {
		ctx = new Ctx();
	} catch ( e ) {
		ctx = null;
	}
	return ctx;
};

const unlock = () => {
	const c = make();
	if ( ! c ) {
		return;
	}
	const done = () => {
		ready = true;
		window.removeEventListener( 'pointerdown', unlock, true );
		window.removeEventListener( 'keydown', unlock, true );
	};
	if ( 'suspended' === c.state && c.resume ) {
		c.resume()
			.then( done )
			.catch( () => {} );
	} else {
		done();
	}
};

// Listen for the first time the person uses the page.
export const prepareChime = () => {
	if ( ready ) {
		return;
	}
	window.addEventListener( 'pointerdown', unlock, true );
	window.addEventListener( 'keydown', unlock, true );
};

// One soft note: a sine wave that fades in fast and out slowly.
const note = ( c, freq, at, length, volume ) => {
	const osc = c.createOscillator();
	const gain = c.createGain();
	osc.type = 'sine';
	osc.frequency.setValueAtTime( freq, at );
	gain.gain.setValueAtTime( 0.0001, at );
	gain.gain.exponentialRampToValueAtTime( volume, at + 0.02 );
	gain.gain.exponentialRampToValueAtTime( 0.0001, at + length );
	osc.connect( gain );
	gain.connect( c.destination );
	osc.start( at );
	osc.stop( at + length + 0.05 );
};

export const playChime = () => {
	if ( ! ready || ! ctx || 'running' !== ctx.state ) {
		return false;
	}
	const now = ctx.currentTime + 0.01;
	note( ctx, 880, now, 0.35, 0.08 );
	note( ctx, 1318.5, now + 0.12, 0.5, 0.06 );
	return true;
};
