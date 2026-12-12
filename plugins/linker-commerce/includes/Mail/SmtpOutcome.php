<?php
/**
 * Last SMTP result, without server text or configuration values (#297 review).
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

/**
 * Only the last timestamp, status and fixed reason category are persisted.
 */
final class SmtpOutcome {

	public const OPTION                = 'linker_commerce_internal_smtp_outcome';
	public const CUSTOMER_OPTION       = 'linker_commerce_customer_smtp_outcome';
	public const SMTP_FAILURE          = 'smtp_failure';
	public const IDENTITY_MISMATCH     = 'identity_mismatch';
	public const CONFIGURATION_INVALID = 'configuration_invalid';

	/**
	 * Records an SMTP attempt; PHP mail fallback does not overwrite this result.
	 *
	 * @param bool   $success Whether SMTP accepted the message.
	 * @param string $reason Fixed failure category, never a server response.
	 * @param bool   $customer Keep the separate customer relay status independent of team mail.
	 */
	public function record( bool $success, string $reason = self::SMTP_FAILURE, bool $customer = false ): void {
		update_option(
			$customer ? self::CUSTOMER_OPTION : self::OPTION,
			array(
				'at'     => time(),
				'status' => $success ? 'success' : 'failure',
				'reason' => $success ? '' : ( in_array( $reason, array( self::IDENTITY_MISMATCH, self::CONFIGURATION_INVALID ), true ) ? $reason : self::SMTP_FAILURE ),
			),
			false
		);
	}

	/**
	 * The last valid result, or null before the first recorded SMTP attempt.
	 *
	 * @param bool $customer Read the separate customer relay.
	 * @return array{at: int, status: string, reason: string}|null
	 */
	public function last( bool $customer = false ): ?array {
		$value = get_option( $customer ? self::CUSTOMER_OPTION : self::OPTION );
		if ( ! is_array( $value ) || ! isset( $value['at'], $value['status'], $value['reason'] ) || ! is_int( $value['at'] ) || ! in_array( $value['status'], array( 'success', 'failure' ), true ) || ! in_array( $value['reason'], array( '', self::SMTP_FAILURE, self::IDENTITY_MISMATCH, self::CONFIGURATION_INVALID ), true ) ) {
			return null;
		}
		return array(
			'at'     => $value['at'],
			'status' => $value['status'],
			'reason' => $value['reason'],
		);
	}
}
