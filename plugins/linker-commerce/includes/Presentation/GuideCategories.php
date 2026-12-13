<?php
/**
 * Guide categories in the current Polylang language.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;
use WP_Term;

/** Localized labels shared by article, expert profile and guide listings. */
final class GuideCategories {
	/**
	 * The primary public category of a guide.
	 *
	 * @param WP_Post $post Native guide.
	 */
	public static function primary( WP_Post $post ): string {
		$terms   = self::post_terms( (int) $post->ID );
		$primary = (int) get_post_meta( $post->ID, '_seopress_robots_primary_cat', true );
		return $terms[ $primary ]->name ?? ( $terms ? reset( $terms )->name : __( 'Technical Guide', 'linker-commerce' ) );
	}

	/**
	 * Resolve each assigned category in the visitor's language.
	 *
	 * @param int $id Article ID.
	 * @return array<int,WP_Term> Localized terms keyed by the assigned category ID.
	 */
	public static function post_terms( int $id ): array {
		if ( $id <= 0 ) {
			return array();
		}
		$terms = get_the_terms( $id, 'category' );
		if ( ! \is_array( $terms ) ) {
			return array();
		}
		$in_language = array();
		foreach ( $terms as $term ) {
			$resolved = self::in_request_language( $term );
			if ( null !== $resolved ) {
				$in_language[ $term->term_id ] = $resolved;
			}
		}
		return $in_language;
	}

	/**
	 * A term as the request's language carries it: itself when it already is
	 * that language's, its twin when it has one, nothing when it has not.
	 *
	 * @param WP_Term $term The term the article carries.
	 */
	private static function in_request_language( WP_Term $term ): ?WP_Term {
		$language = self::request_language();
		if ( '' === $language || ! function_exists( 'pll_get_term' ) || ! function_exists( 'pll_get_term_language' ) ) {
			return $term;
		}
		if ( pll_get_term_language( $term->term_id ) === $language ) {
			return $term;
		}
		$twin = (int) pll_get_term( $term->term_id, $language );
		if ( $twin <= 0 ) {
			return null;
		}
		$twin_term = get_term( $twin, 'category' );
		return $twin_term instanceof WP_Term ? $twin_term : null;
	}

	/**
	 * The request's language, or an empty string without a language layer.
	 */
	public static function request_language(): string {
		if ( ! function_exists( 'pll_current_language' ) ) {
			return '';
		}
		$language = pll_current_language();
		return \is_string( $language ) ? $language : '';
	}
}
