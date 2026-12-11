<?php
/**
 * Tests for the German URL segments.
 *
 * @package Linker\I18n
 */

declare( strict_types = 1 );

namespace Linker\I18n\Tests\Unit;

use Linker\I18n\Languages;
use Linker\I18n\GermanRoutes;
use Linker\I18n\GermanUrlMigration;
use Linker\I18n\UrlSegments;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for UrlSegments.
 *
 * @covers \Linker\I18n\UrlSegments
 * @covers \Linker\I18n\Languages
 */
final class UrlSegmentsTest extends TestCase {

	/**
	 * The segments, with WooCommerce's default bases and the shop page at /products/.
	 */
	private function segments(): UrlSegments {
		PolylangDouble::mock();
		WP_Mock::userFunction(
			'wc_get_permalink_structure',
			array(
				'return' => array(
					'product_rewrite_slug'  => '/product',
					'category_rewrite_slug' => 'product-category',
				),
			)
		);
		WP_Mock::userFunction(
			'get_option',
			array(
				'args'   => array( 'woocommerce_shop_page_id' ),
				'return' => '15',
			)
		);
		WP_Mock::userFunction(
			'get_page_uri',
			array(
				'args'   => array( 15 ),
				'return' => 'products',
			)
		);
		return new UrlSegments( new Languages() );
	}

	/**
	 * German links get the German segments, English links made from German
	 * ones the English segments back; anything else is left alone.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function provide_links(): array {
		$home = PolylangDouble::HOME;
		return array(
			'German product'           => array( $home . 'de/product/goodwe-gw60k-sts-g10/', $home . 'de/produkt/goodwe-gw60k-sts-g10/' ),
			'German category path'     => array( $home . 'de/product-category/zubehoer/notstrom/', $home . 'de/produkt-kategorie/zubehoer/notstrom/' ),
			'German brand'             => array( $home . 'de/brand/goodwe/', $home . 'de/marke/goodwe/' ),
			'English brand'            => array( $home . 'marke/goodwe/', $home . 'brand/goodwe/' ),
			'German shop'              => array( $home . 'de/products/', $home . 'de/produkte/' ),
			'German shop, page 2'      => array( $home . 'de/products/page/2/', $home . 'de/produkte/page/2/' ),
			'German page untouched'    => array( $home . 'de/ueber-uns/', $home . 'de/ueber-uns/' ),
			'English made from German' => array( $home . 'produkte/', $home . 'products/' ),
			'English product kept'     => array( $home . 'product/x/', $home . 'product/x/' ),
			'not product-category'     => array( $home . 'de/products-old/', $home . 'de/products-old/' ),
			'other site'               => array( 'https://example.org/de/product/x/', 'https://example.org/de/product/x/' ),
		);
	}

	/**
	 * A link in its language's segments.
	 *
	 * @dataProvider provide_links
	 *
	 * @param string $link     Link.
	 * @param string $expected Expected link.
	 */
	public function test_link( string $link, string $expected ): void {
		$this->assertSame( $expected, $this->segments()->link( $link ) );
	}

	/** Legacy German manufacturer requests redirect directly to their native archive. */
	public function test_legacy_brand_paths(): void {
		PolylangDouble::mock();
		WP_Mock::userFunction( 'get_option', array( 'return' => static fn( string $key ): int => GermanUrlMigration::ACTIVE === $key ? 1 : 0 ) );
		WP_Mock::userFunction( 'untrailingslashit', array( 'return' => static fn( string $url ): string => rtrim( $url, '/' ) ) );
		$routes = new GermanRoutes();
		foreach ( array( 'goodwe', 'ecoflow' ) as $slug ) {
			self::assertSame( PolylangDouble::HOME . 'de/marke/' . $slug . '/', $routes->endpoint_history( '/de/brand/' . $slug . '/' ) );
			self::assertNull( $routes->endpoint_history( '/de/marke/' . $slug . '/' ) );
		}
	}

	/**
	 * The German rules come first and send the German segments to the
	 * product, category and shop queries in German.
	 */
	public function test_rules_come_first(): void {
		$rules = $this->segments()->rules( array( '(.?.+?)(?:/([0-9]+))?/?$' => 'index.php?pagename=$matches[1]' ) );

		foreach ( array(
			'de/produkt/model/'                   => 'product=model',
			'de/produkt/model/feed/'              => 'product=model&feed=feed',
			'de/produkt-kategorie/a/b/'           => 'product_cat=a/b',
			'de/produkt-kategorie/a/b/feed/atom/' => 'product_cat=a/b&feed=atom',
			'de/produkt-kategorie/a/b/seite/2/'   => 'product_cat=a/b&paged=2',
			'de/produkt-kategorie/a/page/2/'      => 'product_cat=a&paged=2',
			'de/marke/goodwe/'                    => 'product_brand=goodwe',
			'de/marke/goodwe/feed/'               => 'product_brand=goodwe&feed=feed',
			'de/marke/goodwe/seite/3/'            => 'product_brand=goodwe&paged=3',
			'de/marke/goodwe/page/3/'             => 'product_brand=goodwe&paged=3',
			'de/produkte/'                        => 'post_type=product',
			'de/produkte/feed/'                   => 'post_type=product&feed=feed',
			'de/produkte/feed/atom/'              => 'post_type=product&feed=atom',
			'de/produkte/seite/2/'                => 'post_type=product&paged=2',
			'de/produkte/page/2/'                 => 'post_type=product&paged=2',
		) as $path => $query ) {
			$this->assertSame( 'index.php?' . $query . '&lang=de', $this->first_matching_rule( $rules, $path ), $path );
		}
	}

	/** The journal's German term Feed wins over the generic term rule. */
	public function test_journal_category_feed_routes(): void {
		WP_Mock::userFunction( 'get_option' )->with( GermanUrlMigration::ACTIVE )->andReturn( true );
		$query = \Mockery::mock();
		$query->allows( 'get_query_vars' )->andReturn( array() );
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'query' => $query ) );
		$rules = ( new GermanRoutes() )->rules( array() );
		self::assertSame( 'index.php?category_name=technical-guides&feed=feed&lang=de', $this->first_matching_rule( $rules, 'de/kategorie/technical-guides/feed/' ) );
		self::assertSame( 'index.php?category_name=a/b&feed=atom&lang=de', $this->first_matching_rule( $rules, 'de/kategorie/a/b/feed/atom/' ) );
	}

	/**
	 * Resolve a path using WordPress's first matching persisted rule.
	 *
	 * @param array<string,string> $rules Ordered rewrite rules.
	 * @param string               $path Requested path.
	 */
	private function first_matching_rule( array $rules, string $path ): string {
		foreach ( $rules as $pattern => $target ) {
			if ( preg_match( '#^' . $pattern . '#', $path, $matches ) ) {
				foreach ( $matches as $index => $match ) {
					$target = str_replace( '$matches[' . $index . ']', $match, $target );
				}
				return $target;
			}
		}
		return '';
	}

	/**
	 * Polylang writes no /de/ version of the English product, category and shop rules.
	 */
	public function test_polylang_rules(): void {
		$segments = new UrlSegments( new Languages() );

		$this->assertFalse( $segments->polylang_rule( true, array(), 'product', false ) );
		$this->assertFalse( $segments->polylang_rule( true, array(), 'product_cat', false ) );
		$this->assertFalse( $segments->polylang_rule( true, array(), 'product_brand', false ) );
		$this->assertFalse( $segments->polylang_rule( true, array(), 'rewrite_rules_array', 'product' ) );
		$this->assertTrue( $segments->polylang_rule( true, array(), 'page', false ) );
		$this->assertTrue( $segments->polylang_rule( true, array(), 'rewrite_rules_array', 'post' ) );
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions.json_encode_json_encode -- wp_json_encode is mocked; real JSON serialization must bind the declaration to the hash.

	/**
	 * The rewrite cache is written again only when the German rules changed.
	 */
	public function test_refresh_flushes_once(): void {
		$segments    = $this->segments();
		$rules       = $segments->rules( array() );
		$declaration = array(
			'german'          => $rules,
			'shared_archives' => array( 'product_brand', 'pa_brand', 'pa_series' ),
		);
		$fingerprint = md5( (string) json_encode( $declaration ) );
		$this->assertNotSame( md5( (string) json_encode( $rules ) ), $fingerprint );
		WP_Mock::userFunction(
			'wp_json_encode',
			array(
				'args'   => array( $declaration ),
				'return' => static fn( $value ) => json_encode( $value ),
			)
		);
		WP_Mock::userFunction(
			'get_option',
			array(
				'args'   => array( 'linker_i18n_rewrite_fingerprint' ),
				'return' => md5( (string) json_encode( $rules ) ),
			)
		);
		WP_Mock::userFunction(
			'flush_rewrite_rules',
			array(
				'times' => 1,
				'args'  => array( false ),
			)
		);
		WP_Mock::userFunction(
			'update_option',
			array(
				'times' => 1,
				'args'  => array( 'linker_i18n_rewrite_fingerprint', $fingerprint, false ),
			)
		);

		$segments->refresh();

		$this->assertConditionsMet();
	}

	/**
	 * A warm fingerprint must not flush or rewrite its own option on every request.
	 */
	public function test_unchanged_native_archive_declaration_does_not_flush(): void {
		$segments    = $this->segments();
		$declaration = array(
			'german'          => $segments->rules( array() ),
			'shared_archives' => array( 'product_brand', 'pa_brand', 'pa_series' ),
		);
		WP_Mock::userFunction(
			'wp_json_encode',
			array(
				'args'   => array( $declaration ),
				'return' => static fn( $value ) => json_encode( $value ),
			)
		);
		WP_Mock::userFunction(
			'get_option',
			array(
				'args'   => array( 'linker_i18n_rewrite_fingerprint' ),
				'return' => md5( (string) json_encode( $declaration ) ),
			)
		);
		WP_Mock::userFunction( 'flush_rewrite_rules', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'update_option', array( 'times' => 0 ) );

		$segments->refresh();

		$this->assertConditionsMet();
	}

	// phpcs:enable WordPress.WP.AlternativeFunctions.json_encode_json_encode
}
