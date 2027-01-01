/**
 * What the person signed in may do, from the boot data.
 */

/**
 * Whether the person signed in may do this. The owner can do everything; a team member
 * follows their role. Screens with no area (settings and setup) are for the owner only.
 *
 * @param {string} area   Area, like bookings.
 * @param {string} action view, add, edit or delete.
 * @return {boolean} Allowed.
 */
export const can = ( area, action = 'view' ) => {
	const access = ( window.bookaliaAdmin || {} ).access;
	if ( ! access || access.admin ) {
		return true;
	}
	return !! ( area && access.can && access.can[ area ] && access.can[ area ].indexOf( action ) >= 0 );
};

/**
 * Whether the person signed in sees all bookings, not only their own (an add-on can limit that).
 *
 * @return {boolean} All bookings.
 */
export const seesAll = () => ! ( ( window.bookaliaAdmin || {} ).access || {} ).own;

/**
 * Whether the person signed in may delete a customer. It also changes their bookings and payments.
 *
 * @return {boolean} Allowed.
 */
export const canDeleteCustomer = () => can( 'customers', 'delete' ) && can( 'bookings', 'edit' ) && can( 'payments', 'edit' ) && seesAll();

/**
 * Whether the person signed in may merge customers: the same, and the right to change customers.
 *
 * @return {boolean} Allowed.
 */
export const canMergeCustomers = () => canDeleteCustomer() && can( 'customers', 'view' ) && can( 'customers', 'edit' ) && can( 'bookings', 'view' ) && can( 'invoices', 'view' );
