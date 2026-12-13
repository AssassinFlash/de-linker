<?php
/**
 * Freeze one business submission and its observation before any worker runs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use WC_Order;

/** Freeze one business submission and its observation before any worker runs. */
final class AssessmentRecord {

	public const PROCESS = 'linker_inquiry_assessment_process';
	public const EXPIRE  = 'linker_inquiry_assessment_expire';

	public const MARKER = '_linker_inquiry_send_policy';

	public const META         = '_linker_inquiry_assessment';
	public const PENDING      = '_linker_inquiry_assessment_pending';
	public const WAIT_SECONDS = Client::WAIT_SECONDS;

	/**
	 * Add an immutable snapshot to the inquiry's ordinary save; no network I/O.
	 *
	 * @param WC_Order             $order Inquiry before received status.
	 * @param array<string, mixed> $context Trusted current source link.
	 */
	public static function prepare( WC_Order $order, array $context = array() ): void {
		if ( $order->get_meta( ReviewState::ERASED ) || is_array( $order->get_meta( self::META ) ) ) {
			return;
		}
		$now      = microtime( true );
		$snapshot = Snapshot::make( $order, $context );
		// Staff decision provenance stays local; the provider snapshot is unchanged.
		try {
			StructuredMeta::update( $order, CustomerEvidence::META, CustomerEvidence::capture( $order, $snapshot, $now ) );
		} catch ( \Throwable $error ) {
			// A local advisory record cannot prevent the normal inquiry path.
			$order->update_meta_data(
				CustomerEvidence::META,
				array(
					'captured_at' => $now,
					'status'      => 'unavailable',
				)
			);
		}
		StructuredMeta::update(
			$order,
			self::META,
			array(
				'accepted_at'      => $now,
				// Existing one-use wake capability expiry; the worker claims its own model deadline.
				'deadline'         => $now + self::WAIT_SECONDS,
				'snapshot'         => $snapshot,
				'result'           => Result::unknown( 'pending' ),
				'notification_job' => 0,
			)
		);
		$order->update_meta_data( self::PENDING, 'yes' );
	}

	/**
	 * Before first save, replace only the generated summary in the frozen evidence.
	 * Customer fields, history and account evidence never change during model work.
	 *
	 * @param WC_Order $order Unsaved prepared inquiry.
	 * @param bool     $clock Whether to start the native assessment wait now.
	 */
	public static function refresh_summary( WC_Order $order, bool $clock = true ): void {
		if ( $order->get_id() > 0 ) {
			return;
		}
		$legacy  = $order->get_data_store() instanceof \WC_Data_Store && is_a( $order->get_data_store()->get_current_class_name(), \WC_Order_Data_Store_CPT::class, true );
		$summary = $order->get_meta( Snapshot::SUMMARY_META );
		$summary = $legacy && is_array( $summary ) ? wp_unslash( $summary ) : $summary;
		$now     = microtime( true );
		foreach ( array( self::META, CustomerEvidence::META ) as $key ) {
			$data = $order->get_meta( $key );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$data = $legacy ? wp_unslash( $data ) : $data;
			if ( self::META === $key ) {
				$data['snapshot']['submission']['summary'] = $summary;
				if ( $clock ) {
					$data['accepted_at'] = $now;
					$data['deadline']    = $now + self::WAIT_SECONDS;
				}
			} else {
				$data['request']['summary'] = $summary;
				if ( $clock ) {
					$data['captured_at'] = $now;
				}
			}
			StructuredMeta::update( $order, $key, $data );
		}
	}

	/**
	 * Fresh data, including after another worker committed a deadline result.
	 *
	 * @param WC_Order $order Record.
	 * @return array<string, mixed>
	 */
	public static function data( WC_Order $order ): array {
		$value = $order->get_meta( self::META );
		return is_array( $value ) ? $value : array();
	}
}
