/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * One icon for a feature, app or payment gateway: the brand mark on its brand colour when there
 * is one, otherwise Bookalia's own drawn icon on the accent colour.
 */
import { createElement } from '@wordpress/element';
import { Icon } from './icons';
import { tileFor } from './screens';
import { moduleIcon } from './moduleIcons';
import { brandOf } from './brandIcons';

const Mark = ( { d, size, fill } ) => (
	<svg width={ size } height={ size } viewBox="0 0 24 24" fill={ fill } aria-hidden="true" focusable="false">
		<path d={ d } />
	</svg>
);

/**
 * A tile with the icon.
 *
 * @param {Object}  props
 * @param {string}  props.id        Module, app or section id.
 * @param {string}  props.icon      Fallback icon name or path.
 * @param {number}  props.size      Icon size.
 * @param {boolean} props.off       Show it greyed out.
 * @param {string}  props.className Tile class.
 */
export function FeatureIcon( { id, icon = 'grid', size = 16, off = false, className = 'tile' } ) {
	// A service with no brand mark we may show gets its own drawn icon, never letters.
	const brand = brandOf( id );
	const style = Object.assign( brand ? { background: brand[ 1 ], color: '#fff' } : tileFor( off ? '#9AA0B4' : '#5B4BF5' ), off && brand ? { opacity: 0.55 } : {} );
	return (
		<span className={ className } style={ style }>
			{ brand ? <Mark d={ brand[ 0 ] } size={ size } fill="#fff" /> : <Icon d={ moduleIcon( id ) || icon } size={ size } width={ 2 } /> }
		</span>
	);
}

/**
 * Just the icon, for small lists: the brand mark in its colour, or the drawn icon.
 *
 * @param {Object} props
 * @param {string} props.id   Id.
 * @param {string} props.icon Fallback icon.
 * @param {number} props.size Size.
 */
export function FeatureGlyph( { id, icon = 'grid', size = 15 } ) {
	const brand = brandOf( id );
	return brand ? <Mark d={ brand[ 0 ] } size={ size } fill={ brand[ 1 ] } /> : <Icon d={ moduleIcon( id ) || icon } size={ size } width={ 2 } />;
}
