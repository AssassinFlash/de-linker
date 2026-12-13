<?php
/**
 * Action Scheduler contract for the original mail job.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

/** New jobs and recovery both use the same durable identifiers. */
final class DeliverySchedule {

	public const HOOK         = 'linker_commerce_mail_attempt';
	public const GROUP        = 'linker-commerce';
	public const RETRY_DELAYS = array( 60, 300, 1800, 7200, 21600, 43200, 86400 );
	public const LOG_SOURCE   = 'linker-mail';

	/**
	 * Persist a fallback before the producer returns a successful admission.
	 *
	 * @param int $id Original mail job.
	 * @throws \RuntimeException When no recovery action was persisted.
	 */
	public static function ensure( int $id ): void {
		if ( ! as_has_scheduled_action( self::HOOK, array( $id ), self::GROUP ) ) {
			as_schedule_single_action( time() + 1, self::HOOK, array( $id ), self::GROUP, true );
		}
		if ( ! as_has_scheduled_action( self::HOOK, array( $id ), self::GROUP ) ) {
			throw new \RuntimeException( 'notification_recovery_not_persisted' );
		}
	}
}
