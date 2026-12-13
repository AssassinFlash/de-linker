<?php
/**
 * Selection links for published equipment. Compatibility is owned by the pairing matrix.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuideEquipmentMesh;
use Linker\Commerce\Storefront\SolutionProducts;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\ToolkitRegistry;

/** Match each editorial selection to the same-language products and documents. */
final class EquipmentNavigation {
	/** Planning guides matching the displayed product. */
	public static function guides(): string {
		$id     = get_queried_object_id();
		$guides = BlogShortcodes::guide_links( GuideEquipmentMesh::for_product( $id ), true );
		$tools  = self::resources( $id );
		if ( $tools ) {
			$guides .= '<div class="lk-solution-categories mt-4">';
			foreach ( $tools as $tool ) {
				$guides .= '<a href="' . esc_url( $tool['url'] ) . '">' . esc_html( $tool['name'] ) . '</a>';
			}
			$guides .= '</div>';
		}
		return '' === $guides ? '' : '<div class="pdp-block sf-container">' . $guides . '</div>';
	}

	/**
	 * Only replace the product page's own native related loop.
	 *
	 * @param int[]                               $ids Native results.
	 * @param int                                 $id  Displayed product.
	 * @param array{limit:int,excluded_ids:int[]} $args Woo exclusions, including upsells.
	 * @return int[]
	 */
	public static function related( array $ids, int $id, array $args ): array {
		if ( ! is_product() || get_queried_object_id() !== $id || ! function_exists( 'pll_get_post' ) ) {
			return $ids;
		}
		$selection = self::selection( $id );
		if ( ! $selection ) {
			return $ids;
		}
		$lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id, 'slug' ) : '';
		if ( ! in_array( $lang, array( 'en', 'de' ), true ) ) {
			return $ids;
		}
		$models = SolutionProducts::localized_ids( $selection['related'], $lang );
		$peers  = array_diff( $models, $args['excluded_ids'], array( $id ) );
		$peers  = array_filter(
			$peers,
			static function ( int $peer ) use ( $lang ): bool {
				$product = wc_get_product( $peer );
				return $product instanceof \WC_Product && $product->is_visible()
					&& ! in_array( $product->get_catalog_visibility(), array( 'search', 'hidden' ), true )
					&& pll_get_post_language( $peer, 'slug' ) === $lang;
			}
		);
		return array_slice( array_values( $peers ), 0, $args['limit'] < 0 ? null : $args['limit'] );
	}

	/**
	 * Navigation back to the specific category and brand, plus a relevant engineering reference.
	 *
	 * @param int $id Local product.
	 * @return list<array{name:string,url:string}>
	 */
	private static function resources( int $id ): array {
		$selection = self::selection( $id );
		if ( ! $selection ) {
			return array();
		}
		$lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id, 'slug' ) : '';
		if ( ! in_array( $lang, array( 'en', 'de' ), true ) ) {
			return array();
		}
		$links = array();
		foreach ( array( 'product_cat', 'product_brand' ) as $taxonomy ) {
			$terms = get_the_terms( $id, $taxonomy );
			if ( 'product_brand' === $taxonomy && ! $terms ) {
				// Brand archives use pa_brand membership, including products without a native brand term.
				$brands = get_the_terms( Publication::canonical_id( $id ), 'pa_brand' );
				$brand  = is_array( $brands ) && $brands ? get_term_by( 'slug', $brands[0]->slug, 'product_brand' ) : false;
				$terms  = $brand instanceof \WP_Term ? array( $brand ) : array();
			}
			if ( ! is_array( $terms ) ) {
				continue;
			}
			$parents = array_column( $terms, 'parent' );
			foreach ( $terms as $term ) {
				if ( in_array( $term->term_id, $parents, true ) ) {
					continue;
				}
				$url = 'product_brand' === $taxonomy ? PageUrls::brand_archive( $term->slug, $lang ) : get_term_link( $term );
				if ( is_string( $url ) ) {
					$links[] = array(
						'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
						'url'  => $url,
					);
					break;
				}
			}
		}

		$compare = PageUrls::published_page( ComparePage::PAGE_SLUG, $lang );
		if ( $compare ) {
			$links[] = array(
				'name' => $compare['title'],
				'url'  => $compare['url'],
			);
		}
		foreach ( ToolkitRegistry::cards_for_locale( $lang ) as $file ) {
			if ( $file['suite'] === $selection['pdf'] && 'pdf' === $file['format'] && is_readable( $file['path'] ) ) {
				$links[] = array(
					'name' => $file['title'] . ' (PDF)',
					'url'  => $file['url'],
				);
				break;
			}
		}
		return $links;
	}

	/**
	 * Look up the public representative without changing variant-specific purchase routes.
	 *
	 * @param int $id Local product.
	 * @return array{related:list<string>,pdf:string,guide?:string}|null
	 */
	private static function selection( int $id ): ?array {
		$sku = (string) get_post_meta( Publication::canonical_id( $id ), '_sku', true );
		return GuideEquipmentMesh::selections()[ $sku ] ?? null;
	}
}
