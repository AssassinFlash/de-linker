<?php
/**
 * Published equipment for the site's solution pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\DirectInquiryLink;
use Linker\Commerce\Presentation\ProductThumbnail;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;

/**
 * Resolve the editorial selection by Woo item number in the visitor's language.
 *
 * @phpstan-type ModelLink array{id:int,name:string,model:string,brand:string,url:string,rating:string,sku:string,thumb_html:string,inquiry_context:array<string,int|string>}
 */
final class SolutionProducts {
	private const SKUS = array(
		'hub'         => array( 'DLK-GOODWE-GW29999KETAG20', 'DLK-SAJ-B2250HV1', 'DLK-SAJ-CHS250KT6X', 'DLK-GOODWE-GW2612BATLCDG10', 'DLK-GOODWE-GW100KETRG10', 'DLK-PYLONTECH-OPTIMUSL260OMNI' ),
		'residential' => array( 'DLK-GOODWE-GW29999KETAG20', 'DLK-GOODWE-GW83BATDG21', 'DLK-SAJ-HS210KT2X', 'DLK-SAJ-HS38KT2WP', 'DLK-SAJ-H225KT3', 'DLK-SAJ-B2250HV1', 'DLK-SAJ-BU350TV2PRO', 'DLK-GOODWE-GW5KEHAG20', 'DLK-GOODWE-GW22KHCA20' ),
		'commercial'  => array( 'DLK-GOODWE-GW100KETRG10', 'DLK-GOODWE-GW100KETG10', 'DLK-GOODWE-GW1126BATACG10', 'DLK-SAJ-CHS250KT6X', 'DLK-SAJ-CB21003HV5', 'DLK-PYLONTECH-OPTIMUSL260OMNI', 'DLK-GOODWE-LXC15610', 'DLK-GOODWE-GW50KET10' ),
		'utility'     => array( 'DLK-GOODWE-GW2612BATLCDG10', 'DLK-GOODWE-GW125261ESALCNG10', 'DLK-GOODWE-GW100KETRG10', 'DLK-GOODWE-GW120KHT', 'DLK-PYLONTECH-OPTIMUSL260OMNI' ),
	);

	/**
	 * Cache only within this page render so the visible links and ItemList agree.
	 *
	 * @var array<string,list<ModelLink>>
	 */
	private static array $selections = array();

	/**
	 * Localized featured products, in editorial order.
	 *
	 * @param string $scope Solution scope.
	 * @return list<ModelLink>
	 */
	public static function featured( string $scope ): array {
		if ( ! isset( self::SKUS[ $scope ] ) ) {
			return array();
		}
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Native product archive dependency includes models entering the selection.
		$lang = function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '';
		$key  = Materials::cache_revision() . ':' . $lang . ':' . $scope;
		if ( ! isset( self::$selections[ $key ] ) ) {
			self::$selections[ $key ] = self::links( array_values( self::localized_ids( self::SKUS[ $scope ], $lang ) ) );
		}
		return self::$selections[ $key ];
	}

	/**
	 * Look up published twins for the explicitly selected item numbers.
	 *
	 * @param string[] $skus Woo item numbers.
	 * @param string   $lang Page language.
	 * @return array<string,int> Published local IDs by SKU, in editorial order.
	 */
	public static function localized_ids( array $skus, string $lang ): array {
		$ids = array();
		foreach ( array_unique( $skus ) as $sku ) {
			$id = wc_get_product_id_by_sku( $sku );
			if ( $id ) {
				$ids[ $sku ] = '' !== $lang && function_exists( 'pll_get_post' ) ? (int) pll_get_post( $id, $lang ) : $id;
			}
		}
		return $ids ? array_intersect( $ids, Publication::published_ids( array_values( $ids ) ) ) : array();
	}

	/**
	 * Display names and rated power or energy for published models.
	 *
	 * @param int[]  $ids     Published localized product IDs.
	 * @param string $surface Entry point used for the contextual quote.
	 * @return list<ModelLink>
	 */
	public static function links( array $ids, string $surface = 'solution-model' ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || 'hidden' === $product->get_catalog_visibility() ) {
				continue;
			}
			$brand = $product->get_attribute( 'pa_brand' );
			$model = $product->get_attribute( 'pa_model' );
			$title = wp_specialchars_decode( $product->get_name(), ENT_QUOTES );
			$facts = SelectionFacts::for_product( $id );
			$power = is_float( $facts->ac_power_kw );
			$value = $power ? $facts->ac_power_kw : $facts->nominal_kwh;
			if ( ! is_float( $value ) ) {
				$value = $facts->usable_kwh;
			}
			$display_name = '' !== $model ? trim( $brand . ' ' . $model ) : $title;
			$rows[]       = array(
				'id'              => $id,
				'brand'           => $brand,
				'model'           => '' !== $model ? $model : $title,
				'name'            => $display_name,
				'url'             => CanonicalProductFamilies::canonical_url( $id, (string) $product->get_permalink() ),
				'rating'          => is_float( $value ) ? wc_format_localized_decimal( (string) $value ) . ( $power ? ' kW' : ' kWh' ) : '',
				'sku'             => $product->get_sku(),
				'thumb_html'      => ProductThumbnail::render( $id, '', $display_name ),
				'inquiry_context' => DirectInquiryLink::context( $surface, $product ),
			);
		}
		return $rows;
	}
}
