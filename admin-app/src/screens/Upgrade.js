/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Upgrade: what each paid plan adds, with links to getbookalia.com.
 * A static page people open themselves: Free is always the current plan and the Pro, Business
 * and Elite cards always show. No pop-ups, no nags, nothing locked in the free plugin.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { Icon } from '../icons';
import { tileFor } from '../screens';
import { planUrl } from './Modules';
import { INCLUDED, FEATURED, PLANS, ROWS } from './upgrade/plans';
import Lia from '../Lia';

const T = { __, sprintf, term };
const tickColor = ( c ) => ( '#5B4BF5' === c ? 'var(--act)' : c );

export default function Upgrade() {
	const plans = PLANS( T );
	const mine = plans[ 0 ];
	const up = plans.slice( 1 );
	const featured = plans.find( ( p ) => p.id === FEATURED );

	return (
		<Fragment>
			<section className="card glass upg-hero" aria-labelledby="upg-mine">
				<div className="upg-hero-main">
					<span className="upg-eyebrow">
						{ __( 'Your plan', 'bookalia' ) }
					</span>
					<div className="upg-mine">
						<span className="tile" style={ tileFor( mine.color ) }>
							<Icon d={ mine.icon } size={ 20 } width={ 2.1 } />
						</span>
						<h2 id="upg-mine" className="upg-name">
							{ sprintf(
								/* translators: %s: plan name. */ __(
									'Bookalia %s',
									'bookalia'
								),
								mine.name
							) }
						</h2>
						<span className="pill upg-active">
							{ __( 'Active', 'bookalia' ) }
						</span>
					</div>
					<p className="muted upg-sub">{ mine.line }</p>
				</div>
				<Lia pose="point" size={ 132 } className="upg-lia" />
			</section>

			<section className="upg-choose" aria-labelledby="upg-choose">
				<div className="upg-choose-h">
					<h2 id="upg-choose" className="h2">
						{ __( 'Choose your next plan', 'bookalia' ) }
					</h2>
					<a
						className="upg-cmplink"
						href="#upg-compare"
						onClick={ ( e ) => {
							// The address after # is the screen, so scroll without changing it.
							e.preventDefault();
							const table = document.getElementById( 'upg-compare' );
							if ( table ) {
								table.scrollIntoView( { behavior: 'smooth' } );
							}
						} }
					>
						{ __( 'Compare every feature', 'bookalia' ) }
					</a>
				</div>
				<div className={ 'upg-plans upg-n' + up.length }>
					{ up.map( ( p ) => (
						<section
							key={ p.id }
							className="card glass upg-plan"
							aria-labelledby={ 'plan-' + p.id }
						>
							<div className="upg-ph">
								<span
									className="tile"
									style={ tileFor( p.color ) }
								>
									<Icon
										d={ p.icon }
										size={ 18 }
										width={ 2.1 }
									/>
								</span>
								<div className="upg-pt">
									<h3
										id={ 'plan-' + p.id }
										className="upg-pname"
									>
										{ p.name }
									</h3>
								</div>
							</div>
							<span className="upg-line">{ p.line }</span>
							<ul className="upg-list">
								{ p.items.map( ( it ) => (
									<li key={ it }>
										<span
											style={ {
												color: tickColor( p.color ),
												flex: 'none',
											} }
										>
											<Icon
												d="tick"
												size={ 16 }
												width={ 2.6 }
											/>
										</span>
										<span>{ it }</span>
									</li>
								) ) }
							</ul>
							<a
								className="btn upg-buy"
								href={ planUrl( p.id ) }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ sprintf(
									/* translators: %s: plan name. */ __(
										'Upgrade to %s',
										'bookalia'
									),
									p.name
								) }
								<span className="screen-reader-text">
									{ __( '(opens in a new tab)', 'bookalia' ) }
								</span>
							</a>
						</section>
					) ) }
				</div>
			</section>

			{ featured && featured.why && (
				<section className="upg-why" aria-labelledby="upg-why">
					<h2 id="upg-why" className="h2">
						{ sprintf(
							/* translators: %s: plan name. */ __(
								'What you get with %s',
								'bookalia'
							),
							featured.name
						) }
					</h2>
					<div className="upg-whygrid">
						{ featured.why.map( ( w ) => (
							<div key={ w[ 1 ] } className="card glass upg-whyc">
								<span className="upg-whyi">
									<Icon
										d={ w[ 0 ] }
										size={ 18 }
										width={ 2.1 }
									/>
								</span>
								<b>{ w[ 1 ] }</b>
								<span className="muted">{ w[ 2 ] }</span>
							</div>
						) ) }
					</div>
				</section>
			) }

			<section
				className="card glass upg-compare"
				id="upg-compare"
				aria-labelledby="upg-cmp"
			>
				<h2 id="upg-cmp" className="h2">
					{ __( 'Compare plans', 'bookalia' ) }
				</h2>
				<div
					className="upg-tscroll"
					role="region"
					aria-labelledby="upg-cmp"
					tabIndex={ 0 }
				>
					<table className="upg-table">
						<thead>
							<tr>
								<th scope="col">
									<span className="screen-reader-text">
										{ __( 'Feature', 'bookalia' ) }
									</span>
								</th>
								{ plans.map( ( p ) => (
									<th
										key={ p.id }
										scope="col"
										className={
											p.id === mine.id ? 'upg-col' : ''
										}
									>
										{ p.name }
									</th>
								) ) }
							</tr>
						</thead>
						{ ROWS( T ).map( ( g ) => (
							<tbody key={ g.id }>
								<tr className="upg-grp">
									<th
										scope="rowgroup"
										colSpan={ plans.length + 1 }
									>
										{ g.name }
									</th>
								</tr>
								{ g.rows.map( ( r ) => (
									<tr key={ r[ 0 ] }>
										<th scope="row">{ r[ 0 ] }</th>
										{ plans.map( ( p ) => {
											const has = (
												INCLUDED[ r[ 1 ] ] || []
											).includes( p.id );
											return (
												<td
													key={ p.id }
													className={
														p.id === mine.id
															? 'upg-col'
															: ''
													}
												>
													{ has ? (
														<span className="upg-yes">
															<Icon
																d="tick"
																size={ 15 }
																width={ 2.8 }
															/>
															<span className="screen-reader-text">
																{ __(
																	'Included',
																	'bookalia'
																) }
															</span>
														</span>
													) : (
														<span
															className="upg-no"
															aria-label={ __(
																'Not included',
																'bookalia'
															) }
														>
															–
														</span>
													) }
												</td>
											);
										} ) }
									</tr>
								) ) }
							</tbody>
						) ) }
					</table>
				</div>
			</section>

			<div className="upg-trust">
				{ [
					[
						'clock',
						__( 'Try any plan free for 14 days', 'bookalia' ),
					],
					[ 'shield', __( 'Money back within 30 days', 'bookalia' ) ],
					[
						'grid',
						__(
							'Everything included. No add-ons to buy, ever.',
							'bookalia'
						),
					],
					[
						'download',
						__( 'Updates and help included', 'bookalia' ),
					],
				].map( ( t ) => (
					<div key={ t[ 1 ] } className="upg-trusti">
						<Icon d={ t[ 0 ] } size={ 18 } width={ 2 } />
						<span>{ t[ 1 ] }</span>
					</div>
				) ) }
			</div>

			<section className="card glass upg-faq" aria-labelledby="upg-faq">
				<h2 id="upg-faq" className="h2">
					{ __( 'Questions', 'bookalia' ) }
				</h2>
				{ [
					[
						__( 'Do I lose anything when I upgrade?', 'bookalia' ),
						sprintf(
							/* translators: %1$s, %2$s: business words, like service or client. */ __(
								'No. Install Bookalia Pro next to this plugin. Your settings, %1$s and %2$s stay as they are.',
								'bookalia'
							),
							term( 'booking', 'plural' ),
							term( 'customer', 'plural' )
						),
					],
					[
						__( 'Do I need to buy add-ons later?', 'bookalia' ),
						__(
							'Never. Pro has every module built in. Your plan decides which ones you can turn on.',
							'bookalia'
						),
					],
					[
						__( 'Can I move to a bigger plan later?', 'bookalia' ),
						__(
							'Yes. Change your plan at any time and the new modules show up in the Features page.',
							'bookalia'
						),
					],
					[
						__( 'What if it is not right for me?', 'bookalia' ),
						__(
							'Ask for your money back within 30 days. No questions.',
							'bookalia'
						),
					],
				].map( ( f ) => (
					<details key={ f[ 0 ] } className="upg-q">
						<summary>
							{ f[ 0 ] }
							<Icon d="down" size={ 14 } width={ 2.4 } />
						</summary>
						<p className="muted">{ f[ 1 ] }</p>
					</details>
				) ) }
			</section>
		</Fragment>
	);
}
