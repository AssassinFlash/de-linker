<?php
/**
 * Render the public directory and direct equipment links from both editions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\SiteDirectoryPage;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;
use WP_Post;

/**
 * Site directory and homepage discovery links.
 *
 * @covers \Linker\Commerce\Presentation\SiteDirectoryPage
 */
final class SiteDirectoryPageTest extends TestCase {
	/** Edition fixtures.
	 *
	 * @return list<array{string,string}>
	 */
	public static function editions(): array {
		return array( array( 'en', '' ), array( 'de', 'de/' ) );
	}

	/** Release the archive aggregate after each edition. */
	public function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Only one archive is public. Exclude noindex, canonical and language conflicts.
	 *
	 * @param string $lang Requested edition.
	 */
	private function archives( string $lang ): void {
		$terms = array();
		$rows  = array();
		foreach ( array( 50, 60, 70, 80 ) as $base ) {
			$taxonomy = 50 === $base ? 'product_cat' : 'category';
			$pair     = array(
				'en' => $base,
				'de' => $base + 1,
			);
			$terms[]  = new \WP_Term(
				(object) array(
					'taxonomy' => $taxonomy,
					'term_id'  => $pair[ $lang ],
					'name'     => 'Archive ' . $base,
				)
			);
			WP_Mock::userFunction( 'pll_get_term_translations' )->with( $pair[ $lang ] )->andReturn( $pair );
			foreach ( $pair as $language => $id ) {
				$rows[] = (object) array(
					'taxonomy' => $taxonomy,
					'term_id'  => $id,
					'lang'     => $language,
					'modified' => '2026-11-25 12:00:00',
				);
			}
		}
		$db = Mockery::mock( \wpdb::class );
		foreach ( array( 'posts', 'terms', 'term_relationships', 'term_taxonomy' ) as $table ) {
			$db->$table = 'wp_' . $table;
		}
		$db->expects( 'get_results' )->once()->andReturn( $rows );
		$GLOBALS['wpdb'] = $db;
		WP_Mock::userFunction( 'get_terms' )->andReturn( $terms );
		WP_Mock::userFunction(
			'get_term_children',
			array(
				'times'  => 4,
				'return' => array(),
			)
		);
		WP_Mock::userFunction( 'get_term_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_seopress_robots_index' => 60 <= $id && $id < 70 ? 'yes' : '',
				'_seopress_robots_canonical' => 70 <= $id && $id < 80 ? 'https://linker.test/elsewhere/' : '',
				default => '',
			}
		);
		WP_Mock::userFunction( 'get_term_link' )->andReturnUsing(
			static function ( $term ): string {
				$id = $term instanceof \WP_Term ? $term->term_id : $term;
				if ( $term instanceof \WP_Term && 80 <= $id ) {
					return 'https://linker.test/conflicting-edition/';
				}
				return 'https://linker.test/' . ( $id % 2 ? 'de/' : '' ) . 'archive-' . ( $id - $id % 2 ) . '/';
			}
		);
	}

	/**
	 * Follow the same links an anonymous reader receives, including fallback and exclusion rules.
	 *
	 * @dataProvider editions
	 * @param string $lang   Edition.
	 * @param string $prefix Localized root.
	 */
	public function test_public_links_and_sections( string $lang, string $prefix ): void {
		$this->plain_text();
		$base = 'https://linker.test/';
		$skus = array_merge( array_column( CanonicalProductFamilies::FAMILIES, 'lead_sku' ), CanonicalProductFamilies::STANDALONE_SKUS );
		$all  = array();
		foreach ( $skus as $key => $sku ) {
			$id         = $key + 1;
			$all[ $id ] = new WP_Post(
				(object) array(
					'ID'         => $id,
					'post_type'  => 'product',
					'post_name'  => 'equipment-' . $id,
					'post_title' => 'Product name ' . $id,
				)
			);
		}
		$ids    = array_keys( $all );
		$pages  = array( 'products', 'sitemap', 'blog', 'eu-grid-compliance', 'inverter-battery-compatibility', 'inverter-battery-compatibility/goodwe', 'inverter-battery-compatibility/saj', 'inverter-battery-compatibility/pylontech', 'hidden', 'moved', 'guide' );
		$lookup = array();
		foreach ( $pages as $index => $path ) {
			$id              = 100 + $index;
			$post            = new WP_Post(
				(object) array(
					'ID'         => $id,
					'post_type'  => 'guide' === $path ? 'post' : 'page',
					'post_name'  => $path,
					'post_title' => 'guide' === $path ? 'Sizing a cabinet (from &#x20ac;200/kWh)' : $path,
				)
			);
			$all[ $id ]      = $post;
			$lookup[ $path ] = $post;
		}
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $base );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_get_post' )->with( Mockery::type( 'int' ), $lang )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( int $id ): WP_Post => $all[ $id ] );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( string $path ): ?WP_Post => $lookup[ $path ] ?? null );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $query ) use ( $lang, $ids, $lookup ): array {
				if ( 'product' === $query['post_type'] ) {
					return $ids;
				}
				self::assertSame( $lang, $query['lang'] );
				self::assertFalse( $query['has_password'] );
				self::assertFalse( $query['suppress_filters'] );
				return array_values( $lookup );
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_sku' => $skus[ $id - 1 ] ?? '',
				'_seopress_robots_index' => $lookup['hidden']->ID === $id ? 'yes' : '',
				'_seopress_robots_canonical' => $lookup['moved']->ID === $id ? $base . $prefix . 'sitemap/' : '',
				default => '',
			}
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $post ): string => $base . $prefix . ( $post instanceof WP_Post ? $post : $all[ $post ] )->post_name . '/' );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( WP_Post $post ): string => $post->post_title );
		foreach ( $all as $post ) {
			$row = array(
				'loc'               => $base . $prefix . $post->post_name . '/',
				'linker_alternates' => array(),
			);
			$this->filter_returns( 'seopress_sitemaps_single_url', $row, array( $row, $post ) );
		}
		$this->archives( $lang );
		WP_Mock::userFunction( 'get_the_terms' )->andReturnUsing(
			static fn( int $id, string $taxonomy ): array => match ( $taxonomy ) {
				'pa_brand' => array( (object) array( 'name' => 'GoodWe' ) ),
				'pa_model' => 1 === $id ? array() : array( (object) array( 'name' => 'GW-' . $id ) ),
				default => array(),
			}
		);
		$product = Mockery::mock( \WC_Product::class );
		$product->allows( 'get_catalog_visibility' )->andReturn( 'visible' );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( $product );

		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
		$strip = $this->nodes( SiteDirectoryPage::home_strip( $lang ) );
		self::assertSame( 7.0, $strip->evaluate( 'count(//ul[@class="lf-brands"]/li/a[@href])' ) );
		self::assertSame( 12.0, $strip->evaluate( 'count(//ul[@class="lf-models"]/li/a[@href])' ) );
		self::assertSame( 2.0, $strip->evaluate( 'count(//div[@class="lf-links"]/a[@href])' ) );
		self::assertSame( 0.0, $strip->evaluate( 'count(//a[@rel or contains(@href, "?")])' ) );

		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.page' );
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.post' );
		$html = SiteDirectoryPage::render();
		$tree = $this->nodes( $html );
		self::assertSame( 5.0, $tree->evaluate( 'count(//div[@id="linker-site-directory"]//section)' ) );
		self::assertSame( 34.0, $tree->evaluate( 'count(//section[@class="lsd-series"]//a)' ) );
		self::assertStringContainsString( 'Product name 1</a>', $html );
		self::assertSame( 5.0, $tree->evaluate( 'count(//section[@class="lsd-references"]//a)' ) );
		self::assertSame( 6.0, $tree->evaluate( 'count(//section[@class="lsd-guides"]//a[contains(@href, ".pdf")])' ) );
		self::assertSame( 1.0, $tree->evaluate( 'count(//a[@href="' . $base . $prefix . 'blog/"])' ) );
		self::assertSame( 1.0, $tree->evaluate( 'count(//a[@href="' . $base . $prefix . 'products/"])' ) );
		self::assertSame( 1.0, $tree->evaluate( 'count(//section[@class="lsd-archives"]//a[@href="' . $base . $prefix . 'archive-50/"])' ) );
		self::assertStringNotContainsString( 'archive-60/', $html );
		self::assertStringNotContainsString( 'archive-70/', $html );
		self::assertStringNotContainsString( 'archive-80/', $html );
		self::assertStringNotContainsString( 'conflicting-edition/', $html );
		self::assertStringContainsString( 'Sizing a cabinet</a>', $html );
		self::assertStringNotContainsString( '/hidden/', $html );
		self::assertStringNotContainsString( '/moved/', $html );
		self::assertSame( 0.0, $tree->evaluate( 'count(//a[not(contains(@href, ".pdf")) and not(starts-with(@href, "' . $base . $prefix . '"))])' ) );
	}

	/**
	 * Parse a returned HTML fragment.
	 *
	 * @param string $html Public markup.
	 */
	private function nodes( string $html ): \DOMXPath {
		$dom = new \DOMDocument();
		$dom->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new \DOMXPath( $dom );
	}
}
