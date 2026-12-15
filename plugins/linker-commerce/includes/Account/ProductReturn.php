<?php
/**
 * Product context for the public account forms and their language switch.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Storefront\ComparisonLinks;

/** Only a visible catalogue item or a comparison of visible items may be resumed. */
final class ProductReturn {

	/** Read the requested product without accepting a competing receipt. */
	public static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation. The product is checked before use.
		if ( isset( $_GET['linker_inquiry'] ) || isset( $_GET['linker_quotation'] ) || ! isset( $_GET['redirect_to'] ) || ! is_string( $_GET['redirect_to'] ) ) {
			return '';
		}
		return esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
	}

	/**
	 * Keep a product across account forms without copying other query fields.
	 *
	 * @param string $language Target language when switching.
	 * @return array{redirect_to?:string}
	 */
	public static function query( string $language = '' ): array {
		$requested = self::requested();
		$product   = '' !== $requested ? self::validated( $requested, $language ) : '';
		return '' !== $product ? array( 'redirect_to' => rawurlencode( $product ) ) : array();
	}

	/**
	 * A price sign-in points to the actual public product in the chosen language.
	 *
	 * @param string $target Canonical product or comparison URL on this site.
	 * @param string $language Optional requested language.
	 */
	public static function validated( string $target, string $language = '' ): string {
		if ( str_contains( $target, '?ids=' ) ) {
			return self::comparison( $target, $language );
		}
		$source = SelectionContext::normalize( array( 'source' => $target ) );
		if ( 'product' !== ( $source['type'] ?? '' ) || $source['source'] !== $target ) {
			return '';
		}
		if ( ! self::visible( (int) $source['id'] ) ) {
			return '';
		}
		if ( '' === $language ) {
			return $target;
		}
		$twins = pll_get_post_translations( (int) $source['id'] );
		$twin  = isset( $twins[ $language ] ) ? get_post( $twins[ $language ] ) : null;
		if ( ! $twin instanceof \WP_Post || 'product' !== $twin->post_type || 'publish' !== $twin->post_status || '' !== $twin->post_password ) {
			return '';
		}
		return self::visible( $twin->ID ) ? (string) get_permalink( $twin ) : '';
	}

	/**
	 * Accept only URLs reproducible from the site's own comparison pages and ordered source IDs.
	 *
	 * @param string $target Requested comparison.
	 * @param string $language Requested edition, or empty to keep the original.
	 */
	private static function comparison( string $target, string $language ): string {
		if ( ! SelectionContext::same_origin( $target ) || ! preg_match( '/\?ids=([0-9,]+)(&capped=1)?$/D', $target, $matches ) ) {
			return '';
		}
		$ids = ComparisonLinks::parse_ids( $matches[1] )['ids'];
		if ( implode( ',', $ids ) !== $matches[1] ) {
			return '';
		}
		$links = array();
		foreach ( array( 'en', 'de' ) as $locale ) {
			$page = PageUrls::published_page( ComparisonLinks::PAGE_SLUG, $locale );
			if ( $page && SelectionContext::same_origin( $page['url'] ) ) {
				$links[ $locale ] = ComparisonLinks::selection( $page['url'], $ids, isset( $matches[2] ) );
			}
		}
		$original = array_search( $target, $links, true );
		if ( false === $original ) {
			return '';
		}
		$locale = '' === $language ? $original : $language;
		if ( ! isset( $links[ $locale ] ) ) {
			return '';
		}
		$products = $ids;
		foreach ( $ids as $id ) {
			if ( Publication::canonical_id( $id ) !== $id ) {
				return '';
			}
			$twin = PageUrls::twin( $id, $locale );
			if ( $twin > 0 && $twin !== $id ) {
				$products[] = $twin;
			}
		}
		try {
			if ( Publication::published_ids( $products, true ) !== $products ) {
				return '';
			}
		} catch ( \RuntimeException ) {
			return '';
		}
		return array_filter( $products, self::visible( ... ) ) === $products ? $links[ $locale ] : '';
	}

	/**
	 * Match the same Woo visibility check for product and comparison returns.
	 *
	 * @param int $id Native product ID.
	 */
	private static function visible( int $id ): bool {
		$product = wc_get_product( $id );
		return $product && $product->is_visible();
	}
}
