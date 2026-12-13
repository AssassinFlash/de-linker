<?php
/**
 * Deliver a single current VAT decision through the native outbox.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Mail\ConnectionFence;
use Linker\Commerce\Mail\CapacityHealth;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\DeliverySchedule;

/** The immutable source witness and the handoff to the outgoing job. */
class VatDelivery {
	public const SOURCE  = '_linker_vat_notice_source';
	public const PENDING = '_linker_vat_notice_pending';

	/**
	 * Capture current native facts, atomically acknowledge only their exact version.
	 *
	 * @param int      $id Native account.
	 * @param callable $capture Native template preview.
	 * @phpstan-param callable(array<string,mixed>):?Message $capture
	 */
	public function deliver( int $id, callable $capture ): void {
		$job   = 0;
		$fence = ConnectionFence::enter();
		try {
			Lock::run(
				'vat-source-' . $id,
				static function () use ( $id, $capture, &$job ): void {
					clean_user_cache( $id );
					wp_cache_delete( $id, 'user_meta' );
					$record = self::meta( $id, self::SOURCE, true );
					if ( ! get_userdata( $id ) || ! is_array( $record ) || ! empty( $record['erased'] ) || 0 !== ( $record['job'] ?? -1 ) || 'yes' !== self::meta( $id, self::PENDING, true ) || ! is_string( $record['source'] ?? null ) ) {
						return;
					}
					if ( ! hash_equals( $record['source'], self::fingerprint( $id ) ) ) {
						// Only unchanged native VAT facts permit rebinding a current email.
						// Erasure/new verdict generations remain authoritative and cannot revive.
						if ( ! is_string( $record['verdict'] ?? null ) || ! hash_equals( $record['verdict'], self::fingerprint( $id, false ) ) ) {
							return;
						}
						try {
							$record = NativeTransaction::run(
								static function () use ( $id, $record ): array {
									wp_cache_delete( $id, 'user_meta' );
									if ( self::meta( $id, self::SOURCE, true ) !== $record || ! hash_equals( $record['verdict'], self::fingerprint( $id, false ) ) ) {
										throw new \RuntimeException( 'vat_notice_rebind_source_changed' );
									}
									$latest = array_merge(
										$record,
										array(
											'version' => wp_generate_uuid4(),
											'source'  => self::fingerprint( $id ),
										)
									);
									update_user_meta( $id, self::SOURCE, $latest );
									wp_cache_delete( $id, 'user_meta' );
									if ( self::meta( $id, self::SOURCE, true ) !== $latest ) {
										throw new \RuntimeException( 'vat_notice_rebind_readback_failed' );
									}
									return $latest;
								}
							);
						} catch ( \Throwable $error ) {
							CapacityHealth::failed();
							return;
						}
					}
					$message = $capture( $record );
					if ( ! $message instanceof Message ) {
						// Explicit native disabled/no-recipient policy, not accepted mail.
						return;
					}
					$job = ( new JobStore() )->create(
						$message,
						0,
						static function ( int $job ) use ( $id, $record ): void {
							wp_cache_delete( $id, 'user_meta' );
							if ( self::meta( $id, self::SOURCE, true ) !== $record || ! hash_equals( $record['source'], self::fingerprint( $id ) ) ) {
								throw new \RuntimeException( 'vat_notice_generation_changed' );
							}
							$accepted = array_merge( $record, array( 'job' => $job ) );
							update_user_meta( $id, self::SOURCE, $accepted );
							update_user_meta( $id, self::PENDING, 'no' );
							wp_cache_delete( $id, 'user_meta' );
							if ( self::meta( $id, self::SOURCE, true ) !== $accepted || 'no' !== self::meta( $id, self::PENDING, true ) ) {
								throw new \RuntimeException( 'vat_notice_ack_readback_failed' );
							}
						}
					);
					if ( $job < 1 ) {
						CapacityHealth::failed();
					}
				}
			);
		} finally {
			$fence->close();
		}
		if ( $job > 0 ) {
			/** This action is documented in Mail\Module::register(). */
			do_action( DeliverySchedule::HOOK, $job ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Existing original-job consumer, outside user/site locks.
		}
	}

	/**
	 * Native current fields remain in their original place; only their HMAC is stored.
	 *
	 * @param int  $id Native account.
	 * @param bool $email Include the mutable native contact address.
	 */
	protected static function fingerprint( int $id, bool $email = true ): string {
		clean_user_cache( $id );
		$user   = $email ? get_userdata( $id ) : false;
		$fields = $email ? array( $user instanceof \WP_User ? $user->user_email : '' ) : array();
		foreach ( array( VatVerdict::STATUS_META, VatVerdict::DETAIL_META, VatVerdict::NUMBER_META, VatVerdict::CHECKED_META ) as $key ) {
			$fields[] = (string) self::meta( $id, $key, true );
		}
		return hash_hmac( 'sha256', (string) wp_json_encode( $fields ), wp_salt( 'nonce' ) );
	}

	/**
	 * Read mutable native metadata after another acknowledged transaction.
	 *
	 * @param int    $id Native account.
	 * @param string $key Exact source field.
	 * @param bool   $single WordPress native single-value mode.
	 * @phpstan-impure
	 * @return mixed Actual native metadata, never a cached rule assumption.
	 */
	protected static function meta( int $id, string $key, bool $single = true ): mixed {
		return get_user_meta( $id, $key, $single );
	}
}
