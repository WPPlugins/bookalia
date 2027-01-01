/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings › Payments: Pay at the shop, and full payment online with Stripe and PayPal.
 * Add-ons can add more ways to pay.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import api from '../api';
import { useLoad, SwitchEnd, Loading, LoadError } from './parts';

function usePayments() {
	const saved = useLoad( 'settings/payments' );
	const [ form, setForm ] = useState( null );
	useEffect( () => {
		if ( saved.data ) {
			setForm( saved.data );
		}
	}, [ saved.data ] );
	return { saved, form, setForm };
}

function Row( { label, help, children } ) {
	return (
		<div className="irow" style={ { flexWrap: 'wrap' } }>
			<div className="g" style={ { flex: '1 1 220px' } }>
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function Section( { flash, keys, render } ) {
	const { saved, form, setForm } = usePayments();
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const save = () => {
		const data = {};
		keys.forEach( ( k ) => ( data[ k ] = form[ k ] ) );
		setBusy( true );
		return api( 'settings/payments', { method: 'POST', data } )
			.then( ( json ) => {
				saved.setData( json );
				setErrors( {} );
				flash( __( 'Payment settings saved', 'bookalia' ) );
				return true;
			} )
			.catch( ( e ) => {
				setErrors( e.fields || {} );
				flash( e.message );
				return false;
			} )
			.finally( () => setBusy( false ) );
	};
	const check = ( gateway ) => {
		save().then( ( ok ) => {
			if ( ! ok ) {
				return;
			}
			setBusy( true );
			api( 'settings/payments/check', { method: 'POST', data: { gateway } } )
				.then( ( r ) => flash( r.message ) )
				.catch( ( e ) => flash( e.message ) )
				.finally( () => setBusy( false ) );
		} );
	};
	const input = ( key, ph, type = 'text' ) => (
		<Fragment>
			<input className="tin" name={ key } type={ type } value={ form[ key ] || '' } placeholder={ ph } onChange={ ( e ) => set( { [ key ]: e.target.value } ) } autoComplete="off" style={ { width: '100%' } } aria-label={ ph } />
			{ errors[ key ] && (
				<div className="err" style={ { fontSize: 13 } }>
					{ errors[ key ] }
				</div>
			) }
			{ ! errors[ key ] && ! form[ key ] && ( form.needs_again || [] ).includes( key ) && (
				<div className="err" style={ { fontSize: 13 } }>
					{ __( 'Bookalia was updated and can not read this key any more. Paste it here again and save.', 'bookalia' ) }
				</div>
			) }
		</Fragment>
	);
	return render( { form, set, save, check, busy, errors, input } );
}

const copyText = ( text, flash ) => {
	if ( window.navigator.clipboard && window.isSecureContext ) {
		window.navigator.clipboard
			.writeText( text )
			.then( () => flash( __( 'Copied', 'bookalia' ) ) )
			.catch( () => flash( text ) );
	} else {
		flash( text );
	}
};

const seg = ( value, opts, onPick, label ) => (
	<div className="seg" role="group" aria-label={ label }>
		{ opts.map( ( o ) => (
			<button key={ o[ 0 ] } type="button" className={ 'sb' + ( value === o[ 0 ] ? ' on' : '' ) } aria-pressed={ value === o[ 0 ] } onClick={ () => onPick( o[ 0 ] ) }>
				{ o[ 1 ] }
			</button>
		) ) }
	</div>
);

export function PayAtShop( { flash } ) {
	return (
		<Section
			flash={ flash }
			keys={ [ 'shop', 'shop_note' ] }
			render={ ( { form, set, save, busy, errors } ) => (
				<Fragment>
					<div className="ilist">
						<Row label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s can pay at the shop', 'bookalia' ), term( 'customer', 'plural', true ) ) } help={ __( 'They book now and pay on the day.', 'bookalia' ) }>
							<SwitchEnd on={ !! form.shop } onClick={ () => set( { shop: ! form.shop } ) } label={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s can pay at the shop', 'bookalia' ), term( 'customer', 'plural', true ) ) } />
							{ errors.shop && <div className="err">{ errors.shop }</div> }
						</Row>
						<Row label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Note on the %s form', 'bookalia' ), term( 'booking' ) ) } help={ __( 'For example: Cash or card on the day.', 'bookalia' ) }>
							<input className="tin" type="text" value={ form.shop_note || '' } onChange={ ( e ) => set( { shop_note: e.target.value } ) } style={ { width: '100%' } } aria-label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Note on the %s form', 'bookalia' ), term( 'booking' ) ) } />
						</Row>
					</div>
					<div>
						<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
							{ __( 'Save changes', 'bookalia' ) }
						</button>
					</div>
				</Fragment>
			) }
		/>
	);
}

export function StripeSettings( { flash } ) {
	return (
		<Section
			flash={ flash }
			keys={ [ 'stripe_on', 'stripe_mode', 'stripe_flow', 'stripe_public', 'stripe_secret', 'stripe_webhook_secret', 'pay_minutes' ] }
			render={ ( { form, set, save, check, busy, input } ) => (
				<Fragment>
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s pay the full price by card, Apple Pay, Google Pay or another way you turn on in Stripe, like Klarna or iDEAL. Use your own Stripe account keys from the Stripe dashboard, under Developers, API keys.', 'bookalia' ), term( 'customer', 'plural', true ) ) }
					</p>
					<div className="ilist">
						<Row label={ __( 'Take card payments with Stripe', 'bookalia' ) }>
							<SwitchEnd on={ !! form.stripe_on } onClick={ () => set( { stripe_on: ! form.stripe_on } ) } label={ __( 'Take card payments with Stripe', 'bookalia' ) } />
						</Row>
						<Row label={ __( 'Mode', 'bookalia' ) } help={ __( 'Use Test with test keys until you are ready.', 'bookalia' ) }>
							{ seg(
								form.stripe_mode,
								[
									[ 'test', __( 'Test', 'bookalia' ) ],
									[ 'live', __( 'Live', 'bookalia' ) ],
								],
								( v ) => set( { stripe_mode: v } ),
								__( 'Mode', 'bookalia' )
							) }
						</Row>
						<Row
							label={ __( 'How people pay', 'bookalia' ) }
							help={
								'page' === form.stripe_flow
									? __( 'They leave your site to pay on Stripe’s page, then come back.', 'bookalia' )
									: __( 'They type their card on your site, in a form that looks like your site. Stripe’s script loads on pages with the booking form or the account.', 'bookalia' )
							}
						>
							{ seg(
								form.stripe_flow || 'element',
								[
									[ 'element', __( 'Card form on your site (recommended)', 'bookalia' ) ],
									[ 'page', __( 'Stripe payment page', 'bookalia' ) ],
								],
								( v ) => set( { stripe_flow: v } ),
								__( 'How people pay', 'bookalia' )
							) }
						</Row>
						<Row label={ __( 'Publishable key', 'bookalia' ) }>{ input( 'stripe_public', 'pk_test_…' ) }</Row>
						<Row label={ __( 'Secret key', 'bookalia' ) } help={ __( 'Kept on your site and shown only as the last 4 characters.', 'bookalia' ) }>
							{ input( 'stripe_secret', 'sk_test_…', 'password' ) }
						</Row>
						<Row
							label={ __( 'Webhook address (optional)', 'bookalia' ) }
							help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Payments already count when %s come back, and in a check after the time to pay. A webhook also counts them when someone closes the page, and records refunds made in Stripe. In the Stripe dashboard, under Developers, Webhooks, add this address and pick the events payment_intent.succeeded, checkout.session.completed, checkout.session.async_payment_succeeded and charge.refunded.', 'bookalia' ), term( 'customer', 'plural' ) ) }
						>
							<div style={ { display: 'flex', gap: 8, alignItems: 'center' } }>
								<code dir="ltr" style={ { flex: 1, minWidth: 0, overflowWrap: 'anywhere', fontSize: 13 } }>
									{ form.stripe_webhook_url }
								</code>
								<button type="button" className="btn sm" onClick={ () => copyText( form.stripe_webhook_url, flash ) }>
									{ __( 'Copy', 'bookalia' ) }
								</button>
							</div>
						</Row>
						<Row label={ __( 'Webhook signing secret', 'bookalia' ) } help={ __( 'Stripe shows it on the webhook page. It starts with whsec_. Leave it empty to keep the webhook off.', 'bookalia' ) }>
							{ input( 'stripe_webhook_secret', 'whsec_…', 'password' ) }
						</Row>
						<Row label={ __( 'Time to pay', 'bookalia' ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'An unpaid %s is let go after this many minutes. This counts for every way to pay online.', 'bookalia' ), term( 'booking' ) ) }>
							<input className="tin" type="number" min="10" max="120" value={ form.pay_minutes } onChange={ ( e ) => set( { pay_minutes: parseInt( e.target.value, 10 ) || 30 } ) } style={ { width: 120 } } aria-label={ __( 'Time to pay', 'bookalia' ) } />
						</Row>
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
							{ __( 'Save changes', 'bookalia' ) }
						</button>
						<button type="button" className="btn" onClick={ () => check( 'stripe' ) } disabled={ busy || ! form.stripe_secret }>
							{ __( 'Check keys', 'bookalia' ) }
						</button>
					</div>
				</Fragment>
			) }
		/>
	);
}

export function PayPalSettings( { flash } ) {
	return (
		<Section
			flash={ flash }
			keys={ [ 'paypal_on', 'paypal_mode', 'paypal_client', 'paypal_secret' ] }
			render={ ( { form, set, save, check, busy, input } ) => (
				<Fragment>
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s pay the full price on PayPal, then come back. Make an app in the PayPal developer dashboard and copy its client ID and secret.', 'bookalia' ), term( 'customer', 'plural', true ) ) }
					</p>
					<div className="ilist">
						<Row label={ __( 'Take payments with PayPal', 'bookalia' ) }>
							<SwitchEnd on={ !! form.paypal_on } onClick={ () => set( { paypal_on: ! form.paypal_on } ) } label={ __( 'Take payments with PayPal', 'bookalia' ) } />
						</Row>
						<Row label={ __( 'Mode', 'bookalia' ) }>
							{ seg(
								form.paypal_mode,
								[
									[ 'sandbox', __( 'Sandbox', 'bookalia' ) ],
									[ 'live', __( 'Live', 'bookalia' ) ],
								],
								( v ) => set( { paypal_mode: v } ),
								__( 'Mode', 'bookalia' )
							) }
						</Row>
						<Row label={ __( 'Client ID', 'bookalia' ) }>{ input( 'paypal_client', __( 'Client ID', 'bookalia' ) ) }</Row>
						<Row label={ __( 'Secret', 'bookalia' ) } help={ __( 'Kept on your site and shown only as the last 4 characters.', 'bookalia' ) }>
							{ input( 'paypal_secret', __( 'Secret', 'bookalia' ), 'password' ) }
						</Row>
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
							{ __( 'Save changes', 'bookalia' ) }
						</button>
						<button type="button" className="btn" onClick={ () => check( 'paypal' ) } disabled={ busy || ! form.paypal_secret }>
							{ __( 'Check keys', 'bookalia' ) }
						</button>
					</div>
				</Fragment>
			) }
		/>
	);
}
