<?php
/**
 * Capture the authorized message and recover its original receipt job.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail;
use Linker\Commerce\Inquiry\Emails\NewInquiryEmail;
use Linker\Commerce\Inquiry\ReceiptLimit;
use Linker\Commerce\Mail\DeliverySchedule;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\NativeAttempt;
use WC_Order;

/** Capture the authorized message and recover its original receipt job. */
final class AuthorizedJobs {

	/**
	 * Queue one customer acknowledgement after classification or staff approval.
	 *
	 * @param WC_Order            $order Current persisted inquiry.
	 * @param array<string,mixed> $state Existing authorization.
	 */
	public static function recover_receipt( WC_Order $order, array $state ): void {
		$entry = $state['jobs']['receipt'] ?? array();
		if ( ! empty( $entry['delivered_at'] ) || ! ReceiptPolicy::receipt_source( $order, $state ) ) {
			return;
		}
		$id = $order->get_id();
		if ( ! $entry ) {
			AuthorizationStore::edit(
				$id,
				static function ( array &$current ) use ( $id ): void {
					$order = CurrentSource::order( $id );
					if ( ! $order instanceof WC_Order || isset( $current['jobs']['receipt'] ) || ! ReceiptPolicy::receipt_source( $order, $current ) ) {
						return;
					}
					$reason = $order->get_meta( ReceiptLimit::SKIPPED_META );
					if ( ! in_array( $reason, array( '', 'assessment_pending', 'review_hold' ), true ) ) {
						return;
					}
					$reason = self::capture_job( $order, $current, 'receipt' );
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, $reason );
					$order->save_meta_data();
				},
				true
			);
			$current = AuthorizationStore::read( $id );
			$entry   = is_array( $current ) ? ( $current['jobs']['receipt'] ?? array() ) : array();
		}
		$job = (int) ( $entry['id'] ?? 0 );
		if ( $job > 0 && ! empty( $entry['fixed'] ) && empty( $entry['delivered_at'] ) && 'private' === get_post_status( $job ) && ! NativeAttempt::unresolved( $job ) && ! as_has_scheduled_action( DeliverySchedule::HOOK, array( $job ), DeliverySchedule::GROUP ) ) {
			as_enqueue_async_action( DeliverySchedule::HOOK, array( $job ), DeliverySchedule::GROUP, true );
		}
	}

	/**
	 * Freeze one native Woo email and register its original Outbox job.
	 *
	 * @param WC_Order            $order Received inquiry.
	 * @param array<string,mixed> $state Locked authorizations.
	 * @param string              $purpose Team or receipt.
	 * @return string Empty for a queued message, otherwise the omission reason.
	 * @throws \RuntimeException When the immutable handoff cannot be confirmed.
	 */
	public static function capture_job( WC_Order $order, array &$state, string $purpose ): string {
		$class = 'team' === $purpose ? NewInquiryEmail::class : InquiryReceivedEmail::class;
		$email = WC()->mailer()->get_emails()[ $class ] ?? null;
		if ( ! $email instanceof NewInquiryEmail && ! $email instanceof InquiryReceivedEmail ) {
			throw new \RuntimeException( 'authorization_email_unavailable' );
		}
		$captured = $email->capture( $order );
		if ( null === $captured ) {
			return 'disabled';
		}
		$is_receipt = 'receipt' === $purpose;
		if ( $is_receipt ) {
			$reason = ReceiptLimit::reason( $order, false );
			if ( 'unavailable' === $reason ) {
				throw new \RuntimeException( 'receipt_allowance_unavailable' );
			}
			if ( '' !== $reason ) {
				return $reason;
			}
		}
		// The personal order link goes only to the destination whose allowance we reserved.
		$headers = $is_receipt ? array_values( array_filter( $captured->headers, static fn ( string $header ): bool => 1 === preg_match( '/^(From|Content-Type|Reply-To):/i', $header ) ) ) : $captured->headers;
		$message = new Message(
			$is_receipt ? array( $order->get_billing_email() ) : $captured->to,
			$captured->subject,
			$captured->body,
			$headers,
			$is_receipt ? array() : $captured->attachments,
			false,
			Message::STANDARD,
			array(
				'kind'    => 'inquiry',
				'record'  => $order->get_id(),
				'purpose' => $purpose,
			)
		);
		$hash    = AuthorizationBinding::message_hash( $message );
		if ( '' === $hash ) {
			throw new \RuntimeException( 'authorization_message_unavailable' );
		}
		$job    = ( new JobStore() )->create( $message, $order->get_id() );
		$stored = $job > 0 ? ( new JobStore() )->load( $job ) : null;
		if ( null === $stored || $stored['message']->to_array() !== $message->to_array() ) {
			throw new \RuntimeException( 'authorization_job_unconfirmed' );
		}
		$state['jobs'][ $purpose ] = array(
			'id'   => $job,
			'hash' => $hash,
		);
		if ( $is_receipt ) {
			$state['jobs'][ $purpose ]['fixed']      = true;
			$state['jobs'][ $purpose ]['budget_due'] = true;
		}
		return '';
	}
}
