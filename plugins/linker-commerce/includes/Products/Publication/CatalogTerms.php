<?php
/**
 * Product taxonomy facts for one Woo catalogue read.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

/** Read all registered taxonomies together, retaining empty assignments in the revision. */
final class CatalogTerms {
	/**
	 * The relationship belongs to a particular product even when terms are shared.
	 * Keep the registered taxonomy order and the former per-product name sort.
	 *
	 * @param int[] $ids Current canonical products.
	 * @return array<int,array<string,list<string>>>
	 * @throws \RuntimeException When a native term read cannot establish the current facts.
	 */
	public static function read( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$taxonomies = get_object_taxonomies( 'product' );
		$names      = array_fill_keys( $ids, array_fill_keys( $taxonomies, array() ) );
		if ( array() === $taxonomies ) {
			return $names;
		}
		$terms = wp_get_object_terms(
			$ids,
			$taxonomies,
			array(
				'fields'                 => 'all_with_object_id',
				'orderby'                => 'name',
				'cache_results'          => false,
				'update_term_meta_cache' => false,
				'lang'                   => '',
			)
		);
		if ( is_wp_error( $terms ) ) {
			throw new \RuntimeException( 'Cannot read current product terms.' );
		}
		foreach ( $terms as $term ) {
			$row      = get_object_vars( $term );
			$id       = (int) ( $row['object_id'] ?? 0 );
			$taxonomy = $row['taxonomy'] ?? '';
			if ( ! isset( $names[ $id ][ $taxonomy ] ) || ! is_string( $row['name'] ?? null ) ) {
				throw new \RuntimeException( 'Invalid relationship in current product terms.' );
			}
			$names[ $id ][ $taxonomy ][] = $row['name'];
		}
		foreach ( $names as &$product ) {
			foreach ( $product as &$values ) {
				sort( $values );
			}
			unset( $values );
		}
		unset( $product );
		return $names;
	}
}
