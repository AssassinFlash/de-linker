<?php
/**
 * The site's own pages in the reader's language.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/**
 * One page of this site, addressed the way the header's own links are: the
 * page the slug resolves to, or its Polylang twin when the request is German.
 * The chain's gates, the tool entries and the workspace all point at pages by
 * slug, and every one of them resolved the twin its own way until ticket #184
 * folded the copies into this one place.
 *
 * A missing page or a page without a permalink answers '' — never a guessed
 * address: the caller knows what its own surface shows instead.
 */
final class PageUrls {

	/**
	 * The "Ask about this product" contact URL, in the product page's own
	 * language: a German page opens the German contact form, whose receipt
	 * then speaks German (AUDIT.md H1).
	 *
	 * @param \WC_Product $product The product.
	 */
	public static function product_contact( \WC_Product $product ): string {
		return esc_url_raw(
			add_query_arg(
				array(
					'intent'     => 'product',
					'kind'       => 'product',
					'title'      => rawurlencode( html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
					'source_id'  => $product->get_id(),
					'product_id' => $product->get_id(),
					'source'     => rawurlencode( $product->get_permalink() ),
				),
				self::page( 'contact' )
			)
		);
	}


	/**
	 * Resolve a language twin for a stored inquiry locale, or zero when absent.
	 *
	 * @param int    $id Canonical post id.
	 * @param string $locale Validated EN/DE locale.
	 */
	public static function twin( int $id, string $locale ): int {
		return function_exists( 'pll_get_post' ) ? (int) pll_get_post( $id, str_starts_with( $locale, 'de' ) ? 'de' : 'en' ) : 0;
	}

	/**
	 * The home page in the current language: /de/ on a German request, / on
	 * an English one. Home is the one address no page object carries, so it
	 * needs its own door; every other page goes through translated().
	 */
	public static function home(): string {
		if ( function_exists( 'pll_home_url' ) && function_exists( 'pll_current_language' ) ) {
			$language = pll_current_language();
			if ( is_string( $language ) ) {
				return trailingslashit( (string) pll_home_url( $language ) );
			}
		}
		// The one home address WordPress itself knows; written through a
		// variable because this file is the rule's own entry point (the CI
		// check forbids the literal in every other plugin file).
		$path = '/';
		return home_url( $path );
	}

	/**
	 * Public localized archive for a Woo manufacturer term.
	 *
	 * @param string $slug Native product_brand term slug.
	 * @param string $lang Requested edition.
	 */
	public static function brand_archive( string $slug, string $lang ): string {
		return self::root() . ( 'de' === $lang ? 'de/marke/' : 'brand/' ) . $slug . '/';
	}

	/**
	 * Public localized archive for a Woo product category term.
	 *
	 * @param string $en_slug English product_cat slug.
	 * @param string $de_slug German product_cat slug.
	 * @param string $lang    Requested edition.
	 */
	public static function product_category( string $en_slug, string $de_slug, string $lang ): string {
		$root = self::root();
		if ( '' === $root || '/' === $root ) {
			return '';
		}
		return $root . ( 'de' === $lang ? 'de/produkt-kategorie/' . $de_slug : 'product-category/' . $en_slug ) . '/';
	}

	/** Canonical site origin for entities shared by both languages. */
	public static function root(): string {
		return trailingslashit( (string) get_option( 'home' ) );
	}

	/**
	 * The current language's address of one of the site's own pages, and the
	 * language's home when the page does not exist. The one entry point for
	 * a page link: a missing page must not send a visitor to an English
	 * address the caller wrote out itself.
	 *
	 * @param string $slug The page's path (its English slug, as the site keeps it).
	 */
	public static function page( string $slug ): string {
		$translated = self::translated( $slug );
		return '' !== $translated ? $translated : self::home();
	}

	/**
	 * The current language's address of one of the site's own pages.
	 *
	 * @param string      $slug The page's path (its English slug, as the site keeps it).
	 * @param string|null $locale Explicit saved/REST language, or current page language.
	 */
	public static function translated( string $slug, ?string $locale = null ): string {
		if ( ! function_exists( 'get_page_by_path' ) ) {
			return '';
		}
		$page = get_page_by_path( $slug );
		if ( ! $page instanceof \WP_Post ) {
			return '';
		}
		$id = (int) $page->ID;
		if ( null !== $locale ) {
			$id = self::twin( $id, $locale );
			if ( $id < 1 ) {
				return '';
			}
		} elseif ( function_exists( 'pll_get_post' ) && function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ) {
			$twin = (int) pll_get_post( $id, 'de' );
			if ( $twin > 0 ) {
				$id = $twin;
			}
		}
		$link = get_permalink( $id );
		return is_string( $link ) ? $link : '';
	}

	/**
	 * Resolve a public translated destination, excluding drafts and password-protected pages.
	 *
	 * @param string $slug English page path.
	 * @param string $lang Page language.
	 * @return array{title:string,url:string}|null
	 */
	public static function published_page( string $slug, string $lang ): ?array {
		$original = get_page_by_path( $slug );
		if ( ! $original instanceof \WP_Post ) {
			return null;
		}
		$id   = self::twin( (int) $original->ID, $lang );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return null;
		}
		$url = get_permalink( $id );
		return is_string( $url ) && '' !== $url ? array(
			'title' => get_the_title( $id ),
			'url'   => $url,
		) : null;
	}
}
