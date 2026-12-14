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

export function useTurnRecovery(
	chat: UseChatHelpers< UIMessage >,
	config: GenieConfig,
	context: React.MutableRefObject< Context >,
	token: React.MutableRefObject< Session >,
	restore: ( restored: Session ) => void
) {
	const retry = useRef< () => void >();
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
				const fresh = await session( config, source, Number( id ) );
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
	const limit = error instanceof ChatRateLimit ? error.retryAt : undefined;
	return {
		retry: () => retry.current?.(),
		retryAt: current && ! current.checking ? current.retryAt : limit,
		checking: !! current?.checking,
		unconfirmed: !! current && ! current.checking,
	};
}
