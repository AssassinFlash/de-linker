<?php
/**
 * Verifies signed staff decisions against the current order and its private note.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Protection;

use Linker\Commerce\Inquiry\Assessment\AssessmentRecord;
use Linker\Commerce\Inquiry\Assessment\CurrentSource;
use WC_Order;

/** Verifies signed staff decisions against the current order and its private note. */
final class DispositionRecord {

	public const META    = '_linker_business_disposition';
	public const REASON  = 'confirmed-transfer-fredmer-20261022';
	public const MAXIMUM = 87;

	/**
	 * Exact immutable original message, not an email/domain heuristic.
	 *
	 * @param WC_Order $order Native record.
	 */
	public static function body( WC_Order $order ): string {
		$data    = AssessmentRecord::data( $order );
		$message = $data['snapshot']['submission']['message'] ?? null;
		return is_string( $message ) && $message === $order->get_customer_note() ? $message : '';
	}

	/**
	 * Reader verifies employee provenance, native private audit, HMAC and full original body.
	 *
	 * @param WC_Order $order Native record, freshly loaded under the capacity mutex.
	 */
	public static function processed( WC_Order $order ): bool {
		$order = CurrentSource::order( $order->get_id() );
		if ( ! $order instanceof WC_Order ) {
			return false; }
		$order->read_meta_data( true );
		$record = $order->get_meta( self::META );
		if ( is_array( $record ) && is_int( $record['by'] ?? null ) ) {
			clean_user_cache( $record['by'] );
			wp_cache_delete( $record['by'], 'user_meta' );
		}
		if ( ! is_array( $record ) || 1 !== ( $record['v'] ?? null ) || self::REASON !== ( $record['reason'] ?? null ) || ! is_int( $record['by'] ?? null ) || ! user_can( $record['by'], 'manage_woocommerce' ) || ! is_int( $record['at'] ?? null ) || $record['at'] < 1 || ! is_string( $record['operation'] ?? null ) || ! wp_is_uuid( $record['operation'], 4 ) || ! is_int( $record['note'] ?? null ) || ! is_string( $record['body'] ?? null ) || ! is_string( $record['mac'] ?? null ) ) {
			return false;
		}
		$unsigned = $record;
		unset( $unsigned['mac'] );
		if ( ! hash_equals( $record['mac'], self::signature( $order->get_id(), $unsigned ) ) || ! hash_equals( $record['body'], hash( 'sha256', self::body( $order ) ) ) ) {
			return false;
		}
		clean_comment_cache( $record['note'] );
		wp_cache_delete( $record['note'], 'comment_meta' );
		$note    = get_comment( $record['note'] );
		$content = $unsigned;
		unset( $content['note'] );
		return $note instanceof \WP_Comment && (int) $note->comment_post_ID === $order->get_id() && 'order_note' === $note->comment_type && (int) $note->user_id === $record['by'] && (string) wp_json_encode( $content ) === $note->comment_content && in_array( get_comment_meta( $record['note'], 'is_customer_note', true ), array( '', '0' ), true ) && get_comment_meta( $record['note'], self::META, true ) === $unsigned;
	}

	/**
	 * Sign only the fixed private native audit.
	 *
	 * @param int                 $id Native source.
	 * @param array<string,mixed> $record Fixed audit fields.
	 */
	public static function signature( int $id, array $record ): string {
		return hash_hmac( 'sha256', $id . '|' . maybe_serialize( $record ), wp_salt( 'nonce' ) );
	}
}
