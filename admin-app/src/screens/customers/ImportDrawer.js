/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Import customers in 4 steps: choose the file, match the columns, options,
 * then check and import. The file stays private on the server and is deleted
 * after the import or when this drawer closes.
 */
import {
	createElement,
	Fragment,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../../api';
import Drawer, { Section } from '../../shell/Drawer';
import { initials } from '../../screens';
import {
	Seg,
	Select,
	SwitchRow,
	avStyle,
	downloadFile,
	uploadFile,
	fileFormats,
} from './ui';
import { term } from '../../term';

const boot = () => window.bookaliaAdmin || {};

const STATUS = {
	new: [ __( 'New', 'bookalia' ), 'pill p-done' ],
	update: [ __( 'Update', 'bookalia' ), 'pill p-conf' ],
	skip: [ __( 'Skip', 'bookalia' ), 'pill p-mute' ],
	problem: [ __( 'Problem', 'bookalia' ), 'pill p-canc' ],
};

export default function ImportDrawer( { groups, flash, onClose, onDone } ) {
	const formats = fileFormats();
	// File types by name, like "CSV". The template comes in the last one.
	const types = formats.map( ( f ) => f[ 1 ] ).reverse().join( ', ' );
	const templateType = formats[ formats.length - 1 ][ 1 ];
	/* translators: %s: file types, like "CSV". */
	const chooseText = sprintf( __( 'Choose a file (%s)', 'bookalia' ), types );
	const [ file, setFile ] = useState( null );
	const [ map, setMap ] = useState( [] );
	const [ dup, setDup ] = useState( 'update' );
	const [ group, setGroup ] = useState( 'keep' );
	const [ welcome, setWelcome ] = useState( false );
	const [ consent, setConsent ] = useState( false );
	const [ check, setCheck ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const token = useRef( '' );

	// Delete the private file when the drawer closes without importing.
	useEffect(
		() => () => {
			if ( token.current ) {
				api( 'customers/import/' + token.current, {
					method: 'DELETE',
				} ).catch( () => {} );
			}
		},
		[]
	);

	useEffect( () => {
		if ( ! file ) {
			return undefined;
		}
		let live = true;
		api( 'customers/import/' + file.token + '/preview', {
			method: 'POST',
			data: { map, dup },
		} )
			.then( ( json ) => {
				if ( live ) {
					setErr( '' );
					setCheck( json );
				}
			} )
			.catch( ( e ) => live && setErr( e.message ) );
		return () => {
			live = false;
		};
	}, [ file, map, dup ] );

	const onFile = ( e ) => {
		const picked = e.target.files && e.target.files[ 0 ];
		e.target.value = '';
		if ( ! picked ) {
			return;
		}
		setBusy( true );
		setErr( '' );
		uploadFile(
			String( boot().restUrl || '' ) + 'customers/import',
			picked
		)
			.then( ( json ) => {
				if ( token.current ) {
					api( 'customers/import/' + token.current, {
						method: 'DELETE',
					} ).catch( () => {} );
				}
				token.current = json.token;
				setCheck( null );
				setMap( json.map );
				setFile( json );
			} )
			.catch( ( x ) => setErr( x.message ) )
			.then( () => setBusy( false ) );
	};

	const template = () =>
		downloadFile( 'customers/import/template', { format: formats[ formats.length - 1 ][ 0 ] } )
			.then( ( d ) =>
				flash(
					sprintf(
						/* translators: %s: file name. */ __(
							'Saved %s with the right columns. Fill it in and import it here.',
							'bookalia'
						),
						d.name
					)
				)
			)
			.catch( ( x ) => flash( x.message ) );

	const counts = check
		? check.counts
		: { new: 0, update: 0, skip: 0, problem: 0 };
	const mapErr = check ? check.map_error : '';
	const n = counts.new + counts.update;

	const save = () => {
		if ( ! file ) {
			flash( __( 'Pick a file first', 'bookalia' ) );
			return;
		}
		if ( mapErr ) {
			flash( mapErr );
			return;
		}
		if ( ! n ) {
			flash(
				__(
					'Nothing to import. Check the rows with problems.',
					'bookalia'
				)
			);
			return;
		}
		setBusy( true );
		api( 'customers/import/' + file.token + '/run', {
			method: 'POST',
			data: { map, dup, group, welcome, consent },
		} )
			.then( ( json ) => {
				token.current = '';
				flash( json.duplicates > 0 ? json.message + ' ' + sprintf( /* translators: %d: number of groups. */ _n( 'We found %d possible duplicate. Review and merge it.', 'We found %d possible duplicates. Review and merge them.', json.duplicates, 'bookalia' ), json.duplicates ) : json.message );
				onDone( json );
			} )
			.catch( ( x ) => {
				setBusy( false );
				setErr( x.message );
			} );
	};

	let note = __( 'Pick a file to see a preview', 'bookalia' );
	if ( err || mapErr ) {
		note = err || mapErr;
	} else if ( file ) {
		note = sprintf(
			/* translators: 1: new customers, 2: customers to update. */ __(
				'%1$d new, %2$d updated. Rows with problems are left out.',
				'bookalia'
			),
			counts.new,
			counts.update
		);
	}

	return (
		<Drawer
			title={ sprintf( /* translators: %s: business word, like service or client. */ __( 'Import %s', 'bookalia' ), term( 'customer', 'plural' ) ) }
			help={ sprintf( /* translators: %s: file types, like "CSV". */ __( 'From a file (%s)', 'bookalia' ), types ) }
			wide
			onClose={ onClose }
			footer={
				<Fragment>
					<div className="sum">
						<b style={ { display: 'block' } }>
							{ file
								? file.name
								: __( 'No file yet', 'bookalia' ) }
						</b>
						<span
							className={ err || mapErr ? 'err' : 'muted' }
							style={ { fontSize: 13 } }
							role={ err || mapErr ? 'alert' : undefined }
						>
							{ note }
						</span>
					</div>
					<button type="button" className="btn" onClick={ onClose }>
						{ __( 'Cancel', 'bookalia' ) }
					</button>
					<button
						type="button"
						className="btn dk"
						onClick={ save }
						disabled={ busy }
					>
						{ file
							? sprintf(
									/* translators: 1: number, 2: business word, like customer or customers. */ __(
										'Import %1$d %2$s',
										'bookalia'
									),
									n,
									term( 'customer', 1 === n ? 'singular' : 'plural' )
								)
							: __( 'Import', 'bookalia' ) }
					</button>
				</Fragment>
			}
		>
			<Section n={ 1 } title={ __( 'Choose your file', 'bookalia' ) }>
				<label className="dropz">
					<input
						type="file"
						accept={ formats.map( ( f ) => '.' + f[ 0 ] ).join( ',' ) }
						className="vh"
						onChange={ onFile }
						aria-label={ chooseText }
					/>
					<b>
						{ file
							? file.name
							: chooseText }
					</b>
					<span className="muted" style={ { fontSize: 13 } }>
						{ busy &&
							! file &&
							__( 'Reading the file…', 'bookalia' ) }
						{ ! busy &&
							! file &&
							sprintf(
								/* translators: %s: file types, like "CSV". */ __(
									'Tap here to pick a file (%s). The most is 5 MB.',
									'bookalia'
								),
								types
							) }
						{ file &&
							sprintf(
								/* translators: %d: number of rows. */ __(
									'%d rows found. Choose another file to replace it.',
									'bookalia'
								),
								file.rows
							) }
					</span>
				</label>
				<div
					style={ {
						display: 'flex',
						gap: 8,
						flexWrap: 'wrap',
						alignItems: 'center',
					} }
				>
					<button
						type="button"
						className="btn sm"
						onClick={ template }
					>
						{ sprintf( /* translators: %s: file type, like "CSV". */ __( 'Download the %s template', 'bookalia' ), templateType ) }
					</button>
					<span className="muted" style={ { fontSize: 12 } }>
						{ __(
							'Columns: First name, Last name, Email, Mobile, Birthday, Group, Note',
							'bookalia'
						) }
					</span>
				</div>
			</Section>

			{ file && (
				<Fragment>
					<Section
						n={ 2 }
						title={ __( 'Match the columns', 'bookalia' ) }
					>
						<p
							className="muted"
							style={ { margin: 0, fontSize: 13 } }
						>
							{ __(
								'We matched them for you. Change any that look wrong.',
								'bookalia'
							) }
						</p>
						<div className="ilist">
							{ file.columns.map( ( col, k ) => (
								<div className="irow" key={ k }>
									<div className="g">
										<div
											className="il"
											style={ { fontWeight: 600 } }
										>
											{ col.head }
										</div>
										<div className="ihelp">
											{ sprintf(
												/* translators: %s: a value from the file. */ __(
													'For example: %s',
													'bookalia'
												),
												col.sample ||
													__( 'empty', 'bookalia' )
											) }
										</div>
									</div>
									<Select
										value={ map[ k ] || 'skip' }
										options={ file.fields.map( ( o ) => [
											o.v,
											o.label,
										] ) }
										onChange={ ( v ) => {
											const m = map.slice();
											m[ k ] = v;
											setMap( m );
										} }
										label={ sprintf(
											/* translators: %s: column name. */ __(
												'Bookalia field for %s',
												'bookalia'
											),
											col.head
										) }
										full={ false }
									/>
								</div>
							) ) }
						</div>
						{ mapErr && <span className="err">{ mapErr }</span> }
					</Section>

					<Section n={ 3 } title={ __( 'Options', 'bookalia' ) }>
						<div>
							<div className="flab" style={ { marginBottom: 8 } }>
								{ sprintf( /* translators: %s: business word, like customer. */ __( 'If someone is already a %s (same email or mobile)', 'bookalia' ), term( 'customer' ) ) }
							</div>
							<Seg
								value={ dup }
								options={ [
									[
										'update',
										sprintf(
											/* translators: %s: business word for customer. */ __(
												'Merge into that %s',
												'bookalia'
											),
											term( 'customer' )
										),
									],
									[ 'skip', __( 'Skip them', 'bookalia' ) ],
								] }
								onChange={ setDup }
								label={ sprintf( /* translators: %s: business word, like customer. */ __( 'If someone is already a %s', 'bookalia' ), term( 'customer' ) ) }
							/>
						</div>
						<div className="row2">
							<div className="field">
								<label htmlFor="imp-group">
									{ sprintf( /* translators: %s: business word, like service or client. */ __( '%s group', 'bookalia' ), term( 'customer', 'singular', true ) ) }
								</label>
								<Select
									id="imp-group"
									value={ group }
									options={ [
										[
											'keep',
											__(
												'Use the Group column',
												'bookalia'
											),
										],
										[ 'none', __( 'None', 'bookalia' ) ],
									].concat(
										groups.map( ( g ) => [
											String( g.id ),
											g.name,
										] )
									) }
									onChange={ setGroup }
								/>
							</div>
						</div>
						<div className="ilist">
							<SwitchRow
								label={ sprintf( /* translators: %s: business word, like customers. */ __( 'Send a welcome email to new %s', 'bookalia' ), term( 'customer', 'plural' ) ) }
								help={ __(
									'With a link to set up their portal login',
									'bookalia'
								) }
								on={ welcome }
								onChange={ setWelcome }
							/>
							<SwitchRow
								label={ __(
									'They agreed to get offers',
									'bookalia'
								) }
								help={ __(
									'Only turn on if you have their permission',
									'bookalia'
								) }
								on={ consent }
								onChange={ setConsent }
							/>
						</div>
					</Section>

					<Section
						n={ 4 }
						title={ __( 'Check before you import', 'bookalia' ) }
					>
						<div className="pick">
							<span className="pill p-done">
								{ sprintf(
									/* translators: %d: number of rows. */ __(
										'%d new',
										'bookalia'
									),
									counts.new
								) }
							</span>
							<span className="pill p-conf">
								{ sprintf(
									/* translators: %d: number of rows. */ __(
										'%d to update',
										'bookalia'
									),
									counts.update
								) }
							</span>
							<span className="pill p-mute">
								{ sprintf(
									/* translators: %d: number of rows. */ __(
										'%d skipped',
										'bookalia'
									),
									counts.skip
								) }
							</span>
							<span className="pill p-canc">
								{ sprintf(
									/* translators: %d: number of rows. */ __(
										'%d with problems',
										'bookalia'
									),
									counts.problem
								) }
							</span>
						</div>
						<div className="ilist">
							{ ( check ? check.preview : [] ).map( ( r ) => (
								<div className="lcard" key={ r.line }>
									<span
										className="av"
										style={ avStyle( r.name || '?' ) }
									>
										{ initials( r.name || '?' ) }
									</span>
									<div className="g">
										<b style={ { display: 'block' } }>
											{ r.name ||
												__( '(no name)', 'bookalia' ) }
										</b>
										<span
											className="muted"
											style={ {
												fontSize: 13,
												overflowWrap: 'anywhere',
											} }
										>
											{ r.sub }
										</span>
									</div>
									<span className={ STATUS[ r.status ][ 1 ] }>
										{ STATUS[ r.status ][ 0 ] }
									</span>
								</div>
							) ) }
						</div>
					</Section>
				</Fragment>
			) }
		</Drawer>
	);
}
