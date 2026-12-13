<?php
/**
 * Read the VAT check recorded for an account, without scheduling a new check.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

/** Saved fields, recognized outcomes and their review labels. */
class VatVerdict {

	/**
	 * Verdicts.
	 */
	public const VALID      = 'valid';
	public const INVALID    = 'invalid';
	public const UNVERIFIED = 'unverified';
	public const NONE       = 'none';

	/**
	 * Customer meta: the VAT ID is WooCommerce's billing field billing_vat_id
	 * (BillingVatField); the verdict, its detail, the number it is for and when.
	 */
	public const VAT_META       = 'billing_vat_id';
	public const STATUS_META    = 'linker_vat_status';
	public const DETAIL_META    = 'linker_vat_detail';
	public const NUMBER_META    = 'linker_vat_checked_number';
	public const CHECKED_META   = 'linker_vat_checked_at';
	public const ORDER_STATUS   = '_linker_vat_status';
	public const CHANGED_ACTION = 'linker_commerce_vat_status_changed';

	/**
	 * Detail of a number VIES cannot check because it is not an EU VAT ID.
	 */
	public const NOT_EU = 'not an EU VAT ID';

	/**
	 * The customer's current verdict, '' before any check.
	 *
	 * @param int $user_id Customer.
	 */
	public function status( int $user_id ): string {
		$status = get_user_meta( $user_id, self::STATUS_META, true );
		return self::known( $status );
	}

	/**
	 * The name of a verdict, for staff.
	 *
	 * @param string $status Verdict.
	 */
	public static function label( string $status ): string {
		$labels = array(
			self::VALID      => __( 'Valid (VIES)', 'linker-commerce' ),
			self::INVALID    => __( 'Not valid according to VIES – review', 'linker-commerce' ),
			self::UNVERIFIED => __( 'Not checked (VIES unavailable or not an EU VAT ID) – review', 'linker-commerce' ),
			self::NONE       => __( 'No VAT ID given', 'linker-commerce' ),
		);
		return $labels[ $status ] ?? __( 'Not checked yet', 'linker-commerce' );
	}

	/**
	 * Whether a stored verdict stands for its number: every verdict except a
	 * check VIES could not answer (service or member state unavailable).
	 *
	 * @param int    $user_id Customer.
	 * @param string $status  Stored verdict.
	 */
	protected function is_final( int $user_id, string $status ): bool {
		if ( self::UNVERIFIED === $status ) {
			return self::NOT_EU === get_user_meta( $user_id, self::DETAIL_META, true );
		}
		return '' !== $status;
	}

	/**
	 * Return only an outcome we can interpret. Unknown metadata requires a new check.
	 *
	 * @param mixed $value Saved outcome.
	 */
	public static function known( mixed $value ): string {
		return in_array( $value, array( self::VALID, self::INVALID, self::UNVERIFIED, self::NONE ), true ) ? $value : '';
	}
}
