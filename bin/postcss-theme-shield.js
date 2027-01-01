/**
 * Theme shield for Bookalia's website parts (Group 76).
 *
 * Some themes colour every <button> with a strong selector. Twenty Twenty-One uses
 * `button:not(:hover):not(:active):not(.has-background)`, which beats our class rules, so the
 * booking form's cards, tabs, chips and time slots turned dark (or white on white in dark mode).
 *
 * This PostCSS step keeps our own colours without raising every rule by hand:
 * 1. Next to each background and color in the website CSS it adds a copy in a private custom
 *    property (--bkf-b, --bkf-c). Themes never set these, so they always hold our value.
 * 2. One strong rule then paints every Bookalia button and text field from those properties. The properties do
 *    not inherit (@property), so a button without its own background stays transparent.
 * The result looks exactly as written in our CSS, on any theme.
 */
const FILES = /(front-app[\\/]src[\\/](front|widgets|popup)\.css|pro-admin-app[\\/]src[\\/]front[\\/].*\.css|pro-admin-app[\\/]src[\\/]chat\.css)$/;
const CHAT_FILE = /pro-admin-app[\\/]src[\\/]chat\.css$/;
const ROOT_FILE = /front-app[\\/]src[\\/]front\.css$/;
const KEYWORDS = /^(inherit|initial|unset|revert|revert-layer)$/i;

// A background value we can copy into background-color: one colour (or none), no images.
const bgColour = ( value ) => {
	const v = value.replace( /\s*!important\s*$/i, '' ).trim();
	if ( KEYWORDS.test( v ) || /url\(|gradient\(|image-set\(/i.test( v ) ) {
		return null;
	}
	if ( 'none' === v.toLowerCase() ) {
		return 'transparent';
	}
	// A shorthand with more than a colour (position, size, repeat) is left alone.
	const depth0 = v.replace( /\([^()]*(\([^()]*\)[^()]*)*\)/g, '()' );
	return /\s/.test( depth0.trim() ) ? null : v;
};

const SHIELD = `
@property --bkf-b { syntax: "*"; inherits: false; }
@property --bkf-c { syntax: "*"; inherits: false; }
.bkf.bkf button:not(#bkf-shield):not([class*="bkw-"]),
.bkf.bkf :is(input:not([type="checkbox"]):not([type="radio"]):not([type="range"]), select, textarea):not(#bkf-shield),
.bkf-pop.bkf-pop button:not(#bkf-shield):not([class*="bkw-"]) {
	background-color: var(--bkf-b, transparent);
	color: var(--bkf-c, inherit);
}
`;

module.exports = () => ( {
	postcssPlugin: 'bookalia-theme-shield',
	Once( root, { parse } ) {
		const file = ( root.source && root.source.input && root.source.input.file ) || '';
		if ( ! FILES.test( file ) ) {
			return;
		}
		root.walkDecls( ( decl ) => {
			const parent = decl.parent;
			if ( ! parent || 'rule' !== parent.type ) {
				return;
			}
			for ( let p = parent.parent; p; p = p.parent ) {
				if ( 'atrule' === p.type && /keyframes/i.test( p.name ) ) {
					return;
				}
			}
			const prop = decl.prop.toLowerCase();
			const important = decl.important;
			if ( 'background' === prop || 'background-color' === prop ) {
				const v = bgColour( decl.value );
				if ( null !== v ) {
					decl.cloneAfter( { prop: '--bkf-b', value: v, important } );
				}
			} else if ( 'color' === prop && ! KEYWORDS.test( decl.value.trim() ) ) {
				decl.cloneAfter( { prop: '--bkf-c', value: decl.value, important } );
			}
		} );
		if ( ROOT_FILE.test( file ) ) {
			root.append( parse( SHIELD ) );
		}
		// The website chat has its own root (.bkc) and loads on its own.
		if ( CHAT_FILE.test( file ) ) {
			root.append( parse( SHIELD.replace( /\.bkf\.bkf /g, '.bkc.bkc ' ).replace( /\.bkf-pop\.bkf-pop /g, '.bkc-call.bkc-call ' ) ) );
		}
	},
} );
module.exports.postcss = true;
