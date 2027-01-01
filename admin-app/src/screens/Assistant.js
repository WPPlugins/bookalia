/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * AI assistant (design is.assistant). Free reads only, through WordPress AI (the AI provider set
 * up in WordPress 7.0 and newer, no key here) or with the owner's own key for Claude, Gemini,
 * ChatGPT, Doubao or Grok (the list comes from GET settings/ai, from config/ai-providers.php).
 * An add-on adds change tools on the server, so this screen stays the same.
 */
import { createElement, Fragment, useRef, useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import api from '../api';
import { useLoad, Loading, LoadError } from './parts';
import { Icon } from '../icons';
import { loc } from '../locale';
import AssistantCards, { customerFromLink } from './AssistantCards';

const TIERS = () => [
	[ 'best', __( 'Best answers', 'bookalia' ) ],
	[ 'balanced', __( 'Balanced', 'bookalia' ) ],
	[ 'low', __( 'Lowest cost', 'bookalia' ) ],
];

// One note per provider: where to get a key, who you pay, and where the data goes.
const NOTES = () => ( {
	wordpress: __( 'Uses the AI provider you set up in WordPress (Settings, Connectors). No key needed here. What you ask, and what it looks up to answer you, go to that provider. You pay that provider for what you use.', 'bookalia' ),
	claude: __( 'Get a Claude API key at platform.claude.com. You pay Anthropic for what you use. What you ask, and the bookings and customers it looks up, go to Anthropic to answer you.', 'bookalia' ),
	gemini: __( 'Get a Gemini API key at aistudio.google.com. Google has a free tier with daily limits for Balanced and Lowest cost. Above that, you pay Google. What you ask, and the bookings and customers it looks up, go to Google to answer you. On the free tier, Google may use it to improve its products.', 'bookalia' ),
	doubao: __( 'Get a Doubao API key in the ModelArk console of BytePlus (outside China) or Volcano Engine (China). Pick the same region below, because a key only works in its own region. You pay ByteDance for what you use. What you ask, and the bookings and customers it looks up, go to ByteDance to answer you.', 'bookalia' ),
	grok: __( 'Get a Grok API key at console.x.ai. It is not the same as a Grok or X subscription. You pay xAI for what you use. What you ask, and the bookings and customers it looks up, go to xAI to answer you.', 'bookalia' ),
	openai: __( 'Get an OpenAI API key at platform.openai.com. It is not the same as a ChatGPT subscription. You pay OpenAI for what you use. What you ask, and the bookings and customers it looks up, go to OpenAI to answer you.', 'bookalia' ),
} );

const REGIONS = () => ( {
	international: __( 'Outside China (BytePlus)', 'bookalia' ),
	china: __( 'China (Volcano Engine)', 'bookalia' ),
} );

const SUGGEST = () => [ __( 'How is today going?', 'bookalia' ), __( 'Who is booked tomorrow?', 'bookalia' ), __( 'What free times do I have on Friday?', 'bookalia' ) ];

export function Chat( { flash, compact } ) {
	const intro = applyFilters( 'bookalia.admin.aiIntro', __( 'Hi. Ask me about your bookings, customers, services or free times. I can read them, but I do not change anything.', 'bookalia' ) );
	const [ msgs, setMsgs ] = useState( [ { role: 'ai', text: intro } ] );
	const [ draft, setDraft ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ progress, setProgress ] = useState( '' );
	// Files an add-on attached to the next message (ids and thumbnails).
	const [ files, setFiles ] = useState( [] );
	// Chats are kept on the server, never deleted: the open chat, and the list of past ones.
	const [ thread, setThread ] = useState( 0 );
	const [ threads, setThreads ] = useState( [] );
	const [ showList, setShowList ] = useState( false );
	const box = useRef( null );
	// Set once the person sends or starts a new chat, so a slow "bring back the last chat" never
	// replaces what they just asked.
	const touched = useRef( false );
	const fresh = () => [ { role: 'ai', text: intro } ];
	// A saved message as the chat shows it (file names without thumbnails).
	const fromSaved = ( m ) => Object.assign( {}, m, { files: ( m.files || [] ).map( ( n, i ) => ( { id: 's' + m.id + '-' + i, name: n } ) ) } );
	const loadList = () =>
		api( 'ai/threads' )
			.then( ( r ) => {
				setThreads( r.items || [] );
				return r.items || [];
			} )
			.catch( () => [] );
	const open = ( id, auto ) =>
		api( 'ai/threads/' + id )
			.then( ( r ) => {
				if ( auto && touched.current ) {
					return;
				}
				setThread( r.id );
				setMsgs( fresh().concat( ( r.messages || [] ).map( fromSaved ) ) );
				setShowList( false );
			} )
			.catch( ( e ) => flash && flash( e.message ) );
	// Opening the page brings back the last chat.
	useEffect( () => {
		loadList().then( ( items ) => items.length && ! touched.current && open( items[ 0 ].id, true ) );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	const newChat = () => {
		if ( busy ) {
			return;
		}
		touched.current = true;
		setThread( 0 );
		setMsgs( fresh() );
		setShowList( false );
	};
	useEffect( () => {
		if ( box.current ) {
			box.current.scrollTop = box.current.scrollHeight;
		}
	}, [ msgs, busy ] );
	// Ask the server. The person's message always stays; a failed answer shows as a red
	// message with Try again, and is never sent back to the AI as part of the chat.
	// An answer runs in short steps (hosts cut long requests): the server answers "working" with
	// a run id and what it is doing, and this asks again until it is done. A dropped connection
	// is tried once more before it shows as an error.
	const ask = ( list ) => {
		setBusy( true );
		setProgress( '' );
		const links = [];
		const actions = [];
		const cards = [];
		let chatId = thread;
		// No answer at all ("Failed to fetch"), or a proxy page that timed out (502 to 504).
		const network = ( e ) => ! e || ! e.status || ( e.status >= 502 && e.status <= 504 && ! e.code );
		const call = ( data, again ) =>
			api( 'ai/chat', { method: 'POST', data } ).catch( ( e ) => {
				if ( again && network( e ) ) {
					return new Promise( ( ok ) => setTimeout( ok, 1500 ) ).then( () => call( data, false ) );
				}
				throw e;
			} );
		const step = ( data ) =>
			call( Object.assign( {}, data, { thread: chatId } ), true ).then( ( r ) => {
				if ( r.thread ) {
					chatId = r.thread;
					setThread( r.thread );
				}
				( r.links || [] ).forEach( ( l ) => links.push( l ) );
				( r.actions || [] ).forEach( ( a ) => actions.push( a ) );
				( r.cards || [] ).forEach( ( c ) => ! cards.some( ( x ) => x.type === c.type && x.id === c.id ) && cards.push( c ) );
				if ( 'working' === r.status && r.run ) {
					setProgress( r.progress || '' );
					return step( { run: r.run } );
				}
				return Object.assign( {}, r, { links, actions, cards } );
			} );
		step( { messages: list.slice( 1 ).filter( ( m ) => ! m.error ).map( ( m ) => ( { role: m.role, text: m.text, files: ( m.files || [] ).map( ( f ) => f.id ), names: ( m.files || [] ).map( ( f ) => f.name ) } ) ) } )
			.then( ( r ) => setMsgs( list.concat( [ Object.assign( {}, r, { role: 'ai', text: r.reply || __( 'Sorry, I have no answer for that. Try again with a few more details.', 'bookalia' ) } ) ] ) ) )
			.catch( ( e ) => {
				if ( e && e.data && e.data.thread ) {
					setThread( e.data.thread );
				}
				setMsgs(
					list.concat( [
						{
							role: 'ai',
							error: true,
							text: network( e ) ? __( 'The connection dropped while I was working. Your chat is kept. Try again.', 'bookalia' ) : e.message || __( 'Something went wrong. Try again.', 'bookalia' ),
						},
					] )
				);
			} )
			.finally( () => {
				setBusy( false );
				setProgress( '' );
				loadList();
			} );
	};
	// Messages an add-on adds itself (what was said on a call) are kept in the chat too.
	const append = ( list ) => {
		touched.current = true;
		setMsgs( ( all ) => all.filter( ( m ) => ! m.error ).concat( list ) );
		api( 'ai/threads/' + ( thread || 0 ) + '/messages', { method: 'POST', data: { items: list.map( ( m ) => ( { role: m.role, text: m.text, links: m.links, actions: m.actions } ) ) } } )
			.then( ( r ) => {
				if ( r.thread ) {
					setThread( r.thread );
				}
				loadList();
			} )
			.catch( () => {} );
	};
	const dateOf = ( at ) => {
		const d = new Date( String( at ).replace( ' ', 'T' ) + 'Z' );
		return isNaN( d.getTime() ) ? '' : d.toLocaleDateString( loc(),  { day: 'numeric', month: 'short', year: 'numeric' } ) + ', ' + d.toLocaleTimeString( loc(),  { hour: 'numeric', minute: '2-digit' } );
	};
	const send = ( text ) => {
		const q = String( text ).trim();
		if ( ( ! q && ! files.length ) || busy ) {
			return;
		}
		touched.current = true;
		const next = msgs.filter( ( m ) => ! m.error ).concat( [ { role: 'user', text: q, files } ] );
		setMsgs( next );
		setDraft( '' );
		setFiles( [] );
		ask( next );
	};
	const retry = () => ask( msgs.filter( ( m ) => ! m.error ) );
	// An add-on takes files dropped on the chat (bookalia.admin.aiDropProps).
	const drop = applyFilters( 'bookalia.admin.aiDropProps', {}, { busy, files, setFiles, flash } ) || {};
	return (
		<section className="ai glass" aria-labelledby={ compact ? 'aph-d' : 'aph' } onDragOver={ drop.onDragOver } onDrop={ drop.onDrop }>
			<div className={ 'aih' + ( compact ? ' cmp' : '' ) }>
				<span className="orb big"></span>
				<div className="aih-t">
					<h2 id={ compact ? 'aph-d' : 'aph' } className="h2">
						{ __( 'Ask Bookalia anything', 'bookalia' ) }
					</h2>
					<div className="muted aih-s">
						{ __( 'It reads your calendar and answers in plain words.', 'bookalia' ) }
					</div>
				</div>
				<span className="aihist-b">
					{ threads.length > 0 && (
						<button type="button" className="btn sm" aria-expanded={ showList } onClick={ () => setShowList( ! showList ) } data-ai-history>
							{ __( 'Past chats', 'bookalia' ) }
						</button>
					) }
					<button type="button" className="btn sm" onClick={ newChat } disabled={ busy } data-ai-new>
						{ __( 'New chat', 'bookalia' ) }
					</button>
				</span>
			</div>
			{ showList && (
				<div className="aihist" role="list" aria-label={ __( 'Past chats', 'bookalia' ) }>
					{ threads.map( ( t ) => (
						<button key={ t.id } type="button" role="listitem" className={ 'aihist-i' + ( t.id === thread ? ' on' : '' ) } aria-current={ t.id === thread ? 'true' : undefined } onClick={ () => open( t.id ) } data-thread={ t.id }>
							<b>{ t.title || __( 'Chat', 'bookalia' ) }</b>
							<small className="muted">{ dateOf( t.updated_at ) }</small>
						</button>
					) ) }
				</div>
			) }
			<div className={ 'amsgs' + ( compact ? '' : ' tall' ) } ref={ box } aria-live="polite">
				{ msgs.map( ( m, i ) => (
					<div key={ i } className={ 'am ' + m.role + ( m.error ? ' err' : '' ) } role={ m.error ? 'alert' : undefined }>
						<span className="amt">
							{ m.files && m.files.length > 0 && (
								<span className="aifiles">
									{ m.files.map( ( f ) =>
										f.thumb ? (
											<img key={ f.id } src={ f.thumb } alt={ f.name } className="aithumb" />
										) : (
											<span key={ f.id } className="aifile">
												{ f.name }
											</span>
										)
									) }
								</span>
							) }
							{ m.text }
							{ m.error && ! busy && (
								<span className="ailinks">
									<button type="button" className="btn sm" onClick={ retry }>
										{ __( 'Try again', 'bookalia' ) }
									</button>
								</span>
							) }
							<AssistantCards cards={ ( m.cards || [] ).concat( ( m.links || [] ).map( customerFromLink ).filter( Boolean ) ) } flash={ flash } />
							{ m.links && m.links.filter( ( l ) => ! customerFromLink( l ) ).length > 0 && (
								<span className="ailinks">
									{ m.links
										.filter( ( l ) => ! customerFromLink( l ) )
										.map( ( l ) => (
											<a key={ l.url } className="btn sm" href={ l.url }>
												{ l.label }
											</a>
										) ) }
								</span>
							) }
							{ applyFilters( 'bookalia.admin.aiMessage', null, m, ( patch ) => setMsgs( ( all ) => all.map( ( x, j ) => ( j === i ? Object.assign( {}, x, patch ) : x ) ) ), flash ) }
						</span>
					</div>
				) ) }
				{ busy && (
					<div className="am ai">
						<span className="amt">{ progress ? progress + '…' : __( 'Checking…', 'bookalia' ) }</span>
					</div>
				) }
			</div>
			<div className="achips" style={ { margin: 0 } }>
				{ SUGGEST().map( ( s ) => (
					<button key={ s } type="button" className="ch" onClick={ () => send( s ) }>
						{ s }
					</button>
				) ) }
			</div>
			{ /* An add-on shows the files waiting to be sent here (bookalia.admin.aiTray). */ }
			{ applyFilters( 'bookalia.admin.aiTray', null, { busy, files, setFiles } ) }
			<div className="ain">
				<input
					type="text"
					aria-label={ __( 'Ask the assistant', 'bookalia' ) }
					placeholder={ __( 'e.g. Who is booked tomorrow?', 'bookalia' ) }
					value={ draft }
					autoComplete="off"
					onChange={ ( e ) => setDraft( e.target.value ) }
					onKeyDown={ ( e ) => 'Enter' === e.key && send( draft ) }
					onPaste={ ( e ) => applyFilters( 'bookalia.admin.aiPaste', null, e, { busy, files, setFiles, flash } ) }
				/>
				{ /* An add-on adds a mic and a Call button here (bookalia.admin.aiInputTools). */ }
				{ applyFilters( 'bookalia.admin.aiInputTools', null, { busy, draft, setDraft, send, flash, files, setFiles, append } ) }
				<button type="button" className="send" onClick={ () => send( draft ) } disabled={ busy } aria-label={ __( 'Send to assistant', 'bookalia' ) }>
					<Icon d="M9 6l6 6-6 6" size={ 18 } width={ 2.5 } />
				</button>
			</div>
		</section>
	);
}

// WordPress AI has no key and no model here. It says where WordPress stands and what to do next.
function WordPressAi( { s, p, busy, save, error } ) {
	const wp = s.wordpress || {};
	const ready = 'ready' === wp.status;
	// Shown as picked on a new site, but not used until the owner says so.
	const use = ready && s.provider !== p.id;
	const actions = use || !! wp.url;
	return (
		<Fragment>
			<p className="muted" style={ { margin: wp.help || error || actions ? '0 0 12px' : 0, fontSize: 13 } }>
				{ NOTES().wordpress }
			</p>
			{ wp.help && (
				<p role="status" style={ { margin: error || actions ? '0 0 12px' : 0, fontSize: 13, fontWeight: 600 } }>
					{ wp.help }
				</p>
			) }
			{ error && (
				<p className="err" role="alert" style={ { margin: actions ? '0 0 12px' : 0 } }>
					{ error }
				</p>
			) }
			{ actions && (
				<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap' } }>
					{ use && (
						<button type="button" className="btn sm dk" disabled={ busy } onClick={ () => save( { provider: p.id }, sprintf( /* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */ __( 'The assistant now uses %s.', 'bookalia' ), p.label ) ) } data-ai-use-wp>
							{ __( 'Use WordPress AI', 'bookalia' ) }
						</button>
					) }
					{ wp.url && (
						<a className="btn sm" href={ wp.url }>
							{ ready ? __( 'Manage in Connectors', 'bookalia' ) : __( 'Open Connectors', 'bookalia' ) }
						</a>
					) }
				</div>
			) }
		</Fragment>
	);
}

function KeyCard( { load, flash } ) {
	const s = load.data;
	const providers = s.providers || [];
	const [ key, setKey ] = useState( '' );
	const [ custom, setCustom ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	// On a new site where WordPress can already answer, WordPress AI shows as picked. It is only
	// used after the owner presses Use WordPress AI.
	const p = providers.find( ( x ) => x.id === ( s.suggested || s.provider ) ) || providers[ 0 ];
	if ( ! p ) {
		return null;
	}
	const wp = s.wordpress || {};
	const wpReady = 'ready' === wp.status;
	const hasKey = !! ( s.keys && s.keys[ p.id ] );
	const regions = p.regions || [];
	const region = regions.find( ( r ) => r.id === p.region );
	const keyUrl = region ? region.key_url : p.key_url;
	const customValue = null === custom ? ( p.custom_field && s[ p.custom_field ] ) || '' : custom;
	const save = ( data, message ) => {
		setBusy( true );
		setError( '' );
		api( 'settings/ai', { method: 'PUT', data } )
			.then( ( next ) => {
				load.setData( next );
				setKey( '' );
				setCustom( null );
				flash( message );
			} )
			.catch( ( e ) => setError( ( e.fields && ( e.fields[ p.key_field ] || e.fields[ p.custom_field ] ) ) || e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<section className="card glass" aria-labelledby="clh">
			<div className="chead">
				<h2 id="clh" className="h2">
					{ __( 'AI connection', 'bookalia' ) }
				</h2>
				<span className={ 'pill ' + ( s.ready ? 'p-done' : 'p-pend' ) }>{ s.ready ? __( 'Ready', 'bookalia' ) : __( 'Not set up', 'bookalia' ) }</span>
			</div>
			<div className="flab" style={ { marginBottom: 8 } }>
				{ __( 'AI provider', 'bookalia' ) }
			</div>
			<div className="pick" style={ { marginBottom: 12 } }>
				{ providers.map( ( x ) => (
					<button
						key={ x.id }
						type="button"
						className={ 'opt' + ( x.id === p.id ? ' on' : '' ) }
						aria-pressed={ x.id === p.id }
						disabled={ busy }
						onClick={ () => {
							setKey( '' );
							setError( '' );
							save( { provider: x.id }, sprintf( /* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */ __( 'The assistant now uses %s.', 'bookalia' ), x.label ) );
						} }
					>
						{ x.label }
						{ x.core && wpReady && <small style={ { display: 'block', fontSize: 11, opacity: 0.75 } }>{ __( 'No key needed', 'bookalia' ) }</small> }
						{ s.keys && s.keys[ x.id ] && <small style={ { display: 'block', fontSize: 11, opacity: 0.75 } }>{ __( 'Key saved', 'bookalia' ) }</small> }
					</button>
				) ) }
			</div>
			{ p.core ? (
				<WordPressAi s={ s } p={ p } busy={ busy } save={ save } error={ error } />
			) : (
				<Fragment>
					<p className="muted" style={ { margin: '0 0 12px', fontSize: 13 } }>
						{ NOTES()[ p.id ] || '' }{ ' ' }
						<a href={ keyUrl } target="_blank" rel="noopener noreferrer">
							{ sprintf( /* translators: %s: company, like Anthropic, Google or OpenAI. */ __( 'Get a key from %s', 'bookalia' ), p.company ) }
						</a>
					</p>
					{ regions.length > 0 && (
						<Fragment>
							<div className="flab" style={ { marginBottom: 8 } }>
								{ __( 'Region', 'bookalia' ) }
							</div>
							<div className="pick" style={ { marginBottom: 12 } }>
								{ regions.map( ( r ) => (
									<button key={ r.id } type="button" className={ 'opt' + ( r.id === p.region ? ' on' : '' ) } aria-pressed={ r.id === p.region } disabled={ busy } onClick={ () => save( { [ p.region_field ]: r.id }, __( 'Region saved', 'bookalia' ) ) }>
										{ REGIONS()[ r.id ] || r.label }
									</button>
								) ) }
							</div>
						</Fragment>
					) }
					<div className="field">
						<label htmlFor="ai-key">{ sprintf( /* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */ __( '%s API key', 'bookalia' ), p.label ) }</label>
						<input id="ai-key" className="tin" type="password" dir="ltr" placeholder={ s[ p.key_field ] || p.key_hint } value={ key } onChange={ ( e ) => setKey( e.target.value ) } autoComplete="off" />
						{ error && <span className="err">{ error }</span> }
					</div>
					<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', margin: '10px 0' } }>
						<button type="button" className="btn sm dk" disabled={ busy || ! key.trim() } onClick={ () => save( { [ p.key_field ]: key }, __( 'API key saved. The assistant is ready.', 'bookalia' ) ) }>
							{ __( 'Save key', 'bookalia' ) }
						</button>
						{ hasKey && (
							<button type="button" className="btn sm gh rd" disabled={ busy } onClick={ () => save( { [ p.key_field ]: '' }, __( 'API key removed', 'bookalia' ) ) }>
								{ __( 'Remove key', 'bookalia' ) }
							</button>
						) }
					</div>
					<div className="flab" style={ { marginBottom: 8 } }>
						{ __( 'Model', 'bookalia' ) }
					</div>
					<div className="pick">
						{ TIERS()
							.filter( ( t ) => p.models[ t[ 0 ] ] )
							.map( ( t ) => {
								const id = p.models[ t[ 0 ] ];
								const free = ( p.free_tier || [] ).indexOf( t[ 0 ] ) > -1;
								return (
									<button key={ t[ 0 ] } type="button" className={ 'opt' + ( p.model === id ? ' on' : '' ) } aria-pressed={ p.model === id } disabled={ busy } onClick={ () => save( { [ p.model_field ]: id }, __( 'Model saved', 'bookalia' ) ) }>
										{ t[ 1 ] }
										{ free && <small style={ { display: 'block', fontSize: 11, opacity: 0.75 } }>{ __( 'Free tier', 'bookalia' ) }</small> }
									</button>
								);
							} ) }
					</div>
					{ p.custom_field && (
						<div className="field" style={ { marginTop: 12 } }>
							<label htmlFor="ai-custom">{ __( 'Own model or endpoint ID (optional)', 'bookalia' ) }</label>
							<input id="ai-custom" className="tin" type="text" dir="ltr" placeholder="ep-..." value={ customValue } onChange={ ( e ) => setCustom( e.target.value ) } autoComplete="off" />
							<span className="muted" style={ { fontSize: 12 } }>
								{ __( 'Only if your console gave you an endpoint ID, or you want another model. When it is filled in, it is used instead of the choice above.', 'bookalia' ) }
							</span>
							<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 8 } }>
								<button type="button" className="btn sm" disabled={ busy || null === custom } onClick={ () => save( { [ p.custom_field ]: customValue }, __( 'Model saved', 'bookalia' ) ) }>
									{ __( 'Save', 'bookalia' ) }
								</button>
							</div>
						</div>
					) }
				</Fragment>
			) }
		</section>
	);
}

function LimitCard( { load, flash } ) {
	const s = load.data;
	const usage = s.usage || { tokens: 0, questions: 0, limit: 0 };
	const [ value, setValue ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const p = ( s.providers || [] ).find( ( x ) => x.id === s.provider );
	const shown = null === value ? String( s.month_limit || 0 ) : value;
	const num = ( n ) => Number( n || 0 ).toLocaleString();
	const save = () => {
		const limit = parseInt( shown, 10 );
		if ( isNaN( limit ) || limit < 0 ) {
			setError( __( 'Use a whole number. 0 means no limit.', 'bookalia' ) );
			return;
		}
		setBusy( true );
		setError( '' );
		api( 'settings/ai', { method: 'PUT', data: { month_limit: limit } } )
			.then( ( next ) => {
				load.setData( next );
				setValue( null );
				flash( __( 'Monthly limit saved', 'bookalia' ) );
			} )
			.catch( ( e ) => setError( ( e.fields && e.fields.month_limit ) || e.message ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<section className="card glass" aria-labelledby="alh">
			<div className="chead">
				<h2 id="alh" className="h2">
					{ __( 'Monthly limit', 'bookalia' ) }
				</h2>
				{ usage.limit > 0 && usage.tokens >= usage.limit && <span className="pill p-pend">{ __( 'Limit reached', 'bookalia' ) }</span> }
			</div>
			<p className="muted" style={ { margin: '0 0 12px', fontSize: 13 } }>
				{ usage.limit > 0
					? sprintf( /* translators: 1: tokens used, 2: monthly limit, 3: number of questions. */ __( 'This month: %1$s of %2$s tokens used, %3$s questions.', 'bookalia' ), num( usage.tokens ), num( usage.limit ), num( usage.questions ) )
					: sprintf( /* translators: 1: tokens used, 2: number of questions. */ __( 'This month: %1$s tokens used, %2$s questions.', 'bookalia' ), num( usage.tokens ), num( usage.questions ) ) }
			</p>
			<div className="field">
				<label htmlFor="ai-limit">{ __( 'Stop the AI after this many tokens a month', 'bookalia' ) }</label>
				<input id="ai-limit" className="tin" type="number" min="0" step="1000" inputMode="numeric" dir="ltr" value={ shown } onChange={ ( e ) => setValue( e.target.value ) } />
				{ error && <span className="err">{ error }</span> }
				<span className="muted" style={ { fontSize: 12 } }>
					{ __( '0 means no limit. AI companies bill by tokens. This count is made on your site, so your bill is the real number.', 'bookalia' ) }
					{ p && p.key_url && (
						<Fragment>
							{ ' ' }
							<a href={ p.key_url } target="_blank" rel="noopener noreferrer">
								{ sprintf( /* translators: %s: company, like Anthropic, Google or OpenAI. */ __( 'Also set a spending limit with %s.', 'bookalia' ), p.company ) }
							</a>
						</Fragment>
					) }
				</span>
			</div>
			<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10 } }>
				<button type="button" className="btn sm dk" disabled={ busy || null === value } onClick={ save }>
					{ __( 'Save limit', 'bookalia' ) }
				</button>
			</div>
		</section>
	);
}

export default function Assistant( { flash } ) {
	const load = useLoad( 'settings/ai' );
	if ( ! load.data ) {
		return load.error ? <LoadError message={ load.error } retry={ load.reload } /> : <Loading />;
	}
	// WordPress AI is picked (or shown as picked on a new site): there is no key to add.
	const core = ( load.data.providers || [] ).some( ( x ) => x.core && x.id === ( load.data.suggested || load.data.provider ) );
	return (
		<Fragment>
			<div className="g2">
				{ load.data.ready ? (
					<Chat flash={ flash } />
				) : (
					<section className="card glass emptyc">
						<span className="orb big"></span>
						<b style={ { fontSize: 17 } }>{ core ? __( 'Set up WordPress AI to start', 'bookalia' ) : __( 'Add an AI key to start', 'bookalia' ) }</b>
						<span className="muted" style={ { fontSize: 14 } }>
							{ __( 'Then ask about your day, bookings, customers and free times.', 'bookalia' ) }
						</span>
					</section>
				) }
				<div className="col">
					<KeyCard load={ load } flash={ flash } />
					{ load.data.ready && <LimitCard load={ load } flash={ flash } /> }
					{ applyFilters( 'bookalia.admin.assistantCards', [], flash ) }
				</div>
			</div>
			{ applyFilters( 'bookalia.admin.assistantNote', null ) }
		</Fragment>
	);
}
