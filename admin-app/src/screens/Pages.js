/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Website pages: the pages Bookalia makes, their status, and the page used for each.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import api from '../api';
import { Toolbar } from '../shell/PageHeader';
import { useLoad, Select, Switch, Loading, LoadError, hit } from './parts';

const PILL = { published: 'pill p-done', draft: 'pill p-pend', missing: 'pill p-canc' };

// The address without the site, like /book.
const pathOf = ( row ) => {
	if ( row.url ) {
		try {
			return new URL( row.url ).pathname.replace( /\/$/, '' ) || '/';
		} catch ( e ) {}
	}
	return '/' + row.slug;
};

export default function Pages( { cfg, flash } ) {
	const { data, setData, error, reload } = useLoad( 'pages' );
	const general = useLoad( 'settings/general' );
	const [ q, setQ ] = useState( '' );
	const [ st, setSt ] = useState( 'all' );
	const [ busy, setBusy ] = useState( '' );

	if ( ! data ) {
		return error ? <LoadError message={ error } retry={ reload } /> : <Loading />;
	}

	const run = ( key, path, body, done ) => {
		setBusy( key );
		return api( path, { method: 'POST', data: body } )
			.then( ( json ) => {
				setData( json );
				flash( done );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( '' ) );
	};

	const rows = data.items.filter( ( p ) => hit( q, [ p.title, p.slug, p.shortcode, p.widget ] ) && ( st === 'all' || p.status === st ) );
	const choicesFor = ( p ) => {
		const opts = data.choices.map( ( c ) => [
			String( c.id ),
			c.id === p.page_id && p.made_by_us
				? sprintf( /* translators: %s: page title. */ __( '%s (Bookalia page)', 'bookalia' ), c.title )
				: c.title,
		] );
		if ( p.page_id && ! data.choices.some( ( c ) => c.id === p.page_id ) ) {
			opts.unshift( [ String( p.page_id ), p.title ] );
		}
		return p.page_id ? opts : [ [ '', __( 'Choose another page', 'bookalia' ) ] ].concat( opts );
	};
	const createPages = !! ( general.data && general.data.create_pages );
	const toggleCreate = () =>
		api( 'settings/general', { method: 'POST', data: { create_pages: ! createPages } } )
			.then( ( json ) => {
				general.setData( json );
				flash( __( 'Saved', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) );

	return (
		<Fragment>
			<Toolbar
				label={ cfg.title }
				ph={ cfg.tb.ph }
				noun={ cfg.tb.noun }
				q={ q }
				onQ={ setQ }
				filters={ [
					{
						key: 'st',
						label: __( 'Any status', 'bookalia' ),
						value: st,
						opts: [
							[ 'published', __( 'Published', 'bookalia' ) ],
							[ 'draft', __( 'Draft', 'bookalia' ) ],
							[ 'missing', __( 'Missing', 'bookalia' ) ],
						],
					},
				] }
				onFilter={ ( k, v ) => setSt( v ) }
				shown={ rows.length }
				total={ data.items.length }
			/>

			{ data.missing > 0 && (
				<div className="card glass" style={ { display: 'flex', gap: 12, alignItems: 'center', flexWrap: 'wrap' } }>
					<div style={ { flex: 1, minWidth: 200 } }>
						<b>{ __( 'Some pages are missing', 'bookalia' ) }</b>
						<div className="muted" style={ { fontSize: 13 } }>
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Someone deleted them, or they were never made. %s still work, but links in emails may break.', 'bookalia' ), term( 'booking', 'plural', true ) ) }
						</div>
					</div>
					<button type="button" className="btn dk" disabled={ !! busy } onClick={ () => run( 'all', 'pages/missing', {}, __( 'All missing pages created', 'bookalia' ) ) }>
						{ __( 'Create missing pages', 'bookalia' ) }
					</button>
				</div>
			) }

			<div className="tbox glass">
				<table className="tbl">
					<thead>
						<tr>
							<th>{ __( 'Page', 'bookalia' ) }</th>
							<th className="c2">{ __( 'Address', 'bookalia' ) }</th>
							<th className="c3">{ __( 'What is on it', 'bookalia' ) }</th>
							<th>{ __( 'Status', 'bookalia' ) }</th>
							<th>{ __( 'Use this page', 'bookalia' ) }</th>
							<th className="tact">
								<span className="vh">{ __( 'Actions', 'bookalia' ) }</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( p ) => (
							<tr key={ p.key } data-page={ p.key }>
								<td className="lead">
									<b>{ p.title }</b>
									<div className="sub s2 mono">{ pathOf( p ) }</div>
									<div className="sub s3">{ sprintf( /* translators: %s: widget name, like Booking form. */ __( 'Bookalia %s', 'bookalia' ), p.widget ) }</div>
								</td>
								<td className="c2">
									<span className="mono">{ pathOf( p ) }</span>
								</td>
								<td className="c3">
									{ sprintf( /* translators: %s: widget name, like Booking form. */ __( 'Bookalia %s', 'bookalia' ), p.widget ) }
									<div className="muted mono" style={ { fontSize: 12 } }>
										{ p.shortcode }
									</div>
								</td>
								<td>
									<span className={ PILL[ p.status ] }>{ p.status_label }</span>
								</td>
								<td style={ { minWidth: 150, maxWidth: 240 } }>
									<Select
										full
										label={ __( 'Page to use', 'bookalia' ) }
										value={ p.page_id ? String( p.page_id ) : '' }
										opts={ choicesFor( p ) }
										onChange={ ( v ) =>
											v &&
											run( p.key, 'pages/' + p.key + '/use', { page_id: Number( v ) }, sprintf( /* translators: %s: page title. */ __( 'Bookalia now uses that page for %s', 'bookalia' ), p.title ) )
										}
									/>
								</td>
								<td className="tact">
									<div className="acts">
										{ p.status !== 'missing' && (
											<Fragment>
												<a className="btn sm gh" href={ p.url } target="_blank" rel="noopener noreferrer">
													{ __( 'View', 'bookalia' ) }
												</a>
												{ data.elementor && p.builder_url && (
													<a className="btn sm" href={ p.builder_url }>
														{ __( 'Edit with Elementor', 'bookalia' ) }
													</a>
												) }
											</Fragment>
										) }
										{ p.status === 'missing' && (
											<button
												type="button"
												className="btn sm dk"
												disabled={ !! busy }
												onClick={ () =>
													run( p.key, 'pages/' + p.key, {}, sprintf( /* translators: 1: page title, 2: address like /book. */ __( '%1$s page created at /%2$s', 'bookalia' ), p.title, p.slug ) )
												}
											>
												{ __( 'Create it', 'bookalia' ) }
											</button>
										) }
									</div>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
				{ rows.length === 0 && (
					<p className="muted" style={ { margin: 0, padding: 18, textAlign: 'center' } }>
						{ __( 'No pages match your search.', 'bookalia' ) }
					</p>
				) }
			</div>

			<div className="g2" style={ { alignItems: 'start' } }>
				{ !! ( data.builders && data.builders.length ) && (
					<section className="card glass">
						<div className="chead">
							<h2 className="h2">{ __( 'Using a page builder?', 'bookalia' ) }</h2>
						</div>
						<div className="ilist">
							{ data.builders.map( ( l ) => (
								<div className="irow" key={ l.id }>
									<div className="g">
										<div className="il">
											{ l.name }{ ' ' }
											{ l.active && <span className="pill p-done">{ __( 'On this site', 'bookalia' ) }</span> }
										</div>
										<div className="ihelp">{ l.how }</div>
									</div>
								</div>
							) ) }
						</div>
					</section>
				) }
				<section className="card glass">
					<div className="chead">
						<h2 className="h2">{ __( 'Page settings', 'bookalia' ) }</h2>
					</div>
					<div className="ilist">
						<div className="irow">
							<div className="g">
								<div className="il">{ __( 'Create these pages when the plugin is turned on', 'bookalia' ) }</div>
								<div className="ihelp">{ __( 'Only pages that do not exist yet. Nothing of yours is changed.', 'bookalia' ) }</div>
							</div>
							<Switch on={ createPages } onClick={ toggleCreate } disabled={ ! general.data } label={ __( 'Create these pages when the plugin is turned on', 'bookalia' ) } />
						</div>
					</div>
				</section>
			</div>
		</Fragment>
	);
}

Pages.ownsToolbar = true;
