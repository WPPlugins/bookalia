/**
 * Safe links for the website script. No WordPress imports, so unit tests can load it.
 */

/**
 * A link that stays on this website, or '' (never javascript: or another site). Addresses
 * from page markup can be written by any post author, so they are checked before use.
 *
 * @param {string} u Address.
 * @return {string} Safe address or ''.
 */
export const safeUrl = ( u ) => {
	try {
		const x = new window.URL( String( u || '' ), window.location.href );
		return ( 'https:' === x.protocol || 'http:' === x.protocol ) && x.origin === window.location.origin ? x.href : '';
	} catch ( e ) {
		return '';
	}
};
