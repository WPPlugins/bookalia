/**
 * Bookings that overlap on the Day view sit side by side.
 */
const mins = ( hm ) => parseInt( hm.slice( 0, 2 ), 10 ) * 60 + parseInt( hm.slice( 3, 5 ), 10 );

/**
 * Give each booking of one day a column, and say how many columns its group has.
 *
 * @param {Object[]} list Bookings with id, time and duration_min.
 * @return {Object} Booking id => { col, of }.
 */
export function sideBySide( list ) {
	const out = {};
	let group = [];
	let ends = []; // When each column of the group is free again.
	const close = () => {
		group.forEach( ( id ) => {
			out[ id ].of = ends.length;
		} );
		group = [];
		ends = [];
	};
	list.map( ( b ) => ( { id: b.id, from: mins( b.time ), to: mins( b.time ) + Math.max( 15, b.duration_min || 0 ) } ) )
		.sort( ( a, b ) => a.from - b.from || b.to - a.to )
		.forEach( ( b ) => {
			if ( ends.every( ( end ) => end <= b.from ) ) {
				close();
			}
			const free = ends.findIndex( ( end ) => end <= b.from );
			const col = free < 0 ? ends.length : free;
			ends[ col ] = b.to;
			out[ b.id ] = { col, of: 1 };
			group.push( b.id );
		} );
	close();
	return out;
}

/**
 * Where a block sits across its lane.
 *
 * @param {Object} place     From sideBySide().
 * @param {number} place.col Column, from 0.
 * @param {number} place.of  Columns.
 * @return {Object} Style.
 */
export const blockPlace = ( { col, of } = { col: 0, of: 1 } ) => ( {
	insetInlineStart: 'calc(6px + (100% - 12px) * ' + col + ' / ' + of + ')',
	width: 'calc((100% - 12px) / ' + of + ( col < of - 1 ? ' - 3px' : '' ) + ')',
} );
