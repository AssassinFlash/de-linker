<?php
/**
 * The production queue's sole durable resource boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use Linker\Commerce\Inquiry\Assessment\ReceiptPolicy;

/** Server pre-reservations and all actual jobs share the same Capacity store. */
final class NativeJobCapacity implements JobCapacity {
	/**
	 * Enter the original invocation before quota or IO.
	 *
	 * @param int     $id Original job.
	 * @param Message $message Exact authorized message.
	 * @return string Owner token, empty when a previous attempt is unresolved.
	 */
	public function begin_attempt( int $id, Message $message ): string {
		return NativeAttempt::begin( $id, $message );
	}

	/**
	 * Resolve only a known outcome of the original invocation.
	 *
	 * @param int    $id Original job.
	 * @param string $token Exact native invocation.
	 */
	public function resolve_attempt( int $id, string $token ): void {
		NativeAttempt::resolved( $id, $token );
	}

	/**
	 * Admit one complete native write.
	 *
	 * @param Message  $message Frozen notification.
	 * @param callable $write Native write/readback.
	 * @phpstan-param callable():int $write
	 */
	public function create( Message $message, callable $write ): int {
		return Capacity::create(
			$message,
			static function () use ( $write ): int {
				$id = $write();
				// An original held job stays charged but cannot arm transport recovery.
				if ( $id > 0 && ! ReceiptPolicy::job_held( $id ) ) {
					DeliverySchedule::ensure( $id );
				}
				return $id;
			}
		);
	}

	/**
	 * Promote the same native job under the shared mutex.
	 *
	 * @param int      $id Original job.
	 * @param callable $write Native priority update/readback.
	 */
	public function promote( int $id, callable $write ): void {
		Capacity::promote( $id, $write );
	}

	/**
	 * Release only verified deletion.
	 *
	 * @param int $id Original job.
	 */
	public function deleted( int $id ): void {
		Capacity::deleted( $id );
		clean_post_cache( $id );
		if ( null === get_post( $id ) ) {
			as_unschedule_all_actions( DeliverySchedule::HOOK, array( $id ), DeliverySchedule::GROUP );
		}
	}

	/**
	 * Unschedule retries and clear transient attempt state when a job enters terminal failure.
	 *
	 * @param int $id Original job.
	 */
	public function failed( int $id ): void {
		// A rejected or intercepted post update can leave the job runnable.
		// Never release its attempt token before the terminal status is durable.
		clean_post_cache( $id );
		if ( StoredJob::FAILED_STATUS !== get_post_status( $id ) ) {
			CapacityHealth::failed();
			return;
		}
		delete_post_meta( $id, NativeAttempt::META );
		delete_post_meta( $id, StoredJob::RECOVERY_META );
		clean_post_cache( $id );
		as_unschedule_all_actions( DeliverySchedule::HOOK, array( $id ), DeliverySchedule::GROUP );
	}

	/**
	 * Rescheduling cannot lose the old pending action if the replacement fails.
	 *
	 * @param int $id Original job.
	 * @param int $time Next attempt time.
	 * @throws \RuntimeException The original job's successor cannot be confirmed.
	 */
	public function reschedule( int $id, int $time ): void {
		$taken = \Linker\Commerce\Inquiry\Assessment\Lock::run(
			'mail-schedule-' . $id,
			static function () use ( $id, $time ): void {
				NativeTransaction::run(
					static function () use ( $id, $time ): void {
						global $wpdb;
						// An uncommitted outer owner cannot make this short scheduler
						// wait on its action rows. Lock the exact original job first.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Original native job row, immediately bounded by NOWAIT.
						$row = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID=%d FOR UPDATE NOWAIT', $wpdb->posts, $id ) );
						if ( (int) $row !== $id ) {
							throw new \RuntimeException( 'notification_retry_source_missing' );
						}
						as_unschedule_all_actions( DeliverySchedule::HOOK, array( $id ), DeliverySchedule::GROUP );
						// Native unique=true includes the currently running predecessor,
						// so it cannot schedule its retry. This original-job lock plus
						// transaction admits exactly one pending successor instead.
						$action  = as_schedule_single_action( $time, DeliverySchedule::HOOK, array( $id ), DeliverySchedule::GROUP, false );
						$pending = as_get_scheduled_actions(
							array(
								'hook'     => DeliverySchedule::HOOK,
								'args'     => array( $id ),
								'group'    => DeliverySchedule::GROUP,
								'status'   => 'pending',
								'per_page' => 2,
							),
							'ids'
						);
						if ( $action < 1 || 1 !== count( $pending ) || (int) $pending[0] !== $action ) {
							throw new \RuntimeException( 'notification_retry_not_persisted' );
						}
					}
				);
			},
			0,
			true
		);
		if ( ! $taken ) {
			throw new \RuntimeException( 'notification_retry_busy' );
		}
	}

	/** Read actual native transaction state without committing the caller. */
	public function transaction_active(): bool {
		return ConnectionFence::transaction_active();
	}

	/** Keep the first native metadata read on its original caller connection.
	 *
	 * @param int $id Original native job.
	 */
	public function held( int $id ): bool {
		return ConnectionFence::run( static fn (): bool => ReceiptPolicy::job_held( $id ) );
	}
}
