/**
 * How many things Lia has, with no imports so node can test it.
 *
 * The banner summary and the "1 of N" in Lia's bubble both read this, from the same list,
 * so the two numbers always match. Good news counts as one of her things too. When every
 * item is good news (for example "All clear for now"), nothing is waiting: count is 0.
 *
 * @param {Array} list Lia's messages, after the bookalia.admin.nudges filter.
 * @return {{count: number, urgent: number}} Things to show and how many are urgent.
 */
export const nudgeCount = ( list ) => {
	const items = Array.isArray( list ) ? list.filter( Boolean ) : [];
	const waiting = items.some( ( x ) => 'good' !== x.tone );
	return {
		count: waiting ? items.length : 0,
		urgent: items.filter( ( x ) => 'bad' === x.tone ).length,
	};
};
