/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Debug logs: switch logging on per area, and view, download or clear
 * each log. Logs stay in a private folder and never hold passwords, keys or card numbers.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Loading, LoadError } from '../parts';
import { useSection, SwitchRow, SaveBar, downloadText } from './section';
import { term } from '../../term';

// Add-ons add their own areas.
const areas = () =>
	applyFilters( 'bookalia.admin.debugLogAreas', [
		[ 'payments', __( 'Payments', 'bookalia' ), __( 'Payments that come in and payment problems.', 'bookalia' ) ],
		[ 'emails', __( 'Emails', 'bookalia' ), __( 'Every email the site sends or fails to send. Addresses are partly hidden.', 'bookalia' ) ],
		[ 'bookings', term( 'booking', 'plural', true ), sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s, status changes and moves.', 'bookalia' ), term( 'booking', 'plural' ) ) ],
		[ 'import_export', __( 'Import and export', 'bookalia' ), __( 'Each export and import, with what came in.', 'bookalia' ) ],
		[ 'ai', __( 'AI assistant', 'bookalia' ), __( 'Each answer from your AI provider, with its status. Never your key or the questions.', 'bookalia' ) ],
		[ 'calendar_sync', __( 'Calendar sync', 'bookalia' ), __( 'Events saved to and removed from your Google Calendar.', 'bookalia' ) ],
	] );

const size = ( bytes ) => ( bytes < 1024 ? sprintf( /* translators: %d: bytes. */ __( '%d bytes', 'bookalia' ), bytes ) : sprintf( /* translators: %s: kilobytes. */ __( '%s KB', 'bookalia' ), Math.ceil( bytes / 1024 ) ) );

export default function DebugLogs( { flash } ) {
	const s = useSection( 'debug-log', __( 'Debug logs saved', 'bookalia' ) );
	const [ open, setOpen ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ q, setQ ] = useState( '' );
	const [ since, setSince ] = useState( '' );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const sizes = s.form.sizes || {};
	const load = ( area ) => api( 'settings/debug-log/' + area, { query: { q: q.trim(), since } } );
	const view = ( area ) => {
		setBusy( area );
		load( area )
			.then( ( r ) => setOpen( { area, text: r.text } ) )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};
	const download = ( area ) => {
		setBusy( area );
		load( area )
			.then( ( r ) => downloadText( 'bookalia-' + area + ( q.trim() || since ? '-filtered' : '' ) + '-log.txt', r.text ) )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};
	const clear = ( area ) => {
		setBusy( area );
		api( 'settings/debug-log/' + area, { method: 'DELETE' } )
			.then( () => {
				s.saved.setData( Object.assign( {}, s.saved.data, { sizes: Object.assign( {}, sizes, { [ area ]: 0 } ) } ) );
				s.set( { sizes: Object.assign( {}, sizes, { [ area ]: 0 } ) } );
				if ( open && open.area === area ) {
					setOpen( null );
				}
				flash( __( 'Log cleared', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};

	return (
		<Fragment>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'Turn a log on while you look into a problem, then turn it off. Logs are saved in a private folder on your server that nobody can open from the web, and old lines are removed when a log gets big.', 'bookalia' ) }
			</p>
			<div className="ilist">
				{ areas().map( ( a ) => (
					<SwitchRow key={ a[ 0 ] } label={ a[ 1 ] } help={ a[ 2 ] } on={ s.form[ a[ 0 ] ] } onClick={ () => s.set( { [ a[ 0 ] ]: ! s.form[ a[ 0 ] ] } ) } />
				) ) }
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash, Object.fromEntries( areas().map( ( a ) => [ a[ 0 ], !! s.form[ a[ 0 ] ] ] ) ) ) } />

			<h3 className="ihead">{ __( 'Log files', 'bookalia' ) }</h3>
			<div className="row2">
				<div className="fl">
					<label className="lbl" htmlFor="dl-q">
						{ __( 'Only lines with', 'bookalia' ) }
					</label>
					<input id="dl-q" className="tin" type="search" value={ q } onChange={ ( e ) => setQ( e.target.value ) } placeholder={ sprintf( /* translators: %s: business word for booking. */ __( 'For example: failed, or the %s number', 'bookalia' ), term( 'booking' ) ) } />
				</div>
				<div className="fl">
					<label className="lbl" htmlFor="dl-since">
						{ __( 'From this day', 'bookalia' ) }
					</label>
					<input id="dl-since" className="tin" type="date" value={ since } onChange={ ( e ) => setSince( e.target.value ) } />
				</div>
			</div>
			<p className="ihelp" style={ { margin: 0 } }>
				{ __( 'View and Download use this filter. Leave it empty for the whole log.', 'bookalia' ) }
			</p>
			<div className="ilist">
				{ areas().map( ( a ) => {
					const has = ( sizes[ a[ 0 ] ] || 0 ) > 0;
					return (
						<div key={ a[ 0 ] } className="irow">
							<div className="g">
								<div className="il" style={ { fontWeight: 600 } }>
									{ a[ 1 ] }
								</div>
								<div className="ihelp">{ has ? size( sizes[ a[ 0 ] ] ) : __( 'Empty', 'bookalia' ) }</div>
							</div>
							<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
								<button type="button" className="btn gh" disabled={ ! has || busy === a[ 0 ] } onClick={ () => view( a[ 0 ] ) }>
									{ __( 'View', 'bookalia' ) }
								</button>
								<button type="button" className="btn gh" disabled={ ! has || busy === a[ 0 ] } onClick={ () => download( a[ 0 ] ) }>
									{ __( 'Download', 'bookalia' ) }
								</button>
								<button type="button" className="btn gh" disabled={ ! has || busy === a[ 0 ] } onClick={ () => clear( a[ 0 ] ) }>
									{ __( 'Clear', 'bookalia' ) }
								</button>
							</div>
						</div>
					);
				} ) }
			</div>
			{ open && (
				<div style={ { display: 'flex', flexDirection: 'column', gap: 8 } }>
					<div style={ { display: 'flex', alignItems: 'center', gap: 8 } }>
						<b style={ { flex: 1 } }>{ areas().find( ( a ) => a[ 0 ] === open.area )[ 1 ] }</b>
						<button type="button" className="btn gh" onClick={ () => setOpen( null ) }>
							{ __( 'Close', 'bookalia' ) }
						</button>
					</div>
					<pre className="bk-log" dir="ltr" tabIndex="0" aria-label={ __( 'Log', 'bookalia' ) }>
						{ open.text || __( 'Empty', 'bookalia' ) }
					</pre>
				</div>
			) }
		</Fragment>
	);
}
