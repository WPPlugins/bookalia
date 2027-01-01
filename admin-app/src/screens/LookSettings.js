/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Settings › Look: the admin's brand colour, logo, light or dark, and removing the demo
 * data the setup can add. Removing only deletes rows the demo added.
 */
import { createElement, Fragment, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import api from '../api';
import { useLoad, Loading, LoadError, Switch } from './parts';
import { PhotoField } from './services/Services';
import { ColorPick, setLook } from '../look';
import DemoCard from '../setup/DemoCard';

function Row( { label, help, children } ) {
	return (
		<div className="irow" style={ { flexWrap: 'wrap' } }>
			<div className="g" style={ { flex: '1 1 220px' } }>
				<div className="il">{ label }</div>
				{ help && <div className="ihelp">{ help }</div> }
			</div>
			<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>{ children }</div>
		</div>
	);
}

function DemoData( { flash } ) {
	return <DemoCard flash={ flash } title={ __( 'Demo data', 'bookalia' ) } />;
}

export default function LookSettings( { flash } ) {
	const saved = useLoad( 'settings/appearance' );
	const [ form, setForm ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( saved.data && ! form ) {
			setForm( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps
	if ( ! form ) {
		return saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading />;
	}
	const set = ( patch ) => setForm( Object.assign( {}, form, patch ) );
	const save = () => {
		setBusy( true );
		api( 'settings/appearance', { method: 'PUT', data: { accent: form.accent, logo_id: form.logo_id, theme: form.theme, motion: false !== form.motion } } )
			.then( ( json ) => {
				setForm( json );
				setLook( json );
				flash( __( 'Look saved', 'bookalia' ) );
			} )
			.catch( ( e ) => flash( e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<Fragment>
			<div className="ilist">
				<Row label={ __( 'Brand colour', 'bookalia' ) } help={ __( 'Buttons, links and the menu use it.', 'bookalia' ) }>
					<ColorPick value={ form.accent } onChange={ ( c ) => set( { accent: c } ) } />
				</Row>
				<Row label={ __( 'Light or dark', 'bookalia' ) } help={ __( 'What the admin starts in. Each person can still switch in the top bar.', 'bookalia' ) }>
					<div className="seg" role="group" aria-label={ __( 'Light or dark', 'bookalia' ) }>
						{ [
							[ 'light', __( 'Light', 'bookalia' ) ],
							[ 'dark', __( 'Dark', 'bookalia' ) ],
						].map( ( o ) => (
							<button key={ o[ 0 ] } type="button" className={ 'sb' + ( form.theme === o[ 0 ] ? ' on' : '' ) } aria-pressed={ form.theme === o[ 0 ] } onClick={ () => set( { theme: o[ 0 ] } ) }>
								{ o[ 1 ] }
							</button>
						) ) }
					</div>
				</Row>
				<Row label={ __( 'Smooth motion', 'bookalia' ) } help={ __( 'Soft moves when pages change, buttons are hovered and the menu opens. Turn it off for a calmer screen.', 'bookalia' ) }>
					<Switch on={ false !== form.motion } onClick={ () => set( { motion: false === form.motion } ) } label={ __( 'Smooth motion', 'bookalia' ) } />
				</Row>
			</div>
			<PhotoField
				url={ form.logo_url }
				name={ __( 'Your logo', 'bookalia' ) }
				boot={ window.bookaliaAdmin || {} }
				flash={ flash }
				label={ __( 'Your logo', 'bookalia' ) }
				help={ __( 'Shown at the top of the menu. A square image works best.', 'bookalia' ) }
				onChange={ ( id, url ) => set( { logo_id: id, logo_url: url } ) }
			/>
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
				<button type="button" className="btn dk" onClick={ save } disabled={ busy }>
					{ busy ? __( 'Saving...', 'bookalia' ) : __( 'Save changes', 'bookalia' ) }
				</button>
			</div>
			<DemoData flash={ flash } />
		</Fragment>
	);
}
