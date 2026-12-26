import { DefaultChatTransport, type UIMessage, type UIMessageChunk } from 'ai';
import type { GenieConfig } from './config';
import type { Locale } from './types';
import type { SentInquiry } from './api/inquiry';
import type { PageContext } from './api/turn';
import { existingPlannerNonce } from './planningWorkspace';
import { genieFetch } from './api/restFetch';
import { resourceFetch } from '../protection/request';
import { hasVisibleReply } from './visibleReply';

interface Receipt {
	tool_call_id: string;
	order_number: string;
	email: string;
	url?: string;
}
export interface Session {
	contacts?: Receipt[];
	inquiries?: ( Receipt & SentInquiry )[];
	cap: string;
	expires_at: number;
	stream_url: string;
	conversation_id: number;
	email: string;
	messages: UIMessage[];
	draft: { product_id: number; quantity: number; name?: string }[];
}
export interface Context {
	page: PageContext;
	plannerNonce?: string;
}

export function siteLink( href?: string ) {
	if ( ! href ) {
		return '';
	}
	try {
		const url = new URL( href, location.href );
		if (
			! [ 'http:', 'https:' ].includes( url.protocol ) ||
			url.username ||
			url.password ||
			( url.origin !== location.origin &&
				url.origin !== 'https://de-linker.com' ) ||
			/^\/(commercial-energy-storage|de\/gewerbespeicher-systeme)(\/|$)/i.test(
				decodeURIComponent( url.pathname )
			)
		) {
			return '';
		}
		return href;
	} catch {
		return '';
	}
}

/** Only a verified native receipt can identify an existing handoff. */
export class ExistingHandoff extends Error {
	constructor(
		readonly number: string,
		readonly contact: string
	) {
		super( 'linker_genie_handoff_received' );
	}
}

/** Both chat and session-cap have a one-minute window in ChatRoutes. */
export class ChatRateLimit extends Error {
	readonly retryAt = Date.now() + 60_000;

	constructor() {
		super( 'linker_genie_rate_limit' );
	}
}

export async function post< T >(
	config: GenieConfig,
	path: string,
	body: object,
	headers: Record< string, string > = {}
) {
	const response = await resourceFetch(
		genieFetch,
		config.restUrl + 'linker/v1/genie/' + path,
		{
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				'Content-Type': 'application/json',
				...( config.restNonce
					? { 'X-WP-Nonce': config.restNonce }
					: {} ),
				...headers,
			},
			body: JSON.stringify( body ),
		}
	);
	if ( ! response.ok ) {
		if ( path === 'session-cap' && response.status === 429 ) {
			throw new ChatRateLimit();
		}
		if ( path === 'handoff' && response.status === 409 ) {
			const refused = await response.json().catch( () => null );
			const { order_number: number, contact } = refused?.data ?? {};
			if (
				refused?.code === 'linker_genie_handoff_received' &&
				typeof number === 'string' &&
				number.trim() &&
				typeof contact === 'string' &&
				/^[^@\s?#]+@[^@\s?#]+$/.test( contact )
			) {
				throw new ExistingHandoff( number, contact );
			}
		}
		throw new Error( String( response.status ) );
	}
	return ( await response.json() ) as T;
}

export async function session(
	config: GenieConfig,
	context: Context,
	id?: number,
	cap?: string
) {
	const plannerNonce =
		context.plannerNonce ??
		( context.page.planning_project_id
			? await existingPlannerNonce( config )
			: undefined );
	const value = await post< Session >(
		config,
		'session-cap',
		{
			locale: config.locale,
			page: context.page,
			...( id ? { conversation_id: id } : {} ),
		},
		{
			...( plannerNonce
				? { 'X-Linker-Planner-Nonce': plannerNonce }
				: {} ),
			...( cap ? { 'X-Linker-Chat-Cap': cap } : {} ),
		}
	);
	if (
		! value.cap ||
		! value.stream_url ||
		! value.conversation_id ||
		( id && id !== value.conversation_id )
	) {
		throw new Error( 'Invalid session' );
	}
	return value;
}

// The native conversation keeps the text and attachment labels, never file bytes.
// These labels identify the saved display copy, not a verified upload.
function savedText( question: UIMessage ) {
	const text = question.parts
		.filter( ( part ) => part.type === 'text' )
		.map( ( part ) => part.text )
		.join( '\n' )
		.trim();
	const attachments = question.parts
		.filter( ( part ) => part.type === 'file' )
		.map( ( file ) => '[' + ( file.filename || 'file' ) + ']' );
	return [ text, ...attachments ].filter( Boolean ).join( '\n' );
}

// The stream's start event and the committed assistant turn share this ID.
async function replyId( conversation: number, question: string ) {
	const digest = await crypto.subtle.digest(
		'SHA-256',
		new TextEncoder().encode( conversation + ':' + question )
	);
	return (
		'genie-' +
		Array.from( new Uint8Array( digest, 0, 16 ), ( n ) =>
			n.toString( 16 ).padStart( 2, '0' )
		).join( '' )
	);
}

export async function matchStoredTurn(
	history: Pick< Session, 'conversation_id' | 'messages' >,
	question: UIMessage,
	partial?: string
) {
	const id = await replyId( history.conversation_id, question.id );
	if ( partial !== undefined && partial !== id ) {
		return 'conflict';
	}
	const { messages } = history;
	const index = messages.findIndex( ( item ) => item.id === question.id );
	if ( index < 0 ) {
		return messages.some( ( item ) => item.id === id )
			? 'conflict'
			: 'missing';
	}
	const saved = messages[ index ];
	const answer = messages[ index + 1 ];
	if (
		saved.role !== 'user' ||
		saved.parts.length !== 1 ||
		saved.parts[ 0 ].type !== 'text' ||
		saved.parts[ 0 ].text !== savedText( question ) ||
		answer?.role !== 'assistant' ||
		answer.id !== id ||
		! hasVisibleReply( answer.parts, siteLink ) ||
		messages.some(
			( item, i ) =>
				( item.id === question.id && i !== index ) ||
				( item.id === id && i !== index + 1 )
		)
	) {
		return 'conflict';
	}
	return 'recorded';
}

// A clean HTTP EOF without the service's commit acknowledgement is still an incomplete turn.
class CommittedTransport extends DefaultChatTransport< UIMessage > {
	protected processResponseStream( stream: ReadableStream< Uint8Array > ) {
		let committed = false;
		return super.processResponseStream( stream ).pipeThrough(
			new TransformStream< UIMessageChunk, UIMessageChunk >( {
				transform( chunk, controller ) {
					if ( chunk.type === 'finish' ) {
						committed = true;
					}
					controller.enqueue( chunk );
				},
				flush() {
					if ( ! committed ) {
						throw new Error( 'Incomplete response' );
					}
				},
			} )
		);
	}
}

export function streamTransport(
	capability: {
		current: () => Promise< Pick< Session, 'stream_url' | 'cap' > >;
	},
	locale: Locale,
	context: { current: Context },
	nonce: string,
	fetcher: typeof fetch = genieFetch
) {
	return new CommittedTransport( {
		async fetch( input, init ) {
			const response = await fetcher( input, init );
			if ( response.status === 429 ) {
				throw new ChatRateLimit();
			}
			return response;
		},
		credentials: 'same-origin',
		async prepareSendMessagesRequest( { id, messages } ) {
			const { stream_url: api, cap } = await capability.current();
			if ( new URL( api, location.href ).origin !== location.origin ) {
				throw new Error( 'Invalid stream origin' );
			}
			const recent = messages.slice( -40 );
			return {
				api,
				headers: {
					'X-Linker-Chat-Cap': cap,
					...( nonce ? { 'X-WP-Nonce': nonce } : {} ),
				},
				body: {
					id,
					locale,
					trigger: 'submit-message',
					page_context: context.current.page,
					messages: recent.map( ( message, i ) =>
						i === recent.length - 1
							? message
							: {
									...message,
									parts: message.parts.filter(
										( part ) => part.type !== 'file'
									),
								}
					),
				},
			};
		},
	} );
}
