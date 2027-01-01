/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Bookalia admin app. Mounts the shell on the Bookalia page in wp-admin.
 *
 * It starts on dom ready, after every script on the page has run, so an add-on's
 * script has added its filters (see extend.js) before the app reads its lists.
 */
import { createElement, createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';
import { doAction } from '@wordpress/hooks';
import App from './App';
import applyAdminFilters from './extend';
import { startWebApp } from './app/install';
import { labelTables } from './table';
import startFocusField from './focusField';
import './ui';
import './screens/services/dailyLimit';
import './admin.css';

domReady( () => {
	const mount = document.getElementById( 'bookalia-admin' );
	if ( ! mount ) {
		return;
	}
	const boot = window.bookaliaAdmin || {};
	// The Bookalia language can differ from the WordPress one (Settings, General).
	if ( boot.lang ) {
		mount.setAttribute( 'lang', boot.lang );
		mount.setAttribute( 'dir', boot.dir || 'ltr' );
	}
	applyAdminFilters( boot );
	createRoot( mount ).render( <App boot={ boot } /> );
	labelTables( mount );
	doAction( 'bookalia.admin.started', boot );
	startWebApp( boot );
	startFocusField();
} );
