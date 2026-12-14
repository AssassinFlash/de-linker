<?php
/**
 * Reconcile incoming chat messages with committed history and the prior answer.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Reconcile incoming chat messages with committed history and the prior answer.
 *
 * @phpstan-type StoredMessage array{role: 'user'|'assistant', content: string, compare_product_ids?: array<array-key,mixed>, planning_sources?: array<string, mixed>, id?:string, parts?:list<array<string,mixed>>,revision?:string,turnId?:int,reading_ids?:list<string>}
 */
final class MessageHistory {

	/** Bound the messages retained for one conversation. */
	public const LIMIT = 60;

	/**
	 * The messages to store for this commit, or null when storing them
	 * would drop or fork a turn.
	 *
	 * The stored history includes the previous turn's answer text. That
	 * answer lives only in the stream until the next commit copies it
	 * into the messages (transcript()).
	 *
	 * @param list<array<string, mixed>> $stored_messages Messages already stored.
	 * @param string                     $stored_stream   The previous turn's stream.
	 * @param array<array-key, mixed>    $request_messages The browser's snapshot, including its new user turn.
	 * @return list<StoredMessage>|null
	 */
	public static function committed( array $stored_messages, string $stored_stream, array $request_messages ): ?array {
		$history = self::history( $stored_messages, $stored_stream );
		$request = self::normalize( $request_messages );
		if ( array() === $history ) {
			return self::cap( $request );
		}
		$at = self::find_span( $request, $history );
		if ( null !== $at ) {
			$suffix = array_slice( $request, $at + count( $history ) );
			if ( array() === $suffix ) {
				// The request already is the stored thread. Keep the
				// canonical text; the caller may replace the stream.
				return self::cap( $history );
			}
			if ( self::users_only( $suffix ) ) {
				return self::cap( array_merge( $history, self::collapse_users( $suffix ) ) );
			}
			return null;
		}
		$shared = self::prefix_length( $history, $request );
		$added  = array_slice( $request, $shared );
		$unseen = array_slice( $history, $shared );
		// The response to this turn was lost. The retry sends the stored
		// messages without the answer. Accept it: do not append the
		// question again, and do not answer 409 (#373).
		if ( array() === $added && self::answer_only( $unseen ) ) {
			return self::cap( array_slice( $history, 0, $shared ) );
		}
		// The snapshot branched off an earlier prefix and its only new
		// entries are the user turn it asked. Append that turn. The
		// stored turns stay, in the order they committed. A tail that
		// only repeats the user message already stored (the browser kept
		// a refused question and sent it again) is the same turn.
		if ( array() !== $added && array() !== $unseen && self::users_only( $added ) ) {
			$collapsed = self::collapse_users( $added );
			if ( self::answer_only( $unseen ) && self::repeats_stored_user( $history, $shared, $collapsed ) ) {
				return self::cap( array_slice( $history, 0, $shared ) );
			}
			return self::cap( array_merge( $history, $collapsed ) );
		}
		// The other tab's turns were merged into the middle. This
		// client's own answer is already stored, so the next question is
		// a user tail on top of that, not a fork.
		$tail = self::merged_tail( $history, $request );
		if ( null !== $tail ) {
			return self::cap( array_merge( $history, $tail ) );
		}
		return null;
	}

	/**
	 * Stored messages plus the previous answer, which the stream still holds.
	 *
	 * @param array<array-key, mixed> $stored_messages Stored messages.
	 * @param string                  $stored_stream   Stored stream.
	 * @return list<StoredMessage>
	 */
	public static function history( array $stored_messages, string $stored_stream ): array {
		$history = self::normalize( $stored_messages, true );
		$answer  = self::answer( $stored_stream );
		$text    = $answer['text'];
		if ( '' === $text ) {
			return $history;
		}
		if ( array() !== $history ) {
			$last = $history[ array_key_last( $history ) ];
			if ( 'assistant' === $last['role'] && $last['content'] === $text ) {
				return $history;
			}
		}
		$history[] = array(
			'role'    => 'assistant',
			'content' => $text,
			...( isset( $answer['turnId'] ) ? array( 'turnId' => $answer['turnId'] ) : array() ),
			...( isset( $answer['compare_product_ids'] ) ? array( 'compare_product_ids' => $answer['compare_product_ids'] ) : array() ),
			...( isset( $answer['planning_sources'] ) ? array( 'planning_sources' => $answer['planning_sources'] ) : array() ),
		);
		return $history;
	}

	/**
	 * Message entries the thread keeps: a role and a non-empty content.
	 *
	 * @param array<array-key, mixed> $messages Entries as sent, or as stored.
	 * @param bool                    $from_store Whether these are committed server records.
	 * @return list<StoredMessage>
	 */
	public static function normalize( array $messages, bool $from_store = false ): array {
		$kept = array();
		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) ) {
				continue;
			}
			$content = isset( $message['content'] ) ? (string) $message['content'] : '';
			if ( '' === $content ) {
				continue;
			}
			$role   = ChatMessages::role( $message['role'] ?? '' );
			$source = $from_store && 'assistant' === $role && is_array( $message['planning_sources'] ?? null ) ? $message['planning_sources'] : null;
			if ( $from_store && is_string( $message['id'] ?? null ) && is_array( $message['parts'] ?? null ) && is_string( $message['revision'] ?? null ) ) {
				$kept[] = array(
					'role'     => $role,
					'id'       => $message['id'],
					'content'  => $content,
					'parts'    => array_values( $message['parts'] ),
					'revision' => $message['revision'],
					...( 'user' === $role && is_array( $message['reading_ids'] ?? null ) ? array( 'reading_ids' => array_values( array_filter( $message['reading_ids'], 'is_string' ) ) ) : array() ),
					...( is_int( $message['turnId'] ?? null ) ? array( 'turnId' => $message['turnId'] ) : array() ),
				);
				continue;
			}
			$kept[] = array(
				'role'    => $role,
				'content' => $content,
				...( $from_store && 'assistant' === $role && isset( $message['turnId'] ) && is_int( $message['turnId'] ) && $message['turnId'] > 0 ? array( 'turnId' => $message['turnId'] ) : array() ),
				...( $from_store && 'assistant' === $role && is_array( $message['compare_product_ids'] ?? null ) ? array( 'compare_product_ids' => $message['compare_product_ids'] ) : array() ),
				...( null !== $source ? array( 'planning_sources' => $source ) : array() ),
			);
		}
		return $kept;
	}

	/**
	 * Where `$span` sits in `$request`, preferring the rightmost match so
	 * the stored tail lines up with the end of the snapshot.
	 *
	 * @param array $request Snapshot.
	 * @phpstan-param list<StoredMessage> $request
	 * @param array $span Stored history.
	 * @phpstan-param list<StoredMessage> $span
	 */
	public static function find_span( array $request, array $span ): ?int {
		$width = count( $span );
		$total = count( $request );
		if ( $width < 1 || $width > $total ) {
			return null;
		}
		for ( $start = $total - $width; $start >= 0; --$start ) {
			$matches = true;
			for ( $index = 0; $index < $width; ++$index ) {
				if ( ! self::same_message( $request[ $start + $index ], $span[ $index ] ) ) {
					$matches = false;
					break;
				}
			}
			if ( $matches ) {
				return $start;
			}
		}
		return null;
	}

	/**
	 * How far the two lists are the same from the start.
	 *
	 * @param array $history Stored history.
	 * @phpstan-param list<StoredMessage> $history
	 * @param array $request Snapshot.
	 * @phpstan-param list<StoredMessage> $request
	 */
	public static function prefix_length( array $history, array $request ): int {
		$width = min( count( $history ), count( $request ) );
		$index = 0;
		while ( $index < $width && self::same_message( $history[ $index ], $request[ $index ] ) ) {
			++$index;
		}
		return $index;
	}

	/**
	 * The same turn: equal role, and text that differs only by whitespace.
	 *
	 * The shell joins a turn's text blocks with a space
	 * (`assistantMessage`). A client that folded newlines or repeated
	 * spaces still means that answer. Byte equality made any such gap a
	 * permanent 409 until reload (#373).
	 *
	 * @param array $left One message.
	 * @phpstan-param StoredMessage $left
	 * @param array $right The other.
	 * @phpstan-param StoredMessage $right
	 */
	private static function same_message( array $left, array $right ): bool {
		return $left['role'] === $right['role'] && self::flat( $left['content'] ) === self::flat( $right['content'] );
	}

	/**
	 * Whitespace folded to single spaces, ends trimmed.
	 *
	 * @param string $text Message text.
	 */
	public static function flat( string $text ): string {
		$flat = preg_replace( '/\s+/u', ' ', trim( $text ) );
		return is_string( $flat ) ? $flat : trim( $text );
	}

	/**
	 * True when the only unseen stored entry is the answer in the stream.
	 *
	 * @param array $messages Entries.
	 * @phpstan-param list<StoredMessage> $messages
	 */
	private static function answer_only( array $messages ): bool {
		return 1 === count( $messages ) && 'assistant' === $messages[0]['role'];
	}

	/**
	 * Consecutive user messages with the same text become one.
	 *
	 * A refused turn leaves the question in the browser. The retry appends
	 * it again, so the tail is the question twice and neither was
	 * answered. One of them is the turn (#373).
	 *
	 * @param array $messages Entries.
	 * @phpstan-param list<StoredMessage> $messages
	 * @return list<StoredMessage>
	 */
	private static function collapse_users( array $messages ): array {
		$out = array();
		foreach ( $messages as $message ) {
			$previous = array() === $out ? null : $out[ array_key_last( $out ) ];
			if ( null !== $previous && self::same_message( $previous, $message ) ) {
				continue;
			}
			$out[] = $message;
		}
		return $out;
	}

	/**
	 * True when every new entry repeats the user message the matched
	 * prefix already ends with.
	 *
	 * @param array $history Stored history.
	 * @phpstan-param list<StoredMessage> $history
	 * @param int   $shared    How far the prefix matched.
	 * @param array $collapsed The request's new entries.
	 * @phpstan-param list<StoredMessage> $collapsed
	 */
	private static function repeats_stored_user( array $history, int $shared, array $collapsed ): bool {
		if ( $shared < 1 || array() === $collapsed ) {
			return false;
		}
		$last = $history[ $shared - 1 ];
		if ( 'user' !== $last['role'] ) {
			return false;
		}
		foreach ( $collapsed as $message ) {
			if ( ! self::same_message( $last, $message ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The new user messages at the end of a request whose earlier entries
	 * are this client's own turns, already stored among the peer's.
	 *
	 * Null when an assistant entry is not in the stored history, or when
	 * nothing new was asked. The caller appends the list it returns.
	 *
	 * @param array $history Stored history.
	 * @phpstan-param list<StoredMessage> $history
	 * @param array $request Snapshot.
	 * @phpstan-param list<StoredMessage> $request
	 * @return list<StoredMessage>|null
	 */
	private static function merged_tail( array $history, array $request ): ?array {
		$cursor  = 0;
		$count   = count( $history );
		$pending = array();
		foreach ( $request as $message ) {
			$found = null;
			for ( $index = $cursor; $index < $count; ++$index ) {
				if ( self::same_message( $history[ $index ], $message ) ) {
					$found = $index;
					break;
				}
			}
			if ( null !== $found ) {
				if ( array() !== $pending ) {
					return null;
				}
				$cursor = $found + 1;
				continue;
			}
			if ( 'user' !== $message['role'] ) {
				return null;
			}
			$pending[] = $message;
		}
		if ( array() === $pending ) {
			return null;
		}
		return self::collapse_users( $pending );
	}

	/**
	 * True when every entry is a user message. An assistant entry means
	 * the snapshot carries an answer the store does not have in that place.
	 *
	 * @param array $messages Entries.
	 * @phpstan-param list<StoredMessage> $messages
	 */
	private static function users_only( array $messages ): bool {
		foreach ( $messages as $message ) {
			if ( 'user' !== $message['role'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The newest messages, within LIMIT.
	 *
	 * @param array $messages Entries.
	 * @phpstan-param list<StoredMessage> $messages
	 * @return list<StoredMessage>
	 */
	public static function cap( array $messages ): array {
		if ( count( $messages ) > self::LIMIT ) {
			return array_slice( $messages, -self::LIMIT );
		}
		return $messages;
	}

	/**
	 * The text and the card products of one finished turn's stream; both
	 * empty when it did not finish.
	 *
	 * @param string $stream SSE text.
	 * @return array{text: string, products: list<int>, quantities: array<int, int>, turnId?: int, compare_product_ids?: array<array-key,mixed>, planning_sources?: array<string, mixed>, id?:string, parts?:list<array<string,mixed>>,revision?:string,turnId?:int}
	 */
	public static function answer( string $stream ): array {
		$texts       = array();
		$products    = array();
		$cards       = null;
		$source      = null;
		$actions     = array();
		$quantities  = array();
		$comparisons = array();
		$turn_id     = null;
		$done        = false;
		$accepts     = false;
		foreach ( explode( "\n\n", $stream ) as $event ) {
			if ( 1 !== preg_match( '/^event: (.+)$/m', $event, $name ) || 1 !== preg_match( '/^data: (.+)$/m', $event, $data ) ) {
				continue;
			}
			if ( 'done' === $name[1] ) {
				$done = true;
				continue;
			}
			$block = json_decode( $data[1], true );
			if ( 'meta' === $name[1] ) {
				$turn_id = is_int( $block['turn_id'] ?? null ) && $block['turn_id'] > 0 ? $block['turn_id'] : null;
				$accepts = true === ( $block['accepts_previous_card_quantities'] ?? false );
				continue;
			}
			if ( 'block' !== $name[1] || ! is_array( $block ) ) {
				continue;
			}
			if ( 'compare' === ( $block['type'] ?? '' ) && is_array( $block['product_ids'] ?? null ) ) {
				$comparisons[] = array_values( array_filter( $block['product_ids'], static fn( $id ) => is_int( $id ) && $id > 0 ) );
			}
			if ( 'planning_sources' === ( $block['type'] ?? '' ) ) {
				$source = $block;
			}
			if ( 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
				$texts[] = $block['text'];
			} elseif ( 'handoff' === ( $block['type'] ?? '' ) && is_string( $block['summary'] ?? null ) ) {
				$texts[] = $block['summary'];
			}
			if ( 'cards' === ( $block['type'] ?? '' ) && is_array( $block['product_ids'] ?? null ) ) {
				$cards ??= $block; // The dock and hero display the first cards block.
				foreach ( $block['product_ids'] as $id ) {
					$products[] = (int) $id;
				}
			} elseif ( 'action' === ( $block['type'] ?? '' ) && 'add_to_draft' === ( $block['name'] ?? '' ) ) {
				$id = $block['args']['product_id'] ?? null;
				if ( is_int( $id ) ) {
					$actions[ $id ] = $block['args']['quantity'] ?? 1;
				}
			}
		}
		foreach ( $cards['product_ids'] ?? array() as $id ) {
			if ( is_int( $id ) && $id > 0 ) {
				$quantity          = $cards['quantities'][ $id ] ?? $actions[ $id ] ?? 1;
				$quantities[ $id ] = is_int( $quantity ) && $quantity >= 0 ? $quantity : 0;
			}
		}
		return $done ? array(
			'text'       => implode( ' ', $texts ),
			'products'   => array_values( array_unique( array_filter( $products ) ) ),
			'quantities' => $accepts ? $quantities : array(),
			...( null !== $turn_id ? array( 'turnId' => $turn_id ) : array() ),
			...( array() !== $comparisons ? array( 'compare_product_ids' => $comparisons ) : array() ),
			...( null === $source ? array() : array( 'planning_sources' => $source ) ),
		) : array(
			'text'       => '',
			'products'   => array(),
			'quantities' => array(),
		);
	}
}
