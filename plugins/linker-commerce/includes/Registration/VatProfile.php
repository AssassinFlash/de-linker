<?php
/**
 * A customer's VAT ID and its VIES verdict.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use WC_Order;

/**
 * The one place that checks a customer's VAT ID and keeps the verdict. A number
 * is checked when it is new or changed, never again for the same number, and
 * the team hears about it only when the verdict changes (docs/specs/11-commerce.md,
 * Mail; mail-root-cause.md §5 M5). A failed or impossible check never blocks the
 * customer; the account is flagged instead.
 */
final class VatProfile extends VatVerdict {

	/**
	 * Sets up the profile.
	 *
	 * @param ViesClient $vies The VIES client.
	 * @param VatNotice  $notices Native current-version source association.
	 */
	public function __construct( private readonly ViesClient $vies, private readonly VatNotice $notices = new VatNotice() ) {}

	/**
	 * Checks the customer's VAT ID if it is new or changed, or if VIES could not
	 * answer last time, and keeps the verdict.
	 *
	 * @param int    $user_id Customer.
	 * @param string $input   VAT ID as entered.
	 * @param bool   $notify  Whether a changed verdict is announced (false at registration,
	 *                        whose notification carries the first verdict).
	 * @return string The verdict.
	 */
	public function update( int $user_id, string $input, bool $notify ): string {
		$normalized = VatNumber::normalize( $input );
		$previous   = $this->status( $user_id );
		if ( $this->is_final( $user_id, $previous ) && get_user_meta( $user_id, self::NUMBER_META, true ) === $normalized ) {
			return $previous;
		}

		$witness = $this->notices->version( $user_id );
		$result  = $this->verdict( $normalized );
		$source  = $this->notices->persist( $user_id, $normalized, $result, $notify, $witness );
		if ( $source instanceof \WP_Error ) {
			return $this->status( $user_id );
		}
		if ( 0 === $source['job'] ) {
			/** This action is documented in this class's native VAT status contract. */
			do_action( 'linker_commerce_vat_status_changed', $user_id, $source['previous'], $source['current'] );
		}
		return $result['status'];
	}

	/**
	 * Stores the verdict for this inquiry's VAT. Reuse a final account verdict
	 * only for the same number; an inquiry edit never updates the account.
	 *
	 * @param WC_Order $order Inquiry.
	 */
	public function snapshot( WC_Order $order ): void {
		$input       = $order->get_meta( '_' . self::VAT_META );
		$number      = VatNumber::normalize( is_string( $input ) ? $input : '' );
		$customer_id = $order->get_customer_id();
		$status      = $this->status( $customer_id );
		if ( 0 >= $customer_id || ! $this->is_final( $customer_id, $status ) || get_user_meta( $customer_id, self::NUMBER_META, true ) !== $number ) {
			$status = $this->verdict( $number )['status'];
		}
		$order->update_meta_data( self::ORDER_STATUS, $status );
	}

	/**
	 * The verdict for a normalized number.
	 *
	 * @param string $normalized VAT ID without spaces, dots and hyphens.
	 * @return array{status: string, detail: string}
	 */
	private function verdict( string $normalized ): array {
		if ( '' === $normalized ) {
			return array(
				'status' => self::NONE,
				'detail' => '',
			);
		}
		$vat = VatNumber::parse( $normalized );
		if ( null === $vat || ! $vat->is_checkable() ) {
			return array(
				'status' => self::UNVERIFIED,
				'detail' => self::NOT_EU,
			);
		}
		return $this->vies->check( $vat );
	}
}
