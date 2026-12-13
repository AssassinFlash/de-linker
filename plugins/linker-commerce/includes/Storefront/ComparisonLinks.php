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
