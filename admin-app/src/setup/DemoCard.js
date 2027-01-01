/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Demo data: says what it adds before it runs, then adds or removes it. Removing only deletes
 * the rows the demo added. Used in setup, Settings > General > Business type and Settings > Look.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import api from '../api';
import { useLoad } from '../screens/parts';

/**
 * What the demo adds, as a short list.
 *
 * @param {Object} props
 * @param {Object} props.plan GET setup/demo plan.
 */
export function DemoPlan( { plan } ) {
	if ( ! plan ) {
		return null;
	}
	return (
		<ul className="typel" style={ { paddingInlineStart: 0 } }>
			{ plan.services.length > 0 && (
				<li>
					<b>{ term( 'service', 'plural', true ) }</b>
					<span className="muted">{ plan.services.map( ( s ) => s.name ).join( ', ' ) }</span>
				</li>
			) }
			{ plan.extras.length > 0 && (
				<li>
					<b>{ __( 'Extras', 'bookalia' ) }</b>
					<span className="muted">{ plan.extras.join( ', ' ) }</span>
				</li>
			) }
			<li>
				<b>{ term( 'customer', 'plural', true ) }</b>
				<span className="muted">{ sprintf( /* translators: %d: number. */ __( '%d sample people with example.com emails', 'bookalia' ), plan.customers ) }</span>
			</li>
			{ plan.services.length > 0 && (
				<li>
					<b>{ term( 'booking', 'plural', true ) }</b>
					<span className="muted">{ sprintf( /* translators: %d: number. */ __( '%d around today, some paid', 'bookalia' ), plan.bookings ) }</span>
				</li>
			) }
		</ul>
	);
}

/**
 * The demo data card.
 *
 * @param {Object}   props
 * @param {Function} props.flash  Show a message.
 * @param {Function} props.onDone Called after adding, with the counts. Optional.
 * @param {string}   props.title  Heading. Optional.
 */
export default function DemoCard( { flash, onDone, title } ) {
	const demo = useLoad( 'setup/demo' );
	const [ busy, setBusy ] = useState( false );
	const [ ask, setAsk ] = useState( '' );
	const [ error, setError ] = useState( '' );
	if ( ! demo.data ) {
		return null;
	}
	const run = ( method ) => {
		setBusy( true );
		setError( '' );
		api( 'setup/demo', { method } )
			.then( ( json ) => {
				setAsk( '' );
				demo.reload();
				if ( 'POST' === method ) {
					flash( __( 'Demo data added. Everything in it is marked as a sample.', 'bookalia' ) );
					if ( onDone ) {
						onDone( json.counts );
					}
				} else {
					flash( __( 'Demo data removed. Your own data is still there.', 'bookalia' ) );
				}
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};
	const c = demo.data.counts || {};
	return (
		<Fragment>
			{ title && <h3 className="ihead">{ title }</h3> }
			<div className="ilist">
				<div className="irow" style={ { flexWrap: 'wrap', alignItems: 'flex-start' } }>
					<div className="g" style={ { flex: '1 1 260px', minWidth: 0 } }>
						<div className="il">{ demo.data.has ? __( 'Demo data is in your site', 'bookalia' ) : __( 'Add demo data', 'bookalia' ) }</div>
						<div className="ihelp">
							{ demo.data.has
								? sprintf(
										/* translators: 1: number of services, 2: business word for services, 3: number of customers, 4: business word for customers, 5: number of bookings, 6: business word for bookings. */
										__( '%1$d %2$s, %3$d %4$s and %5$d %6$s. Removing them keeps everything you added yourself.', 'bookalia' ),
										c.services || 0,
										term( 'service', 'plural' ),
										c.customers || 0,
										term( 'customer', 'plural' ),
										c.bookings || 0,
										term( 'booking', 'plural' )
								  )
								: __( 'Samples to try things with. Your business type does not add any. Every demo item is marked, and one button removes them all.', 'bookalia' ) }
						</div>
						{ 'add' === ask && (
							<div className="inset" style={ { padding: '12px 14px', marginTop: 10 } }>
								<b style={ { display: 'block', marginBottom: 6, fontSize: 14 } }>{ __( 'This adds:', 'bookalia' ) }</b>
								<DemoPlan plan={ demo.data.plan } />
							</div>
						) }
					</div>
					<span style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						{ ! demo.data.has && ! ask && (
							<button type="button" className="btn" disabled={ busy } onClick={ () => setAsk( 'add' ) }>
								{ __( 'Add demo data', 'bookalia' ) }
							</button>
						) }
						{ demo.data.has && ! ask && (
							<button type="button" className="btn rd" disabled={ busy } onClick={ () => setAsk( 'remove' ) }>
								{ __( 'Remove demo data', 'bookalia' ) }
							</button>
						) }
						{ ask && (
							<Fragment>
								<button type="button" className="btn" disabled={ busy } onClick={ () => setAsk( '' ) }>
									{ __( 'Cancel', 'bookalia' ) }
								</button>
								{ 'add' === ask ? (
									<button type="button" className="btn dk" disabled={ busy } onClick={ () => run( 'POST' ) }>
										{ busy ? __( 'Adding...', 'bookalia' ) : __( 'Yes, add it', 'bookalia' ) }
									</button>
								) : (
									<button type="button" className="btn rd" disabled={ busy } onClick={ () => run( 'DELETE' ) }>
										{ busy ? __( 'Removing...', 'bookalia' ) : __( 'Yes, remove it', 'bookalia' ) }
									</button>
								) }
							</Fragment>
						) }
					</span>
				</div>
			</div>
			{ error && (
				<div className="err" role="alert">
					{ error }
				</div>
			) }
		</Fragment>
	);
}
