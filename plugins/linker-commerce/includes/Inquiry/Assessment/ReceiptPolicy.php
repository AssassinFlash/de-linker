<?php
/**
 * Decide whether this inquiry can still receive its single fixed acknowledgement.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Inquiry\InquiryGateway;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\HoldState;
use WC_Order;

/** Decide whether this inquiry can still receive its single fixed acknowledgement. */
final class ReceiptPolicy {

	public const SKIPPED_META = '_linker_receipt_skipped';

	/**
	 * Whether a missing receipt handoff still needs the pending-order recovery tick.
	 *
	 * @param WC_Order            $order Saved inquiry.
	 * @param array<string,mixed> $state Current permissions.
	 */
	public static function awaiting_receipt( WC_Order $order, array $state ): bool {
		return empty( $state['jobs']['receipt'] ) && in_array( $order->get_meta( self::SKIPPED_META ), array( '', 'assessment_pending', 'review_hold' ), true ) && self::receipt_source( $order, $state );
	}

	/** Native intake recorded an acknowledgement that has not reached Outbox.
	 *
	 * @param WC_Order $order Native inquiry.
	 */
	private static function intake_awaits_receipt( WC_Order $order ): bool {
		return SendVerdict::POLICY === $order->get_meta( AssessmentRecord::MARKER ) && in_array( $order->get_meta( self::SKIPPED_META ), array( 'assessment_pending', 'review_hold' ), true );
	}

	/**
	 * Check the accepted native destination and the receipt decision.
	 *
	 * @param WC_Order            $order Fresh native source.
	 * @param array<string,mixed> $state Stored permissions.
	 */
	public static function receipt_source( WC_Order $order, array $state ): bool {
		if ( SendVerdict::POLICY !== ( $state['policy'] ?? '' ) || 'invalidated' === ( $state['status'] ?? '' ) || ! $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) ) || ! empty( $state['team_only'] ) || $order->get_meta( ReviewState::ERASED ) ) {
			return false;
		}
		$receipt_due = ! empty( $state['jobs']['receipt']['fixed'] ) || self::intake_awaits_receipt( $order );
		if ( ! $order->has_status( Statuses::RECEIVED ) && ! $receipt_due ) {
			return false;
		}
		$snapshot = AssessmentRecord::data( $order )['snapshot'] ?? array();
		if ( ! in_array( $snapshot['submission']['source'] ?? '', array( 'contact', 'inquiry' ), true ) && InquiryGateway::ID !== $order->get_payment_method() ) {
			return false;
		}
		if ( ! is_email( $order->get_billing_email() ) || ( $snapshot['submission']['billing']['email'] ?? '' ) !== $order->get_billing_email() ) {
			return false;
		}
		$original_owner = $snapshot['account']['id'] ?? null;
		if ( $original_owner !== $order->get_customer_id() && ( 0 !== $original_owner || ! \Linker\Commerce\Inquiry\AccountLink::claimed_by_customer( $order ) ) ) {
			return false;
		}
		$hold     = $order->get_meta( HoldState::META );
		$approved = 'normal' === ( $state['verdict']['decision'] ?? '' ) || 'receipt' === ( $state['staff_release']['purpose'] ?? '' );
		return $approved && ( ! HoldState::held( $order ) || ( is_array( $hold ) && 'team' === ( $hold['purpose'] ?? '' ) && SendVerdict::POLICY === ( $hold['policy'] ?? '' ) ) );
	}

	/** Is the customer acknowledgement waiting for staff on an active business record?
	 *
	 * @param WC_Order $order Current inquiry.
	 */
	public static function awaiting_staff_receipt( WC_Order $order ): bool {
		return 'jev_review' === $order->get_meta( self::SKIPPED_META )
			&& $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) )
			&& ! $order->get_meta( ReviewState::ERASED )
			&& ! HoldState::held( $order );
	}

	/**
	 * Only the independently granted acknowledgement may pass a content-only hold.
	 *
	 * @param WC_Order $order Fresh native source with a hold.
	 * @param int      $job Original job.
	 */
	public static function held_receipt_allowed( WC_Order $order, int $job ): bool {
		$state = AuthorizationStore::read( $order->get_id() );
		if ( ! is_array( $state ) ) {
			return false;
		}
		$entry = $state['jobs']['receipt'] ?? array();
		return ! empty( $entry['fixed'] ) && ( $entry['id'] ?? 0 ) === $job && empty( $entry['delivered_at'] ) && self::receipt_source( $order, $state );
	}

	/**
	 * Whether the persistent job or its source inquiry is held.
	 *
	 * @param int $job Original notification job.
	 * @phpstan-impure Authoritative native metadata is refreshed on every boundary.
	 */
	public static function job_held( int $job ): bool {
		wp_cache_delete( $job, 'post_meta' );
		$hold = get_post_meta( $job, HoldState::META, true );
		if ( $hold ) {
			return true;
		}
		$order_id = HoldState::inquiry( $job );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( $order instanceof WC_Order ) {
			$order->read_meta_data( true );
			return HoldState::held( $order ) && ! self::held_receipt_allowed( $order, $job );
		}
		return false;
	}
}
