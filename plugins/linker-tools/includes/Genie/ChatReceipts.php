<?php
/**
 * Read-only receipts for confirmed Genie cards.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use WC_Order;

/** A saved invitation cannot establish that the customer actually submitted it. */
final class ChatReceipts {
	/**
	 * Validate a named card against its live order and the current viewer.
	 *
	 * @param int                 $conversation Already authorized private thread.
	 * @param array<string,mixed> $note Native confirmation attached to this thread.
	 * @param string              $kind Expected invitation kind.
	 */
	public static function order( int $conversation, array $note, string $kind ): ?WC_Order {
		$uid   = get_current_user_id();
		$id    = (int) ( $note['order'] ?? 0 );
		$email = strtolower( (string) ( $note['email'] ?? '' ) );
		if ( $id < 1 || ! is_string( $note['tool_call_id'] ?? null ) || ! is_email( $email ) || ( $note['user_id'] ?? null ) !== $uid || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order || $order->get_id() !== $id || (int) $order->get_customer_id() !== $uid
			|| (int) $order->get_meta( '_linker_genie_thread_id' ) !== $conversation || strtolower( (string) $order->get_billing_email() ) !== $email
			|| (string) $order->get_order_number() !== ( $note['order_number'] ?? null ) ) {
			return null;
		}
		$messages = get_post_meta( $conversation, Thread::MESSAGES, true );
		$anchor   = is_array( $messages ) ? ChatMessages::anchor( array_values( $messages ), $kind, $note['tool_call_id'] ) : array();
		if ( ! $anchor || ! ChatMessages::same_card( $anchor, $note ) ) {
			return null;
		}
		if ( 'handoff' === $kind ) {
			$original = $order->get_meta( '_linker_genie_handoff' );
			if ( ! is_array( $original ) || (int) ( $original['conversation']['id'] ?? 0 ) !== $conversation
				|| ( $original['customer']['user_id'] ?? null ) !== $uid || ( $original['customer']['email'] ?? null ) !== $email
				|| ( $original['conversation']['confirmation'] ?? $anchor ) !== $anchor ) {
				return null;
			}
		}
		return $order;
	}
}
