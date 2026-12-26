<?php
/**
 * Tests for the content of a Quotation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Quotation;

use DateTimeImmutable;
use DateTimeZone;
use Linker\Commerce\Quotation\Document;
use Linker\Commerce\Quotation\Validity;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Product;
use WP_Mock;

/**
 * Tests for Document.
 *
 * @covers \Linker\Commerce\Quotation\Document
 */
final class DocumentTest extends TestCase {

	/** The whole last date belongs to the issued quote even over daylight savings. */
	public function test_validity_keeps_the_last_local_day(): void {
		$zone = new DateTimeZone( 'Europe/Berlin' );
		foreach ( array(
			'2026-03-01 23:30' => '2026-03-31',
			'2026-10-01 00:30' => '2026-10-31',
		) as $issued => $last_day ) {
			$terms = Validity::capture( new DateTimeImmutable( $issued, $zone ) );
			$end   = ( new DateTimeImmutable( $last_day, $zone ) )->modify( '+1 day' )->getTimestamp();
			$this->assertSame( $last_day, $terms['valid_until'] );
			$this->assertSame( $end, $terms['expires_at'] );
			$validity = Validity::from_terms( $terms );
			$this->assertNotNull( $validity );
			$this->assertFalse( $validity->expired( $end - 1 ) );
			$this->assertTrue( $validity->expired( $end ) );
			$this->assertNull( Validity::from_terms( array( 'expires_at' => $end + 86400 ) + $terms ) );
		}
		$this->assertNull( Validity::from_terms( array() ) );
	}

	/**
	 * Valid for 30 days (owner ruling 2026-10-09).
	 */
	public function test_valid_until(): void {
		$issued = new DateTimeImmutable( '2026-10-09 15:00', new DateTimeZone( 'Europe/Berlin' ) );

		$this->assertSame( 30, Document::VALID_DAYS );
		$this->assertSame( '2026-11-08', Document::valid_until( $issued )->format( 'Y-m-d' ) );
	}

	/**
	 * Two rows of one SKU keep their own quantities and discounts. Fees and freight count towards net.
	 */
	public function test_data(): void {
		WP_Mock::userFunction( '_x', array( 'return' => 'Y-m-d' ) );
		WP_Mock::userFunction( 'wp_date', array( 'return' => static fn ( string $format, int $time ): string => gmdate( $format, $time ) ) );
		WP_Mock::userFunction( 'wc_get_price_decimals', array( 'return' => 2 ) );
		WP_Mock::userFunction( 'wc_price', array( 'return' => static fn ( float $amount ): string => '€' . number_format( $amount, 2 ) ) );
		WP_Mock::userFunction( 'sanitize_email', array( 'return' => static fn ( string $email ): string => $email ) );
		$this->options(
			array(
				'woocommerce_store_address'   => 'Steinfeldstraße 3',
				'woocommerce_store_postcode'  => '39179',
				'woocommerce_store_city'      => 'Barleben',
				'woocommerce_default_country' => 'DE:DE-ST',
			)
		);
		$countries = Mockery::mock();
		$countries->allows( 'get_formatted_address' )->andReturn( 'Teststraße 1<br/>39179 Barleben' );
		$countries->allows( 'get_countries' )->andReturn( array( 'DE' => 'Germany' ) );
		$woocommerce            = new \stdClass();
		$woocommerce->countries = $countries;
		WP_Mock::userFunction( 'WC', array( 'return' => $woocommerce ) );

		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_sku' )->andReturn( 'DLK-SAJ-H210KT3' );
		$line = Mockery::mock( WC_Order_Item_Product::class );
		$line->allows( 'get_product' )->andReturn( $product );
		$line->allows( 'get_name' )->andReturn( 'SAJ H2-10K-T3' );
		$line->allows( 'get_quantity' )->andReturn( 2 );
		$line->allows( 'get_subtotal' )->andReturn( '3360' );
		$line->allows( 'get_total' )->andReturn( '1680' );
		$second = Mockery::mock( WC_Order_Item_Product::class );
		$second->allows( 'get_product' )->andReturn( $product );
		$second->allows( 'get_name' )->andReturn( 'SAJ H2-10K-T3' );
		$second->allows( 'get_quantity' )->andReturn( 1 );
		$second->allows( 'get_subtotal' )->andReturn( '1680' );
		$second->allows( 'get_total' )->andReturn( '1680' );
		$fee = Mockery::mock( WC_Order_Item_Fee::class );
		$fee->allows( 'get_name' )->andReturn( 'Packing' );
		$freight = Mockery::mock( \WC_Order_Item_Shipping::class );
		$freight->allows( 'get_name' )->andReturn( 'Freight' );
		$freight->allows( 'get_total' )->andReturn( '125' );
		$fee->allows( 'get_total' )->andReturn( '25' );
		$tax                   = new \stdClass();
		$tax->label            = 'MwSt. 19%';
		$tax->formatted_amount = '€666.90';

		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_currency' )->andReturn( 'EUR' );
		$order->allows( 'get_items' )->andReturn(
			array(
				81 => $line,
				82 => $second,
			)
		);
		$order->allows( 'get_item_subtotal' )->with( $line, false, true )->andReturn( 1680.0 );
		$order->allows( 'get_item_subtotal' )->with( $second, false, true )->andReturn( 1680.0 );
		$order->allows( 'get_shipping_methods' )->andReturn( array( $freight ) );
		$order->allows( 'get_fees' )->andReturn( array( $fee ) );
		$order->allows( 'get_tax_totals' )->andReturn( array( 'DE-MWST' => $tax ) );
		$order->allows( 'get_address' )->with( 'billing' )->andReturn(
			array(
				'company'    => 'Solarbau GmbH',
				'first_name' => 'Maria',
				'address_1'  => 'Teststraße 1',
			)
		);
		$order->allows( 'get_order_number' )->andReturn( '20' );
		$order->allows( 'get_billing_company' )->andReturn( 'Solarbau GmbH' );
		$order->allows( 'get_formatted_billing_full_name' )->andReturn( 'Maria Beispiel' );
		$order->allows( 'get_meta' )->with( '_billing_vat_id' )->andReturn( 'DE143454214' );
		$order->allows( 'get_billing_email' )->andReturn( 'maria@example.test' );
		$order->allows( 'get_total_tax' )->andReturn( '666.90' );
		$order->allows( 'get_total' )->andReturn( '4176.90' );

		$data = ( new Document( new Options() ) )->data( $order, 'PI-2026-0001', new DateTimeImmutable( '2026-10-09 12:00 UTC' ) );

		$this->assertSame( 'PI-2026-0001', $data['number'] );
		$this->assertSame( '#20', $data['inquiry'] );
		$this->assertSame( '2026-10-09', $data['issued'] );
		$this->assertSame( '2026-11-08', $data['valid_until'] );
		$this->assertSame( array( 'Steinfeldstraße 3', '39179 Barleben', 'Germany' ), $data['seller']['address'] );
		$this->assertSame(
			array(
				'company' => 'Solarbau GmbH',
				'name'    => 'Maria Beispiel',
				'address' => array( 'Teststraße 1', '39179 Barleben' ),
				'vat_id'  => 'DE143454214',
				'email'   => 'maria@example.test',
			),
			$data['buyer']
		);
		$this->assertSame(
			array(
				array(
					'position' => 1,
					'name'     => 'SAJ H2-10K-T3',
					'sku'      => 'DLK-SAJ-H210KT3',
					'quantity' => 2,
					'unit'     => '€1,680.00',
					'discount' => '€1,680.00',
					'total'    => '€1,680.00',
				),
				array(
					'position' => 2,
					'name'     => 'SAJ H2-10K-T3',
					'sku'      => 'DLK-SAJ-H210KT3',
					'quantity' => 1,
					'unit'     => '€1,680.00',
					'discount' => '',
					'total'    => '€1,680.00',
				),
			),
			$data['lines']
		);
		$this->assertSame(
			array(
				array(
					'name'  => 'Packing',
					'total' => '€25.00',
				),
				array(
					'name'  => 'Freight',
					'total' => '€125.00',
				),
			),
			$data['fees']
		);
		$this->assertSame(
			array(
				array(
					'label'  => 'MwSt. 19%',
					'amount' => '€666.90',
				),
			),
			$data['taxes']
		);
		$this->assertSame( '€3,510.00', $data['subtotal'] );
		$this->assertSame( '€4,176.90', $data['total'] );
	}
}
