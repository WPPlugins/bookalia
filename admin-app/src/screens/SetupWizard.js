/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * First-run setup (design wz): business details are required, hours, services,
 * payment and the look can wait. It shows on Bookalia's own pages only, and Skip for now
 * always works. Add-ons can add steps.
 * Picking a business type sets up settings only. Demo data is a separate choice that says
 * what it adds first, and Settings, Look removes it again.
 */
import { createElement, Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import api from '../api';
import { useLoad, Select, Switch, Loading, LoadError } from './parts';
import { DAYS, toRows } from './locationHours';
import { PhotoField } from './services/Services';
import { ColorPick, setLook, shades } from '../look';
import { term, setTerms } from '../term';
import { TypePicker, TypePreview, ApplyResult } from './Industry';
import { DemoPlan } from '../setup/DemoCard';
import Guide from '../setup/Guide';
import { isInstalled } from '../app/install';
import { SetupLanguage } from './Language';
import { can } from '../access';

// The built-in steps, in order. Add-ons add steps with the
// bookalia.admin.setupSteps filter: [ { id, after, render( props ), nextLabel, guide } ].
const BASE_STEPS = [ 'language', 'type', 'start', 'business', 'hours', 'rules', 'services', 'payment', 'features', 'look', 'done' ];

/**
 * The steps in order, with the ones add-ons give placed after the step they name.
 *
 * @param {Object[]} extras Steps from bookalia.admin.setupSteps.
 * @return {string[]} Step ids.
 */
export function stepOrder( extras ) {
	const ids = BASE_STEPS.slice();
	( extras || [] ).forEach( ( x ) => {
		if ( ! x || ! x.id || ids.includes( x.id ) ) {
			return;
		}
		const at = ids.indexOf( x.after || 'look' );
		ids.splice( at < 0 ? ids.length - 1 : at + 1, 0, x.id );
	} );
	return ids;
}
const TIMES = () => {
	const out = [];
	for ( let h = 5; h <= 23; h++ ) {
		[ '00', '30' ].forEach( ( m ) => {
			const v = String( h ).padStart( 2, '0' ) + ':' + m;
			out.push( [ v, v ] );
		} );
	}
	return out;
};
const emailOk = ( v ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( String( v || '' ) );

export default function SetupWizard( { onClose, flash, go, boot } ) {
	const saved = useLoad( 'settings/general' );
	const choices = useLoad( 'settings/general/choices' );
	const savedLook = useLoad( 'settings/appearance' );
	const [ look, setLookForm ] = useState( null );
	const [ demo, setDemo ] = useState( false );
	const [ askDemo, setAskDemo ] = useState( false );
	// "Bring my data" from an add-on: business details first, then the import screen.
	const [ importAfter, setImportAfter ] = useState( false );
	// Steps from add-ons, read once so the order does not change while setup is open.
	const [ extras ] = useState( () => {
		const list = applyFilters( 'bookalia.admin.setupSteps', [], boot );
		return Array.isArray( list ) ? list.filter( ( x ) => x && x.id && 'function' === typeof x.render ) : [];
	} );
	// A business type also changes services, so it needs that right.
	const steps = stepOrder( extras ).filter( ( id ) => 'type' !== id || can( 'services', 'edit' ) );
	const STEP_COUNT = steps.length;
	// What Bring my data does: an add-on gives a function that opens its import screen.
	const [ startImport ] = useState( () => applyFilters( 'bookalia.admin.setupImport', null, boot ) );
	const saver = useRef( null );
	// After a language change from an add-on the page reloads and setup goes on where it was.
	const [ step, setStepAt ] = useState( () => {
		try {
			const s = Number( window.sessionStorage.getItem( 'bookaliaSetupStep' ) || 0 );
			window.sessionStorage.removeItem( 'bookaliaSetupStep' );
			return s > 0 && s < STEP_COUNT ? s : 0;
		} catch ( e ) {
			return 0;
		}
	} );
	const setStep = ( n ) => {
		saver.current = null;
		setStepAt( Math.max( 0, Math.min( STEP_COUNT - 1, n ) ) );
	};
	const cur = steps[ step ];
	const extra = extras.find( ( x ) => x.id === cur ) || null;
	const [ biz, setBiz ] = useState( null );
	const [ days, setDays ] = useState( [ true, true, true, true, true, false, false ] );
	const [ open, setOpen ] = useState( '09:00' );
	const [ close, setClose ] = useState( '17:00' );
	// One break on every open day, like lunch. Off until the owner turns it on.
	const [ brk, setBrk ] = useState( { on: false, start: '12:00', end: '13:00' } );
	const savedRules = useLoad( 'settings/booking-rules' );
	const [ rules, setRules ] = useState( null );
	const notes = useLoad( 'notifications' );
	const login = useLoad( 'settings/customer-login' );
	const [ feats, setFeats ] = useState( null );
	const [ svcs, setSvcs ] = useState( [ { name: '', dur: '60', price: '' } ] );
	const [ shop, setShop ] = useState( true );
	// Opened again later: hours and payment show what is saved, and are saved only when changed.
	const again = ! boot.setupNeeded;
	const [ touched, setTouched ] = useState( {} );
	const touch = ( key, fn ) => ( v ) => {
		setTouched( ( old ) => Object.assign( {}, old, { [ key ]: true } ) );
		fn( v );
	};
	const myShifts = useLoad( again ? 'my-schedule/shifts' : '' );
	const savedPay = useLoad( again ? 'settings/payments' : '' );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ added, setAdded ] = useState( 0 );
	const presets = useLoad( 'presets' );
	const [ type, setType ] = useState( '' );
	const [ typeOpts, setTypeOpts ] = useState( { words: true } );
	const [ typed, setTyped ] = useState( { id: '', words: 0, result: null, undo: false } );

	useEffect( () => {
		if ( saved.data && ! biz ) {
			setBiz( saved.data );
		}
	}, [ saved.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		const first = myShifts.data && myShifts.data.custom_hours && ! touched.hours && myShifts.data.days.find( ( d ) => d.on );
		if ( first ) {
			setDays( myShifts.data.days.map( ( d ) => !! d.on ) );
			setOpen( first.start );
			setClose( first.end );
			if ( first.breaks && first.breaks[ 0 ] ) {
				setBrk( { on: true, start: first.breaks[ 0 ].start, end: first.breaks[ 0 ].end } );
			}
		}
	}, [ myShifts.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		if ( savedPay.data && ! touched.payment ) {
			setShop( !! savedPay.data.shop );
		}
	}, [ savedPay.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		if ( savedLook.data && ! look ) {
			setLookForm( savedLook.data );
		}
	}, [ savedLook.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		if ( savedRules.data && ! rules ) {
			const r = savedRules.data;
			setRules( { earliest_min: String( r.earliest_min ), latest_days: String( r.latest_days ), cancel_hours: String( r.cancel_hours ) } );
		}
	}, [ savedRules.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		if ( notes.data && login.data && ! feats ) {
			const remind = ( notes.data.items || [] ).find( ( x ) => 'remind' === x.key );
			const tpl = remind && remind.templates ? remind.templates.customer : null;
			setFeats( {
				tpl,
				reminders: !! ( tpl && tpl.on ),
				accounts: !! login.data.auto_account,
				gcal: !! ( boot && boot.modules && boot.modules.google_calendar && boot.modules.google_calendar.on ),
				gcalSaved: !! ( boot && boot.modules && boot.modules.google_calendar && boot.modules.google_calendar.on ),
			} );
		}
	}, [ notes.data, login.data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const set = ( patch ) => setBiz( Object.assign( {}, biz, patch ) );
	const setRow = ( i, patch ) => setSvcs( svcs.map( ( r, j ) => ( i === j ? Object.assign( {}, r, patch ) : r ) ) );
	const finish = ( message ) => {
		api( 'setup/done', { method: 'POST' } ).catch( () => {} );
		onClose();
		flash( message );
		// New words show in the menu after a reload.
		if ( typed.words ) {
			window.setTimeout( () => window.location.reload(), 900 );
		}
	};

	const check = () => {
		if ( 'business' === cur && ( ! String( biz.business_name || '' ).trim() || ! emailOk( biz.email ) || ! String( biz.address || '' ).trim() ) ) {
			return __( 'Add your business name, a valid email and your address', 'bookalia' );
		}
		if ( 'hours' === cur && ! days.some( Boolean ) ) {
			return __( 'Pick at least one open day', 'bookalia' );
		}
		if ( 'hours' === cur && close <= open ) {
			return __( 'Closing time must be after opening time', 'bookalia' );
		}
		if ( 'hours' === cur && brk.on && ( brk.end <= brk.start || brk.start <= open || brk.end >= close ) ) {
			return __( 'The break must start and end inside your opening hours', 'bookalia' );
		}
		return '';
	};

	const saveServices = async () => {
		const rows = svcs.filter( ( r ) => r.name.trim() );
		if ( ! rows.length ) {
			return;
		}
		const cats = await api( 'categories', { query: { per_page: 1 } } );
		const first = cats.items && cats.items[ 0 ];
		const cat = first ? first.id : ( await api( 'categories', { method: 'POST', data: { name: term( 'service', 'plural', true ) } } ) ).id;
		for ( const r of rows ) {
			await api( 'services', {
				method: 'POST',
				data: {
					name: r.name.trim(),
					duration_min: parseInt( r.dur, 10 ) || 60,
					price: r.price || 0,
					category_id: cat,
				},
			} );
			// Saved ones leave the list, so trying again after a problem does not add them twice.
			setSvcs( ( list ) => list.filter( ( x ) => x !== r ) );
			setAdded( ( n ) => n + 1 );
		}
		setSvcs( [ { name: '', dur: '60', price: '' } ] );
	};

	// Each step saves when it is left, so Skip for now keeps what was already filled in.
	const saveStep = async () => {
		if ( extra ) {
			if ( saver.current ) {
				await saver.current();
			}
			return;
		}
		if ( 'type' === cur && type && type !== typed.id ) {
			const res = await api( 'presets/apply', { method: 'POST', data: { id: type, words: typeOpts.words } } );
			setTerms( res.terms );
			setTyped( { id: type, words: typed.words + res.added.words, result: res.added, undo: res.undo } );
			// The hours step starts from the hours that fit this type.
			const picked = presets.data && presets.data.items.find( ( p ) => p.id === type );
			if ( picked && picked.hours ) {
				setDays( picked.hours.days.split( '' ).map( ( d ) => '1' === d ) );
				setOpen( picked.hours.open );
				setClose( picked.hours.close );
				setTouched( ( old ) => Object.assign( {}, old, { hours: true } ) );
			}
		}
		if ( 'business' === cur ) {
			const { business_name: name, email, phone, address, timezone, currency } = biz;
			await api( 'settings/general', { method: 'PUT', data: { business_name: name, email, phone, address, timezone, currency } } );
		}
		if ( 'hours' === cur && ( ! again || touched.hours ) ) {
			const week = days.map( ( on ) => ( { open: on, start: open, end: close } ) );
			await api( 'business-location', { method: 'PUT', data: { hours: toRows( week ) } } );
			// The owner works the opening hours, so times are free for booking straight away.
			const shifts = await api( 'my-schedule/shifts' );
			await api( 'my-schedule/shifts', {
				method: 'PUT',
				data: Object.assign( {}, shifts, {
					custom_hours: true,
					days: week.map( ( d, i ) => ( { weekday: i, on: d.open, start: d.start, end: d.end, breaks: d.open && brk.on ? [ { start: brk.start, end: brk.end } ] : [] } ) ),
				} ),
			} );
		}
		if ( 'rules' === cur && rules ) {
			await api( 'settings/booking-rules', {
				method: 'PUT',
				data: { earliest_min: parseInt( rules.earliest_min, 10 ), latest_days: parseInt( rules.latest_days, 10 ), cancel_hours: parseInt( rules.cancel_hours, 10 ) },
			} );
		}
		if ( 'features' === cur && feats ) {
			const jobs = [ api( 'settings/customer-login', { method: 'PUT', data: { auto_account: feats.accounts } } ) ];
			if ( feats.tpl && !! feats.tpl.on !== feats.reminders ) {
				jobs.push( api( 'notifications/remind/customer', { method: 'PUT', data: Object.assign( {}, feats.tpl, { on: feats.reminders } ) } ) );
			}
			if ( feats.gcal !== feats.gcalSaved ) {
				jobs.push( api( 'modules/google_calendar', { method: 'PUT', data: { on: feats.gcal } } ) );
			}
			await Promise.all( jobs );
			// What is saved now, for when the owner comes back to this step.
			setFeats( ( old ) => Object.assign( {}, old, { tpl: old.tpl && Object.assign( {}, old.tpl, { on: feats.reminders } ), gcalSaved: feats.gcal } ) );
		}
		if ( 'services' === cur ) {
			await saveServices();
		}
		if ( 'payment' === cur && ( ! again || touched.payment ) ) {
			await api( 'settings/payments', { method: 'PUT', data: { shop } } );
		}
		if ( 'look' === cur && look ) {
			const { accent, logo_id: logoId, theme } = look;
			setLook( await api( 'settings/appearance', { method: 'PUT', data: { accent, logo_id: logoId, theme } } ) );
		}
	};

	// Undo the business type: the settings from before come back.
	const undoType = () => {
		setBusy( true );
		api( 'presets/undo', { method: 'POST' } )
			.then( ( json ) => {
				setTerms( json.terms );
				setTyped( { id: '', words: typed.words, result: null, undo: false } );
				setType( '' );
				flash( __( 'Your earlier settings are back', 'bookalia' ) );
			} )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};

	// How to start: step by step goes on, demo data says what it adds and then adds it, Bring my
	// data (only shown when an add-on gives an import screen) goes there, skip closes.
	const pickStart = ( how ) => {
		setErr( '' );
		if ( 'ask-demo' === how || 'back' === how ) {
			setAskDemo( 'ask-demo' === how );
			return;
		}
		if ( 'import' === how ) {
			// The choice is only shown when an add-on gives an import screen.
			if ( 'function' === typeof startImport ) {
				setImportAfter( true );
				setStep( steps.indexOf( 'business' ) );
			}
			return;
		}
		if ( 'steps' === how ) {
			setImportAfter( false );
			setStep( steps.indexOf( 'business' ) );
			return;
		}
		if ( 'skip' === how ) {
			finish( __( 'You can finish setup any time from the Help menu', 'bookalia' ) );
			return;
		}
		setBusy( true );
		api( 'setup/demo', { method: 'POST' } )
			.then( () => finish( __( 'Demo data is in. Change anything later, or remove it in Settings, Look.', 'bookalia' ) ) )
			.catch( ( e ) => {
				setErr( e.message );
				setBusy( false );
			} );
	};

	const next = () => {
		const problem = check();
		setErr( problem );
		if ( problem ) {
			return;
		}
		if ( 'done' === cur ) {
			if ( ! demo ) {
				finish( __( 'Setup done. Welcome to Bookalia.', 'bookalia' ) );
				return;
			}
			setBusy( true );
			api( 'setup/demo', { method: 'POST' } )
				.then( () => finish( __( 'Setup done. Demo data is in. Remove it any time in Settings, Look.', 'bookalia' ) ) )
				.catch( ( e ) => {
					setErr( e.message );
					setBusy( false );
				} );
			return;
		}
		setBusy( true );
		saveStep()
			.then( () => {
				if ( 'business' === cur && importAfter ) {
					// Bring my data: the basics are saved, now the import screen takes over.
					finish( __( 'Your business details are saved. Now bring your data in.', 'bookalia' ) );
					return Promise.resolve( startImport() );
				}
				setStep( step + 1 );
			} )
			.catch( ( e ) => setErr( e.message ) )
			.finally( () => setBusy( false ) );
	};

	let nextLabel = __( 'Continue', 'bookalia' );
	if ( 0 === step ) {
		nextLabel = __( "Let's start", 'bookalia' );
	} else if ( 'business' === cur && importAfter ) {
		nextLabel = __( 'Save and import', 'bookalia' );
	} else if ( 'look' === cur ) {
		nextLabel = __( 'Finish setup', 'bookalia' );
	} else if ( 'done' === cur ) {
		nextLabel = __( 'Go to my dashboard', 'bookalia' );
	} else if ( extra && extra.nextLabel ) {
		nextLabel = extra.nextLabel;
	}
	const zones = ( choices.data && choices.data.timezones ) || ( biz ? [ biz.timezone ] : [] );
	const codes = ( choices.data && choices.data.currencies ) || ( biz ? [ biz.currency ] : [] );
	const toDone = () => {
		finish( __( 'Setup done. Welcome to Bookalia.', 'bookalia' ) );
	};

	return (
		<div className="wz" role="dialog" aria-modal="true" aria-labelledby="wzh">
			<div className="wzbg" aria-hidden="true">
				<span></span>
				<span></span>
				<span></span>
			</div>
			<div className="wzcard">
				<div className="wztop">
					<b style={ { flex: 1 } }>{ __( 'Bookalia setup', 'bookalia' ) }</b>
					<span className="muted" style={ { fontSize: 13 } }>
						{ sprintf( /* translators: 1: step, 2: all steps. */ __( 'Step %1$d of %2$d', 'bookalia' ), step + 1, STEP_COUNT ) }
					</span>
					<button type="button" className="btn sm gh" onClick={ () => finish( __( 'You can finish setup any time from the Help menu', 'bookalia' ) ) }>
						{ __( 'Skip for now', 'bookalia' ) }
					</button>
				</div>
				<div className="wzbar">
					<div style={ { width: Math.round( ( ( step + 1 ) / STEP_COUNT ) * 100 ) + '%' } }></div>
				</div>
				<Guide step={ cur } extra={ extra ? extra.guide : null } />
				<div className="wzp" key={ cur }>
					{ 'language' === cur && (
						<div className="wzhero">
							<div className="wzlogo">
								<svg width="56" height="56" viewBox="12 2 102 116" aria-hidden="true" focusable="false">
									<rect x="20" y="8" width="23" height="104" rx="11.5" fill="#FFFFFF" />
									<path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="#FFFFFF" strokeWidth="23" />
									<path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="#0E0E10" strokeWidth="23" />
								</svg>
							</div>
							<h2 id="wzh" className="h1" style={ { fontSize: 34 } }>
								{ __( 'Welcome to Bookalia', 'bookalia' ) }
							</h2>
							<p className="sub" style={ { fontSize: 16, maxWidth: 460, textAlign: 'center' } }>
								{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Answer a few quick questions and your %s page is ready in about 2 minutes. You can change everything later.', 'bookalia' ), term( 'booking' ) ) }
							</p>
							<SetupLanguage />
							{ applyFilters( 'bookalia.admin.setupWelcome', null ) }
						</div>
					) }
					{ 'type' === cur && (
						<Fragment>
							<h2 id="wzh" className="h2 wzh2">
								{ __( 'What kind of business is it?', 'bookalia' ) }
							</h2>
							<p className="muted" style={ { margin: 0 } }>
								{ __( 'We set up words, rules, the form, messages and hours that fit. No sample data is added. You can skip this and pick later in Settings.', 'bookalia' ) }
							</p>
							{ presets.data && <TypePicker data={ presets.data } value={ type } onPick={ setType } /> }
							{ presets.data && <TypePreview preset={ presets.data.items.find( ( p ) => p.id === type ) } opts={ typeOpts } setOpts={ setTypeOpts } /> }
						</Fragment>
					) }
					{ 'business' === cur && ! biz && ( saved.error ? <LoadError message={ saved.error } retry={ saved.reload } /> : <Loading /> ) }
					{ 'business' === cur && biz && <Business biz={ biz } set={ set } zones={ zones } codes={ codes } /> }
					{ 'start' === cur && <ApplyResult result={ typed.result } busy={ busy } onUndo={ typed.undo ? undoType : null } /> }
					{ 'start' === cur && <Start busy={ busy } onPick={ pickStart } asking={ askDemo } canImport={ 'function' === typeof startImport } /> }
					{ 'hours' === cur && <Hours days={ days } setDays={ touch( 'hours', setDays ) } open={ open } setOpen={ touch( 'hours', setOpen ) } close={ close } setClose={ touch( 'hours', setClose ) } brk={ brk } setBrk={ touch( 'hours', setBrk ) } /> }
					{ 'rules' === cur && <Rules rules={ rules } setRules={ ( patch ) => setRules( Object.assign( {}, rules, patch ) ) } /> }
					{ 'features' === cur && <Features feats={ feats } setFeats={ ( patch ) => setFeats( Object.assign( {}, feats, patch ) ) } /> }
					{ 'services' === cur && <Services svcs={ svcs } setRow={ setRow } setSvcs={ setSvcs } /> }
					{ 'payment' === cur && <Pay shop={ shop } setShop={ touch( 'payment', setShop ) } /> }
					{ 'look' === cur && look && <Look look={ look } setLook={ ( patch ) => setLookForm( Object.assign( {}, look, patch ) ) } name={ biz ? biz.business_name : '' } boot={ boot } flash={ flash } /> }
					{ extra &&
						extra.render( {
							boot,
							flash,
							busy,
							// This step's place. After a reload without it, setup goes on at the next one.
							index: step,
							// The step's own save, run when Continue is pressed. Throw an Error to stay.
							onSave: ( fn ) => {
								saver.current = fn;
							},
							// Go on without saving (Skip).
							next: () => setStep( step + 1 ),
						} ) }
					{ 'done' === cur && (
						<Done
							added={ added }
							demo={ demo }
							setDemo={ setDemo }
							boot={ boot }
							onGo={ ( route ) => {
								toDone();
								go( route );
							} }
						/>
					) }
				</div>
				<div className="wzfoot">
					<button type="button" className="btn" disabled={ 0 === step || busy } onClick={ () => setStep( step - 1 ) }>
						{ __( 'Back', 'bookalia' ) }
					</button>
					<span className="err" role="alert" style={ { flex: 1, textAlign: 'center' } }>
						{ err }
					</span>
					{ 'start' !== cur && (
						<button type="button" className="btn dk" disabled={ busy || ( 'business' === cur && ! biz ) } onClick={ next }>
							{ nextLabel }
						</button>
					) }
				</div>
			</div>
		</div>
	);
}

function Business( { biz, set, zones, codes } ) {
	const field = ( id, label, key, type = 'text' ) => (
		<div className="field" style={ { flex: '1 1 200px' } }>
			<label htmlFor={ id }>{ label }</label>
			<input id={ id } className="tin" type={ type } value={ biz[ key ] || '' } onChange={ ( e ) => set( { [ key ]: e.target.value } ) } autoComplete="off" />
		</div>
	);
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'Tell us about your business', 'bookalia' ) }
			</h2>
			<div className="row2">
				{ field( 'wz-biz', __( 'Business name', 'bookalia' ), 'business_name' ) }
				{ field( 'wz-email', sprintf( /* translators: %s: business word, like service or client. */ __( 'Email for %s', 'bookalia' ), term( 'booking', 'plural' ) ), 'email', 'email' ) }
			</div>
			<div className="row2">
				{ field( 'wz-phone', __( 'Phone', 'bookalia' ), 'phone' ) }
				{ field( 'wz-addr', __( 'Address', 'bookalia' ), 'address' ) }
			</div>
			<div className="row2">
				<div className="field" style={ { flex: '1 1 200px' } }>
					<label htmlFor="wz-tz">{ __( 'Time zone', 'bookalia' ) }</label>
					<Select id="wz-tz" full value={ biz.timezone } onChange={ ( v ) => set( { timezone: v } ) } opts={ zones.map( ( z ) => [ z, z ] ) } />
				</div>
				<div className="field" style={ { flex: '1 1 200px' } }>
					<label htmlFor="wz-cur">{ __( 'Currency', 'bookalia' ) }</label>
					<Select id="wz-cur" full value={ biz.currency } onChange={ ( v ) => set( { currency: v } ) } opts={ codes.map( ( c ) => [ c, c ] ) } />
				</div>
			</div>
		</Fragment>
	);
}

function Hours( { days, setDays, open, setOpen, close, setClose, brk, setBrk } ) {
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'When are you open?', 'bookalia' ) }
			</h2>
			<div className="ilist">
				{ DAYS().map( ( d, i ) => (
					<div key={ d[ 0 ] } className="irow">
						<span className="shday">{ d[ 0 ] }</span>
						<Switch on={ days[ i ] } label={ d[ 0 ] } onClick={ () => setDays( days.map( ( x, j ) => ( i === j ? ! x : x ) ) ) } />
						<span className="muted" style={ { fontSize: 14, flex: 1 } }>
							{ days[ i ] ? sprintf( /* translators: 1: start, 2: end. */ __( '%1$s to %2$s', 'bookalia' ), open, close ) : __( 'Closed', 'bookalia' ) }
							{ days[ i ] && brk.on && (
								<small style={ { display: 'block', fontSize: 12 } }>
									{ sprintf( /* translators: 1: start, 2: end. */ __( 'Break %1$s to %2$s', 'bookalia' ), brk.start, brk.end ) }
								</small>
							) }
						</span>
					</div>
				) ) }
			</div>
			<div className="row2">
				<div className="field" style={ { flex: '1 1 140px' } }>
					<label htmlFor="wz-o">{ __( 'Opens', 'bookalia' ) }</label>
					<Select id="wz-o" full value={ open } onChange={ setOpen } opts={ TIMES() } />
				</div>
				<div className="field" style={ { flex: '1 1 140px' } }>
					<label htmlFor="wz-c">{ __( 'Closes', 'bookalia' ) }</label>
					<Select id="wz-c" full value={ close } onChange={ setClose } opts={ TIMES() } />
				</div>
			</div>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'A break every day', 'bookalia' ) }
						</div>
						<div className="ihelp">{ __( 'Like lunch. Nobody can book in this time.', 'bookalia' ) }</div>
					</div>
					<Switch on={ brk.on } label={ __( 'A break every day', 'bookalia' ) } onClick={ () => setBrk( Object.assign( {}, brk, { on: ! brk.on } ) ) } />
				</div>
			</div>
			{ brk.on && (
				<div className="row2">
					<div className="field" style={ { flex: '1 1 140px' } }>
						<label htmlFor="wz-bs">{ __( 'Break starts', 'bookalia' ) }</label>
						<Select id="wz-bs" full value={ brk.start } onChange={ ( v ) => setBrk( Object.assign( {}, brk, { start: v } ) ) } opts={ TIMES() } />
					</div>
					<div className="field" style={ { flex: '1 1 140px' } }>
						<label htmlFor="wz-be">{ __( 'Break ends', 'bookalia' ) }</label>
						<Select id="wz-be" full value={ brk.end } onChange={ ( v ) => setBrk( Object.assign( {}, brk, { end: v } ) ) } opts={ TIMES() } />
					</div>
				</div>
			) }
		</Fragment>
	);
}

// The three booking rules people trip over most, with plain choices. More in Settings, Booking rules.
const EARLIEST = () => [
	[ '0', __( 'Any time, even right now', 'bookalia' ) ],
	[ '30', __( '30 minutes before', 'bookalia' ) ],
	[ '60', __( '1 hour before', 'bookalia' ) ],
	[ '120', __( '2 hours before', 'bookalia' ) ],
	[ '240', __( '4 hours before', 'bookalia' ) ],
	[ '1440', __( '1 day before', 'bookalia' ) ],
	[ '2880', __( '2 days before', 'bookalia' ) ],
];
const LATEST = () => [ 7, 14, 30, 60, 90, 180, 365 ].map( ( d ) => [ String( d ), sprintf( /* translators: %d: days. */ _n( '%d day ahead', '%d days ahead', d, 'bookalia' ), d ) ] );
const CANCEL = () => [
	[ '0', __( 'Any time before it starts', 'bookalia' ) ],
	[ '2', __( 'Up to 2 hours before', 'bookalia' ) ],
	[ '12', __( 'Up to 12 hours before', 'bookalia' ) ],
	[ '24', __( 'Up to 1 day before', 'bookalia' ) ],
	[ '48', __( 'Up to 2 days before', 'bookalia' ) ],
	[ '72', __( 'Up to 3 days before', 'bookalia' ) ],
];

/**
 * A saved value that is not in the list still shows, as it is.
 *
 * @param {Array[]} list  Choices.
 * @param {string}  value Saved value.
 * @param {string}  label Words for it.
 * @return {Array[]} Choices.
 */
const withSaved = ( list, value, label ) => ( list.some( ( o ) => o[ 0 ] === value ) ? list : list.concat( [ [ value, label ] ] ) );

function Rules( { rules, setRules } ) {
	if ( ! rules ) {
		return <p className="muted">{ __( 'Loading…', 'bookalia' ) }</p>;
	}
	const row = ( id, label, help, key, opts ) => (
		<div className="field" style={ { flex: '1 1 220px' } }>
			<label htmlFor={ id }>{ label }</label>
			<Select id={ id } full value={ rules[ key ] } onChange={ ( v ) => setRules( { [ key ]: v } ) } opts={ opts } />
			<div className="ihelp">{ help }</div>
		</div>
	);
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'When can people book?', 'bookalia' ) }
			</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ __( 'Three rules that matter most. You can change them and more later in Settings, Booking rules.', 'bookalia' ) }
			</p>
			<div className="row2">
				{ row( 'wz-early', __( 'Book at the latest', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'How soon before the start a %s can still be made.', 'bookalia' ), term( 'booking' ) ), 'earliest_min', withSaved( EARLIEST(), rules.earliest_min, sprintf( /* translators: %s: minutes. */ __( '%s minutes before', 'bookalia' ), rules.earliest_min ) ) ) }
				{ row( 'wz-late', __( 'Book up to', 'bookalia' ), __( 'How far ahead people can pick a day.', 'bookalia' ), 'latest_days', withSaved( LATEST(), rules.latest_days, sprintf( /* translators: %s: days. */ __( '%s days ahead', 'bookalia' ), rules.latest_days ) ) ) }
			</div>
			<div className="row2">
				{ row( 'wz-cancel', __( 'Move or cancel', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Until when %s can move or cancel online. After that they call you.', 'bookalia' ), term( 'customer', 'plural' ) ), 'cancel_hours', withSaved( CANCEL(), rules.cancel_hours, sprintf( /* translators: %s: hours. */ __( 'Up to %s hours before', 'bookalia' ), rules.cancel_hours ) ) ) }
			</div>
		</Fragment>
	);
}

// Free features to turn on now.
function Features( { feats, setFeats } ) {
	if ( ! feats ) {
		return <p className="muted">{ __( 'Loading…', 'bookalia' ) }</p>;
	}
	const item = ( key, title, help ) => (
		<div className="irow">
			<div className="g">
				<div className="il" style={ { fontWeight: 600 } }>
					{ title }
				</div>
				<div className="ihelp">{ help }</div>
			</div>
			<Switch on={ !! feats[ key ] } label={ title } onClick={ () => setFeats( { [ key ]: ! feats[ key ] } ) } />
		</div>
	);
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'What do you want to use?', 'bookalia' ) }
			</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ __( 'Turn on what you need now. Everything else is in Settings and Features.', 'bookalia' ) }
			</p>
			<div className="ilist">
				{ feats.tpl &&
					item(
						'reminders',
						__( 'Email reminders', 'bookalia' ),
						sprintf( /* translators: %s: business word, like service or client. */ __( '%s get an email the day before. Fewer people forget to come.', 'bookalia' ), term( 'customer', 'plural', true ) )
					) }
				{ item(
					'accounts',
					sprintf( /* translators: %s: business word, like service or client. */ __( 'Accounts for %s', 'bookalia' ), term( 'customer', 'plural' ) ),
					sprintf( /* translators: %s: business word, like service or client. */ __( 'An account is made with the first %s, so people can see, move and cancel their own.', 'bookalia' ), term( 'booking' ) )
				) }
				{ item( 'gcal', __( 'Google Calendar', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'See your %s in your own Google Calendar. You connect your account after setup.', 'bookalia' ), term( 'booking', 'plural' ) ) ) }
			</div>
		</Fragment>
	);
}

function Services( { svcs, setRow, setSvcs } ) {
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Add your first %s', 'bookalia' ), term( 'service', 'plural' ) ) }
			</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ __( 'You can leave this empty and add them later.', 'bookalia' ) }
			</p>
			<div className="ilist">
				{ svcs.map( ( r, i ) => (
					<div key={ i } className="irow" style={ { alignItems: 'flex-end', flexWrap: 'wrap' } }>
						<div className="field" style={ { flex: '3 1 160px' } }>
							<label htmlFor={ 'wz-s' + i }>{ term( 'service', 'singular', true ) }</label>
							<input id={ 'wz-s' + i } className="tin" type="text" value={ r.name } onChange={ ( e ) => setRow( i, { name: e.target.value } ) } />
						</div>
						<div className="field" style={ { flex: '1 1 80px' } }>
							<label htmlFor={ 'wz-d' + i }>{ __( 'Minutes', 'bookalia' ) }</label>
							<input id={ 'wz-d' + i } className="tin" type="number" min="5" value={ r.dur } onChange={ ( e ) => setRow( i, { dur: e.target.value } ) } />
						</div>
						<div className="field" style={ { flex: '1 1 80px' } }>
							<label htmlFor={ 'wz-p' + i }>{ __( 'Price', 'bookalia' ) }</label>
							<input id={ 'wz-p' + i } className="tin" type="number" min="0" step="any" value={ r.price } onChange={ ( e ) => setRow( i, { price: e.target.value } ) } />
						</div>
					</div>
				) ) }
			</div>
			<div>
				<button type="button" className="btn sm" onClick={ () => setSvcs( svcs.concat( [ { name: '', dur: '60', price: '' } ] ) ) }>
					{ __( '+ Add another', 'bookalia' ) }
				</button>
			</div>
		</Fragment>
	);
}

function Pay( { shop, setShop } ) {
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ sprintf( /* translators: %s: business word, like service or client. */ __( 'How will %s pay?', 'bookalia' ), term( 'customer', 'plural' ) ) }
			</h2>
			<div className="ilist">
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'Pay at the venue', 'bookalia' ) }
						</div>
						<div className="ihelp">{ __( 'Cash or card when they arrive', 'bookalia' ) }</div>
					</div>
					<Switch on={ shop } label={ __( 'Pay at the venue', 'bookalia' ) } onClick={ () => setShop( ! shop ) } />
				</div>
			</div>
			<p className="muted" style={ { margin: 0 } }>
				{ __( 'Stripe and PayPal take full payment online. Add your own account keys in Settings, Payments.', 'bookalia' ) }
			</p>
		</Fragment>
	);
}

function Look( { look, setLook: set, name, boot, flash } ) {
	const accent = look.accent || '#F26B1D';
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'Make it yours', 'bookalia' ) }
			</h2>
			<div>
				<div className="flab" style={ { marginBottom: 8 } }>
					{ __( 'Brand colour', 'bookalia' ) }
				</div>
				<ColorPick value={ accent } onChange={ ( c ) => set( { accent: c } ) } />
			</div>
			<PhotoField
				url={ look.logo_url }
				name={ name }
				boot={ boot }
				flash={ flash }
				label={ __( 'Your logo', 'bookalia' ) }
				help={ __( 'Shown at the top of the menu. A square image works best.', 'bookalia' ) }
				onChange={ ( id, url ) => set( { logo_id: id, logo_url: url } ) }
			/>
			<div>
				<div className="flab" style={ { marginBottom: 8 } }>
					{ __( 'Light or dark', 'bookalia' ) }
				</div>
				<div className="seg" role="group" aria-label={ __( 'Light or dark', 'bookalia' ) }>
					{ [
						[ 'light', __( 'Light', 'bookalia' ) ],
						[ 'dark', __( 'Dark', 'bookalia' ) ],
					].map( ( o ) => (
						<button key={ o[ 0 ] } type="button" className={ 'sb' + ( look.theme === o[ 0 ] ? ' on' : '' ) } aria-pressed={ look.theme === o[ 0 ] } onClick={ () => set( { theme: o[ 0 ] } ) }>
							{ o[ 1 ] }
						</button>
					) ) }
				</div>
			</div>
			<div className="wzprev" aria-hidden="true">
				<div className="wzph" style={ { background: 'linear-gradient(135deg,' + accent + ',' + accent + 'BF)', color: shades( accent ).on } }>
					<b>{ name || __( 'Your business', 'bookalia' ) }</b>
					<span>{ __( 'Book online', 'bookalia' ) }</span>
				</div>
				<div className="wzpb">
					<div className="wzpi">
						<b>{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s', 'bookalia' ), term( 'service' ) ) }</b>
						<span>{ __( '60 min', 'bookalia' ) }</span>
					</div>
					<div className="wzpbtn" style={ { background: accent, color: shades( accent ).on } }>
						{ __( 'Book now', 'bookalia' ) }
					</div>
				</div>
			</div>
		</Fragment>
	);
}

// What's next: a short checklist from the site's own data (GET setup/next-steps). Steps with no
// data to check (reminders, the phone app) are ticked once opened from here.
export function NextSteps( { onGo } ) {
	const list = useLoad( 'setup/next-steps' );
	const items = ( list.data && list.data.items ) || [];
	if ( ! items.length ) {
		return null;
	}
	const installed = isInstalled();
	const left = items.filter( ( s ) => ! s.done && ! ( 'phone_app' === s.id && installed ) ).length;
	const open = ( s ) => {
		const mark = s.manual ? api( 'setup/next-steps/' + s.id, { method: 'POST' } ).catch( () => {} ) : Promise.resolve();
		mark.then( () => onGo( s.go ) );
	};
	return (
		<section className="wznext" aria-labelledby="wznexth">
			<div className="wznexthd">
				<h3 id="wznexth">{ __( "What's next", 'bookalia' ) }</h3>
				<span className="muted">
					{ left ? sprintf( /* translators: %d: steps left. */ _n( '%d step left', '%d steps left', left, 'bookalia' ), left ) : __( 'All done', 'bookalia' ) }
				</span>
			</div>
			<ul className="wznextl">
				{ items.map( ( s ) => {
					const done = s.done || ( 'phone_app' === s.id && installed );
					return (
						<li key={ s.id } className={ 'wznexti' + ( done ? ' on' : '' ) }>
							<span className="wztick" aria-hidden="true">
								{ done && (
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round">
										<path d="M5 12l5 5 9-10"></path>
									</svg>
								) }
							</span>
							<span className="wznextt">
								<b>{ s.title }</b>
								{ s.text && <small>{ s.text }</small> }
								<span className="screen-reader-text">{ done ? __( 'Done', 'bookalia' ) : __( 'Not done yet', 'bookalia' ) }</span>
							</span>
							{ s.go && (
								<button type="button" className="btn" onClick={ () => open( s ) } aria-label={ sprintf( /* translators: %s: step, like Connect Google Calendar. */ __( 'Go to: %s', 'bookalia' ), s.title ) }>
									{ done ? __( 'Open', 'bookalia' ) : __( 'Go', 'bookalia' ) }
								</button>
							) }
						</li>
					);
				} ) }
			</ul>
		</section>
	);
}

function Done( { added, onGo, demo, setDemo } ) {
	const pages = useLoad( 'pages' );
	const sample = useLoad( 'setup/demo' );
	const made = ( ( pages.data && pages.data.items ) || [] ).filter( ( p ) => 'missing' !== p.status );
	const bookPage = made.find( ( p ) => 'book' === p.key && p.url );
	// Many hosts do not send WordPress email. One test now saves "my customers got nothing" later.
	const [ mail, setMail ] = useState( { busy: false, ok: '', err: '' } );
	const testMail = () => {
		setMail( { busy: true, ok: '', err: '' } );
		api( 'settings/emails/test', { method: 'POST' } )
			.then( ( r ) =>
				setMail( {
					busy: false,
					ok: sprintf( /* translators: %s: email address. */ __( 'Sent to %s. Check your inbox, and the spam folder too.', 'bookalia' ), r.to ),
					err: '',
				} )
			)
			// The host's own words are often technical: say it plainly, and where to fix it.
			.catch( () => setMail( { busy: false, ok: '', err: __( 'The test email did not go out. Your web host may block email. Set up how emails are sent, then try again.', 'bookalia' ) } ) );
	};
	return (
		<div className="wzhero">
			<div className="confetti" aria-hidden="true">
				{ [ ...Array( 24 ) ].map( ( x, i ) => (
					<i key={ i } style={ { left: ( ( i * 37 ) % 100 ) + '%', background: [ '#F26B1D', '#E0457B', '#16A34A', '#F59E0B', '#2563EB' ][ i % 5 ], animationDelay: ( i % 8 ) * 0.12 + 's' } }></i>
				) ) }
			</div>
			<div className="wzdone">
				<svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
					<path className="wzck" d="M5 12l5 5 9-10"></path>
				</svg>
			</div>
			<h2 id="wzh" className="h1" style={ { fontSize: 32 } }>
				{ sprintf( /* translators: %s: business word, like service or client. */ __( 'You are ready to take %s', 'bookalia' ), term( 'booking', 'plural' ) ) }
			</h2>
			<p className="sub" style={ { textAlign: 'center' } }>
				{ added
					? sprintf( /* translators: 1: number, 2: business word, like services. */ __( '%1$d %2$s and your hours are saved. Put this shortcode on any page.', 'bookalia' ), added, term( 'service', 1 === added ? 'singular' : 'plural' ) )
					: __( 'Your details are saved. Put this shortcode on any page.', 'bookalia' ) }
			</p>
			<div className="urlbox" style={ { maxWidth: 460, width: '100%' } }>
				<span>[bookalia_form]</span>
				<button type="button" className="btn sm" onClick={ () => onGo( 'pages' ) }>
					{ __( 'See your pages', 'bookalia' ) }
				</button>
			</div>
			<div className="wztry" style={ { maxWidth: 460, width: '100%' } }>
				{ bookPage && (
					<a className="btn dk" href={ bookPage.url } target="_blank" rel="noopener noreferrer">
						{ sprintf( /* translators: %s: business word, like service or client. */ __( 'Try your %s page', 'bookalia' ), term( 'booking' ) ) }
						<span className="screen-reader-text">{ __( '(opens in a new tab)', 'bookalia' ) }</span>
					</a>
				) }
				<button type="button" className="btn" onClick={ testMail } disabled={ mail.busy }>
					{ mail.busy ? __( 'Sending…', 'bookalia' ) : __( 'Send me a test email', 'bookalia' ) }
				</button>
			</div>
			{ ( mail.ok || mail.err ) && (
				<p className={ mail.err ? 'err' : 'muted' } role="status" style={ { margin: 0, maxWidth: 460, textAlign: 'center', fontSize: 13 } }>
					{ mail.ok || mail.err }
				</p>
			) }
			{ mail.err && (
				<button type="button" className="lnk" onClick={ () => onGo( 'settings?s=sending' ) }>
					{ __( 'Open email sending settings', 'bookalia' ) }
				</button>
			) }
			{ made.length > 0 && (
				<div style={ { maxWidth: 460, width: '100%', textAlign: 'center' } }>
					<b>{ sprintf( /* translators: %d: pages. */ _n( 'We made %d page on your site', 'We made %d pages on your site', made.length, 'bookalia' ), made.length ) }</b>
					<p className="muted" style={ { margin: '4px 0 0', fontSize: 13 } }>
						{ made.map( ( p ) => p.title ).join( ', ' ) }
					</p>
				</div>
			) }
			<NextSteps onGo={ onGo } />
			<div className="ilist" style={ { maxWidth: 460, width: '100%', textAlign: 'start' } }>
				<div className="irow">
					<div className="g">
						<div className="il" style={ { fontWeight: 600 } }>
							{ __( 'Add demo data', 'bookalia' ) }
						</div>
						<div className="ihelp">{ sprintf( /* translators: %1$s, %2$s, %3$s: business words, like service or client. */ __( 'Sample %1$s, %2$s and %3$s to try things with. Remove them any time in Settings, Look.', 'bookalia' ), term( 'service', 'plural' ), term( 'customer', 'plural' ), term( 'booking', 'plural' ) ) }</div>
					</div>
					<Switch on={ demo } label={ __( 'Add demo data', 'bookalia' ) } onClick={ () => setDemo( ! demo ) } />
				</div>
				{ demo && sample.data && (
					<div className="irow" style={ { display: 'block' } }>
						<b style={ { display: 'block', marginBottom: 6, fontSize: 14 } }>{ __( 'This adds:', 'bookalia' ) }</b>
						<DemoPlan plan={ sample.data.plan } />
					</div>
				) }
			</div>
		</div>
	);
}

function Start( { busy, onPick, asking, canImport } ) {
	const demo = useLoad( 'setup/demo' );
	if ( asking ) {
		return (
			<Fragment>
				<h2 id="wzh" className="h2 wzh2">
					{ __( 'Add demo data?', 'bookalia' ) }
				</h2>
				<p className="muted" style={ { margin: 0 } }>
					{ __( 'Samples to look around with. Each one is marked, and one button in Settings, Look removes them all. Your own data is never touched.', 'bookalia' ) }
				</p>
				<div className="inset" style={ { padding: '12px 14px' } }>
					<b style={ { display: 'block', marginBottom: 6, fontSize: 14 } }>{ __( 'This adds:', 'bookalia' ) }</b>
					{ demo.data ? <DemoPlan plan={ demo.data.plan } /> : <span className="muted">{ __( 'Loading...', 'bookalia' ) }</span> }
				</div>
				<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
					<button type="button" className="btn" disabled={ busy } onClick={ () => onPick( 'back' ) }>
						{ __( 'Back', 'bookalia' ) }
					</button>
					<button type="button" className="btn dk" disabled={ busy || ! demo.data } onClick={ () => onPick( 'demo' ) }>
						{ busy ? __( 'Adding...', 'bookalia' ) : __( 'Yes, add demo data', 'bookalia' ) }
					</button>
				</div>
			</Fragment>
		);
	}
	const opts = [
		{
			id: 'steps',
			icon: 'M4 6h16M4 12h10M4 18h7',
			title: __( 'Set up step by step', 'bookalia' ),
			text: __( 'Fill in your details now. The guide helps on every step.', 'bookalia' ),
		},
		{
			id: 'ask-demo',
			icon: 'M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z',
			title: __( 'Load demo data', 'bookalia' ),
			text: __( 'Look around with samples first. We show what it adds before it runs.', 'bookalia' ),
		},
		canImport && {
			id: 'import',
			icon: 'M12 4v11M7 10l5 5 5-5M5 20h14',
			title: __( 'Bring my data from another plugin', 'bookalia' ),
			text: sprintf( /* translators: %1$s, %2$s: business words, like services or clients. */ __( 'Move your %1$s, %2$s and more from the tool you use now.', 'bookalia' ), term( 'service', 'plural' ), term( 'customer', 'plural' ) ),
		},
		{
			id: 'skip',
			icon: 'M5 12h14M13 6l6 6-6 6',
			title: __( 'Skip setup', 'bookalia' ),
			text: __( 'Go straight to the dashboard. Finish setup later from Help.', 'bookalia' ),
		},
	].filter( Boolean );
	return (
		<Fragment>
			<h2 id="wzh" className="h2 wzh2">
				{ __( 'How do you want to start?', 'bookalia' ) }
			</h2>
			<p className="muted" style={ { margin: 0 } }>
				{ __( 'You can change everything later.', 'bookalia' ) }
			</p>
			<div className="wzstart">
				{ opts.map( ( o ) => (
					<button key={ o.id } type="button" className={ 'wzopt' + ( 'steps' === o.id ? ' main' : '' ) } disabled={ busy } onClick={ () => onPick( o.id ) }>
						<span className="wzopti" aria-hidden="true">
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
								<path d={ o.icon }></path>
							</svg>
						</span>
						<b>{ o.title }</b>
						<small>{ o.text }</small>
					</button>
				) ) }
			</div>
		</Fragment>
	);
}
