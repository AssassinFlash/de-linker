<?php
/**
 * What a Quotation says.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use DateTimeImmutable;
use Linker\Commerce\Registration\VatVerdict;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Vocabulary\LocaleFormat;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Collects the content of a Quotation from the inquiry and the
 * settings: seller, buyer, lines, tax as WooCommerce
 * calculated it for the inquiry, total, number and validity.
 */
final class Document {

	/**
	 * Days a Quotation is valid (owner ruling 2026-10-09, AGENTS.md §2).
	 */
	public const VALID_DAYS = 30;

	/**
	 * Sets up the document.
	 *
	 * @param Options $options The plugin settings.
	 */
	public function __construct( private readonly Options $options ) {}

	/**
	 * The day a Quotation issued at a time stops being valid.
	 *
	 * @param DateTimeImmutable $issued Time of issue.
	 */
	public static function valid_until( DateTimeImmutable $issued ): DateTimeImmutable {
		return $issued->modify( '+' . self::VALID_DAYS . ' days' );
	}

	/**
	 * Format the unit before discount, discount for all units, and net line amount.
	 *
	 * @param WC_Order              $order    Order supplying Woo's unit rounding.
	 * @param WC_Order_Item_Product $item     Line being issued or its detached snapshot.
	 * @param string                $currency Currency of the quotation.
	 * @return array{unit:string, discount:string, total:string}
	 */
	public static function line_prices( WC_Order $order, WC_Order_Item_Product $item, string $currency ): array {
		$format   = array( 'currency' => $currency );
		$decimals = wc_get_price_decimals();
		$total    = (float) $item->get_total();
		$discount = round( (float) $item->get_subtotal(), $decimals ) - round( $total, $decimals );
		return array(
			'unit'     => wc_price( $order->get_item_subtotal( $item, false, true ), $format ),
			'discount' => $discount > 0 ? wc_price( $discount, $format ) : '',
			'total'    => wc_price( $total, $format ),
		);
	}

	/**
	 * The template data of a Quotation, in the current language.
	 *
	 * @param WC_Order          $order  Inquiry.
	 * @param string            $number Quotation number.
	 * @param DateTimeImmutable $issued Time of issue.
	 * @return array<string, mixed>
	 */
	public function data( WC_Order $order, string $number, DateTimeImmutable $issued ): array {
		$currency = array( 'currency' => $order->get_currency() );
		$lines    = array();
		$position = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$lines[] = array(
				'position' => ++$position,
				'name'     => $item->get_name(),
				'sku'      => $product instanceof \WC_Product ? $product->get_sku() : '',
				'quantity' => $item->get_quantity(),
			) + self::line_prices( $order, $item, $currency['currency'] );
		}
		$fees     = array();
		$shipping = array_filter( $order->get_shipping_methods(), static fn ( $method ): bool => 0.0 !== (float) $method->get_total() );
		foreach ( array_merge( $order->get_fees(), $shipping ) as $fee ) {
			$fees[] = array(
				'name'  => $fee->get_name(),
				'total' => wc_price( (float) $fee->get_total(), $currency ),
			);
		}
		$taxes = array();
		foreach ( $order->get_tax_totals() as $tax ) {
			$taxes[] = array(
				'label'  => (string) $tax->label,
				'amount' => (string) $tax->formatted_amount,
			);
		}

		$address = $order->get_address( 'billing' );
		unset( $address['first_name'], $address['last_name'], $address['company'], $address['email'], $address['phone'] );
		$format = LocaleFormat::date_format();
		$gross  = (float) $order->get_total();

		return array(
			'number'      => $number,
			'inquiry'     => '#' . $order->get_order_number(),
			'issued'      => wp_date( $format, $issued->getTimestamp() ),
			'valid_until' => wp_date( $format, self::valid_until( $issued )->getTimestamp() ),
			'seller'      => $this->options->seller(),
			'buyer'       => array(
				'company' => $order->get_billing_company(),
				'name'    => $order->get_formatted_billing_full_name(),
				'address' => array_values( array_filter( explode( '<br/>', WC()->countries->get_formatted_address( $address ) ) ) ),
				'vat_id'  => (string) $order->get_meta( '_' . VatVerdict::VAT_META ),
				'email'   => $order->get_billing_email(),
			),
			'lines'       => $lines,
			'fees'        => $fees,
			'subtotal'    => wc_price( $gross - (float) $order->get_total_tax(), $currency ),
			'taxes'       => $taxes,
			'total'       => wc_price( $gross, $currency ),
		);
	}
}
