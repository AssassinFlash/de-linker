<?php
/**
 * Normalize customer entity evidence without retaining raw credential keys.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

/** Stable comparison keys for evidence matching. */
final class Normalizer {

	/** Normalize a company name for comparison only. */
	public static function company_key( string $value ): string {
		$value = trim( strip_tags( $value ) );
		$value = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $value ) ?? '';
		$value = preg_replace( '/\s+/u', ' ', $value ) ?? '';
		return strtolower( trim( $value ) );
	}

	/** Normalize a VAT identifier while keeping its country prefix. */
	public static function vat_key( string $value ): string {
		$value = strtolower( preg_replace( '/[^a-z0-9]/i', '', $value ) ?? '' );
		if ( str_starts_with( $value, 'atu' ) ) {
			$value = 'at' . substr( $value, 3 );
		}
		return $value;
	}

	/** Pseudonymize a validated email address using the site auth salt. */
	public static function email_key( string $value ): string {
		return hash_hmac( 'sha256', 'customer-email|' . strtolower( trim( $value ) ), wp_salt( 'auth' ) );
	}
}
