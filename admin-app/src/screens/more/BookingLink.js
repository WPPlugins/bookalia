/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, General, Booking link: a clean booking page with no theme around it, for an
 * Instagram bio or a Google Business profile. Turn on, pick the address, copy the link and
 * download its QR code. The page itself is Front\LinkPage in PHP.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError } from '../parts';
import { useSection, Row, SwitchRow, SaveBar } from './section';
import { term } from '../../term';
import api from '../../api';
import { PhotoField } from '../services/Services';
import { downloadFile } from '../customers/ui';

// Lines of text that fit a width on the canvas.
function wrap( ctx, text, width ) {
	const out = [];
	let line = '';
	String( text || '' )
		.split( /\s+/ )
		.forEach( ( word ) => {
			const next = line ? line + ' ' + word : word;
			if ( line && ctx.measureText( next ).width > width ) {
				out.push( line );
				line = word;
			} else {
				line = next;
			}
		} );
	if ( line ) {
		out.push( line );
	}
	return out;
}

// The "Scan to book" poster as a PNG, drawn here from the poster words and the QR code
// (the PDF is made on the server). A4 or A5 at 150 dots per inch.
function posterPng( d, qr, size ) {
	return new Promise( ( resolve, reject ) => {
		const w = 'a5' === size ? 874 : 1240;
		const h = 'a5' === size ? 1240 : 1754;
		const k = w / 1240;
		const canvas = document.createElement( 'canvas' );
		canvas.width = w;
		canvas.height = h;
		const ctx = canvas.getContext( '2d' );
		const font = '"Plus Jakarta Sans", system-ui, sans-serif';
		ctx.fillStyle = '#ffffff';
		ctx.fillRect( 0, 0, w, h );
		ctx.fillStyle = d.accent || '#15142b';
		ctx.fillRect( 0, 0, w, 40 * k );
		ctx.textAlign = 'center';
		ctx.fillStyle = '#15142b';
		ctx.font = '700 ' + Math.round( 52 * k ) + 'px ' + font;
		let y = 230 * k;
		wrap( ctx, d.name, w - 160 * k ).forEach( ( l ) => {
			ctx.fillText( l, w / 2, y );
			y += 64 * k;
		} );
		ctx.fillStyle = d.accent || '#15142b';
		ctx.font = '800 ' + Math.round( 120 * k ) + 'px ' + font;
		y += 90 * k;
		ctx.fillText( d.title, w / 2, y );
		const img = new window.Image();
		img.onload = () => {
			const q = 760 * k;
			const top = y + 70 * k;
			ctx.strokeStyle = '#e6e5ee';
			ctx.lineWidth = 6 * k;
			ctx.strokeRect( ( w - q ) / 2 - 30 * k, top - 30 * k, q + 60 * k, q + 60 * k );
			ctx.drawImage( img, ( w - q ) / 2, top, q, q );
			let ly = top + q + 130 * k;
			ctx.fillStyle = '#55546a';
			ctx.font = '500 ' + Math.round( 34 * k ) + 'px ' + font;
			wrap( ctx, d.line, w - 260 * k ).forEach( ( l ) => {
				ctx.fillText( l, w / 2, ly );
				ly += 46 * k;
			} );
			ctx.fillStyle = '#15142b';
			ctx.font = '700 ' + Math.round( 38 * k ) + 'px ' + font;
			ctx.fillText( d.short, w / 2, ly + 40 * k );
			const a = document.createElement( 'a' );
			a.href = canvas.toDataURL( 'image/png' );
			a.download = 'scan-to-book-' + size + '.png';
			document.body.appendChild( a );
			a.click();
			a.remove();
			resolve();
		};
		img.onerror = reject;
		img.src = qr;
	} );
}

// Save the QR as a PNG (drawn from the SVG) so it works in any app.
function downloadPng( svgUri, name ) {
	const img = new window.Image();
	img.onload = () => {
		const size = 1024;
		const canvas = document.createElement( 'canvas' );
		canvas.width = size;
		canvas.height = size;
		const ctx = canvas.getContext( '2d' );
		ctx.fillStyle = '#ffffff';
		ctx.fillRect( 0, 0, size, size );
		ctx.drawImage( img, 0, 0, size, size );
		const a = document.createElement( 'a' );
		a.href = canvas.toDataURL( 'image/png' );
		a.download = name;
		document.body.appendChild( a );
		a.click();
		a.remove();
	};
	img.src = svgUri;
}

export default function BookingLink( { flash } ) {
	const [ size, setSize ] = useState( 'a4' );
	const [ making, setMaking ] = useState( '' );
	const s = useSection( 'link-page', sprintf( /* translators: %s: business word, like service or client. */ __( '%s link saved', 'bookalia' ), term( 'booking', 'singular', true ) ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const f = s.form;
	const saved = s.saved.data || {};
	const toggle = ( k ) => () => s.set( { [ k ]: ! f[ k ] } );
	const live = !! saved.on;
	// The buttons (tiles) in the saved order, new ones last.
	const split = ( v ) => String( v || '' ).split( ',' ).filter( Boolean );
	const order = split( f.tiles );
	const hidden = split( f.hide );
	const rank = ( k ) => ( order.indexOf( k ) >= 0 ? order.indexOf( k ) : 999 );
	const tiles = ( saved.all || [] ).slice().sort( ( a, b ) => rank( a.key ) - rank( b.key ) );
	const move = ( i, by ) => {
		const keys = tiles.map( ( t ) => t.key );
		const [ k ] = keys.splice( i, 1 );
		keys.splice( i + by, 0, k );
		s.set( { tiles: keys.join( ',' ) } );
	};
	const flip = ( k ) => s.set( { hide: ( hidden.indexOf( k ) >= 0 ? hidden.filter( ( x ) => x !== k ) : hidden.concat( [ k ] ) ).join( ',' ) } );
	const copy = () => {
		const done = () => flash( __( 'Link copied', 'bookalia' ) );
		if ( window.navigator.clipboard && window.isSecureContext ) {
			window.navigator.clipboard.writeText( saved.url ).then( done ).catch( () => window.prompt( __( 'Copy this link', 'bookalia' ), saved.url ) );
		} else {
			window.prompt( __( 'Copy this link', 'bookalia' ), saved.url );
		}
	};
	const picked = split( f.services ).map( Number );
	const list = saved.service_list || [];
	const pick = ( id ) => {
		const base = picked.length ? picked : list.map( ( x ) => x.id );
		const next = base.indexOf( id ) >= 0 ? base.filter( ( x ) => x !== id ) : base.concat( [ id ] );
		if ( ! next.length ) {
			flash( sprintf( /* translators: %s: business word, like service. */ __( 'Keep at least one %s', 'bookalia' ), term( 'service' ) ) );
			return;
		}
		// All picked again means "show every service", so new ones show too.
		s.set( { services: next.length === list.length ? '' : next.join( ',' ) } );
	};
	const isOn = ( id ) => ! picked.length || picked.indexOf( id ) >= 0;
	const poster = async ( kind ) => {
		setMaking( kind );
		try {
			if ( 'pdf' === kind ) {
				await downloadFile( 'link-page/poster', { size, download: 1 } );
			} else {
				await posterPng( await api( 'link-page/poster-data' ), saved.qr, size );
			}
		} catch ( e ) {
			flash( ( e && e.message ) || __( 'We could not make the poster. Try again.', 'bookalia' ) );
		}
		setMaking( '' );
	};
	const socials = [
		[ 'instagram', __( 'Instagram', 'bookalia' ), __( 'Your Instagram name or link.', 'bookalia' ) ],
		[ 'tiktok', __( 'TikTok', 'bookalia' ), __( 'Your TikTok name or link.', 'bookalia' ) ],
		[ 'facebook', __( 'Facebook', 'bookalia' ), __( 'Your Facebook page name or link.', 'bookalia' ) ],
		[ 'youtube', __( 'YouTube', 'bookalia' ), __( 'Your YouTube channel name or link.', 'bookalia' ) ],
		[ 'whatsapp', __( 'WhatsApp', 'bookalia' ), __( 'Your WhatsApp number with the country code.', 'bookalia' ) ],
	];
	return (
		<Fragment>
			<p className="ihelp" style={ { marginTop: 0 } }>
				{ sprintf( /* translators: %s: business word, like booking. */ __( 'A clean page with your logo, name, big buttons for everything people can book, your opening hours and where to find you. The %s form opens in a popup. It loads fast on phones.', 'bookalia' ), term( 'booking' ) ) }
			</p>
			<div className="ilist">
				<SwitchRow label={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Turn on the %s link page', 'bookalia' ), term( 'booking' ) ) } on={ f.on } onClick={ toggle( 'on' ) } />
				{ saved.pretty !== false && (
					<Row id="bkl-slug" label={ __( 'Page address', 'bookalia' ) } help={ __( 'Only letters, numbers and dashes.', 'bookalia' ) } error={ s.errors.slug }>
						<div style={ { display: 'flex', alignItems: 'center', gap: 6, flexWrap: 'wrap' } }>
							<span className="ihelp" style={ { overflowWrap: 'anywhere' } }>{ saved.base }</span>
							<input id="bkl-slug" className="tin" style={ { flex: '1 1 140px', minWidth: 0 } } value={ f.slug } onChange={ ( e ) => s.set( { slug: e.target.value } ) } aria-invalid={ !! s.errors.slug } />
						</div>
					</Row>
				) }
				<Row id="bkl-line" label={ __( 'Short line', 'bookalia' ) } help={ __( 'Shows under your name. Leave empty to use your site tagline.', 'bookalia' ) } error={ s.errors.line }>
					<input id="bkl-line" className="tin" style={ { width: '100%' } } maxLength={ 160 } value={ f.line } onChange={ ( e ) => s.set( { line: e.target.value } ) } />
				</Row>
				<SwitchRow label={ __( 'Show opening hours', 'bookalia' ) } on={ f.show_hours } onClick={ toggle( 'show_hours' ) } />
				<SwitchRow label={ __( 'Show address and phone', 'bookalia' ) } on={ f.show_address } onClick={ toggle( 'show_address' ) } />
				<SwitchRow label={ sprintf( /* translators: %s: business word for services. */ __( 'Show %s with price and length', 'bookalia' ), term( 'service', 'plural' ) ) } on={ f.show_popular } onClick={ toggle( 'show_popular' ) } />
				<div className="irow">
					<PhotoField
						url={ f.cover_url }
						name={ __( 'Header photo', 'bookalia' ) }
						boot={ window.bookaliaAdmin || {} }
						flash={ flash }
						label={ __( 'Header photo', 'bookalia' ) }
						help={ __( 'A wide photo at the top of the page. Optional.', 'bookalia' ) }
						onChange={ ( id, url ) => s.set( { cover_id: id, cover_url: url } ) }
					/>
				</div>
				<div className="irow" style={ { flexWrap: 'wrap', gap: 8 } }>
					<div className="g" style={ { flex: '1 1 200px' } }>
						<div className="il">{ __( 'Colours and fonts', 'bookalia' ) }</div>
						<div className="ihelp">{ __( 'Your site colours and fonts, or the Bookalia look.', 'bookalia' ) }</div>
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } } role="group" aria-label={ __( 'Colours and fonts', 'bookalia' ) }>
						{ [
							[ 'site', __( 'My site', 'bookalia' ) ],
							[ 'bookalia', __( 'Bookalia look', 'bookalia' ) ],
						].map( ( [ k, label ] ) => (
							<button key={ k } type="button" className={ 'btn' + ( ( f.look || 'site' ) === k ? ' dk' : '' ) } style={ { minHeight: 40 } } aria-pressed={ ( f.look || 'site' ) === k } onClick={ () => s.set( { look: k } ) }>
								{ label }
							</button>
						) ) }
					</div>
				</div>
				{ socials.map( ( [ k, label, help ] ) => (
					<Row key={ k } id={ 'bkl-' + k } label={ label } help={ help } error={ s.errors[ k ] }>
						<input id={ 'bkl-' + k } className="tin" style={ { width: '100%' } } inputMode={ 'whatsapp' === k ? 'tel' : undefined } value={ f[ k ] || '' } onChange={ ( e ) => s.set( { [ k ]: e.target.value } ) } />
					</Row>
				) ) }
				<Row id="bkl-parking" label={ __( 'Getting here', 'bookalia' ) } help={ __( 'Parking or transport notes. Shows in Find us.', 'bookalia' ) }>
					<textarea id="bkl-parking" className="tin" style={ { width: '100%', minHeight: 64 } } maxLength={ 300 } value={ f.parking || '' } onChange={ ( e ) => s.set( { parking: e.target.value } ) } />
				</Row>
				<SwitchRow label={ __( 'Hide from search engines', 'bookalia' ) } help={ __( 'Turn on if you only share the link yourself.', 'bookalia' ) } on={ f.noindex } onClick={ toggle( 'noindex' ) } />
				<SwitchRow label={ __( 'Show a small Bookalia link', 'bookalia' ) } help={ __( 'Adds "Booking by Bookalia" at the bottom. Off by default.', 'bookalia' ) } on={ f.credit } onClick={ toggle( 'credit' ) } />
			</div>
			{ f.show_popular && list.length > 0 && (
				<Fragment>
					<h3 className="ihead">{ sprintf( /* translators: %s: business word for services. */ __( '%s on the page', 'bookalia' ), term( 'service', 'plural', true ) ) }</h3>
					<p className="ihelp">{ __( 'Untick the ones you do not want to show. New ones show when all are ticked.', 'bookalia' ) }</p>
					<div className="ilist" data-testid="bkl-services">
						{ list.map( ( x ) => (
							<label key={ x.id } htmlFor={ 'bkl-svc-' + x.id } className="irow" style={ { gap: 10, cursor: 'pointer', minHeight: 44 } }>
								<input id={ 'bkl-svc-' + x.id } type="checkbox" checked={ isOn( x.id ) } onChange={ () => pick( x.id ) } style={ { width: 20, height: 20 } } />
								<span className="g" style={ { minWidth: 0 } }>
									<span className="il">{ x.name }</span>
									{ x.category && <span className="ihelp">{ x.category }</span> }
								</span>
							</label>
						) ) }
					</div>
				</Fragment>
			) }
			{ tiles.length > 1 && (
				<Fragment>
					<h3 className="ihead">{ __( 'Buttons on the page', 'bookalia' ) }</h3>
					<p className="ihelp">{ __( 'Choose the order and which ones show. Each one opens in a popup.', 'bookalia' ) }</p>
					<div className="ilist" data-testid="bkl-tiles">
						{ tiles.map( ( t, i ) => (
							<div key={ t.key } className="irow" style={ { gap: 8, flexWrap: 'wrap' } }>
								<div className="g" style={ { flex: '1 1 140px', minWidth: 0 } }>
									<div className="il">{ t.title }</div>
								</div>
								<button type="button" className="btn" style={ { minHeight: 40, minWidth: 40 } } disabled={ 0 === i } onClick={ () => move( i, -1 ) } aria-label={ sprintf( /* translators: %s: button name. */ __( 'Move %s up', 'bookalia' ), t.title ) }>
									↑
								</button>
								<button type="button" className="btn" style={ { minHeight: 40, minWidth: 40 } } disabled={ i === tiles.length - 1 } onClick={ () => move( i, 1 ) } aria-label={ sprintf( /* translators: %s: button name. */ __( 'Move %s down', 'bookalia' ), t.title ) }>
									↓
								</button>
								<button type="button" className={ 'btn' + ( hidden.indexOf( t.key ) >= 0 ? '' : ' dk' ) } style={ { minHeight: 40 } } aria-pressed={ hidden.indexOf( t.key ) < 0 } onClick={ () => flip( t.key ) }>
									{ hidden.indexOf( t.key ) >= 0 ? __( 'Hidden', 'bookalia' ) : __( 'Shown', 'bookalia' ) }
								</button>
							</div>
						) ) }
					</div>
				</Fragment>
			) }
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash ) } />
			{ live && (
				<Fragment>
					<h3 className="ihead">{ __( 'Share', 'bookalia' ) }</h3>
					<div className="ilist">
						<div className="irow" style={ { flexWrap: 'wrap', gap: 12 } }>
							<div className="g" style={ { flex: '1 1 240px', minWidth: 0 } }>
								<a className="il" href={ saved.url } target="_blank" rel="noreferrer" style={ { overflowWrap: 'anywhere' } } data-testid="bkl-url">
									{ saved.url }
								</a>
								<div className="ihelp">{ __( 'Put this link in your Instagram, TikTok or Facebook bio, or your Google Business profile. Add ?service= and a number to open one choice first.', 'bookalia' ) }</div>
							</div>
							<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
								<button type="button" className="btn dk" style={ { minHeight: 40 } } onClick={ copy }>
									{ __( 'Copy link', 'bookalia' ) }
								</button>
								<a className="btn" style={ { minHeight: 40 } } href={ saved.url } target="_blank" rel="noreferrer">
									{ __( 'Open', 'bookalia' ) }
								</a>
							</div>
						</div>
						{ saved.qr && (
							<div className="irow" style={ { flexWrap: 'wrap', gap: 12 } }>
								<img src={ saved.qr } alt={ sprintf( /* translators: %s: business word, like service or client. */ __( 'QR code of your %s link', 'bookalia' ), term( 'booking' ) ) } width="132" height="132" style={ { background: '#fff', borderRadius: 12, padding: 6 } } />
								<div className="g" style={ { flex: '1 1 200px' } }>
									<div className="il">{ __( 'QR code', 'bookalia' ) }</div>
									<div className="ihelp">{ __( 'Print it for your front desk, windows or flyers. People scan it to book.', 'bookalia' ) }</div>
									<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 8 } }>
										<button type="button" className="btn" style={ { minHeight: 40 } } onClick={ () => downloadPng( saved.qr, 'booking-link-qr.png' ) }>
											{ __( 'Download PNG', 'bookalia' ) }
										</button>
										<a className="btn" style={ { minHeight: 40 } } href={ saved.qr } download="booking-link-qr.svg">
											{ __( 'Download SVG', 'bookalia' ) }
										</a>
									</div>
								</div>
							</div>
						) }
						{ saved.qr && (
							<div className="irow" style={ { flexWrap: 'wrap', gap: 12 } } data-testid="bkl-poster">
								<div className="g" style={ { flex: '1 1 220px' } }>
									<div className="il">{ __( 'Poster: Scan to book', 'bookalia' ) }</div>
									<div className="ihelp">{ __( 'A printable page with your name and the QR code, for your counter, window or mirror.', 'bookalia' ) }</div>
									<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 8 } } role="group" aria-label={ __( 'Paper size', 'bookalia' ) }>
										{ [ 'a4', 'a5' ].map( ( k ) => (
											<button key={ k } type="button" className={ 'btn' + ( size === k ? ' dk' : '' ) } style={ { minHeight: 40, minWidth: 56 } } aria-pressed={ size === k } onClick={ () => setSize( k ) }>
												{ k.toUpperCase() }
											</button>
										) ) }
									</div>
									<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 8 } }>
										<button type="button" className="btn" style={ { minHeight: 40 } } disabled={ !! making } onClick={ () => poster( 'pdf' ) }>
											{ 'pdf' === making ? __( 'Making…', 'bookalia' ) : __( 'Download poster PDF', 'bookalia' ) }
										</button>
										<button type="button" className="btn" style={ { minHeight: 40 } } disabled={ !! making } onClick={ () => poster( 'png' ) }>
											{ 'png' === making ? __( 'Making…', 'bookalia' ) : __( 'Download poster PNG', 'bookalia' ) }
										</button>
									</div>
								</div>
							</div>
						) }
					</div>
				</Fragment>
			) }
		</Fragment>
	);
}
