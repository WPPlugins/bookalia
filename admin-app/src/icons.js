/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Icons from the design, drawn with one stroke path each.
 */
import { createElement } from '@wordpress/element';

export const P = {
	dash: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
	cal: 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18',
	check: 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9',
	list: 'M4 6h16M4 12h10M4 18h7',
	clock: 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
	users: 'M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3',
	star: 'M12 2l3 6.5 7 1-5 5 1.2 7L12 18l-6.2 3.5L7 14.5l-5-5 7-1z',
	chat: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
	tag: 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z',
	grid: 'M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM17 13v8M13 17h8',
	zap: 'M13 2L3 14h9l-1 8 10-12h-9z',
	layers: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
	ticket: 'M3 10V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3a2 2 0 0 0 0-4zM14 5v14',
	qr: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h3v3h-3zM18 18h2v2h-2zM14 20h2M20 14v2',
	idcard: 'M3 4h18v16H3zM9 13a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM5.5 17a4 4 0 0 1 7 0M15 10h3M15 14h3',
	shield: 'M12 3l8 3v6c0 4.6-3.4 7.9-8 9-4.6-1.1-8-4.4-8-9V6z',
	pin: 'M12 22s7-6.1 7-12a7 7 0 0 0-14 0c0 5.9 7 12 7 12zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
	card: 'M2 5h20v14H2zM2 10h20M6 15h4',
	pct: 'M19 5L5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
	gift: 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8c-2-4-6-4-6-1.5S10 8 12 8zM12 8c2-4 6-4 6-1.5S14 8 12 8z',
	crown: 'M3 7l4.5 4L12 4l4.5 7L21 7l-2 12H5z',
	chart: 'M3 3v18h18M7 15l4-4 3 3 5-6',
	spark: 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z',
	spark1: 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z',
	palette: 'M12 3a9 9 0 1 0 0 18c1 0 1.5-.8 1.5-1.5 0-.9-.7-1.2-.7-2 0-.8.7-1.5 1.5-1.5H17a4 4 0 0 0 4-4c0-5-4-9-9-9zM7.5 11h.01M10 7h.01M14.5 7h.01',
	phone: 'M6 2h12v20H6zM10 18h4',
	bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
	link: 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
	gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.8 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 2.9-1.2V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
	wpback: 'M10 17l-5-5 5-5M5 12h11M14 4h5a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-5',
	plus: 'M12 5v14M5 12h14',
	close: 'M6 6l12 12M18 6L6 18',
	down: 'M6 9l6 6 6-6',
	search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-3.5-3.5',
	sun: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
	moon: 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z',
	help: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9a2.5 2.5 0 0 1 4.9.8c0 1.7-2.4 2.2-2.4 3.7M12 17h.01',
	upload: 'M12 20V9M7 14l5-5 5 5M5 4h14',
	download: 'M12 4v11M7 10l5 5 5-5M5 20h14',
	sliders: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M16 4a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM10 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM18 16a2 2 0 1 0 0 4 2 2 0 0 0 0-4z',
	more: 'M5 10.4a1.6 1.6 0 1 0 0 3.2 1.6 1.6 0 0 0 0-3.2zM12 10.4a1.6 1.6 0 1 0 0 3.2 1.6 1.6 0 0 0 0-3.2zM19 10.4a1.6 1.6 0 1 0 0 3.2 1.6 1.6 0 0 0 0-3.2z',
	logo: 'M5 4h8a4 4 0 0 1 0 8H5zM5 12h9a4 4 0 0 1 0 8H5z',
	tick: 'M5 12l5 5 9-10',
	mail: 'M3 5h18v14H3zM3 7l9 6 9-6',
	send: 'M22 2L11 13M22 2l-7 20-4-9-9-4z',
	scissors: 'M6 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 21a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM20 4L8.1 15.9M14.5 14.5L20 20M8.1 8.1L12 12',
	dumbbell: 'M6 6v12M18 6v12M3 9v6M21 9v6M6 12h12',
	heart: 'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z',
	book: 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5',
	brief: 'M3 7h18v13H3zM8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18',
	home: 'M3 11l9-8 9 8M5 10v10h14V10M10 20v-6h4v6',
	tool: 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z',
	camera: 'M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1zM12 17a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z',
	paw: 'M12 21c-3 0-6-1.5-6-4.5S9 11 12 11s6 2.5 6 5.5-3 4.5-6 4.5zM5 10a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM9 6a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM15 6a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM19 10a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
	video: 'M3 6h12v12H3zM15 10l6-3v10l-6-3',
	user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
	refresh: 'M20 11a8 8 0 0 0-14.6-4.5L3 9M3 4v5h5M4 13a8 8 0 0 0 14.6 4.5L21 15M21 20v-5h-5',
	calplus: 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18M12 13v6M9 16h6',
	calcheck: 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18M9 15.5l2 2 4-4',
	calmove: 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18M8 16h8M13 13l3 3-3 3',
	edit: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
	globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18',
	userx: 'M10 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM3 21a7 7 0 0 1 14 0M17 8l4 4M21 8l-4 4',
	login: 'M14 4h5a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-5M4 12h11M11 8l4 4-4 4',
	userplus: 'M10 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM3 21a7 7 0 0 1 14 0M19 8v6M16 11h6',
	trend: 'M3 17l6-6 4 4 8-8M15 7h6v6',
	pie: 'M21 12A9 9 0 1 1 12 3v9zM15 3.5A9 9 0 0 1 20.5 9H15z',
	alert: 'M12 3l10 18H2zM12 10v5M12 18h.01',
	activity: 'M3 12h4l3-8 4 16 3-8h4',
	coins: 'M9 7a6 3 0 1 0 12 0 6 3 0 1 0-12 0M9 7v5c0 1.7 2.7 3 6 3s6-1.3 6-3V7M3 12a6 3 0 1 0 12 0M3 12v5c0 1.7 2.7 3 6 3s6-1.3 6-3',
	note: 'M5 3h14v12l-6 6H5zM13 21v-6h6M8 8h8M8 12h5',
	xcircle: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9 9l6 6M15 9l-6 6',
	funnel: 'M3 4h18l-7 9v6l-4 2v-8z',
	inbox: 'M3 13l3-8h12l3 8v6H3zM3 13h5l1 3h6l1-3h5',
	mic: 'M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3zM5 11a7 7 0 0 0 14 0M12 18v3',
	box: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
	award: 'M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM8.5 14L7 22l5-3 5 3-1.5-8',
	bag: 'M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2',
	key: 'M15 7a4 4 0 1 1-3.9 5H3v3h3v3h3v-3h2.1A4 4 0 0 1 15 7zM16 10h.01',
	lock: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
	// Icons for screens, settings and apps that showed letters before.
	folder: 'M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
	doc: 'M6 2h9l5 5v15H6zM14 2v6h6M9 13h6M9 17h4',
	clipboard: 'M9 3h6v3H9zM9 4.5H6v17h12v-17h-3M9 11h6M9 15h6',
	code: 'M8 7l-5 5 5 5M16 7l5 5-5 5M14 4l-4 16',
	receipt: 'M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2zM9 7h6M9 11h6M9 15h4',
	seat: 'M6 11V6a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v5M4 11h16v5H4zM6 16v5M18 16v5',
	wallet: 'M3 7a2 2 0 0 1 2-2h13v4M3 7v12h18V9H5a2 2 0 0 1-2-2zM16 14h.01',
	bank: 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18',
	type: 'M4 7V4h16v3M9 20h6M12 4v16',
	megaphone: 'M3 11v2a1 1 0 0 0 1 1h3l6 4V6L7 10H4a1 1 0 0 0-1 1zM17 9a4 4 0 0 1 0 6M20 6a8 8 0 0 1 0 12',
	door: 'M5 21V3h11v18M16 21h3M3 21h2M12.5 12h.01',
	cake: 'M4 21h16M5 21v-7h14v7M5 14c2 1.5 3.5 1.5 5 0s3.5-1.5 5 0 3 1.5 4 0M12 7v4M12 3.5c.8.8.8 2 0 2.5-.8-.5-.8-1.7 0-2.5z',
	plug: 'M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0zM12 17v5',
	school: 'M2 9l10-5 10 5-10 5zM6 11v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5M22 9v6',
	// Industry picker (presets).
	car: 'M3 13l2.5-6h13L21 13v4H3zM6 13h12M7 17v2M17 17v2',
	spine: 'M12 2v20M9 5h6M8 9h8M9 13h6M8 17h8',
	smile: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01',
	eye: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
	music: 'M9 18V5l12-2v13M9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM21 16a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
	leaf: 'M5 19C5 10 11 4 20 4c0 9-6 15-15 15zM5 19l7-7',
	target: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
	wave: 'M2 13c2-2 4-2 6 0s4 2 6 0 4-2 6 0M2 18c2-2 4-2 6 0s4 2 6 0 4-2 6 0M10 8a2 2 0 1 0 4 0 2 2 0 0 0-4 0',
};

// A missing or unknown icon name shows this, never a letter or an empty tile.
export const DEFAULT_ICON = 'grid';

/**
 * A safe icon: a known name or a drawn path, otherwise the default icon.
 *
 * @param {string} d Icon name or path.
 * @return {string} Icon name or path.
 */
export const iconOrDefault = ( d ) => ( d && ( P[ d ] || /^M\s*[\d.-]/.test( String( d ) ) ) ? d : DEFAULT_ICON );

export function Icon( { d, size, width = 1.9, className, stroke = 'currentColor' } ) {
	return (
		<svg
			className={ className }
			width={ size }
			height={ size }
			viewBox="0 0 24 24"
			fill="none"
			stroke={ stroke }
			strokeWidth={ width }
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
		>
			<path d={ P[ iconOrDefault( d ) ] || iconOrDefault( d ) } />
		</svg>
	);
}
