/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customize, Booking form and portal, Book button tab: how Book buttons open the form
 * (popup or page), the floating book button, and how to open the popup from a menu link,
 * a page builder or plain HTML. An add-on adds show rules and an animation with the
 * bookalia.admin.floatSettings filter: ( null, { form, set } ) => element.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../api';
import { term } from '../term';
import { Select, SwitchEnd } from './parts';

// The settings this tab saves.
export const POPUP_KEYS = [
	'popup_mode',
	'float_on',
	'float_position',
	'float_text',
	'float_icon',
	'float_pages',
	'float_page_ids',
	'float_hide_book',
	'float_phone_bar',
];

function Seg( { label, value, onChange, opts } ) {
	return (
		<div
			className="seg"
			role="group"
			aria-label={ label }
			style={ { flexWrap: 'wrap' } }
		>
			{ opts.map( ( o ) => (
				<button
					key={ o[ 0 ] }
					type="button"
					className={ 'sb' + ( value === o[ 0 ] ? ' on' : '' ) }
					aria-pressed={ value === o[ 0 ] }
					onClick={ () => onChange( o[ 0 ] ) }
				>
					{ o[ 1 ] }
				</button>
			) ) }
		</div>
	);
}

function Row( { label, help, children, wrap } ) {
	return (
		<div className="irow" style={ wrap ? { flexWrap: 'wrap' } : undefined }>
			<div
				className="g"
				style={ wrap ? { flex: '1 1 220px' } : undefined }
			>
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			{ children }
		</div>
	);
}

function CopyRow( { label, help, code, flash } ) {
	const copy = () => {
		const done = () => flash( __( 'Copied', 'bookalia' ) );
		if ( window.navigator.clipboard && window.isSecureContext ) {
			window.navigator.clipboard
				.writeText( code )
				.then( done )
				.catch( () => flash( code ) );
		} else {
			flash( code );
		}
	};
	return (
		<div
			className="inset"
			style={ {
				padding: 14,
				display: 'flex',
				gap: 10,
				alignItems: 'center',
				flexWrap: 'wrap',
			} }
		>
			<div className="g" style={ { flex: '1 1 200px', minWidth: 0 } }>
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
				<code
					dir="ltr"
					style={ {
						display: 'block',
						marginTop: 6,
						overflowWrap: 'anywhere',
					} }
				>
					{ code }
				</code>
			</div>
			<button
				type="button"
				className="btn sm"
				onClick={ copy }
				aria-label={ sprintf(
					/* translators: %s: what is copied. */ __(
						'Copy: %s',
						'bookalia'
					),
					label
				) }
			>
				{ __( 'Copy', 'bookalia' ) }
			</button>
		</div>
	);
}

export default function PopupSettings( { form, setForm, flash, onSaved } ) {
	const [ busy, setBusy ] = useState( false );
	const [ errors, setErrors ] = useState( {} );
	const [ svc, setSvc ] = useState(
		form.services.length ? String( form.services[ 0 ].id ) : ''
	);
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const chosen = String( form.float_page_ids || '' )
		.split( ',' )
		.map( ( v ) => parseInt( v, 10 ) )
		.filter( Boolean );
	const togglePage = ( id ) =>
		set( {
			float_page_ids: ( chosen.indexOf( id ) >= 0
				? chosen.filter( ( x ) => x !== id )
				: chosen.concat( [ id ] )
			).join( ',' ),
		} );

	const save = () => {
		setBusy( true );
		setErrors( {} );
		const data = {};
		Object.keys( form ).forEach( ( k ) => {
			if (
				0 === k.indexOf( 'float_' ) ||
				0 === k.indexOf( 'popup_' ) ||
				POPUP_KEYS.indexOf( k ) >= 0
			) {
				if (
					! Array.isArray( form[ k ] ) &&
					( 'object' !== typeof form[ k ] || null === form[ k ] )
				) {
					data[ k ] = form[ k ];
				}
			}
		} );
		api( 'settings/form', { method: 'PUT', data } )
			.then( ( fresh ) => {
				setForm( fresh );
				onSaved();
				flash( __( 'Book button saved', 'bookalia' ) );
			} )
			.catch( ( e ) =>
				setErrors(
					e.fields && Object.keys( e.fields ).length
						? e.fields
						: { form: e.message }
				)
			)
			.finally( () => setBusy( false ) );
	};

	const id = svc || 'ID';
	const book = term( 'booking' );
	/* translators: %s: business word, like booking. */
	const hideLabel = sprintf(
		__( 'Hide it on the %s page', 'bookalia' ),
		book
	);
	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Book buttons', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row
					label={ __( 'When someone taps Book', 'bookalia' ) }
					help={ __(
						'A popup keeps people on the page they are reading. A button can still choose for itself.',
						'bookalia'
					) }
					wrap
				>
					<Seg
						label={ __( 'When someone taps Book', 'bookalia' ) }
						value={ form.popup_mode || 'popup' }
						onChange={ ( v ) => set( { popup_mode: v } ) }
						opts={ [
							[ 'popup', __( 'Open a popup', 'bookalia' ) ],
							[
								'page',
								sprintf(
									/* translators: %s: business word, like booking. */ __(
										'Go to the %s page',
										'bookalia'
									),
									book
								),
							],
						] }
					/>
				</Row>
			</div>

			<h3 className="ihead">{ __( 'Floating button', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row
					label={ __( 'Show a floating Book button', 'bookalia' ) }
					help={ __(
						'It stays on screen while people scroll, and opens the popup.',
						'bookalia'
					) }
				>
					<SwitchEnd
						on={ !! form.float_on }
						label={ __(
							'Show a floating Book button',
							'bookalia'
						) }
						onClick={ () => set( { float_on: ! form.float_on } ) }
					/>
				</Row>
				{ form.float_on && (
					<Fragment>
						<Row label={ __( 'Where', 'bookalia' ) } wrap>
							<Seg
								label={ __( 'Where', 'bookalia' ) }
								value={ form.float_position || 'right' }
								onChange={ ( v ) =>
									set( { float_position: v } )
								}
								opts={ [
									[
										'right',
										__( 'Bottom right', 'bookalia' ),
									],
									[ 'left', __( 'Bottom left', 'bookalia' ) ],
									[
										'top',
										__( 'Bar at the top', 'bookalia' ),
									],
								] }
							/>
						</Row>
						<Row label={ __( 'Button text', 'bookalia' ) } wrap>
							<input
								id="pp-text"
								className="tin"
								type="text"
								maxLength={ 40 }
								value={ form.float_text || '' }
								placeholder={ __( 'Book now', 'bookalia' ) }
								onChange={ ( e ) =>
									set( { float_text: e.target.value } )
								}
								style={ { flex: '1 1 200px' } }
								aria-label={ __( 'Button text', 'bookalia' ) }
							/>
						</Row>
						<Row label={ __( 'Icon', 'bookalia' ) } wrap>
							<Seg
								label={ __( 'Icon', 'bookalia' ) }
								value={ form.float_icon || 'calendar' }
								onChange={ ( v ) => set( { float_icon: v } ) }
								opts={ [
									[
										'calendar',
										__( 'Calendar', 'bookalia' ),
									],
									[ 'clock', __( 'Clock', 'bookalia' ) ],
									[ 'sparkle', __( 'Sparkle', 'bookalia' ) ],
									[ 'none', __( 'No icon', 'bookalia' ) ],
								] }
							/>
						</Row>
						<Row label={ __( 'Pages', 'bookalia' ) } wrap>
							<Seg
								label={ __( 'Pages', 'bookalia' ) }
								value={ form.float_pages || 'all' }
								onChange={ ( v ) => set( { float_pages: v } ) }
								opts={ [
									[ 'all', __( 'All pages', 'bookalia' ) ],
									[
										'chosen',
										__( 'Chosen pages', 'bookalia' ),
									],
								] }
							/>
							{ 'chosen' === form.float_pages && (
								<div
									style={ {
										flex: '1 1 100%',
										display: 'flex',
										flexDirection: 'column',
										gap: 6,
										maxHeight: 240,
										overflowY: 'auto',
									} }
								>
									{ ( form.site_pages || [] ).map( ( p ) => (
										<label key={ p.id } className="typeo">
											<input
												type="checkbox"
												checked={
													chosen.indexOf( p.id ) >= 0
												}
												onChange={ () =>
													togglePage( p.id )
												}
											/>
											<span>
												<b>{ p.name }</b>
											</span>
										</label>
									) ) }
									{ errors.float_page_ids && (
										<span className="err">
											{ errors.float_page_ids }
										</span>
									) }
								</div>
							) }
						</Row>
						<Row
							label={ hideLabel }
							help={ __(
								'The form is already there.',
								'bookalia'
							) }
						>
							<SwitchEnd
								on={ false !== form.float_hide_book }
								label={ hideLabel }
								onClick={ () =>
									set( {
										float_hide_book:
											false === form.float_hide_book,
									} )
								}
							/>
						</Row>
						<Row
							label={ __(
								'Full width bar on phones',
								'bookalia'
							) }
							help={ __(
								'Easy to tap with a thumb at the bottom of the screen.',
								'bookalia'
							) }
						>
							<SwitchEnd
								on={ false !== form.float_phone_bar }
								label={ __(
									'Full width bar on phones',
									'bookalia'
								) }
								onClick={ () =>
									set( {
										float_phone_bar:
											false === form.float_phone_bar,
									} )
								}
							/>
						</Row>
						{ applyFilters( 'bookalia.admin.floatSettings', null, {
							form,
							set,
						} ) }
					</Fragment>
				) }
			</div>
			{ errors.form && <div className="err">{ errors.form }</div> }
			<div>
				<button
					type="button"
					className="btn dk"
					disabled={ busy }
					onClick={ save }
				>
					{ busy
						? __( 'Saving...', 'bookalia' )
						: __( 'Save changes', 'bookalia' ) }
				</button>
			</div>

			<h3 className="ihead">
				{ __( 'Open the popup from anywhere', 'bookalia' ) }
			</h3>
			<p className="muted" style={ { margin: 0 } }>
				{ sprintf( /* translators: %s: business word, like booking. */ __( 'Copy one of these. It opens the %s popup on any page of your site.', 'bookalia' ), term( 'booking' ) ) }
			</p>
			<CopyRow
				flash={ flash }
				label={ __( 'Menu link', 'bookalia' ) }
				help={ __(
					'In Appearance, Menus, add a Custom link with this address and call it Book now. It works in your header too.',
					'bookalia'
				) }
				code="#bookalia"
			/>
			{ form.services.length > 0 && (
				<div
					style={ {
						display: 'flex',
						flexDirection: 'column',
						gap: 6,
					} }
				>
					<label className="flab" htmlFor="pp-svc">
						{ sprintf(
							/* translators: %s: business word, like service. */ __(
								'For one %s',
								'bookalia'
							),
							term( 'service' )
						) }
					</label>
					<Select
						id="pp-svc"
						full
						value={ svc }
						onChange={ setSvc }
						opts={ form.services.map( ( s ) => [
							String( s.id ),
							s.name,
						] ) }
					/>
				</div>
			) }
			<CopyRow
				flash={ flash }
				label={ sprintf(
					/* translators: %s: business word, like service. */ __(
						'Link for one %s',
						'bookalia'
					),
					term( 'service' )
				) }
				help={ __(
					'Put it on a button in your page builder. The popup opens at the next step.',
					'bookalia'
				) }
				code={ '#bookalia-service-' + id }
			/>
			<CopyRow
				flash={ flash }
				label={ __( 'Shortcode', 'bookalia' ) }
				help={ sprintf( /* translators: %s: business word, like booking. */ __( 'A ready Book button. Add mode="page" to go to the %s page instead.', 'bookalia' ), term( 'booking' ) ) }
				code={
					'[bookalia_button service="' +
					id +
					'" text="' +
					__( 'Book now', 'bookalia' ) +
					'"]'
				}
			/>
			<CopyRow
				flash={ flash }
				label={ __( 'Plain HTML', 'bookalia' ) }
				help={ __(
					'Any link or button with the class bookalia-popup opens the popup.',
					'bookalia'
				) }
				code={
					'<a href="#bookalia" class="bookalia-popup" data-bookalia-service="' +
					id +
					'">' +
					__( 'Book now', 'bookalia' ) +
					'</a>'
				}
			/>
		</Fragment>
	);
}
