/**
 * Bookalia customer app service worker. It only shows notifications and opens the booking when
 * one is tapped. It has no fetch handler, so it never changes how pages load.
 * Bookalia\Push\CustomerApp::worker_js() fills in the settings line (BK) when it sends this file.
 */
const BK = { /* BOOKALIA_CONFIG */ };
self.addEventListener( 'install', () => self.skipWaiting() );
self.addEventListener( 'activate', ( e ) => e.waitUntil( self.clients.claim() ) );
self.addEventListener( 'push', ( e ) => {
	let m = {};
	try {
		m = e.data ? e.data.json() : {};
	} catch ( err ) {
		m = { body: e.data ? e.data.text() : '' };
	}
	const url = typeof m.url === 'string' && m.url.indexOf( BK.home ) === 0 ? m.url : BK.start;
	e.waitUntil(
		self.registration.showNotification( m.title || BK.title, {
			body: m.body || '',
			icon: BK.icon,
			badge: BK.icon,
			tag: m.tag || undefined,
			data: { url: url },
		} )
	);
} );
self.addEventListener( 'notificationclick', ( e ) => {
	e.notification.close();
	const url = ( e.notification.data && e.notification.data.url ) || BK.start;
	e.waitUntil(
		self.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( ( list ) => {
			const open = list.find( ( c ) => c.url.indexOf( BK.home ) === 0 && 'navigate' in c );
			if ( open ) {
				return open.navigate( url ).then( ( c ) => ( c || open ).focus() ).catch( () => self.clients.openWindow( url ) );
			}
			return self.clients.openWindow( url );
		} )
	);
} );
