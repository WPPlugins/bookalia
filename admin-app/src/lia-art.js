/**
 * Lia, Bookalia's mascot: a small, friendly calendar. Bookalia's own art (GPLv2 or later),
 * drawn from the logo film in design/logo/src/film.
 *
 * This file has no imports, so the admin app (Lia.js) and bin/lia-svgs.mjs, which writes
 * bookalia/assets/lia/*.svg, draw her from the same code.
 *
 * Her feet stand on 0,0. The body is 116 wide and 138 tall, with two rings on top.
 */

export const LIA_POSES = [ 'wave', 'sit', 'point', 'sleep', 'cheer', 'search' ];

const K = '#0E0E10';
const W = '#FFFFFF';
const CHEEK = '#FF8A45';
const ORANGE = '#F26B1D';
const DAY = '#EBE8E1';

// An arm from the shoulder, as a group placed on the shoulder so it can swing (class "lia-arm").
const arm = ( side, angle, cls, extra = '' ) => {
	const r = ( angle * Math.PI ) / 180;
	const x = ( side * Math.sin( r ) * 42 ).toFixed( 1 );
	const y = ( Math.cos( r ) * 42 ).toFixed( 1 );
	return (
		`<g transform="translate(${ side * 54 } -74)"><g class="${ cls || 'lia-limb' }">` +
		`<line x1="0" y1="0" x2="${ x }" y2="${ y }" stroke="${ K }" stroke-width="15" stroke-linecap="round"/>` +
		`<circle cx="${ x }" cy="${ y }" r="11" fill="${ K }"/>${ extra }</g></g>`
	);
};

const legs = ( sit ) =>
	sit
		? `<ellipse cx="-30" cy="-4" rx="22" ry="11" fill="${ K }" transform="rotate(-18 -30 -4)"/><ellipse cx="30" cy="-4" rx="22" ry="11" fill="${ K }" transform="rotate(18 30 -4)"/>`
		: `<g class="lia-leg lia-leg-l"><line x1="-24" y1="-18" x2="-25" y2="-6" stroke="${ K }" stroke-width="14" stroke-linecap="round"/><ellipse cx="-29" cy="-5" rx="21" ry="11" fill="${ K }"/></g>` +
		  `<g class="lia-leg lia-leg-r"><line x1="24" y1="-18" x2="25" y2="-6" stroke="${ K }" stroke-width="14" stroke-linecap="round"/><ellipse cx="29" cy="-5" rx="21" ry="11" fill="${ K }"/></g>`;

const eyes = ( closed, lookX = 0, lookY = 0 ) => {
	if ( closed ) {
		return [ -21, 21 ].map( ( cx ) => `<path d="M${ cx - 12 } -82 q12 9 24 0" fill="none" stroke="${ K }" stroke-width="5.5" stroke-linecap="round"/>` ).join( '' );
	}
	const ex = lookX * 6;
	const ey = lookY * 5;
	return (
		'<g class="lia-eyes">' +
		[ -21, 21 ]
			.map( ( cx ) => `<ellipse cx="${ cx + ex }" cy="${ -84 + ey }" rx="11.5" ry="14.5" fill="${ K }"/><circle cx="${ cx + ex - 3.5 }" cy="${ -89 + ey }" r="4" fill="${ W }"/>` )
			.join( '' ) +
		'</g>'
	);
};

const mouth = ( kind ) => {
	if ( 'open' === kind ) {
		return `<path d="M-13 -60 h26 a13 14 0 0 1 -26 0z" fill="${ K }"/><path d="M-7 -51 a7 5 0 0 1 14 0 a8 7 0 0 1 -14 0z" fill="#FF7A2E"/>`;
	}
	if ( 'o' === kind ) {
		return `<ellipse cx="1" cy="-55" rx="6" ry="7" fill="${ K }"/>`;
	}
	return `<path d="M-12 -59 q12 13 24 0" fill="none" stroke="${ K }" stroke-width="5.5" stroke-linecap="round"/>`;
};

const body = ( face ) =>
	`<rect x="-58" y="-152" width="116" height="138" rx="28" fill="${ W }"/>` +
	`<path d="M-58 -124 a28 28 0 0 1 28 -28 h60 a28 28 0 0 1 28 28 v12 h-116z" fill="${ K }"/>` +
	`<rect x="-58" y="-152" width="116" height="138" rx="28" fill="none" stroke="${ K }" stroke-width="8"/>` +
	`<rect x="-31" y="-170" width="13" height="32" rx="6.5" fill="${ W }" stroke="${ K }" stroke-width="5"/><rect x="18" y="-170" width="13" height="32" rx="6.5" fill="${ W }" stroke="${ K }" stroke-width="5"/>` +
	`<circle cx="-22" cy="-30" r="6" fill="${ DAY }"/><circle cx="0" cy="-30" r="6" fill="${ DAY }"/><circle cx="22" cy="-30" r="6" fill="${ ORANGE }"/>` +
	`<ellipse cx="-40" cy="-63" rx="8.5" ry="5.5" fill="${ CHEEK }"/><ellipse cx="40" cy="-63" rx="8.5" ry="5.5" fill="${ CHEEK }"/>` +
	face;

const POSES = {
	wave: () => arm( -1, 18 ) + arm( 1, 150, 'lia-wave' ) + legs() + body( eyes( false, 0.3, -0.2 ) + mouth( 'smile' ) ),
	sit: () => arm( -1, 12 ) + arm( 1, 12 ) + legs( true ) + body( eyes( false ) + mouth( 'smile' ) ),
	point: () => arm( -1, 16 ) + arm( 1, 96, 'lia-point' ) + legs() + body( eyes( false, 1, 0 ) + mouth( 'smile' ) ),
	sleep: () =>
		`<g transform="rotate(-4)">${ arm( -1, 8 ) + arm( 1, 8 ) + legs( true ) + body( eyes( true ) + mouth( 'o' ) ) }</g>` +
		`<g class="lia-zz" fill="none" stroke="${ ORANGE }" stroke-width="5" stroke-linecap="round" stroke-linejoin="round">` +
		'<path class="lia-z1" d="M62 -150 h14 l-14 16 h14"/><path class="lia-z2" d="M86 -178 h10 l-10 12 h10"/></g>',
	cheer: () =>
		arm( -1, 155, 'lia-cheer' ) +
		arm( 1, 155, 'lia-cheer' ) +
		legs() +
		body( eyes( false, 0, -0.3 ) + mouth( 'open' ) ) +
		'<g class="lia-confetti">' +
		`<rect x="-98" y="-178" width="10" height="10" rx="2" fill="${ ORANGE }" transform="rotate(20 -93 -173)"/>` +
		'<circle cx="92" cy="-176" r="6" fill="#FFC93C"/>' +
		`<rect x="70" y="-196" width="8" height="14" rx="3" fill="${ K }" transform="rotate(-25 74 -189)"/>` +
		'<circle cx="-74" cy="-196" r="5" fill="#FFC93C"/>' +
		`<rect x="-8" y="-200" width="9" height="9" rx="2" fill="${ ORANGE }" transform="rotate(35 -3 -195)"/></g>`,
	search: () =>
		arm( -1, 14 ) +
		arm( 1, 128, 'lia-limb', `<g transform="translate(${ ( Math.sin( ( 128 * Math.PI ) / 180 ) * 42 + 2 ).toFixed( 1 ) } ${ ( Math.cos( ( 128 * Math.PI ) / 180 ) * 42 - 18 ).toFixed( 1 ) })"><circle r="19" fill="rgba(255,255,255,.65)" stroke="${ K }" stroke-width="7"/><path d="M-8 -6 a10 10 0 0 1 8 -6" fill="none" stroke="${ K }" stroke-width="3" stroke-linecap="round" opacity=".5"/></g>` ) +
		legs() +
		body( eyes( false, 0.8, -0.6 ) + mouth( 'o' ) ),
};

/**
 * Lia as an SVG string.
 *
 * @param {string} pose  wave, sit, point, sleep, cheer or search.
 * @param {Object} opts  { title: text for screen readers (empty hides her from them), size: width in px }.
 * @return {string} SVG markup.
 */
export function liaSvg( pose, opts = {} ) {
	const draw = POSES[ pose ] || POSES.wave;
	const size = opts.size || 120;
	const title = opts.title ? String( opts.title ).replace( /[<>&"]/g, '' ) : '';
	const a11y = title ? `role="img" aria-label="${ title }"` : 'aria-hidden="true" focusable="false"';
	return (
		`<svg xmlns="http://www.w3.org/2000/svg" viewBox="-120 -210 240 225" width="${ size }" height="${ Math.round( ( size * 225 ) / 240 ) }" ${ a11y }>` +
		( title ? `<title>${ title }</title>` : '' ) +
		'<ellipse class="lia-shadow" cx="0" cy="6" rx="66" ry="7" fill="currentColor" opacity=".12"/>' +
		`<g class="lia-body">${ draw() }</g></svg>`
	);
}
