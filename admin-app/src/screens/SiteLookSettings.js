/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Customize, Booking form, Look: how the booking form, portal and other website parts look.
 * Follow the theme (the default), the Bookalia look, or your own colours, corners and fonts.
 * Changes show at once in the phone next to it, and save with the button. Fonts are the theme's
 * own fonts or the bundled Plus Jakarta Sans, so nothing loads from outside. The customer account panel (portal, sign in, register) can use the
 * same colours as the booking form or its own: switch between the two parts at the top, and the
 * phone shows that part.
 */
import {
	createElement,
	Fragment,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { term } from '../term';
import api from '../api';
import { useLoad, Loading, LoadError, Select } from './parts';

const FIELDS = [
	'mode',
	'accent',
	'background',
	'text',
	'button',
	'radius',
	'heading_font',
	'body_font',
	'portal_mode',
	'portal_accent',
	'portal_background',
	'portal_text',
	'portal_button',
	'portal_radius',
	'sticky_top',
];

// The settings this screen sends. Add-ons can add their own (bookalia.admin.siteLookFields)
// and show rows for them (bookalia.admin.siteLookRows).
const fields = () => {
	const list = applyFilters( 'bookalia.admin.siteLookFields', FIELDS.slice() );
	return Array.isArray( list ) ? list : FIELDS;
};

function Row( { label, help, htmlFor, children } ) {
	return (
		<div className="irow" style={ { flexWrap: 'wrap' } }>
			<div className="g" style={ { flex: '1 1 200px' } }>
				<label className="il" htmlFor={ htmlFor }>
					{ label }
				</label>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 220px', minWidth: 0, maxWidth: 360 } }>
				{ children }
			</div>
		</div>
	);
}

function Colour( { id, value, onChange, empty } ) {
	return (
		<div className="bkl-colour">
			<input
				type="color"
				aria-label={ __( 'Pick a colour', 'bookalia' ) }
				value={ value || '#ffffff' }
				onChange={ ( e ) => onChange( e.target.value ) }
			/>
			<input
				id={ id }
				className="tin"
				type="text"
				dir="ltr"
				maxLength="7"
				placeholder={ empty }
				value={ value || '' }
				onChange={ ( e ) => onChange( e.target.value.trim() ) }
			/>
			{ value && empty && (
				<button
					type="button"
					className="btn sm gh"
					onClick={ () => onChange( '' ) }
				>
					{ __( 'Clear', 'bookalia' ) }
				</button>
			) }
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Function} props.flash   Show a short message.
 * @param {Object}   props.frame   Ref to the phone preview frame.
 * @param {Function} props.onSaved After a save (reloads the phone).
 * @param {string}   props.part    'form' or 'portal': whose colours are open.
 * @param {Function} props.setPart Switch the part (the phone follows).
 */
export default function SiteLookSettings( {
	flash,
	frame,
	onSaved,
	part = 'form',
	setPart = () => {},
} ) {
	const load = useLoad( 'settings/site-look' );
	const [ look, setLook ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const timer = useRef( 0 );

	useEffect( () => {
		if ( load.data && ! look ) {
			setLook( load.data );
		}
	}, [ load.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Send the look to the phone, a moment after the last change.
	const preview = ( next ) => {
		window.clearTimeout( timer.current );
		timer.current = window.setTimeout( () => {
			const data = {};
			fields().forEach( ( k ) => ( data[ k ] = next[ k ] ) );
			api( 'settings/site-look/preview', { method: 'POST', data } )
				.then( ( json ) => {
					const win = frame.current && frame.current.contentWindow;
					if ( win ) {
						win.postMessage(
							{
								type: 'bookalia-look',
								css: json.css,
								bg: json.bg,
								portalBg: json.portalBg,
							},
							window.location.origin
						);
					}
				} )
				.catch( () => {} );
		}, 250 );
	};
	useEffect( () => () => window.clearTimeout( timer.current ), [] );

	if ( ! look ) {
		return load.error ? (
			<LoadError message={ load.error } retry={ load.reload } />
		) : (
			<Loading />
		);
	}
	const set = ( patch ) => {
		const next = Object.assign( {}, look, patch );
		setLook( next );
		preview( next );
	};
	const save = () => {
		const data = {};
		fields().forEach( ( k ) => ( data[ k ] = look[ k ] ) );
		setBusy( true );
		api( 'settings/site-look', { method: 'PUT', data } )
			.then( ( json ) => {
				setLook( json );
				load.setData( json );
				flash( __( 'Look saved', 'bookalia' ) );
				onSaved();
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const fonts = ( look.fonts || [] ).map( ( f ) => [ f.value, f.label ] );
	const modes = [
		[
			'theme',
			__( 'Follow my theme', 'bookalia' ),
			__( 'Your theme’s colours, corners and fonts.', 'bookalia' ),
		],
		[
			'bookalia',
			__( 'Bookalia look', 'bookalia' ),
			__(
				'Soft cards, your accent colour and Plus Jakarta Sans.',
				'bookalia'
			),
		],
		[
			'custom',
			__( 'My own', 'bookalia' ),
			__( 'Pick colours, corners and fonts.', 'bookalia' ),
		],
	];

	const portalModes = [
		[
			'same',
			sprintf(
				/* translators: %s: business word, like booking. */ __(
					'Same as the %s form',
					'bookalia'
				),
				term( 'booking' )
			),
			__( 'One look for every part of your site.', 'bookalia' ),
		],
		[
			'theme',
			__( 'Follow my theme', 'bookalia' ),
			__( 'Your theme’s colours and corners.', 'bookalia' ),
		],
		[
			'bookalia',
			__( 'Bookalia look', 'bookalia' ),
			__( 'Soft cards and your Bookalia accent.', 'bookalia' ),
		],
		[
			'custom',
			__( 'My own', 'bookalia' ),
			__( 'Pick colours and corners for the account panel.', 'bookalia' ),
		],
	];
	const parts = [
		[
			'form',
			sprintf(
				/* translators: %s: business word, like booking. */ __(
					'%s form',
					'bookalia'
				),
				term( 'booking', 'singular', true )
			),
		],
		[ 'portal', __( 'Account panel', 'bookalia' ) ],
	];

	return (
		<Fragment>
			<div>
				<h2 className="h2" style={ { fontSize: 20 } }>
					{ __( 'Look on your website', 'bookalia' ) }
				</h2>
				<p className="muted" style={ { margin: '4px 0 0' } }>
					{ 'portal' === part
						? sprintf(
								/* translators: %s: business word, like client. */ __(
									'For the %s account panel: the portal, sign in, register and reset password. The phone shows your changes before you save.',
									'bookalia'
								),
								term( 'customer' )
							)
						: sprintf(
								/* translators: %s: business word, like booking. */ __(
									'For the %s form, the Book button and every other Bookalia part on your site. The phone shows your changes before you save.',
									'bookalia'
								),
								term( 'booking' )
							) }
				</p>
			</div>
			<div
				className="seg"
				role="group"
				aria-label={ __( 'Which part', 'bookalia' ) }
			>
				{ parts.map( ( p ) => (
					<button
						key={ p[ 0 ] }
						type="button"
						className={ 'sb' + ( part === p[ 0 ] ? ' on' : '' ) }
						aria-pressed={ part === p[ 0 ] }
						data-part={ p[ 0 ] }
						onClick={ () => setPart( p[ 0 ] ) }
					>
						{ p[ 1 ] }
					</button>
				) ) }
			</div>
			{ 'portal' === part && (
				<Fragment>
					<div
						className="bkl-modes"
						role="radiogroup"
						aria-label={ __( 'Account panel look', 'bookalia' ) }
					>
						{ portalModes.map( ( m ) => (
							<button
								key={ m[ 0 ] }
								type="button"
								role="radio"
								aria-checked={ look.portal_mode === m[ 0 ] }
								className={
									'bkl-mode' +
									( look.portal_mode === m[ 0 ] ? ' on' : '' )
								}
								data-portal-mode={ m[ 0 ] }
								onClick={ () => set( { portal_mode: m[ 0 ] } ) }
							>
								<b>{ m[ 1 ] }</b>
								<small>{ m[ 2 ] }</small>
							</button>
						) ) }
					</div>
					{ 'custom' === look.portal_mode && (
						<div className="ilist">
							<Row
								label={ __( 'Accent colour', 'bookalia' ) }
								help={ __(
									'Tabs, links and chosen items.',
									'bookalia'
								) }
								htmlFor="bkl-p-accent"
							>
								<Colour
									id="bkl-p-accent"
									value={ look.portal_accent }
									empty={ __(
										'Your brand colour',
										'bookalia'
									) }
									onChange={ ( c ) =>
										set( { portal_accent: c } )
									}
								/>
							</Row>
							<Row
								label={ __( 'Button colour', 'bookalia' ) }
								help={ __(
									'Empty uses the accent colour. Button text picks white or dark by itself.',
									'bookalia'
								) }
								htmlFor="bkl-p-button"
							>
								<Colour
									id="bkl-p-button"
									value={ look.portal_button }
									empty={ __( 'Same as accent', 'bookalia' ) }
									onChange={ ( c ) =>
										set( { portal_button: c } )
									}
								/>
							</Row>
							<Row
								label={ __( 'Background', 'bookalia' ) }
								help={ __(
									'Empty keeps your page background.',
									'bookalia'
								) }
								htmlFor="bkl-p-bg"
							>
								<Colour
									id="bkl-p-bg"
									value={ look.portal_background }
									empty={ __(
										'Page background',
										'bookalia'
									) }
									onChange={ ( c ) =>
										set( { portal_background: c } )
									}
								/>
							</Row>
							<Row
								label={ __( 'Text colour', 'bookalia' ) }
								help={ __(
									'Empty keeps your theme’s text colour.',
									'bookalia'
								) }
								htmlFor="bkl-p-text"
							>
								<Colour
									id="bkl-p-text"
									value={ look.portal_text }
									empty={ __( 'Theme text', 'bookalia' ) }
									onChange={ ( c ) =>
										set( { portal_text: c } )
									}
								/>
							</Row>
							<Row
								label={ __( 'Corners', 'bookalia' ) }
								help={ __(
									'0 is square. Higher is rounder.',
									'bookalia'
								) }
								htmlFor="bkl-p-radius"
							>
								<div className="bkl-range">
									<input
										id="bkl-p-radius"
										type="range"
										min="0"
										max="32"
										value={ look.portal_radius }
										onChange={ ( e ) =>
											set( {
												portal_radius: parseInt(
													e.target.value,
													10
												),
											} )
										}
									/>
									<span>{ look.portal_radius }px</span>
								</div>
							</Row>
						</div>
					) }
				</Fragment>
			) }
			{ 'form' === part && (
				<div
					className="bkl-modes"
					role="radiogroup"
					aria-label={ __( 'Look', 'bookalia' ) }
				>
					{ modes.map( ( m ) => (
						<button
							key={ m[ 0 ] }
							type="button"
							role="radio"
							aria-checked={ look.mode === m[ 0 ] }
							className={
								'bkl-mode' +
								( look.mode === m[ 0 ] ? ' on' : '' )
							}
							data-mode={ m[ 0 ] }
							onClick={ () => set( { mode: m[ 0 ] } ) }
						>
							<b>{ m[ 1 ] }</b>
							<small>{ m[ 2 ] }</small>
						</button>
					) ) }
				</div>
			) }
			{ 'form' === part && 'custom' === look.mode && (
				<div className="ilist">
					<Row
						label={ __( 'Accent colour', 'bookalia' ) }
						help={ __(
							'Chosen times, steps and links.',
							'bookalia'
						) }
						htmlFor="bkl-accent"
					>
						<Colour
							id="bkl-accent"
							value={ look.accent }
							onChange={ ( c ) => set( { accent: c } ) }
						/>
					</Row>
					<Row
						label={ __( 'Button colour', 'bookalia' ) }
						help={ __(
							'Empty uses the accent colour.',
							'bookalia'
						) }
						htmlFor="bkl-button"
					>
						<Colour
							id="bkl-button"
							value={ look.button }
							empty={ __( 'Same as accent', 'bookalia' ) }
							onChange={ ( c ) => set( { button: c } ) }
						/>
					</Row>
					<Row
						label={ __( 'Background', 'bookalia' ) }
						help={ __(
							'Empty keeps your page background.',
							'bookalia'
						) }
						htmlFor="bkl-bg"
					>
						<Colour
							id="bkl-bg"
							value={ look.background }
							empty={ __( 'Page background', 'bookalia' ) }
							onChange={ ( c ) => set( { background: c } ) }
						/>
					</Row>
					<Row
						label={ __( 'Text colour', 'bookalia' ) }
						help={ __(
							'Empty keeps your theme’s text colour.',
							'bookalia'
						) }
						htmlFor="bkl-text"
					>
						<Colour
							id="bkl-text"
							value={ look.text }
							empty={ __( 'Theme text', 'bookalia' ) }
							onChange={ ( c ) => set( { text: c } ) }
						/>
					</Row>
					<Row
						label={ __( 'Corners', 'bookalia' ) }
						help={ __(
							'0 is square. Higher is rounder.',
							'bookalia'
						) }
						htmlFor="bkl-radius"
					>
						<div className="bkl-range">
							<input
								id="bkl-radius"
								type="range"
								min="0"
								max="32"
								value={ look.radius }
								onChange={ ( e ) =>
									set( {
										radius: parseInt( e.target.value, 10 ),
									} )
								}
							/>
							<span>{ look.radius }px</span>
						</div>
					</Row>
					<Row
						label={ __( 'Heading font', 'bookalia' ) }
						htmlFor="bkl-hf"
					>
						<Select
							id="bkl-hf"
							full
							value={ look.heading_font }
							onChange={ ( v ) => set( { heading_font: v } ) }
							opts={ fonts }
						/>
					</Row>
					<Row
						label={ __( 'Body font', 'bookalia' ) }
						htmlFor="bkl-bf"
					>
						<Select
							id="bkl-bf"
							full
							value={ look.body_font }
							onChange={ ( v ) => set( { body_font: v } ) }
							opts={ fonts }
						/>
					</Row>
				</div>
			) }
			{ applyFilters( 'bookalia.admin.siteLookRows', [], {
				look,
				set,
				part,
				Row,
				Colour,
			} ) }
			<Row
				label={ __( 'Space for your site’s sticky header', 'bookalia' ) }
				help={ sprintf(
					/* translators: %s: business word, like booking. */ __(
						'Parts that stay in view while the page scrolls, like the %s summary, start below your site’s sticky header. Auto finds the header. Or type its height. The WordPress bar is added when you are signed in.',
						'bookalia'
					),
					term( 'booking' )
				) }
				htmlFor="bkl-stop"
			>
				<div className="bkl-range" data-sticky-top="">
					<label className="bkl-auto" style={ { display: 'inline-flex', alignItems: 'center', gap: 8, minHeight: 40 } }>
						<input
							type="checkbox"
							checked={ 'auto' === String( look.sticky_top || 'auto' ) }
							onChange={ ( e ) =>
								set( {
									sticky_top: e.target.checked ? 'auto' : '0',
								} )
							}
						/>
						{ __( 'Auto', 'bookalia' ) }
					</label>
					{ 'auto' !== String( look.sticky_top || 'auto' ) && (
						<Fragment>
							<input
								id="bkl-stop"
								className="tin"
								type="number"
								min="0"
								max="300"
								style={ { width: 96 } }
								value={ look.sticky_top }
								onChange={ ( e ) =>
									set( { sticky_top: e.target.value } )
								}
							/>
							<span>px</span>
						</Fragment>
					) }
				</div>
			</Row>
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button
					type="button"
					className="btn dk"
					onClick={ save }
					disabled={ busy }
				>
					{ busy
						? __( 'Saving...', 'bookalia' )
						: __( 'Save look', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}
