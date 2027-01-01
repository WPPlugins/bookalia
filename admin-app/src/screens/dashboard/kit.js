/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Parts shared by the dashboard widgets: the icon tile and one card that draws any widget whose
 * numbers come from GET dashboard/widgets/{id}. Add-ons get the card as helpers.Stat in the
 * bookalia.admin.dashboardWidgets filter, so its widgets look the same without importing Free.
 */
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DEFAULT_ICON, Icon, P } from '../../icons';
import { moduleIcon } from '../../moduleIcons';
import { tileFor } from '../../screens';
import { useLoad } from '../parts';
import Lia from '../../Lia';

/**
 * The drawn path for a widget: its own icon, then its module's icon.
 *
 * @param {Object} w Widget { id, icon, module }.
 * @return {string} Icon name or path, or ''.
 */
export const iconOf = ( w ) => ( w.icon && ( P[ w.icon ] || /^M/.test( w.icon ) ) ? w.icon : '' ) || moduleIcon( w.module || w.id ) || '';

// The coloured rounded tile with a line icon (the default icon when a widget has none).
export function WTile( { w, small } ) {
	const d = iconOf( w );
	return (
		<span className={ 'tile' + ( small ? ' wt-sm' : '' ) } style={ tileFor( w.color ) } aria-hidden="true">
			<Icon d={ d || DEFAULT_ICON } size={ small ? 14 : 16 } width={ 2.1 } />
		</span>
	);
}

// One card for widgets with their own numbers: stats on top, a short list below, a link out.
export function StatWidget( { id, title, w, go } ) {
	const load = useLoad( 'dashboard/widgets/' + id );
	const d = load.data;
	const head = 'dw-' + id;
	return (
		<section className={ 'card glass dkw' + ( d && d.empty ? ' is-empty' : '' ) } aria-labelledby={ head } aria-busy={ ! d && ! load.error }>
			<div className="chead">
				<h2 id={ head } className="h2 hwt">
					{ w && <WTile w={ w } small /> }
					<span>{ title }</span>
				</h2>
				{ d && d.link && (
					<button type="button" className="btn sm gh" onClick={ () => go && go( d.link ) }>
						{ __( 'See all', 'bookalia' ) }
					</button>
				) }
			</div>
			{ ! d && ! load.error && <p className="muted">{ __( 'Loading...', 'bookalia' ) }</p> }
			{ load.error && (
				<p className="muted" role="alert">
					{ load.error }{ ' ' }
					<button type="button" className="btn sm gh" onClick={ load.reload }>
						{ __( 'Try again', 'bookalia' ) }
					</button>
				</p>
			) }
			{ d && d.empty && (
				<div className="bk-quiet">
					<Lia pose="sit" size={ 54 } />
					<p className="muted swe">{ d.empty_text || __( 'Nothing here yet.', 'bookalia' ) }</p>
				</div>
			) }
			{ d && ! d.empty && d.stats.length > 0 && (
				<div className="swst">
					{ d.stats.map( ( s, i ) => (
						<div key={ i } className="swc">
							<span className="muted swl">{ s.label }</span>
							<b className={ 'swv' + ( s.tone ? ' t-' + s.tone : '' ) }>{ '' !== s.value ? s.value : '-' }</b>
							{ s.sub && <span className={ 'sws' + ( s.tone ? ' t-' + s.tone : '' ) }>{ s.sub }</span> }
						</div>
					) ) }
				</div>
			) }
			{ d && ! d.empty && d.list.length > 0 && (
				<div className="swli">
					{ d.list_title && <div className="muted swlt">{ d.list_title }</div> }
					<div className="swrows">
					{ d.list.map( ( r, i ) => (
						<div key={ i } className="lrow swr">
							<span className="swdot" aria-hidden="true" />
							<span style={ { flex: 1, minWidth: 0 } }>
								<b className="swrt">{ r.title }</b>
								{ r.sub && <span className="muted swrs">{ r.sub }</span> }
							</span>
							{ r.value && <b className="swrv">{ r.value }</b> }
						</div>
					) ) }
					</div>
				</div>
			) }
			{ d && d.note && (
				<p className="swn" role="status">
					{ d.note }
				</p>
			) }
			{ d && d.link && d.link_label && (
				<button type="button" className="btn sm" style={ { marginTop: 14 } } onClick={ () => go && go( d.link ) }>
					{ d.link_label }
				</button>
			) }
		</section>
	);
}

// The card shell every widget uses: glass card, a header with the icon tile and title, an
// optional action on the right. Add-ons wrap their own widgets in it (helpers.Card).
export function WidgetCard( { w, title, action, children } ) {
	const head = 'dwc-' + ( ( w && w.id ) || 'x' );
	return (
		<section className="card glass" aria-labelledby={ head }>
			<div className="chead">
				<h2 id={ head } className="h2 hwt">
					{ w && <WTile w={ w } small /> }
					<span>{ title }</span>
				</h2>
				{ action }
			</div>
			{ children }
		</section>
	);
}
