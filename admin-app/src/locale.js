/**
 * The language for dates and numbers, with Western digits (like the times we show): Bookalia's
 * own language (boot.lang, which can differ from the WordPress language), else the page's.
 * The browser's own language is not used, so an Arabic admin shows Arabic month names.
 */
export const loc = () => ( ( window.bookaliaAdmin && window.bookaliaAdmin.lang ) || document.documentElement.lang || 'en-US' ) + '-u-nu-latn';

/**
 * Today, or a month, written in that language.
 *
 * @param {Object} opts Intl date options.
 * @return {string} Date text.
 */
export const todayText = ( opts ) => new Date().toLocaleDateString( loc(), opts );
