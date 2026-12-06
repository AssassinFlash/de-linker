<?php
/**
 * Series comparison table contracts.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\SeriesMatrix;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Comparison tables for homogeneous and mixed equipment.
 *
 * @covers \Linker\Commerce\Presentation\SeriesMatrix
 */
final class SeriesMatrixTest extends TestCase {
	/** Cabinets and all-in-one systems share a single section with distinct, labelled grids. */
	public function test_mixed_roles(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_the_post_thumbnail' )->andReturn( '' );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->with( 4103 )->andReturn( '/cb2/' );
		$method = new \ReflectionMethod( SeriesMatrix::class, 'comparison' );
		$html   = $method->invoke(
			null,
			1961,
			'SAJ CHS2 / CB2',
			array(
				1961 => array(
					'role'  => 'All-in-One ESS',
					'model' => 'CHS2-50K-T6-X',
					'sku'   => 'DLK-SAJ-CHS250KT6X',
					'cells' => array( 'AC limit' => '55 kVA maximum' ),
				),
				4103 => array(
					'role'  => 'C&I Battery',
					'model' => 'CB2-57.3-HV5',
					'sku'   => 'DLK-SAJ-CB2573HV5',
					'cells' => array( 'Usable energy' => '51.5 kWh' ),
				),
			),
			false
		);
		$this->assertSame( 1, substr_count( $html, 'id="series-models"' ) );
		$this->assertSame( 2, substr_count( $html, '<th scope="col">Item no.</th>' ) );
		$this->assertStringContainsString( '<td data-label="Item no.">DLK-SAJ-CHS250KT6X</td>', $html );
		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		$this->assertStringContainsString( '<h3 class="lk-series-role-label lk-series-matrix-subhead">All-in-One Systems</h3>', $html );
		$this->assertStringContainsString( '<h3 class="lk-series-role-label lk-series-matrix-subhead">Battery Cabinets</h3>', $html );
		$this->assertStringContainsString( '<a href="/cb2/">CB2-57.3-HV5</a>', $html );
		$this->assertStringNotContainsString( '—', $html );
	}

	/** A system voltage can be compared without inventing a module voltage for a sibling. */
	public function test_only_published_module_voltages_are_compared(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_the_post_thumbnail' )->andReturn( '' );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->with( 6519 )->andReturn( '/bat5/' );
		$html = ( new \ReflectionMethod( SeriesMatrix::class, 'comparison' ) )->invoke(
			null,
			3611,
			'GoodWe ESA BAT-D-G20 / BAT-D-G21',
			array(
				3611 => array(
					'role'  => 'LFP Battery',
					'model' => 'GW6.0-BAT-D-G20',
					'sku'   => 'DLK-GOODWE-GW60BATDG20',
					'cells' => array(
						'Battery voltage' => '700–950 V',
						'Module voltage'  => '16.2–21.9 V',
					),
				),
				6519 => array(
					'role'  => 'LFP Battery',
					'model' => 'GW5.1-BAT-D-G20',
					'sku'   => 'DLK-GOODWE-GW51BATDG20',
					'cells' => array( 'Battery voltage' => '700–950 V' ),
				),
			),
			false
		);
		$this->assertSame( 1, substr_count( $html, '<table' ) );
		$this->assertSame( 2, substr_count( $html, '700–950 V' ) );
		$this->assertStringNotContainsString( '<th scope="col">Module voltage</th>', $html );
		$this->assertStringContainsString( '<dt>Module voltage</dt> <dd>16.2–21.9 V</dd>', $html );
	}
}
