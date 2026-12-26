<?php
/**
 * Register the accepted source once and schedule work only after its commit.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Mail\DeliverySchedule;
use Linker\Commerce\Mail\HoldState;
use Linker\Commerce\Protection\IntakeStore;
use WC_Order;

/** Register the accepted source once and schedule work only after its commit. */
final class AssessmentIntake {

	/** Persisted native source.
	 *
	 * @param WC_Order $order Persisted native source.
	 */
	public static function defer( WC_Order $order ): bool {
		$order->read_meta_data( true );
		if ( ( HoldState::held( $order ) && ! self::owns_hold( $order ) ) || $order->get_meta( ReviewState::ERASED ) ) {
			return true;
		}
		AssessmentRecord::prepare( $order );
		$order->save_meta_data();
		$order->read_meta_data( true );
		$data = AssessmentRecord::data( $order );
		if ( ! is_array( $data['snapshot'] ?? null ) ) {
			return true;
		}
		$created = false;
		$ready   = AuthorizationStore::edit(
			$order->get_id(),
			static function ( array &$state ) use ( $order, $data, &$created ): void {
				if ( array() !== $state ) {
					return;
				}
				$created = true;
				$state   = array(
					'policy'          => SendVerdict::POLICY,
					'status'          => 'pending',
					'snapshot_sha256' => AuthorizationBinding::hash( $data['snapshot'] ),
					'source_sha256'   => AuthorizationBinding::snapshot_source( $data['snapshot'] ),
					'review'          => AuthorizationBinding::review( $order ),
					'routing'         => AuthorizationBinding::routing(),
					'attempts'        => 0,
					'next_at'         => time(),
					'jobs'            => array(),
				);
				// Never opt an existing authorization into the guest transition on retry.
				if ( 0 === ( $data['snapshot']['account']['id'] ?? null ) && 0 === $order->get_customer_id() ) {
					$state['guest_team_policy'] = 1;
				}
			}
		);
		if ( $ready && $created ) {
			$id       = $order->get_id();
			$schedule = static function () use ( $id ): void {
				self::schedule( $id );
			};
			if ( ! \Linker\Commerce\Mail\NativeTransaction::after_commit( $schedule ) ) {
				$schedule();
			}
			if ( Client::configured() && class_exists( \WP_Async_Request::class ) ) {
				AsyncRunner::enqueue( $id );
			}
		}
		return true;
	}

	/** Only newly prepared native verification holds belong to this pipeline.
	 *
	 * @param WC_Order $order Native inquiry, never an existing incident record.
	 */
	public static function owns_hold( WC_Order $order ): bool {
		$hold = $order->get_meta( HoldState::META );
		return SendVerdict::POLICY === $order->get_meta( AssessmentRecord::MARKER ) && 'verification' === $order->get_meta( IntakeStore::LANE_META ) && 'verification' === ( $order->get_meta( IntakeStore::META )['lane'] ?? '' ) && is_array( $hold ) && 'verification_review' === ( $hold['reason'] ?? '' ) && empty( AssessmentRecord::data( $order )['notification_job'] );
	}

	/**
	 * Schedule a new or recovered pending source under its original identity.
	 *
	 * @param int $id Inquiry id.
	 * @param int $next Earliest eligible retry.
	 */
	public static function schedule( int $id, int $next = 0 ): void {
		as_schedule_single_action( max( time(), $next ), AssessmentRecord::PROCESS, array( $id ), DeliverySchedule::GROUP, true );
	}
}
