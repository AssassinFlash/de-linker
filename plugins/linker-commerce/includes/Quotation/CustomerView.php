<?php
/**
 * Customer-facing order details and receipt.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use Linker\Commerce\Gating\PriceDisplay;
use WC_Abstract_Order;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Product;

/**
 * Woo reloads the order inside its details template. Bind to the order ID
 * while those templates render, leaving staff edits and issuance untouched.
 */
final class CustomerView {
	private const TEMPLATES = array( 'checkout/thankyou.php', 'order/order-details.php', 'order/order-details-fulfillments.php' );

	/**
	 * A receipt can contain its own details table.
	 *
	 * @var list<int>
	 */
	private array $orders = array();

	/**
	 * Set up the customer price gate.
	 *
	 * @param PriceDisplay $prices Current account's price permission.
	 */
	public function __construct( private readonly PriceDisplay $prices ) {}

	/**
	 * Start a receipt or details table.
	 *
	 * @param string              $name Template name.
	 * @param string              $path Theme template directory.
	 * @param string              $located Resolved template path.
	 * @param array<string,mixed> $args Template variables.
	 */
	public function enter( string $name, string $path, string $located, array $args ): void {
		if ( in_array( $name, self::TEMPLATES, true ) ) {
			$order          = $args['order'] ?? null;
			$this->orders[] = $order instanceof WC_Order ? $order->get_id() : (int) ( $args['order_id'] ?? 0 );
		}
	}

	/**
	 * Restore the outer scope.
	 *
	 * @param string $name Template name.
	 */
	public function leave( string $name ): void {
		if ( in_array( $name, self::TEMPLATES, true ) ) {
			array_pop( $this->orders );
		}
	}

	/**
	 * Match the order reloaded for this template.
	 *
	 * @param WC_Abstract_Order $order Order or refund.
	 */
	private function current( WC_Abstract_Order $order ): ?WC_Order {
		return $this->orders && $order instanceof WC_Order && end( $this->orders ) === $order->get_id() ? $order : null;
	}

	/**
	 * Project the detached lines only for the customer product table.
	 *
	 * @param array<int,WC_Order_Item> $items Order items.
	 * @param WC_Abstract_Order        $order Order or refund.
	 * @param string[]                 $types Requested item types.
	 * @return array<int,WC_Order_Item>
	 */
	public function items( array $items, WC_Abstract_Order $order, array $types ): array {
		$current = $this->current( $order );
		return $current && array( 'line_item' ) === $types ? IssuedTerms::products( $current ) ?? $items : $items;
	}

	/**
	 * Label the net prices using the same amounts as the issued document.
	 *
	 * @param string            $value Formatted subtotal.
	 * @param WC_Order_Item     $item Product line.
	 * @param WC_Abstract_Order $order Order or refund.
	 */
	public function line_total( string $value, WC_Order_Item $item, WC_Abstract_Order $order ): string {
		$current = $this->current( $order );
		$terms   = $current ? IssuedTerms::read( $current ) : null;
		if ( null === $terms || ! $item instanceof WC_Order_Item_Product ) {
			return $value;
		}
		if ( ! $terms || ! $this->prices->sees_prices() ) {
			return '';
		}
		$prices = Document::line_prices( $current, $item, $terms['currency'] );
		$sku    = (string) $item->get_meta( IssuedTerms::SKU_META );
		$unit   = esc_html__( 'Unit price (net)', 'linker-commerce' );
		if ( '' !== $prices['discount'] ) {
			$unit .= ' <small>' . esc_html__( 'Before discount', 'linker-commerce' ) . '</small>';
		}
		$html = '<dl class="linker-quotation-line">';
		if ( '' !== $sku ) {
			$html .= '<div data-field="sku"><dt>' . esc_html__( 'Product no.', 'linker-commerce' ) . '</dt><dd>' . esc_html( $sku ) . '</dd></div>';
		}
		$html .= '<div data-field="unit"><dt>' . $unit . '</dt><dd>' . wp_kses_post( $prices['unit'] ) . '</dd></div>';
		if ( '' !== $prices['discount'] ) {
			$html .= '<div data-field="discount"><dt>' . esc_html__( 'Discount', 'linker-commerce' ) . '</dt><dd>' . wp_kses_post( $prices['discount'] ) . '</dd></div>';
		}
		$html .= '<div data-field="total"><dt>' . esc_html__( 'Amount (net)', 'linker-commerce' ) . '</dt><dd>' . wp_kses_post( $prices['total'] ) . '</dd></div>';
		return $html . '</dl>';
	}

	/**
	 * Use the same fees, net subtotal and tax breakdown as the issued PDF.
	 * PriceDisplay still filters the table for the current visitor.
	 *
	 * @param array<string,mixed> $rows Woo's current totals.
	 * @param WC_Abstract_Order   $order Order or refund.
	 * @return array<string,mixed>
	 */
	public function totals( array $rows, WC_Abstract_Order $order ): array {
		$current = $this->current( $order );
		$terms   = $current ? IssuedTerms::read( $current ) : null;
		if ( ! $terms ) {
			return null === $terms ? $rows : array();
		}
		$row  = static fn ( string $label, float $amount ): array => array(
			'label' => $label,
			'value' => wc_price( $amount, array( 'currency' => $terms['currency'] ) ),
		);
		$rows = array();
		foreach ( $terms['fees'] as $i => $fee ) {
			$rows[ 'fee_' . $i ] = $row( $fee['name'], (float) $fee['total'] );
		}
		$rows['cart_subtotal'] = $row( __( 'Subtotal (net)', 'linker-commerce' ), (float) $terms['total'] - (float) $terms['total_tax'] );
		foreach ( $terms['taxes'] as $i => $tax ) {
			$rows[ 'tax_' . $i ] = $row( $tax['label'], (float) $tax['amount'] );
		}
		$rows['order_total']        = $row( __( 'Total', 'linker-commerce' ), (float) $terms['total'] );
		$rows['quotation_validity'] = array(
			'label' => __( 'Quotation', 'linker-commerce' ),
			'value' => esc_html( Validity::label( $current ) ),
		);
		return $rows;
	}

	/**
	 * The thank-you overview prints this separately from the table.
	 *
	 * @param string            $value Formatted total.
	 * @param WC_Abstract_Order $order Order or refund.
	 */
	public function receipt_total( string $value, WC_Abstract_Order $order ): string {
		$current = $this->current( $order );
		return $current && null !== IssuedTerms::read( $current ) ? $this->prices->formatted_total( $current ) : $value;
	}
}
