/**
 * Picking the most human voice for the setup guide. No WordPress imports, so unit tests can load it.
 */

// Voices that sound like a person: the newer "natural" and "neural" voices most browsers and
// systems have, Siri and Google voices. Old voices in this list sound robotic.
const NATURAL = /natural|neural|premium|enhanced|siri|google|online|wavenet|studio/i;
const ROBOTIC = /espeak|compact|eloquence|zarvox|trinoids|whisper|bad news|bahh|bells|boing|bubbles|cellos|deranged|good news|hysterical|pipe organ|superstar|wobble|jester|organ|albert|fred|junior|ralph|kathy|grandma|grandpa|rocko|shelley|flo|sandy|reed|eddy/i;

/**
 * How human a voice sounds, for picking the best one. Higher is better.
 *
 * @param {SpeechSynthesisVoice} v Voice.
 * @return {number} Score.
 */
function voiceScore( v ) {
	let score = 0;
	if ( NATURAL.test( v.name ) ) {
		score += 10;
	}
	if ( ROBOTIC.test( v.name ) ) {
		score -= 20;
	}
	// Voices from the cloud (Google, Microsoft online) are usually the most natural ones.
	if ( false === v.localService ) {
		score += 3;
	}
	if ( v.default ) {
		score += 1;
	}
	return score;
}

/**
 * The most human voice that fits the language, or null.
 *
 * @param {string} lang Language tag, for example es-ES.
 * @param {Array}  list Voices to pick from (the browser's when left out).
 * @return {SpeechSynthesisVoice|null} Voice.
 */
export function pickVoice( lang, list ) {
	const s = 'undefined' !== typeof window && window.speechSynthesis ? window.speechSynthesis : null;
	const voices = list || ( s ? s.getVoices() : [] ) || [];
	const want = String( lang || 'en' ).toLowerCase().replace( '_', '-' );
	const base = want.split( '-' )[ 0 ];
	const best = ( list ) => list.slice().sort( ( a, b ) => voiceScore( b ) - voiceScore( a ) )[ 0 ] || null;
	const exact = voices.filter( ( v ) => v.lang.toLowerCase().replace( '_', '-' ) === want );
	const near = voices.filter( ( v ) => v.lang.toLowerCase().split( /[-_]/ )[ 0 ] === base );
	return best( exact.concat( near.filter( ( v ) => ! exact.includes( v ) ) ) );
}

// Languages written in their own letters: a line with none of them is not translated yet.
const SCRIPTS = {
	ar: /[\u0600-\u06FF]/,
	ru: /[\u0400-\u04FF]/,
	ja: /[\u3040-\u30FF\u4E00-\u9FFF]/,
	zh: /[\u4E00-\u9FFF]/,
	ko: /[\uAC00-\uD7AF]/,
};

/**
 * The language a line should be read in: the Bookalia language, or English when the line is
 * still English (so an English line never gets a foreign voice).
 *
 * @param {string} text Line.
 * @param {string} lang Bookalia language tag.
 * @return {string} Language tag.
 */
export function lineLang( text, lang ) {
	const base = String( lang || 'en' ).toLowerCase().split( /[-_]/ )[ 0 ];
	const script = SCRIPTS[ base ];
	return script && ! script.test( String( text ) ) ? 'en' : lang;
}
