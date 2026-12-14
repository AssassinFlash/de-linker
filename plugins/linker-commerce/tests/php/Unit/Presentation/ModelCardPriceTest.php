<?php
/**
 * Series card prices must respect the visitor and each product.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\ProductView;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Exercise the product family through its shortcode.
 *
 * @covers \Linker\Commerce\Presentation\FamilyCards
 */
final class ModelCardPriceTest extends TestCase {
	/**
	 * The purchase rail shows a net price only to its approved recipient.
	 *
	 * @dataProvider model_card_visitors
	 * @param string $status Partner approval status, or guest.
	 */
	public function test_pdp_model_cards_respect_each_visitors_price_gate( string $status ): void {
		$this->plain_text();
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
		$skus = array(
			81 => 'DLK-GOODWE-GW2089BATLCG10',
			82 => 'DLK-GOODWE-GW2089BATLCDG10',
			83 => 'DLK-GOODWE-GW2612BATLCDG10',
		);
		$this->english_products( array_combine( array_keys( $skus ), array_keys( $skus ) ) );
		$this->approval_meta( array( \Linker\Commerce\Registration\Approval::STATUS_META => $status ) );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( 'guest' !== $status );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 81 );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array() );
		WP_Mock::userFunction( 'get_post' )->andReturn( null );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing( static fn( array $query ): array => 'publish' === $query['post_status'] ? array_keys( $skus ) : array() );
		WP_Mock::userFunction( 'get_option' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => '/product/m' . $id . '/' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ) => match ( $key ) {
				'_sku' => $skus[ $id ],
				CommerceState::MODE_META => 82 === $id ? CommerceState::RFQ_ONLY : '',
				'_tv_b2b_figures' => array(
					'rated_energy_kwh' => array(
						'value' => 83 === $id ? '261.2' : '208.9',
						'unit'  => 'kWh',
					),
				),
				default => '',
			}
		);
		$products = array();
		foreach ( array(
			81 => 'GW208.9-BAT-LC-G10',
			82 => 'GW208.9-BAT-LCD-G10',
			83 => 'GW261.2-BAT-LCD-G10',
		) as $id => $model ) {
			$product = Mockery::mock( WC_Product::class );
			$product->allows( 'get_id' )->andReturn( $id );
			$product->allows( 'get_parent_id' )->andReturn( 0 );
			$product->allows( 'get_name' )->andReturn( $model );
			if ( 'approved' === $status && 82 !== $id ) {
				$product->expects( 'get_price_html' )->andReturn( '<span>€ ' . ( 20000 + $id ) . '</span>' );
			} else {
				$product->shouldNotReceive( 'get_price_html' );
			}
			$products[ $id ] = $product;
		}
		WP_Mock::userFunction( 'wc_get_product' )->andReturnUsing( static fn( int $id ): WC_Product => $products[ $id ] );
		$shortcodes = new ProductShortcodes( new ProductFilters(), new ProductView() );
		$html       = $shortcodes->cards->pdp_family_cards();
		$this->assertSame( 3, substr_count( $html, 'class="pdp-mcard"' ) );
		$this->assertStringContainsString( 'Models in this series (3)', $html );
		$this->assertStringContainsString( '208.9 kWh LC</strong>', $html );
		$this->assertStringContainsString( '208.9 kWh LCD</strong>', $html );
		$this->assertStringContainsString( 'href="/product/m81/" title="GW208.9-BAT-LC-G10" aria-current="page"', $html );
		$this->assertStringNotContainsString( 'nofollow', $html );
		if ( 'approved' === $status ) {
			$this->assertStringContainsString( '€ 20081', $html );
			$this->assertStringContainsString( 'Quoted per project', $html );
			$this->assertStringContainsString( '€ 20083', $html );
		} else {
			$this->assertStringNotContainsString( 'pdp-mcard-price', $html );
			$this->assertDoesNotMatchRegularExpression( '/€|EUR|&euro;|&#8364;|2008[123]|Quoted per project/i', $html );
		}
	}

	/**
	 * Visitor states for product price visibility.
	 *
	 * @return array<array{string}>
	 */
	public static function model_card_visitors(): array {
		return array( array( 'guest' ), array( 'pending' ), array( 'restricted' ), array( 'approved' ) );
	}
}
