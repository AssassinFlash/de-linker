<?php
/**
 * Customer-visible commercial terms of the current private PDF.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/** Keep later order edits out of the customer's account until staff issue a revision. */
final class IssuedTerms {
	public const META     = '_linker_quotation_terms';
	public const SKU_META = '_linker_quotation_sku';

	/**
	 * Capture only commercial fields, never buyer details or a file path.
	 *
	 * @param WC_Order $order Recalculated inquiry used to render the document.
	 * @param string   $number PDF number.
	 * @param string   $issued Issue timestamp.
	 * @return array<string,mixed>
	 */
	public static function capture( WC_Order $order, string $number, string $issued ): array {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$lines[] = array(
				'name'         => $item->get_name(),
				'sku'          => $product instanceof WC_Product ? $product->get_sku() : '',
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'quantity'     => (int) $item->get_quantity(),
				'subtotal'     => (string) $item->get_subtotal(),
				'total'        => (string) $item->get_total(),
			);
		}
		$fees     = array();
		$shipping = array_filter( $order->get_shipping_methods(), static fn ( $method ): bool => 0.0 !== (float) $method->get_total() );
		foreach ( array_merge( $order->get_fees(), $shipping ) as $fee ) {
			$fees[] = array(
				'name'  => $fee->get_name(),
				'total' => (string) $fee->get_total(),
			);
		}
		$taxes = array();
		foreach ( $order->get_tax_totals() as $tax ) {
			$taxes[] = array(
				'label'  => (string) $tax->label,
				'amount' => (string) $tax->amount,
			);
		}
		return array(
			'order_id'  => $order->get_id(),
			'number'    => $number,
			'issued'    => $issued,
			'currency'  => $order->get_currency(),
			'total'     => (string) $order->get_total(),
			'total_tax' => (string) $order->get_total_tax(),
			'lines'     => $lines,
			'fees'      => $fees,
			'taxes'     => $taxes,
		);
	}

	/**
	 * Null means unsigned. An empty array means PDF only, including legacy orders.
	 *
	 * @param WC_Order $order Inquiry.
	 * @return array<string,mixed>|null
	 */
	public static function read( WC_Order $order ): ?array {
		$number = $order->get_meta( IssuedQuotation::NUMBER_META );
		if ( ! $number ) {
			return null;
		}
		$data = $order->get_meta( self::META );
		if ( ! is_array( $data ) || ( $data['order_id'] ?? null ) !== $order->get_id()
			|| ( $data['number'] ?? null ) !== $number
			|| empty( $data['issued'] ) || $data['issued'] !== (string) $order->get_meta( IssuedQuotation::ISSUED_META )
			|| ! $order->get_meta( IssuedQuotation::FILE_META )
			|| ! is_string( $data['currency'] ?? null ) || ! preg_match( '/^[A-Z]{3}$/D', $data['currency'] )
			|| ! self::amount( $data['total'] ?? null ) || (float) $data['total'] <= 0
			|| ! self::amount( $data['total_tax'] ?? null )
			|| empty( $data['lines'] ) || ! is_array( $data['lines'] )
			|| ! is_array( $data['fees'] ?? null ) || ! is_array( $data['taxes'] ?? null ) ) {
			return array();
		}
		foreach ( $data['lines'] as $line ) {
			if ( ! is_string( $line['name'] ?? null ) || '' === trim( $line['name'] ) || ! is_string( $line['sku'] ?? null )
				|| ! is_int( $line['quantity'] ?? null ) || $line['quantity'] < 1
				|| ! is_int( $line['product_id'] ?? null ) || $line['product_id'] < 0
				|| ! is_int( $line['variation_id'] ?? null ) || $line['variation_id'] < 0
				|| ! self::amount( $line['subtotal'] ?? null ) || ! self::amount( $line['total'] ?? null ) || (float) $line['total'] <= 0 ) {
				return array();
			}
		}
		foreach ( $data['fees'] as $fee ) {
			if ( ! is_string( $fee['name'] ?? null ) || ! self::amount( $fee['total'] ?? null ) ) {
				return array();
			}
		}
		foreach ( $data['taxes'] as $tax ) {
			if ( ! is_string( $tax['label'] ?? null ) || ! self::amount( $tax['amount'] ?? null ) ) {
				return array();
			}
		}
		return $data;
	}

	/**
	 * Validate the persisted decimal independently of the store locale.
	 *
	 * @param mixed $value Stored decimal. Fees may be negative.
	 */
	private static function amount( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^-?[0-9]+(?:\.[0-9]+)?$/D', $value );
	}

	/**
	 * Detached lines for customer templates. Deleted options cannot become parent orders.
	 *
	 * @param WC_Order $order Inquiry.
	 * @return WC_Order_Item_Product[]|null
	 */
	public static function products( WC_Order $order ): ?array {
		$terms = self::read( $order );
		if ( null === $terms ) {
			return null;
		}
		$items = array();
		foreach ( $terms['lines'] ?? array() as $line ) {
			$item = new WC_Order_Item_Product();
			$item->set_name( $line['name'] );
			$item->add_meta_data( self::SKU_META, $line['sku'] );
			$item->set_quantity( $line['quantity'] );
			$item->set_subtotal( $line['subtotal'] );
			$item->set_total( $line['total'] );
			if ( $line['product_id'] && 'product' === get_post_type( $line['product_id'] )
				&& ( ! $line['variation_id'] || 'product_variation' === get_post_type( $line['variation_id'] ) ) ) {
				$item->set_product_id( $line['product_id'] );
				$item->set_variation_id( $line['variation_id'] );
			}
			$items[] = $item;
		}
		return $items;
	}

	/**
	 * Use live Woo lines only until the first issue.
	 *
	 * @param WC_Order $order Inquiry.
	 * @return \WC_Order_Item[]
	 */
	public static function items( WC_Order $order ): array {
		return self::products( $order ) ?? $order->get_items();
	}
}
