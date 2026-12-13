<?php
/**
 * Persist a successful transport before completing its owning inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Mail\Message;
use WC_Order;

/** Persist a successful transport before completing its owning inquiry. */
final class DeliveryRecord {

	/** Persist physical success separately from a missing native job.
	 *
	 * @param Message $message Actual sent frozen arguments.
	 * @param int     $job Original durable job.
	 * @param string  $message_id Native Message-ID of this successful transport, or empty.
	 */
	public static function delivered( Message $message, int $job, string $message_id = '' ): bool {
		if ( 'conversation' === ( $message->origin['kind'] ?? '' ) ) {
			$recorded = false;
			$saved    = AuthorizationStore::edit(
				'conversation-' . $job,
				static function ( array &$state ) use ( $message, &$recorded ): void {
					$hash = AuthorizationBinding::message_hash( $message );
					if ( '' !== $hash && ( $state['message_sha256'] ?? '' ) === $hash && in_array( $state['status'] ?? '', array( 'normal', 'delivered' ), true ) ) {
						$state['status']         = 'delivered';
						$state['delivered_at'] ??= time();
						$recorded                = true;
					}
				}
			);
			return $saved && $recorded;
		}
		if ( 'inquiry' !== ( $message->origin['kind'] ?? '' ) ) {
			return true;
		}
		$id       = (int) ( $message->origin['record'] ?? 0 );
		$purpose  = $message->origin['purpose'] ?? '';
		$done     = false;
		$recorded = false;
		$saved    = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $message, $purpose, $job, $id, $message_id, &$done, &$recorded ): void {
				$recorded = self::record_transport( $state, $message, $purpose, $job, $id, $message_id );
				if ( ! $recorded || 'normal' !== ( $state['status'] ?? '' ) ) {
					return;
				}
				foreach ( $state['jobs'] as $key => $entry ) {
					if ( 'receipt' === $key && ! empty( $state['team_only'] ) ) {
						continue;
					}
					if ( empty( $entry['delivered_at'] ) ) {
						return;
					}
				}
				$order = CurrentSource::order( $id );
				$done  = $order instanceof WC_Order && ! ReceiptPolicy::awaiting_receipt( $order, $state );
			}
		);
		if ( $saved && $done ) {
			$order = CurrentSource::order( $id );
			if ( $order instanceof WC_Order && 'yes' === $order->get_meta( AssessmentRecord::PENDING ) && ! $order->get_meta( ReviewState::ERASED ) ) {
				$order->update_meta_data( AssessmentRecord::PENDING, 'complete' );
				$order->save_meta_data();
			}
		}
		return $saved && $recorded;
	}

	/**
	 * The Message-ID header PHPMailer actually wrote, or empty when it is not one.
	 *
	 * @param string $id Candidate from PHPMailer::getLastMessageID().
	 */
	public static function native_message_id( string $id ): string {
		$id = trim( $id );
		return 1 === preg_match( '/^<[^<>\s]{1,200}@[^<>\s]{1,200}>$/', $id ) ? $id : '';
	}

	/**
	 * Record one successful transport without replacing an earlier witness.
	 *
	 * @param array<string,mixed> $state Authorization row.
	 * @param Message             $message Frozen authorized arguments.
	 * @param string              $purpose Team or receipt purpose.
	 * @param int                 $job Original job.
	 * @param int                 $inquiry Inquiry that owns the job.
	 * @param string              $message_id Native transport ID, possibly empty.
	 */
	private static function record_transport( array &$state, Message $message, string $purpose, int $job, int $inquiry, string $message_id ): bool {
		if ( 'erased' === ( $state['status'] ?? '' ) ) {
			return false;
		}
		if ( ! in_array( $purpose, array( 'team', 'receipt' ), true ) || $inquiry < 1 || $job < 1 ) {
			return false;
		}
		$hash = AuthorizationBinding::message_hash( $message );
		if ( ( $state['jobs'][ $purpose ]['id'] ?? 0 ) !== $job || '' === $hash || ( $state['jobs'][ $purpose ]['hash'] ?? '' ) !== $hash ) {
			return false;
		}
		if ( \Linker\Commerce\Mail\HoldState::inquiry( $job ) !== $inquiry ) {
			return false;
		}
		if ( ! empty( $state['jobs'][ $purpose ]['delivered_at'] ) ) {
			return true;
		}
		// Delivery is already physical. A reused Message-ID must not hide that.
		$state['jobs'][ $purpose ]['delivered_at'] = time();
		$message_id                                = self::native_message_id( $message_id );
		if ( '' === $message_id || is_array( $state['jobs'][ $purpose ]['witness'] ?? null ) ) {
			return true;
		}
		foreach ( $state['jobs'] as $other => $entry ) {
			if ( $other !== $purpose && is_array( $entry ) && ( $entry['witness']['message_id'] ?? '' ) === $message_id ) {
				return true;
			}
		}
		$state['jobs'][ $purpose ]['witness'] = array(
			'inquiry_id'     => $inquiry,
			'purpose'        => $purpose,
			'at'             => time(),
			'message_sha256' => $hash,
			'message_id'     => $message_id,
		);
		return true;
	}
}
