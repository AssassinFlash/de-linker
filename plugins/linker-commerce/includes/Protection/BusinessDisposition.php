<?php
/** Audited one-time disposition of the incident's exact historical native inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );
namespace Linker\Commerce\Protection;

use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Inquiry\Assessment\CurrentSource;
use Linker\Commerce\Inquiry\Assessment\StructuredMeta;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\NativeTransaction;
use WC_Order;
use WP_Error;

/** No automatic spam verdict: an authenticated employee must execute the manifest. */
final class BusinessDisposition {
	public const META   = DispositionRecord::META;
	public const REASON = DispositionRecord::REASON;
	// The independently verified historical set has exactly 87 entries; #568 evidence.
	public const MAXIMUM          = DispositionRecord::MAXIMUM;
	public const EXCLUDED_CONTROL = 8037;

	/**
	 * Exact immutable original message, not an email/domain heuristic.
	 *
	 * @param WC_Order $order Native record.
	 */
	public static function body( WC_Order $order ): string {
		return DispositionRecord::body( $order );
	}

	/**
	 * Reader verifies employee provenance, native private audit, HMAC and full original body.
	 *
	 * @param WC_Order $order Native record, freshly loaded under the capacity mutex.
	 */
	public static function processed( WC_Order $order ): bool {
		return DispositionRecord::processed( $order );
	}

	/**
	 * One short native transaction per entry, not a falsely atomic whole batch.
	 *
	 * @param int    $id Manifest native inquiry.
	 * @param string $body_hash Verified exact body SHA256.
	 * @param string $operation Server/operator-owned batch UUID.
	 * @param bool   $rollback Remove only this batch's own exact disposition.
	 * @return array<string,mixed>|WP_Error Native confirmed result; failures are explicit.
	 */
	public static function run( int $id, string $body_hash, string $operation, bool $rollback = false ): array|WP_Error {
		if ( ! current_user_can( 'manage_woocommerce' ) || self::EXCLUDED_CONTROL === $id || ! wp_is_uuid( $operation, 4 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $body_hash ) ) {
			return new WP_Error( 'disposition_forbidden' );
		}
		$result = new WP_Error( 'disposition_busy' );
		try {
			Lock::run(
				'historical-disposition-' . $id,
				static function () use ( $id, $body_hash, $operation, $rollback, &$result ): void {
					$result = IntakeStore::edit(
						static function ( array &$state ) use ( $id, $body_hash, $operation, $rollback ): array|WP_Error {
							if ( \Linker\Commerce\Mail\ConnectionFence::transaction_active() ) {
								return new WP_Error( 'disposition_outer_transaction' );
							}
							$transaction = new NativeTransaction();
							try {
								$actor = get_current_user_id();
								clean_user_cache( $actor );
								wp_cache_delete( $actor, 'user_meta' );
								if ( ! user_can( $actor, 'manage_woocommerce' ) ) {
									throw new \RuntimeException( 'disposition_actor_changed' ); }
								$order = CurrentSource::order( $id );
								if ( ! $order instanceof WC_Order ) {
									throw new \RuntimeException( 'disposition_missing_source' );
								}
								$order->read_meta_data( true );
								$body = self::body( $order );
								if ( ! hash_equals( $body_hash, hash( 'sha256', $body ) ) || ! Campaign::matches( $body ) || $order->get_meta( IntakeStore::META ) || $order->get_meta( \Linker\Commerce\Inquiry\Assessment\ReviewState::ERASED ) || ! $order->has_status( Statuses::RECEIVED ) || ! in_array( $order->get_meta( '_linker_inquiry_source' ), array( 'contact', 'inquiry' ), true ) ) {
									throw new \RuntimeException( 'disposition_source_changed' );
								}
								BusinessCapacity::synchronize( $state );
								$old = $order->get_meta( self::META );
								if ( ! $rollback && is_array( $old ) && ( $old['operation'] ?? '' ) === $operation && self::processed( $order ) ) {
									$transaction->rollback();
									return array(
										'order'     => $id,
										'status'    => 'already_applied',
										'operation' => $operation,
										'note'      => $old['note'],
									);
								}
								if ( $rollback ) {
									if ( ! is_array( $old ) || ( $old['operation'] ?? '' ) !== $operation || ! self::processed( $order ) ) {
										throw new \RuntimeException( 'disposition_rollback_changed' );
									}
									$order->delete_meta_data( self::META );
									$order->save_meta_data();
									if ( ! wp_delete_comment( $old['note'], true ) ) {
										throw new \RuntimeException( 'disposition_rollback_note_failed' );
									}
									unset( $state['business_dispositions'][ $id ] );
									$state['business'][ 'legacy-' . $id ] = array(
										'pool'  => 'ordinary',
										'order' => $id,
										'bytes' => BusinessCapacity::bytes( $order ),
									);
								} else {
									if ( $old || ( ! isset( $state['business_dispositions'][ $id ] ) && count( $state['business_dispositions'] ) >= self::MAXIMUM ) ) {
										throw new \RuntimeException( 'disposition_existing_or_full' );
									}
									$record = array(
										'v'         => 1,
										'reason'    => self::REASON,
										'by'        => get_current_user_id(),
										'at'        => time(),
										'operation' => $operation,
										'body'      => $body_hash,
									);
									$note   = $order->add_order_note( (string) wp_json_encode( $record ), 0, true );
									if ( $note < 1 || ! wp_update_comment(
										array(
											'comment_ID' => $note,
											'user_id'    => get_current_user_id(),
										)
									) ) {
										throw new \RuntimeException( 'disposition_note_failed' );
									}
									$record['note'] = $note;
									if ( ! add_comment_meta( $note, self::META, $record, true ) ) {
										throw new \RuntimeException( 'disposition_audit_failed' );
									}
									$record['mac'] = DispositionRecord::signature( $id, $record );
									StructuredMeta::update( $order, self::META, $record );
									$order->save_meta_data();
									if ( ! self::processed( $order ) ) {
										throw new \RuntimeException( 'disposition_readback_failed' );
									}
									$state['business_dispositions'][ $id ] = true;
									BusinessCapacity::reconcile( $state );
								}
								IntakeStore::save( $state );
								$order->read_meta_data( true );
								if ( $rollback && ( $order->get_meta( self::META ) || get_comment( $old['note'] ) ) ) {
									throw new \RuntimeException( 'disposition_rollback_readback_failed' );
								}
								$transaction->commit();
								return array(
									'order'     => $id,
									'status'    => $rollback ? 'rolled_back' : 'applied',
									'operation' => $operation,
									'note'      => $rollback ? $old['note'] : $note,
								);
							} catch ( \Throwable $error ) {
								try {
									$transaction->rollback();
								} catch ( \Throwable $rollback_error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Unknown original commit is not compensated on a new connection.
								}
								return new WP_Error( 'disposition_unconfirmed' );
							}
						},
						1
					);
				},
				1,
				true
			);
		} catch ( \Throwable $error ) {
			return new WP_Error( 'disposition_unconfirmed' );
		}
		return is_array( $result ) || $result instanceof WP_Error ? $result : new WP_Error( 'disposition_unconfirmed' );
	}
}
