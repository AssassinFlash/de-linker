import { useEffect, useRef, useState } from '@wordpress/element';
import type { UIMessage, UseChatHelpers } from '@ai-sdk/react';
import type { GenieConfig } from './config';
import {
	ChatRateLimit,
	matchStoredTurn,
	session,
	type Context,
	type Session,
} from './transport';

/**
 * Share the retry deadline across the composer, actions and retry control.
 *
 * @param retryAt Millisecond timestamp from the refused request.
 */
export function useRetryWindow(
	retryAt?: number
): 'waiting' | 'ready' | undefined {
	const [ elapsed, setElapsed ] = useState< number >();
	useEffect( () => {
		if ( ! retryAt ) {
			return;
		}
		const timer = window.setTimeout(
			() => setElapsed( retryAt ),
			Math.max( 0, retryAt - Date.now() )
		);
		return () => window.clearTimeout( timer );
	}, [ retryAt ] );
	if ( ! retryAt ) {
		return;
	}
	return elapsed === retryAt ? 'ready' : 'waiting';
}

export function useTurnRecovery(
	chat: UseChatHelpers< UIMessage >,
	config: GenieConfig,
	context: React.MutableRefObject< Context >,
	token: React.MutableRefObject< Session >,
	restore: ( restored: Session ) => void
) {
	const retry = useRef< () => void >();
	// A provider or stream can fail after the user turn has been accepted but
	// before the service commits its assistant turn. Retry that exact question
	// once automatically. A ref keeps the recovery bounded when the retry also
	// fails and React re-runs this effect with the same question.
	const automaticRetry = useRef< string >();
	const [ attempt, setAttempt ] = useState< {
		error: Error;
		checking: boolean;
		retryAt?: number;
	} >();
	const { id, error, messages, setMessages, clearError, regenerate } = chat;
	useEffect( () => {
		if ( ! error ) {
			return;
		}
		const last = messages.at( -1 );
		const partial = last?.role === 'assistant' ? last.id : undefined;
		const question = partial ? messages.at( -2 ) : last;
		if ( ! question?.id || question.role !== 'user' ) {
			return;
		}
		const source = context.current;
		let latest = 0;
		let retrying = false;
		const check = async ( requested: boolean ) => {
			if ( retrying || source !== context.current ) {
				return;
			}
			retrying = requested;
			if ( requested ) {
				setAttempt( { error, checking: true } );
			}
			const request = ++latest;
			let retryAt: number | undefined;
			try {
				const fresh = await session(
					config,
					source,
					Number( id ),
					token.current.cap
				);
				const result = await matchStoredTurn(
					fresh,
					question,
					partial
				);
				if (
					request !== latest ||
					source !== context.current ||
					result === 'conflict'
				) {
					return;
				}
				token.current = fresh;
				if ( result === 'recorded' ) {
					setMessages( fresh.messages );
					clearError();
					restore( fresh );
				} else if ( requested ) {
					await regenerate();
				} else if (
					result === 'missing' &&
					! ( error instanceof ChatRateLimit ) &&
					automaticRetry.current !== question.id
				) {
					automaticRetry.current = question.id;
					await regenerate();
				}
			} catch ( cause ) {
				if ( cause instanceof ChatRateLimit ) {
					retryAt = cause.retryAt;
				}
				// Unavailable history cannot authorize a replay. Leave recovery available.
			} finally {
				if ( request === latest ) {
					retrying = false;
					if ( requested || retryAt ) {
						setAttempt( { error, checking: false, retryAt } );
					}
				}
			}
		};
		// A click supersedes the automatic snapshot: the commit may have
		// completed since it was read. Concurrent clicks share one retry.
		retry.current = () => void check( true );
		// A 429 represents a refused request. Do not immediately ask the
		// same service for another session. Explicit retries still verify history.
		if ( ! ( error instanceof ChatRateLimit ) ) {
			void check( false );
		}
		return () => {
			++latest;
			retry.current = undefined;
		};
	}, [
		id,
		error,
		messages,
		setMessages,
		clearError,
		regenerate,
		config,
		context,
		token,
		restore,
	] );
	const current = attempt?.error === error ? attempt : undefined;
	const original = error instanceof ChatRateLimit ? error.retryAt : undefined;
	const limit = useRetryWindow(
		current && ! current.checking ? current.retryAt : original
	);
	return {
		retry: () => retry.current?.(),
		limit,
		checking: !! current?.checking,
		unconfirmed: !! current && ! current.checking,
	};
}
