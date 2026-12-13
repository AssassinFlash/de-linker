<?php
/**
 * Read the current review revision without loading administration or delivery.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use WC_Order;

/** Read the current review revision without loading administration or delivery. */
final class ReviewState {

	public const OVERRIDE = '_linker_inquiry_assessment_override';

	public const META   = '_linker_customer_review';
	public const ERASED = '_linker_customer_evidence_erased';
	public const EVENT  = '_linker_customer_review_event';

	/**
	 * Current revision; legacy overrides are imported on the first change.
	 *
	 * @param WC_Order $order Inquiry.
	 * @return array<string, mixed>
	 */
	public static function state( WC_Order $order ): array {
		$state = $order->get_meta( self::META );
		return is_array( $state ) ? $state : array( 'revision' => 0 );
	}
}
