<?php
/**
 * Current native VAT-review notification association, without another body queue.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Mail\ConnectionFence;
use Linker\Commerce\Mail\Capacity;
use Linker\Commerce\Mail\CapacityHealth;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\NotificationHold;
use WP_Error;

/** One fixed-shape current version per native account, not a log of VAT events. */
class VatNotice extends VatDelivery {
	/** Native erasure cannot leave an old unacknowledged source recoverable. */
	public function register(): void {
		add_filter( 'woocommerce_privacy_erase_personal_data_customer', array( $this, 'erase' ), 10, 2 );
	}

	/**
	 * Witness before VIES; erasure or another writer during HTTP invalidates it.
	 *
	 * @param int $id Native user.
	 */
	public function version( int $id ): string {
		wp_cache_delete( $id, 'user_meta' );
		$record = self::meta( $id, self::SOURCE, true );
		return is_array( $record ) && is_string( $record['version'] ?? null ) ? $record['version'] : '';
	}

	/**
	 * Persist source and actual verdict together after HTTP, under only a short user lock.
	 * This helper owns a transaction or refuses an outer one before changing anything.
	 *
	 * @param int                                $id Native user.
	 * @param string                             $number Normalized native VAT input.
	 * @param array{status:string,detail:string} $result Existing VIES/native result.
	 * @param bool                               $notify Existing notification policy, false at initial registration.
	 * @param string                             $witness Version read before provider work.
	 * @return array<string,mixed>|WP_Error Exact current source or explicit failure.
	 */
	public function persist( int $id, string $number, array $result, bool $notify, string $witness ): array|WP_Error {
		$saved = new WP_Error( 'vat_notice_unavailable' );
		$fence = ConnectionFence::enter();
		try {
			Lock::run(
				'vat-source-' . $id,
				function () use ( $id, $number, $result, $notify, $witness, &$saved ): void {
					// The provider can outlive a peer's native account deletion.
					clean_user_cache( $id );
					wp_cache_delete( $id, 'user_meta' );
					$user = get_userdata( $id );
					if ( ! $user instanceof \WP_User || $this->version( $id ) !== $witness || ConnectionFence::transaction_active() ) {
						return;
					}
					$transaction = new NativeTransaction();
					try {
						$previous = (string) self::meta( $id, VatVerdict::STATUS_META, true );
						$old      = self::meta( $id, self::SOURCE, true );
						$pending  = $notify && ( ( '' !== $previous && $previous !== $result['status'] ) || ( is_array( $old ) && 'yes' === self::meta( $id, self::PENDING, true ) && empty( $old['erased'] ) ) );
						$checked  = time();
						update_user_meta( $id, VatVerdict::STATUS_META, $result['status'] );
						update_user_meta( $id, VatVerdict::DETAIL_META, $result['detail'] );
						update_user_meta( $id, VatVerdict::NUMBER_META, $number );
						update_user_meta( $id, VatVerdict::CHECKED_META, $checked );
						wp_cache_delete( $id, 'user_meta' );
						if ( self::meta( $id, VatVerdict::STATUS_META, true ) !== $result['status'] || self::meta( $id, VatVerdict::DETAIL_META, true ) !== $result['detail'] || self::meta( $id, VatVerdict::NUMBER_META, true ) !== $number || (int) self::meta( $id, VatVerdict::CHECKED_META, true ) !== $checked ) {
							throw new \RuntimeException( 'vat_verdict_readback_failed' );
						}
						$record = array(
							'version'  => wp_generate_uuid4(),
							'source'   => self::fingerprint( $id ),
							'verdict'  => self::fingerprint( $id, false ),
							'previous' => VatVerdict::known( $previous ),
							'current'  => VatVerdict::known( $result['status'] ),
							'job'      => $pending ? 0 : -1,
						);
						update_user_meta( $id, self::SOURCE, $record );
						update_user_meta( $id, self::PENDING, $pending ? 'yes' : 'no' );
						wp_cache_delete( $id, 'user_meta' );
						if ( self::meta( $id, self::SOURCE, true ) !== $record || ( $pending ? 'yes' : 'no' ) !== self::meta( $id, self::PENDING, true ) ) {
							throw new \RuntimeException( 'vat_notice_source_readback_failed' );
						}
						$transaction->commit();
						$saved = $record;
					} catch ( \Throwable $error ) {
						self::rollback( $transaction );
						wp_cache_delete( $id, 'user_meta' );
					}
				},
				1
			);
		} catch ( \Throwable $error ) {
			return $saved; // A lost caller connection cannot publish or log on a new one.
		} finally {
			$fence->close();
		}
		if ( $saved instanceof WP_Error ) {
			CapacityHealth::failed();
		}
		return $saved;
	}

	/** Existing minute recovery handles a pool-sized batch, never re-runs VIES. */
	public static function recover(): void {
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ Emails\VatReviewEmail::class ] ?? null;
		if ( ! $email instanceof Emails\VatReviewEmail ) {
			return;
		}
		// phpcs:disable WordPress.DB.SlowDBQuery -- Pool-sized current-source lookup, not body/event history.
		$users = get_users(
			array(
				'fields'     => 'ID',
				'number'     => Capacity::LIMITS['ordinary']['count'],
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'meta_key'   => self::PENDING,
				'meta_value' => 'yes',
			)
		); // phpcs:ignore WordPress.DB.SlowDBQuery -- Bounded native pending source query, no copied body queue.
		// phpcs:enable
		foreach ( $users as $id ) {
			$email->trigger( (int) $id );
		}
	}

	/**
	 * Native approved privacy erasure tombstones pending generations and holds an old job.
	 *
	 * @param array<string,mixed> $response Woo's native erasure result.
	 * @param \WC_Customer        $customer Native erased account.
	 * @return array<string,mixed> Unchanged native response.
	 * @throws \RuntimeException Busy erasure cannot claim completion.
	 */
	public function erase( array $response, \WC_Customer $customer ): array {
		$id    = $customer->get_id();
		$done  = false;
		$fence = ConnectionFence::enter();
		try {
			Lock::run(
				'vat-source-' . $id,
				static function () use ( $id, &$done ): void {
					if ( ConnectionFence::transaction_active() ) {
						return;
					}
					$transaction = new NativeTransaction();
					try {
						wp_cache_delete( $id, 'user_meta' );
						$old = self::meta( $id, self::SOURCE, true );
						$job = is_array( $old ) ? (int) ( $old['job'] ?? 0 ) : 0;
						if ( $job > 0 && ( new JobStore() )->load( $job ) ) {
							$hold = array( 'reason' => 'erased_vat_source' );
							update_post_meta( $job, NotificationHold::META, $hold );
							wp_cache_delete( $job, 'post_meta' );
							if ( get_post_meta( $job, NotificationHold::META, true ) !== $hold ) {
								throw new \RuntimeException( 'vat_notice_erasure_hold_failed' );
							}
						}
						// Even an account with no previous source needs a witness tombstone:
						// an in-flight first VIES response must not revive erased metadata.
						$tombstone = array(
							'version' => wp_generate_uuid4(),
							'erased'  => true,
							'job'     => $job,
						);
						update_user_meta( $id, self::SOURCE, $tombstone );
						update_user_meta( $id, self::PENDING, 'no' );
						wp_cache_delete( $id, 'user_meta' );
						if ( self::meta( $id, self::SOURCE, true ) !== $tombstone || 'no' !== self::meta( $id, self::PENDING, true ) ) {
							throw new \RuntimeException( 'vat_notice_erasure_readback_failed' );
						}
						$transaction->commit();
						$done = true;
					} catch ( \Throwable $error ) {
						self::rollback( $transaction );
						wp_cache_delete( $id, 'user_meta' );
					}
				},
				1
			);
		} finally {
			$fence->close();
		}
		if ( ! $done ) {
			throw new \RuntimeException( 'vat_notice_erasure_unconfirmed' );
		}
		return $response;
	}

	/**
	 * A lost native commit is explicit unknown, never a new-connection compensation.
	 *
	 * @param NativeTransaction $transaction Original short writer.
	 */
	private static function rollback( NativeTransaction $transaction ): void {
		try {
			$transaction->rollback();
		} catch ( \Throwable $error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Caller returns an explicit unavailable result; no query or fake rollback proof follows.
		}
	}
}
