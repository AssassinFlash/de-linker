<?php
/**
 * Reviewed EU tariff and ADR designations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\CustomsLogistics;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Compare product configuration and transport designations.
 *
 * @covers \Linker\Commerce\Storefront\CustomsLogistics
 */
final class CustomsLogisticsTest extends TestCase {
	/** The B2-25.0 module stack and the complete system have separate measurements. */
	public function test_battery_card_includes_the_native_assembly_measurements(): void {
		$this->plain_text();
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 2070 );
		$product->allows( 'get_sku' )->andReturn( 'DLK-SAJ-B2250HV1' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 2070, '_tv_b2b_figures', true )->andReturn(
			array(
				'weight_kg'     => array(
					'value' => '263.5',
					'unit'  => 'kg',
				),
				'dimensions_mm' => array(
					'value' => '1505*626*365',
					'unit'  => 'mm (H*W*D)',
				),
			)
		);

		$html = CustomsLogistics::card( $product );
		$this->assertStringContainsString( 'Modules 252.5 kg / with BC2-HV1 263.5 kg', $html );
		$this->assertStringContainsString( 'Modules 1305 × 626 × 365 mm (H*W*D) / with BC2-HV1 1505 × 626 × 365 mm (H*W*D)', $html );
	}

	/**
	 * Compare the feed's complete inventory and six subsequently published models.
	 *
	 * @throws \UnexpectedValueException For a fixture class outside the reviewed catalogue.
	 */
	public function test_all_ninety_one_catalogue_items(): void {
		$fixture = json_decode( (string) file_get_contents( dirname( __DIR__, 6 ) . '/services/engine/tests/fixtures/feed.json' ), true, 512, JSON_THROW_ON_ERROR );
		$classes = array_column( $fixture['products'], 'device_class', 'sku' );
		foreach ( array( 'GW100KHT', 'GW120KHT', 'GW50KET10' ) as $model ) {
			$classes[ 'DLK-GOODWE-' . $model ] = 'inverters';
		}
		foreach ( array( 'LXC10110', 'LXC13810', 'LXC15610' ) as $model ) {
			$classes[ 'DLK-GOODWE-' . $model ] = 'battery-systems';
		}
		$this->assertCount( 91, $classes );
		foreach ( $classes as $sku => $class ) {
			$row = CustomsLogistics::reference( $sku );
			$this->assertNotNull( $row, $sku );
			$expected = match ( $class ) {
				'inverters'          => '8504 40 84',
				'all-in-one-systems' => '8507 60 00',
				'home-storage', 'battery-systems' => ( 'DLK-SAJ-BC2HV1' === $sku ? '8507 90 80 / 8537 10 98' : '8507 60 00' ),
				'ev-chargers'        => '8537 10 98',
				'accessories'        => ( in_array( $sku, array( 'DLK-CHINT-DTSU666', 'DLK-GOODWE-GM330', 'DLK-GOODWE-GMK330' ), true ) ? '9028 30 19' : '8537 10 98' ),
				'ems-monitoring'     => ( in_array( $sku, array( 'DLK-GOODWE-EZMANAGER3000', 'DLK-SAJ-ESOLAR-AIO3' ), true ) ? '8517 62 00' : '8537 10 91 / 8537 10 98' ),
				default => throw new \UnexpectedValueException( 'Unreviewed equipment class.' ),
			};
			$this->assertSame( $expected, $row['cn'], $sku );
			if ( 'all-in-one-systems' === $class ) {
				$this->assertStringContainsString( 'UN 3481 (contained in or packed with equipment)', $row['adr'], $sku );
				$this->assertStringContainsString( 'UN 3480 (batteries alone)', $row['adr'], $sku );
			} elseif ( '8507 60 00' === $expected ) {
				$this->assertSame( 'UN 3480 · Class 9, M4', $row['adr'], $sku );
			} else {
				$this->assertSame( 'Non-hazardous', $row['adr'], $sku );
			}
		}
		$this->assertNull( CustomsLogistics::reference( 'UNREVIEWED' ) );
	}
}
