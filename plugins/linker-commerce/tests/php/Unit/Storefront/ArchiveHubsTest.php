<?php
/**
 * Engineering copy and normalized routes for each localized product archive.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\ArchiveHubs;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;
use WP_Term;

/**
 * Cover the archive pack and its runtime normalization.
 *
 * @covers \Linker\Commerce\Storefront\ArchiveHubs
 */
final class ArchiveHubsTest extends TestCase {

	/** Every bilingual term pack supplies usable copy, links, and FAQ data. */
	public function test_all_28_archives_have_normalized_content(): void {
		$root = 'https://linker.test/';
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'inverter-battery-compatibility' )->andReturn( new WP_Post( (object) array( 'ID' => 1 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id, string $lang ): int => 'de' === $lang ? 2 : 1 );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => $root . ( 2 === $id ? 'de/wechselrichter-speicher-kompatibilitaet/' : 'inverter-battery-compatibility/' ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled acceptance data.
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/data/archive-hubs-28-en-de.json' ), true, 512, JSON_THROW_ON_ERROR );
		$pages = 0;
		$faqs  = 0;
		foreach ( array_merge( $data['categories'], $data['brands'] ) as $pair ) {
			foreach ( array( 'en', 'de' ) as $lang ) {
				$term = new WP_Term(
					(object) array(
						'taxonomy' => $pair['taxonomy'],
						'slug'     => $pair[ 'slug_' . $lang ],
					)
				);
				$hub  = ArchiveHubs::for_term( $term, $lang );
				$this->assertNotNull( $hub );
				$this->assertSame( $pair[ $lang ]['h1'], $hub['h1'] );
				if ( 'product_cat' === $term->taxonomy ) {
					$title = ArchiveHubs::seo_title( $hub );
					$this->assertGreaterThanOrEqual( 45, mb_strlen( $title ) );
						$this->assertLessThanOrEqual( 58, mb_strlen( $title ) );
					$this->assertStringEndsWith( ' | Linker', $title );
					$this->assertDoesNotMatchRegularExpression( '/wholesal|distributor|supplier|gro[ßs]s?h[aä]ndl|gro[ßs]s?handel/iu', $title );
				}
				$this->assertSame( $pair[ $lang ]['eyebrow'], $hub['eyebrow'] );
				$this->assertLessThanOrEqual( 160, mb_strlen( ArchiveHubs::meta_description( $hub ) ) );
				$paragraphs = ArchiveHubs::hero_paragraphs( $hub['hero_lead'] );
				$this->assertCount( 2, array_filter( $paragraphs ) );
				$this->assertSame( $hub['hero_lead'], implode( ' ', $paragraphs ) );
				foreach ( $hub['topology_chips'] as $chip ) {
					$link = ArchiveHubs::resolve_chip_url( $chip['anchor_or_url'], $lang );
					$this->assertStringStartsWith( $root, $link['url'] );
					$this->assertSame( str_contains( $chip['anchor_or_url'], '?' ), $link['nofollow'] );
					$this->assertDoesNotMatchRegularExpression( '#compatibility-matrix/|kompatibilitaetsmatrix/|power_band=ci#', $link['url'] );
					if ( str_contains( $chip['anchor_or_url'], 'power_band=ci' ) ) {
						$this->assertStringEndsWith( '?kw_min=50', $link['url'] );
					}
				}
				$this->assertDoesNotMatchRegularExpression( '/\bEUR\b|€/u', implode( "\n", array_column( $hub['faqs'], 'answer' ) ) );
				++$pages;
				$faqs += count( $hub['faqs'] );
			}
		}
		$this->assertSame( 28, $pages );
		$this->assertSame( 124, $faqs );
	}

	/** Only the two affected categories have localized replacement links, on both language sites. */
	public function test_replacement_banners_for_the_localized_archives(): void {
		$root = 'https://linker.test/';
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled archive pairs.
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/data/archive-hubs-28-en-de.json' ), true, 512, JSON_THROW_ON_ERROR );
		foreach ( array_merge( $data['categories'], $data['brands'] ) as $pair ) {
			foreach ( array( 'en', 'de' ) as $lang ) {
				$term = new WP_Term(
					(object) array(
						'taxonomy' => $pair['taxonomy'],
						'slug'     => $pair[ 'slug_' . $lang ],
					)
				);
				$hub  = ArchiveHubs::for_term( $term, $lang );
				$this->assertNotNull( $hub );
				$this->assertSame( $pair['pair_id'], $hub['pair_id'] ?? null );
				$banner = ArchiveHubs::replacement_banner( $hub );
				if ( ! in_array( $pair['pair_id'], array( 'cat-inverters', 'cat-home-storage' ), true ) ) {
					$this->assertNull( $banner );
					continue;
				}
				$this->assertNotNull( $banner );
				$this->assertNotSame( '', $banner['aria_label'] );
				$this->assertSame( array( 'dark', 'light' ), array_column( $banner['cards'], 'theme' ) );
				foreach ( $banner['cards'] as $card ) {
					$this->assertStringStartsWith( $root . ( 'de' === $lang ? 'de/produkt/' : 'product/' ), $card['pdp_url'] );
					$this->assertStringStartsWith( $root, $card['doc_url'] );
					$this->assertStringNotContainsString( '?', $card['pdp_url'] . $card['doc_url'] );
					$this->assertDoesNotMatchRegularExpression( '/\bEUR\b|€/u', implode( ' ', $card ) );
				}
			}
		}
	}

	/** Each aliased product chip follows the Woo product permalink in the requested language. */
	public function test_product_chip_uses_the_localized_live_product(): void {
		WP_Mock::userFunction( 'pll_get_post' )->with( 3557, 'de' )->andReturn( 6661 );
		WP_Mock::userFunction( 'get_permalink' )->with( 6661 )->andReturn( 'https://linker.test/de/produkt/wallbox/' );
		$this->assertSame(
			array(
				'url'      => 'https://linker.test/de/produkt/wallbox/',
				'nofollow' => false,
			),
			ArchiveHubs::resolve_chip_url( '/de/produkt/goodwe-gw11k-hca-20/', 'de' )
		);
	}

	/** Some German Woo term slugs acquire a suffix while the English twin retains the pack slug. */
	public function test_translated_term_matches_the_english_twin_and_uses_german_copy(): void {
		$term = new WP_Term(
			(object) array(
				'taxonomy' => 'product_brand',
				'slug'     => 'goodwe-de',
				'term_id'  => 14,
			)
		);
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de' );
		WP_Mock::userFunction( 'pll_get_term' )->with( 14, 'en' )->andReturn( 13 );
		WP_Mock::userFunction( 'get_term' )->with( 13, 'product_brand' )->andReturn(
			new WP_Term(
				(object) array(
					'taxonomy' => 'product_brand',
					'slug'     => 'goodwe',
				)
			)
		);
		$hub = ArchiveHubs::for_term( $term );
		$this->assertNotNull( $hub );
		$this->assertStringStartsWith( '55 aktive GoodWe-Modelle', ArchiveHubs::meta_description( $hub ) );
		$this->assertNull( ArchiveHubs::for_term( null ) );
		$this->assertNull( ArchiveHubs::for_term( new WP_Term( (object) array( 'taxonomy' => 'category' ) ) ) );
	}
}
