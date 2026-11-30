<?php
/**
 * Manufacturer compatibility page fragments.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;

/** Pair the manufacturer's release rows with its public models and document library. */
final class BrandCompatibilityPage {
	/**
	 * Keep the manufacturer's heading and parent link when declarations are unavailable.
	 *
	 * @param string $brand Brand slug.
	 */
	public static function unavailable( string $brand ): string {
		$edition = BrandCompatibilityProfiles::pages()[ $brand ][ Materials::locale() ];
		return '<div id="linker-compatibility-matrix" class="lk-matrix lk-matrix-shell"><h1>' . esc_html( $edition['title'] ) . '</h1><p>' . esc_html__( 'The compatibility reference is temporarily unavailable. Please try again later or contact the Linker team.', 'linker-commerce' ) . '</p>' . BrandCompatibilityProfiles::links() . '</div>';
	}

	/**
	 * Render the child using the same authorized product and document assembly as its matrices.
	 *
	 * @param string                            $brand Selected brand slug.
	 * @param array<int,array<string,mixed>>    $products Localized catalog keyed by source ID.
	 * @param array<string,array<string,mixed>> $documents Localized documents keyed by public path.
	 * @param array<string,int>                 $kpis Counts from the filtered rows.
	 * @param string                            $tables Rendered relationship and certificate tables.
	 */
	public static function render( string $brand, array $products, array $documents, array $kpis, string $tables ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The required template prints the formatted tables.
		$lang     = Materials::locale();
		$profiles = BrandCompatibilityProfiles::pages();
		$profile  = $profiles[ $brand ];
		$edition  = $profile[ $lang ];
		$logo     = BrandLogo::image( $brand, 36 );
		$models   = array_filter( $products, static fn( $p ) => 0 === strcasecmp( $p['brand'], $brand ) );
		$hardware = array();
		foreach ( $profile['hardware'] as $source ) {
			if ( ! isset( $models[ $source ] ) ) {
				continue;
			}
			$product = $models[ $source ];
			$image   = get_post_thumbnail_id( $product['id'] );
			if ( ! $image && $source !== $product['id'] ) {
				$image = get_post_thumbnail_id( $source );
			}
			if ( $image ) {
				$hardware[] = $product + array( 'photo' => wp_get_attachment_image_url( $image, 'woocommerce_thumbnail' ) );
			}
		}
		$model_ids = array_keys( $models );
		$pdfs      = array_filter( $documents, static fn( $doc ) => array_intersect( $doc['product_ids'], $model_ids ) && ( 'pylontech' === $brand || in_array( $doc['brand_kind'], array( 'compatibility', 'certificate' ), true ) ) );
		uasort( $pdfs, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
		$parent_url = PageUrls::translated( BrandCompatibilityProfiles::PARENT, $lang );
		$archive    = '';
		if ( $models ) {
			$terms = get_the_terms( reset( $models )['id'], 'product_brand' );
			if ( is_array( $terms ) && $terms ) {
				$archive = PageUrls::brand_archive( $terms[0]->slug, $lang );
			}
		}
		if ( 'pylontech' === $brand && $models ) {
			$kpis = array(
				__( 'Rated AC power', 'linker-commerce' ) => '125 kW',
				__( 'Nominal storage capacity', 'linker-commerce' ) => '260 kWh',
				__( 'Parallel cabinets', 'linker-commerce' ) => '1–6',
				__( 'Matched ZEREZ records', 'linker-commerce' ) => '0',
			);
		}
		ob_start();
		require dirname( __DIR__, 2 ) . '/templates/compatibility/brand.php';
		return (string) ob_get_clean();
	}
}
