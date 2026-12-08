<?php
/**
 * Public XML sitemap for Linker's original engineering toolkit PDFs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Storefront\PdfSitemap;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Engineering toolkit sitemap membership and freshness.
 *
 * @covers \Linker\Commerce\Storefront\PdfSitemap
 */
final class PdfSitemapTest extends TestCase {
	/** Each toolkit PDF supplies its canonical URL and modification date in registry order. */
	public function test_entries_list_the_twelve_toolkit_editions(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		$sitemap  = new PdfSitemap();
		$entries  = $sitemap->entries();
		$editions = ToolkitRegistry::pdfs();

		self::assertCount( 12, $entries );
		self::assertSame( array_column( $editions, 'url' ), array_column( $entries, 'loc' ) );
		$dates = array_column( $entries, 'lastmod' );
		self::assertSame( array_column( $editions, 'lastmod' ), $dates );
		foreach ( $entries as $entry ) {
			self::assertStringStartsWith( 'https://linker.test/downloads/engineering-toolkit/', $entry['loc'] );
			self::assertStringEndsWith( '.pdf', $entry['loc'] );
			self::assertStringNotContainsString( '/wp-content/uploads/', $entry['loc'] );
		}
		$latest = $sitemap->latest_lastmod();
		self::assertNotEmpty( $dates );
		self::assertNotSame( '', $latest );
		self::assertSame( max( $dates ), $latest );
	}

	/** The public sitemap serializes exactly the twelve toolkit URLs. */
	public function test_xml_publishes_only_toolkit_pdfs(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::passthruFunction( 'esc_xml' );
		$xml = ( new PdfSitemap() )->render_xml();
		$doc = simplexml_load_string( $xml );
		self::assertInstanceOf( \SimpleXMLElement::class, $doc );
		self::assertSame( 'urlset', $doc->getName() );
		$urls = $doc->children( 'http://www.sitemaps.org/schemas/sitemap/0.9' )->url;
		self::assertCount( 12, $urls );
		$locations = array();
		foreach ( $urls as $url ) {
			$locations[] = (string) $url->loc;
		}
		self::assertSame( array_column( ToolkitRegistry::pdfs(), 'url' ), $locations );
		self::assertStringNotContainsString( '/wp-content/uploads/', $xml );
	}
}
