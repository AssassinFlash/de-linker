<?php
/**
 * Solution engineering table scope, evidence and bilingual destinations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\SolutionMatrices;
use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Each scope shares the same evidence map and only its applicable equipment tables.
 *
 * @covers \Linker\Commerce\Presentation\SolutionMatrices
 */
final class SolutionMatricesTest extends TestCase {
	/** Language fixtures.
	 *
	 * @return array<string,array{string}>
	 */
	public static function locales(): array {
		return array(
			'English' => array( 'en' ),
			'German'  => array( 'de' ),
		);
	}

	/**
	 * Scope tables and localized documents on the solution page.
	 *
	 * @dataProvider locales
	 * @param string $lang Page language.
	 */
	public function test_visible_tables_and_documents( string $lang ): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'determine_locale' )->andReturn( 'en' === $lang ? 'en_US' : 'de_DE_formal' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( string $slug ): \WP_Post => new \WP_Post( (object) array( 'ID' => 'faq-download' === $slug ? 1 : 2 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id ): int => $id + 2 );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int $id ): string => array(
				1 => '/faq-download/',
				2 => '/compare-products/',
				3 => '/de/faq-dokumente/',
				4 => '/de/produkte-vergleichen/',
			)[ $id ]
		);
		WP_Mock::passthruFunction( 'strip_shortcodes' );
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing( static fn( string $text ): string => htmlspecialchars( $text, ENT_QUOTES ) );
		WP_Mock::userFunction( 'wc_get_product_id_by_sku' )->andReturnUsing( static fn( string $sku ): int => 'DLK-GOODWE-GW60KSTSG10' === $sku ? 801 : 0 );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 803 );
		$product->allows( 'get_name' )->andReturn( 'GoodWe GW60K-STS-G10' );
		$product->allows( 'get_sku' )->andReturn( 'DLK-GOODWE-GW60KSTSG10' );
		$product->allows( 'get_permalink' )->andReturn( 'de' === $lang ? '/de/produkt/gw60k/' : '/product/gw60k/' );
		$product->allows( 'get_image_id' )->andReturn( 900 );
		$product->allows( 'get_catalog_visibility' )->andReturn( 'visible' );
		WP_Mock::userFunction( 'wc_get_product' )->with( 803 )->andReturn( $product );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->with( 900, 'woocommerce_thumbnail' )->andReturn( '/uploads/gw60k.jpg' );
		WP_Mock::userFunction( 'get_the_post_thumbnail' )->with(
			803,
			'woocommerce_thumbnail',
			array(
				'alt'      => 'GoodWe GW60K-STS-G10',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		)
			->andReturn( '<img src="/uploads/gw60k.jpg" alt="GoodWe GW60K-STS-G10" loading="lazy" decoding="async">' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		foreach ( array(
			'hub'         => 1,
			'residential' => 2,
			'commercial'  => 3,
			'utility'     => 2,
		) as $scope => $tables ) {
			WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
			WP_Mock::expectAction( 'litespeed_tag_add', 'LK.pdf' );
			$html = SolutionMatrices::render( array( 'scope' => $scope ) );
			self::assertSame( $tables, substr_count( $html, '<table>' ) );
			self::assertDoesNotMatchRegularExpression( '/\b0\s+(?:standalone|hosted|hinterlegte|matched|ZEREZ|certs|Zertifikate|PDFs)\b|91 published models/iu', $html );
			preg_match_all( '~href="([^"]+\.pdf)" target="_blank" rel="noopener"~', $html, $links );
			self::assertCount( 19, array_unique( $links[1] ) );
			self::assertStringContainsString( 'en' === $lang ? '/faq-download/' : '/de/faq-dokumente/', $html );
			self::assertStringContainsString( 'en' === $lang ? '/compare-products/' : '/de/produkte-vergleichen/', $html );
			self::assertStringContainsString( 'Open Side-by-Side Comparison Hub</a></div><div class="lk-inquiry-handoff">', $html );
			if ( 'commercial' === $scope ) {
				self::assertStringContainsString( 'GW60K-STS-G10', $html );
				self::assertStringContainsString( '30 kW / 63 A', $html );
				self::assertStringContainsString( 'lk-sol-port-limit', $html );
				self::assertStringContainsString( 'class="lk-sol-columns-5"', $html );
				self::assertStringContainsString( 'class="lk-sol-columns-4"', $html );
				self::assertStringContainsString( 'aria-hidden="true">01', $html );
				self::assertStringContainsString( '<span class="lk-sol-row-thumb"><img src="/uploads/gw60k.jpg" alt="GoodWe GW60K-STS-G10" loading="lazy" decoding="async">', $html );
				$markdown = ( new AgentMarkdown() )->html_to_markdown( null, $html );
				self::assertStringContainsString( '[GoodWe GW60K-STS-G10](' . $product->get_permalink() . ')', $markdown );
				self::assertDoesNotMatchRegularExpression( '~\| 0[1-9] |\| Quote|\]\(/uploads/gw60k.jpg|\[Quote\]~', $markdown );
			}
		}
	}
}
