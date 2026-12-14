<?php
/**
 * Current Woo product identities, eligibility and model labels.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

/** Start a fresh read at each permission boundary and reuse its native caches inside it. */
final class NativeProducts {
	public const ROLE_META_KEY = '_linker_engineering_role';
	public const ID_META_KEY   = '_linker_engineering_id';
	public const CABLE         = 'reference_cable';

	/**
	 * Canonical identity uses the existing language layer.
	 *
	 * @param int $id Product ID.
	 */
	public static function canonical_id( int $id ): int {
		if ( ! function_exists( 'has_filter' ) || ! has_filter( 'linker_commerce_facts_product_id' ) ) {
			return $id;
		}
		/**
		 * Filter the canonical product identity through the language companion.
		 *
		 * @since 0.1.0
		 */
		return (int) apply_filters( 'linker_commerce_facts_product_id', $id );
	}

	/**
	 * The canonical Woo role; ordinary products have an empty role.
	 *
	 * @param int $id Locale or source product ID.
	 */
	public static function role( int $id ): string {
		$role = get_post_meta( self::canonical_id( $id ), self::ROLE_META_KEY, true );
		return is_string( $role ) ? $role : '';
	}

	/**
	 * Both locale and source must currently be published.
	 *
	 * @param int $id Locale product ID.
	 */
	public static function is_published( int $id ): bool {
		self::refresh_runtime();
		return self::published_in_current_read( $id );
	}

	/**
	 * Read within one explicit freshly opened authority assembly.
	 *
	 * The outer manifest already refreshed runtime copies; repeating that flush
	 * per locale would discard every post/term read made by this same assembly.
	 *
	 * @param int  $id Locale product ID.
	 * @param bool $sales_only Exclude engineering-only references.
	 */
	public static function published_in_current_read( int $id, bool $sales_only = false ): bool {
		return 0 !== self::published_source( $id, $sales_only );
	}

	/**
	 * Return the exact canonical ID checked in this read, or zero.
	 *
	 * @param int  $id Locale product ID.
	 * @param bool $sales_only Exclude engineering reference products.
	 */
	public static function published_source( int $id, bool $sales_only = false ): int {
		if ( $id <= 0 || 'product' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return 0;
		}
		$canonical = self::canonical_id( $id );
		if ( $canonical <= 0 || 'product' !== get_post_type( $canonical ) || 'publish' !== get_post_status( $canonical ) ) {
			return 0;
		}
		$role = get_post_meta( $canonical, self::ROLE_META_KEY, true );
		return ( '' === $role || ( ! $sales_only && self::CABLE === $role ) ) ? $canonical : 0;
	}

	/**
	 * Drop only request-local object-cache copies before a new authority read.
	 *
	 * @throws \RuntimeException When a cache drop-in cannot refresh runtime copies.
	 */
	public static function refresh_runtime(): void {
		if ( ! wp_cache_supports( 'flush_runtime' ) || ! wp_cache_flush_runtime() ) {
			throw new \RuntimeException( 'Current publication requires request-local cache refresh support.' );
		}
	}

	/**
	 * The enclosing manifest/identity operation already owns one fresh read.
	 *
	 * @param int[] $primed_ids Published locale IDs whose metadata this read already primed.
	 * @throws \RuntimeException When native model terms cannot be read.
	 * @return array<string,array{status:'published',product_id:int}|array{status:'unavailable'}>
	 */
	public static function model_statuses_in_current_read( array $primed_ids = array() ): array {
		$ids = get_posts(
			array(
				'post_type'                   => 'product',
				'post_status'                 => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'fields'                      => 'ids',
				'posts_per_page'              => -1,
				'suppress_filters'            => true,
				'lang'                        => '',
				'linker_publication_internal' => true,
				'cache_results'               => false,
			)
		);
		$ids = array_map( 'intval', $ids );
		if ( array() === $ids ) {
			return array();
		}
		// Unavailable labels still need their post status, but never a private product's metadata.
		_prime_post_caches( $ids, false, false );
		$terms = wp_get_object_terms(
			$ids,
			'pa_model',
			array(
				'fields' => 'all_with_object_id',
				'lang'   => '',
			)
		);
		if ( is_wp_error( $terms ) ) {
			if ( 'invalid_taxonomy' !== $terms->get_error_code() || taxonomy_exists( 'pa_model' ) ) {
				throw new \RuntimeException( 'Current model identity terms could not be read.' );
			}
			// Woo products may exist before the optional model attribute is registered.
			$terms = array();
		}
		$models_by_id = array();
		foreach ( $terms as $term ) {
			// all_with_object_id adds the native relationship to the term's fields.
			$relationship                                       = get_object_vars( $term );
			$models_by_id[ (int) $relationship['object_id'] ][] = $term->name;
		}
		// Group role metadata reads without using the preload list as permission.
		// A published translation can depend on a source with no model term of its own.
		$remaining     = array_diff( $ids, $primed_ids );
		$published_ids = array_values( array_filter( $remaining, static fn( int $id ): bool => 'publish' === get_post_status( $id ) ) );
		if ( $published_ids ) {
			update_postmeta_cache( $published_ids );
		}
		$known = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $models_by_id[ $id ] ) ) {
				continue;
			}
			$published = self::published_source( $id, true );
			foreach ( $models_by_id[ $id ] as $model ) {
				$key = strtolower( trim( $model ) );
				if ( ! isset( $known[ $key ] ) || $published ) {
					$known[ $key ] = $published
						? array(
							'status'     => 'published',
							'product_id' => $published,
						)
						: array( 'status' => 'unavailable' );
				}
			}
		}
		return $known;
	}

	/**
	 * Native candidate order shared by the full manifest and original PDF gate.
	 *
	 * @return list<int>
	 */
	public static function candidate_ids(): array {
		return array_values(
			array_map(
				'intval',
				get_posts(
					array(
						'post_type'                   => 'product',
						'post_status'                 => 'publish',
						'fields'                      => 'ids',
						'posts_per_page'              => -1,
						'orderby'                     => 'ID',
						'order'                       => 'ASC',
						'suppress_filters'            => true,
						'lang'                        => '',
						'linker_publication_internal' => true,
						'cache_results'               => false,
					)
				)
			)
		);
	}
}
