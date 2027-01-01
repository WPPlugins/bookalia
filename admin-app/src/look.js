/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The admin look: accent colour, logo, light or dark. Saved in Settings, Look and in the
 * setup's "Make it yours" step. A save calls setLook(), and the shell changes straight away.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

export const COLORS = () => [
	[ '#F26B1D', __( 'Orange', 'bookalia' ) ],
	[ '#5B4BF5', __( 'Violet', 'bookalia' ) ],
	[ '#E0457B', __( 'Rose', 'bookalia' ) ],
	[ '#2563EB', __( 'Blue', 'bookalia' ) ],
	[ '#0E7C86', __( 'Teal', 'bookalia' ) ],
	[ '#16A34A', __( 'Green', 'bookalia' ) ],
	[ '#DC2626', __( 'Red', 'bookalia' ) ],
	[ '#35344F', __( 'Slate', 'bookalia' ) ],
];

// Colour sums, the same as Bookalia\Admin\Colors on the server.
const INK = '#15142B';
// The Bookalia orange, the same as getbookalia.com and Bookalia\Admin\Appearance::DEFAULT_ACCENT.
export const BRAND = '#F26B1D';
export const cleanHex = ( v ) => {
	const h = String( v || '' ).trim().replace( /^#/, '' );
	if ( ! /^([0-9a-f]{3}|[0-9a-f]{6})$/i.test( h ) ) {
		return null;
	}
	return '#' + ( 3 === h.length ? h.replace( /./g, '$&$&' ) : h ).toUpperCase();
};
const rgb = ( hex ) => {
	const h = cleanHex( hex ) || '#000000';
	return [ 1, 3, 5 ].map( ( i ) => parseInt( h.slice( i, i + 2 ), 16 ) );
};
const lum = ( hex ) => {
	const c = rgb( hex ).map( ( v ) => {
		v /= 255;
		return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
	} );
	return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
};
export const contrast = ( a, b ) => {
	const x = lum( a );
	const y = lum( b );
	return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
};
const mix = ( a, b, t ) => {
	const ca = rgb( a );
	const cb = rgb( b );
	return '#' + ca.map( ( v, i ) => Math.round( v + ( cb[ i ] - v ) * Math.max( 0, Math.min( 1, t ) ) ).toString( 16 ).padStart( 2, '0' ) ).join( '' ).toUpperCase();
};

/**
 * The shades made from an accent: on (text on it, white or dark, whichever reads better),
 * hover, and the accent as text on a light or a dark page (at least 4.5 to 1).
 *
 * @param {string} hex Accent.
 * @return {Object} { accent, on, hover, textLight, textDark, contrast }
 */
export const shades = ( hex ) => {
	const accent = cleanHex( hex ) || BRAND;
	let textLight = accent;
	for ( let i = 1; i <= 20 && contrast( textLight, '#FFFFFF' ) < 4.5; i++ ) {
		textLight = mix( accent, '#000000', i * 0.05 );
	}
	let textDark = mix( accent, '#FFFFFF', 0.28 );
	for ( let i = 1; i <= 20 && contrast( textDark, '#0D0D10' ) < 4.5; i++ ) {
		textDark = mix( accent, '#FFFFFF', 0.28 + i * 0.036 );
	}
	const on = contrast( accent, '#FFFFFF' ) >= contrast( accent, INK ) ? '#FFFFFF' : INK;
	return { accent, on, hover: mix( accent, '#000000', 0.14 ), textLight, textDark, contrast: contrast( accent, on ) };
};

// The CSS variables the admin shell sets from the accent.
export const accentVars = ( hex ) => {
	const s = shades( hex );
	const off = '#FFFFFF' === s.on ? INK : '#FFFFFF';
	// On the Bookalia orange the mark keeps its real colours: a white b and a dark time block.
	const brand = BRAND === s.accent;
	return { '--ac': s.accent, '--ac-on': s.on, '--ac-off': off, '--mk-b': brand ? '#FFFFFF' : s.on, '--mk-k': brand ? '#0E0E10' : off, '--ac-hover': s.hover, '--ac-tl': s.textLight, '--ac-td': s.textDark };
};

export const setLook = ( look ) => window.dispatchEvent( new window.CustomEvent( 'bookalia:look', { detail: look } ) );

// The round colour buttons from the design, plus Custom: any colour with a picker or a code,
// and a live preview with readable text worked out for it.
export function ColorPick( { value, onChange } ) {
	const presets = COLORS();
	const isPreset = presets.some( ( c ) => c[ 0 ].toUpperCase() === String( value || '' ).toUpperCase() );
	const [ custom, setCustom ] = useState( ! isPreset );
	const [ code, setCode ] = useState( value || '' );
	useEffect( () => setCode( value || '' ), [ value ] );
	const bad = custom && '' !== code && ! cleanHex( code );
	const s = shades( value );
	const readable = s.contrast >= 4.5;
	return (
		<Fragment>
			<div className="pick" role="group" aria-label={ __( 'Brand colour', 'bookalia' ) }>
				{ presets.map( ( c ) => (
					<button
						key={ c[ 0 ] }
						type="button"
						className="swatch"
						onClick={ () => {
							setCustom( false );
							onChange( c[ 0 ] );
						} }
						aria-pressed={ ! custom && value === c[ 0 ] }
						aria-label={ c[ 1 ] }
						title={ c[ 1 ] }
						style={ { background: c[ 0 ], boxShadow: '0 0 0 ' + ( ! custom && value === c[ 0 ] ? '2px var(--ink)' : '1px var(--line)' ) } }
					></button>
				) ) }
				<button
					type="button"
					className="swatch swcustom"
					onClick={ () => setCustom( true ) }
					aria-pressed={ custom }
					aria-label={ __( 'Custom colour', 'bookalia' ) }
					title={ __( 'Custom colour', 'bookalia' ) }
					style={ { boxShadow: '0 0 0 ' + ( custom ? '2px var(--ink)' : '1px var(--line)' ) } }
				>
					{ custom && <span style={ { background: s.accent } }></span> }
				</button>
			</div>
			{ custom && (
				<div className="cpick">
					<input type="color" aria-label={ __( 'Pick any colour', 'bookalia' ) } value={ s.accent.toLowerCase() } onChange={ ( e ) => onChange( cleanHex( e.target.value ) ) } />
					<label className="vh" htmlFor="bk-accent-hex">
						{ __( 'Colour code', 'bookalia' ) }
					</label>
					<input
						id="bk-accent-hex"
						className="tin"
						type="text"
						dir="ltr"
						maxLength="7"
						spellCheck="false"
						placeholder="#5B4BF5"
						value={ code }
						aria-invalid={ bad }
						aria-describedby={ bad ? 'bk-accent-err' : undefined }
						onChange={ ( e ) => {
							setCode( e.target.value );
							const ok = cleanHex( e.target.value );
							if ( ok && e.target.value.replace( '#', '' ).length >= 6 ) {
								onChange( ok );
							}
						} }
						onBlur={ () => cleanHex( code ) && onChange( cleanHex( code ) ) }
					/>
					{ bad && (
						<span id="bk-accent-err" className="err">
							{ __( 'Use a colour code like #5B4BF5.', 'bookalia' ) }
						</span>
					) }
				</div>
			) }
			<div className="acprev" aria-live="polite">
				<span className="acbtn" style={ { background: s.accent, color: s.on } }>
					{ __( 'Button', 'bookalia' ) }
				</span>
				<span className="acsoft" style={ { background: s.accent + '24', '--pv-tl': s.textLight, '--pv-td': s.textDark } }>
					{ __( 'Chosen', 'bookalia' ) }
				</span>
				<span className="acnote">
					{ readable
						? sprintf( /* translators: 1: White or Dark, 2: contrast like 5.2. */ __( '%1$s text on buttons. Easy to read (%2$s to 1).', 'bookalia' ), '#FFFFFF' === s.on ? __( 'White', 'bookalia' ) : __( 'Dark', 'bookalia' ), s.contrast.toFixed( 1 ) )
						: __( 'Text on this colour may be hard to read. A darker or lighter colour works better.', 'bookalia' ) }
				</span>
			</div>
		</Fragment>
	);
}

// The business mark: the logo when there is one, else the Bookalia mark on the accent colour.
export function Mark( { look, size = 18, className = 'bizav' } ) {
	if ( look && look.logo_url ) {
		return (
			<div className={ className + ' haslogo' }>
				<img src={ look.logo_url } alt="" />
			</div>
		);
	}
	// The Bookalia mark: the b takes the readable colour on the accent, the time block the other one,
	// so it works with every accent colour and in light and dark.
	const px = Math.round( size * 1.4 );
	return (
		<div className={ className + ' bkmark' }>
			<svg viewBox="12 2 102 116" width={ px } height={ px } aria-hidden="true" focusable="false">
				<rect x="20" y="8" width="23" height="104" rx="11.5" fill="var(--mk-b, var(--ac-on, #fff))" />
				<path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="var(--mk-b, var(--ac-on, #fff))" strokeWidth="23" />
				<path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="var(--mk-k, var(--ac-off, #15142B))" strokeWidth="23" />
			</svg>
		</div>
	);
}
