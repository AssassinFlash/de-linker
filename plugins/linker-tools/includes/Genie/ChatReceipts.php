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
	 * Open the authorized Woo record without putting a receipt key in chat messages.
	 *
	 * @param WC_Order $order  Newly accepted or owner-verified record.
	 * @param string   $locale Conversation language, independent of the REST route.
	 */
	public static function url( WC_Order $order, string $locale ): string {
		if ( 0 === (int) $order->get_customer_id() ) {
			return $order->get_checkout_order_received_url();
		}
		if ( 'de' === $locale && function_exists( 'pll_get_post' ) ) {
			$account = (int) pll_get_post( (int) get_option( 'woocommerce_myaccount_page_id' ), 'de' );
			$page    = $account > 0 ? get_permalink( $account ) : false;
			if ( $page ) {
				return wc_get_endpoint_url( 'view-order', (string) $order->get_id(), $page );
			}
		}
		return $order->get_view_order_url();
	}

	/**
	 * Verify the order and current owner before reading any receipt, including older notes.
	 *
	 * @param int                 $conversation Already authorized private thread.
	 * @param array<string,mixed> $note Native confirmation attached to this thread.
	 * @param string              $kind Expected invitation kind.
	 */
	public static function order( int $conversation, array $note, string $kind ): ?WC_Order {
		$uid   = get_current_user_id();
		$id    = $note['order'] ?? 0;
		$email = $note['email'] ?? '';
		if ( ! in_array( $kind, array( 'inquiry', 'handoff' ), true ) || $conversation < 1 || ! is_int( $id ) || $id < 1 || ! is_string( $email ) || ! is_email( $email )
			|| ( $note['user_id'] ?? null ) !== $uid || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( $id );
		$email = strtolower( $email );
		if ( ! $order instanceof WC_Order || $order->get_id() !== $id || (int) $order->get_customer_id() !== $uid
			|| strtolower( (string) $order->get_billing_email() ) !== $email ) {
			return null;
		}

		// A partial anchor is not an older note. Older contact orders kept the
		// conversation inside their handoff before a separate thread key existed.
		$named  = ! empty( $note['handoff'] ) || array_key_exists( 'tool_call_id', $note )
			|| array_key_exists( 'user_message_id', $note ) || array_key_exists( 'assistant_message_id', $note );
		$thread = $order->get_meta( '_linker_genie_thread_id' );
		$legacy = ! $named && 'handoff' === $kind && in_array( $thread, array( '', null ), true );
		if ( ! $legacy && ! in_array( $thread, array( $conversation, (string) $conversation ), true ) ) {
			return null;
		}
		if ( ( $named || array_key_exists( 'order_number', $note ) ) && (string) $order->get_order_number() !== ( $note['order_number'] ?? null ) ) {
			return null;
		}
		$anchor = array();
		if ( $named ) {
			$tool = $note['tool_call_id'] ?? null;
			if ( ! is_string( $tool ) ) {
				return null;
			}
			$messages = get_post_meta( $conversation, Thread::MESSAGES, true );
			$anchor   = is_array( $messages ) ? ChatMessages::anchor( array_values( $messages ), $kind, $tool ) : array();
			if ( ! $anchor || ! ChatMessages::same_card( $anchor, $note ) ) {
				return null;
			}
		}
		if ( 'handoff' === $kind ) {
			$original = $order->get_meta( '_linker_genie_handoff' );
			if ( ! is_array( $original ) || ( $original['conversation']['id'] ?? null ) !== $conversation
				|| ( $original['customer']['user_id'] ?? null ) !== $uid || ! is_string( $original['customer']['email'] ?? null )
				|| strtolower( $original['customer']['email'] ) !== $email || ( $original['conversation']['confirmation'] ?? $anchor ) !== $anchor ) {
				return null;
			}
		}
		return $order;
	}
}
