/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Cards under an assistant answer: the bookings and customers it found. Tapping a card opens
 * that booking or customer in a drawer on the same screen, so the owner never leaves the chat.
 */
import {
	createElement,
	createPortal,
	Fragment,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import BookingDetail from './bookings/BookingDetail';
import { useBookingSetup, dayLabel } from './bookings/shared';
import { Profile } from './customers/Customers';
import CustomerForm from './customers/CustomerForm';
import Drawer from '../shell/Drawer';
import { term } from '../term';

// Old answers saved an "Open customer" link to the Customers screen: show a card instead.
const OLD_CUSTOMER_LINK = /#\/customers\?id=(\d+)/;
export const customerFromLink = ( l ) => {
	const m = l && l.url ? String( l.url ).match( OLD_CUSTOMER_LINK ) : null;
	if ( ! m ) {
		return null;
	}
	const q = String( l.url ).match( /[?&]q=([^&]*)/ );
	return {
		type: 'customer',
		id: Number( m[ 1 ] ),
		name: q ? decodeURIComponent( q[ 1 ] ) : l.label,
	};
};

function CustomerDrawer( { id, flash, onClose } ) {
	const [ edit, setEdit ] = useState( false );
	const [ stamp, setStamp ] = useState( 0 );
	if ( edit ) {
		return (
			<CustomerForm
				id={ id }
				groups={ [] }
				allTags={ [] }
				flash={ flash }
				onClose={ () => setEdit( false ) }
				onSaved={ () => {
					setEdit( false );
					setStamp( stamp + 1 );
				} }
				onDeleted={ onClose }
			/>
		);
	}
	return (
		<Drawer
			title={ term( 'customer', 'singular', true ) }
			onClose={ onClose }
		>
			<Profile
				key={ stamp }
				id={ id }
				flash={ flash }
				onEdit={ () => setEdit( true ) }
			/>
		</Drawer>
	);
}

function BookingCard( { c, today, onOpen } ) {
	const when = [
		c.date ? dayLabel( c.date, today ) : '',
		c.time ? c.time + ( c.end_time ? ' - ' + c.end_time : '' ) : '',
	]
		.filter( Boolean )
		.join( ', ' );
	return (
		<button
			type="button"
			className="aicard"
			onClick={ onOpen }
			data-aicard="booking"
			data-id={ c.id }
		>
			<span className="aicard-t">
				<b>{ when }</b>
				<span className={ 'pill aicard-s s-' + ( c.status || '' ) }>
					{ c.status_label || c.status }
				</span>
			</span>
			<span className="aicard-m">{ c.customer }</span>
			<span className="aicard-d muted">
				{ [ c.service, c.staff ].filter( Boolean ).join( ' · ' ) }
			</span>
			<span className="aicard-f">
				<span className={ 'aicard-pay' + ( c.paid ? ' paid' : '' ) }>
					{ c.paid
						? __( 'Paid', 'bookalia' )
						: c.pay_label || __( 'Not paid', 'bookalia' ) }
				</span>
				{ c.phone && <span className="muted">{ c.phone }</span> }
			</span>
		</button>
	);
}

function CustomerCard( { c, onOpen } ) {
	const visits = Number( c.visits || 0 );
	return (
		<button
			type="button"
			className="aicard"
			onClick={ onOpen }
			data-aicard="customer"
			data-id={ c.id }
		>
			<span className="aicard-t">
				<b>{ c.name }</b>
				{ c.visits !== undefined && (
					<span className="pill">
						{ sprintf(
							/* translators: %d: number of visits. */ _n( '%d visit', '%d visits', c.visits, 'bookalia' ),
							visits
						) }
					</span>
				) }
			</span>
			{ ( c.phone || c.email ) && (
				<span className="aicard-d muted">
					{ [ c.phone, c.email ].filter( Boolean ).join( ' · ' ) }
				</span>
			) }
			<span className="aicard-f muted">
				{ sprintf(
					/* translators: %s: business word, like client. */ __(
						'Open %s',
						'bookalia'
					),
					term( 'customer' )
				) }
			</span>
		</button>
	);
}

/**
 * @param {Object}   props
 * @param {Array}    props.cards Cards: booking or customer.
 * @param {Function} props.flash Toast.
 */
export default function AssistantCards( { cards, flash } ) {
	const [ open, setOpen ] = useState( null );
	const { setup } = useBookingSetup();
	const list = ( cards || [] ).filter(
		( c ) => c && c.id && ( 'booking' === c.type || 'customer' === c.type )
	);
	if ( ! list.length ) {
		return null;
	}
	const today = setup ? setup.today : '';
	return (
		<Fragment>
			<span className="aicards" role="list">
				{ list.map( ( c ) => (
					<span
						key={ c.type + c.id }
						role="listitem"
						className="aicard-w"
					>
						{ 'booking' === c.type ? (
							<BookingCard
								c={ c }
								today={ today }
								onOpen={ () => setOpen( c ) }
							/>
						) : (
							<CustomerCard
								c={ c }
								onOpen={ () => setOpen( c ) }
							/>
						) }
					</span>
				) ) }
			</span>
			{ open &&
				// The chat panel is glass (a blur), which would hold the drawer inside it: draw the
				// drawer at the top of the admin instead, over the whole screen.
				createPortal(
					'booking' === open.type ? (
						<BookingDetail
							id={ open.id }
							setup={ setup }
							flash={ flash }
							onClose={ () => setOpen( null ) }
							onChanged={ () => {} }
						/>
					) : (
						<CustomerDrawer
							id={ open.id }
							flash={ flash }
							onClose={ () => setOpen( null ) }
						/>
					),
					document.querySelector( '.bk' ) || document.body
				) }
		</Fragment>
	);
}
