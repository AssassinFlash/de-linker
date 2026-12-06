<?php
/**
 * Equipment card identity, native media and the public Markdown representation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Commerce\Storefront\SolutionProducts;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Native product cards with and without a featured image.
 *
 * @covers \Linker\Commerce\Storefront\SolutionProducts
 * @covers \Linker\Commerce\Presentation\ProductThumbnail
 * @covers \Linker\Commerce\Presentation\ProductShortcodes::model_links
 */
final class SolutionProductsTest extends TestCase {
	/** Available thumbnails use the native Woo size; missing images leave no empty links. */
	public function test_model_links_keep_identity_and_controls_separate(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing( static fn( string $text ): string => htmlspecialchars( $text, ENT_QUOTES ) );
		WP_Mock::passthruFunction( 'strip_shortcodes' );
		WP_Mock::passthruFunction( 'wp_specialchars_decode' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->with( 514, 'woocommerce_thumbnail' )->andReturn( '/uploads/a.jpg' );
		$attributes = array(
			'loading'  => 'lazy',
			'decoding' => 'async',
		);
		WP_Mock::userFunction( 'get_the_post_thumbnail' )->once()->with( 14, 'woocommerce_thumbnail', array( 'alt' => 'SAJ M14' ) + $attributes )->andReturn( '<img src="/uploads/a.jpg" alt="SAJ M14" loading="lazy" decoding="async">' );
		WP_Mock::userFunction( 'get_the_post_thumbnail' )->once()->with( 15, 'woocommerce_thumbnail', array( 'alt' => 'SAJ M15' ) + $attributes )->andReturn( '' );
		foreach ( array( 14, 15 ) as $id ) {
			$model = 'M' . $id;
			$item  = Mockery::mock( WC_Product::class );
			$item->allows( 'get_catalog_visibility' )->andReturn( 'visible' );
			$item->allows( 'get_attribute' )->with( 'pa_brand' )->andReturn( 'SAJ' );
			$item->allows( 'get_attribute' )->with( 'pa_model' )->andReturn( $model );
			$item->allows( 'get_id' )->andReturn( $id );
			$item->allows( 'get_sku' )->andReturn( 'DLK-' . $model );
			$item->allows( 'get_image_id' )->andReturn( 14 === $id ? 514 : 0 );
			$item->allows( 'get_name' )->andReturn( 'SAJ ' . $model );
			$item->allows( 'get_permalink' )->andReturn( '/de/produkt/' . strtolower( $model ) . '/' );
			WP_Mock::userFunction( 'wc_get_product' )->with( $id )->andReturn( $item );
		}
		$rows = SolutionProducts::links( array( 14, 15 ) );
		self::assertSame( 'DLK-M14', $rows[0]['sku'] );
		self::assertSame( 15, $rows[1]['inquiry_context']['product_id'] );
		$html = ProductShortcodes::model_links( $rows, 15 );
		self::assertStringContainsString( 'data-model-count="2"', $html );
		self::assertStringContainsString( 'class="lk-arch-idx" aria-hidden="true">01', $html );
		self::assertStringContainsString( 'class="lk-arch-idx" aria-hidden="true">02', $html );
		self::assertSame( 1, substr_count( $html, 'tabindex="-1" aria-hidden="true"><img' ) );
		self::assertSame( 2, substr_count( $html, 'class="lk-model-card-link"' ) );
		self::assertStringContainsString( 'aria-current="page">M15</a>', $html );
		self::assertStringContainsString( 'aria-label="WhatsApp · SAJ M15"', $html );
		$markdown = ( new AgentMarkdown() )->html_to_markdown( null, $html );
		self::assertStringContainsString( 'SAJ [M14](/de/produkt/m14/)', $markdown );
		self::assertStringContainsString( 'SAJ [M15](/de/produkt/m15/)', $markdown );
		self::assertDoesNotMatchRegularExpression( '~01|02|Quick quote|WhatsApp|wa\.me|uploads|\[\]\(~', $markdown );
	}
}
