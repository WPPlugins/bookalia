// PostCSS for the builds: the same plugins @wordpress/scripts uses by default, plus Bookalia's
// theme shield for the website CSS (bin/postcss-theme-shield.js). cssnano runs for production
// builds, as in @wordpress/scripts.
const preset = require( '@wordpress/postcss-plugins-preset' );
const shield = require( './bin/postcss-theme-shield' );

module.exports = ( { env, mode } ) => ( {
	plugins: [
		...preset,
		shield(),
		...( 'production' === ( mode || env ) ? [ require( 'cssnano' )( { preset: [ 'default', { discardComments: { removeAll: true } } ] } ) ] : [] ),
	],
} );
