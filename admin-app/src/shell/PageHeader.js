/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Page title, help line, the page buttons and the toolbar (search, filters, count).
 */
import { createElement, createPortal, Fragment, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Icon } from '../icons';
import { term } from '../term';
import SearchBar from './SearchBar';
import { canExport, exportMap, openExport } from '../export/ExportDialog';

/**
 * The search bar under the page title, for screens with real data. It is the shared advanced
 * search bar (SearchBar.js); the name Toolbar stays for the screens and for add-ons.
 */
export const Toolbar = SearchBar;

/**
 * Buttons a screen puts next to the page title (in the header's button row), so they line up with
 * the title instead of sitting alone above the content.
 */
export function HeaderActions( { children } ) {
	const [ el, setEl ] = useState( null );
	useEffect( () => setEl( document.getElementById( 'bk-ph-acts' ) ), [] );
	return el ? createPortal( children, el ) : null;
}

export default function PageHeader( { screen, cfg, title, help, openDrawer, flash, noToolbar } ) {
	const [ q, setQ ] = useState( '' );
	// Import and Export: a screen that handles them listens for bookalia:page-action and calls preventDefault().
	const pageAction = ( action ) => {
		const ev = new window.CustomEvent( 'bookalia:page-action', { cancelable: true, detail: { screen, action } } );
		window.dispatchEvent( ev );
		// No screen opened Download with its filters: open it for the whole list.
		if ( 'export' === action && ! ev.defaultPrevented && exportMap()[ screen ] ) {
			openExport( { dataset: exportMap()[ screen ] } );
		}
	};
	const tb = noToolbar ? null : cfg.tb;

	return (
		<Fragment>
			<div className="ph">
				<div>
					<h1 className="h1">{ title }</h1>
					<p className="sub">{ help }</p>
				</div>
				<div id="bk-ph-acts" className="ph-acts">
					{ cfg.customizeBtn && (
						<button type="button" className="btn" onClick={ () => pageAction( 'customize' ) }>
							<Icon d="sliders" size={ 16 } width={ 2.2 } />
							{ __( 'Customize', 'bookalia' ) }
						</button>
					) }
					{ cfg.importBtn && (
						<button type="button" className="btn" onClick={ () => pageAction( 'import' ) }>
							<Icon d="upload" size={ 16 } width={ 2.2 } />
							{ __( 'Import', 'bookalia' ) }
						</button>
					) }
					{ cfg.exportLabel && canExport() && ( ! exportMap()[ screen ] || ( window.bookaliaAdmin.exports || [] ).indexOf( exportMap()[ screen ] ) >= 0 ) && (
						<button type="button" className="btn" onClick={ () => pageAction( 'export' ) }>
							<Icon d="download" size={ 16 } width={ 2.2 } />
							{ cfg.exportLabel }
						</button>
					) }
					{ cfg.addLabel && (
						<button type="button" className="btn dk" onClick={ () => openDrawer( screen ) }>
							<Icon d="plus" size={ 16 } width={ 2.4 } />
							{ cfg.addLabel }
						</button>
					) }
					{ cfg.newBooking && (
						<button type="button" className="btn dk hide-m" onClick={ () => openDrawer( 'newBooking' ) }>
							<Icon d="plus" size={ 16 } width={ 2.4 } />
							{ sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s', 'bookalia' ), term( 'booking' ) ) }
						</button>
					) }
				</div>
			</div>

			{ tb && (
				<div className="ptool glass" role="search" aria-label={ title }>
					<div className="sbox">
						<Icon d="search" size={ 18 } width={ 2 } />
						<input id="pg-search" type="search" aria-label={ tb.ph } placeholder={ tb.ph } value={ q } onChange={ ( e ) => setQ( e.target.value ) } autoComplete="off" />
					</div>
					{ tb.sels.map( ( label ) => (
						<div key={ label } className="fsel">
							<select aria-label={ label } defaultValue="all">
								<option value="all">{ label }</option>
							</select>
							<Icon d="down" size={ 14 } width={ 2.6 } />
						</div>
					) ) }
					<span className="tcount">
						{ sprintf( /* translators: 1: a number, 2: what is counted, like bookings. */ __( '%1$d %2$s', 'bookalia' ), 0, tb.noun ) }
					</span>
				</div>
			) }
		</Fragment>
	);
}
