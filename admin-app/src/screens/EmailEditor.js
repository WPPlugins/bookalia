/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * The email message editor: WordPress's own editor (TinyMCE) with Visual and Code tabs,
 * so people can format text, add images, links and tables, or write their own HTML.
 * Falls back to a plain text box when the editor is not on the page.
 */
import { createElement, useEffect, useImperativeHandle, useRef, forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const wpEditor = () => window.wp && window.wp.editor && window.wp.editor.initialize ? window.wp.editor : null;
const mce = ( id ) => ( window.tinymce ? window.tinymce.get( id ) : null );

let count = 0;

const EmailEditor = forwardRef( function EmailEditor( { value, onChange, label }, ref ) {
	const id = useRef( 'bk-email-' + ++count ).current;
	const area = useRef( null );
	const last = useRef( value );
	const change = useRef( onChange );
	change.current = onChange;

	useEffect( () => {
		const editor = wpEditor();
		if ( ! editor ) {
			return undefined;
		}
		editor.initialize( id, {
			tinymce: {
				wpautop: false,
				height: 340,
				toolbar1: 'formatselect,bold,italic,underline,forecolor,bullist,numlist,alignleft,aligncenter,alignright,link,unlink,blockquote,hr,undo,redo',
				toolbar2: '',
				valid_elements: '*[*]',
				content_style: 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#15142B;margin:14px}',
				setup: ( ed ) => {
					const push = () => {
						const html = ed.getContent();
						last.current = html;
						change.current( html );
					};
					ed.on( 'change keyup input SetContent ExecCommand', push );
				},
			},
			quicktags: { buttons: 'strong,em,link,ul,ol,li,close' },
			mediaButtons: false,
		} );
		const text = area.current;
		const onText = () => {
			last.current = text.value;
			change.current( text.value );
		};
		text.addEventListener( 'input', onText );
		return () => {
			text.removeEventListener( 'input', onText );
			editor.remove( id );
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	// A new message was picked: put it in the editor.
	useEffect( () => {
		if ( value === last.current ) {
			return;
		}
		last.current = value;
		const ed = mce( id );
		if ( ed && ! ed.isHidden() ) {
			ed.setContent( value || '' );
		}
		if ( area.current ) {
			area.current.value = value || '';
		}
	}, [ value ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useImperativeHandle( ref, () => ( {
		insert: ( text ) => {
			const ed = mce( id );
			if ( ed && ! ed.isHidden() ) {
				ed.focus();
				ed.insertContent( text );
				return;
			}
			const el = area.current;
			if ( ! el ) {
				return;
			}
			const start = el.selectionStart || 0;
			const end = el.selectionEnd || 0;
			el.value = el.value.slice( 0, start ) + text + el.value.slice( end );
			last.current = el.value;
			change.current( el.value );
			el.focus();
			el.setSelectionRange( start + text.length, start + text.length );
		},
	} ) );

	return (
		<div className="bk-mail">
			<label htmlFor={ id } className="vh">
				{ label || __( 'Message', 'bookalia' ) }
			</label>
			<textarea id={ id } ref={ area } className="tin ta" rows="14" defaultValue={ value } onChange={ wpEditor() ? undefined : ( e ) => onChange( e.target.value ) }></textarea>
		</div>
	);
} );

export default EmailEditor;
