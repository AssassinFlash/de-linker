<?php
/**
 * Shared addresses for hand-picked products and editorial comparisons.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

/** A shared comparison keeps the original order of the selected models. */
final class ComparisonLinks {
	/** Source slug of the English page and its Polylang translations. */
	public const PAGE_SLUG = 'compare-products';

	/** The page, address and saved selection share this limit. */
	public const MAX_PRODUCTS = 4;

	/**
	 * Keep the first distinct IDs in order, resolving any locale aliases before capping.
	 *
	 * @param string                   $raw Comma-separated IDs from a comparison address.
	 * @param (callable(int):int)|null $canonical_id Optional source product resolver.
	 * @return array{ids:list<int>,capped:bool}
	 */
	public static function parse_ids( string $raw, ?callable $canonical_id = null ): array {
		$ids  = array();
		$seen = array();
		foreach ( explode( ',', $raw ) as $token ) {
			$token = trim( $token );
			if ( 1 !== preg_match( '/^[0-9]+$/', $token ) ) {
				continue;
			}
			$id = (int) $token;
			if ( $id <= 0 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$source      = null === $canonical_id ? $id : $canonical_id( $id );
			if ( $source > 0 ) {
				$ids[ $source ] = $source;
			}
			if ( count( $ids ) > self::MAX_PRODUCTS ) {
				break;
			}
		}
		return array(
			'ids'    => array_slice( $ids, 0, self::MAX_PRODUCTS ),
			'capped' => count( $ids ) > self::MAX_PRODUCTS,
		);
	}

	/**
	 * Append the ordered selection to the localized address chosen by the caller.
	 *
	 * @param string $url    Localized page.
	 * @param int[]  $ids    Ordered source product IDs.
	 * @param bool   $capped Whether the original selection exceeded the limit.
	 */
	public static function selection( string $url, array $ids, bool $capped = false ): string {
		if ( array() === $ids ) {
			return $url;
		}
		return $url . '?ids=' . implode( ',', $ids ) . ( $capped ? '&capped=1' : '' );
	}
}
