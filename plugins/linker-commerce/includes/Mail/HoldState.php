<?php
/**
 * Resolve the persisted order and job hold without authorizing a release.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use Linker\Commerce\Inquiry\Assessment\AssessmentRecord;
use WC_Order;

/** Resolve the persisted order and job hold without authorizing a release. */
final class HoldState {

	public const META     = '_linker_incident_hold';
	public const RELEASED = '_linker_incident_released';
	public const EVENT    = '_linker_notification_release';

	/**
	 * Existing server-side order or job hold; malformed nonempty markers fail safe.
	 *
	 * @param WC_Order $order Fresh native inquiry.
	 */
	public static function held( WC_Order $order ): bool {
		$job = (int) ( AssessmentRecord::data( $order )['notification_job'] ?? 0 );
		if ( $job > 0 ) {
			// Refresh the job after another DB connection changed a hold under the mutex.
			wp_cache_delete( $job, 'post_meta' );
		}
		return (bool) $order->get_meta( self::META ) || 'held' === $order->get_meta( AssessmentRecord::PENDING ) || ( $job > 0 && (bool) get_post_meta( $job, self::META, true ) );
	}

	/**
	 * A legacy job stores its inquiry reference inside the incident marker.
	 *
	 * @param int $job Original persistent mail job.
	 */
	public static function inquiry( int $job ): int {
		wp_cache_delete( $job, 'post_meta' );
		$hold = get_post_meta( $job, self::META, true );
		$id   = (int) get_post_meta( $job, StoredJob::INQUIRY_META, true );
		return $id > 0 ? $id : ( is_array( $hold ) ? (int) ( $hold['order'] ?? 0 ) : 0 );
	}
}
