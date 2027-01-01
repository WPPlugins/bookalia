/**
 * Bookalia admin app service worker. Pages of the Bookalia admin come from the network; when
 * there is no network, the offline page shows instead. Nothing else is stored.
 * Bookalia\Admin\WebApp::worker_js() fills in the settings line (BK) when it sends this file.
 */
const BK = { /* BOOKALIA_CONFIG */ };
self.addEventListener( 'install', ( e ) => {
	e.waitUntil(
		caches.open( BK.cache )
			.then( ( c ) => c.add( new Request( BK.offline, { credentials: 'same-origin' } ) ) )
			.then( () => self.skipWaiting() )
	);
} );
self.addEventListener( 'activate', ( e ) => {
	e.waitUntil(
		caches.keys()
			.then( ( keys ) => Promise.all( keys.filter( ( k ) => k.indexOf( 'bookalia-app-' ) === 0 && k !== BK.cache ).map( ( k ) => caches.delete( k ) ) ) )
			.then( () => self.clients.claim() )
	);
} );
self.addEventListener( 'fetch', ( e ) => {
	if ( e.request.mode !== 'navigate' || e.request.url.indexOf( BK.scope ) !== 0 ) {
		return;
	}
	e.respondWith( fetch( e.request ).catch( () => caches.match( BK.offline ) ) );
} );
self.addEventListener( 'push', ( e ) => {
	let m = {};
	try {
		m = e.data ? e.data.json() : {};
	} catch ( err ) {
		m = { body: e.data ? e.data.text() : '' };
	}
	const url = typeof m.url === 'string' && m.url.indexOf( BK.scope ) === 0 ? m.url : BK.scope;
	e.waitUntil(
		self.registration.showNotification( m.title || BK.title, {
			body: m.body || '',
			icon: BK.icon,
			badge: BK.badge,
			tag: m.tag || undefined,
			renotify: !! m.tag,
			data: { url: url, event: m.event || '' },
		} ).then( () => self.clients.matchAll( { type: 'window', includeUncontrolled: true } ) )
			.then( ( list ) => list.forEach( ( c ) => c.postMessage( { type: 'bookalia-push', event: m.event || '' } ) ) )
	);
} );
self.addEventListener( 'notificationclick', ( e ) => {
	e.notification.close();
	const url = ( e.notification.data && e.notification.data.url ) || BK.scope;
	e.waitUntil(
		self.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( ( list ) => {
			const open = list.find( ( c ) => c.url.indexOf( BK.scope ) === 0 );
			if ( open ) {
				open.postMessage( { type: 'bookalia-open', url: url } );
				return open.focus();
			}
			return self.clients.openWindow( url );
		} )
	);
} );
