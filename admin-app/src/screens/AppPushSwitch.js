/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Notifications: the owner's switch "Send reminders by app notification". Customers who turned on
 * reminders in the business's app also get reminders, confirmations, moves and cancellations as
 * app notifications, at the same time as the emails.
 */
import { createElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import api from '../api';
import { useLoad, Switch } from './parts';

export default function AppPushSwitch( { flash } ) {
	const saved = useLoad( 'notifications/app-push' );
	const [ busy, setBusy ] = useState( false );
	if ( ! saved.data ) {
		return null;
	}
	const on = !! saved.data.on;
	const toggle = () => {
		setBusy( true );
		api( 'notifications/app-push', { method: 'POST', data: { on: ! on } } )
			.then( ( d ) => {
				saved.setData( d );
				flash( d.on ? __( 'App reminders are on', 'bookalia' ) : __( 'App reminders are off', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<div className="pref" style={ { margin: '0 8px 8px', gap: 10, alignItems: 'flex-start' } } data-app-push-switch>
			<span style={ { display: 'flex', flexDirection: 'column', gap: 2, minWidth: 0 } }>
				<b style={ { fontSize: 13 } }>{ __( 'Send reminders by app notification', 'bookalia' ) }</b>
				<small className="muted">{ sprintf( /* translators: %s: business word for customers. */ __( 'For %s who turned on reminders in your app, next to the emails.', 'bookalia' ), term( 'customer', 'plural' ) ) }</small>
			</span>
			<Switch on={ on } onClick={ toggle } disabled={ busy } label={ __( 'Send reminders by app notification', 'bookalia' ) } />
		</div>
	);
}
