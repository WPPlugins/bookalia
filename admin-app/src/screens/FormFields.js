/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Form fields (design is.forms) as a form builder in three panels:
 * - left: the answer types and the layout blocks (rows of 2, 3 or 4 columns), each with an icon.
 *   Drag one into the form, or click it to add it at the end. While a question is open, the left
 *   panel shows its settings instead.
 * - middle: the form. Questions and rows are cards. Drag by the handle (mouse, finger or keyboard)
 *   or use the arrows. A question outside a row has a width: the whole row, half or a third. A
 *   question can be dropped into a column of a row, moved between columns and rows, or taken out.
 * - right: a live preview of the details step, drawn by the website form's own code and styles,
 *   on a phone or a computer. On a phone every question is full width and columns stack.
 * The screen picks three panels, two (preview as a tab) or one (tabs, questions in the drawer) from
 * its own width. Name, email and phone always come first. Every question is asked on every
 * booking. Add-ons can add answer types and sections.
 */
import {
	createElement,
	Fragment,
	useState,
	useEffect,
	useRef,
	createPortal,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import {
	DndContext,
	DragOverlay,
	KeyboardSensor,
	PointerSensor,
	closestCenter,
	pointerWithin,
	useDraggable,
	useDroppable,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	rectSortingStrategy,
	verticalListSortingStrategy,
	sortableKeyboardCoordinates,
	useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import api from '../api';
import Drawer, { Section } from '../shell/Drawer';
import { useLoad, Switch, Loading, LoadError } from './parts';
import { term } from '../term';
import { resetBookingSetup } from './bookings/shared';
import Questions from '../../../front-app/src/questions';

// An add-on adds its own answer types (a signature box) with bookalia.admin.formFieldTypes.
// Each type is [ type, label ] and may add a third item: an icon name from ICONS.
const TYPES = () =>
	applyFilters( 'bookalia.admin.formFieldTypes', [
		[ 'text', __( 'Short answer', 'bookalia' ) ],
		[ 'textarea', __( 'Long answer', 'bookalia' ) ],
		[ 'select', __( 'Choice from a list', 'bookalia' ) ],
		[ 'radio', __( 'Choose one', 'bookalia' ) ],
		[ 'checkboxes', __( 'Tick boxes', 'bookalia' ) ],
		[ 'checkbox', __( 'Tick box (yes)', 'bookalia' ) ],
		[ 'date', __( 'Date', 'bookalia' ) ],
		[ 'time', __( 'Time', 'bookalia' ) ],
		[ 'number', __( 'Number', 'bookalia' ) ],
		[ 'email', __( 'Email', 'bookalia' ) ],
		[ 'phone', __( 'Phone', 'bookalia' ) ],
		[ 'heading', __( 'Heading or text', 'bookalia' ) ],
	] );
const typeLabel = ( t ) =>
	( TYPES().find( ( x ) => x[ 0 ] === t ) || [ t, t ] )[ 1 ];
const CHOICES = [ 'select', 'radio', 'checkboxes' ];

const WIDTHS = () => [
	[ 'full', __( 'Full', 'bookalia' ), __( 'Full width', 'bookalia' ) ],
	[ 'half', '1/2', __( 'Half width', 'bookalia' ) ],
	[ 'third', '1/3', __( 'One third width', 'bookalia' ) ],
];
const widthOf = ( f ) =>
	f && ( 'half' === f.width || 'third' === f.width ) ? f.width : 'full';
const colsText = ( n ) =>
	sprintf(
		/* translators: %d: number of columns. */ __(
			'%d columns',
			'bookalia'
		),
		n
	);

const ICONS = {
	text: <path d="M4 7V5h16v2M9 19h6M12 5v14"></path>,
	textarea: <path d="M4 6h16M4 10h16M4 14h16M4 18h10"></path>,
	select: (
		<Fragment>
			<rect x="3" y="5" width="18" height="14" rx="3"></rect>
			<path d="M8 11l4 3 4-3"></path>
		</Fragment>
	),
	radio: (
		<Fragment>
			<circle cx="12" cy="12" r="8"></circle>
			<circle cx="12" cy="12" r="3"></circle>
		</Fragment>
	),
	checkboxes: (
		<Fragment>
			<rect x="3" y="4" width="7" height="7" rx="2"></rect>
			<rect x="3" y="13" width="7" height="7" rx="2"></rect>
			<path d="M14 7.5h7M14 16.5h7"></path>
		</Fragment>
	),
	checkbox: (
		<Fragment>
			<rect x="4" y="4" width="16" height="16" rx="4"></rect>
			<path d="M8.5 12.5l2.5 2.5 4.5-5"></path>
		</Fragment>
	),
	date: (
		<Fragment>
			<rect x="3" y="5" width="18" height="16" rx="3"></rect>
			<path d="M3 10h18M8 3v4M16 3v4"></path>
		</Fragment>
	),
	time: (
		<Fragment>
			<circle cx="12" cy="12" r="9"></circle>
			<path d="M12 7v5l3 2"></path>
		</Fragment>
	),
	number: <path d="M9 4L7 20M17 4l-2 16M4 9h16M3 15h16"></path>,
	email: (
		<Fragment>
			<rect x="3" y="5" width="18" height="14" rx="3"></rect>
			<path d="M4 7l8 6 8-6"></path>
		</Fragment>
	),
	phone: (
		<path d="M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a3 3 0 0 1-3 3A16 16 0 0 1 3 6a3 3 0 0 1 3-3z"></path>
	),
	file: (
		<Fragment>
			<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path>
			<path d="M14 3v5h5M12 18v-6M9 14l3-3 3 3"></path>
		</Fragment>
	),
	signature: (
		<path d="M3 17c3 0 4-9 6-9s1 8 3 8 2-4 4-4 2 3 5 3M3 21h18"></path>
	),
	heading: <path d="M5 5v14M15 5v14M5 12h10M18 9l2-1v11"></path>,
	other: (
		<Fragment>
			<rect x="4" y="4" width="16" height="16" rx="4"></rect>
			<path d="M12 8v8M8 12h8"></path>
		</Fragment>
	),
};

function TypeIcon( { type, icon } ) {
	return (
		<svg
			width="18"
			height="18"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			{ ICONS[ icon ] || ICONS[ type ] || ICONS.other }
		</svg>
	);
}

// Columns: an outline with dividers.
function ColsIcon( { n } ) {
	const lines = [];
	for ( let i = 1; i < n; i++ ) {
		const x = 3 + ( 18 * i ) / n;
		lines.push( <path key={ i } d={ 'M' + x + ' 5v14' }></path> );
	}
	return (
		<svg
			width="18"
			height="18"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<rect x="3" y="5" width="18" height="14" rx="3"></rect>
			{ lines }
		</svg>
	);
}

const Grip = () => (
	<svg
		width="14"
		height="14"
		viewBox="0 0 24 24"
		fill="currentColor"
		aria-hidden="true"
	>
		<circle cx="9" cy="6" r="1.6"></circle>
		<circle cx="15" cy="6" r="1.6"></circle>
		<circle cx="9" cy="12" r="1.6"></circle>
		<circle cx="15" cy="12" r="1.6"></circle>
		<circle cx="9" cy="18" r="1.6"></circle>
		<circle cx="15" cy="18" r="1.6"></circle>
	</svg>
);

const Arrow = ( { down } ) => (
	<svg
		width="15"
		height="15"
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth="2.6"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
	>
		<path d={ down ? 'M6 9l6 6 6-6' : 'M6 15l6-6 6 6' }></path>
	</svg>
);

const Bin = () => (
	<svg
		width="15"
		height="15"
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth="2.2"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
	>
		<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"></path>
	</svg>
);

const OutIcon = () => (
	<svg
		width="15"
		height="15"
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth="2.2"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
	>
		<path d="M14 4h6v16h-6M3 12h11M7 8l-4 4 4 4"></path>
	</svg>
);

/* ------------------------------------------------------------ Layout helpers
 * The layout is a list: { type: 'field', id } and { type: 'row', id, cols, slots } where slots holds
 * one list of question ids per column. The server keeps the questions' order in step with it.
 */

const rowKey = ( id ) => 'row:' + id;
const slotKey = ( rid, c ) => 'slot:' + rid + ':' + c;
const isNew = ( id ) => 'string' === typeof id && 0 === id.indexOf( 'new:' );
const isNewRow = ( id ) =>
	'string' === typeof id && 0 === id.indexOf( 'newrow:' );
const isRow = ( id ) => 'string' === typeof id && 0 === id.indexOf( 'row:' );
const isSlot = ( id ) => 'string' === typeof id && 0 === id.indexOf( 'slot:' );

const copy = ( seq ) =>
	seq.map( ( it ) =>
		'row' === it.type
			? Object.assign( {}, it, {
					slots: it.slots.map( ( s ) => s.slice() ),
				} )
			: Object.assign( {}, it )
	);

// Question ids in the order customers see them: rows column by column.
const flat = ( seq ) => {
	const out = [];
	seq.forEach( ( it ) => {
		if ( 'row' === it.type ) {
			it.slots.forEach( ( s ) => s.forEach( ( id ) => out.push( id ) ) );
		} else {
			out.push( it.id );
		}
	} );
	return out;
};

// Where a question is: { top: index } or { row, col, index }.
const find = ( seq, fid ) => {
	for ( let i = 0; i < seq.length; i++ ) {
		const it = seq[ i ];
		if ( 'field' === it.type && it.id === fid ) {
			return { top: i };
		}
		if ( 'row' === it.type ) {
			for ( let c = 0; c < it.slots.length; c++ ) {
				const k = it.slots[ c ].indexOf( fid );
				if ( k > -1 ) {
					return { row: it.id, col: c, index: k };
				}
			}
		}
	}
	return null;
};
const rowIndex = ( seq, rid ) =>
	seq.findIndex( ( it ) => 'row' === it.type && it.id === rid );

// Take a question out of the layout. Returns the new layout.
const strip = ( seq, fid ) =>
	copy( seq )
		.filter( ( it ) => ! ( 'field' === it.type && it.id === fid ) )
		.map( ( it ) => {
			if ( 'row' === it.type ) {
				it.slots = it.slots.map( ( s ) =>
					s.filter( ( x ) => x !== fid )
				);
			}
			return it;
		} );

// Put a question at a place. Returns the new layout.
const put = ( seq, at, fid ) => {
	const next = copy( seq );
	if ( at && undefined !== at.row ) {
		const r = next[ rowIndex( next, at.row ) ];
		if ( r ) {
			const s = r.slots[ at.col ] || r.slots[ r.slots.length - 1 ];
			s.splice( Math.min( at.index, s.length ), 0, fid );
			return next;
		}
	}
	const i =
		at && undefined !== at.top
			? Math.min( at.top, next.length )
			: next.length;
	next.splice( i, 0, { type: 'field', id: fid } );
	return next;
};

// The place a drop target stands for. `after` puts it after the target (moving down in the
// same list), like sortable lists do.
const placeOf = ( seq, over, after ) => {
	if ( 'form-end' === over ) {
		return { top: seq.length };
	}
	if ( isSlot( over ) ) {
		const parts = over.split( ':' );
		const r = seq[ rowIndex( seq, parts[ 1 ] ) ];
		return r
			? {
					row: r.id,
					col: Number( parts[ 2 ] ),
					index: r.slots[ Number( parts[ 2 ] ) ].length,
				}
			: { top: seq.length };
	}
	if ( isRow( over ) ) {
		const i = rowIndex( seq, over.slice( 4 ) );
		return { top: i + ( after ? 1 : 0 ) };
	}
	const at = find( seq, over );
	if ( ! at ) {
		return { top: seq.length };
	}
	if ( undefined !== at.top ) {
		return { top: at.top + ( after ? 1 : 0 ) };
	}
	return { row: at.row, col: at.col, index: at.index + ( after ? 1 : 0 ) };
};

// The same list (top level, or one column of one row).
const sameList = ( a, b ) =>
	a &&
	b &&
	( undefined !== a.top
		? undefined !== b.top
		: a.row === b.row && a.col === b.col );
const before = ( a, b ) =>
	undefined !== a.top ? a.top < b.top : a.index < b.index;

// Move a question onto a drop target.
const moveField = ( seq, fid, over ) => {
	const from = find( seq, fid );
	let target = null;
	if ( isRow( over ) ) {
		target = { top: rowIndex( seq, over.slice( 4 ) ) };
	} else if ( ! isSlot( over ) && 'form-end' !== over ) {
		target = find( seq, over );
	}
	const after = !! (
		from &&
		target &&
		sameList( from, target ) &&
		before( from, target )
	);
	const rest = strip( seq, fid );
	return put( rest, placeOf( rest, over, after ), fid );
};

// Move a row onto a drop target: rows only live at the top level.
const moveRow = ( seq, rid, over ) => {
	let to;
	if ( 'form-end' === over ) {
		to = seq.length - 1;
	} else if ( isRow( over ) || isSlot( over ) ) {
		to = rowIndex(
			seq,
			isRow( over ) ? over.slice( 4 ) : over.split( ':' )[ 1 ]
		);
	} else {
		const at = find( seq, over );
		if ( ! at ) {
			return seq;
		}
		to = undefined !== at.top ? at.top : rowIndex( seq, at.row );
	}
	const from = rowIndex( seq, rid );
	if ( to < 0 || to === from ) {
		return seq;
	}
	const next = copy( seq );
	const row = next.splice( from, 1 )[ 0 ];
	next.splice( to, 0, row );
	return next;
};

const newRowId = () =>
	'r' +
	Date.now().toString( 36 ) +
	Math.floor( Math.random() * 1000 ).toString( 36 );

// A draft of a question as the settings show it: choices as lines of text.
const draftOf = ( field, type ) =>
	field
		? {
				label: field.label,
				type: field.type,
				help: field.help,
				options: field.options.join( '\n' ),
				required: field.required,
				width: widthOf( field ),
				rules: field.rules,
			}
		: {
				label: '',
				type: type || 'text',
				help: '',
				options: '',
				required: false,
				width: 'full',
			};

// A draft as a question the preview can show.
const asField = ( d, base ) =>
	Object.assign( {}, base || {}, {
		id: base ? base.id : 'draft',
		label: d.label || typeLabel( d.type ),
		type: d.type,
		help: d.help,
		options: String( d.options || '' )
			.split( /\r\n|\r|\n/ )
			.map( ( o ) => o.trim() )
			.filter( Boolean ),
		required: !! d.required,
		width: widthOf( d ),
	} );

// The layout follows the builder's own width (the admin menu can be open or folded):
// 3 = types, form and preview side by side; 2 = types next to the form, the preview is a tab;
// 1 = one panel at a time with tabs, and questions open in the drawer.
function useMode( ref ) {
	const pick = ( w ) => {
		if ( w >= 1180 ) {
			return 3;
		}
		return w >= 820 ? 2 : 1;
	};
	const [ mode, setMode ] = useState( () =>
		pick( window.innerWidth - ( window.innerWidth > 960 ? 300 : 40 ) )
	);
	useEffect( () => {
		const el = ref.current;
		if ( ! el ) {
			return undefined;
		}
		const on = () => setMode( pick( el.getBoundingClientRect().width ) );
		on();
		if ( ! window.ResizeObserver ) {
			window.addEventListener( 'resize', on );
			return () => window.removeEventListener( 'resize', on );
		}
		const ro = new window.ResizeObserver( on );
		ro.observe( el );
		return () => ro.disconnect();
	} );
	return mode;
}

function WidthPick( { value, onPick, label } ) {
	return (
		<div className="seg ff-wseg" role="group" aria-label={ label }>
			{ WIDTHS().map( ( w ) => (
				<button
					key={ w[ 0 ] }
					type="button"
					className={ 'sb' + ( value === w[ 0 ] ? ' on' : '' ) }
					aria-pressed={ value === w[ 0 ] }
					aria-label={ w[ 2 ] }
					title={ w[ 2 ] }
					onClick={ () => onPick( w[ 0 ] ) }
				>
					{ w[ 1 ] }
				</button>
			) ) }
		</div>
	);
}

// The settings of one question. Used in the left panel and in the drawer.
function FieldForm( { f, set, errors, field, fields, idp, inRow } ) {
	const heading = 'heading' === f.type;
	return (
		<Fragment>
			<Section
				n={ 1 }
				title={
					heading
						? __( 'Heading', 'bookalia' )
						: __( 'Question', 'bookalia' )
				}
			>
				<div className="field">
					<label htmlFor={ idp + '-label' }>
						{ heading
							? __( 'Heading', 'bookalia' )
							: __( 'Question', 'bookalia' ) }
					</label>
					<input
						id={ idp + '-label' }
						className="tin"
						type="text"
						placeholder={
							heading
								? __( 'e.g. About your visit', 'bookalia' )
								: __( 'e.g. Your scalp type', 'bookalia' )
						}
						value={ f.label }
						onChange={ ( e ) => set( { label: e.target.value } ) }
					/>
					{ errors.label && (
						<span className="err">{ errors.label }</span>
					) }
				</div>
				<div className="field">
					<div className="flab">
						{ __( 'Answer type', 'bookalia' ) }
					</div>
					<div className="ff-tiles">
						{ TYPES().map( ( t ) => (
							<button
								key={ t[ 0 ] }
								type="button"
								className={
									'ff-tile' +
									( f.type === t[ 0 ] ? ' on' : '' )
								}
								aria-pressed={ f.type === t[ 0 ] }
								onClick={ () => set( { type: t[ 0 ] } ) }
							>
								<span className="ff-ico sm">
									<TypeIcon type={ t[ 0 ] } icon={ t[ 2 ] } />
								</span>
								<span className="ff-tl">{ t[ 1 ] }</span>
							</button>
						) ) }
					</div>
				</div>
				{ CHOICES.indexOf( f.type ) > -1 && (
					<div className="field">
						<label htmlFor={ idp + '-opts' }>
							{ __( 'Choices, one on each line', 'bookalia' ) }
						</label>
						<textarea
							id={ idp + '-opts' }
							className="tin ta"
							rows="4"
							placeholder={ __( 'Dry\nOily\nNormal', 'bookalia' ) }
							value={ f.options }
							onChange={ ( e ) =>
								set( { options: e.target.value } )
							}
						></textarea>
						{ errors.options && (
							<span className="err">{ errors.options }</span>
						) }
					</div>
				) }
				<div className="field">
					<label htmlFor={ idp + '-help' }>
						{ heading
							? __(
									'Text under the heading (optional)',
									'bookalia'
								)
							: __( 'Help text (optional)', 'bookalia' ) }
					</label>
					<input
						id={ idp + '-help' }
						className="tin"
						type="text"
						value={ f.help }
						onChange={ ( e ) => set( { help: e.target.value } ) }
					/>
				</div>
				{ inRow ? (
					<p className="ihelp" style={ { margin: 0 } }>
						{ __(
							'This question is in a row of columns, so it fills its column.',
							'bookalia'
						) }
					</p>
				) : (
					<div className="field">
						<div className="flab">
							{ __( 'Width on the form', 'bookalia' ) }
						</div>
						<WidthPick
							value={ widthOf( f ) }
							onPick={ ( w ) => set( { width: w } ) }
							label={ __( 'Width on the form', 'bookalia' ) }
						/>
						<span className="ihelp">
							{ __(
								'Two half width questions sit side by side. On phones every question is full width.',
								'bookalia'
							) }
						</span>
					</div>
				) }
				{ ! heading && (
					<div className="ilist">
						<div className="irow">
							<div className="g">
								<div className="il">
									{ __( 'Required', 'bookalia' ) }
								</div>
								<div className="ihelp">
									{ sprintf(
										/* translators: %s: business word, like service or client. */ __(
											'%s must answer before they can book',
											'bookalia'
										),
										term( 'customer', 'plural', true )
									) }
								</div>
							</div>
							<Switch
								on={ !! f.required }
								onClick={ () =>
									set( { required: ! f.required } )
								}
								label={ __( 'Required', 'bookalia' ) }
							/>
						</div>
					</div>
				) }
			</Section>
			{ /* An add-on adds sections, like which services and genders a question is for. */ }
			{ applyFilters( 'bookalia.admin.formFieldParts', [], {
				f,
				set,
				field,
				fields,
				errors,
			} ) }
		</Fragment>
	);
}

// Save a draft. Resolves with the saved question, or rejects with the errors to show.
const saveDraft = ( field, f ) =>
	api( field ? 'form-fields/' + field.id : 'form-fields', {
		method: field ? 'PUT' : 'POST',
		data: f,
	} ).catch( ( e ) => {
		throw Object.keys( e.fields || {} ).length
			? e.fields
			: { label: e.message };
	} );

function FieldDrawer( { field, type, fields, inRow, onClose, onSaved } ) {
	const [ f, setF ] = useState( () => draftOf( field, type ) );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( patch ) => setF( ( old ) => Object.assign( {}, old, patch ) );
	const save = () => {
		setBusy( true );
		saveDraft( field, f )
			.then( ( saved ) => onSaved( saved, ! field ) )
			.catch( ( errs ) => {
				setErrors( errs );
				setBusy( false );
			} );
	};
	return (
		<Drawer
			title={
				field
					? __( 'Edit question', 'bookalia' )
					: __( 'Add a question', 'bookalia' )
			}
			onClose={ onClose }
			footer={
				<Fragment>
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn dk"
						onClick={ save }
						disabled={ busy }
					>
						{ field
							? __( 'Save changes', 'bookalia' )
							: __( 'Add question', 'bookalia' ) }
					</button>
				</Fragment>
			}
		>
			<FieldForm
				f={ f }
				set={ set }
				errors={ errors }
				field={ field }
				fields={ fields }
				idp="ff"
				inRow={ inRow }
			/>
		</Drawer>
	);
}

// One tile in the left panel: an answer type or a row of columns. Drag it into the form, or
// click to add it at the end. Enter and Space add it too (no keyboard drag here).
function PaletteItem( { id, icon, label, aria, onAdd, kind } ) {
	const { attributes, listeners, setNodeRef, isDragging } = useDraggable( {
		id,
	} );
	return createElement(
		'button',
		Object.assign( {}, attributes, listeners, {
			ref: setNodeRef,
			type: 'button',
			className: 'ff-type' + ( isDragging ? ' dragging' : '' ),
			[ 'data-' + kind ]: id.split( ':' )[ 1 ],
			onKeyDown: undefined,
			onClick: onAdd,
			'aria-label': aria,
		} ),
		<span className="ff-ico">{ icon }</span>,
		<span className="ff-tl">{ label }</span>
	);
}

// A drag handle: Up and Down arrows move at once; Space or Enter picks it up to drag.
function Handle( { sortable, dragging, onMove, label } ) {
	const keys = sortable.listeners || {};
	return createElement(
		'button',
		Object.assign( {}, sortable.attributes, keys, {
			ref: sortable.setActivatorNodeRef,
			type: 'button',
			className: 'drag-h',
			onKeyDown: ( e ) => {
				if (
					! dragging &&
					( 'ArrowUp' === e.key || 'ArrowDown' === e.key )
				) {
					e.preventDefault();
					onMove( 'ArrowUp' === e.key ? -1 : 1 );
					return;
				}
				if ( keys.onKeyDown ) {
					keys.onKeyDown( e );
				}
			},
			'aria-roledescription': __( 'sortable', 'bookalia' ),
			'aria-label': label,
		} ),
		<Grip />
	);
}

// One question card. In a row it fills its column, so it has no width control.
function Card( {
	f,
	i,
	count,
	inRow,
	selected,
	dropHere,
	dragging,
	onMove,
	onWidth,
	onRequired,
	onEdit,
	onRemove,
	onOut,
} ) {
	const sortable = useSortable( { id: f.id } );
	const style = {
		transform: CSS.Translate.toString( sortable.transform ),
		transition: sortable.transition,
	};
	const w = inRow ? 'full' : widthOf( f );
	return (
		<div
			ref={ sortable.setNodeRef }
			style={ style }
			className={
				'ff-card ff-row w-' +
				w +
				( inRow ? ' in-row' : '' ) +
				( sortable.isDragging ? ' dragging' : '' ) +
				( selected ? ' sel' : '' ) +
				( dropHere ? ' drop' : '' )
			}
			data-field={ f.id }
		>
			<div className="ff-top">
				<Handle
					sortable={ sortable }
					dragging={ dragging }
					onMove={ onMove }
					label={ sprintf(
						/* translators: 1: question, 2: place, 3: number of questions. */ __(
							'Drag to move %1$s, place %2$d of %3$d. Use the up and down arrow keys to move it.',
							'bookalia'
						),
						f.label,
						i + 1,
						count
					) }
				/>
				<span className="ff-ico sm" aria-hidden="true">
					<TypeIcon type={ f.type } />
				</span>
				<button
					type="button"
					className="g ff-open"
					onClick={ () => onEdit( f ) }
					aria-label={ sprintf(
						/* translators: %s: question. */ __(
							'Edit %s',
							'bookalia'
						),
						f.label
					) }
				>
					<span className="il">
						{ f.label }
						{ f.required && <span className="ff-req"> *</span> }
					</span>
					<span className="ihelp">
						{ typeLabel( f.type ) } ·{ ' ' }
						{ applyFilters(
							'bookalia.admin.formFieldScope',
							sprintf(
								/* translators: %s: business word, like service or client. */ __(
									'All %s',
									'bookalia'
								),
								term( 'service', 'plural' )
							),
							f,
							[]
						) }
					</span>
				</button>
			</div>
			<div className="ff-bot">
				{ ! inRow && (
					<WidthPick
						value={ w }
						onPick={ ( v ) => onWidth( f, v ) }
						label={ sprintf(
							/* translators: %s: question. */ __(
								'Width of %s',
								'bookalia'
							),
							f.label
						) }
					/>
				) }
				<span className="ff-sp"></span>
				{ 'heading' !== f.type && (
					<Switch
						on={ f.required }
						onClick={ () => onRequired( f ) }
						label={ sprintf(
							/* translators: %s: question. */ __(
								'Required: %s',
								'bookalia'
							),
							f.label
						) }
					/>
				) }
				<button
					type="button"
					className="arw"
					disabled={ 0 === i }
					onClick={ () => onMove( -1 ) }
					aria-label={ sprintf(
						/* translators: %s: question. */ __(
							'Move %s up',
							'bookalia'
						),
						f.label
					) }
				>
					<Arrow />
				</button>
				<button
					type="button"
					className="arw"
					disabled={ i === count - 1 }
					onClick={ () => onMove( 1 ) }
					aria-label={ sprintf(
						/* translators: %s: question. */ __(
							'Move %s down',
							'bookalia'
						),
						f.label
					) }
				>
					<Arrow down />
				</button>
				{ inRow && (
					<button
						type="button"
						className="arw"
						onClick={ () => onOut( f ) }
						aria-label={ sprintf(
							/* translators: %s: question. */ __(
								'Take %s out of the row',
								'bookalia'
							),
							f.label
						) }
						title={ __( 'Take out of the row', 'bookalia' ) }
					>
						<OutIcon />
					</button>
				) }
				<button
					type="button"
					className="arw rd"
					onClick={ () => onRemove( f ) }
					aria-label={ sprintf(
						/* translators: %s: question. */ __(
							'Remove %s',
							'bookalia'
						),
						f.label
					) }
				>
					<Bin />
				</button>
			</div>
		</div>
	);
}

// One column of a row: drop a question here.
function Slot( { rid, col, ids, overId, children } ) {
	const { setNodeRef, isOver } = useDroppable( { id: slotKey( rid, col ) } );
	return (
		<div
			ref={ setNodeRef }
			className={
				'ff-slot' +
				( isOver || overId === slotKey( rid, col ) ? ' drop' : '' ) +
				( ids.length ? '' : ' empty' )
			}
			data-slot={ rid + ':' + col }
		>
			<SortableContext
				items={ ids }
				strategy={ verticalListSortingStrategy }
			>
				{ children }
			</SortableContext>
			{ ! ids.length && (
				<span className="ff-slot-ph">
					{ __( 'Drop a question here', 'bookalia' ) }
				</span>
			) }
		</div>
	);
}

// A row of 2 to 4 columns.
function RowBox( {
	row,
	i,
	count,
	dragging,
	dropHere,
	onMove,
	onCols,
	onDelete,
	children,
} ) {
	const sortable = useSortable( { id: rowKey( row.id ) } );
	const style = {
		transform: CSS.Translate.toString( sortable.transform ),
		transition: sortable.transition,
	};
	const name = colsText( row.cols );
	return (
		<div
			ref={ sortable.setNodeRef }
			style={ style }
			className={
				'ff-rowbox' +
				( sortable.isDragging ? ' dragging' : '' ) +
				( dropHere ? ' drop' : '' )
			}
			data-row={ row.id }
		>
			<div className="ff-rowhead">
				<Handle
					sortable={ sortable }
					dragging={ dragging }
					onMove={ onMove }
					label={ sprintf(
						/* translators: 1: a row, like 3 columns, 2: place, 3: number of places. */ __(
							'Drag to move the row of %1$s, place %2$d of %3$d. Use the up and down arrow keys to move it.',
							'bookalia'
						),
						name,
						i + 1,
						count
					) }
				/>
				<span className="ff-ico sm" aria-hidden="true">
					<ColsIcon n={ row.cols } />
				</span>
				<span className="ff-rowname">{ name }</span>
				<span className="ff-sp"></span>
				<div
					className="seg ff-wseg"
					role="group"
					aria-label={ __( 'Number of columns', 'bookalia' ) }
				>
					{ [ 2, 3, 4 ].map( ( n ) => (
						<button
							key={ n }
							type="button"
							className={ 'sb' + ( row.cols === n ? ' on' : '' ) }
							aria-pressed={ row.cols === n }
							aria-label={ colsText( n ) }
							onClick={ () => onCols( row, n ) }
						>
							{ n }
						</button>
					) ) }
				</div>
				<button
					type="button"
					className="arw"
					disabled={ 0 === i }
					onClick={ () => onMove( -1 ) }
					aria-label={ __( 'Move the row up', 'bookalia' ) }
				>
					<Arrow />
				</button>
				<button
					type="button"
					className="arw"
					disabled={ i === count - 1 }
					onClick={ () => onMove( 1 ) }
					aria-label={ __( 'Move the row down', 'bookalia' ) }
				>
					<Arrow down />
				</button>
				<button
					type="button"
					className="arw rd"
					onClick={ () => onDelete( row ) }
					aria-label={ __(
						'Delete the row. Its questions stay on the form.',
						'bookalia'
					) }
					title={ __( 'Delete the row', 'bookalia' ) }
				>
					<Bin />
				</button>
			</div>
			<div className={ 'ff-slots c' + row.cols }>{ children }</div>
		</div>
	);
}

// The end of the form: drop an answer type here to add it last.
function EndDrop( { children } ) {
	const { setNodeRef, isOver } = useDroppable( { id: 'form-end' } );
	return (
		<div
			ref={ setNodeRef }
			className={ 'ff-end' + ( isOver ? ' drop' : '' ) }
		>
			{ children }
		</div>
	);
}

// Width the computer preview is drawn at: the website form's real layout on a computer (half
// width questions side by side), scaled down to fit the preview column.
const DESKTOP_WIDTH = 760;

// An iframe that loads the website form's styles, so the preview looks like the real form.
// With `scale`, it is drawn at `width` pixels and shrunk to fit the space it has.
function Frame( { width, title, children, scale } ) {
	const [ body, setBody ] = useState( null );
	const box = useRef( null );
	const [ fit, setFit ] = useState( 1 );
	useEffect( () => {
		if ( ! scale || ! box.current || ! window.ResizeObserver ) {
			setFit( 1 );
			return undefined;
		}
		const el = box.current;
		const measure = () =>
			setFit( Math.min( 1, el.clientWidth / parseInt( width, 10 ) ) );
		measure();
		const watch = new window.ResizeObserver( measure );
		watch.observe( el );
		return () => watch.disconnect();
	}, [ scale, width ] );
	const boot = window.bookaliaAdmin || {};
	const rtl = 'rtl' === ( document.documentElement.dir || '' );
	// An empty page; the website stylesheet and the preview's own few rules are added once it loads.
	const html =
		'<!doctype html><html' +
		( rtl ? ' dir="rtl"' : '' ) +
		'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body></body></html>';
	const dress = ( doc ) => {
		if ( boot.frontCss ) {
			const link = doc.createElement( 'link' );
			link.rel = 'stylesheet';
			link.href = String( boot.frontCss );
			doc.head.appendChild( link );
		}
		const own = doc.createElement( 'style' );
		own.textContent =
			'html,body{margin:0;background:#fff;color:#1f2430}body{padding:14px;font:15px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",system-ui,sans-serif}.bkf .bkf-title{font-size:20px;font-weight:700}';
		doc.head.appendChild( own );
	};
	const frame = (
		<iframe
			className="ff-frame"
			title={ title }
			srcDoc={ html }
			style={
				scale
					? {
							width,
							transform: 'scale(' + fit + ')',
							transformOrigin: '0 0',
							height: 'calc((100vh - 230px) / ' + fit + ')',
							maxWidth: 'none',
						}
					: { width }
			}
			onLoad={ ( e ) => {
				const doc = e.target.contentDocument;
				if ( doc ) {
					dress( doc );
				}
				setBody( doc ? doc.body : null );
			} }
		>
			{ body && createPortal( children, body ) }
		</iframe>
	);
	if ( ! scale ) {
		return frame;
	}
	return (
		<div
			ref={ box }
			className="ff-fit"
			style={ {
				width: '100%',
				overflow: 'hidden',
				height: 'calc(100vh - 230px)',
				minHeight: 460,
			} }
		>
			{ frame }
		</div>
	);
}

// Types the website form draws itself. Others (an add-on's, like a file or a signature) show a
// plain box with their name in the preview.
const FREE_INPUTS = [
	'text',
	'textarea',
	'select',
	'radio',
	'checkboxes',
	'checkbox',
	'date',
	'time',
	'number',
	'email',
	'phone',
	'heading',
];
const previewInput = ( p ) =>
	FREE_INPUTS.indexOf( p.field.type ) > -1 ? null : (
		<div
			className="bkf-in"
			style={ {
				display: 'flex',
				alignItems: 'center',
				opacity: 0.7,
				borderStyle: 'dashed',
			} }
		>
			{ typeLabel( p.field.type ) }
		</div>
	);

// The details step as customers see it, drawn by the website form's own code.
function PreviewForm( { fields, layout } ) {
	return (
		<div className="bkf">
			<div className="bkf-card">
				<h2 className="bkf-title">
					{ __( 'Your details', 'bookalia' ) }
				</h2>
				<div className="bkf-row2">
					<div className="bkf-field">
						<label htmlFor="pv-first">
							{ __( 'First name', 'bookalia' ) }
						</label>
						<input
							id="pv-first"
							className="bkf-in"
							type="text"
							readOnly
						/>
					</div>
					<div className="bkf-field">
						<label htmlFor="pv-last">
							{ __( 'Last name', 'bookalia' ) }
						</label>
						<input
							id="pv-last"
							className="bkf-in"
							type="text"
							readOnly
						/>
					</div>
				</div>
				<div className="bkf-row2">
					<div className="bkf-field">
						<label htmlFor="pv-email">
							{ __( 'Email', 'bookalia' ) }
						</label>
						<input
							id="pv-email"
							className="bkf-in"
							type="email"
							readOnly
						/>
					</div>
					<div className="bkf-field">
						<label htmlFor="pv-phone">
							{ __( 'Mobile', 'bookalia' ) }
						</label>
						<input
							id="pv-phone"
							className="bkf-in"
							type="tel"
							readOnly
						/>
					</div>
				</div>
				<Questions
					fields={ fields }
					layout={ layout }
					answers={ {} }
					setAnswer={ () => {} }
					optional={ __( '(optional)', 'bookalia' ) }
					idp="pv-q-"
					renderInput={ previewInput }
				/>
				<div className="bkf-field">
					<label htmlFor="pv-note">
						{ __(
							'Anything we should know? (optional)',
							'bookalia'
						) }
					</label>
					<textarea
						id="pv-note"
						className="bkf-in"
						rows="2"
						readOnly
					></textarea>
				</div>
			</div>
		</div>
	);
}

export default function FormFields( {
	flash,
	drawer,
	openDrawer,
	closeDrawer,
} ) {
	const list = useLoad( 'form-fields' );
	const wrap = useRef( null );
	const mode = useMode( wrap );
	const narrow = 1 === mode;
	const [ seqState, setSeq ] = useState( null );
	const [ widths, setWidths ] = useState( {} );
	const [ edit, setEdit ] = useState( null ); // Drawer: a question, or { type, at } for a new one.
	const [ editor, setEditor ] = useState( null ); // Left panel: { field, f, at, errors, busy }.
	const [ tab, setTab ] = useState( 'form' );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ active, setActive ] = useState( null );
	const [ overId, setOverId ] = useState( null );
	const focusAfter = useRef( '' );
	const sensors = useSensors(
		useSensor( PointerSensor, { activationConstraint: { distance: 5 } } ),
		useSensor( KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		} )
	);

	// A fresh list from the server replaces the layout and widths shown while saving.
	useEffect( () => {
		setSeq( null );
		setWidths( {} );
	}, [ list.data ] );
	// Keep the keyboard on the same card after it moves.
	useEffect( () => {
		if ( focusAfter.current ) {
			const btn = document.querySelector(
				focusAfter.current + ' .drag-h'
			);
			if ( btn ) {
				btn.focus();
			}
			focusAfter.current = '';
		}
	} );
	if ( ! list.data ) {
		return list.error ? (
			<LoadError message={ list.error } retry={ list.reload } />
		) : (
			<Loading />
		);
	}
	const loaded = list.data.items.map( ( r ) =>
		widths[ r.id ] ? Object.assign( {}, r, { width: widths[ r.id ] } ) : r
	);
	const byId = {};
	loaded.forEach( ( r ) => {
		byId[ r.id ] = r;
	} );
	const seq = (
		seqState ||
		list.data.layout ||
		loaded.map( ( r ) => ( { type: 'field', id: r.id } ) )
	).filter( ( it ) => 'row' === it.type || byId[ it.id ] );
	const rows = flat( seq )
		.map( ( id ) => byId[ id ] )
		.filter( Boolean );
	const topIds = seq.map( ( it ) =>
		'row' === it.type ? rowKey( it.id ) : it.id
	);

	const done = ( message ) => {
		resetBookingSetup();
		list.reload();
		if ( message ) {
			flash( message );
		}
	};
	const change = ( f, patch, message ) =>
		api( 'form-fields/' + f.id, { method: 'PUT', data: patch } )
			.then( () => done( message ) )
			.catch( ( e ) => {
				setWidths( {} );
				flash( e.message );
			} );
	const saveLayout = ( next, message ) => {
		setSeq( next );
		return api( 'form-fields/layout', {
			method: 'POST',
			data: { items: next },
		} )
			.then( () => done( message || __( 'Layout saved', 'bookalia' ) ) )
			.catch( ( e ) => {
				setSeq( null );
				flash( e.message );
			} );
	};
	// Up or down one place in its own list: the top level, or a column of a row.
	const stepField = ( f, d ) => {
		const at = find( seq, f.id );
		if ( ! at ) {
			return;
		}
		const next = copy( seq );
		const listOf =
			undefined !== at.top
				? next
				: next[ rowIndex( next, at.row ) ].slots[ at.col ];
		const i = undefined !== at.top ? at.top : at.index;
		const j = i + d;
		if ( j < 0 || j >= listOf.length ) {
			return;
		}
		const tmp = listOf[ i ];
		listOf[ i ] = listOf[ j ];
		listOf[ j ] = tmp;
		focusAfter.current = '[data-field="' + f.id + '"]';
		saveLayout( next, __( 'Order saved', 'bookalia' ) );
	};
	const moveRowBy = ( row, d ) => {
		const i = rowIndex( seq, row.id );
		const j = i + d;
		if ( j < 0 || j >= seq.length ) {
			return;
		}
		const next = copy( seq );
		const tmp = next[ i ];
		next[ i ] = next[ j ];
		next[ j ] = tmp;
		focusAfter.current = '[data-row="' + row.id + '"]';
		saveLayout( next, __( 'Order saved', 'bookalia' ) );
	};
	const addRow = ( cols, at ) => {
		const next = copy( seq );
		const row = {
			type: 'row',
			id: newRowId(),
			cols,
			slots: Array.from( { length: cols }, () => [] ),
		};
		next.splice(
			undefined === at || at < 0
				? next.length
				: Math.min( at, next.length ),
			0,
			row
		);
		saveLayout(
			next,
			sprintf(
				/* translators: %s: a row, like 3 columns. */ __(
					'Added a row of %s. Drag questions into it.',
					'bookalia'
				),
				colsText( cols )
			)
		);
	};
	const setCols = ( row, n ) => {
		if ( row.cols === n ) {
			return;
		}
		const next = copy( seq );
		const r = next[ rowIndex( next, row.id ) ];
		const slots = r.slots.slice( 0, n );
		while ( slots.length < n ) {
			slots.push( [] );
		}
		// Questions in columns that go away move into the last column left.
		r.slots.slice( n ).forEach( ( s ) => {
			slots[ n - 1 ] = slots[ n - 1 ].concat( s );
		} );
		r.slots = slots;
		r.cols = n;
		saveLayout( next, colsText( n ) );
	};
	// Delete a row: its questions stay, full width, where the row was.
	const deleteRow = ( row ) => {
		const next = copy( seq );
		const i = rowIndex( next, row.id );
		const ids = next[ i ].slots.reduce( ( all, s ) => all.concat( s ), [] );
		next.splice.apply(
			next,
			[ i, 1 ].concat( ids.map( ( id ) => ( { type: 'field', id } ) ) )
		);
		const wide = ids.filter(
			( id ) => byId[ id ] && 'full' !== widthOf( byId[ id ] )
		);
		if ( wide.length ) {
			const full = Object.assign( {}, widths );
			wide.forEach( ( id ) => {
				full[ id ] = 'full';
			} );
			setWidths( full );
		}
		Promise.all(
			wide.map( ( id ) =>
				api( 'form-fields/' + id, {
					method: 'PUT',
					data: { width: 'full' },
				} )
			)
		)
			.then( () =>
				saveLayout(
					next,
					__(
						'Row deleted. Its questions are still on the form.',
						'bookalia'
					)
				)
			)
			.catch( ( e ) => flash( e.message ) );
	};
	const takeOut = ( f ) => {
		const at = find( seq, f.id );
		if ( ! at || undefined === at.row ) {
			return;
		}
		const rest = strip( seq, f.id );
		saveLayout(
			put( rest, { top: rowIndex( rest, at.row ) + 1 }, f.id ),
			sprintf(
				/* translators: %s: question. */ __(
					'%s is out of the row',
					'bookalia'
				),
				f.label
			)
		);
	};
	const setWidth = ( f, w ) => {
		if ( widthOf( f ) === w ) {
			return;
		}
		setWidths( Object.assign( {}, widths, { [ f.id ]: w } ) );
		const name = WIDTHS().find( ( x ) => x[ 0 ] === w )[ 2 ];
		change(
			f,
			{ width: w },
			sprintf(
				/* translators: 1: question, 2: a width, like Half width. */ __(
					'%1$s: %2$s',
					'bookalia'
				),
				f.label,
				name
			)
		);
	};
	const remove = ( f ) =>
		api( 'form-fields/' + f.id, { method: 'DELETE' } )
			.then( () => {
				if ( editor && editor.field && editor.field.id === f.id ) {
					setEditor( null );
				}
				done(
					sprintf(
						/* translators: %s: question. */ __(
							'%s was removed',
							'bookalia'
						),
						f.label
					)
				);
			} )
			.catch( ( e ) => flash( e.message ) );

	// Open a question: in the left panel on a big screen, in the drawer on small ones.
	const openField = ( f ) => {
		if ( narrow ) {
			setEdit( f );
			openDrawer( 'forms' );
			return;
		}
		setEditor( {
			field: f,
			f: draftOf( f ),
			at: null,
			errors: {},
			busy: false,
		} );
	};
	const addType = ( type, at ) => {
		const place = at || { top: seq.length };
		if ( narrow ) {
			setEdit( { type, at: place } );
			openDrawer( 'forms' );
			return;
		}
		setEditor( {
			field: null,
			f: draftOf( null, type ),
			at: place,
			errors: {},
			busy: false,
		} );
		window.setTimeout( () => {
			const input = document.getElementById( 'ffi-label' );
			if ( input ) {
				input.focus();
			}
		}, 30 );
	};
	// After a new question is saved, put it where it was dropped.
	const placeNew = ( saved, at ) => {
		const added = sprintf(
			/* translators: %s: question. */ __( 'Added %s', 'bookalia' ),
			saved.label
		);
		const rest = strip( seq, saved.id );
		if ( at && ( undefined !== at.row || at.top < rest.length ) ) {
			return saveLayout( put( rest, at, saved.id ), added );
		}
		done( added );
		return Promise.resolve();
	};
	const saveEditor = () => {
		const ed = editor;
		setEditor( Object.assign( {}, ed, { busy: true } ) );
		saveDraft( ed.field, ed.f )
			.then( ( saved ) => {
				setEditor( null );
				if ( ed.field ) {
					done(
						sprintf(
							/* translators: %s: question. */ __(
								'Saved %s',
								'bookalia'
							),
							saved.label
						)
					);
				} else {
					resetBookingSetup();
					placeNew( saved, ed.at );
				}
			} )
			.catch( ( errs ) =>
				setEditor(
					Object.assign( {}, ed, { errors: errs, busy: false } )
				)
			);
	};

	// What the preview shows: the saved questions, with the open draft in its place.
	let shownSeq = seq;
	let shownFields = rows;
	if ( editor && ! narrow ) {
		if ( editor.field ) {
			shownFields = rows.map( ( r ) =>
				r.id === editor.field.id ? asField( editor.f, r ) : r
			);
		} else {
			shownSeq = put( seq, editor.at, 'draft' );
			const draft = asField( editor.f );
			shownFields = flat( shownSeq )
				.map( ( id ) => ( 'draft' === id ? draft : byId[ id ] ) )
				.filter( Boolean );
		}
	}

	// Drops: a type or a row from the left, or a card in the form.
	const detect = ( args ) => {
		const hits = pointerWithin( args );
		if ( ! hits.length ) {
			return closestCenter( args );
		}
		const rank = ( id ) => {
			if ( 'number' === typeof id ) {
				return 0;
			}
			if ( isSlot( id ) ) {
				return 1;
			}
			return isRow( id ) ? 2 : 3;
		};
		return hits.slice().sort( ( a, b ) => rank( a.id ) - rank( b.id ) );
	};
	const clear = () => {
		setActive( null );
		setOverId( null );
	};
	const onDragEnd = ( e ) => {
		const a = e.active.id;
		const over = e.over ? e.over.id : null;
		clear();
		if ( null === over || over === a ) {
			return;
		}
		if ( isNew( a ) ) {
			addType( a.slice( 4 ), placeOf( seq, over, false ) );
			return;
		}
		if ( isNewRow( a ) ) {
			const at = placeOf( seq, over, false );
			addRow(
				Number( a.slice( 7 ) ),
				undefined !== at.top ? at.top : rowIndex( seq, at.row )
			);
			return;
		}
		if ( isRow( a ) ) {
			const rid = a.slice( 4 );
			// Dropped on its own columns: nothing to do.
			if (
				( isSlot( over ) && over.split( ':' )[ 1 ] === rid ) ||
				( ! isRow( over ) &&
					! isSlot( over ) &&
					'form-end' !== over &&
					( find( seq, over ) || {} ).row === rid )
			) {
				return;
			}
			const next = moveRow( seq, rid, over );
			if ( next !== seq ) {
				saveLayout( next, __( 'Order saved', 'bookalia' ) );
			}
			return;
		}
		saveLayout(
			moveField( seq, a, over ),
			__( 'Order saved', 'bookalia' )
		);
	};
	const newDrag = active && ( isNew( active ) || isNewRow( active ) );
	const nameOf = ( id ) => {
		if ( isNew( id ) ) {
			return typeLabel( id.slice( 4 ) );
		}
		if ( isNewRow( id ) ) {
			return colsText( Number( id.slice( 7 ) ) );
		}
		if ( isRow( id ) ) {
			const r = seq[ rowIndex( seq, id.slice( 4 ) ) ];
			return r
				? sprintf(
						/* translators: %s: a row, like 3 columns. */ __(
							'the row of %s',
							'bookalia'
						),
						colsText( r.cols )
					)
				: '';
		}
		if ( isSlot( id ) ) {
			return sprintf(
				/* translators: %d: column number. */ __(
					'column %d',
					'bookalia'
				),
				Number( id.split( ':' )[ 2 ] ) + 1
			);
		}
		return byId[ id ]
			? byId[ id ].label
			: __( 'the end of the form', 'bookalia' );
	};
	const announcements = {
		onDragStart: ( { active: x } ) =>
			sprintf(
				/* translators: %s: question. */ __(
					'Picked up %s.',
					'bookalia'
				),
				nameOf( x.id )
			),
		onDragOver: ( { active: x, over } ) =>
			over
				? sprintf(
						/* translators: 1: question, 2: another question. */ __(
							'%1$s is over %2$s.',
							'bookalia'
						),
						nameOf( x.id ),
						nameOf( over.id )
					)
				: '',
		onDragEnd: ( { active: x, over } ) =>
			over
				? sprintf(
						/* translators: 1: question, 2: another question. */ __(
							'%1$s was dropped on %2$s.',
							'bookalia'
						),
						nameOf( x.id ),
						nameOf( over.id )
					)
				: sprintf(
						/* translators: %s: question. */ __(
							'%s was put back.',
							'bookalia'
						),
						nameOf( x.id )
					),
		onDragCancel: ( { active: x } ) =>
			sprintf(
				/* translators: %s: question. */ __(
					'Moving %s was cancelled.',
					'bookalia'
				),
				nameOf( x.id )
			),
	};

	const drawerOpen = 'forms' === drawer;
	const closeDrawerAll = () => {
		setEdit( null );
		closeDrawer();
	};
	const drawerField = edit && edit.id ? edit : null;
	const tabs = [
		[ 'fields', __( 'Fields', 'bookalia' ) ],
		[ 'form', __( 'Form', 'bookalia' ) ],
		[ 'preview', __( 'Preview', 'bookalia' ) ],
	].filter( ( t ) => 1 === mode || 'fields' !== t[ 0 ] );
	// With two panels the types stay on the left, so a Fields tab there means the form.
	const shownTab = 2 === mode && 'fields' === tab ? 'form' : tab;
	const tabbed = ( k ) => 1 === mode || ( 2 === mode && 'fields' !== k );
	const pane = ( k ) =>
		'card glass ff-p ff-p-' +
		k +
		( shownTab === k ? ' on' : '' ) +
		( 'fields' === k && editor && ! narrow ? ' editing' : '' );
	const types = TYPES();
	const card = ( f, i, count, inRow ) => (
		<Card
			key={ f.id }
			f={ f }
			i={ i }
			count={ count }
			inRow={ inRow }
			selected={
				!! ( editor && editor.field && editor.field.id === f.id )
			}
			dropHere={ !! active && overId === f.id && active.id !== f.id }
			dragging={ !! active }
			onMove={ ( d ) => stepField( f, d ) }
			onWidth={ setWidth }
			onRequired={ ( x ) =>
				change(
					x,
					{ required: ! x.required },
					x.required
						? sprintf(
								/* translators: %s: question. */ __(
									'%s is not required now',
									'bookalia'
								),
								x.label
							)
						: sprintf(
								/* translators: %s: question. */ __(
									'%s is required now',
									'bookalia'
								),
								x.label
							)
				)
			}
			onEdit={ openField }
			onRemove={ remove }
			onOut={ takeOut }
		/>
	);
	const inRowNow = ( f ) => !! f && !! ( find( seq, f.id ) || {} ).row;

	return (
		<div className={ 'ffw m' + mode } ref={ wrap }>
			<div
				className="seg ff-tabs"
				role="tablist"
				aria-label={ __( 'Form builder', 'bookalia' ) }
			>
				{ tabs.map( ( t ) => (
					<button
						key={ t[ 0 ] }
						type="button"
						role="tab"
						id={ 'ff-tab-' + t[ 0 ] }
						aria-controls={ 'ff-pane-' + t[ 0 ] }
						aria-selected={ shownTab === t[ 0 ] }
						className={
							'sb' + ( shownTab === t[ 0 ] ? ' on' : '' )
						}
						onClick={ () => setTab( t[ 0 ] ) }
					>
						{ t[ 1 ] }
					</button>
				) ) }
			</div>
			<DndContext
				sensors={ sensors }
				collisionDetection={ detect }
				onDragStart={ ( e ) => setActive( e.active ) }
				onDragOver={ ( e ) => setOverId( e.over ? e.over.id : null ) }
				onDragEnd={ onDragEnd }
				onDragCancel={ clear }
				accessibility={ {
					announcements,
					screenReaderInstructions: {
						draggable: __(
							'To pick up a question or a row, press Space or Enter. Use the arrow keys to move it, then press Space or Enter to drop it, or Escape to cancel.',
							'bookalia'
						),
					},
				} }
			>
				<div className="ffb">
					<section
						className={ pane( 'fields' ) }
						id="ff-pane-fields"
						role={ tabbed( 'fields' ) ? 'tabpanel' : undefined }
						aria-labelledby={
							tabbed( 'fields' ) ? 'ff-tab-fields' : undefined
						}
					>
						{ editor && ! narrow ? (
							<div className="ff-editor">
								<div className="ff-edbody">
									<div className="chead">
										<h2 className="h2">
											{ editor.field
												? __(
														'Edit question',
														'bookalia'
													)
												: __(
														'Add a question',
														'bookalia'
													) }
										</h2>
									</div>
									<FieldForm
										f={ editor.f }
										set={ ( patch ) =>
											setEditor( ( ed ) =>
												Object.assign( {}, ed, {
													f: Object.assign(
														{},
														ed.f,
														patch
													),
												} )
											)
										}
										errors={ editor.errors }
										field={ editor.field }
										fields={ rows }
										idp="ffi"
										inRow={
											editor.field
												? inRowNow( editor.field )
												: !! (
														editor.at &&
														undefined !==
															editor.at.row
													)
										}
									/>
								</div>
								<div className="ff-edfoot">
									<button
										type="button"
										className="btn"
										onClick={ () => setEditor( null ) }
									>
										{ __( 'Cancel', 'bookalia' ) }
									</button>
									<button
										type="button"
										className="btn dk"
										onClick={ saveEditor }
										disabled={ editor.busy }
									>
										{ editor.field
											? __( 'Save changes', 'bookalia' )
											: __( 'Add question', 'bookalia' ) }
									</button>
								</div>
							</div>
						) : (
							<Fragment>
								<h2 className="h2">
									{ __( 'Answer types', 'bookalia' ) }
								</h2>
								<p className="muted ff-note">
									{ __(
										'Drag one into the form, or click it to add it at the end.',
										'bookalia'
									) }
								</p>
								<div className="ff-types">
									{ types.map( ( t ) => (
										<PaletteItem
											key={ t[ 0 ] }
											id={ 'new:' + t[ 0 ] }
											kind="type"
											icon={
												<TypeIcon
													type={ t[ 0 ] }
													icon={ t[ 2 ] }
												/>
											}
											label={ t[ 1 ] }
											aria={ sprintf(
												/* translators: %s: answer type. */ __(
													'Add a question: %s. Drag it into the form, or press to add it at the end.',
													'bookalia'
												),
												t[ 1 ]
											) }
											onAdd={ () => addType( t[ 0 ] ) }
										/>
									) ) }
								</div>
								<h2 className="h2 ff-h-gap">
									{ __( 'Layout', 'bookalia' ) }
								</h2>
								<p className="muted ff-note">
									{ __(
										'Add a row of columns, then drag questions into its columns. On phones the columns stack.',
										'bookalia'
									) }
								</p>
								<div className="ff-types">
									{ [ 2, 3, 4 ].map( ( n ) => (
										<PaletteItem
											key={ n }
											id={ 'newrow:' + n }
											kind="cols"
											icon={ <ColsIcon n={ n } /> }
											label={ colsText( n ) }
											aria={ sprintf(
												/* translators: %s: a row, like 3 columns. */ __(
													'Add a row of %s. Drag it into the form, or press to add it at the end.',
													'bookalia'
												),
												colsText( n )
											) }
											onAdd={ () => addRow( n ) }
										/>
									) ) }
								</div>
								{ applyFilters( 'bookalia.admin.formFieldsNote', null ) }
							</Fragment>
						) }
					</section>

					<section
						className={ pane( 'form' ) }
						id="ff-pane-form"
						role={ tabbed( 'form' ) ? 'tabpanel' : undefined }
						aria-labelledby={
							tabbed( 'form' ) ? 'ff-tab-form' : undefined
						}
					>
						<div className="chead">
							<div>
								<h2 className="h2">
									{ sprintf(
										/* translators: %s: business word, like service or client. */ __(
											'Questions on the %s form',
											'bookalia'
										),
										term( 'booking' )
									) }
								</h2>
								<div
									className="muted"
									style={ { fontSize: 13 } }
								>
									{ sprintf(
										/* translators: %1$s, %2$s: business words, like service or client. */ __(
											'Drag a question or a row by its handle, or use the arrows, to change the order. The %1$s form, the portal and New %2$s all use this order.',
											'bookalia'
										),
										term( 'booking' ),
										term( 'booking' )
									) }
								</div>
							</div>
						</div>
						<div className="irow ff-fixed">
							<span
								className="grip"
								aria-hidden="true"
								style={ { opacity: 0.35 } }
							>
								<svg
									width="14"
									height="14"
									viewBox="0 0 24 24"
									fill="none"
									stroke="currentColor"
									strokeWidth="2.2"
									strokeLinecap="round"
									strokeLinejoin="round"
								>
									<rect
										x="5"
										y="11"
										width="14"
										height="10"
										rx="2"
									></rect>
									<path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
								</svg>
							</span>
							<div
								className="g"
								style={ { flex: '1 1 200px', minWidth: 0 } }
							>
								<div
									className="il"
									style={ { fontWeight: 600 } }
								>
									{ __(
										'Name, email and phone',
										'bookalia'
									) }
								</div>
								<div className="ihelp">
									{ sprintf(
										/* translators: %s: business word, like service or client. */ __(
											'Always asked first, so we can confirm the %s',
											'bookalia'
										),
										term( 'booking' )
									) }
								</div>
							</div>
						</div>
						<SortableContext
							items={ topIds }
							strategy={ rectSortingStrategy }
						>
							<div className="ff-grid ffl">
								{ seq.map( ( it, i ) => {
									if ( 'row' !== it.type ) {
										return card(
											byId[ it.id ],
											i,
											seq.length,
											false
										);
									}
									return (
										<RowBox
											key={ rowKey( it.id ) }
											row={ it }
											i={ i }
											count={ seq.length }
											dragging={ !! active }
											dropHere={
												!! active &&
												overId === rowKey( it.id ) &&
												active.id !== rowKey( it.id )
											}
											onMove={ ( d ) =>
												moveRowBy( it, d )
											}
											onCols={ setCols }
											onDelete={ deleteRow }
										>
											{ it.slots.map( ( s, c ) => (
												<Slot
													key={ c }
													rid={ it.id }
													col={ c }
													ids={ s }
													overId={ overId }
												>
													{ s.map(
														( id, k ) =>
															byId[ id ] &&
															card(
																byId[ id ],
																k,
																s.length,
																true
															)
													) }
												</Slot>
											) ) }
										</RowBox>
									);
								} ) }
							</div>
						</SortableContext>
						<EndDrop>
							{ seq.length
								? __(
										'Drop an answer type or a row here to add it at the end.',
										'bookalia'
									)
								: __(
										'No questions yet. Drag an answer type here, or click one, like Your scalp type or Allergies.',
										'bookalia'
									) }
						</EndDrop>
					</section>

					<section
						className={ pane( 'preview' ) }
						id="ff-pane-preview"
						role={ tabbed( 'preview' ) ? 'tabpanel' : undefined }
						aria-labelledby={
							tabbed( 'preview' ) ? 'ff-tab-preview' : undefined
						}
					>
						<div className="chead">
							<h2 className="h2">
								{ __( 'Live preview', 'bookalia' ) }
							</h2>
							<div
								className="seg"
								role="group"
								aria-label={ __( 'Preview size', 'bookalia' ) }
							>
								{ [
									[ 'phone', __( 'Phone', 'bookalia' ) ],
									[ 'desktop', __( 'Computer', 'bookalia' ) ],
								].map( ( d ) => (
									<button
										key={ d[ 0 ] }
										type="button"
										className={
											'sb' +
											( device === d[ 0 ] ? ' on' : '' )
										}
										aria-pressed={ device === d[ 0 ] }
										onClick={ () => setDevice( d[ 0 ] ) }
									>
										{ d[ 1 ] }
									</button>
								) ) }
							</div>
						</div>
						<div className={ 'ff-stage ' + device }>
							<Frame
								width={
									'phone' === device
										? '390px'
										: DESKTOP_WIDTH + 'px'
								}
								scale={ 'phone' !== device }
								title={ __(
									'Preview of the details step',
									'bookalia'
								) }
							>
								<PreviewForm
									fields={ shownFields }
									layout={ shownSeq }
								/>
							</Frame>
						</div>
					</section>
				</div>
				<DragOverlay>
					{ newDrag ? (
						<div className="ff-type ff-ghost">
							<span className="ff-ico">
								{ isNewRow( active.id ) ? (
									<ColsIcon
										n={ Number( active.id.slice( 7 ) ) }
									/>
								) : (
									<TypeIcon type={ active.id.slice( 4 ) } />
								) }
							</span>
							<span className="ff-tl">
								{ nameOf( active.id ) }
							</span>
						</div>
					) : null }
				</DragOverlay>
			</DndContext>
			{ drawerOpen && (
				<FieldDrawer
					key={ drawerField ? drawerField.id : 'new' }
					field={ drawerField }
					type={ edit && ! edit.id ? edit.type : 'text' }
					fields={ rows }
					inRow={
						drawerField
							? inRowNow( drawerField )
							: !! (
									edit &&
									edit.at &&
									undefined !== edit.at.row
								)
					}
					onClose={ closeDrawerAll }
					onSaved={ ( saved, isNewOne ) => {
						const at = edit && ! edit.id ? edit.at : undefined;
						resetBookingSetup();
						closeDrawerAll();
						if ( isNewOne ) {
							placeNew( saved, at );
							return;
						}
						done(
							sprintf(
								/* translators: %s: question. */ __(
									'Saved %s',
									'bookalia'
								),
								saved.label
							)
						);
					} }
				/>
			) }
		</div>
	);
}

FormFields.ownsDrawer = true;
FormFields.ownsToolbar = true;
