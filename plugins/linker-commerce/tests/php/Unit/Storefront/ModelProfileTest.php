<?php
/**
 * Selection facts used by the model comparison.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\ModelProfile;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Authorized rating and pairing display values.
 *
 * @covers \Linker\Commerce\Storefront\ModelProfile
 */
final class ModelProfileTest extends TestCase {
	/** Missing compatibility listings never imply an authorized pairing. */
	public function test_unlisted_battery_pairings_and_ac_limit(): void {
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( 'DLK-GOODWE-GW75KETG10' );
		$rating = array(
			'model'        => 'GW75K-ET-G10',
			'device_class' => 'inverters',
			'product_id'   => 6506,
			'ac_power_kw'  => 75,
			'pv_input_kw'  => 150,
			'phase'        => 3,
			'usable_kwh'   => 'unknown',
			'nominal_kwh'  => 'unknown',
			'figures'      => array( 'max_apparent_power_kva' => array( 'value' => '75' ) ),
		);
		$cells  = ModelProfile::cells(
			6506,
			$rating,
			array(
				'source_revision' => 'model-profile-unlisted',
				'products'        => array(),
			)
		);
		$this->assertSame( 'Not listed', $cells['Matched batteries'] );
		$this->assertSame( '75 kVA maximum', $cells['AC limit'] );
	}

	/** Transfer switches have distinct rated and maximum current limits. */
	public function test_current_labels(): void {
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( 'DLK-GOODWE-GW30KSTSG10' );
		$rating = array(
			'model'        => 'GW30K-STS-G10',
			'device_class' => 'accessories',
			'product_id'   => 6529,
			'ac_power_kw'  => 30,
			'pv_input_kw'  => 'unknown',
			'phase'        => 3,
			'usable_kwh'   => 'unknown',
			'nominal_kwh'  => 'unknown',
			'figures'      => array(
				'rated_current_a' => array( 'value' => '43.5' ),
				'max_current_a'   => array( 'value' => '63' ),
			),
		);
		$cells  = ModelProfile::cells(
			6529,
			$rating,
			array(
				'source_revision' => 'model-profile-current',
				'products'        => array(),
			)
		);
		$this->assertSame( '63 A', $cells['Max. current'] );
		$this->assertSame( '43.5 A', $cells['Rated current'] );
	}

	/** System range takes precedence over the cabinet operating-range fallback. */
	public function test_voltage_sources(): void {
		$figures = array( 'operating_voltage_range_v' => array( 'value' => '700 ~ 1000' ) );
		$this->assertSame( '700 ~ 1000', ModelProfile::battery_voltage( $figures ) );
		$figures['system_operating_voltage_range_v'] = array( 'value' => '700–950' );
		$this->assertSame( '700–950', ModelProfile::battery_voltage( $figures ) );
	}
}
