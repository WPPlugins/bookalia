/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * "Share booking link": pick a page and a service, and copy or send a link that opens the
 * booking form with them chosen. Builds on the address prefill the form already reads
 * (?service=). With "Customer can change the choices" off, the link adds bk_lock=1 and the
 * form keeps the choices. Add-ons add more choices and ways to share
 * through the bookalia.admin.share* filters.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import Drawer from '../../shell/Drawer';
import { useLoad, SwitchEnd, Loading, LoadError } from '../parts';
import { term } from '../../term';

export function buildShareLink( base, f, extra ) {
	if ( ! base ) {
		return '';
	}
	const url = new URL( base, window.location.origin );
	if ( f.service ) {
		url.searchParams.set( 'service', f.service );
	}
	Object.entries( extra || {} ).forEach( ( [ k, v ] ) => v && url.searchParams.set( k, v ) );
	if ( ! f.change && ( f.service || Object.values( extra || {} ).some( Boolean ) ) ) {
		url.searchParams.set( 'bk_lock', '1' );
	}
	return url.toString();
}

export function ShareDrawer( { flash, onClose } ) {
	const opts = useLoad( 'share' );
	const [ f, setF ] = useState( { page: '', service: '', change: true } );
	if ( ! opts.data ) {
		return (
			<Drawer title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Share %s link', 'bookalia' ), term( 'booking' ) ) } onClose={ onClose } footer={ null }>
				{ opts.error ? <LoadError message={ opts.error } retry={ opts.reload } /> : <Loading /> }
			</Drawer>
		);
	}
	const put = ( p ) => setF( Object.assign( {}, f, p ) );
	const pages = opts.data.pages;
	const page = pages.find( ( p ) => String( p.id ) === f.page ) || pages[ 0 ];
	const extra = applyFilters( 'bookalia.admin.shareParams', {}, f );
	const link = buildShareLink( page ? page.url : '', f, extra );
	const svc = opts.data.services.find( ( s ) => String( s.id ) === f.service );
	const text = svc
		? sprintf( /* translators: 1: service name, 2: link. */ __( 'Book %1$s here: %2$s', 'bookalia' ), svc.name, link )
		: sprintf( /* translators: %s: link. */ __( 'Book here: %s', 'bookalia' ), link );
	const copy = () => {
		const done = () => flash( __( 'Link copied', 'bookalia' ) );
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard.writeText( link ).then( done ).catch( () => window.prompt( __( 'Copy this link', 'bookalia' ), link ) );
		} else {
			window.prompt( __( 'Copy this link', 'bookalia' ), link );
		}
	};
	const mail = 'mailto:?subject=' + encodeURIComponent( sprintf( /* translators: %s: booking word, like "booking". */ __( 'Your %s link', 'bookalia' ), term( 'booking' ) ) ) + '&body=' + encodeURIComponent( text );

	return (
		<Drawer title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Share %s link', 'bookalia' ), term( 'booking' ) ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'A link that opens the %s form with your choices already picked.', 'bookalia' ), term( 'booking' ) ) } onClose={ onClose } footer={ null }>
			{ ! pages.length && <div className="err">{ sprintf( /* translators: %s: business word for booking. */ __( 'No published page has the %s form yet. Add one in Website pages.', 'bookalia' ), term( 'booking' ) ) }</div> }
			{ pages.length > 0 && (
				<Fragment>
					<div className="field">
						<label htmlFor="sh-page">{ __( 'Page', 'bookalia' ) }</label>
						<select id="sh-page" className="tin" value={ page ? String( page.id ) : '' } onChange={ ( e ) => put( { page: e.target.value } ) }>
							{ pages.map( ( p ) => (
								<option key={ p.id } value={ String( p.id ) }>
									{ p.title }
								</option>
							) ) }
						</select>
					</div>
					<div className="field">
						<label htmlFor="sh-svc">{ term( 'service', 'singular', true ) }</label>
						<select id="sh-svc" className="tin" value={ f.service } onChange={ ( e ) => put( { service: e.target.value } ) }>
							<option value="">{ __( 'Let them pick', 'bookalia' ) }</option>
							{ opts.data.services.map( ( s ) => (
								<option key={ s.id } value={ String( s.id ) }>
									{ s.name }
								</option>
							) ) }
						</select>
					</div>
					{ applyFilters( 'bookalia.admin.shareFields', [], { f, put } ) }
					<div className="irow" style={ { padding: 0 } }>
						<div className="g">
							<div className="il">{ sprintf( /* translators: %s: customer word, like "customer". */ __( '%s can change the choices', 'bookalia' ), term( 'customer', 'singular', true ) ) }</div>
							<div className="ihelp">{ __( 'When off, the form keeps what this link picked.', 'bookalia' ) }</div>
						</div>
						<SwitchEnd on={ f.change } label={ __( 'Can change the choices', 'bookalia' ) } onClick={ () => put( { change: ! f.change } ) } />
					</div>
					<div className="field">
						<label htmlFor="sh-link">{ __( 'Your link', 'bookalia' ) }</label>
						<input id="sh-link" className="tin" type="text" readOnly dir="ltr" value={ link } onFocus={ ( e ) => e.target.select() } data-testid="share-link" />
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
						<button type="button" className="btn dk" onClick={ copy }>
							{ __( 'Copy link', 'bookalia' ) }
						</button>
						<a className="btn" href={ mail }>
							{ __( 'Send by email', 'bookalia' ) }
						</a>
						{ applyFilters( 'bookalia.admin.shareActions', [], { link, text, flash } ) }
					</div>
				</Fragment>
			) }
		</Drawer>
	);
}

export default function ShareButton( { flash, className } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<Fragment>
			<button type="button" className={ className || 'btn gh' } onClick={ () => setOpen( true ) }>
				{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Share %s link', 'bookalia' ), term( 'booking' ) ) }
			</button>
			{ open && <ShareDrawer flash={ flash } onClose={ () => setOpen( false ) } /> }
		</Fragment>
	);
}
