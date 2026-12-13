<?php
/**
 * Product discovery through published equipment and engineering references.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Presentation\EquipmentNavigation;
use Linker\Commerce\Storefront\GuideEquipmentMesh;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Local navigation and public selection coverage.
 *
 * @covers \Linker\Commerce\Presentation\EquipmentNavigation
 */
final class RelatedEquipmentTest extends TestCase {
	/** Every series and standalone has four distinct peers and one public bilingual PDF. */
	public function test_only_representatives_are_used_in_the_native_loop(): void {
		$plans = GuideEquipmentMesh::selections();
		$leads = array_merge( array_column( CanonicalProductFamilies::FAMILIES, 'lead_sku' ), CanonicalProductFamilies::STANDALONE_SKUS );
		self::assertEqualsCanonicalizing( $leads, array_keys( $plans ) );
		$used = array();
		foreach ( $plans as $sku => $plan ) {
			self::assertCount( 4, array_unique( $plan['related'] ), $sku );
			self::assertNotContains( $sku, $plan['related'] );
			self::assertSame( array(), array_diff( $plan['related'], $leads ) );
			$used = array_merge( $used, $plan['related'] );
		}
		self::assertEqualsCanonicalizing( $leads, array_unique( $used ) );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		foreach ( array( 'en', 'de' ) as $lang ) {
			$pdfs = array_filter( ToolkitRegistry::cards_for_locale( $lang ), static fn( array $file ): bool => 'pdf' === $file['format'] );
			self::assertEqualsCanonicalizing( array_column( $pdfs, 'suite' ), array_unique( array_column( $plans, 'pdf' ) ) );
		}
	}

	/** Preserve other loops and their exclusion lists. */
	public function test_non_product_loops_are_left_alone(): void {
		WP_Mock::userFunction( 'is_product' )->andReturn( false );
		self::assertSame(
			array( 12 ),
			EquipmentNavigation::related(
				array( 12 ),
				99,
				array(
					'limit'        => 4,
					'excluded_ids' => array( 99 ),
				)
			)
		);
	}
}
