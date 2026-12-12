<?php
/**
 * Tests for linker/search-products.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Abilities;

use Linker\Commerce\Abilities\SearchProducts;
use Linker\Commerce\Tests\Support\LiveProducts;
use Linker\Commerce\Tests\Support\MocksLiveProducts;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Qualification, sorting and the R1 residential three-phase 10 kWp set.
 *
 * @covers \Linker\Commerce\Abilities\SearchProducts
 * @covers \Linker\Commerce\Abilities\ProductCommerce
 * @covers \Linker\Commerce\Abilities\ProductText
 */
final class SearchProductsTest extends TestCase {

	use MocksLiveProducts;

	/**
	 * The research's 28 residential three-phase hybrid inverters
	 * (docs/research/2026-10-09/old-repo-live-catalogue-facts.md).
	 */
	private const HOME_THREE_PHASE = array( 1182, 1183, 1184, 1185, 1186, 1187, 2063, 2064, 2198, 2199, 3555, 3556, 3574, 3575, 3576, 3583, 3584, 3585, 4107, 4108, 4109, 6512, 6513, 6514, 6515, 6516, 6517, 6518 );

	/**
	 * Six GoodWe ETR inverters: commercial, must not appear in R1.
	 */
	private const ETR = array( 6507, 6508, 6509, 6510, 6511, 3595 );

	/**
	 * Six GoodWe ESA battery modules: not inverters, must not appear in R1.
	 */
	private const ESA = array( 3611, 3612, 6519, 6520, 6521, 6522 );

	/**
	 * HS2-5K (4109) PV 7.5 kW and HS2-6K (1183) PV 9 kW fall below 10 kWp.
	 */
	private const BELOW_10_KWP = array( 4109, 1183 );

	/**
	 * Translation and permalinks return their source.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::passthruFunction( '__' );
		WP_Mock::passthruFunction( 'home_url' );
		WP_Mock::passthruFunction( 'add_query_arg' );
	}

	/**
	 * The ability is read-only, anonymous, and OPTIONS can show both schemas.
	 */
	public function test_args_expose_rest_schemas(): void {
		$args = ( new SearchProducts( $this->publication_data() ) )->args();

		$this->assertTrue( $args['meta']['show_in_rest'] );
		$this->assertTrue( $args['meta']['annotations']['readonly'] );
		$this->assertTrue( ( new SearchProducts( $this->publication_data() ) )->can_execute() );
		$this->assertSame( 'object', $args['input_schema']['type'] );
		$this->assertSame( 'object', $args['output_schema']['type'] );
		$this->assertContains( 'qualified', $args['output_schema']['required'] );
		$this->assertSame(
			array( 'string', 'number', 'integer', 'boolean', 'object', 'array', 'null' ),
			$args['output_schema']['properties']['qualified']['items']['properties']['why']['items']['properties']['value']['type']
		);
		$this->assertSame( 12, $args['input_schema']['properties']['limit']['maximum'] );
	}

	/** A bare brand should yield published engineering choices before low-priced parts. */
	public function test_brand_search_prefers_commercial_systems_and_respects_explicit_models(): void {
		$ids = array( 4109, 1960, 1961, 4103, 4106 );
		$this->mock_live_products(
			$ids,
			true,
			false,
			array(
				1960 => 'DLK-SAJ-CHS230KT4X',
				1961 => 'DLK-SAJ-CHS250KT6X',
				4103 => 'DLK-SAJ-CB2573HV5',
				4106 => 'DLK-SAJ-CB21003HV5',
				4109 => 'DLK-SAJ-HS25KT2X',
			)
		);
		$search = new SearchProducts( $this->publication_data() );
		$cards  = $search->select( $ids, array( 'brand' => 'SAJ' ), 'en', 3 )['qualified'];
		self::assertSame( array( 1961, 4106, 1960 ), array_column( $cards, 'product_id' ) );
		self::assertSame( 'DLK-SAJ-CHS250KT6X', $cards[0]['sku'] );
		foreach ( $cards as $card ) {
			foreach ( array( 'image_url', 'datasheet_url', 'model', 'brand' ) as $field ) {
				self::assertIsString( $card[ $field ] );
			}
			self::assertFalse( $card['commerce']['price_visible'] );
			self::assertArrayNotHasKey( 'price', $card['commerce'] );
		}
		foreach ( array(
			'CHS2-30K'           => 1960,
			'DLK-SAJ-CHS230KT4X' => 1960,
			'HS2-5K'             => 4109,
		) as $needle => $id ) {
			$hit = $search->select( $ids, array( 'text' => $needle ), 'en', 1 );
			self::assertSame( $id, $hit['qualified'][0]['product_id'] );
		}
		$hit = $search->select( $ids, array( 'product_id' => 4109 ), 'en', 3 );
		self::assertSame( array( 4109 ), array_column( $hit['qualified'], 'product_id' ) );
		$hit = $search->select( $ids, array( 'product_id' => 999999 ), 'en', 3 );
		self::assertSame( array(), $hit['qualified'] );
		$hit = $search->select( $ids, array( 'application' => 'residential' ), 'en', 3 );
		self::assertContains( 4109, array_column( $hit['qualified'], 'product_id' ) );
	}

	/**
	 * R1: residential three-phase 10 kWp. Qualified ⊆ the 28-inverter set,
	 * minus HS2-5K/HS2-6K whose PV input is below 10 kW. No ETR, no ESA.
	 * Sort is |ac_power_kw − 10| so 10 kW machines come first.
	 */
	public function test_r1_residential_three_phase_10_kwp(): void {
		$ids = array_keys( LiveProducts::published() );
		$this->mock_live_products( $ids );
		$result    = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'application'  => 'home',
				'phase'        => 3,
				'pv_kwp'       => 10,
				'future'       => array( 'battery' ),
				'lang'         => 'en',
				'limit'        => 12,
			),
			'en',
			12
		);
		$qualified = array_column( $result['qualified'], 'product_id' );
		$known     = array();
		foreach ( $result['qualified'] as $card ) {
			if ( 'home' === $card['facts']['application'] && 3 === $card['facts']['phase'] ) {
				$known[] = $card['product_id'];
			}
		}
		$allowed = array_values( array_diff( self::HOME_THREE_PHASE, self::BELOW_10_KWP ) );

		$this->assertSame( array(), array_diff( $known, $allowed ), 'known home×3φ qualified ⊆ the research\'s 28, minus PV < 10 kW' );
		$this->assertSame( array(), array_intersect( $qualified, self::ETR ), 'no ETR' );
		$this->assertSame( array(), array_intersect( $qualified, self::ESA ), 'no ESA batteries' );
		$this->assertNotContains( 4109, $qualified, 'HS2-5K pv_input 7.5 < 10' );
		$this->assertNotContains( 1183, $qualified, 'HS2-6K pv_input 9 < 10' );
		$this->assertContains( 2198, $allowed, 'HS3-5K pv_input 10 stays in the allowed set' );
		$this->assertContains( 4107, $qualified, 'H2-10K-T3 qualifies' );
		$this->assertSame( 12, count( $qualified ) );
		$this->assertContains( 4107, array_slice( $qualified, 0, 6 ), '10 kW machines sort near the top' );
		foreach ( $result['qualified'] as $card ) {
			$this->assertContains( $card['facts']['application'], array( 'home', 'unknown' ) );
			$this->assertContains( $card['facts']['phase'], array( 3, 'unknown' ) );
			$why_fields = array_column( $card['why'], 'field' );
			$this->assertContains( 'application', $why_fields );
			$this->assertContains( 'phase', $why_fields );
			$this->assertContains( 'pv_input_kw', $why_fields );
			$this->assertContains( 'battery_pairing', $why_fields );
			$this->assertFalse( $card['commerce']['price_visible'], 'guests do not see prices' );
		}
		$this->assertArrayHasKey( 'application', $result['excluded']['by_reason'] );
		$this->assertGreaterThan( 0, $result['excluded']['by_reason']['application'] );
	}

	/**
	 * Full matches sort before a product that is only unknown on an applied filter.
	 */
	public function test_full_matches_sort_before_unknown(): void {
		$this->mock_live_products( array( 4107, 6480 ) );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			array( 4107, 6480 ),
			array(
				'device_class' => 'inverters',
				'application'  => 'home',
				'phase'        => 3,
				'pv_kwp'       => 10,
				'limit'        => 12,
			),
			'en',
			12
		);
		$ids    = array_column( $result['qualified'], 'product_id' );

		$this->assertSame( array( 4107, 6480 ), $ids );
		$this->assertContains( 'application', $result['unknown_fields'] );
		$this->assertArrayNotHasKey( 'extreme', $result );
	}

	/**
	 * A migrated attribute is retained while a figure without current evidence stays unknown.
	 */
	public function test_migrated_product_keeps_unproven_numeric_field_unknown(): void {
		$this->mock_live_products( array( 4107, 6480 ), true );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			array( 4107, 6480 ),
			array(
				'device_class' => 'inverters',
				'application'  => 'home',
				'phase'        => 3,
				'pv_kwp'       => 10,
				'limit'        => 12,
			),
			'en',
			12
		);

		$this->assertSame( array( 'pv_input' ), $result['unknown_fields'] );
		$this->assertSame( array( 4107, 6480 ), array_column( $result['qualified'], 'product_id' ) );
	}

	/**
	 * Closer AC power to the stated kWp sorts first when both are full matches.
	 */
	public function test_sorts_by_ac_power_distance_to_pv_kwp(): void {
		$this->mock_live_products( array( 2064, 4107 ) );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			array( 2064, 4107 ),
			array(
				'device_class' => 'inverters',
				'application'  => 'home',
				'phase'        => 3,
				'pv_kwp'       => 10,
				'limit'        => 12,
			),
			'en',
			12
		);

		$this->assertSame( array( 4107, 2064 ), array_column( $result['qualified'], 'product_id' ) );
	}

		/**
		 * With pairings, documented batteries are listed on an inverter, never not_released.
		 */
	public function test_with_pairings_lists_documented_batteries(): void {
		$ids = array( 4107, 1832, 2067 );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class'  => 'inverters',
				'with_pairings' => true,
				'limit'         => 12,
			),
			'en',
			12
		);
		$h2     = $result['qualified'][0];
		$this->assertSame( 4107, $h2['product_id'] );
		$this->assertArrayHasKey( 'pairings', $h2 );
		foreach ( $h2['pairings'] as $pair ) {
			$this->assertNotSame( 'not_released', $pair['verdict'] );
		}
	}

	/** A battery returns released inverters in the current catalogue, with manufacturer proof. */
	public function test_documented_partners_can_be_read_from_the_battery(): void {
		$ids = array( 3556, 6519, 1182 );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_classes' => array( 'home-storage', 'battery-systems' ),
				'with_pairings'  => true,
			),
			'en',
			12
		);
		$this->assertSame( 6519, $result['qualified'][0]['product_id'] );
		$pairs = $result['qualified'][0]['pairings'];
		$this->assertSame( array( 3556 ), array_column( $pairs, 'product_id' ) );
		$this->assertSame( 'released', $pairs[0]['verdict'] );
		$this->assertNotEmpty( $pairs[0]['conditions'] );
		$this->assertNotEmpty( $pairs[0]['documents'] );
	}

	/** Both ends of an AC range use the published AC power. */
	public function test_ac_range_includes_its_bounds_and_excludes_larger_inverters(): void {
		$ids = array( 4107, 2064 );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'ac_power_min' => 10,
				'ac_power_max' => 10,
			),
			'en',
			12
		);
		$this->assertSame( array( 4107 ), array_column( $result['qualified'], 'product_id' ) );
	}

	/**
	 * Uncited stored 30 kW values do not qualify or determine the minimum.
	 */
	public function test_uncited_power_does_not_enter_a_30_kw_minimum(): void {
		$ids = array_keys( LiveProducts::published() );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'ac_power_min' => 30,
				'extreme'      => 'smallest',
				'lang'         => 'en',
			),
			'en',
			12
		);

		$this->assertSame( array(), $result['qualified'] );
		$this->assertSame(
			array(
				'kind'    => 'smallest',
				'applied' => false,
				'reason'  => 'none',
			),
			$this->require_extreme( $result )
		);
	}

	/**
	 * The same aggregate at 20 kW is the catalogue minimum, H2-20K-T3.
	 */
	public function test_smallest_inverter_at_least_20_kw_is_the_catalogue_minimum(): void {
		$ids = array_keys( LiveProducts::published() );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'ac_power_min' => 20,
				'extreme'      => 'smallest',
			),
			'en',
			12
		);

		$extreme = $this->require_extreme( $result );
		$this->assertSame( 2064, $result['qualified'][0]['product_id'] );
		$this->assertSame( 20.0, $extreme['value'] );
		$this->assertSame( 'H2-20K-T3', $extreme['model'] );
		$this->assertTrue( $extreme['applied'] );
	}

	/**
	 * The largest currently evidenced value wins; an uncited stored maximum cannot rank.
	 */
	public function test_largest_inverter_is_the_maximum_ac_power(): void {
		$ids = array_keys( LiveProducts::published() );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'extreme'      => 'largest',
			),
			'en',
			12
		);

		$extreme = $this->require_extreme( $result );
		$this->assertSame( 1181, $extreme['product_id'] );
		$this->assertSame( 29.999, $extreme['value'] );
		$this->assertSame( array( 1181 ), array_column( $result['qualified'], 'product_id' ) );
	}

	/**
	 * A guest's "cheapest" request does not rank by the stored price.
	 * The mock price is the product ID, so price order would lead with 1954.
	 */
	public function test_cheapest_does_not_rank_by_a_hidden_price(): void {
		$ids = array( 1954, 2068, 2069 );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_classes' => array( 'home-storage', 'battery-systems' ),
				'kwh_min'        => 10,
				'extreme'        => 'cheapest',
				'limit'          => 12,
			),
			'en',
			12
		);

		$extreme = $this->require_extreme( $result );
		$this->assertFalse( $extreme['applied'] );
		$this->assertSame( 'price_hidden', $extreme['reason'] );
		$this->assertArrayNotHasKey( 'product_id', $extreme );
		$this->assertSame( array( 2068, 2069, 1954 ), array_column( $result['qualified'], 'product_id' ) );
		foreach ( $result['qualified'] as $card ) {
			$this->assertFalse( $card['commerce']['price_visible'] );
			$this->assertArrayNotHasKey( 'price', $card['commerce'] );
		}
	}

	/**
	 * An approved account's cheapest battery at or above 10 kWh is the lowest visible price.
	 * The fixture price is the product ID, so 1954 wins, and it is the only row returned.
	 */
	public function test_cheapest_battery_at_least_10_kwh_uses_the_visible_price(): void {
		$ids = array( 1954, 2068, 2069 );
		$this->mock_live_products( $ids, false, true );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_classes' => array( 'home-storage', 'battery-systems' ),
				'kwh_min'        => 10,
				'extreme'        => 'cheapest',
			),
			'en',
			12
		);

		$this->assertSame(
			array(
				'kind'       => 'cheapest',
				'applied'    => true,
				'product_id' => 1954,
				'field'      => 'usable_kwh',
				'value'      => 60.0,
				'model'      => 'GW61.4-BAT-AC-G10',
			),
			$this->require_extreme( $result )
		);
		$this->assertSame( array( 1954 ), array_column( $result['qualified'], 'product_id' ) );
		$this->assertTrue( $result['qualified'][0]['commerce']['price_visible'] );
	}

	/**
	 * The extreme object, or a failed assertion when the search omitted it.
	 *
	 * @param array{extreme?: array<string, mixed>} $result Search result.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the result has no extreme object.
	 */
	private function require_extreme( array $result ): array {
		if ( isset( $result['extreme'] ) && is_array( $result['extreme'] ) ) {
			return $result['extreme'];
		}

		throw new \RuntimeException( 'The search did not return an extreme.' );
	}
}
