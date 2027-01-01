/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings, Advanced, Lists and downloads: rows per page and the CSV separator.
 */
import { createElement, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Loading, LoadError, Select } from '../parts';
import { useSection, Row, SaveBar, Seg } from './section';
import { term } from '../../term';

export default function Lists( { flash } ) {
	const s = useSection( 'lists', __( 'Lists and downloads saved', 'bookalia' ) );
	if ( ! s.form ) {
		return s.saved.error ? <LoadError message={ s.saved.error } retry={ s.saved.reload } /> : <Loading />;
	}
	return (
		<Fragment>
			<div className="ilist">
				<Row id="ls-per" label={ __( 'Rows per page', 'bookalia' ) } help={ sprintf( /* translators: 1: business word for bookings, 2: business word for customer. */ __( 'How many rows the %1$s and %2$s lists show at first.', 'bookalia' ), term( 'booking', 'plural' ), term( 'customer' ) ) }>
					<Select id="ls-per" full value={ String( s.form.per_page ) } onChange={ ( v ) => s.set( { per_page: v } ) } opts={ [ '10', '20', '25', '50', '100' ].map( ( n ) => [ n, n ] ) } />
				</Row>
				<div className="irow">
					<div className="g">
						<div className="il">{ __( 'CSV separator', 'bookalia' ) }</div>
						<div className="ihelp">{ __( 'Used in every CSV download. Pick semicolon if your spreadsheet app puts everything in one column.', 'bookalia' ) }</div>
					</div>
					<Seg
						label={ __( 'CSV separator', 'bookalia' ) }
						value={ s.form.csv_separator }
						onChange={ ( v ) => s.set( { csv_separator: v } ) }
						opts={ [
							[ 'comma', __( 'Comma', 'bookalia' ) ],
							[ 'semicolon', __( 'Semicolon', 'bookalia' ) ],
							[ 'tab', __( 'Tab', 'bookalia' ) ],
						] }
					/>
				</div>
			</div>
			<SaveBar busy={ s.busy } error={ s.errors.form } onSave={ () => s.save( flash ) } />
		</Fragment>
	);
}
