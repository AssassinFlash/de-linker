import { genieFetch } from './restFetch';
import type { Locale } from '../types';
import { resourceFetch } from '../../protection/request';

type Fetch = typeof fetch;
/**
 * The page a turn comes from (includes/Genie/PageContext.php, #234): its
 * type, address and title and the IDs of what it shows. The proxy keeps
 * only these keys and fills a solution draft's products itself.
 */
export interface PageContext {
	type: string;
	url?: string;
	title?: string;
	product_id?: number;
	post_id?: number;
	category_id?: number;
	/**
	 * The customer's own saved solution (#496), added when the design report's
	 * "Ask Genie" saved it and opened the dock. The service's read-solution
	 * ability checks the owner; a guest's solution has no post and no id.
	 */
	solution_id?: number;
	planning_project_id?: string;
	planning_revision?: number;
	planning_run_ids?: string[];
	planning_unsaved?: boolean;
}
/** One row of the history rail. */
export interface ConversationSummary {
	id: number;
	title: string;
	updated: string;
}

export interface ConversationList {
	currentId: number;
	conversations: ConversationSummary[];
	/**
	 * False when the history route failed. An empty list with `ok` is a
	 * visitor who has no earlier conversation; the rail must not say that
	 * when the request itself failed.
	 */
	ok: boolean;
}

/**
 * The conversations this visitor may continue.
 *
 * An empty answer is an empty rail. This never opens a conversation.
 *
 * @param url     History route.
 * @param nonce   wp_rest nonce.
 * @param fetcher Fetch for tests.
 */
export async function listConversations(
	url: string,
	nonce: string,
	fetcher: Fetch = genieFetch
): Promise< ConversationList > {
	const failed = { currentId: 0, conversations: [], ok: false };
	try {
		const response = await resourceFetch( fetcher, url, {
			credentials: 'same-origin',
			cache: 'no-store',
			headers: nonce ? { 'X-WP-Nonce': nonce } : undefined,
		} );
		if ( ! response.ok ) {
			return failed;
		}
		const body = ( await response.json() ) as {
			current_id?: number;
			conversations?: ConversationSummary[];
		};
		return {
			currentId: body.current_id ?? 0,
			conversations: ( body.conversations ?? [] ).filter(
				( item ) => item && typeof item.id === 'number' && item.title
			),
			ok: true,
		};
	} catch {
		return failed;
	}
}

/**
 * Continues one conversation, or opens a new one when `id` is omitted.
 *
 * The proxy writes the cookie both surfaces read, so the dock and the
 * workspace share the thread this returns.
 *
 * @param url     History route.
 * @param nonce   wp_rest nonce.
 * @param id      Conversation to continue; omit to open a new one.
 * @param fetcher Fetch for tests.
 */
export async function selectConversation(
	url: string,
	nonce: string,
	id?: number,
	fetcher: Fetch = genieFetch
): Promise< ConversationList > {
	const response = await resourceFetch( fetcher, url, {
		method: 'POST',
		credentials: 'same-origin',
		cache: 'no-store',
		headers: {
			'Content-Type': 'application/json',
			...( nonce ? { 'X-WP-Nonce': nonce } : {} ),
		},
		body: JSON.stringify( id ? { id } : {} ),
	} );
	if ( ! response.ok ) {
		throw new Error( `conversation ${ response.status }` );
	}
	const body = ( await response.json() ) as {
		conversation_id?: number;
		conversations?: ConversationSummary[];
	};
	return {
		currentId: body.conversation_id ?? 0,
		conversations: body.conversations ?? [],
		ok: true,
	};
}

/**
 * Clears one of the visitor's conversations and answers the list without it.
 *
 * @param url     History route.
 * @param nonce   wp_rest nonce.
 * @param id      Conversation to clear.
 * @param fetcher Fetch for tests.
 */
export async function deleteConversation(
	url: string,
	nonce: string,
	id: number,
	fetcher: Fetch = genieFetch
): Promise< ConversationList > {
	const response = await resourceFetch( fetcher, `${ url }/${ id }`, {
		method: 'DELETE',
		credentials: 'same-origin',
		cache: 'no-store',
		headers: nonce ? { 'X-WP-Nonce': nonce } : undefined,
	} );
	if ( ! response.ok ) {
		throw new Error( `delete ${ response.status }` );
	}
	const body = ( await response.json() ) as {
		current_id?: number;
		conversations?: ConversationSummary[];
	};

	return {
		currentId: body.current_id ?? 0,
		conversations: body.conversations ?? [],
		ok: true,
	};
}

/**
 * How an email request, or a confirmation link, ended: the same words as
 * ConversationMail's outcome constants (includes/Genie/ConversationMail.php),
 * one definition on this side. `confirm` is a guest's request: the link went
 * to the typed address.
 */
export const EMAIL_OUTCOMES = [
	'sent',
	'confirm',
	'pending',
	'invalid',
	'unknown',
	'empty',
	'expired',
	'unavailable',
] as const;
export type EmailOutcome = ( typeof EMAIL_OUTCOMES )[ number ];

/**
 * The outcome a word names, `unavailable` for any other word.
 * @param word
 */
export function emailOutcome( word: unknown ): EmailOutcome {
	return ( EMAIL_OUTCOMES as readonly unknown[] ).includes( word )
		? ( word as EmailOutcome )
		: 'unavailable';
}

/** The result of the handoff and its destination. */
export interface EmailResult {
	outcome: EmailOutcome;
	/** The address it concerns (the account's for a signed-in customer). */
	to: string;
}

/** The guest form’s hidden website field. */
export interface EmailGuard {
	website: string;
}

/**
 * Asks for one conversation by email: a signed-in customer's goes to the
 * account's address (`email` is then left out); a guest's typed address
 * first gets a confirmation link.
 *
 * @param url     History route.
 * @param nonce   wp_rest nonce.
 * @param id      Conversation to send.
 * @param locale  Page language: the email's language.
 * @param email   A guest's address.
 * @param guard   A guest's bot-guard fields.
 * @param fetcher Fetch for tests.
 */
export async function emailConversation(
	url: string,
	nonce: string,
	id: number,
	locale: Locale,
	email?: string,
	guard?: EmailGuard,
	fetcher: Fetch = genieFetch
): Promise< EmailResult > {
	try {
		const response = await resourceFetch(
			fetcher,
			`${ url }/${ id }/email`,
			{
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {
					'Content-Type': 'application/json',
					...( nonce ? { 'X-WP-Nonce': nonce } : {} ),
				},
				body: JSON.stringify(
					email ? { locale, email, ...guard } : { locale }
				),
			}
		);
		const body = ( await response.json().catch( () => ( {} ) ) ) as {
			status?: string;
			to?: string;
			code?: string;
		};
		return {
			outcome: emailOutcome(
				response.ok
					? body.status
					: ( body.code ?? '' ).replace( /^linker_genie_email_/, '' )
			),
			to: body.to ?? '',
		};
	} catch {
		return { outcome: 'unavailable', to: '' };
	}
}
