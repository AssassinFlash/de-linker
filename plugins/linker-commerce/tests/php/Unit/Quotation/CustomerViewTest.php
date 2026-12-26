<?php
/**
 * Customer quotation line calculations and price gate.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Quotation;

use Linker\Commerce\Gating\PriceDisplay;
use Linker\Commerce\Quotation\CustomerView;
use Linker\Commerce\Quotation\IssuedQuotation;
use Linker\Commerce\Quotation\IssuedTerms;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WC_Order_Item_Product;
use WP_Mock;

/**
 * Unit, discount and line amount in the buyer's order table.
 *
 * @covers \Linker\Commerce\Quotation\CustomerView
 */
final class CustomerViewTest extends TestCase {

	/** Two units at 120 net, a 40 discount on the whole line, and 200 due before tax. */
	public function test_issued_line_separates_unit_discount_and_amount(): void {
		$this->plain_text();
		$view = new CustomerView( new PriceDisplay( $this->approved_state() ) );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
		WP_Mock::userFunction( 'wc_get_price_decimals' )->andReturn( 2 );
		WP_Mock::userFunction( 'wc_price' )->andReturnUsing( static fn( float $amount, array $args ): string => $amount . ' ' . $args['currency'] );

		$terms = array(
			'order_id'  => 23,
			'number'    => 'Q-23',
			'issued'    => '2026-10-11',
			'currency'  => 'EUR',
			'total'     => '200',
			'total_tax' => '0',
			'fees'      => array(),
			'taxes'     => array(),
			'lines'     => array(
				array(
					'name'         => 'H2-12K-T3',
					'sku'          => 'Q-H2-12',
					'product_id'   => 0,
					'variation_id' => 0,
					'quantity'     => 2,
					'subtotal'     => '240',
					'total'        => '200',
				),
			),
		);
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 23 );
		$order->allows( 'get_meta' )->with( IssuedQuotation::NUMBER_META )->andReturn( 'Q-23' );
		$order->allows( 'get_meta' )->with( IssuedQuotation::ISSUED_META )->andReturn( '2026-10-11' );
		$order->allows( 'get_meta' )->with( IssuedQuotation::FILE_META )->andReturn( 'Q-23.pdf' );
		$order->allows( 'get_meta' )->with( IssuedTerms::META )->andReturn( $terms );
		$line = Mockery::mock( WC_Order_Item_Product::class );
		$line->allows( 'get_meta' )->with( IssuedTerms::SKU_META )->andReturn( 'Q-H2-12' );
		$line->allows( 'get_subtotal' )->andReturn( '240' );
		$line->allows( 'get_total' )->andReturn( '200' );
		$order->allows( 'get_item_subtotal' )->with( $line, false, true )->andReturn( 120.0 );

		$view->enter( 'order/order-details.php', '', '', array( 'order' => $order ) );
		$html = $view->line_total( 'unissued', $line, $order );
		$this->assertStringContainsString( 'Product no.', $html );
		$this->assertStringContainsString( 'Q-H2-12', $html );
		$this->assertStringContainsString( 'Unit price (net)', $html );
		$this->assertStringContainsString( 'Before discount', $html );
		$this->assertStringContainsString( '120 EUR', $html );
		$this->assertStringContainsString( 'Discount', $html );
		$this->assertStringContainsString( '40 EUR', $html );
		$this->assertStringContainsString( 'Amount (net)', $html );
		$this->assertStringContainsString( '200 EUR', $html );
		$this->signed_in( 0 );
		$this->assertSame( '', $view->line_total( 'unissued', $line, $order ) );
		$view->leave( 'order/order-details.php' );
		$this->assertSame( 'unissued', $view->line_total( 'unissued', $line, $order ) );
	}
}
