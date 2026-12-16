<?php
/**
 * Customer questions and equipment attached to a confirmed Genie contact.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Use the current published cards, leaving the original transcript intact. */
final class HandoffContext {

	/**
	 * A handoff shortcut is recorded as the newest user turn. Match it to
	 * the suggestions on the preceding answer without depending on UI copy.
	 *
	 * @param list<array<string,mixed>> $messages Current authorized UI messages.
	 * @param string[]                  $summary Recent customer messages, newest first.
	 * @phpstan-param list<string> $summary
	 * @return list<string>
	 */
	public static function questions( array $messages, array $summary ): array {
		$prior = $messages[ count( $messages ) - 3 ] ?? null;
		if ( count( $summary ) > 1 && 'assistant' === ( $prior['role'] ?? '' ) ) {
			foreach ( $prior['parts'] ?? array() as $part ) {
				$options = $part['output']['follow_ups'] ?? null;
				if ( is_array( $options ) && in_array( $summary[0], $options, true ) ) {
					return array_slice( $summary, 1 );
				}
			}
		}
		return $summary;
	}

	/**
	 * Only display fields from the latest saved selection tools. The invitation
	 * on a handoff card is never a description of the customer's project.
	 *
	 * @param list<array<string,mixed>> $messages Current authorized UI messages.
	 * @return array{selections:list<string>,discussed_models:list<string>}
	 */
	public static function equipment( array $messages ): array {
		$selected = array();
		$models   = array();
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
					// A missing catalogue model can be represented by the card title.
					$identifier = trim( (string) ( $item['model'] ?? '' ) );
					if ( '' === $identifier || ( $item['title'] ?? null ) === $identifier ) {
						$identifier = trim( (string) ( $item['sku'] ?? '' ) );
					}
					if ( '' !== $identifier && mb_strlen( $identifier ) <= 100 ) {
						$models[] = $identifier;
					}
					$label = '' !== $identifier ? $identifier : trim( (string) ( $item['title'] ?? '' ) );
					if ( '' !== $label ) {
						$selected[] = ( isset( $item['quantity'] ) ? (int) $item['quantity'] . ' × ' : '' ) . mb_substr( $label, 0, 100 );
					}
				}
			}
		}
		return array(
			'selections'       => array_slice( array_unique( $selected ), 0, 8 ),
			'discussed_models' => array_slice( array_unique( $models ), 0, 8 ),
		);
	}
}
