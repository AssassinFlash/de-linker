import { useEffect, useRef, useState } from '@wordpress/element';
import type { UIMessage, UseChatHelpers } from '@ai-sdk/react';
import type { GenieConfig } from './config';
import {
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
			} catch {
				// Unavailable history cannot authorize a replay. Leave recovery available.
			} finally {
				if ( request === latest ) {
					retrying = false;
					if ( requested ) {
						setAttempt( { error, checking: false } );
					}
				}
			}
		};
		// A click supersedes the automatic snapshot: the commit may have
		// completed since it was read. Concurrent clicks share one retry.
		retry.current = () => void check( true );
		void check( false );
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
	return {
		retry: () => retry.current?.(),
		checking: !! current?.checking,
		unconfirmed: !! current && ! current.checking,
	};
}
