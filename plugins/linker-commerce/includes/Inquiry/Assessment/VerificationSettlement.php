<?php
/**
 * Release pending verification capacity only after durable authorization.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Mail\HoldState;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Protection\BusinessRecord;
use Linker\Commerce\Protection\IntakeStore;
use WC_Order;

/** Release pending verification capacity only after durable authorization. */
final class VerificationSettlement {

	/** Revisit historical or interrupted handoffs, including delivered sources outside the pending queue. */
	public static function recover_intake(): void {
		foreach ( IntakeStore::verification_entries() as $request => $entry ) {
			$order = BusinessRecord::recover( $request, $entry['fingerprint'], $entry['binding'], array( 'outcome' => $entry['order'] ) );
			if ( $order instanceof WC_Order ) {
				self::settle_intake( $order );
			}
		}
	}

	/** Release an exact verification slot only after durable normal authorization.
	 *
	 * @param WC_Order $order Native candidate.
	 */
	public static function settle_intake( WC_Order $order ): void {
		if ( 'verification' !== $order->get_meta( IntakeStore::LANE_META ) || HoldState::held( $order ) ) {
			return;
		}
		$id = $order->get_id();
		// The staff release path already takes these locks in this order.
		Lock::run(
			'release-' . $id,
			static function () use ( $id ): void {
				AuthorizationStore::edit(
					$id,
					static function ( array &$state ) use ( $id ): void {
						if ( 'normal' !== ( $state['status'] ?? '' ) || ! isset( $state['jobs']['team'] ) ) {
							return;
						}
						$order = CurrentSource::order( $id );
						if ( ! $order instanceof WC_Order || 'verification' !== $order->get_meta( IntakeStore::LANE_META ) || HoldState::held( $order ) || $order->get_meta( ReviewState::ERASED ) ) {
							return;
						}
						$queued = false;
						$store  = new JobStore();
						foreach ( $state['jobs'] as $purpose => $entry ) {
							if ( ! empty( $entry['delivered_at'] ) || ( 'receipt' === $purpose && ! empty( $state['team_only'] ) ) ) {
								continue;
							}
							$job = (int) ( $entry['id'] ?? 0 );
							clean_post_cache( $job );
							$loaded = $store->load( $job );
							if ( null === $loaded || 'private' !== get_post_status( $job ) || HoldState::inquiry( $job ) !== $id || AuthorizationBinding::message_hash( $loaded['message'] ) !== ( $entry['hash'] ?? '' ) ) {
								return;
							}
							$queued = true;
						}
						if ( $queued && ! AuthorizationBinding::current( $order, $state ) ) {
							return;
						}
						if ( is_wp_error( IntakeStore::settle_verification( $order ) ) ) {
							throw new \RuntimeException( 'authorization_intake_settlement_unconfirmed' );
						}
					},
					true
				);
			},
			0,
			true
		);
	}
}
