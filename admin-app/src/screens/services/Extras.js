/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Service extras: the table with an On switch, and the Add or Edit extra drawer.
 * Only shown while the Service extras module is on.
 */
import { createElement, useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import api from '../../api';
import Drawer, { Section } from '../../shell/Drawer';
import Empty from '../Empty';
import { ChipPick, currencyLabel, Field, Foot, fmtDur, money, Select, Stepper, toCents, useSetup } from './parts';
import { term } from '../../term';
import { rowOpen, Many } from '../../table';

const timeText = ( m ) => ( m ? '+' + fmtDur( m ) : __( 'No extra time', 'bookalia' ) );

export default function Extras( { stamp, openDrawer, flash } ) {
	const setup = useSetup( stamp );
	const [ items, setItems ] = useState( null );
	const [ services, setServices ] = useState( [] );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		Promise.all( [ api( 'extras' ), api( 'services' ) ] )
			.then( ( [ x, s ] ) => {
				setItems( x.items );
				setServices( s.items );
			} )
			.catch( ( e ) => setError( e.status === 404 ? sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras is off. Turn it on in Features.', 'bookalia' ), term( 'service', 'singular', true ) ) : e.message ) );
	}, [ stamp ] );

	if ( error ) {
		return <Empty title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras', 'bookalia' ), term( 'service', 'singular', true ) ) } help={ error } />;
	}
	if ( ! items ) {
		return <p className="muted">{ __( 'Loading extras…', 'bookalia' ) }</p>;
	}
	if ( ! items.length ) {
		return <Empty title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras', 'bookalia' ), term( 'service', 'singular', true ) ) } help={ __( 'Add your first extra with the Add extra button.', 'bookalia' ) } />;
	}

	const names = {};
	services.forEach( ( v ) => ( names[ v.id ] = v.name ) );
	const withText = ( x ) => (
		<Many
			items={ x.service_ids.map( ( id ) => names[ id ] ) }
			all={ !! services.length && x.service_ids.length >= services.length }
			allText={ sprintf( /* translators: %s: business word, like service or client. */ __( 'All %s', 'bookalia' ), term( 'service', 'plural' ) ) }
			emptyText={ sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s yet', 'bookalia' ), term( 'service', 'plural' ) ) }
		/>
	);
	const toggle = ( x ) => {
		const status = x.status === 'active' ? 'inactive' : 'active';
		setItems( items.map( ( y ) => ( y.id === x.id ? Object.assign( {}, y, { status } ) : y ) ) );
		api( 'extras/' + x.id, { method: 'PUT', data: { status } } ).catch( ( e ) => {
			setItems( items );
			flash( e.message );
		} );
	};

	return (
		<div className="tbox glass">
			<table className="tbl">
				<thead>
					<tr>
						<th>{ __( 'Extra', 'bookalia' ) }</th>
						<th className="c2">{ __( 'Adds time', 'bookalia' ) }</th>
						<th>{ __( 'Can be added to', 'bookalia' ) }</th>
						<th className="c3">{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Max per %s', 'bookalia' ), term( 'booking' ) ) }</th>
						<th className="c3">{ __( 'Sold this month', 'bookalia' ) }</th>
						<th className="num">{ __( 'Price', 'bookalia' ) }</th>
						<th className="tact">{ __( 'On', 'bookalia' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ items.map( ( x ) => {
						const on = x.status === 'active';
						return (
							<tr { ...rowOpen( () => openDrawer( 'extras', x ), { key: x.id } ) }>
								<td className="lead">
									<button
										type="button"
										onClick={ () => openDrawer( 'extras', x ) }
										aria-label={ sprintf( /* translators: %s: extra name. */ __( 'Edit %s', 'bookalia' ), x.name ) }
										style={ { border: 0, background: 'none', padding: 0, font: 'inherit', fontWeight: 700, color: 'inherit', cursor: 'pointer', textAlign: 'start', minHeight: 40 } }
									>
										{ x.name }
									</button>
									{ !! x.description && (
										<div className="muted clip" style={ { fontSize: 13, '--clip': '320px' } } title={ x.description }>
											{ x.description }
										</div>
									) }
								</td>
								<td className="c2 nw">{ timeText( x.duration_min ) }</td>
								<td>{ withText( x ) }</td>
								<td className="c3">{ x.max_qty }</td>
								<td className="c3">{ x.sold_month }</td>
								<td className="num">
									{ money( x.price_cents, setup ) }
									<div className="sub s2" style={ { fontWeight: 500 } }>
										{ timeText( x.duration_min ) }
									</div>
								</td>
								<td className="tact">
									<button
										type="button"
										className={ 'sw' + ( on ? ' on' : '' ) }
										onClick={ () => toggle( x ) }
										aria-pressed={ on }
										aria-label={ sprintf( on ? /* translators: %s: extra name. */ __( 'Turn %s off', 'bookalia' ) : /* translators: %s: extra name. */ __( 'Turn %s on', 'bookalia' ), x.name ) }
									></button>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
		</div>
	);
}

export function ExtraDrawer( { item, close, done, flash } ) {
	const setup = useSetup( 0 );
	const isEdit = !! ( item && item.id );
	const [ services, setServices ] = useState( [] );
	const [ F, setF ] = useState( () => {
		const mins = isEdit ? item.duration_min : 0;
		const hours = mins >= 60 && mins % 60 === 0;
		return {
			name: isEdit ? item.name : '',
			dur: hours ? mins / 60 : mins,
			unit: hours ? 1 : 0,
			price: isEdit ? item.price : '',
			min: isEdit ? item.min_qty : 0,
			max: isEdit ? item.max_qty : 1,
			desc: isEdit ? item.description : '',
			svcs: isEdit ? item.service_ids.slice() : [],
		};
	} );
	const [ tried, setTried ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const set = ( p ) => {
		setServerError( '' );
		setF( Object.assign( {}, F, p ) );
	};

	useEffect( () => {
		api( 'services' )
			.then( ( d ) => setServices( d.items ) )
			.catch( () => {} );
	}, [] );

	const pr = toCents( F.price, setup );
	const minutes = F.unit ? F.dur * 60 : F.dur;
	let error = '';
	if ( ! String( F.name ).trim() ) {
		error = __( 'Give the extra a name', 'bookalia' );
	} else if ( isNaN( pr ) ) {
		error = __( 'Set the price, or 0', 'bookalia' );
	} else if ( F.max < F.min ) {
		error = __( 'The most must be at least the least', 'bookalia' );
	} else if ( services.length && ! F.svcs.length ) {
		error = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s', 'bookalia' ), term( 'service' ) );
	}

	const nm = String( F.name ).trim();
	const unitText = F.unit ? __( 'hours', 'bookalia' ) : __( 'min', 'bookalia' );
	const note = [ isNaN( pr ) ? money( 0, setup ).replace( /0/, '?' ) : money( pr, setup ) ]
		.concat( F.dur ? [ '+' + F.dur + ' ' + unitText ] : [] )
		.concat( [ sprintf( /* translators: 1: number, 2: business word, like service or services. */ __( '%1$d %2$s', 'bookalia' ), F.svcs.length, term( 'service', 1 === Number( F.svcs.length ) ? 'singular' : 'plural' ) ) ] )
		.join( ' · ' );

	const save = () => {
		if ( error ) {
			setTried( true );
			return;
		}
		setBusy( true );
		api( isEdit ? 'extras/' + item.id : 'extras', {
			method: isEdit ? 'PUT' : 'POST',
			data: { name: nm, description: String( F.desc ).trim(), price: F.price, duration_min: minutes, min_qty: F.min, max_qty: F.max, service_ids: F.svcs },
		} )
			.then( ( x ) => {
				flash( isEdit ? sprintf( /* translators: %s: extra name. */ __( 'Saved %s', 'bookalia' ), x.name ) : sprintf( /* translators: %s: extra name. */ __( '%s added', 'bookalia' ), x.name ) );
				done( 'extras' );
			} )
			.catch( ( e ) => {
				setBusy( false );
				setServerError( e.message );
			} );
	};

	return (
		<Drawer
			title={ isEdit ? sprintf( /* translators: %s: business word, like service or client. */ __( 'Edit %s extra', 'bookalia' ), term( 'service' ) ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'Add %s extra', 'bookalia' ), term( 'service' ) ) }
			onClose={ close }
			footer={
				<Foot
					summary={ nm || __( 'New extra', 'bookalia' ) }
					note={ note }
					error={ ( tried && error ) || serverError }
					onClose={ close }
					onSave={ save }
					busy={ busy }
					saveLabel={ isEdit ? __( 'Save changes', 'bookalia' ) : __( 'Save extra', 'bookalia' ) }
				/>
			}
		>
			<Section n={ 1 } title={ __( 'Extra details', 'bookalia' ) }>
				<Field id="ex-name" label={ __( 'Extra name', 'bookalia' ) }>
					<input id="ex-name" className="tin" type="text" placeholder={ __( 'e.g. Hot towel wrap', 'bookalia' ) } value={ F.name } onChange={ ( e ) => set( { name: e.target.value } ) } autoComplete="off" />
				</Field>
				<div className="row2">
					<Stepper
						id="ex-dur"
						label={ __( 'Adds time', 'bookalia' ) }
						value={ F.dur }
						step={ F.unit ? 1 : 5 }
						min={ 0 }
						max={ F.unit ? 10 : 600 }
						unit={ unitText }
						help={ F.dur ? '' : sprintf( /* translators: %s: business word, like service or client. */ __( '0 hides the time on the %s form', 'bookalia' ), term( 'booking' ) ) }
						onChange={ ( n ) => set( { dur: Math.max( 0, n ) } ) }
					/>
					<Select
						id="ex-unit"
						label={ __( 'Unit', 'bookalia' ) }
						value={ F.unit }
						options={ [
							[ 0, __( 'Minutes', 'bookalia' ) ],
							[ 1, __( 'Hours', 'bookalia' ) ],
						] }
						onChange={ ( v ) => set( { unit: parseInt( v, 10 ) } ) }
					/>
					<Field id="ex-price" label={ currencyLabel( __( 'Price', 'bookalia' ), setup ) }>
						<input id="ex-price" className="tin" type="number" placeholder="15" value={ F.price } onChange={ ( e ) => set( { price: e.target.value } ) } autoComplete="off" min="0" />
					</Field>
				</div>
				<div className="row2">
					<Stepper id="ex-min" label={ __( 'Least they can add', 'bookalia' ) } value={ F.min } min={ 0 } max={ 20 } unit={ __( 'min', 'bookalia' ) } onChange={ ( n ) => set( { min: Math.max( 0, Math.min( 20, n ) ) } ) } />
					<Stepper
						id="ex-max"
						label={ __( 'Most they can add', 'bookalia' ) }
						value={ F.max }
						min={ 1 }
						max={ 20 }
						unit={ __( 'max', 'bookalia' ) }
						help={ F.max === 1 ? __( '1 hides the amount picker', 'bookalia' ) : '' }
						onChange={ ( n ) => set( { max: Math.max( 1, Math.min( 20, n ) ) } ) }
					/>
				</div>
				<Field id="ex-desc" label={ __( 'Description', 'bookalia' ) }>
					<textarea id="ex-desc" className="tin ta" rows="3" placeholder={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Shown under the extra on the %s form', 'bookalia' ), term( 'booking' ) ) } value={ F.desc } onChange={ ( e ) => set( { desc: e.target.value } ) }></textarea>
				</Field>
			</Section>
			<Section n={ 2 } title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s it can be added to', 'bookalia' ), term( 'service', 'plural', true ) ) }>
				<ChipPick label={ term( 'service', 'plural', true ) } all={ services.map( ( v ) => ( { v: v.id, label: v.name } ) ) } sel={ F.svcs } onChange={ ( a ) => set( { svcs: a } ) } empty={ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'No %1$s yet. Add them on the %2$s page.', 'bookalia' ), term( 'service', 'plural' ), term( 'service', 'plural', true ) ) } />
			</Section>
			{ applyFilters( 'bookalia.admin.extraForm', null, { item: isEdit ? item : null, form: F, setup } ) }
		</Drawer>
	);
}

Extras.ownsToolbar = true;
