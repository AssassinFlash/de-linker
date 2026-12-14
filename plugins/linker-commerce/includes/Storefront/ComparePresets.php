<?php
/**
 * Published European comparison benchmarks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Publication;

/** Keep a benchmark's frozen columns attached to the same four public Woo products. */
final class ComparePresets {
	/**
	 * Build the localized benchmark inventory for this request.
	 *
	 * @param string $lang Storefront language.
	 * @return list<array<string,mixed>>
	 */
	public static function all( string $lang ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The reviewed benchmark content ships with the plugin.
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/solutions-100-alts-and-matrices.json' ), true, 512, JSON_THROW_ON_ERROR );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reviewed corrections to the dated benchmark editions.
		$notes    = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/compare-editorial.json' ), true, 512, JSON_THROW_ON_ERROR );
		$presets  = $data['compare_page_static_presets'];
		$products = array();
		foreach ( $presets as $preset ) {
			foreach ( $preset['products'] as $product ) {
				$sku = $product['sku'];
				if ( isset( $products[ $sku ] ) ) {
					continue;
				}
				$id = Publication::canonical_id( $product['id'] );
				if ( get_post_meta( $id, '_sku', true ) !== $sku ) {
					$id = Publication::canonical_id( (int) wc_get_product_id_by_sku( $sku ) );
				}
				$local            = 'en' === $lang ? $id : PageUrls::twin( $id, $lang );
				$products[ $sku ] = array(
					'source_id' => $id,
					'local_id'  => $local,
					'sku'       => $sku,
					'model'     => $product['model'],
					'brand'     => $product['brand'],
				);
			}
		}
		$public = Publication::published_ids( array_column( $products, 'local_id' ), true );
		foreach ( $products as $sku => $product ) {
			if ( ! in_array( $product['local_id'], $public, true ) ) {
				unset( $products[ $sku ] );
			}
		}
		foreach ( $products as $sku => $product ) {
			$image = get_post_thumbnail_id( $product['local_id'] );
			if ( ! $image && $product['local_id'] !== $product['source_id'] ) {
				$image = get_post_thumbnail_id( $product['source_id'] );
			}
			$lead_id                   = CanonicalProductFamilies::lead_id_for( $product['local_id'] );
			$products[ $sku ]['image'] = $image ? (string) wp_get_attachment_image_url( $image, 'woocommerce_thumbnail' ) : '';
			$products[ $sku ]['url']   = CanonicalProductFamilies::canonical_url( $product['local_id'] );
			if ( $lead_id > 0 && $lead_id !== $product['local_id'] ) {
				foreach ( $products as $candidate ) {
					if ( $candidate['local_id'] === $lead_id ) {
						$products[ $sku ]['lead_name'] = $candidate['brand'] . ' ' . $candidate['model'];
						break;
					}
				}
			}
		}
		$page = PageUrls::translated( ComparisonLinks::PAGE_SLUG, $lang );
		$out  = array();
		foreach ( $presets as $preset ) {
			$skus = array_column( $preset['products'], 'sku' );
			if ( array_diff( $skus, array_keys( $products ) ) ) {
				continue;
			}
			$columns = array_map( static fn( string $sku ): array => $products[ $sku ], $skus );
			$copy    = $preset[ $lang ];
			$edition = $notes[ $preset['id'] ][ $lang ] ?? array();
			foreach ( $copy['rows'] as $index => $row ) {
				$row                    = $edition['rows'][ $row['label'] ] ?? $row;
				$row['diff_highlight']  = count( array_unique( $row['values'] ) ) > 1;
				$copy['rows'][ $index ] = $row;
			}
			unset( $edition['rows'] );
			$out[] = array_replace( $copy, $edition ) + array(
				'id'       => $preset['id'],
				'products' => $columns,
				'url'      => ComparisonLinks::selection( $page, array_column( $columns, 'source_id' ) ),
				'date'     => substr( $data['verified_date'], 0, 7 ),
			);
		}
		return $out;
	}

	/**
	 * Unique localized product links from the same published columns as the tables.
	 *
	 * @param array<int,array<string,mixed>> $presets Published comparisons.
	 * @return list<array<string,mixed>>
	 */
	public static function items( array $presets ): array {
		$items = array();
		foreach ( $presets as $preset ) {
			foreach ( $preset['products'] as $product ) {
				if ( '' !== $product['url'] && ! isset( $items[ $product['url'] ] ) ) {
					$items[ $product['url'] ] = array(
						'@type'    => 'ListItem',
						'position' => count( $items ) + 1,
						'name'     => $product['lead_name'] ?? ( $product['brand'] . ' ' . $product['model'] ),
						'url'      => $product['url'],
					);
				}
			}
		}
		return array_values( $items );
	}
}
