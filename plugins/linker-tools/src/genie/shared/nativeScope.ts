import { entryStorage, functionalConsent } from './functionalConsent';
import { genieFetch } from '../api/restFetch';
/** Native principal comparison shared by the independently built Hero and dock. */
import type { GenieConfig } from '../config';

type Config = Pick< GenieConfig, 'restUrl' | 'restNonce' >;
export interface NativeScope {
	scope: string;
	/** False means this window can use its editor, but cannot claim stored drafts. */
	persistent: boolean;
}
interface SharedScope {
	memoryTab?: string;
	knownTab?: string;
	generation: number;
	pending: Map< string, Promise< NativeScope > >;
	entries: WeakMap< Promise< NativeScope >, Promise< string > >;
}
const WINDOW_KEY = '__linkerGenieNativeScope';
export const TAB_KEY = 'linker-genie-entry-tab';
/**
 * The entry-context read's budget: 20 seconds, the same native-read budget as
 * Genie's artifact reads (product.ts ARTIFACT_TIMEOUT_MS). The former 5 000 was
 * inherited from a product-metadata deadline that was itself raised to 20 s two
 * days after it was copied (0a5a224c9), and production sampling put 30-way
 * concurrent entry-context at p95 5.003 s — at the old threshold (#901). Any
 * change here is one batch with Conversations::BROWSER_CLAIM_SECONDS, whose
 * sibling-dedup window is this budget.
 */
export const CONTEXT_BUDGET_MS = 20_000;

function shared(): SharedScope {
	const target = window as unknown as Record< string, unknown >;
	if ( ! target[ WINDOW_KEY ] ) {
		target[ WINDOW_KEY ] = {
			generation: 0,
			pending: new Map(),
			entries: new WeakMap(),
		};
	}
	const lifecycleKey = '__linkerGenieNativeScopeLifecycle';
	if ( ! target[ lifecycleKey ] ) {
		const invalidate = () => {
			const state = target[ WINDOW_KEY ] as SharedScope | undefined;
			if ( state ) {
				state.generation += 1;
				state.pending.clear();
			}
		};
		target[ lifecycleKey ] = invalidate;
		window.addEventListener( 'linker-genie-identity-change', invalidate );
	}
	return target[ WINDOW_KEY ] as SharedScope;
}
function tabIdentity(): { tab: string; persistent: boolean } {
	const state = shared();
	if ( state.memoryTab ) {
		return { tab: state.memoryTab, persistent: false };
	}
	try {
		let tab = entryStorage().getItem( TAB_KEY );
		if ( ! tab ) {
			tab = crypto.randomUUID();
			entryStorage().setItem( TAB_KEY, tab );
			if ( entryStorage().getItem( TAB_KEY ) !== tab ) {
				throw new Error( 'tab-readback' );
			}
		}
		const persistent = functionalConsent();
		if ( persistent ) {
			state.knownTab = tab;
		}
		return { tab, persistent };
	} catch {
		state.memoryTab = state.knownTab ?? crypto.randomUUID();
		return { tab: state.memoryTab, persistent: false };
	}
}

async function lookup(
	config: Config,
	generation: number
): Promise< NativeScope > {
	const identity = tabIdentity();
	const controller = new AbortController();
	// The finally block consumes this timer even when the validated response returns early.
	// eslint-disable-next-line @wordpress/no-unused-vars-before-return
	const timer = window.setTimeout(
		() => controller.abort(),
		CONTEXT_BUDGET_MS
	);
	try {
		const response = await genieFetch(
			`${ config.restUrl }linker-ai/v1/genie/entry-context`,
			{
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {
					'Content-Type': 'application/json',
					...( config.restNonce
						? { 'X-WP-Nonce': config.restNonce }
						: {} ),
				},
				body: JSON.stringify( { tab: identity.tab } ),
				signal: controller.signal,
			}
		);
		if ( ! response.ok ) {
			throw new Error( 'entry-context' );
		}
		const result: unknown = await response.json();
		if (
			! result ||
			typeof result !== 'object' ||
			! ( 'scope' in result ) ||
			typeof result.scope !== 'string' ||
			! /^[a-f0-9]{64}$/.test( result.scope ) ||
			generation !== shared().generation
		) {
			throw new Error( 'entry-context' );
		}
		return { scope: result.scope, persistent: identity.persistent };
	} finally {
		window.clearTimeout( timer );
	}
}

/**
 * Coalesce only a cold pending bootstrap. Every fresh send/retry gets its own read.
 * @param config The currently mounted native routes and REST nonce.
 * @param fresh  Always request a new native identity when true.
 */
export function nativeScope(
	config: Config,
	fresh = false
): Promise< NativeScope > {
	const state = shared();
	if ( fresh ) {
		return lookup( config, state.generation );
	}
	const key = `${ config.restUrl }|${ config.restNonce }`;
	const pending = state.pending.get( key );
	if ( pending ) {
		return pending;
	}
	const read = lookup( config, state.generation );
	const settled = () => {
		if ( state.pending.get( key ) === read ) {
			state.pending.delete( key );
		}
	};
	void read.then( settled, settled );
	state.pending.set( key, read );
	return read;
}

/**
 * Allow an in-page handoff without consent. Refuse a failed opted-in write.
 * @param config The currently mounted native routes and REST nonce.
 * @param fresh  Always request a new native identity when true.
 */
export function entryNativeScope(
	config: Config,
	fresh = false
): Promise< string > {
	const read = nativeScope( config, fresh );
	const state = shared();
	const existing = state.entries.get( read );
	if ( existing ) {
		return existing;
	}
	const adapted = read.then( ( identity ) => {
		if ( ! identity.persistent && functionalConsent() ) {
			throw new Error( 'entry-storage' );
		}
		return identity.scope;
	} );
	state.entries.set( read, adapted );
	return adapted;
}

/** Known native lifecycle changes invalidate even a shared in-progress bootstrap. */
export function invalidateNativeScope(): void {
	const state = shared();
	state.generation += 1;
	state.pending.clear();
}
