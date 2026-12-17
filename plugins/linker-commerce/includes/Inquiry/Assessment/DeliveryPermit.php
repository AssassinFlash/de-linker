<?php
/**
 * Check the live source and its original message before any transport or debit.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Inquiry\ReceiptLimit;
use Linker\Commerce\Mail\HoldState;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use WC_Order;

/** Check the live source and its original message before any transport or debit. */
final class DeliveryPermit {

	/** Always called before transport selection and every SMTP/PHP budget debit.
	 *
	 * @phpstan-impure
	 * @param Message $message Frozen send arguments.
	 * @param int     $job Native job.
	 */
	public static function allows( Message $message, int $job ): bool {
		if ( $job > 0 ) {
			clean_post_cache( $job );
			$stored = ( new JobStore() )->load( $job );
			if ( null === $stored || $stored['message']->to_array() !== $message->to_array() ) {
				return false;
			}
		}
		$origin = $message->origin;
		// A bound content job cannot turn itself into a security transaction by editing JSON.
		if ( $job > 0 && HoldState::inquiry( $job ) > 0 && 'inquiry' !== ( $origin['kind'] ?? '' ) ) {
			return false;
		}
		if ( $job > 0 && get_post_meta( $job, ConversationAuthorization::SOURCE, true ) && 'conversation' !== ( $origin['kind'] ?? '' ) ) {
			return false;
		}
		if ( 'conversation' === ( $origin['kind'] ?? '' ) ) {
			return ConversationAuthorization::allows( $message, $job );
		}
		if ( 'transaction' === ( $origin['kind'] ?? '' ) || 'security' === ( $origin['kind'] ?? '' ) ) {
			return $message->has_native_seal();
		}
		if ( 'inquiry' !== ( $origin['kind'] ?? '' ) || $job < 1 ) {
			return false;
		}
		$id      = $origin['record'] ?? 0;
		$purpose = $origin['purpose'] ?? '';
		if ( ! is_int( $id ) || $id < 1 || ! in_array( $purpose, array( 'team', 'receipt' ), true ) || HoldState::inquiry( $job ) !== $id ) {
			return false;
		}
		$order = CurrentSource::order( $id );
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		$order->read_meta_data( true );
		$state = AuthorizationStore::read( $id );
		$entry = is_array( $state ) ? ( $state['jobs'][ $purpose ] ?? array() ) : array();
		$hash  = AuthorizationBinding::message_hash( $message );
		if ( ! is_array( $state ) || ( $entry['id'] ?? 0 ) !== $job || ! empty( $entry['delivered_at'] ) || '' === $hash || ( $entry['hash'] ?? '' ) !== $hash ) {
			return false;
		}
		if ( 'receipt' === $purpose ) {
			return ! empty( $entry['fixed'] ) && ReceiptPolicy::receipt_source( $order, $state ) && array( $order->get_billing_email() ) === $message->to;
		}
		return $message->is_internal() && ! HoldState::held( $order ) && ! $order->get_meta( ReviewState::ERASED ) && 'normal' === ( $state['status'] ?? '' ) && AuthorizationBinding::queued_team( $order, $state );
	}

	/**
	 * A supplemental team notification follows the same live source, review,
	 * routing and hold checks as the approved internal email.
	 *
	 * @param WC_Order $order Fresh native record.
	 */
	public static function team_notice_allowed( WC_Order $order ): bool {
		$state = AuthorizationStore::read( $order->get_id() );
		return is_array( $state ) && 'normal' === ( $state['status'] ?? '' ) && ! empty( $state['jobs']['team']['id'] )
			&& ! HoldState::held( $order ) && ! $order->get_meta( ReviewState::ERASED ) && AuthorizationBinding::current( $order, $state );
	}

	/**
	 * Commit the original receipt's public allowance only when Outbox has a transport slot.
	 *
	 * @param Message $message Original frozen message.
	 * @param int     $job Original job.
	 * @return string Empty to send, 'unavailable' to retry, or a final refusal.
	 */
	public static function charge_receipt( Message $message, int $job ): string {
		if ( 'inquiry' !== ( $message->origin['kind'] ?? '' ) || 'receipt' !== ( $message->origin['purpose'] ?? '' ) ) {
			return '';
		}
		$id     = (int) $message->origin['record'];
		$reason = 'revoked';
		$saved  = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, $message, $job, &$reason ): void {
				if ( ! self::allows( $message, $job ) ) {
					return;
				}
				if ( empty( $state['jobs']['receipt']['budget_due'] ) ) {
					$reason = '';
					return;
				}
				$order  = CurrentSource::order( $id );
				$reason = $order instanceof WC_Order ? ReceiptLimit::reason( $order, true ) : 'unavailable';
				if ( 'unavailable' === $reason ) {
					throw new \RuntimeException( 'receipt_allowance_unavailable' );
				}
				if ( '' === $reason ) {
					unset( $state['jobs']['receipt']['budget_due'] );
				} elseif ( $order instanceof WC_Order && in_array( $reason, array( 'target_cap', 'daily_cap' ), true ) ) {
					$state['team_only'] = true;
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, $reason );
					$order->save_meta_data();
				}
			},
			true
		);
		return $saved ? $reason : 'unavailable';
	}
}
