<?php
/**
 * Genie UI messages and their text transcript.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Abilities\ProductCommerce;

/** Only completed service tool results may become interactive history. */
final class ChatMessages {

	/** Placeholder used until the first buyer message supplies a title. */
	public const UNTITLED = 'Genie';
	private const TOOLS   = array(
		'search_ci_products',
		'compare_ci_products',
		'check_compatibility_and_docs',
		'build_configurator_prefill',
		'match_bom_or_nameplate',
		'open_b2b_handoff_or_draft_inquiry',
	);

	/**
	 * Preserve a single completed message. Raw uploads, reasoning, private metadata
	 * and incomplete tools have no place in the persistent conversation.
	 *
	 * @param array<string,mixed> $message One UIMessage from the authenticated callback.
	 * @param string              $role Expected role.
	 * @param string              $revision Woo generation used for this answer.
	 * @return array{role:'user'|'assistant',id:string,content:string,parts:list<array<string,mixed>>,revision:string}|null
	 */
	public static function stored( array $message, string $role, string $revision ): ?array {
		$id = $message['id'] ?? null;
		if ( ! self::identifier( $id ) || ( $message['role'] ?? null ) !== $role || ! is_array( $message['parts'] ?? null ) || count( $message['parts'] ) > 80 ) {
			return null;
		}
		$parts = array();
		$text  = array();
		$notes = array();
		$calls = array();
		foreach ( $message['parts'] as $part ) {
			if ( ! is_array( $part ) ) {
				return null;
			}
			$type = $part['type'] ?? '';
			if ( 'text' === $type && is_string( $part['text'] ?? null ) ) {
				$parts[] = array(
					'type' => 'text',
					'text' => $part['text'],
				);
				$text[]  = $part['text'];
				continue;
			}
			if ( 'step-start' === $type && 'assistant' === $role ) {
				$parts[] = array( 'type' => 'step-start' );
				continue;
			}
			if ( 'assistant' !== $role || 'output-available' !== ( $part['state'] ?? null )
				|| ! self::identifier( $part['toolCallId'] ?? null ) || ! is_array( $part['output'] ?? null ) ) {
				return null;
			}
			$name = 'dynamic-tool' === $type ? ( $part['toolName'] ?? '' ) : ( is_string( $type ) && str_starts_with( $type, 'tool-' ) ? substr( $type, 5 ) : '' );
			if ( ! in_array( $name, self::TOOLS, true ) || isset( $calls[ $part['toolCallId'] ] ) ) {
				return null;
			}
			if ( ! empty( $part['output']['error'] ) || false === ( $part['output']['ok'] ?? null ) ) {
				return null;
			}
			$output                       = self::without_prices( $part['output'] );
			$calls[ $part['toolCallId'] ] = self::visible_tool( $name, $output );
			$parts[]                      = array(
				'type'       => 'tool-' . $name,
				'toolCallId' => $part['toolCallId'],
				'state'      => 'output-available',
				'input'      => self::without_prices( is_array( $part['input'] ?? null ) ? $part['input'] : array() ),
				'output'     => $output,
			);
			if ( is_string( $output['summary'] ?? null ) ) {
				$notes[] = $output['summary'];
			}
			foreach ( (array) ( $output['items'] ?? $output['models'] ?? array() ) as $item ) {
				$notes[] = (string) ( $item['model'] ?? $item['sku'] ?? $item['title'] ?? '' );
			}
		}
		$content = trim( implode( "\n", $text ) );
		if ( '' === $content ) {
			if ( ! in_array( true, $calls, true ) ) {
				return null;
			}
			$content = trim( implode( "\n", array_filter( $notes ) ) );
		}
		return array(
			'role'     => self::role( $role ),
			'id'       => (string) $id,
			'content'  => '' !== $content ? $content : self::UNTITLED,
			'parts'    => $parts,
			'revision' => $revision,
		);
	}

	/**
	 * A message without text must contain a result the corresponding card can show.
	 *
	 * @param string              $name Tool name.
	 * @param array<string,mixed> $output Public data after price filtering.
	 */
	private static function visible_tool( string $name, array $output ): bool {
		$summary = is_string( $output['summary'] ?? null ) && '' !== trim( $output['summary'] );
		return match ( $name ) {
			'search_ci_products' => ! empty( $output['items'] ),
			'compare_ci_products' => is_array( $output['models'] ?? null ) && count( $output['models'] ) >= 2 && ! empty( $output['rows'] ),
			'check_compatibility_and_docs' => $summary || ! empty( $output['citations'] ),
			'match_bom_or_nameplate' => $summary || ! empty( $output['items'] ) || ! empty( $output['unmatched'] ),
			'open_b2b_handoff_or_draft_inquiry' => in_array( $output['kind'] ?? null, array( 'handoff', 'inquiry' ), true ),
			'build_configurator_prefill' => $summary || ( is_string( $output['url'] ?? null ) && '' !== trim( $output['url'] ) ),
			default => false,
		};
	}

	/** Validate an opaque SDK identifier.
	 *
	 * @param mixed $id UI message or tool call ID.
	 */
	private static function identifier( mixed $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/\A[a-zA-Z0-9_.:-]{1,160}\z/', $id );
	}

	/**
	 * Never reuse a price or authorization returned to a different session.
	 *
	 * @param array<array-key,mixed> $data Tool arguments or result.
	 * @return array<array-key,mixed>
	 */
	private static function without_prices( array $data ): array {
		unset( $data['price'], $data['price_line'], $data['price_html'], $data['price_reason'], $data['prices'], $data['proof'], $data['draft_proofs'], $data['user_context'] );
		if ( isset( $data['price_visible'] ) ) {
			$data['price_visible'] = false;
		}
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = self::without_prices( $value );
			}
		}
		return $data;
	}

	/**
	 * Restore old text-only messages and all still-current tool cards. The service
	 * receives no price data in its history. Approved browsers read today's Woo price.
	 *
	 * @param list<array<string,mixed>> $messages Trusted stored records.
	 * @param string                    $revision Current Woo generation.
	 * @param string                    $locale Page language or empty for a service read.
	 * @param array                     $receipts Browser-only authorized receipts.
	 * @phpstan-param array<string,list<array<string,mixed>>> $receipts
	 * @return list<array<string,mixed>>
	 */
	public static function view( array $messages, string $revision, string $locale = '', array $receipts = array() ): array {
		$prices   = '' !== $locale && PublicationGuard::sees_prices();
		$products = array();
		$view     = array();
		foreach ( $messages as $i => $message ) {
			$parts = array();
			foreach ( $message['parts'] ?? array() as $part ) {
				if ( isset( $part['toolCallId'] ) ) {
					if ( '' === $revision || ( $message['revision'] ?? '' ) !== $revision || 'output-available' !== ( $part['state'] ?? '' ) ) {
						$receipt = self::receipt_text( $part, $receipts, $locale, $messages[ $i - 1 ]['id'] ?? '', $message['id'] ?? '' );
						if ( null !== $receipt ) {
							$parts[] = array(
								'type' => 'text',
								'text' => $receipt,
							);
						}
						continue;
					}
					// Older records can predate price removal at write time.
					$part = self::without_prices( $part );
					if ( empty( $part['input'] ) ) {
						$part['input'] = new \stdClass();
					}
					foreach ( $part['output']['items'] ?? array() as $index => $item ) {
						$id = (int) ( $item['product_id'] ?? 0 );
						if ( $prices && $id > 0 && class_exists( ProductCommerce::class ) ) {
							$products[ $id ] ??= ProductCommerce::of( $id, null, 'de' === $locale ? 'de' : 'en' );
							$current           = $products[ $id ];
							if ( $current['price_visible'] ) {
								$part['output']['items'][ $index ] = $current + $item;
							}
						}
					}
				}
				$parts[] = $part;
			}
			if ( ! array_filter( $parts, static fn( array $part ): bool => 'step-start' !== $part['type'] ) ) {
				// Tool-only content comes from removed cards. Legacy text has no parts.
				$text  = empty( $message['parts'] ) ? $message['content'] : (
					'de' === $locale ? 'Dieses Ergebnis ist nicht mehr aktuell. Bitte fragen Sie erneut.' : 'This result is out of date. Please ask again.'
				);
				$parts = array(
					array(
						'type' => 'text',
						'text' => $text,
					),
				);
			}
			$view[] = array(
				'id'    => $message['id'] ?? 'legacy-' . $i . '-' . substr( hash( 'sha256', $message['content'] ), 0, 16 ),
				'role'  => $message['role'],
				'parts' => $parts,
				...( '' !== $locale && isset( $message['turnId'] ) ? array( 'metadata' => array( 'turn_id' => $message['turnId'] ) ) : array() ),
			);
		}
		return $view;
	}

	/**
	 * Readable staff evidence from the saved tool output. Only named display
	 * fields are included. Credentials, prices and raw JSON stay out of review.
	 *
	 * @param list<array<string,mixed>> $parts Stored answer parts.
	 */
	public static function review( array $parts ): string {
		$lines = array();
		foreach ( $parts as $part ) {
			$output = $part['output'] ?? array();
			if ( is_string( $output['summary'] ?? null ) ) {
				$lines[] = $output['summary'];
			}
			foreach ( $output['items'] ?? $output['models'] ?? array() as $item ) {
				$line   = array();
				$sku    = (string) ( $item['sku'] ?? '' );
				$name   = (string) ( $item['model'] ?? $item['title'] ?? $sku );
				$line[] = isset( $item['quantity'] ) ? (int) $item['quantity'] . ' × ' . $name : $name;
				$line[] = $sku === $name ? '' : $sku;
				foreach ( $item['key_specs'] ?? array() as $spec ) {
					$line[] = trim( (string) ( $spec['label'] ?? '' ) . ' ' . (string) ( $spec['value'] ?? '' ) );
				}
				$lines[] = implode( ' · ', array_filter( $line ) );
			}
			foreach ( $output['rows'] ?? array() as $row ) {
				$line = array( (string) ( $row['parameter'] ?? '' ) );
				foreach ( $row['values'] ?? array() as $name => $value ) {
					$line[] = $name . ' ' . $value;
				}
				$lines[] = implode( ' · ', array_filter( $line ) );
			}
			foreach ( $output['citations'] ?? array() as $citation ) {
				$lines[] = (string) ( $citation['title'] ?? '' ) . ' · ' . (string) ( $citation['page_url'] ?? '' );
			}
		}
		return implode( "\n", array_filter( $lines ) );
	}

	/**
	 * A tool-only message's stored content is generated from the cards. Use
	 * actual text parts here so a withdrawn card cannot return as fallback text.
	 * Keep explicit text and add only the display lines it did not already say.
	 *
	 * @param array<string,mixed> $message An assistant message from the owned thread.
	 * @param string              $revision Authority at capture or source recheck.
	 * @return array{role:'assistant',content:string,products:list<int>}
	 */
	public static function mail( array $message, string $revision ): array {
		$text    = array();
		$tools   = array();
		$current = '' !== $revision && ( $message['revision'] ?? null ) === $revision;
		foreach ( $message['parts'] as $part ) {
			if ( 'text' === $part['type'] ) {
				$text[] = $part['text'];
			} elseif ( $current && 'output-available' === ( $part['state'] ?? null ) && isset( $part['toolCallId'] ) ) {
				$tools[] = $part;
			}
		}
		$content = trim( implode( "\n", $text ) );
		$known   = array_fill_keys( array_map( 'trim', explode( "\n", $content ) ), true );
		foreach ( explode( "\n", self::review( $tools ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && ! isset( $known[ $line ] ) ) {
				$content       .= "\n" . $line;
				$known[ $line ] = true;
			}
		}
		return array(
			'role'     => 'assistant',
			'content'  => trim( $content ),
			'products' => self::products( array( 'parts' => $tools ) ),
		);
	}

	/**
	 * Only display fields from the latest saved selection tools. The invitation
	 * on a handoff card is never a description of the customer's project.
	 *
	 * @param list<array<string,mixed>> $messages Current authorized UI messages.
	 * @return list<string>
	 */
	public static function selections( array $messages ): array {
		$selected = array();
		foreach ( array_reverse( $messages ) as $message ) {
			if ( 'assistant' !== ( $message['role'] ?? '' ) ) {
				continue;
			}
			foreach ( $message['parts'] ?? array() as $part ) {
				$output = $part['output'] ?? array();
				$type   = $part['type'] ?? '';
				if ( 'tool-build_configurator_prefill' === $type && is_string( $output['summary'] ?? null ) ) {
					$selected[] = mb_substr( trim( $output['summary'] ), 0, 200 );
				}
				if ( ! in_array( $type, array( 'tool-compare_ci_products', 'tool-search_ci_products', 'tool-match_bom_or_nameplate' ), true ) ) {
					continue;
				}
				foreach ( $output['items'] ?? $output['models'] ?? array() as $item ) {
					$model = trim( (string) ( $item['model'] ?? $item['sku'] ?? $item['title'] ?? '' ) );
					if ( '' !== $model ) {
						$selected[] = ( isset( $item['quantity'] ) ? (int) $item['quantity'] . ' × ' : '' ) . mb_substr( $model, 0, 100 );
					}
				}
			}
		}
		return array_slice( array_unique( array_filter( $selected ) ), 0, 8 );
	}

	/**
	 * Bind the native receipt to the confirmed tool, independently of the
	 * rolling history limit or subsequent replies.
	 *
	 * @param list<array<string,mixed>> $messages Owned stored messages.
	 * @param string                    $kind Handoff or inquiry.
	 * @param mixed                     $tool Required except for legacy inquiries.
	 * @param bool                      $unique Require a single possible card for legacy recovery.
	 * @return array<string,string>
	 */
	public static function anchor( array $messages, string $kind, mixed $tool, bool $unique = false ): array {
		if ( ( 'handoff' === $kind || null !== $tool ) && ! self::identifier( $tool ) ) {
			return array();
		}
		$anchor = array();
		for ( $index = count( $messages ) - 1; $index > 0; --$index ) {
			$message = $messages[ $index ];
			$user    = $messages[ $index - 1 ];
			if ( 'assistant' !== ( $message['role'] ?? '' ) || empty( $message['id'] ) || 'user' !== ( $user['role'] ?? '' ) || empty( $user['id'] ) ) {
				continue;
			}
			foreach ( $message['parts'] ?? array() as $part ) {
				if ( null !== $tool && ( $part['toolCallId'] ?? null ) !== $tool ) {
					continue;
				}
				if ( 'tool-open_b2b_handoff_or_draft_inquiry' !== ( $part['type'] ?? '' ) || 'output-available' !== ( $part['state'] ?? '' ) ||
					( $part['output']['kind'] ?? '' ) !== $kind || empty( $part['toolCallId'] ) ) {
					if ( null !== $tool ) {
						return array();
					}
					continue;
				}
				if ( array() !== $anchor ) {
					return array(); // A duplicated call ID is ambiguous.
				}
				$anchor = array(
					'assistant_message_id' => $message['id'],
					'user_message_id'      => $user['id'],
					'tool_call_id'         => $part['toolCallId'],
				);
				if ( null === $tool && ! $unique ) {
					return $anchor;
				}
			}
		}
		return $anchor;
	}

	/**
	 * A native receipt for one confirmed card cannot acknowledge another.
	 *
	 * @param array<string,mixed> $previous Private receipt.
	 * @param array<string,mixed> $note Requested confirmation.
	 */
	public static function same_card( array $previous, array $note ): bool {
		foreach ( array( 'user_message_id', 'assistant_message_id', 'tool_call_id' ) as $key ) {
			if ( ( $previous[ $key ] ?? null ) !== ( $note[ $key ] ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Replace an expired invitation with a receipt, never an actionable tool.
	 *
	 * @param array<string,mixed> $part Original invitation.
	 * @param array               $receipts Owner-checked native receipts.
	 * @phpstan-param array<string,list<array<string,mixed>>> $receipts
	 * @param string              $locale Browser language only.
	 * @param string              $question Original user message.
	 * @param string              $answer Original assistant message.
	 */
	public static function receipt_text( array $part, array $receipts, string $locale, string $question, string $answer ): ?string {
		if ( '' === $locale || ! is_string( $part['toolCallId'] ?? null ) || 'tool-open_b2b_handoff_or_draft_inquiry' !== ( $part['type'] ?? '' ) || 'output-available' !== ( $part['state'] ?? '' ) ) {
			return null;
		}
		$kind = $part['output']['kind'] ?? '';
		if ( ! in_array( $kind, array( 'handoff', 'inquiry' ), true ) || '' === $question || '' === $answer ) {
			return null;
		}
		$anchor = array(
			'user_message_id'      => $question,
			'assistant_message_id' => $answer,
			'tool_call_id'         => $part['toolCallId'],
		);
		foreach ( $receipts[ $kind ] ?? array() as $receipt ) {
			$number = $receipt['order_number'] ?? '';
			if ( self::same_card( $anchor, $receipt ) && is_string( $number ) && preg_match( '/\A[a-zA-Z0-9._-]{1,64}\z/', $number ) ) {
				return 'de' === $locale ? 'Ihre Anfrage Nr. ' . $number . ' ist bei uns eingegangen.' : 'We received your inquiry #' . $number . '.';
			}
		}
		return null;
	}

	/**
	 * The product references of each individual answer for the transcript and team.
	 *
	 * @param array<string,mixed> $message Trusted stored message.
	 * @return list<int>
	 */
	public static function products( array $message ): array {
		$ids = array();
		foreach ( $message['parts'] ?? array() as $part ) {
			foreach ( $part['output']['items'] ?? $part['output']['models'] ?? array() as $item ) {
				if ( is_int( $item['product_id'] ?? null ) && $item['product_id'] > 0 ) {
					$ids[] = $item['product_id'];
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Derive an exact list from a single saved tool call. A browser cannot supply
	 * quantities or add a row outside the offer. A BOM must be complete.
	 *
	 * @param array<string,mixed> $part Stored tool part.
	 * @param int                 $product Single product ID, zero for a BOM.
	 * @return list<array{product_id:int,quantity:int}>
	 */
	public static function lines( array $part, int $product ): array {
		$bom = 'tool-match_bom_or_nameplate' === $part['type'];
		if ( $bom && ( 0 !== $product || array() !== ( $part['output']['unmatched'] ?? null ) || false !== ( $part['output']['truncated'] ?? null ) ) ) {
			return array();
		}
		if ( ! $bom && ( 0 === $product || 'tool-search_ci_products' !== $part['type'] ) ) {
			return array();
		}
		$lines = array();
		foreach ( $part['output']['items'] ?? array() as $item ) {
			$id = $item['product_id'] ?? null;
			if ( $product > 0 && $product !== $id ) {
				continue;
			}
			$line = $item['draft_action_payload'] ?? null;
			$qty  = $line['quantity'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || ( $line['product_id'] ?? null ) !== $id || ! is_int( $qty ) || $qty < 1 || ( $bom && ( $item['quantity'] ?? null ) !== $qty ) ) {
				return array();
			}
			$lines[] = array(
				'product_id' => $id,
				'quantity'   => $qty,
			);
		}
		return $lines;
	}

	/**
	 * A message's role: `assistant`, or `user` for anything else. The one
	 * place the thread decides it.
	 *
	 * @param mixed $role The role as sent.
	 * @return 'user'|'assistant'
	 */
	public static function role( mixed $role ): string {
		return 'assistant' === $role ? 'assistant' : 'user';
	}
}
