/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "At a glance": rows of small number boxes (Bookalia\Dashboard\Glance). Each row has a title,
 * a short line, an "N need you" pill and See all; it leads with one wide box, then four. Each
 * box links to the screen behind its number.
 *
 * An add-on adds rows or boxes on the server (bookalia_dashboard_glance) or here with the
 * bookalia.admin.glanceRows filter: ( rows, data ) => rows.
 */
import { createElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { Icon } from '../../icons';
import { tileFor } from '../../screens';

const OUT = ( link ) => /^https?:/.test( link || '' );

// How many boxes in a row are waiting (orange) or late (red).
export const needs = ( r ) => ( r.tiles || [] ).filter( ( t ) => 'warn' === t.tone || 'bad' === t.tone ).length;

// A small trend line from recent values, oldest first. Decoration only: the number says it in words.
export function Spark( { v } ) {
	if ( ! v || v.length < 2 ) {
		return null;
	}
	const max = Math.max( ...v ) || 1;
	const step = 100 / ( v.length - 1 );
	const pts = v.map( ( n, i ) => ( i * step ).toFixed( 1 ) + ',' + ( 28 - ( n / max ) * 24 ).toFixed( 1 ) ).join( ' ' );
	return (
		<svg className="bk-gl-spark" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true" focusable="false">
			<polyline points={ '0,30 ' + pts + ' 100,30' } className="a" />
			<polyline points={ pts } className="l" />
		</svg>
	);
}

export default function Glance( { d, go } ) {
	const rows = applyFilters( 'bookalia.admin.glanceRows', ( d && d.rows ) || [], d ).filter( ( r ) => r && r.tiles && r.tiles.length );
	if ( ! rows.length ) {
		return null;
	}
	const open = ( e, link ) => {
		if ( ! link || OUT( link ) ) {
			return;
		}
		e.preventDefault();
		go( link );
	};
	return (
		<section className="bk-glance" aria-label={ __( 'At a glance', 'bookalia' ) }>
			{ rows.map( ( r ) => {
				const need = needs( r );
				return (
					<div key={ r.id } className="bk-gl-row" data-row={ r.id }>
						<div className="bk-gl-head">
							<span className="tile wt-sm" style={ tileFor( r.color || '#5F6079' ) } aria-hidden="true">
								<Icon d={ r.icon || 'dash' } size={ 14 } width={ 2.1 } />
							</span>
							<h2 className="bk-gl-t">{ r.title }</h2>
							{ r.sub && <span className="muted bk-gl-s">{ r.sub }</span> }
							{ need > 0 && (
								<span className="bk-gl-need">
									{ sprintf( /* translators: %d: boxes that need attention. */ __( '%d need you', 'bookalia' ), need ) }
								</span>
							) }
							{ r.link && (
								<a className="btn sm gh bk-gl-all" href={ OUT( r.link ) ? r.link : '#/' + r.link } onClick={ ( e ) => open( e, r.link ) } target={ OUT( r.link ) ? '_blank' : undefined } rel={ OUT( r.link ) ? 'noopener noreferrer' : undefined }>
									{ __( 'See all', 'bookalia' ) }
								</a>
							) }
						</div>
						<div className={ 'bk-gl-grid n' + Math.min( 5, r.tiles.length ) }>
							{ r.tiles.slice( 0, 5 ).map( ( t, i ) => {
								const out = OUT( t.link );
								const link = t.link || r.link || 'dashboard';
								return (
									<a
										key={ i }
										className={ 'bk-gl-box' + ( 0 === i ? ' is-lead' : '' ) + ( t.tone ? ' t-' + t.tone : '' ) }
										href={ out ? link : '#/' + link }
										onClick={ ( e ) => open( e, link ) }
										target={ out ? '_blank' : undefined }
										rel={ out ? 'noopener noreferrer' : undefined }
										style={ { '--gl': r.color || '#5F6079' } }
									>
										<span className="bk-gl-top">
											<span className="bk-gl-ic" aria-hidden="true">
												<Icon d={ t.icon || r.icon || 'dash' } size={ 14 } width={ 2.1 } />
											</span>
											<span className="bk-gl-l">{ t.label }</span>
											<span className="bk-gl-go" aria-hidden="true">
												<Icon d="M7 17 17 7M9 7h8v8" size={ 13 } width={ 2.2 } />
											</span>
										</span>
										<b className="bk-gl-v">{ t.value }</b>
										{ t.sub && <span className="bk-gl-sub">{ t.sub }</span> }
										<Spark v={ t.spark } />
									</a>
								);
							} ) }
						</div>
					</div>
				);
			} ) }
		</section>
	);
}
