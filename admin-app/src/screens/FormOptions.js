/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * More booking form options under Customize, Booking form: the step order and step list,
 * time buttons, the service step, the summary and where people go after booking. Each change
 * saves at once and the phone reloads. An add-on adds its own sections
 * with the bookalia.admin.formOptions filter: { key, title, rows: [ { key, type, label, help, options } ] }.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { term } from '../term';
import { Select, SwitchEnd } from './parts';

// The steps in the saved order. Steps that are not in the saved order go where they normally are.
const ordered = ( list, order ) => {
	const keys = ( order || '' ).split( ',' ).filter( Boolean );
	const rank = ( s ) => keys.indexOf( s.key );
	const listed = list.filter( ( s ) => rank( s ) >= 0 ).sort( ( a, b ) => rank( a ) - rank( b ) );
	let n = 0;
	return list.map( ( s ) => ( rank( s ) >= 0 ? listed[ n++ ] : s ) );
};

function StepOrder( { form, save } ) {
	const list = ordered( form.step_list || [], form.step_order );
	const [ drag, setDrag ] = useState( -1 );
	const move = ( from, to ) => {
		if ( to < 0 || to >= list.length || from === to ) {
			return;
		}
		const next = list.slice();
		const [ item ] = next.splice( from, 1 );
		next.splice( to, 0, item );
		save( { step_order: next.map( ( s ) => s.key ).join( ',' ) } );
	};
	return (
		<div className="irow" style={ { flexDirection: 'column', alignItems: 'stretch' } }>
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ __( 'Step order', 'bookalia' ) }
				</div>
				<div className="ihelp">{ sprintf( /* translators: %s: business word, like service. */ __( 'Drag the steps, or use the arrows. The date and time always come after the %s.', 'bookalia' ), term( 'service' ) ) }</div>
			</div>
			<ol className="bk-order" aria-label={ __( 'Step order', 'bookalia' ) }>
				{ list.map( ( s, i ) => (
					<li
						key={ s.key }
						className={ 'bk-order-i' + ( drag === i ? ' drag' : '' ) }
						data-step={ s.key }
						draggable="true"
						onDragStart={ ( e ) => {
							setDrag( i );
							e.dataTransfer.effectAllowed = 'move';
							e.dataTransfer.setData( 'text/plain', String( i ) );
						} }
						onDragOver={ ( e ) => e.preventDefault() }
						onDrop={ ( e ) => {
							e.preventDefault();
							const from = parseInt( e.dataTransfer.getData( 'text/plain' ), 10 );
							setDrag( -1 );
							move( isNaN( from ) ? drag : from, i );
						} }
						onDragEnd={ () => setDrag( -1 ) }
					>
						<span className="bk-order-grip" aria-hidden="true">
							⋮⋮
						</span>
						<span className="bk-order-n">{ i + 1 }</span>
						<span className="bk-order-t">{ s.name }</span>
						<button type="button" className="btn sm gh" disabled={ 0 === i } aria-label={ sprintf( /* translators: %s: step name. */ __( 'Move %s up', 'bookalia' ), s.name ) } onClick={ () => move( i, i - 1 ) }>
							↑
						</button>
						<button type="button" className="btn sm gh" disabled={ i === list.length - 1 } aria-label={ sprintf( /* translators: %s: step name. */ __( 'Move %s down', 'bookalia' ), s.name ) } onClick={ () => move( i, i + 1 ) }>
							↓
						</button>
					</li>
				) ) }
			</ol>
			{ form.step_order && (
				<div>
					<button type="button" className="btn sm gh" onClick={ () => save( { step_order: '' } ) }>
						{ __( 'Back to the normal order', 'bookalia' ) }
					</button>
				</div>
			) }
		</div>
	);
}

function Seg( { label, value, options, onPick } ) {
	return (
		<div className="seg" role="group" aria-label={ label }>
			{ options.map( ( o ) => (
				<button key={ o[ 0 ] } type="button" className={ 'sb' + ( value === o[ 0 ] ? ' on' : '' ) } aria-pressed={ value === o[ 0 ] } onClick={ () => onPick( o[ 0 ] ) }>
					{ o[ 1 ] }
				</button>
			) ) }
		</div>
	);
}

// One option row: a switch, a choice of a few, a list or a number.
function Row( { r, form, save } ) {
	const id = 'fo-' + r.key;
	let control = null;
	if ( 'switch' === r.type ) {
		control = <SwitchEnd on={ !! form[ r.key ] } label={ r.label } onClick={ () => save( { [ r.key ]: ! form[ r.key ] } ) } />;
	} else if ( 'seg' === r.type ) {
		control = <Seg label={ r.label } value={ form[ r.key ] } options={ r.options } onPick={ ( v ) => save( { [ r.key ]: v } ) } />;
	} else if ( 'select' === r.type ) {
		control = (
			<div style={ { flex: '1 1 220px' } }>
				<Select id={ id } full value={ String( form[ r.key ] || '' ) } onChange={ ( v ) => save( { [ r.key ]: r.number ? Number( v ) : v } ) } opts={ r.options } />
			</div>
		);
	}
	return (
		<div className="irow">
			<div className="g">
				<label className="il" htmlFor={ 'select' === r.type ? id : undefined } style={ { fontWeight: 600, display: 'block' } }>
					{ r.label }
				</label>
				{ r.help && <div className="ihelp">{ r.help }</div> }
			</div>
			{ control }
		</div>
	);
}

export default function FormOptions( { form, save } ) {
	const pages = ( form.site_pages || [] ).map( ( p ) => [ String( p.id ), p.name ] );
	const [ wantPage, setWantPage ] = useState( false );
	const toPage = 'page' === form.after_booking || wantPage;
	const sections = applyFilters(
		'bookalia.admin.formOptions',
		[
			{
				key: 'steps',
				title: __( 'Steps', 'bookalia' ),
				rows: [
					{
						key: 'step_nav',
						type: 'seg',
						label: __( 'Step list', 'bookalia' ),
						help: __( 'A list of the steps beside the form on a computer. Phones keep the steps as they are.', 'bookalia' ),
						options: [
							[ 'none', __( 'None', 'bookalia' ) ],
							[ 'left', __( 'Left', 'bookalia' ) ],
							[ 'top', __( 'Top', 'bookalia' ) ],
						],
					},
				],
			},
			{
				key: 'times',
				title: __( 'Time buttons', 'bookalia' ),
				rows: [
					{ key: 'slot_booked', type: 'switch', label: __( 'Show booked times', 'bookalia' ), help: __( 'Taken times show greyed out instead of being hidden.', 'bookalia' ) },
					{ key: 'slot_places', type: 'switch', label: __( 'Show places left', 'bookalia' ), help: sprintf( /* translators: %s: business word, like service or class. */ __( 'On a %s for groups, each time shows how many places are left.', 'bookalia' ), term( 'service' ) ) },
					{ key: 'slot_end', type: 'switch', label: __( 'Show start and end', 'bookalia' ), help: __( 'Like "11:00 to 12:00".', 'bookalia' ) },
				],
			},
			{
				key: 'service',
				title: sprintf( /* translators: %s: business word, like service or class. */ __( '%s step', 'bookalia' ), term( 'service', 'singular', true ) ),
				rows: [
					{ key: 'show_search', type: 'switch', label: __( 'Search box', 'bookalia' ), help: sprintf( /* translators: %s: business word, like services or classes. */ __( 'Let people search the %s.', 'bookalia' ), term( 'service', 'plural' ) ) },
					{ key: 'cat_count', type: 'switch', label: __( 'Count on categories', 'bookalia' ), help: sprintf( /* translators: %s: business word, like services or classes. */ __( 'How many %s are in each category.', 'bookalia' ), term( 'service', 'plural' ) ) },
					{ key: 'dur_minutes', type: 'switch', label: __( 'Lengths in minutes only', 'bookalia' ), help: __( 'Like "90 min" instead of "1 hour 30 min".', 'bookalia' ) },
				],
			},
			{
				key: 'summary',
				title: __( 'Summary and payment', 'bookalia' ),
				rows: [
					{
						key: 'confirm_style',
						type: 'seg',
						label: __( 'Confirmation message', 'bookalia' ),
						help: __( 'The colour of the message people see once they book.', 'bookalia' ),
						options: [
							[ 'theme', __( 'Site colours', 'bookalia' ) ],
							[ 'green', __( 'Green', 'bookalia' ) ],
							[ 'yellow', __( 'Yellow', 'bookalia' ) ],
						],
					},
				],
			},
		],
		form
	);

	return (
		<Fragment>
			{ sections.map( ( sec ) => (
				<Fragment key={ sec.key }>
					<h3 className="ihead">{ sec.title }</h3>
					<div className="ilist">
						{ 'steps' === sec.key && <StepOrder form={ form } save={ save } /> }
						{ sec.rows.map( ( r ) => (
							<Row key={ r.key } r={ r } form={ form } save={ save } />
						) ) }
					</div>
				</Fragment>
			) ) }
			<h3 className="ihead">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'After %s', 'bookalia' ), term( 'booking' ) ) }</h3>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'Where people go', 'bookalia' ) }
						</div>
						<div className="ihelp">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Your own page gets the %s code in its address, as bk_code.', 'bookalia' ), term( 'booking' ) ) }</div>
					</div>
					<Seg
						label={ __( 'Where people go', 'bookalia' ) }
						value={ toPage ? 'page' : 'done' }
						options={ [
							[ 'done', __( 'Done screen', 'bookalia' ) ],
							[ 'page', __( 'A page', 'bookalia' ) ],
						] }
						onPick={ ( v ) => {
							setWantPage( 'page' === v );
							if ( 'done' === v ) {
								save( { after_booking: 'done' } );
							} else if ( form.after_page ) {
								save( { after_booking: 'page' } );
							}
						} }
					/>
				</div>
				{ toPage && (
					<div className="irow">
						<div className="g">
							<label className="il" htmlFor="fo-after_page" style={ { fontWeight: 600, display: 'block' } }>
								{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Page after %s', 'bookalia' ), term( 'booking' ) ) }
							</label>
						</div>
						<div style={ { flex: '1 1 220px' } }>
							<Select id="fo-after_page" full value={ String( form.after_page || '' ) } onChange={ ( v ) => v && save( { after_booking: 'page', after_page: Number( v ) } ) } opts={ [ [ '', __( 'Pick a page', 'bookalia' ) ] ].concat( pages ) } />
						</div>
					</div>
				) }
				<div className="irow">
					<div className="g">
						<label className="il" htmlFor="fo-fail_page" style={ { fontWeight: 600, display: 'block' } }>
							{ __( 'Page when a payment fails', 'bookalia' ) }
						</label>
						<div className="ihelp">{ __( 'For online payments that are not finished. None keeps the normal message.', 'bookalia' ) }</div>
					</div>
					<div style={ { flex: '1 1 220px' } }>
						<Select id="fo-fail_page" full value={ String( form.fail_page || '' ) } onChange={ ( v ) => save( { fail_page: Number( v ) || 0 } ) } opts={ [ [ '', __( 'None', 'bookalia' ) ] ].concat( pages ) } />
					</div>
				</div>
			</div>
		</Fragment>
	);
}
