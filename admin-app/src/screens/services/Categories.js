/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Service categories: main categories with their subcategories (drag or arrows to move), and the Add or Edit category drawer.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../../api';
import { Icon } from '../../icons';
import { tileFor } from '../../screens';
import Drawer from '../../shell/Drawer';
import Empty from '../Empty';
import { showCategory } from './Services';
import { Field, Foot, Select, Toggles } from './parts';
import { byIds, catTree, flatTree } from './tree';
import { term } from '../../term';
import { rowOpen } from '../../table';

const COLORS = [
	[ '#5B4BF5', __( 'Violet', 'bookalia' ) ],
	[ '#E0457B', __( 'Rose', 'bookalia' ) ],
	[ '#2563EB', __( 'Blue', 'bookalia' ) ],
	[ '#A16207', __( 'Amber', 'bookalia' ) ],
	[ '#0E7C86', __( 'Teal', 'bookalia' ) ],
	[ '#16A34A', __( 'Green', 'bookalia' ) ],
	[ '#DC2626', __( 'Red', 'bookalia' ) ],
	[ '#35344F', __( 'Slate', 'bookalia' ) ],
];

const subCount = ( n ) => sprintf( /* translators: %d: how many subcategories. */ _n( '%d subcategory', '%d subcategories', n, 'bookalia' ), n );
const svcCount = ( n ) => sprintf( /* translators: 1: number, 2: business word, like service or services. */ __( '%1$d %2$s', 'bookalia' ), n, term( 'service', 1 === Number( n ) ? 'singular' : 'plural' ) );

export default function Categories( { stamp, openDrawer, flash, go } ) {
	const [ items, setItems ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ dragId, setDragId ] = useState( 0 );
	const [ overId, setOverId ] = useState( 0 );

	useEffect( () => {
		api( 'categories' )
			.then( ( d ) => setItems( flatTree( d.items ) ) )
			.catch( ( e ) => setError( e.message ) );
	}, [ stamp ] );

	if ( error ) {
		return <Empty title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s categories', 'bookalia' ), term( 'service', 'singular', true ) ) } help={ error } />;
	}
	if ( ! items ) {
		return <p className="muted">{ __( 'Loading categories…', 'bookalia' ) }</p>;
	}
	if ( ! items.length ) {
		return <Empty title={ sprintf( /* translators: %s: business word, like service or client. */ __( '%s categories', 'bookalia' ), term( 'service', 'singular', true ) ) } help={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a category with the Add category button, or from the Add %s form.', 'bookalia' ), term( 'service' ) ) } />;
	}

	const byId = byIds( items );
	const tree = catTree( items );
	// The parent a row is moved within: 0 for main categories.
	const groupOf = ( c ) => ( c.parent_id && byId[ c.parent_id ] ? c.parent_id : 0 );
	const siblings = ( c ) => ( groupOf( c ) ? tree.find( ( n ) => n.cat.id === groupOf( c ) ).children : tree.map( ( n ) => n.cat ) );

	const save = ( list ) => {
		const before = items;
		setItems( list );
		api( 'categories/reorder', { method: 'POST', data: { ids: list.map( ( c ) => c.id ) } } )
			.then( ( d ) => setItems( flatTree( d.items ) ) )
			.catch( ( e ) => {
				setItems( before );
				flash( e.message );
			} );
	};
	// Move a category to a new place among its siblings, then save the whole order.
	const moveTo = ( c, target ) => {
		const sibs = siblings( c ).slice();
		const from = sibs.findIndex( ( x ) => x.id === c.id );
		if ( from < 0 || target < 0 || target >= sibs.length || target === from ) {
			return;
		}
		sibs.splice( from, 1 );
		sibs.splice( target, 0, c );
		const order = sibs.map( ( x ) => x.id );
		const rank = ( x ) => ( groupOf( x ) === groupOf( c ) ? order.indexOf( x.id ) : -1 );
		let mains = tree.map( ( n ) => n.cat );
		if ( ! groupOf( c ) ) {
			mains = mains.slice().sort( ( a, b ) => rank( a ) - rank( b ) );
		}
		const list = [];
		mains.forEach( ( m ) => {
			list.push( m );
			let kids = tree.find( ( n ) => n.cat.id === m.id ).children.slice();
			if ( groupOf( c ) === m.id ) {
				kids = kids.sort( ( a, b ) => rank( a ) - rank( b ) );
			}
			kids.forEach( ( k ) => list.push( k ) );
		} );
		save( list );
	};
	const remove = ( c ) => {
		if ( c.service_count ) {
			flash(
				sprintf(
					/* translators: 1: category name, 2: how many services. */
					_n( '%1$s still has %2$d service. Move it to another category first.', '%1$s still has %2$d services. Move them to another category first.', c.service_count, 'bookalia' ),
					c.name,
					c.service_count
				)
			);
			return;
		}
		api( 'categories/' + c.id, { method: 'DELETE' } )
			.then( () => {
				setItems( flatTree( items.filter( ( x ) => x.id !== c.id ).map( ( x ) => ( x.parent_id === c.id ? Object.assign( {}, x, { parent_id: 0 } ) : x ) ) ) );
				flash( c.child_count ? sprintf( /* translators: %s: category name. */ __( '%s deleted. Its subcategories are now main categories.', 'bookalia' ), c.name ) : sprintf( /* translators: %s: category name. */ __( '%s deleted', 'bookalia' ), c.name ) );
			} )
			.catch( ( e ) => flash( e.message ) );
	};

	const row = ( c ) => {
		const sibs = siblings( c );
		const i = sibs.findIndex( ( x ) => x.id === c.id );
		const sub = !! groupOf( c );
		const total = sub ? c.service_count : c.service_count + items.filter( ( x ) => x.parent_id === c.id ).reduce( ( n, x ) => n + x.service_count, 0 );
		const same = ( x ) => x && groupOf( x ) === groupOf( c );
		return (
			<div
				className={ 'lcard' + ( sub ? ' sub' : '' ) + ( overId === c.id && dragId && dragId !== c.id ? ' over' : '' ) }
				key={ c.id }
				data-cat={ c.id }
				tabIndex={ 0 }
				data-open="1"
				onClick={ rowOpen( () => openDrawer( 'categories', c ) ).onClick }
				onKeyDown={ rowOpen( () => openDrawer( 'categories', c ) ).onKeyDown }
				draggable="true"
				onDragStart={ ( e ) => {
					e.stopPropagation();
					setDragId( c.id );
					if ( e.dataTransfer ) {
						e.dataTransfer.effectAllowed = 'move';
						e.dataTransfer.setData( 'text/plain', String( c.id ) );
					}
				} }
				onDragOver={ ( e ) => {
					if ( dragId && same( byId[ dragId ] ) ) {
						e.preventDefault();
						setOverId( c.id );
					}
				} }
				onDragLeave={ () => setOverId( 0 ) }
				onDrop={ ( e ) => {
					e.preventDefault();
					const moved = byId[ dragId ];
					setDragId( 0 );
					setOverId( 0 );
					if ( same( moved ) && moved.id !== c.id ) {
						moveTo( moved, i );
					}
				} }
				onDragEnd={ () => {
					setDragId( 0 );
					setOverId( 0 );
				} }
			>
				<span className="grip" aria-hidden="true">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
						<circle cx="9" cy="6" r="1.6"></circle>
						<circle cx="15" cy="6" r="1.6"></circle>
						<circle cx="9" cy="12" r="1.6"></circle>
						<circle cx="15" cy="12" r="1.6"></circle>
						<circle cx="9" cy="18" r="1.6"></circle>
						<circle cx="15" cy="18" r="1.6"></circle>
					</svg>
				</span>
				<span className="tile" style={ tileFor( c.color ) }>
					<Icon d="folder" size={ 16 } width={ 2.1 } />
				</span>
				<div className="g">
					<b style={ { display: 'block' } }>{ c.name }</b>
					<span className="muted" style={ { fontSize: 13 } }>
						{ svcCount( total ) + ( ! sub && c.child_count ? ' · ' + subCount( c.child_count ) : '' ) + ( c.description ? ' · ' + c.description : '' ) }
					</span>
				</div>
				<span className={ c.show_online ? 'pill p-done' : 'pill p-mute' }>{ c.show_online ? __( 'Shown online', 'bookalia' ) : __( 'Hidden online', 'bookalia' ) }</span>
				<button type="button" className="arw" onClick={ () => moveTo( c, i - 1 ) } disabled={ i === 0 } aria-label={ sprintf( /* translators: %s: category name. */ __( 'Move %s up', 'bookalia' ), c.name ) }>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
						<path d="M6 15l6-6 6 6"></path>
					</svg>
				</button>
				<button type="button" className="arw" onClick={ () => moveTo( c, i + 1 ) } disabled={ i === sibs.length - 1 } aria-label={ sprintf( /* translators: %s: category name. */ __( 'Move %s down', 'bookalia' ), c.name ) }>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
						<path d="M6 9l6 6 6-6"></path>
					</svg>
				</button>
				<button
					type="button"
					className="btn sm"
					onClick={ () => {
						showCategory( c.id );
						go( 'services' );
					} }
				>
					{ sprintf( /* translators: %s: business word, like service or client. */ __( 'See %s', 'bookalia' ), term( 'service', 'plural' ) ) }
				</button>
				{ ! sub && (
					<button type="button" className="btn sm" onClick={ () => openDrawer( 'categories', { parent_id: c.id } ) } aria-label={ sprintf( /* translators: %s: category name. */ __( 'Add a subcategory to %s', 'bookalia' ), c.name ) }>
						{ __( 'Add subcategory', 'bookalia' ) }
					</button>
				) }
				<button type="button" className="btn sm" onClick={ () => openDrawer( 'categories', c ) }>
					{ __( 'Edit', 'bookalia' ) }
				</button>
				<button type="button" className="arw" onClick={ () => remove( c ) } aria-label={ sprintf( /* translators: %s: category name. */ __( 'Delete %s', 'bookalia' ), c.name ) }>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
						<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"></path>
					</svg>
				</button>
			</div>
		);
	};

	return (
		<Fragment>
			<section className="card glass" style={ { padding: 6 } }>
				<div className="ilist cattree" style={ { background: 'transparent', boxShadow: 'none' } }>
					{ tree.map( ( n ) => (
						<Fragment key={ n.cat.id }>
							{ row( n.cat ) }
							{ n.children.map( row ) }
						</Fragment>
					) ) }
				</div>
			</section>
			<p className="muted" style={ { margin: '0 6px', fontSize: 13 } }>
				{ sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'The order here is the order %1$s see on the %2$s page. Drag a category or use the arrows to move it. Subcategories move within their main category.', 'bookalia' ), term( 'customer', 'plural' ), term( 'booking' ) ) }
			</p>
		</Fragment>
	);
}

export function CategoryDrawer( { item, close, done, flash } ) {
	const isEdit = !! ( item && item.id );
	const [ F, setF ] = useState( () => ( {
		name: isEdit ? item.name : '',
		color: isEdit ? item.color : '#0E7C86',
		desc: isEdit ? item.description : '',
		online: isEdit ? item.show_online : true,
		parent: isEdit ? item.parent_id || 0 : ( item && item.parent_id ) || 0,
	} ) );
	const [ mains, setMains ] = useState( [] );
	useEffect( () => {
		api( 'categories' )
			.then( ( d ) => setMains( catTree( d.items ).map( ( n ) => n.cat ).filter( ( c ) => ! isEdit || c.id !== item.id ) ) )
			.catch( () => setMains( [] ) );
	}, [] );
	const hasKids = isEdit && item.child_count > 0;
	const [ tried, setTried ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const set = ( p ) => {
		setServerError( '' );
		setF( Object.assign( {}, F, p ) );
	};
	const nm = String( F.name ).trim();
	const error = nm ? '' : __( 'Add a category name', 'bookalia' );

	const save = () => {
		if ( error ) {
			setTried( true );
			return;
		}
		setBusy( true );
		api( isEdit ? 'categories/' + item.id : 'categories', {
			method: isEdit ? 'PUT' : 'POST',
			data: { name: nm, color: F.color, description: String( F.desc ).trim(), show_online: F.online, parent_id: hasKids ? 0 : F.parent },
		} )
			.then( ( c ) => {
				flash( ( isEdit ? __( 'Saved', 'bookalia' ) : __( 'Added', 'bookalia' ) ) + ' ' + c.name );
				done();
			} )
			.catch( ( e ) => {
				setBusy( false );
				setServerError( e.message );
			} );
	};

	return (
		<Drawer
			title={ isEdit ? __( 'Edit category', 'bookalia' ) : ( F.parent && __( 'Add a subcategory', 'bookalia' ) ) || __( 'Add a category', 'bookalia' ) }
			onClose={ close }
			footer={
				<Foot
					summary={ nm || __( 'New category', 'bookalia' ) }
					note={ isEdit ? sprintf( /* translators: %s: how many services, like 4 services. */ __( '%s in it', 'bookalia' ), svcCount( item.service_count ) ) : sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Add %1$s to it from the Add %2$s form', 'bookalia' ), term( 'service', 'plural' ), term( 'service' ) ) }
					error={ ( tried && error ) || serverError }
					onClose={ close }
					onSave={ save }
					busy={ busy }
					saveLabel={ isEdit ? __( 'Save changes', 'bookalia' ) : __( 'Add category', 'bookalia' ) }
				/>
			}
		>
			<div className="dsec">
				<Field id="ct-name" label={ __( 'Category name', 'bookalia' ) }>
					<input id="ct-name" className="tin" type="text" placeholder={ __( 'e.g. Body treatments', 'bookalia' ) } value={ F.name } onChange={ ( e ) => set( { name: e.target.value } ) } autoComplete="off" />
				</Field>
				{ hasKids ? (
					<p className="muted" style={ { margin: 0, fontSize: 13 } }>
						{ __( 'This is a main category with subcategories. Move them out first to put it under another category.', 'bookalia' ) }
					</p>
				) : (
					<Select
						id="ct-parent"
						label={ __( 'Main category', 'bookalia' ) }
						value={ F.parent }
						options={ [ [ 0, __( 'None, this is a main category', 'bookalia' ) ] ].concat( mains.map( ( c ) => [ c.id, c.name ] ) ) }
						onChange={ ( v ) => set( { parent: parseInt( v, 10 ) || 0 } ) }
					/>
				) }
				<div>
					<div className="flab">{ __( 'Colour', 'bookalia' ) }</div>
					<div className="pick">
						{ COLORS.map( ( c ) => (
							<button
								type="button"
								key={ c[ 0 ] }
								onClick={ () => set( { color: c[ 0 ] } ) }
								aria-pressed={ F.color === c[ 0 ] }
								aria-label={ sprintf( /* translators: %s: colour name. */ __( 'Use %s', 'bookalia' ), c[ 1 ] ) }
								style={ {
									width: 40,
									height: 40,
									borderRadius: '50%',
									cursor: 'pointer',
									background: c[ 0 ],
									border: '3px solid var(--glass2)',
									boxShadow: '0 0 0 ' + ( F.color === c[ 0 ] ? '2px var(--ink)' : '1px var(--line)' ),
								} }
							></button>
						) ) }
					</div>
				</div>
				<Field id="ct-desc" label={ __( 'Description', 'bookalia' ) }>
					<textarea id="ct-desc" className="tin ta" rows="3" placeholder={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Shown under the category on the %s page', 'bookalia' ), term( 'booking' ) ) } value={ F.desc } onChange={ ( e ) => set( { desc: e.target.value } ) }></textarea>
				</Field>
				<Toggles items={ [ { label: sprintf( /* translators: %s: business word, like service or client. */ __( 'Show on the %s page', 'bookalia' ), term( 'booking' ) ), help: sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Off hides every %1$s in it from %2$s', 'bookalia' ), term( 'service' ), term( 'customer', 'plural' ) ), on: F.online, toggle: () => set( { online: ! F.online } ) } ] } />
			</div>
		</Drawer>
	);
}

Categories.ownsToolbar = true;
