/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The owner's questions on the details step, in their layout: questions with a width (full, half
 * or a third) and rows of 2 to 4 columns. Used by the website form and by the live preview in
 * Customize, Form fields, so both look the same. One column when the form is narrow.
 */
import { createElement } from '@wordpress/element';

/**
 * Turn the saved layout and the questions asked into blocks to draw, in the asked order.
 * A row is drawn where its first asked question is; rows with nothing asked are left out.
 *
 * @param {Array} layout Saved layout: { type: 'field', id } and { type: 'row', id, cols, slots }.
 * @param {Array} fields Questions asked, in order.
 * @return {Array} Blocks: { field } or { row, slots }.
 */
export function layoutBlocks( layout, fields ) {
	const rowOf = {};
	const rows = {};
	( layout || [] ).forEach( ( it ) => {
		if ( it && 'row' === it.type ) {
			rows[ it.id ] = it;
			( it.slots || [] ).forEach( ( s ) =>
				s.forEach( ( id ) => {
					rowOf[ id ] = it.id;
				} )
			);
		}
	} );
	const byId = {};
	fields.forEach( ( f ) => {
		byId[ f.id ] = f;
	} );
	const done = {};
	const out = [];
	fields.forEach( ( f ) => {
		const r = rowOf[ f.id ];
		if ( ! r ) {
			out.push( { field: f } );
			return;
		}
		if ( done[ r ] ) {
			return;
		}
		done[ r ] = true;
		out.push( {
			row: rows[ r ],
			slots: rows[ r ].slots.map( ( s ) =>
				s.map( ( id ) => byId[ id ] ).filter( Boolean )
			),
		} );
	} );
	return out;
}

/**
 * Whether a required question still needs an answer.
 *
 * @param {Object} f Question.
 * @param {*}      v Answer.
 * @return {boolean} True when empty.
 */
export function isEmptyAnswer( f, v ) {
	if ( 'heading' === f.type ) {
		return false;
	}
	if ( 'checkbox' === f.type ) {
		return ! v;
	}
	if ( 'checkboxes' === f.type ) {
		return ! ( Array.isArray( v ) && v.length );
	}
	return ! String( v || '' ).trim();
}

const INPUTS = {
	text: 'text',
	date: 'date',
	time: 'time',
	number: 'number',
	email: 'email',
	phone: 'tel',
};

function Question( { f, w, val, answer, optional, renderInput, idp } ) {
	const id = idp + f.id;
	const label = ( o ) => ( f.option_labels && f.option_labels[ o ] ) || o;
	if ( 'heading' === f.type ) {
		return (
			<div className={ 'bkf-qhead ' + w } data-question={ f.id }>
				<h3>{ f.label }</h3>
				{ f.help && <p className="muted">{ f.help }</p> }
			</div>
		);
	}
	if ( 'checkbox' === f.type ) {
		return (
			<button
				type="button"
				className={ 'bkf-check ' + w }
				aria-pressed={ !! val }
				onClick={ () => answer( ! val ) }
				data-question={ f.id }
			>
				<span className={ 'bkf-ck' + ( val ? ' on' : '' ) }></span>
				<span>
					{ f.label }
					{ f.required ? ' *' : '' }
					{ f.help && (
						<small className="muted" style={ { display: 'block' } }>
							{ f.help }
						</small>
					) }
				</span>
			</button>
		);
	}
	const many = Array.isArray( val ) ? val : [];
	return (
		<div className={ 'bkf-field ' + w } data-question={ f.id }>
			<label htmlFor={ id } id={ id + '-l' }>
				{ f.label }
				{ f.required ? ' *' : ' ' + optional }
			</label>
			{ 'textarea' === f.type && (
				<textarea
					id={ id }
					className="bkf-in"
					rows="2"
					value={ val || '' }
					onChange={ ( e ) => answer( e.target.value ) }
				></textarea>
			) }
			{ INPUTS[ f.type ] && (
				<input
					id={ id }
					className="bkf-in"
					type={ INPUTS[ f.type ] }
					inputMode={ 'number' === f.type ? 'decimal' : undefined }
					autoComplete={
						{ email: 'email', phone: 'tel' }[ f.type ] || undefined
					}
					value={ val || '' }
					onChange={ ( e ) => answer( e.target.value ) }
				/>
			) }
			{ renderInput &&
				renderInput( { field: f, value: val, answer, id } ) }
			{ 'select' === f.type && (
				<div
					className="bkf-chips"
					role="group"
					aria-labelledby={ id + '-l' }
				>
					{ f.options.map( ( o ) => (
						<button
							key={ o }
							type="button"
							className={
								'bkf-chip' + ( val === o ? ' on' : '' )
							}
							aria-pressed={ val === o }
							onClick={ () => answer( o ) }
						>
							{ label( o ) }
						</button>
					) ) }
				</div>
			) }
			{ ( 'radio' === f.type || 'checkboxes' === f.type ) && (
				<div
					className="bkf-opts"
					role={ 'radio' === f.type ? 'radiogroup' : 'group' }
					aria-labelledby={ id + '-l' }
				>
					{ f.options.map( ( o ) => {
						const on =
							'radio' === f.type
								? val === o
								: many.indexOf( o ) > -1;
						return (
							<button
								key={ o }
								type="button"
								className="bkf-check"
								role={
									'radio' === f.type ? 'radio' : undefined
								}
								aria-checked={
									'radio' === f.type ? on : undefined
								}
								aria-pressed={
									'radio' === f.type ? undefined : on
								}
								onClick={ () => {
									if ( 'radio' === f.type ) {
										answer( o );
										return;
									}
									answer(
										on
											? many.filter( ( x ) => x !== o )
											: many.concat( [ o ] )
									);
								} }
							>
								<span
									className={
										'bkf-ck' +
										( 'radio' === f.type ? ' round' : '' ) +
										( on ? ' on' : '' )
									}
								></span>
								<span>{ label( o ) }</span>
							</button>
						);
					} ) }
				</div>
			) }
			{ f.help && <small className="muted">{ f.help }</small> }
		</div>
	);
}

/**
 * The questions in their layout.
 *
 * @param {Object}   props
 * @param {Array}    props.fields      Questions asked, in order.
 * @param {Array}    props.layout      Saved layout.
 * @param {Object}   props.answers     Answers by question id.
 * @param {Function} props.setAnswer   ( id, value ) => void.
 * @param {string}   props.optional    The "(optional)" word.
 * @param {Function} props.renderInput Add-on inputs for their own types.
 * @param {string}   props.idp         Start of each input id.
 */
export default function Questions( {
	fields,
	layout,
	answers,
	setAnswer,
	optional,
	renderInput,
	idp = 'bkf-q-',
} ) {
	const blocks = layoutBlocks( layout, fields );
	if ( ! blocks.length ) {
		return null;
	}
	const one = ( f, w ) => (
		<Question
			key={ f.id }
			f={ f }
			w={ w }
			val={ answers[ f.id ] }
			answer={ ( v ) => setAnswer( f.id, v ) }
			optional={ optional }
			renderInput={ renderInput }
			idp={ idp }
		/>
	);
	return (
		<div className="bkf-qgrid">
			{ blocks.map( ( b ) => {
				if ( ! b.row ) {
					const w = b.field.width;
					return one(
						b.field,
						'bkf-w-' +
							( 'half' === w || 'third' === w ? w : 'full' )
					);
				}
				return (
					<div
						key={ 'row-' + b.row.id }
						className={ 'bkf-qrow c' + b.row.cols }
						data-row={ b.row.id }
					>
						{ b.slots.map( ( s, c ) => (
							<div key={ c } className="bkf-qcol">
								{ s.map( ( f ) => one( f, 'bkf-w-full' ) ) }
							</div>
						) ) }
					</div>
				);
			} ) }
		</div>
	);
}
