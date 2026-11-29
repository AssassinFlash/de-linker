<?php
/**
 * Products referenced by the published benchmark pack.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Fixtures;

/** The Woo product identities used by the localized comparison fixtures. */
final class BenchmarkProducts {
	/**
	 * Index the products of all five comparisons by native identity.
	 *
	 * @return array<int,string> Source product IDs and SKUs.
	 */
	public static function skus(): array {
		$pack = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/data/solutions-100-alts-and-matrices.json' ), true, 512, JSON_THROW_ON_ERROR );
		return array_column( array_merge( ...array_column( $pack['compare_page_static_presets'], 'products' ) ), 'sku', 'id' );
	}
}
