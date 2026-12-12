import { DefaultChatTransport, type UIMessage, type UIMessageChunk } from 'ai';
import type { GenieConfig } from './config';
import type { Locale } from './types';
import type { PageContext } from './api/turn';
import { genieFetch } from './api/restFetch';

interface Receipt {
	tool_call_id: string;
	order_number: string;
	email: string;
}
export interface Session {
	contacts?: Receipt[];
	inquiries?: Receipt[];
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

export async function post< T >(
	config: GenieConfig,
	path: string,
	body: object,
	headers: Record< string, string > = {}
) {
	const response = await genieFetch(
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
	id?: number
) {
	const value = await post< Session >(
		config,
		'session-cap',
		{
			locale: config.locale,
			page: context.page,
			...( id ? { conversation_id: id } : {} ),
		},
		context.plannerNonce
			? { 'X-Linker-Planner-Nonce': context.plannerNonce }
			: {}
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
		fetch: fetcher,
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
