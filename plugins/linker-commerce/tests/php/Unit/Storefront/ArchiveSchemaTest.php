<?php
/**
 * Tests for the catalogue's structured data.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\ArchiveSchema;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;
use WP_Term;

/**
 * Tests for ArchiveSchema: the blocks carry the page's own facts — the shop's
 * link and word, the category's name — and appear only on the catalogue.
 *
 * @covers \Linker\Commerce\Storefront\ArchiveSchema
 */
final class ArchiveSchemaTest extends TestCase {

	private const SHOP = 'https://de-linker.com/products/';

	/**
	 * JSON encoding is the real one; everything else the class touches is mocked per test.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'get_query_var' )->with( 'paged', 1 )->andReturn( 1 )->byDefault();
		WP_Mock::userFunction( 'pll_get_term' )->andReturn( false )->byDefault();
		WP_Mock::userFunction(
			'wp_json_encode',
			array( 'return' => static fn( $value, $flags = 0 ) => json_encode( $value, $flags ) )
		);
		WP_Mock::userFunction(
			'home_url',
			array( 'return' => 'https://de-linker.com/' )
		);
		WP_Mock::userFunction(
			'get_bloginfo',
			array( 'return' => 'Linker' )
		);
		WP_Mock::userFunction(
			'wc_get_page_permalink',
			array( 'return' => self::SHOP )
		);
		WP_Mock::userFunction( 'is_tax' )->with( 'product_brand' )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'is_tax' )->with( array( 'product_cat', 'product_brand' ) )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://de-linker.com/' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::passthruFunction( '__' );
		WP_Mock::passthruFunction( '_x' );
	}

	/**
	 * The hook the blocks are printed on.
	 */
	public function test_register_adds_the_blocks_to_the_head(): void {
		$schema = new ArchiveSchema();
		WP_Mock::expectActionAdded( 'wp_head', array( $schema, 'print_block' ) );

		$schema->register();

		$this->assertConditionsMet();
	}

	/**
	 * The shop archive: the collection node carries the shop's own link and
	 * word, and the site's name under isPartOf.
	 */
	public function test_the_shop_collection_mirrors_the_head(): void {
		$this->on_shop();
		$schema = new ArchiveSchema(
			static fn(): array => array(
				array(
					'name' => 'Example family',
					'url'  => self::SHOP . 'model/',
				),
			)
		);

		$data = $schema->collection();
		$this->assertSame( 'ItemList', $data['mainEntity']['@type'] );
		$this->assertSame( array( 1 ), array_column( $data['mainEntity']['itemListElement'], 'position' ) );
		$this->assertSame( self::SHOP . 'model/', $data['mainEntity']['itemListElement'][0]['url'] );

		$this->assertSame( 'https://schema.org', $data['@context'] );
		$this->assertSame( 'CollectionPage', $data['@type'] );
		$this->assertSame( 'Products', $data['name'] );
		$this->assertSame( self::SHOP, $data['url'] );
		$this->assertSame( 'Search products or filter by category and project requirements.', $data['description'] );
		$this->assertSame(
			array( '@id' => 'https://de-linker.com/#website' ),
			$data['isPartOf']
		);
		$this->assertConditionsMet();
	}

	/**
	 * The shop's breadcrumb: Home, then Products; the shop itself carries no
	 * third item.
	 */
	public function test_the_shop_breadcrumb_is_two_items(): void {
		$this->on_shop();
		$schema = new ArchiveSchema();

		$data = $schema->breadcrumb();

		$this->assertSame( 'BreadcrumbList', $data['@type'] );
		$this->assertSame(
			array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => 'Home',
					'item'     => 'https://de-linker.com/',
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => 'Products',
					'item'     => self::SHOP,
				),
			),
			$data['itemListElement']
		);
		$this->assertConditionsMet();
	}

	/** Public brand archives identify the manufacturer, with no schema for a withdrawn brand. */
	public function test_brand_schema_follows_index_and_public_products(): void {
		$term = new WP_Term(
			(object) array(
				'name'     => 'GoodWe',
				'slug'     => 'goodwe',
				'taxonomy' => 'product_brand',
			)
		);
		WP_Mock::userFunction( 'is_tax' )->with( 'product_brand' )->andReturn( true );
		WP_Mock::userFunction( 'have_posts' )->andReturn( true );
		WP_Mock::userFunction( 'seopress_titles_noindex_bypass' )->andReturn( '' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'get_term_link' )->with( $term )->andReturn( 'https://de-linker.com/brand/goodwe/' );
		$schema = new ArchiveSchema();
		$node   = $schema->collection();
		$this->assertSame(
			array(
				'@type' => 'Brand',
				'name'  => 'GoodWe',
			),
			$node['about']
		);
		$this->assertStringContainsString( 'GoodWe', $node['description'] );
		$this->assertSame( array( 'Home', 'Products', 'GoodWe' ), array_column( $schema->breadcrumb()['itemListElement'], 'name' ) );
	}

	/** Empty archive pages cannot contribute a manufacturer collection or trail. */
	public function test_empty_brand_schema_is_absent(): void {
		WP_Mock::userFunction( 'is_tax' )->with( 'product_brand' )->andReturn( true );
		WP_Mock::userFunction( 'have_posts' )->andReturn( false );
		$schema = new ArchiveSchema();
		$this->assertSame( array(), $schema->collection() );
		$this->assertSame( array(), $schema->breadcrumb() );
	}

	/**
	 * A category archive: the term's own name and link, as its H1 uses them,
	 * and the same breadcrumb with a third item.
	 */
	public function test_a_category_carries_the_terms_own_facts(): void {
		$term = new WP_Term(
			(object) array(
				'name'        => 'Wechselrichter',
				'taxonomy'    => 'product_cat',
				'description' => 'Hybrid &amp; storage',
				'slug'        => 'wechselrichter',
				'term_id'     => 31,
			)
		);
		$this->on_category( $term, 'https://de-linker.com/de/produkt-kategorie/wechselrichter/' );
		$schema = new ArchiveSchema();

		$data = $schema->collection();

		$this->assertSame( 'Wechselrichter', $data['name'] );
		$this->assertSame( 0, strpos( $data['description'], '45 active' ) );
		$this->assertSame( 'FAQPage', $schema->faq()['@type'] );
		$this->assertSame( 'https://de-linker.com/de/produkt-kategorie/wechselrichter/', $data['url'] );

		$items = $schema->breadcrumb()['itemListElement'];
		$this->assertCount( 3, $items );
		$this->assertSame( 'Wechselrichter', $items[2]['name'] );
		$this->assertSame( 'https://de-linker.com/de/produkt-kategorie/wechselrichter/', $items[2]['item'] );
		ob_start();
		$schema->print_block();
		$printed = (string) ob_get_clean();
		preg_match_all( '~<script type="application/ld\+json">(.*?)</script>~s', $printed, $matches );
		$nodes = array_map( static fn( $json ) => json_decode( $json, true ), $matches[1] );
		$this->assertSame( array( 'CollectionPage', 'BreadcrumbList', 'FAQPage' ), array_column( $nodes, '@type' ) );
		$this->assertStringNotContainsString( '"ProductGroup"', $printed );
		$this->assertConditionsMet();
	}

	/** A paginated collection describes only the cards on its current page. */
	public function test_page_two_uses_its_own_identity_and_has_no_first_page_faq(): void {
		$term = new WP_Term(
			(object) array(
				'taxonomy' => 'product_cat',
				'slug'     => 'inverters',
				'name'     => 'Inverters',
			)
		);
		$url  = 'https://de-linker.com/product-category/inverters/page/2/';
		$this->on_category( $term, 'https://de-linker.com/product-category/inverters/' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'paged', 1 )->andReturn( 2 );
		$schema = new ArchiveSchema(
			static fn(): array => array(
				array(
					'name' => 'Second page family',
					'url'  => self::SHOP . 'model-2/',
				),
			)
		);
		$page   = $schema->collection();
		$this->assertSame( $url, $page['url'] );
		$this->assertSame( $url . '#itemlist', $page['mainEntity']['@id'] );
		$this->assertSame( 'Second page family', $page['mainEntity']['itemListElement'][0]['name'] );
		$this->assertSame( array(), $schema->faq() );
	}

	/**
	 * An indexable blog category carries the same two archive blocks, with the
	 * language's home and blog index in the breadcrumb.
	 */
	public function test_an_indexable_blog_category_carries_its_own_archive_schema(): void {
		$term = new WP_Term(
			(object) array(
				'name'     => 'Überwachung &amp; Energiemanagement',
				'taxonomy' => 'category',
				'slug'     => 'ueberwachung-energiemanagement',
				'term_id'  => 44,
			)
		);
		$blog = new WP_Post(
			(object) array(
				'ID'         => 6915,
				'post_type'  => 'page',
				'post_title' => 'Blog',
			)
		);
		$this->on_blog_category( $term, 'https://de-linker.com/de/kategorie/ueberwachung-energiemanagement/' );
		WP_Mock::userFunction( 'seopress_titles_noindex_bypass', array( 'return' => '' ) );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction( 'pll_home_url', array( 'return' => 'https://de-linker.com/de/' ) );
		WP_Mock::userFunction( 'get_option' )->with( 'page_for_posts' )->andReturn( 14 );
		WP_Mock::userFunction( 'pll_get_post' )->with( 14, 'de' )->andReturn( 6915 );
		WP_Mock::userFunction( 'get_the_title' )->with( 6915 )->andReturn( $blog->post_title );
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( 6915 ),
				'return' => 'https://de-linker.com/de/blog/',
			)
		);

		$schema = new ArchiveSchema();
		$page   = $schema->blog_category_collection();
		$crumbs = $schema->blog_category_breadcrumb()['itemListElement'];

		$this->assertSame( 'CollectionPage', $page['@type'] );
		$this->assertSame( 'Überwachung & Energiemanagement', $page['name'] );
		$this->assertSame( 'https://de-linker.com/de/kategorie/ueberwachung-energiemanagement/', $page['url'] );
		$this->assertSame( 'https://de-linker.com/de/#website', $page['isPartOf']['@id'] );
		$this->assertSame( 'https://de-linker.com/#organization', $page['publisher']['@id'] );
		$this->assertSame(
			array(
				'https://de-linker.com/de/',
				'https://de-linker.com/de/blog/',
				'https://de-linker.com/de/kategorie/ueberwachung-energiemanagement/',
			),
			array_column( $crumbs, 'item' )
		);
		$this->assertSame( array( 1, 2, 3 ), array_column( $crumbs, 'position' ) );
		$this->assertConditionsMet();
	}

	/**
	 * The audit's raw "no JSON-LD" result is not a defect for a noindexed
	 * archive: that pair is deliberately outside the sitemap.
	 */
	public function test_a_noindexed_blog_category_gets_no_archive_schema(): void {
		$term = new WP_Term(
			(object) array(
				'name'     => 'System design',
				'taxonomy' => 'category',
				'slug'     => 'system-design',
				'term_id'  => 301,
			)
		);
		$this->on_blog_category( $term, 'https://de-linker.com/category/system-design/' );
		WP_Mock::userFunction( 'seopress_titles_noindex_bypass', array( 'return' => 'yes' ) );

		$schema = new ArchiveSchema();

		$this->assertSame( array(), $schema->blog_category_collection() );
		$this->assertSame( array(), $schema->blog_category_breadcrumb() );
		ob_start();
		$schema->print_blog_category_block();
		$this->assertSame( '', (string) ob_get_clean() );
		$this->assertConditionsMet();
	}

	/**
	 * Anywhere else — a product page, a blog post — the blocks print nothing.
	 */
	public function test_other_pages_carry_no_blocks(): void {
		WP_Mock::userFunction( 'is_product_category', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_post_type_archive', array( 'return' => false ) );
		$schema = new ArchiveSchema();

		ob_start();
		$schema->print_block();
		$printed = (string) ob_get_clean();

		$this->assertSame( '', $printed );
		$this->assertSame( array(), $schema->collection() );
		$this->assertSame( array(), $schema->breadcrumb() );
		$this->assertConditionsMet();
	}

	/**
	 * A `<` in a term's name must not end the script element.
	 */
	public function test_a_name_with_a_angle_bracket_is_escaped(): void {
		$term = new WP_Term(
			(object) array(
				'name'        => 'Wechselrichter <3',
				'taxonomy'    => 'product_cat',
				'description' => 'Hybrid &amp; storage',
			)
		);
		$this->on_category( $term, 'https://de-linker.com/de/produkt-kategorie/wechselrichter/' );
		$schema = new ArchiveSchema();

		$json = $schema->encoded( $schema->collection() );

		$this->assertStringNotContainsString( '<', $json );
		$this->assertStringContainsString( 'Wechselrichter \u003C3', $json );
		$this->assertConditionsMet();
	}

	/**
	 * The request is the product archive.
	 */
	private function on_shop(): void {
		WP_Mock::userFunction( 'is_product_category', array( 'return' => false ) );
		WP_Mock::userFunction(
			'is_post_type_archive',
			array( 'return' => static fn( string $type ): bool => 'product' === $type )
		);
	}

	/**
	 * The request is a product-category archive.
	 *
	 * @param WP_Term $term The queried term.
	 * @param string  $link Its permalink.
	 */
	private function on_category( WP_Term $term, string $link ): void {
		WP_Mock::userFunction( 'is_product_category', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $term ) );
		WP_Mock::userFunction( 'get_term_link', array( 'return' => $link ) );
	}

	/**
	 * The request is a WordPress blog-category archive.
	 *
	 * @param WP_Term $term The queried category.
	 * @param string  $link Its permalink.
	 */
	private function on_blog_category( WP_Term $term, string $link ): void {
		WP_Mock::userFunction( 'is_product_category', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_category', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $term ) );
		WP_Mock::userFunction( 'get_term_link', array( 'return' => $link ) );
	}
}
