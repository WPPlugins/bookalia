/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, General, Formats: phone country code, date and time format, and how prices look.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError, Select } from '../parts';
import { formatMoney } from '../../prefs';
import { useSection, Row, SaveBar, Seg } from './section';

// A sample date in a PHP date format, made in the browser for the preview.
const SAMPLE = new Date( 2026, 2, 28, 14, 30 );
const two = ( n ) => String( n ).padStart( 2, '0' );
const sampleDate = ( fmt ) => {
	const month = SAMPLE.toLocaleDateString( ( ( window.bookaliaAdmin && window.bookaliaAdmin.lang ) || document.documentElement.lang ) || 'en', { month: 'long' } );
	const map = { d: two( 28 ), j: '28', m: two( 3 ), n: '3', Y: '2026', y: '26', F: month };
	return fmt.replace( /[djmnYyF]/g, ( c ) => map[ c ] );
};

export default function Formats( { flash } ) {
	const s = useSection( 'formats', __( 'Formats saved', 'bookalia' ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	const f = s.form;
	const marks = { comma: ',', dot: '.', space: ' ', apostrophe: "'", none: '' };
	const symbol = ( ( window.bookaliaAdmin && window.bookaliaAdmin.prefs && window.bookaliaAdmin.prefs.money ) || {} ).symbol || '$';
	const sample = formatMoney( 123456, { symbol, position: f.symbol_place, cents: f.cents, thousands: marks[ f.thousands ], decimal: f.decimal === 'comma' ? ',' : '.' } );
	const sampleRound = formatMoney( 4500, { symbol, position: f.symbol_place, cents: f.cents, thousands: marks[ f.thousands ], decimal: f.decimal === 'comma' ? ',' : '.' } );
	const dates = [ [ 'wp', __( 'Same as WordPress', 'bookalia' ) ] ].concat(
		[ 'j F Y', 'F j, Y', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'Y-m-d' ].map( ( d ) => [ d, sampleDate( d ) ] )
	);

	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Phone', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row id="fm-phone" label={ __( 'Default country code', 'bookalia' ) } help={ __( 'Picked first for new phone numbers on the website form and in the admin.', 'bookalia' ) } error={ s.errors.phone_code }>
					<input id="fm-phone" className="tin" type="text" inputMode="tel" value={ f.phone_code } onChange={ ( e ) => s.set( { phone_code: e.target.value.replace( /[^\d+]/g, '' ).slice( 0, 5 ) } ) } placeholder="+61" style={ { width: 110 } } />
				</Row>
			</div>

			<h3 className="ihead">{ __( 'Dates and times', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row id="fm-date" label={ __( 'Date format', 'bookalia' ) } help={ __( 'Used in emails, invoices and the admin.', 'bookalia' ) }>
					<Select id="fm-date" full value={ f.date_format } onChange={ ( v ) => s.set( { date_format: v } ) } opts={ dates } />
				</Row>
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'Time format', 'bookalia' ) }</div>
					</div>
					<Seg
						label={ __( 'Time format', 'bookalia' ) }
						value={ f.time_format }
						onChange={ ( v ) => s.set( { time_format: v } ) }
						opts={ [
							[ 'wp', __( 'Same as WordPress', 'bookalia' ) ],
							[ 'g:i a', __( '2:30 pm', 'bookalia' ) ],
							[ 'H:i', '14:30' ],
						] }
					/>
				</div>
			</div>

			<h3 className="ihead">{ __( 'Prices', 'bookalia' ) }</h3>
			<div className="ilist">
				<Row id="fm-symbol" label={ __( 'Currency symbol', 'bookalia' ) }>
					<Select
						id="fm-symbol"
						full
						value={ f.symbol_place }
						onChange={ ( v ) => s.set( { symbol_place: v } ) }
						opts={ [
							[ 'auto', __( 'Usual for the currency', 'bookalia' ) ],
							[ 'before', sprintf( /* translators: %s: currency symbol. */ __( 'Before, no space (%s10)', 'bookalia' ), symbol ) ],
							[ 'before_space', sprintf( /* translators: %s: currency symbol. */ __( 'Before, with a space (%s 10)', 'bookalia' ), symbol ) ],
							[ 'after', sprintf( /* translators: %s: currency symbol. */ __( 'After, no space (10%s)', 'bookalia' ), symbol ) ],
							[ 'after_space', sprintf( /* translators: %s: currency symbol. */ __( 'After, with a space (10 %s)', 'bookalia' ), symbol ) ],
						] }
					/>
				</Row>
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'Cents', 'bookalia' ) }</div>
						<div className="ihelp">{ __( 'Currencies without cents, like the yen, never show them.', 'bookalia' ) }</div>
					</div>
					<Seg
						label={ __( 'Cents', 'bookalia' ) }
						value={ f.cents }
						onChange={ ( v ) => s.set( { cents: v } ) }
						opts={ [
							[ 'when_needed', __( 'Only when needed', 'bookalia' ) ],
							[ 'always', __( 'Always', 'bookalia' ) ],
						] }
					/>
				</div>
				<Row id="fm-thousands" label={ __( 'Thousands mark', 'bookalia' ) }>
					<Select
						id="fm-thousands"
						full
						value={ f.thousands }
						onChange={ ( v ) => s.set( { thousands: v } ) }
						opts={ [
							[ 'comma', __( 'Comma (1,000)', 'bookalia' ) ],
							[ 'dot', __( 'Dot (1.000)', 'bookalia' ) ],
							[ 'space', __( 'Space (1 000)', 'bookalia' ) ],
							[ 'apostrophe', __( "Apostrophe (1'000)", 'bookalia' ) ],
							[ 'none', __( 'None (1000)', 'bookalia' ) ],
						] }
					/>
				</Row>
				<Row id="fm-decimal" label={ __( 'Decimal mark', 'bookalia' ) } error={ s.errors.decimal }>
					<Seg
						label={ __( 'Decimal mark', 'bookalia' ) }
						value={ f.decimal }
						onChange={ ( v ) => s.set( { decimal: v } ) }
						opts={ [
							[ 'dot', __( 'Dot (9.50)', 'bookalia' ) ],
							[ 'comma', __( 'Comma (9,50)', 'bookalia' ) ],
						] }
					/>
				</Row>
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'Preview', 'bookalia' ) }</div>
					</div>
					<b aria-live="polite" dir="ltr">
						{ sample } · { sampleRound }
					</b>
				</div>
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form || s.errors.phone_code } onSave={ () => s.save( flash ) } />
		</Fragment>
	);
}
