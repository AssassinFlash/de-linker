<?php
/**
 * Recover an unconfirmed paid-search submission without repeating its writes.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use InvalidArgumentException;
use Linker\Commerce\Inquiry\Assessment\Lock;
use RuntimeException;

/** The original inquiry owns the receipt. A request ID alone grants no access. */
final class InquiryReceipt {
	/**
	 * Serialize only matching attempts, after origin, proof and upload checks.
	 *
	 * @param array<string,mixed>                         $input  Posted fields, excluding query parameters.
	 * @param array<string,string|int>                    $row    Validated inquiry columns.
	 * @param array{name:string,size:int,tmp:string}|null $upload Validated temporary upload.
	 * @param callable(array<string,string|int>):?string  $create Reserve capacity and persist a new submission.
	 * @return string|null Original reference, or null when the hourly allowance is exhausted.
	 * @throws InvalidArgumentException Incomplete credentials or conflicting submission.
	 * @throws RuntimeException Receipt lookup or serialization failed.
	 */
	public static function submit( array $input, array $row, ?array $upload, callable $create ): ?string {
		// Previously loaded forms have neither field. Never downgrade a partial pair.
		if ( ! array_key_exists( 'request_id', $input ) && ! array_key_exists( 'receipt_token', $input ) ) {
			return $create( $row );
		}
		foreach ( array( 'request_id', 'receipt_token' ) as $field ) {
			if ( ! is_string( $input[ $field ] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $input[ $field ] ) ) {
				throw new InvalidArgumentException( 'invalid_input' );
			}
		}
		$key       = hash( 'sha256', $input['request_id'] );
		$binding   = self::binding( $input['receipt_token'], $row, $upload );
		$reference = null;
		$locked    = Lock::run(
			'lp-receipt-' . $key,
			static function () use ( $key, $binding, $row, $create, &$reference ): void {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh receipt read under the request mutex, including immediately after a concurrent commit.
				$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT reference_code, request_binding FROM %i WHERE request_key = %s', $wpdb->prefix . 'linker_lp_inquiries', $key ), ARRAY_A );
				if ( '' !== $wpdb->last_error ) {
					throw new RuntimeException( 'receipt_read_failed' );
				}
				if ( null !== $stored ) {
					if ( ! hash_equals( (string) $stored['request_binding'], $binding ) ) {
						throw new InvalidArgumentException( 'invalid_input' );
					}
					$reference = (string) $stored['reference_code'];
					return;
				}
				$row['request_key']     = $key;
				$row['request_binding'] = $binding;
				$reference              = $create( $row );
			},
			1,
			true
		);
		if ( ! $locked ) {
			throw new RuntimeException( 'receipt_busy' );
		}
		return $reference;
	}

	/**
	 * Bind a separate random token to the submitted content. Preserve the original
	 * consent snapshot even if cookies or the time change before the retry.
	 *
	 * @param string                                      $token  Browser-held proof, never stored verbatim.
	 * @param array<string,string|int>                    $row    Normalized inquiry fields.
	 * @param array{name:string,size:int,tmp:string}|null $upload Validated temporary upload.
	 * @throws RuntimeException Failed to read the attachment.
	 */
	private static function binding( string $token, array $row, ?array $upload ): string {
		unset( $row['created_at_gmt'], $row['analytics_consented'], $row['ads_consented'] );
		if ( null !== $upload ) {
			$digest = hash_file( 'sha256', $upload['tmp'] );
			if ( false === $digest ) {
				throw new RuntimeException( 'attachment_read_failed' );
			}
			$row['attachment_meta'] = array( $upload['name'], $upload['size'], $digest );
		}
		ksort( $row );
		return hash_hmac( 'sha256', (string) wp_json_encode( array( $token, get_current_user_id(), $row ), JSON_THROW_ON_ERROR ), wp_salt( 'auth' ) );
	}
}
