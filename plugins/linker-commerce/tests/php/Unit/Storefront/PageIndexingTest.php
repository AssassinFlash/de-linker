<?php
/**
 * Commerce sitemap and indexing contracts.
 *
 * @package Linker\Commerce
 */

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Storefront\PageIndexing;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_Post;

/**
 * Exercise the native page assignments in both languages.
 *
 * @covers \Linker\Commerce\Storefront\PageIndexing
 */
final class PageIndexingTest extends TestCase {


	/**
	 * Regular requests default to the first page of results.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'get_query_var' )->andReturn( '' )->byDefault();
	}

	/**
	 * Both pagination query variables and both published languages are supported.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState  disabled
	 * @dataProvider         paged_descriptions
	 * @param                string $lang   Language slug.
	 * @param                string $key    Native query variable.
	 * @param                string $suffix Localized pagination.
	 */
	public function test_paged_description( string $lang, string $key, string $suffix ): void {
		WP_Mock::userFunction( 'get_query_var' )->andReturnUsing( static fn( $name ) => $key === $name ? 3 : 0 );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'is_home' )->andReturn( 'en' === $lang );
		WP_Mock::userFunction( 'is_archive' )->andReturn( true );
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( 'de' === $lang );

		$policy = new PageIndexing();
		$this->assertSame( 'Geräteserien' . $suffix, $policy->description( 'Geräteserien' ) );
		$description = $policy->description( str_repeat( 'Geräteserien ', 18 ) );
		$this->assertLessThanOrEqual( 160, mb_strlen( $description ) );
		$this->assertStringEndsWith( 'Geräteserien…' . $suffix, $description );
	}

	/**
	 * Localized archive cases.
	 *
	 * @return array<string,array{string,string,string}>
	 */
	public function paged_descriptions(): array {
		return array(
			'journal'   => array( 'en', 'paged', ' (Page 3)' ),
			'equipment' => array( 'de', 'page', ' (Seite 3)' ),
		);
	}

	/**
	 * A mixed-language sitemap and both PDP heads use the localized published lead.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState  disabled
	 */
	public function test_canonical_models_and_variant_discovery(): void {
		$skus = array(
			11 => 'DLK-GOODWE-GW75KETG10',
			12 => 'DLK-GOODWE-GW100KETG10',
			13 => 'DLK-GOODWE-GW30KSTSG10',
			14 => 'CABLE',
		);
		$urls = array(
			12 => 'https://linker.test/product/goodwe-gw100k-et-g10/',
			13 => 'https://linker.test/product/goodwe-gw30k-sts-g10/',
			22 => 'https://linker.test/de/produkt/goodwe-gw100k-et-g10/',
			23 => 'https://linker.test/de/produkt/goodwe-gw30k-sts-g10/',
		);
		$ids  = array( 11, 21, 12, 22, 13, 23, 14, 24 );
		WP_Mock::userFunction( 'has_filter' )->andReturn( true );
		foreach ( $ids as $id ) {
			$responder = WP_Mock::onFilter( 'linker_commerce_facts_product_id' )->with( $id );
			self::assertInstanceOf( \WP_Mock\Filter_Responder::class, $responder );
			$responder->reply( $id > 20 ? $id - 10 : $id );
		}
		WP_Mock::userFunction( 'get_posts' )->andReturn( $ids );
		WP_Mock::userFunction( '_prime_post_caches' );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturnUsing( static fn( int $id ) => $id > 20 ? 'de' : 'en' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ) => '_sku' === $key ? $skus[ $id ] : ( 14 === $id ? 'reference_cable' : '' )
		);
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'GoodWe GW30K-STS-G10' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( new WP_Post( (object) array( 'post_type' => 'product' ) ) );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'is_tax' )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ) => $urls[ $id ] );
		WP_Mock::passthruFunction( 'esc_url' );
		$policy = new PageIndexing();
		$links  = array(
			'en' => $urls[12],
			'de' => $urls[22],
		);
		foreach ( $ids as $id ) {
			$post = new WP_Post(
				(object) array(
					'ID'        => $id,
					'post_type' => 'product',
				)
			);
			$row  = array( 'loc' => '/product/' . $id . '/' );
			self::assertSame( in_array( $id, array( 12, 22, 13, 23 ), true ) ? $row : null, $policy->sitemap( $row, $post ) );
		}
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturnUsing(
			static function () use ( &$id ): int {
				return $id;
			}
		);
		foreach ( array(
			11 => 12,
			21 => 22,
			12 => 12,
			23 => 23,
		) as $id => $lead ) {
			self::assertSame( $id === $lead ? 'native' : '<link rel="canonical" href="' . $urls[ $lead ] . '">', $policy->canonical_tag( 'native' ) );
			self::assertSame( $id === $lead ? 'native' : '<meta property="og:url" content="' . $urls[ $lead ] . '">', $policy->product_og_url( 'native' ) );
			$canonical_links = 23 === $id ? array(
				'en' => $urls[13],
				'de' => $urls[23],
			) : $links;
			self::assertSame( $id === $lead ? $canonical_links : array(), $policy->alternates( $links ) );
			self::assertSame( array( 'index', 'follow' ), $policy->robots( array( 'index', 'follow' ) ) );
		}
	}

	/**
	 * Authored descriptions take precedence over the translated comparison summary.
	 */
	public function test_comparison_fills_only_an_empty_description(): void {
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'is_page', array( 'return' => true ) );
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		$indexing = new PageIndexing();
		$this->assertSame( 'Manual introduction', $indexing->description( 'Manual introduction' ) );
		$this->assertStringStartsWith( 'Compare hybrid inverters', $indexing->description( '' ) );
	}

	/**
	 * Both languages use the source page assignment.
	 *
	 * @dataProvider page_roles
	 * @param        int  $source        Source page ID.
	 * @param        bool $transactional Transaction page.
	 * @param        bool $listed        Page sitemap membership.
	 */
	public function test_translated_page_role( int $source, bool $transactional, bool $listed ): void {
		$page = new WP_Post(
			(object) array(
				'ID'        => 70,
				'post_type' => 'page',
			)
		);
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $page ) );
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 70, 'en' ),
				'return' => $source,
			)
		);
		WP_Mock::userFunction( 'is_tax', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( false );
		$options = array(
			'woocommerce_cart_page_id'      => 10,
			'woocommerce_myaccount_page_id' => 11,
			'woocommerce_checkout_page_id'  => 12,
			'page_for_posts'                => 13,
			'woocommerce_shop_page_id'      => 14,
		);
		WP_Mock::userFunction( 'get_option', array( 'return' => static fn( $key ) => $options[ $key ] ) );
		$index = new PageIndexing();
		$this->assertSame( $transactional ? '1' : '', $index->noindex( '' ) );
		$this->assertSame( $transactional ? array( 'noindex', 'follow' ) : array( 'index' ), $index->robots( array( 'index' ) ) );
		$this->assertSame( $transactional ? array() : array( 'de' => '/' ), $index->alternates( array( 'de' => '/' ) ) );
		$this->assertSame( ! $transactional, $index->canonical( true ) );
		$this->assertSame( $transactional ? array( 'X-Robots-Tag' => 'noindex, follow' ) : array(), $index->headers( array() ) );
		$this->assertSame( $listed ? 'url' : null, $index->sitemap( 'url', $page ) );
	}

	/**
	 * Verify HTTP and head policies together for discovery surfaces.
	 *
	 * @dataProvider discovery_urls
	 * @param        string $path        Localized path.
	 * @param        string $query       Query string.
	 * @param        bool   $selected    Selection or filter present.
	 * @param        bool   $empty_brand Brand with no matching published products.
	 */
	public function test_discovery_policy( string $path, string $query, bool $selected, bool $empty_brand = false ): void {
		$shop    = in_array( $path, array( '/products/', '/de/produkte/' ), true );
		$brand   = str_starts_with( $path, '/brand/' ) || str_starts_with( $path, '/de/marke/' );
		$term    = $brand || str_starts_with( $path, '/product-category/' );
		$contact = in_array( $path, array( '/contact/', '/de/kontakt/' ), true );
		$compare = ! $shop && ! $term && ! $contact;
		$post    = new WP_Post(
			(object) array(
				'ID'        => 71,
				'post_type' => 'page',
			)
		);
		$url     = 'https://de-linker.test' . $path;
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( false );
		WP_Mock::userFunction( 'is_main_query', array( 'return' => true ) );
		WP_Mock::userFunction( 'is_404', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_tax', array( 'return' => $brand ) );
		WP_Mock::userFunction( 'is_product_taxonomy', array( 'return' => $term ) );
		WP_Mock::userFunction( 'is_shop', array( 'return' => $shop ) );
		WP_Mock::userFunction( 'have_posts', array( 'return' => ! $empty_brand ) );
		WP_Mock::userFunction( 'is_page', array( 'return' => static fn( $slug = '' ) => '' === $slug ? $contact : '/compare-products/' === $path ) );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'contact' )->andReturn( new WP_Post( (object) array( 'ID' => '/contact/' === $path ? 71 : 70 ) ) );
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $term ? new \WP_Term( (object) array( 'term_id' => 11 ) ) : $post ) );
		WP_Mock::userFunction( 'get_option', array( 'return' => 0 ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => static fn( $id, $lang ) => 'de' === $lang ? 71 : 70 ) );
		WP_Mock::userFunction(
			'get_post',
			array(
				'return' => new WP_Post(
					(object) array(
						'post_name' => $compare ? 'compare-products' : 'products',
						'post_type' => 'page',
					)
				),
			)
		);
		WP_Mock::userFunction( 'get_queried_object_id', array( 'return' => 71 ) );
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( 71 ),
				'return' => $url,
			)
		);
		WP_Mock::userFunction(
			'wc_get_page_permalink',
			array(
				'args'   => array( 'shop' ),
				'return' => $url,
			)
		);
		WP_Mock::userFunction( 'get_term_link', array( 'return' => $url ) );
		WP_Mock::userFunction( 'esc_url', array( 'return_arg' => 0 ) );

		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore request fixture.
		parse_str( $query, $params );
		$_GET = $params;
		try {
			$policy   = new PageIndexing();
			$excluded = $selected || $empty_brand;
			$this->assertSame( $excluded ? '1' : '', $policy->noindex( '' ) );
			$this->assertSame( $excluded ? array( 'noindex', 'follow' ) : array( 'index', 'nofollow' ), $policy->robots( array( 'index', 'nofollow' ) ) );
			$this->assertSame( $excluded ? array( 'X-Robots-Tag' => 'noindex, follow' ) : array(), $policy->headers( array() ) );
			$this->assertSame( $excluded ? array() : array( 'de' => '/' ), $policy->alternates( array( 'de' => '/' ) ) );
			$handoff = $selected && $contact;
			$this->assertSame( $handoff, $policy->canonical( false ) );
			$this->assertSame( ! $selected || $handoff, $policy->canonical( true ) );
			$canonical = $handoff ? '<link rel="canonical" href="' . $url . '">' : ( $selected ? '' : 'native' );
			$this->assertSame( $canonical, $policy->canonical_tag( 'native' ) );
		} finally {
			$_GET = $before;
		}
	}

	/**
	 * Selected and clean shop, taxonomy and comparison pages.
	 *
	 * @return array<int,array{string,string,bool,3?:bool}>
	 */
	public static function discovery_urls(): array {
		return array(
			array( '/contact/', '', false ),
			array( '/de/kontakt/', '', false ),
			array( '/contact/', 'intent=product', true ),
			array( '/de/kontakt/', 'sku=X', true ),
			array( '/contact/', 'utm_source=journal', false ),
			array( '/de/marke/ecoflow/', '', false, true ),
			array( '/products/', '', false ),
			array( '/products/', 'product-page=2', false ),
			array( '/products/', 'brand=goodwe', true ),
			array( '/products/', 'orderby=price', true ),
			array( '/products/', 'filter_brand=goodwe', true ),
			array( '/products/', 'query_type_brand=and', true ),
			array( '/de/produkte/', 'product-page=2&orderby=price', true ),
			array( '/de/produkte/', 'product-page=2&brand=goodwe', true ),
			array( '/de/produkte/', 'marke=goodwe', true ),
			array( '/de/produkte/', 'stromart=3', true ),
			array( '/de/produkte/', 'leistung=high', true ),
			array( '/product-category/inverters/', 'kw_min=10&sort=power-desc', true ),
			array( '/compare-products/', '', false ),
			array( '/compare-products/', 'ids=6507,6508', true ),
			array( '/compare-products/', 'capped=', true ),
			array( '/de/produkte-vergleichen/', 'ids=6507,6508', true ),
			array( '/brand/ecoflow/', '', false, true ),
			array( '/brand/goodwe/', '', false ),
		);
	}

	/**
	 * Provide the sitemap and index contracts for each native page role.
	 *
	 * @return array<string,array{int,bool,bool}>
	 */
	public static function page_roles(): array {
		return array(
			'cart'    => array( 10, true, false ),
			'account' => array( 11, true, false ),
			'inquiry' => array( 12, true, false ),
			'blog'    => array( 13, false, false ),
			'shop'    => array( 14, false, false ),
			'content' => array( 15, false, true ),
		);
	}
	/**
	 * Active brand titles use the equipment name in document and social metadata.
	 */
	public function test_active_brand_titles(): void {
		$term = new \WP_Term(
			(object) array(
				'taxonomy' => 'product_brand',
				'slug'     => 'goodwe',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'is_tax' )->andReturn( true );
		WP_Mock::userFunction( 'is_main_query' )->andReturn( true );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'have_posts' )->andReturn( true );
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Linker' );
		$policy = new PageIndexing();
		$this->assertSame( 'GoodWe Hybrid Inverters & Storage Systems | Linker', $policy->brand_title( 'GoodWe' ) );
		$doc = new \DOMDocument();
		$doc->loadHTML( $policy->brand_social_title( '<meta property="og:title" content="GoodWe">' ) );
		$meta = $doc->getElementsByTagName( 'meta' )->item( 0 );
		$this->assertInstanceOf( \DOMElement::class, $meta );
		$this->assertSame( 'GoodWe Hybrid Inverters & Storage Systems | Linker', $meta->getAttribute( 'content' ) );
	}

	/**
	 * Localized category titles follow the hub and leave other terms alone.
	 */
	public function test_curated_category_titles(): void {
		$term = new \WP_Term( (object) array( 'taxonomy' => 'product_cat' ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'pll_get_term' )->andReturn( false );
		WP_Mock::userFunction( 'pll_current_language', array( 'return_in_order' => array( 'en', 'de', 'en', 'de' ) ) );
		$indexing = new PageIndexing();
		foreach ( array(
			'inverters'      => '3–125 kW Hybrid & String Solar Inverters | Linker',
			'wechselrichter' => 'Solar-Hybrid- & Stringwechselrichter | Linker',
			'home-storage'   => 'LFP Home Battery Storage Systems & Solutions | Linker',
			'heimspeicher'   => 'Hochvolt-Heimspeicher & LFP-Speicherlösungen | Linker',
			'unlisted'       => 'Existing',
		) as $slug => $expected ) {
			$term->slug = $slug;
			$this->assertSame( $expected, $indexing->brand_title( 'Existing' ) );
		}
	}

	/**
	 * Paginated blog categories name the page once in both languages.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState  disabled
	 * @dataProvider         paged_category_titles
	 * @param                bool   $german   German request.
	 * @param                int    $page     Archive page number.
	 * @param                string $existing Current document title.
	 * @param                string $expected Expected document title.
	 */
	public function test_paged_category_title( bool $german, int $page, string $existing, string $expected ): void {
		$term = new \WP_Term(
			(object) array(
				'taxonomy' => 'category',
				'slug'     => 'monitoring-energy-management',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'get_query_var' )->andReturnUsing( static fn( $name ) => 'paged' === $name ? $page : 0 );
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturn( $german );
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Linker' );
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		$this->assertSame( $expected, ( new PageIndexing() )->brand_title( $existing ) );
	}

	/**
	 * Category pagination cases.
	 *
	 * @return array<string,array{bool,int,string,string}>
	 */
	public static function paged_category_titles(): array {
		return array(
			'first English page'  => array( false, 1, 'Monitoring & Energy Management | Linker', 'Monitoring & Energy Management | Linker' ),
			'second English page' => array( false, 2, 'Monitoring & Energy Management | Linker', 'Monitoring & Energy Management – Page 2 | Linker' ),
			'second German page'  => array( true, 2, 'Überwachung & Energiemanagement | Linker', 'Überwachung & Energiemanagement – Seite 2 | Linker' ),
			'existing suffix'     => array( false, 2, 'Monitoring & Energy Management – Page 2 | Linker', 'Monitoring & Energy Management – Page 2 | Linker' ),
		);
	}

	/**
	 * SEOPress supplies the complete paginated title, including encoded entities.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState  disabled
	 */
	public function test_paged_social_title(): void {
		$term = new \WP_Term(
			(object) array(
				'taxonomy' => 'product_cat',
				'slug'     => 'inverters',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'seopress_titles_the_title' )->andReturn( '3–125 kW Hybrid &amp; String Solar Inverters – Page 2 | Linker' );
		$tag = ( new PageIndexing() )->brand_social_title( '<meta property="og:title" content="Existing">' );
		$doc = new \DOMDocument();
		$doc->loadHTML( '<meta charset="utf-8">' . $tag );
		$meta = $doc->getElementsByTagName( 'meta' )->item( 1 );
		$this->assertInstanceOf( \DOMElement::class, $meta );
		$this->assertSame( '3–125 kW Hybrid & String Solar Inverters – Page 2 | Linker', $meta->getAttribute( 'content' ) );
	}

	/**
	 * The country guide's current edition controls both metadata representations.
	 */
	public function test_country_guide_summary_replaces_stored_search_and_social_values(): void {
		$guide = ComplianceHubs::definitions()['de-at-ch-dk-compliance-boundaries']['de'];
		$post  = new WP_Post(
			(object) array(
				'post_type'    => 'page',
				'post_name'    => $guide['slug'],
				'post_content' => $guide['content'],
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_post' )->with( 99 )->andReturn( $post );
		$policy = new PageIndexing();
		$this->assertSame( $guide['seo_desc'], $policy->description( 'Stored summary' ) );
		$this->assertSame( $guide['seo_desc'], $policy->guide_social_description( 'Stored summary' ) );
		$doc = new \DOMDocument();
		$doc->loadHTML( '<meta charset="utf-8">' . $policy->guide_social_description( '<meta name="twitter:description" content="Stored summary">' ) );
		$tag = $doc->getElementsByTagName( 'meta' )->item( 1 );
		$this->assertInstanceOf( \DOMElement::class, $tag );
		$this->assertSame( 'twitter:description', $tag->getAttribute( 'name' ) );
		$this->assertSame( $guide['seo_desc'], $tag->getAttribute( 'content' ) );
		$this->assertSame( $guide['title'], $policy->guide_title( 'DE / AT / CH / DK Netzregeln', 99 ) );
		$post->post_content = 'A different page.';
		$this->assertNull( PageIndexing::guide_copy( $post ) );
		$this->assertSame( 'DE / AT / CH / DK Termine', $policy->guide_title( 'DE / AT / CH / DK Termine', 99 ) );
	}

	/**
	 * Published hub copy also replaces a non-empty SEOPress category description.
	 */
	public function test_category_description_uses_the_hub_only_for_a_curated_term(): void {
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		$term = new \WP_Term(
			(object) array(
				'taxonomy' => 'product_cat',
				'slug'     => 'commercial-storage',
				'term_id'  => 51,
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'pll_get_term' )->andReturn( false );
		$indexing = new PageIndexing();
		$this->assertSame( '17 commercial battery cabinets and all-in-one C&I storage systems from GoodWe, SAJ, and Pylontech (51.5–261.25 kWh) for peak shaving, PV, and backup.', $indexing->description( 'Existing commercial category summary.' ) );
		$term->slug = 'unlisted-term';
		$this->assertSame( 'Existing category summary.', $indexing->description( 'Existing category summary.' ) );
	}

	/**
	 * Only brands that have products on this archive get a discovery description.
	 */
	public function test_brand_description_uses_the_visible_manufacturer(): void {
		WP_Mock::userFunction( 'pll_get_term' )->andReturn( false );
		$term = new \WP_Term(
			(object) array(
				'taxonomy' => 'product_brand',
				'name'     => 'Test &amp; Co.',
			)
		);
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $term ) );
		WP_Mock::userFunction( 'is_page', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_tax', array( 'return' => true ) );
		WP_Mock::userFunction( 'is_main_query', array( 'return' => true ) );
		WP_Mock::userFunction( 'is_404', array( 'return' => false ) );
		WP_Mock::userFunction( 'have_posts' )->andReturn( true, false );
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_strip_all_tags', array( 'return_arg' => 0 ) );
		$indexing = new PageIndexing();
		$this->assertStringContainsString( 'Test & Co.', $indexing->description( '' ) );
		$this->assertSame( '', $indexing->description( '' ) );
	}
}
