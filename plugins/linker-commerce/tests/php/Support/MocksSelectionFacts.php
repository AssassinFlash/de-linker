<?php
/**
 * Hand-built products' selection facts, for WP_Mock.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Support;

use WP_Mock;

/**
 * Mocks the reads the selection facts and the filter rail make of a set of
 * hand-built products: brand, application and phase terms plus the AC power
 * figure. The count tests only need those.
 */
trait MocksSelectionFacts {

	/**
	 * Mocks the given products' facts (and nothing else).
	 *
	 * @param array<int, array{brand: string, application: string, phase: int, kw?: float|null, family?: list<int>}> $products Products by ID.
	 *                                                                                                      A product without a `kw`
	 *                                                                                                      (or with it null) carries no
	 *                                                                                                      AC power figure, the state
	 *                                                                                                      the live powerless shelves
	 *                                                                                                      (meters, EMS) are in.
	 */
	protected function mock_selection_facts( array $products ): void {
		WP_Mock::userFunction(
			'get_the_terms',
			array(
				'return' => static function ( int $id, string $taxonomy ) use ( $products ) {
					if ( 'pa_brand' === $taxonomy ) {
						return array(
							(object) array(
								'slug' => $products[ $id ]['brand'],
								'name' => ucfirst( $products[ $id ]['brand'] ),
							),
						);
					}
					if ( 'pa_application' === $taxonomy ) {
						return array( (object) array( 'slug' => $products[ $id ]['application'] ) );
					}
					if ( 'pa_phase' === $taxonomy ) {
						return array( (object) array( 'slug' => 3 === $products[ $id ]['phase'] ? 'three-phase' : 'single-phase' ) );
					}
					return false;
				},
			)
		);
		WP_Mock::userFunction(
			'wp_get_post_terms',
			array(
				'return' => static function ( int $id, string $taxonomy ) use ( $products ) {
					if ( 'pa_brand' !== $taxonomy ) {
						return array();
					}
					return array(
						(object) array(
							'slug' => $products[ $id ]['brand'],
							'name' => ucfirst( $products[ $id ]['brand'] ),
						),
					);
				},
			)
		);
		WP_Mock::userFunction(
			'has_term',
			array(
				'return' => static fn ( string|array $slug, string $taxonomy, int $id ): bool => 'pa_brand' === $taxonomy && in_array( $products[ $id ]['brand'], (array) $slug, true ),
			)
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ) use ( $products ) {
					if ( '_tv_legacy_acf_json' === $key && isset( $products[ $id ]['family'] ) ) {
						return (string) json_encode( array( 'family_variants' => array_map( static fn( int $variant ): array => array( 'id' => $variant ), $products[ $id ]['family'] ) ) );
					}
					if ( \Linker\Commerce\Products\SelectionFacts::FIGURES_META_KEY !== $key ) {
						return '';
					}
					$figures = array();
					if ( isset( $products[ $id ]['kw'] ) ) {
						$figures['ac_output_kw_nominal'] = array(
							'value' => (string) $products[ $id ]['kw'],
							'unit'  => 'kW',
						);
					}
					return (string) json_encode( $figures, JSON_UNESCAPED_SLASHES );
				},
			)
		);
		WP_Mock::userFunction( 'has_filter', array( 'return' => false ) );
	}
}
