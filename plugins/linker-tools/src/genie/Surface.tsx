import { useChat } from '@ai-sdk/react';
import { useAISDKRuntime } from '@assistant-ui/ai-sdk';
import { AssistantRuntimeProvider, ThreadPrimitive } from '@assistant-ui/react';
import type { FileUIPart } from 'ai';
import { useEffect, useRef, useState, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Cards, CardContext, Answer, Question, Options } from './Cards';
import { Composer, type Prompt } from './Composer';
import { Retry } from './components/Retry';
import { History } from './History';
import { useDockDialog } from './useDockDialog';
import { useReplyPosition } from './useReplyPosition';
import { useRetryWindow, useTurnRecovery } from './useTurnRecovery';
import { rememberInquiry } from '../protection/inquiryHandoff';
import { entryNativeScope } from './shared/nativeScope';
import { functionalConsent } from './shared/functionalConsent';
import { readLinkResult, LinkResult } from './components/EmailConversation';
import type { GenieConfig } from './config';
import { entryAck, finishEntry, type EntryDraft } from './shared/entryDraft';
import {
	ChatRateLimit,
	post,
	session,
	streamTransport,
	type Session,
	type Context,
} from './transport';

interface Opening {
	message?: string;
	onAccepted?: () => void;
	entry?: EntryDraft;
	opener?: HTMLElement;
	solution?: number;
	attach?: boolean;
	warm?: Promise< Session | null >;
	mode?: Prompt[ 'mode' ];
	initialText?: string;
}

function pageContext(
	config: GenieConfig,
	{ opener, solution }: Opening
): Context {
	if ( opener?.hasAttribute( 'data-linker-genie-planning' ) ) {
		let context: Context | undefined;
		const receive = ( event: Event ) => {
			context = ( event as CustomEvent< Context > ).detail;
		};
		window.addEventListener( 'linker-genie-planning-context', receive );
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-planning-context-request', {
				detail: { opener },
			} )
		);
		window.removeEventListener( 'linker-genie-planning-context', receive );
		if ( context ) {
			return context;
		}
	}
	return {
		page: solution
			? { ...config.page, solution_id: solution }
			: config.page,
	};
}

const title = () => __( "Genie – Linker's AI assistant", 'linker-tools' );

// CookieYes inserts its fixed notice asynchronously. Leave it reachable even on the mobile sheet.
function useConsentInset( visible: boolean ) {
	const [ inset, setInset ] = useState( 0 );
	useEffect( () => {
		if ( ! visible ) {
			return;
		}
		const measure = () => {
			const notice = document.querySelector< HTMLElement >(
				'.cky-consent-container:not(.cky-hide,[hidden])'
			);
			const box = notice?.getBoundingClientRect();
			const space =
				notice &&
				box?.height &&
				getComputedStyle( notice ).visibility === 'visible'
					? window.innerHeight - box.top
					: 0;
			setInset( Math.max( 0, Math.ceil( space ) ) );
		};
		const size = window.ResizeObserver
			? new window.ResizeObserver( measure )
			: undefined;
		const connect = () => {
			changes.disconnect();
			changes.observe( document.body, { childList: true } );
			size?.disconnect();
			const notice = document.querySelector( '.cky-consent-container' );
			if ( notice ) {
				changes.observe( notice, {
					attributes: true,
					attributeFilter: [ 'class', 'style', 'hidden' ],
				} );
				size?.observe( notice );
			}
			measure();
		};
		const changes = new window.MutationObserver( connect );
		connect();
		window.addEventListener( 'resize', measure );
		return () => {
			size?.disconnect();
			changes.disconnect();
			window.removeEventListener( 'resize', measure );
		};
	}, [ visible ] );
	return inset;
}

export function Surface( { config }: { config: GenieConfig } ) {
	const [ auth, setAuth ] = useState< Session >();
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< {
		id?: number;
		retryAt?: number;
	} >();
	const [ visible, setVisible ] = useState( config.surface === 'workspace' );
	const inset = useConsentInset( visible );
	const limit = useRetryWindow( error?.retryAt );
	const surfaceStyle = {
		'--consent-inset': inset + 'px',
	} as React.CSSProperties;
	const [ queue, setQueue ] = useState< Opening[] >( [] );
	const context = useRef< Context >( { page: config.page } );
	const pending = useRef( 0 );
	const workspace = config.surface === 'workspace';
	const { dialog, opener, dismiss, focusDock, closeDock } = useDockDialog( {
		visible,
		workspace,
		inset,
		loading,
		error: !! error,
	} );
	const [ rail, setRail ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ expanding, setExpanding ] = useState( false );
	useEffect( () => {
		if ( expanding && ! busy ) {
			window.location.assign( config.workspaceUrl );
		}
	}, [ expanding, busy, config.workspaceUrl ] );
	function close() {
		setVisible( false );
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-state', { detail: { open: false } } )
		);
		closeDock();
	}
	const load = useCallback(
		async ( id?: number, warm?: Promise< Session | null > ) => {
			const request = ++pending.current;
			setError( undefined );
			setLoading( true );
			try {
				const ready = await warm;
				const result =
					ready?.cap &&
					ready.conversation_id &&
					ready.expires_at > Date.now() / 1000 + 30
						? ready
						: await session( config, context.current, id );
				if ( pending.current === request ) {
					setAuth( result );
					setRail( false );
				}
			} catch ( cause ) {
				if ( pending.current === request ) {
					setError( {
						id,
						retryAt:
							cause instanceof ChatRateLimit
								? cause.retryAt
								: undefined,
					} );
				}
			} finally {
				if ( pending.current === request ) {
					setLoading( false );
				}
			}
		},
		[ config ]
	);
	useEffect( () => {
		const show = ( event: Event ) => {
			const detail = ( event as CustomEvent< Opening > ).detail ?? {};
			if ( detail.opener && detail.opener !== document.body ) {
				opener.current = detail.opener;
				focusDock();
			}
			const next = pageContext( config, detail );
			const changed =
				JSON.stringify( next ) !== JSON.stringify( context.current );
			if ( changed || ! pending.current ) {
				context.current = next;
				void load( undefined, detail.warm );
			}
			if (
				detail.message ||
				detail.entry ||
				detail.attach ||
				detail.mode
			) {
				setQueue( ( prev ) => [ ...prev, { ...detail } ] );
			}
			setVisible( true );
			window.linkerTrack?.( 'genie_open', {
				surface: workspace ? 'workspace' : 'floating',
				page_type: config.page.type,
			} );
		};
		window.addEventListener( 'linker-genie-open', show );
		if ( workspace ) {
			const url = new URL( location.href );
			const message = url.searchParams.get( 'q' )?.trim();
			if ( message ) {
				url.searchParams.delete( 'q' );
				history.replaceState( history.state, '', url );
				setQueue( [ { message: message.slice( 0, 8000 ) } ] );
			}
			void load();
		}
		window.dispatchEvent( new CustomEvent( 'linker-genie-ready' ) );
		return () => {
			window.removeEventListener( 'linker-genie-open', show );
		};
	}, [ config, workspace, load, focusDock, opener ] );
	const header = (
		<header className="g-head">
			<div className="g-head-id">
				<span className="g-head-dot" />
				<div>
					<div className="g-head-title">{ title() }</div>
					<div className="g-head-sub">Linker · Barleben</div>
				</div>
			</div>
			<div className="g-head-btns">
				{ workspace ? (
					<button
						type="button"
						className="g-hbtn g-ws-rail-btn"
						aria-expanded={ rail }
						onClick={ () => setRail( ! rail ) }
					>
						{ __( 'Conversations', 'linker-tools' ) }
					</button>
				) : (
					<>
						<a
							className="g-hbtn"
							href={ config.workspaceUrl }
							aria-busy={ expanding }
							onClick={ ( event ) => {
								if ( busy ) {
									event.preventDefault();
									setExpanding( true );
								}
							} }
						>
							{ __( 'Expand', 'linker-tools' ) }{ ' ' }
							{ expanding ? '…' : '↗' }
						</a>
						<button
							type="button"
							className="g-hbtn"
							ref={ dismiss }
							onClick={ close }
							aria-label={ __( 'Close', 'linker-tools' ) }
						>
							×
						</button>
					</>
				) }
			</div>
		</header>
	);
	let body;
	if ( error ) {
		body = (
			<section className="g-shell">
				{ header }
				<Retry retry={ () => load( error.id ) } limit={ limit } />
			</section>
		);
	} else if ( auth ) {
		body = (
			<Thread
				key={ auth.conversation_id }
				restore={ setAuth }
				{ ...{ config, auth, header, rail, context, setBusy, visible } }
				closeRail={ () => setRail( false ) }
				reload={ load }
				opening={ loading ? undefined : queue[ 0 ] }
				consume={ () => setQueue( ( prev ) => prev.slice( 1 ) ) }
			/>
		);
	} else {
		body = (
			<section className="g-shell">
				{ header }
				<div className="g-ai-card" role="status">
					{ __( 'Genie is thinking…', 'linker-tools' ) }
				</div>
			</section>
		);
	}
	return workspace ? (
		<div
			className="g-ws"
			style={ surfaceStyle }
			data-notice={ inset > 0 || undefined }
		>
			{ body }
		</div>
	) : (
		<dialog
			className="g-dialog"
			style={ surfaceStyle }
			aria-label={ title() }
			ref={ dialog }
			onCancel={ close }
			onKeyDown={ ( event ) => {
				if ( event.defaultPrevented || event.nativeEvent.isComposing ) {
					return;
				}
				if ( event.key === 'Escape' ) {
					event.preventDefault();
					close();
					return;
				}
				const panel = event.currentTarget;
				if ( event.key !== 'Tab' || ! panel.matches( ':modal' ) ) {
					return;
				}
				// Keep keyboard traversal inside the mobile sheet, including across the shadow boundary.
				const controls = Array.from(
					panel.querySelectorAll< HTMLElement >(
						'a[href], button, textarea, input, select, summary, [tabindex]'
					)
				).filter(
					( node ) =>
						node.tabIndex >= 0 &&
						! node.matches( ':disabled' ) &&
						! node.closest(
							'details:not([open]) > :not(summary)'
						) &&
						node.getClientRects().length > 0
				);
				const first = controls[ 0 ],
					last = controls.at( -1 );
				if ( ! first || ! last ) {
					return;
				}
				if ( event.target === ( event.shiftKey ? first : last ) ) {
					event.preventDefault();
					( event.shiftKey ? last : first ).focus();
				}
			} }
		>
			{ body }
		</dialog>
	);
}

function Thread( {
	restore,
	closeRail,
	visible,
	config,
	auth,
	header,
	rail,
	context,
	reload,
	opening,
	consume,
	setBusy,
}: {
	config: GenieConfig;
	auth: Session;
	restore: ( restored: Session ) => void;
	header: React.ReactNode;
	closeRail: () => void;
	visible: boolean;
	rail: boolean;
	context: React.MutableRefObject< Context >;
	reload: ( id?: number ) => Promise< void >;
	opening?: Opening;
	consume: () => void;
	setBusy: ( value: boolean ) => void;
} ) {
	const [ prompt, setPrompt ] = useState< Prompt >( {
		text: '',
		mode: 'compose',
	} );
	const [ draft, setDraft ] = useState( auth.draft ?? [] );
	const [ adding, setAdding ] = useState( false );
	const workspace = config.surface === 'workspace';
	const token = useRef( auth );
	const [ mailResult ] = useState( readLinkResult );
	useEffect( () => {
		token.current = auth;
	}, [ auth ] );
	const capability = useRef( async () => auth );
	capability.current = async () => {
		if ( token.current.expires_at <= Date.now() / 1000 + 30 ) {
			token.current = await session(
				config,
				context.current,
				auth.conversation_id
			);
		}
		return token.current;
	};
	const [ transport ] = useState( () =>
		streamTransport( capability, config.locale, context, config.restNonce )
	);
	const chat = useChat( {
		id: String( auth.conversation_id ),
		transport,
		messages: auth.messages ?? [],
	} );
	const runtime = useAISDKRuntime( chat );
	const accept = useCallback(
		( restored: Session ) => {
			setDraft( restored.draft ?? [] );
			restore( restored );
		},
		[ restore ]
	);
	const recovery = useTurnRecovery( chat, config, context, token, accept );
	const latest = chat.messages.at( -1 );
	const question =
		latest?.role === 'assistant'
			? ( chat.messages.at( -2 ) ?? latest )
			: latest;
	const content = useReplyPosition( question?.id, !! chat.error );
	const running =
		adding || chat.status === 'submitted' || chat.status === 'streaming';
	const busy = running || recovery.checking || recovery.limit === 'waiting';
	useEffect( () => {
		setBusy( running );
	}, [ running, setBusy ] );
	const active = useRef( false );
	const [ accepted ] = useState( () => new WeakSet< Opening >() );
	const fallback = useRef< { text: string; scope: Promise< string > } >();
	const send = useCallback(
		( text: string, files: FileUIPart[] = [] ) => {
			if ( busy || active.current ) {
				return;
			}
			active.current = true;
			fallback.current =
				config.requestPageUrl && functionalConsent()
					? {
							text,
							scope: entryNativeScope( config ).catch( () => '' ),
						}
					: undefined;
			window.linkerTrack?.( 'genie_ask', {
				surface: workspace ? 'workspace' : 'floating',
				page_type: config.page.type,
			} );
			void chat.sendMessage( { text, files } ).finally( () => {
				active.current = false;
			} );
		},
		[ config, busy, chat, workspace ]
	);
	useEffect( () => {
		if ( ! opening || busy || active.current || accepted.has( opening ) ) {
			return;
		}
		// A fast stream can settle before React commits the queue removal.
		// Claim this delivery once, even if its error immediately re-renders us.
		accepted.add( opening );
		const entry = opening.entry;
		const text =
			entry?.text ?? opening.initialText ?? opening.message ?? '';
		const mode =
			entry?.mode ??
			opening.mode ??
			( opening.attach ? 'attach' : 'compose' );
		if ( text && mode === 'compose' ) {
			send( text );
			opening.onAccepted?.();
		} else {
			setPrompt( { text, mode } );
		}
		if ( entry ) {
			entryAck( entry, 'accepted' );
			finishEntry( entry );
			entryAck( entry, 'settled' );
		}
		consume();
	}, [ opening, busy, consume, send, accepted ] );
	async function add( call: string, productId?: number ) {
		setAdding( true );
		try {
			const cart = await fetch( config.restUrl + 'wc/store/v1/cart', {
				credentials: 'same-origin',
				cache: 'no-store',
			} );
			const nonce = cart.headers.get( 'Nonce' );
			if ( ! cart.ok || ! nonce ) {
				throw new Error( 'Cart unavailable' );
			}
			const result = await post< {
				items: { id: number; quantity: number; name?: string }[];
			} >(
				config,
				'draft',
				{
					conversation_id: auth.conversation_id,
					tool_call_id: call,
					product_id: productId,
				},
				{ Nonce: nonce }
			);
			if (
				! result.items?.length ||
				( productId &&
					! result.items.some( ( item ) => item.id === productId ) )
			) {
				throw new Error( 'Unconfirmed draft' );
			}
			setDraft(
				result.items.map( ( item ) => ( {
					product_id: item.id,
					quantity: item.quantity,
					name: item.name,
				} ) )
			);
			document.body.dispatchEvent(
				new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } )
			);
		} finally {
			setAdding( false );
		}
	}
	const classes = 'g-shell g-shell--' + ( workspace ? 'workspace' : 'dock' );
	return (
		<>
			{ workspace && (
				<History
					config={ config }
					auth={ auth }
					turns={ chat.messages.length }
					open={ rail }
					closeRail={ closeRail }
					{ ...{ busy, reload, draft } }
				/>
			) }
			<CardContext.Provider
				value={ {
					config,
					auth,
					busy,
					draft,
					ask: send,
					add,
					current: capability.current,
				} }
			>
				<AssistantRuntimeProvider runtime={ runtime }>
					<Cards />
					<ThreadPrimitive.Root className={ classes }>
						{ header }
						{ ! workspace && context.current.page.title && (
							<div className="g-ctx-bar">
								{ context.current.page.title }
							</div>
						) }
						<ThreadPrimitive.Viewport
							className="g-stream"
							autoScroll={ false }
							scrollToBottomOnInitialize={ false }
							scrollToBottomOnRunStart={ false }
							scrollToBottomOnThreadSwitch={ false }
						>
							<div className="g-stream-inner" ref={ content }>
								<div className="g-ai-card">
									{ config.disclosure || title() }
								</div>
								{ mailResult && (
									<LinkResult outcome={ mailResult } />
								) }
								{ ! chat.messages.length && (
									<Options items={ config.prompts } />
								) }
								<ThreadPrimitive.Messages
									components={ {
										UserMessage: Question,
										AssistantMessage: Answer,
									} }
								/>
								{ chat.status === 'submitted' && (
									<span className="g-grounding" role="status">
										{ __(
											'Genie is thinking…',
											'linker-tools'
										) }
									</span>
								) }
								{ chat.error && (
									<Retry
										{ ...recovery }
										inquiry={
											config.requestPageUrl && (
												<a
													href={
														config.requestPageUrl
													}
													className="g-link"
													onClick={ async (
														event
													) => {
														const saved =
															fallback.current;
														if (
															! saved ||
															! functionalConsent()
														) {
															return;
														}
														event.preventDefault();
														const href =
															event.currentTarget
																.href;
														const scope =
															await saved.scope;
														if (
															scope &&
															scope ===
																( await entryNativeScope(
																	config,
																	true
																).catch(
																	() => ''
																) ) &&
															rememberInquiry(
																href,
																saved.text,
																scope
															)
														) {
															window.location.assign(
																href
															);
														}
													} }
												>
													{ __(
														'Open inquiry form',
														'linker-tools'
													) }
												</a>
											)
										}
									/>
								) }
							</div>
						</ThreadPrimitive.Viewport>
						<Composer
							config={ config }
							{ ...{ busy, send, prompt, visible } }
						/>
					</ThreadPrimitive.Root>
				</AssistantRuntimeProvider>
			</CardContext.Provider>
		</>
	);
}
