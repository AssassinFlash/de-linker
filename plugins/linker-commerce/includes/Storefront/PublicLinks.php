<?php
/**
 * Public link eligibility shared by the catalogue, directory and XML sitemaps.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use WP_Post;

/** Keep public URLs consistent with native search and catalogue visibility. */
final class PublicLinks {
	/**
	 * Keep native titles and URLs paired with their public, canonical page.
	 *
	 * @param WP_Post $post Published object.
	 */
	public static function post( WP_Post $post ): string {
		if ( '' !== $post->post_password || 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) || 'yes' === get_post_meta( $post->ID, '_seopress_redirections_enabled', true ) ) {
			return '';
		}
		$url       = (string) get_permalink( $post );
		$canonical = get_post_meta( $post->ID, '_seopress_robots_canonical', true );
		if ( '' === $url || ( $canonical && $canonical !== $url ) ) {
			return '';
		}
		$entry = array(
			'loc'               => $url,
			'linker_alternates' => array(),
		);
		$row   = apply_filters( 'seopress_sitemaps_single_url', $entry, $post ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native sitemap membership.
		return $row['loc'] ?? '';
	}

	/**
	 * A series representative must also be visible in the product catalogue.
	 *
	 * @param WP_Post $post Localized product.
	 */
	public static function equipment( WP_Post $post ): string {
		$product = wc_get_product( $post->ID );
		if ( ! $product || in_array( $product->get_catalog_visibility(), array( 'search', 'hidden' ), true ) ) {
			return '';
		}
		return self::post( $post );
	}

	/**
	 * Resolve one translated archive. HTML needs one language and XML needs all of them.
	 *
	 * @param SitemapDates $dates Public archive dates for this read.
	 * @param string       $taxonomy Product category or guide category.
	 * @param int          $id Translated term ID.
	 * @param string       $lang Edition.
	 * @return array{url:string,date:string}|null
	 */
	public static function category( SitemapDates $dates, string $taxonomy, int $id, string $lang ): ?array {
		$date = $dates->latest( $taxonomy, $id, $lang );
		if ( ! $date || get_term_meta( $id, '_seopress_robots_index', true ) ) {
			return null;
		}
		$url       = get_term_link( $id, $taxonomy );
		$canonical = get_term_meta( $id, '_seopress_robots_canonical', true );
		if ( ! is_string( $url ) || ( $canonical && $canonical !== $url ) ) {
			return null;
		}
		return array(
			'url'  => $url,
			'date' => $date,
		);
	}
}
