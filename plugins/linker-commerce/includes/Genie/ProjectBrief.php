<?php
/**
 * Customer questions and saved project lines shared by intake and short notifications.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Genie;

/** Customer questions and saved project lines shared by intake and short notifications. */
final class ProjectBrief {

	/**
	 * Read only model identifiers from the confirmed contact. Older selection
	 * labels may contain free text, and the team's brief also contains quantities.
	 *
	 * @param \WC_Order $order Contact already scoped to its current owner.
	 * @return list<string>
	 */
	public static function discussed_models( \WC_Order $order ): array {
		$handoff = $order->get_meta( Conversation::HANDOFF_META );
		$thread  = $handoff['conversation']['id'] ?? null;
		$models  = $handoff['discussed_models'] ?? null;
		if ( ! is_int( $thread ) || $thread < 1 || ! is_array( $models ) ) {
			return array();
		}
		$reference = $order->get_meta( '_linker_genie_thread_id' );
		if ( $reference !== $thread && $reference !== (string) $thread ) {
			return array();
		}
		$codes = array();
		foreach ( array_slice( $models, 0, 8 ) as $model ) {
			if ( is_string( $model ) && preg_match( '~\A[A-Za-z0-9][A-Za-z0-9./_ +()-]{1,63}\z~', $model ) ) {
				$codes[] = $model;
			}
		}
		return array_values( array_unique( $codes ) );
	}

	/**
	 * Reserve space for each source even on a short notification. Use the
	 * customer's actual questions, the saved selection cards and the Woo draft.
	 *
	 * @param array<string,mixed> $handoff Server-owned intake.
	 * @param bool                $short   The 225-byte WeCom excerpt.
	 */
	public static function format( array $handoff, bool $short = false ): string {
		$draft = array();
		foreach ( $handoff['draft'] ?? array() as $line ) {
			$sku     = trim( (string) ( $line['sku'] ?? '' ) );
			$draft[] = (int) $line['quantity'] . ' × ' . ( '' !== $sku ? $sku : (string) $line['name'] );
		}
		$parts   = array();
		$context = sanitize_text_field( implode( ', ', $handoff['selections'] ?? array() ) );
		if ( '' !== $context ) {
			$parts[] = __( 'Discussed with Genie', 'linker-commerce' ) . ' — ' . mb_strcut( $context, 0, $short ? 44 : 200, 'UTF-8' );
		}
		if ( $draft ) {
			$parts[] = __( 'Solution draft', 'linker-commerce' ) . ' — ' . mb_strcut( sanitize_text_field( implode( ', ', $draft ) ), 0, $short ? 44 : 200, 'UTF-8' );
		}
		foreach ( array_slice( $handoff['summary'] ?? array(), 0, $short ? 2 : 3 ) as $question ) {
			$parts[] = mb_strcut( sanitize_text_field( $question ), 0, $short ? 38 : 126, 'UTF-8' );
		}
		return implode( ' · ', array_filter( $parts ) );
	}
}
