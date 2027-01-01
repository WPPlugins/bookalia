/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "How it works" for one feature on the Features page: what it does, where it shows, a few
 * steps and related places. Opens from Set up when a feature has no page of its own, is off,
 * or is not installed (so people can read what it does).
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Drawer, { Section } from '../shell/Drawer';
import { FeatureIcon } from '../FeatureIcon';
import { P } from '../icons';

/**
 * @param {Object}   props
 * @param {Object}   props.module   The module from GET /modules.
 * @param {string}   props.setup    Where Set up goes while the module is on, or ''.
 * @param {Function} props.canGo    Whether a route can be opened now.
 * @param {Function} props.go       Open an admin route.
 * @param {Function} props.onToggle Turn the module on.
 * @param {boolean}  props.busy     The switch is saving.
 * @param {string}   props.planHref Link to the plans page for this module's plan.
 * @param {Function} props.onClose  Close the drawer.
 */
export default function ModuleGuide( { module: m, setup, canGo, go, onToggle, busy, planHref, onClose } ) {
	const guide = m.guide || null;
	const links = guide && m.on ? guide.links.filter( ( l ) => canGo( l.to ) ) : [];
	const open = ( to ) => {
		onClose();
		go( to );
	};
	let state = m.connect ? ( m.on ? __( 'Connected', 'bookalia' ) : __( 'Not connected', 'bookalia' ) ) : m.on ? __( 'On', 'bookalia' ) : __( 'Off', 'bookalia' );
	if ( ! m.available ) {
		/* translators: %s: plan name, like Pro. */
		state = sprintf( __( 'Comes with Bookalia %s', 'bookalia' ), m.plan_label );
	}
	let main = null;
	if ( ! m.available ) {
		main = (
			<a className="btn dk" href={ planHref } target="_blank" rel="noopener noreferrer">
				{ sprintf( /* translators: %s: plan name, like Pro. */ __( 'See the %s plan', 'bookalia' ), m.plan_label ) }
			</a>
		);
	} else if ( ! m.on && ! m.connect ) {
		main = (
			<button type="button" className="btn dk" disabled={ busy } onClick={ onToggle }>
				{ sprintf( /* translators: %s: feature name. */ __( 'Turn on %s', 'bookalia' ), m.name ) }
			</button>
		);
	} else if ( setup && canGo( setup ) ) {
		main = (
			<button type="button" className="btn dk" onClick={ () => open( setup ) }>
				{ __( 'Open settings', 'bookalia' ) }
			</button>
		);
	}

	return (
		<Drawer
			title={ m.name }
			help={ state }
			onClose={ onClose }
			footer={
				<Fragment>
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Close', 'bookalia' ) }
					</button>
					{ main }
				</Fragment>
			}
		>
			<div className="dsec" style={ { display: 'flex', gap: 12, alignItems: 'flex-start' } }>
				<FeatureIcon id={ m.id } icon={ P[ m.icon ] ? m.icon : 'grid' } off={ ! m.on } />
				<p style={ { margin: 0, fontSize: 14, lineHeight: 1.5 } }>{ m.description }</p>
			</div>
			{ guide && guide.where && (
				<Section n={ 1 } title={ __( 'Where it shows', 'bookalia' ) }>
					<p style={ { margin: 0, fontSize: 14, lineHeight: 1.5 } }>{ guide.where }</p>
				</Section>
			) }
			{ guide && guide.steps.length > 0 && (
				<Section n={ guide.where ? 2 : 1 } title={ __( 'How to use it', 'bookalia' ) }>
					<ol className="bk-guide-steps">
						{ guide.steps.map( ( s, i ) => (
							<li key={ i }>{ s }</li>
						) ) }
					</ol>
				</Section>
			) }
			{ links.length > 0 && (
				<Section n={ ( guide.where ? 1 : 0 ) + ( guide.steps.length ? 1 : 0 ) + 1 } title={ __( 'Related', 'bookalia' ) }>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						{ links.map( ( l ) => (
							<button key={ l.to } type="button" className="btn sm" onClick={ () => open( l.to ) }>
								{ l.label }
							</button>
						) ) }
					</div>
				</Section>
			) }
			{ ! guide && (
				<div className="dsec">
					<p className="muted" style={ { margin: 0, fontSize: 14, lineHeight: 1.5 } }>
						{ m.available
							? __( 'Turn it on, then look for it in the menu and in Settings.', 'bookalia' )
							: sprintf( /* translators: %s: plan name, like Pro. */ __( 'This feature comes with Bookalia %s. See what is included on getbookalia.com.', 'bookalia' ), m.plan_label ) }
					</p>
				</div>
			) }
		</Drawer>
	);
}
