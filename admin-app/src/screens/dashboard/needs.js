/**
 * Dashboard widget states, with no imports so node can test them.
 *
 * The server sends a state for each widget that needs a feature: hidden (the person may not see
 * it) or a `needs` that says why it is not ready (the feature is off or not set up yet). A widget
 * with no state is always ready.
 */

/**
 * The state the server gave for a widget.
 *
 * @param {string} id     Widget id.
 * @param {Object} states States by id.
 * @return {{hidden: boolean, needs: Object|null}} State.
 */
export function stateOf( id, states ) {
	const s = states && states[ id ];
	return { hidden: !! ( s && s.hidden ), needs: ( s && s.needs ) || null };
}

/**
 * Widgets the person may see, each with its not-ready state in `needs` (or null).
 *
 * @param {Array}  all    Widgets.
 * @param {Object} states States by id.
 * @return {Array} Widgets.
 */
export function withNeeds( all, states ) {
	return all
		.filter( ( w ) => ! stateOf( w.id, states ).hidden )
		.map( ( w ) => Object.assign( {}, w, { needs: stateOf( w.id, states ).needs || w.needs || null } ) );
}

/**
 * The saved layout without widgets that are gone or not ready. A widget whose feature is turned
 * off later disappears here, and comes back by itself when the feature is ready again.
 *
 * @param {Array}  layout Layout items { id, size }.
 * @param {Object} byId   Widgets by id.
 * @return {Array} Layout items to draw.
 */
export function shownLayout( layout, byId ) {
	return ( layout || [] ).filter( ( x ) => byId[ x.id ] && ! byId[ x.id ].needs );
}

/**
 * Rows for the widget library: ready widgets first, then the ones that are not ready. Such a
 * row is off, its switch is disabled and it says why.
 *
 * @param {Array} all    Widgets with their states.
 * @param {Array} layout Layout items on the dashboard.
 * @return {Array} Rows { w, on, disabled, reason, needs }.
 */
export function libraryRows( all, layout ) {
	const rows = all.map( ( w ) => ( {
		w,
		on: ! w.needs && ( layout || [] ).some( ( x ) => x.id === w.id ),
		disabled: !! w.needs,
		reason: w.needs ? w.needs.reason || '' : '',
		needs: w.needs || null,
	} ) );
	return rows.filter( ( r ) => ! r.disabled ).concat( rows.filter( ( r ) => r.disabled ) );
}
