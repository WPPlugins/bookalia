/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Version: the installed Bookalia version, the database version and
 * "What's new" from the readme.txt inside the plugin. Nothing here talks to outside servers.
 *
 * An add-on adds to it with two filters:
 * - bookalia.admin.versionRows: rows [ { id, label, value, status, note } ], with the info.
 * - bookalia.admin.versionParts: parts [ { id, body: ( info, flash, reload ) => element } ].
 */
import { createElement, Fragment } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../../term';
import { useLoad, Loading, LoadError } from '../parts';

// A version row. status: 'ok' (green), 'warn' (amber) or '' (no pill).
function VersionRow( { label, value, status, pill, note } ) {
	return (
		<div className="irow bk-ver">
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ label }
				</div>
				{ note && <div className={ 'ihelp' + ( 'warn' === status ? ' bk-ver-warn' : '' ) }>{ note }</div> }
			</div>
			<div className="bk-ver-v">
				<b dir="ltr">{ value }</b>
				{ pill && <span className={ 'pill ' + ( 'warn' === status ? 'p-pend' : 'p-conf' ) }>{ pill }</span> }
			</div>
		</div>
	);
}

function WhatsNew( { entries } ) {
	if ( ! entries || ! entries.length ) {
		return null;
	}
	return (
		<Fragment>
			<h3 className="ihead">{ __( "What's new", 'bookalia' ) }</h3>
			<div className="bk-news">
				{ entries.map( ( e, i ) => (
					<details key={ e.version } className="bk-news-i" open={ 0 === i }>
						<summary>
							<b dir="ltr">{ e.version }</b>
							{ 0 === i && <span className="pill p-mute">{ __( 'Latest', 'bookalia' ) }</span> }
						</summary>
						<ul>
							{ e.notes.map( ( n, k ) => (
								<li key={ k }>{ n }</li>
							) ) }
						</ul>
					</details>
				) ) }
			</div>
		</Fragment>
	);
}

export default function Version( { flash } ) {
	const load = useLoad( 'version' );
	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : <Loading />;
	}
	const info = load.data;
	const db = info.db || {};
	const rows = applyFilters(
		'bookalia.admin.versionRows',
		[
			{ id: 'bookalia', label: __( 'Bookalia', 'bookalia' ), value: info.version },
			{
				id: 'db',
				label: __( 'Database', 'bookalia' ),
				value: String( db.current ),
				status: db.ok ? 'ok' : 'warn',
				pill: db.ok ? __( 'Up to date', 'bookalia' ) : __( 'Updating', 'bookalia' ),
				note: db.ok
					? __( 'Your Bookalia tables match this version.', 'bookalia' )
					: sprintf(
							/* translators: 1: database version now, 2: database version needed. */
							__( 'Bookalia is updating its tables (%1$d of %2$d). Reload this page in a minute.', 'bookalia' ),
							db.current,
							db.latest
					  ),
			},
			{ id: 'wp', label: __( 'WordPress', 'bookalia' ), value: info.wp },
			{ id: 'php', label: __( 'PHP', 'bookalia' ), value: info.php },
		],
		info
	);
	const parts = applyFilters( 'bookalia.admin.versionParts', [], info );

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Installed versions', 'bookalia' ) }</h3>
			<div className="ilist">
				{ rows.map( ( r ) => (
					<VersionRow key={ r.id } label={ r.label } value={ r.value } status={ r.status } pill={ r.pill } note={ r.note } />
				) ) }
			</div>
			<p className="ihelp bk-note" style={ { margin: 0 } }>
				{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Updates to Bookalia show in Dashboard, Updates, like any other plugin. Your settings and %s stay when you update.', 'bookalia' ), term( 'booking', 'plural' ) ) }
			</p>
			{ parts.map( ( p ) => (
				<Fragment key={ p.id }>{ p.body( info, flash, load.reload ) }</Fragment>
			) ) }
			<WhatsNew entries={ info.changelog } />
		</Fragment>
	);
}
