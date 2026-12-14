import { makeAssistantToolUI, MessagePrimitive } from '@assistant-ui/react';
import { MarkdownTextPrimitive } from '@assistant-ui/react-markdown';
import {
	createContext,
	useContext,
	useEffect,
	useState,
	useId,
	type CSSProperties,
	type ReactNode,
} from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { InquiryCard } from './components/InquiryCard';
import { useTransferWidget } from './shared/useTransferWidget';
import type { GenieConfig } from './config';
import { ExistingHandoff, post, siteLink, type Session } from './transport';

interface Actions {
	config: GenieConfig;
	auth: Session;
	draft: Session[ 'draft' ];
	current: () => Promise< Session >;
	busy: boolean;
	ask: ( value: string ) => void;
	add: ( call: string, productId?: number ) => Promise< void >;
}
export const CardContext = createContext< Actions | null >( null );
function useActions() {
	const actions = useContext( CardContext );
	if ( ! actions ) {
		throw new Error( 'Missing conversation' );
	}
	return actions;
}

function Link( {
	href,
	children,
	className = 'g-link',
}: {
	href?: string;
	children?: ReactNode;
	className?: string;
} ) {
	const url = siteLink( href );
	return url ? (
		<a
			href={ url }
			className={ className }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ children }
		</a>
	) : (
		<span>{ children }</span>
	);
}
const markdown = {
	a: Link,
	img: () => null,
};
function Text() {
	return (
		<MarkdownTextPrimitive
			skipHtml
			className="g-ai-card"
			components={ markdown }
			smooth={ false }
		/>
	);
}
function HiddenPart() {
	return null;
}
export function Answer() {
	return (
		<MessagePrimitive.Root className="g-turn-ai">
			<MessagePrimitive.Parts
				components={ {
					Text,
					Reasoning: HiddenPart,
					tools: { Fallback: HiddenPart },
				} }
			/>
		</MessagePrimitive.Root>
	);
}
export function Question() {
	return (
		<MessagePrimitive.Root className="g-turn-user">
			<MessagePrimitive.Parts
				components={ {
					Text: ( { text } ) => <span>{ text }</span>,
					File: ( { filename } ) => <small>{ filename }</small>,
					Image: HiddenPart,
				} }
			/>
		</MessagePrimitive.Root>
	);
}
export function Options( { items }: { items?: string[] } ) {
	const { ask, busy } = useActions();
	return items?.length ? (
		<div className="g-opts-grid">
			{ items.map( ( item ) => (
				<button
					type="button"
					key={ item }
					disabled={ busy }
					className="g-opt-btn"
					onClick={ () => ask( item ) }
				>
					{ item }
				</button>
			) ) }
		</div>
	) : null;
}

interface Product {
	product_id: number;
	title: string;
	sku: string;
	model: string;
	url: string;
	image_url: string;
	brand?: string;
	datasheet_url: string;
	key_specs: { label: string; value: string }[];
	price_visible: boolean;
	price?: string;
	price_line?: string;
	in_stock: boolean;
	draft_action_payload?: { product_id: number; quantity: number };
}

function DraftButton( {
	call,
	productId,
}: {
	call: string;
	productId?: number;
} ) {
	const { add, busy, draft } = useActions();
	const [ state, setState ] = useState<
		'ready' | 'added' | 'adding' | 'error'
	>( 'ready' );
	const done =
		state === 'added' ||
		draft.some( ( item ) => item.product_id === productId );
	return (
		<>
			<button
				type="button"
				className={
					'g-pcard-draft' + ( done ? ' g-pcard-draft--on' : '' )
				}
				disabled={ busy || done || state === 'adding' }
				onClick={ async () => {
					setState( 'adding' );
					try {
						await add( call, productId );
						setState( 'added' );
					} catch {
						setState( 'error' );
					}
				} }
			>
				{ done ? '✓ ' : '+ ' }
				{ productId
					? __( 'Solution draft', 'linker-tools' )
					: __(
							'Add all matches to solution draft',
							'linker-tools'
						) }
			</button>
			{ state === 'error' && (
				<span role="alert">
					{ __(
						'Check your solution draft before trying again.',
						'linker-tools'
					) }
				</span>
			) }
		</>
	);
}

function ProductPhoto( { src, brand }: { src: string; brand?: string } ) {
	const [ status, setStatus ] = useState< 'loading' | 'ready' | 'failed' >(
		'loading'
	);
	return (
		<div className="g-pcard-pedestal" aria-hidden="true">
			{ status !== 'ready' && (
				<span>
					<svg
						width="24"
						height="24"
						viewBox="0 0 24 24"
						fill="none"
						stroke="currentColor"
						strokeWidth="1.5"
						strokeLinejoin="round"
					>
						<rect x="2.75" y="4" width="18.5" height="16" rx="3" />
						<circle cx="8" cy="9" r="1.5" />
						<path d="M3 17l5-4 3 2 5-5 5 5" />
					</svg>
					{ brand }
				</span>
			) }
			{ status !== 'failed' && (
				<img
					src={ src }
					alt=""
					onLoad={ () => setStatus( 'ready' ) }
					onError={ () => setStatus( 'failed' ) }
				/>
			) }
		</div>
	);
}

function ProductCard( { item, call }: { item: Product; call: string } ) {
	const image = siteLink( item.image_url );
	return (
		<article className="g-pcard">
			<div className="g-pcard-body">
				<div className="g-pcard-heading">
					{ image && (
						<ProductPhoto
							key={ image }
							src={ image }
							brand={ item.brand }
						/>
					) }
					<div>
						{ item.sku && (
							<span className="g-pcard-sku">{ item.sku }</span>
						) }
						<Link className="g-pcard-title" href={ item.url }>
							{ item.title || item.model }
						</Link>
					</div>
				</div>
				{ !! item.key_specs?.length && (
					<dl className="g-pcard-specs">
						{ item.key_specs.map( ( pair ) => (
							<div key={ pair.label }>
								<dt>{ pair.label }</dt>
								<dd>{ pair.value }</dd>
							</div>
						) ) }
					</dl>
				) }
				{ typeof item.in_stock === 'boolean' && (
					<span className="g-pcard-availability">
						{ item.in_stock
							? __( 'In stock', 'linker-tools' )
							: __( 'Temporarily out of stock', 'linker-tools' ) }
					</span>
				) }
				{ item.price_visible && (
					<strong>{ item.price_line || item.price }</strong>
				) }
				<div className="g-pcard-acts">
					{ siteLink( item.datasheet_url ) && (
						<Link
							className="g-pcard-cta"
							href={ item.datasheet_url }
						>
							{ __( 'Datasheet', 'linker-tools' ) } →
						</Link>
					) }
					{ item.draft_action_payload && (
						<DraftButton
							call={ call }
							productId={ item.product_id }
						/>
					) }
				</div>
			</div>
		</article>
	);
}
type FollowUps = { follow_ups?: string[] };
type Products = FollowUps & { items: Product[] };
const ProductsUI = makeAssistantToolUI< unknown, Products >( {
	toolName: 'search_ci_products',
	display: 'standalone',
	render: ( { result, toolCallId } ) =>
		result?.items?.length ? (
			<>
				<span className="g-grounding">
					✓{ ' ' }
					{ result.items.length === 1
						? __( 'One model checked', 'linker-tools' )
						: sprintf(
								/* translators: %d is a count of models in the catalogue. */
								__( '%d models checked', 'linker-tools' ),
								result.items.length
							) }
				</span>
				<div className="g-cards">
					{ result.items.map( ( item ) => (
						<ProductCard
							key={ item.product_id }
							call={ toolCallId }
							item={ item }
						/>
					) ) }
				</div>
				<Options items={ result.follow_ups } />
			</>
		) : (
			<Options items={ result?.follow_ups } />
		),
} );

type Comparison = FollowUps & {
	models: { model: string; canonical_url: string }[];
	rows: { parameter: string; values: Record< string, string > }[];
};
const CompareUI = makeAssistantToolUI< unknown, Comparison >( {
	toolName: 'compare_ci_products',
	display: 'standalone',
	render: ( { result } ) =>
		result?.models?.length ? (
			<>
				<div className="g-cmp-wrap">
					<table
						className="g-cmp-tbl"
						style={
							{
								'--model-count': result.models.length,
							} as CSSProperties
						}
					>
						<caption className="g-cmp-cap">
							{ __( 'Technical comparison', 'linker-tools' ) }
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __( 'Model', 'linker-tools' ) }
								</th>
								{ result.models.map( ( item ) => (
									<th scope="col" key={ item.model }>
										<Link href={ item.canonical_url }>
											{ item.model }
										</Link>
									</th>
								) ) }
							</tr>
						</thead>
						<tbody>
							{ result.rows.map( ( row ) => (
								<tr key={ row.parameter }>
									<th scope="row">{ row.parameter }</th>
									{ result.models.map( ( item ) => (
										<td
											key={ item.model }
											data-model={ item.model }
										>
											{ row.values[ item.model ] ?? '—' }
										</td>
									) ) }
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
				<Options items={ result.follow_ups } />
			</>
		) : (
			<Options items={ result?.follow_ups } />
		),
} );

type Documents = FollowUps & {
	summary: string;
	citations: {
		chunk_id: string;
		title: string;
		page: number;
		page_url: string;
		section: string;
	}[];
};
const DocumentsUI = makeAssistantToolUI< unknown, Documents >( {
	toolName: 'check_compatibility_and_docs',
	display: 'standalone',
	render: ( { result } ) =>
		result ? (
			<>
				{ result.summary && (
					<div className="g-ai-card">{ result.summary }</div>
				) }
				<div className="g-docs">
					{ result.citations?.map(
						( doc ) =>
							siteLink( doc.page_url ) &&
							doc.page > 0 && (
								<Link
									key={ doc.chunk_id }
									className="g-doc"
									href={
										doc.page_url.split( '#' )[ 0 ] +
										'#page=' +
										doc.page
									}
								>
									<span className="g-doc-left">
										<span className="g-doc-badge">
											PDF · { doc.page }
										</span>
										<span className="g-doc-title">
											{ doc.title }
										</span>
									</span>{ ' ' }
									↗
								</Link>
							)
					) }
				</div>
				<Options items={ result.follow_ups } />
			</>
		) : null,
} );

const PrefillUI = makeAssistantToolUI<
	unknown,
	FollowUps & { url: string; summary: string }
>( {
	toolName: 'build_configurator_prefill',
	display: 'standalone',
	render: ( { result } ) =>
		result ? (
			<>
				<div className="g-ai-card">
					{ result.summary }
					{ siteLink( result.url ) && (
						<>
							{ ' ' }
							<Link href={ result.url }>
								{ __(
									'Open Solution Configurator',
									'linker-tools'
								) }{ ' ' }
								↗
							</Link>
						</>
					) }
				</div>
				<Options items={ result.follow_ups } />
			</>
		) : null,
} );

const PartsCard = makeAssistantToolUI<
	unknown,
	FollowUps & {
		items: ( Product & { quantity: number } )[];
		summary: string;
		unmatched: string[];
		truncated?: boolean;
	}
>( {
	toolName: 'match_bom_or_nameplate',
	display: 'standalone',
	render: ( { result, toolCallId } ) =>
		result ? (
			<>
				<div className="g-parts">
					<strong className="g-parts-head">
						{ __( 'Parts list', 'linker-tools' ) }
					</strong>
					{ result.summary }
					{ result.items?.map( ( item ) => (
						<div className="g-parts-row" key={ item.product_id }>
							<Link href={ item.url }>
								{ item.sku || item.title }
							</Link>{ ' ' }
							× { item.quantity }
						</div>
					) ) }
					{ !! result.unmatched?.length && (
						<div>
							{ __( 'No match', 'linker-tools' ) } ·{ ' ' }
							{ result.unmatched.join( ', ' ) }
						</div>
					) }
					{ !! result.items?.length &&
						result.truncated === false &&
						result.unmatched?.length === 0 && (
							<DraftButton call={ toolCallId } />
						) }
				</div>
				<Options items={ result.follow_ups } />
			</>
		) : null,
} );

function HandoffCard( { summary, call }: { summary: string; call: string } ) {
	const { config, auth, current, busy } = useActions();
	const existing = auth.contacts?.find(
		( record ) => record.tool_call_id === call
	);
	const [ started ] = useState( () => Math.floor( Date.now() / 1000 ) );
	const [ state, setState ] = useState<
		'ready' | 'sending' | 'error' | 'later' | 'sent'
	>( existing ? 'sent' : 'ready' );
	const [ email, setEmail ] = useState( existing?.email || auth.email || '' );
	const [ receipt, setReceipt ] = useState( existing?.order_number || '' );
	const [ consent, setConsent ] = useState( false );
	const consentId = useId();
	const emailId = useId();
	const [ prior, setPrior ] = useState< ExistingHandoff >();
	const widget = useTransferWidget(
		'genie_contact',
		! auth.email && state !== 'sent' && ! prior,
		String( auth.conversation_id )
	);
	if ( prior ) {
		return (
			<section role="status" className="g-fault">
				<span>
					{ sprintf(
						/* translators: %s is the number of the inquiry already received. */
						__(
							'We already received inquiry #%s. Your changes were not saved. To add details, email our team and include the inquiry number.',
							'linker-tools'
						),
						prior.number
					) }
				</span>
				<a className="g-link" href={ 'mailto:' + prior.contact }>
					{ prior.contact }
				</a>
			</section>
		);
	}
	return (
		<section className="g-handoff">
			<div>
				<div className="g-handoff-kicker">Linker · Barleben</div>
				<div className="g-handoff-h">
					{ __( 'Talk to our engineering team', 'linker-tools' ) }
				</div>
			</div>
			{ summary && <div>{ summary }</div> }
			{ state === 'sent' ? (
				<div role="status" className="g-handoff-ok">
					{ __( 'Inquiry received', 'linker-tools' ) } #{ receipt } ·{ ' ' }
					{ email }
				</div>
			) : (
				<form
					className="g-handoff-form"
					onSubmit={ async ( event ) => {
						event.preventDefault();
						if ( ! consent || busy || state === 'sending' ) {
							return;
						}
						const form = event.currentTarget;
						if (
							! auth.email &&
							widget.wait( () => form.requestSubmit() )
						) {
							return;
						}
						const website = new window.FormData( form ).get(
							'website'
						);
						setState( 'sending' );
						try {
							const { cap } = await current();
							const response = await post< {
								ok: boolean;
								order_number: string;
								status: string;
							} >(
								config,
								'handoff',
								{
									...( widget.token.current
										? {
												'cf-turnstile-response':
													widget.token.current,
											}
										: {} ),
									email: email.trim(),
									consent: '1',
									website,
									started_at: started,
									page_url:
										location.origin + location.pathname,
									tool_call_id: call,
								},
								{ 'X-Linker-Chat-Cap': cap }
							);
							if (
								! response.ok ||
								response.status !== 'received'
							) {
								throw new Error( 'No receipt' );
							}
							setReceipt( response.order_number );
							setState( 'sent' );
							window.linkerTrack?.( 'generate_lead', {
								lead_surface: 'genie_contact',
							} );
						} catch ( error ) {
							if ( error instanceof ExistingHandoff ) {
								setPrior( error );
								return;
							}
							widget.refresh();
							setState(
								error instanceof Error &&
									error.message === '429'
									? 'later'
									: 'error'
							);
						}
					} }
				>
					<input
						hidden
						type="text"
						name="website"
						autoComplete="off"
						tabIndex={ -1 }
					/>
					<label className="g-handoff-email" htmlFor={ emailId }>
						{ __( 'Business email', 'linker-tools' ) }
					</label>
					<input
						id={ emailId }
						type="email"
						className="g-handoff-in"
						autoComplete="email"
						required
						readOnly={ !! auth.email }
						disabled={ state === 'sending' }
						value={ email }
						onChange={ ( e ) => setEmail( e.target.value ) }
					/>
					<label className="g-handoff-consent" htmlFor={ consentId }>
						<input
							id={ consentId }
							type="checkbox"
							required
							checked={ consent }
							onChange={ ( e ) => setConsent( e.target.checked ) }
						/>{ ' ' }
						{ __(
							'I agree to share this conversation and my solution draft with Linker so the team can contact me.',
							'linker-tools'
						) }
					</label>
					{ ! auth.email && <div ref={ widget.container } /> }
					<button
						className="g-handoff-sub"
						type="submit"
						disabled={ busy || ! consent || state === 'sending' }
					>
						{ __( 'Send to Linker', 'linker-tools' ) }
					</button>
					{ ( state === 'error' || state === 'later' ) && (
						<span className="g-handoff-err" role="alert">
							{ state === 'later'
								? __(
										'Please wait a minute before trying again.',
										'linker-tools'
									)
								: __(
										'We could not confirm receipt. Please try again.',
										'linker-tools'
									) }
						</span>
					) }
				</form>
			) }
			{ config.whatsappUrl && (
				<a
					className="g-handoff-wa"
					href={ config.whatsappUrl }
					target="_blank"
					rel="noopener noreferrer"
				>
					WhatsApp ↗
				</a>
			) }
		</section>
	);
}

function Transfer( {
	kind,
	summary,
	call,
}: {
	kind: string;
	summary: string;
	call: string;
} ) {
	const { auth, config, busy } = useActions();
	// The native inquiry preview must read the revision committed at stream finish.
	const [ ready, setReady ] = useState( ! busy );
	useEffect( () => {
		if ( ! busy ) {
			setReady( true );
		}
	}, [ busy ] );
	if ( ! ready ) {
		return kind === 'handoff' && summary ? (
			<div className="g-ai-card" role="status">
				{ summary }
			</div>
		) : null;
	}
	if ( kind === 'inquiry' ) {
		const existing = auth.inquiries?.find(
			( record ) => record.tool_call_id === call
		);
		if ( existing ) {
			return (
				<section className="g-ai-card linker-genie-inquiry--sent">
					{ __(
						'Your inquiry is with the Linker team',
						'linker-tools'
					) }{ ' ' }
					#{ existing.order_number } · { existing.email }
				</section>
			);
		}
		return (
			<fieldset className="g-transfer" disabled={ busy }>
				<InquiryCard
					inquiryUrl={ config.inquiryUrl }
					nonce={ config.restNonce }
					page={ config.page }
					locale={ config.locale }
					conversation={ auth.conversation_id }
					toolCallId={ call }
				/>
			</fieldset>
		);
	}
	return <HandoffCard call={ call } summary={ summary } />;
}
const TransferUI = makeAssistantToolUI<
	unknown,
	FollowUps & { kind: string; summary: string }
>( {
	toolName: 'open_b2b_handoff_or_draft_inquiry',
	display: 'standalone',
	render: ( { result, toolCallId } ) =>
		result?.kind ? (
			<>
				<Transfer
					call={ toolCallId }
					kind={ result.kind }
					summary={ result.summary }
				/>
				<Options items={ result.follow_ups } />
			</>
		) : null,
} );

export function Cards() {
	return (
		<>
			<ProductsUI />
			<CompareUI />
			<DocumentsUI />
			<PrefillUI />
			<PartsCard />
			<TransferUI />
		</>
	);
}
