/**
 * The Bookalia language: the first question in setup and a section in Settings,
 * General. Bookalia's words, website parts, emails and new samples use it. The WordPress
 * site language does not change. The page reloads so every screen shows the new words.
 */
import { createElement, Fragment, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import api from '../api';
import { useLoad, Loading, LoadError } from './parts';

const useLanguage = ( flash ) => {
	const langs = useLoad( 'language' );
	const [ pick, setPick ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const value = pick || ( langs.data && langs.data.current ) || 'en_US';
	const save = ( locale ) => {
		setSaving( true );
		api( 'language', { method: 'POST', data: { locale } } )
			.then( () => window.location.reload() )
			.catch( ( e ) => {
				if ( flash ) {
					flash( e.message );
				}
				setSaving( false );
			} );
	};
	return { langs, value, setPick, saving, save };
};

const Options = ( { list } ) =>
	list.map( ( l ) => (
		<option key={ l.locale } value={ l.locale } lang={ l.locale.replace( '_', '-' ) }>
			{ l.name }
		</option>
	) );

/** Setup, first step: picking a language reloads setup in it. */
export function SetupLanguage() {
	const { langs, value, saving, save } = useLanguage();
	if ( ! langs.data ) {
		return null;
	}
	return (
		<div className="field" style={ { width: '100%', maxWidth: 320 } }>
			<label htmlFor="wz-lang">{ __( 'Language', 'bookalia' ) }</label>
			<select id="wz-lang" className="tin" lang={ value.replace( '_', '-' ) } value={ value } disabled={ saving } onChange={ ( e ) => save( e.target.value ) }>
				<Options list={ langs.data.languages } />
			</select>
		</div>
	);
}

/** Settings, General, Language. */
export function LanguageSettings( { flash } ) {
	const { langs, value, setPick, saving, save } = useLanguage( flash );
	if ( ! langs.data ) {
		return langs.error ? <LoadError message={ langs.error } retry={ langs.reload } /> : <Loading />;
	}
	return (
		<Fragment>
			<h3 className="ihead">{ __( 'Language', 'bookalia' ) }</h3>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<label className="il" htmlFor="bd-language">
							{ __( 'Bookalia language', 'bookalia' ) }
						</label>
						<div className="muted" style={ { fontSize: 13 } }>
							{ __( 'For the admin, the website booking form, the portal and emails. Your WordPress site language stays the same.', 'bookalia' ) }
						</div>
					</div>
					<div style={ { flex: '1 1 260px', minWidth: 0, maxWidth: 420 } }>
						<select id="bd-language" className="tin" style={ { width: '100%' } } value={ value } onChange={ ( e ) => setPick( e.target.value ) }>
							<Options list={ langs.data.languages } />
						</select>
					</div>
				</div>
			</div>
			{ value !== langs.data.current && (
				<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
					<button type="button" className="btn dk" onClick={ () => save( value ) } disabled={ saving }>
						{ saving ? __( 'Saving…', 'bookalia' ) : __( 'Use this language', 'bookalia' ) }
					</button>
				</div>
			) }
		</Fragment>
	);
}
