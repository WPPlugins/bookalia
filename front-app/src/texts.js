/**
 * The owner's own words for the website parts (Customize, Texts). Every label and message
 * goes through text( key, default ): the default is the translated text, and an override
 * the owner typed replaces it on this site. The overrides come from the boot data.
 * An add-on uses the same helper through window.bookaliaFrontUI.text.
 */

const all = () => ( window.bookaliaFront && window.bookaliaFront.texts ) || {};

/**
 * The owner's text for a key, or the default.
 *
 * @param {string} key      Text key, like "form.continue".
 * @param {string} fallback Default text (already translated).
 * @return {string} Text to show.
 */
export function text( key, fallback ) {
	const value = all()[ key ];
	return 'string' === typeof value && '' !== value.trim() ? value : fallback;
}

/**
 * Side text for one booking step: an optional title, description and help line.
 *
 * @param {string} step Step key, like "time".
 * @return {{title: string, desc: string, help: string}} Empty strings when not set.
 */
export function stepText( step ) {
	const one = ( part ) => text( 'steps.' + step + '.' + part, '' );
	return { title: one( 'title' ), desc: one( 'desc' ), help: one( 'help' ) };
}

export default text;
