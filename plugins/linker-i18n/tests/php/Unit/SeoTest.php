<?php
/**
 * Tests for the SEO filters and the translated types.
 *
 * @package Linker\I18n
 */

declare( strict_types = 1 );

namespace Linker\I18n\Tests\Unit;

use Linker\I18n\Seo;
use Linker\I18n\TranslatedTypes;
use Mockery;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for Seo and TranslatedTypes.
 *
 * @covers \Linker\I18n\Seo
 * @covers \Linker\I18n\TranslatedTypes
 */
final class SeoTest extends TestCase {

	/**
	 * Bilingual archive fixtures.
	 *
	 * @return list<array{int,bool,bool}>
	 */
	public function blog_pages(): array {
		return array( array( 21, true, true ), array( 22, true, true ), array( 21, false, true ), array( 22, true, false ) );
	}

	/**
	 * Only a complete, indexable pair appears in either head.
	 *
	 * @dataProvider blog_pages
	 * @param int  $current Queried EN or DE blog.
	 * @param bool $paired  Both archives have page two.
	 * @param bool $index   Shared SEO filter permits indexing.
	 */
	public function test_blog_alternates( int $current, bool $paired, bool $index ): void {
		WP_Mock::userFunction( 'is_home' )->andReturn( true );
		WP_Mock::userFunction( 'is_paged' )->andReturn( true );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'paged' )->andReturn( 2 );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( $current );
		$urls = array(
			'en' => '/blog/page/2/',
			'de' => $paired ? '/de/blog/seite/2/' : '/de/blog/',
		);
		foreach ( array(
			'en' => 21,
			'de' => 22,
		) as $lang => $id ) {
			$base = 'en' === $lang ? '/blog/' : '/de/blog/';
			WP_Mock::userFunction( 'pll_get_post' )->with( $current, $lang )->andReturn( $id );
			WP_Mock::userFunction( 'get_permalink' )->with( $id )->andReturn( $base );
			$response = WP_Mock::onFilter( 'pll_translation_url' )->with( $base, $lang );
			$this->assertInstanceOf( WP_Mock\Filter_Responder::class, $response );
			$response->reply( $urls[ $lang ] );
		}
		$output = '';
		if ( $paired ) {
			$allowed  = $index ? $urls + array( 'x-default' => $urls['en'] ) : array();
			$response = WP_Mock::onFilter( 'pll_rel_hreflang_attributes' )->with( $urls );
			$this->assertInstanceOf( WP_Mock\Filter_Responder::class, $response );
			$response->reply( $allowed );
			foreach ( $allowed as $lang => $url ) {
				$output .= sprintf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", $lang, $url );
			}
		}
		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'esc_url' );
		$this->expectOutputString( $output );
		( new Seo() )->paged_blog_hreflangs();
	}

	/** A title filtered by both WordPress and SEOPress carries one page number. */
	public function test_english_paged_blog_title(): void {
		WP_Mock::userFunction( 'is_home' )->andReturn( true );
		WP_Mock::userFunction( 'is_paged' )->andReturn( true );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'paged' )->andReturn( 2 );
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'name' )->andReturn( 'Linker' );
		WP_Mock::passthruFunction( '__' );
		$seo = new Seo();
		$this->assertSame( 'Blog – Page 2 | Linker', $seo->paged_blog_title( $seo->paged_blog_title( 'Blog | Linker' ) ) );
	}

	/**
	 * Proper-name archives keep shared terms while native Polylang filters products.
	 */
	public function test_shared_archives_preserve_native_and_other_plugin_entries(): void {
		$types = new TranslatedTypes();
		$this->assertSame(
			array( 'post_format', 'custom_shared', 'pa_brand', 'product_brand', 'pa_series' ),
			$types->shared_archives( array( 'post_format', 'custom_shared', 'pa_brand' ) )
		);
		foreach ( array( 'product_brand', 'pa_brand', 'pa_series' ) as $taxonomy ) {
			$this->assertArrayNotHasKey( $taxonomy, $types->taxonomies( array(), false ) );
		}
	}

	/**
	 * Empty product type is scoped only on the main shared archive.
	 *
	 * @return array<string, array{mixed, bool, bool, bool}>
	 */
	public function provide_shared_archive_queries(): array {
		return array(
			'empty native product archive' => array( '', true, true, true ),
			'implicit product archive'     => array( null, true, true, true ),
			'explicit product'             => array( 'product', true, true, false ),
			'explicit other type'          => array( 'post', true, true, false ),
			'explicit any'                 => array( 'any', true, true, false ),
			'explicit list'                => array( array(), true, true, false ),
			'secondary query'              => array( '', false, true, false ),
			'other taxonomy'               => array( '', true, false, false ),
		);
	}

	/**
	 * Keep native main-query identity explicit without broad query rewriting.
	 *
	 * @dataProvider provide_shared_archive_queries
	 * @param mixed $post_type Existing post-type declaration.
	 * @param bool  $main      Main query.
	 * @param bool  $shared    One of the approved shared product archives.
	 * @param bool  $scoped    Whether the empty type should become product.
	 */
	public function test_shared_archive_query( mixed $post_type, bool $main, bool $shared, bool $scoped ): void {
		$query = Mockery::mock( \WP_Query::class );
		$query->allows( 'is_main_query' )->andReturn( $main );
		$query->allows( 'is_tax' )->with( TranslatedTypes::SHARED_ARCHIVES )->andReturn( $shared );
		$query->allows( 'get' )->with( 'post_type' )->andReturn( $post_type );
		$query->shouldReceive( 'set' )->with( 'post_type', 'product' )->times( $scoped ? 1 : 0 );

		( new TranslatedTypes() )->shared_archive_query( $query );

		$this->assertConditionsMet();
	}

	/**
	 * The x-default alternate points at the English URL.
	 */
	public function test_x_default_is_english(): void {
		WP_Mock::userFunction( 'is_search', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_404', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_attachment', array( 'return' => false ) );
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => null ) );
		$this->assertSame(
			array(
				'en'        => 'http://example.test/product/x/',
				'de'        => 'http://example.test/de/produkt/x/',
				'x-default' => 'http://example.test/product/x/',
			),
			( new Seo() )->hreflangs(
				array(
					'en' => 'http://example.test/product/x/',
					'de' => 'http://example.test/de/produkt/x/',
				)
			)
		);
		$this->assertSame( array( 'de' => 'http://example.test/de/x/' ), ( new Seo() )->hreflangs( array( 'de' => 'http://example.test/de/x/' ) ) );
	}

	/**
	 * Search results, which WordPress marks noindex, get no hreflang links.
	 */
	public function test_no_hreflang_on_search_results(): void {
		WP_Mock::userFunction( 'is_search', array( 'return' => true ) );
		$this->assertSame(
			array(),
			( new Seo() )->hreflangs(
				array(
					'en' => 'http://example.test/?s=x',
					'de' => 'http://example.test/de/?s=x',
				)
			)
		);
	}

	/**
	 * A translated variant cannot advertise itself as a canonical language alternate.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_language_alternates_follow_the_canonical_family(): void {
		$families = Mockery::mock( 'alias:Linker\Commerce\Storefront\CanonicalProductFamilies' );
		$families->shouldReceive( 'is_canonical_product' )->with( 23 )->once()->andReturn( false );
		$families->shouldReceive( 'is_canonical_product' )->with( 24 )->once()->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( PolylangDouble::post( 23, array( 'post_type' => 'product' ) ), PolylangDouble::post( 24, array( 'post_type' => 'product' ) ) );
		foreach ( array( 'is_search', 'is_404', 'is_attachment', 'is_admin', 'is_singular', 'seopress_titles_noindex_bypass' ) as $flag ) {
			WP_Mock::userFunction( $flag )->andReturn( false );
		}
		WP_Mock::userFunction( 'get_post_meta' )->with( 24, '_seopress_robots_index', true )->andReturn( '' );
		$links = array(
			'en' => '/product/et/',
			'de' => '/de/produkt/et/',
		);
		$seo   = new Seo();
		self::assertSame( array(), $seo->hreflangs( $links ) );
		self::assertSame( $links + array( 'x-default' => '/product/et/' ), $seo->hreflangs( $links ) );
	}

	/**
	 * All effective noindex decisions suppress language alternates.
	 *
	 * @dataProvider excluded_documents
	 * @param string $reason Active exclusion.
	 */
	public function test_no_hreflang_on_excluded_documents( string $reason ): void {
		foreach ( array( 'is_search', 'is_404', 'is_attachment', 'seopress_titles_noindex_bypass' ) as $flag ) {
			WP_Mock::userFunction( $flag )->andReturn( $flag === $reason );
		}
		$object = null;
		if ( 'post' === $reason ) {
			$object = PolylangDouble::post( 7, array( 'post_type' => 'post' ) );
			WP_Mock::userFunction( 'get_post_meta' )->with( 7, '_seopress_robots_index', true )->andReturn( 'yes' );
		} elseif ( 'term' === $reason ) {
			$object = PolylangDouble::term( 8 );
			WP_Mock::userFunction( 'get_term_meta' )->with( 8, '_seopress_robots_index', true )->andReturn( 'yes' );
		}
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $object );
		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve the test request.
		try {
			if ( 'replytocom' === $reason ) {
				$_GET['replytocom'] = '1';
			}
			$this->assertSame( array(), ( new Seo() )->hreflangs( array( 'en' => '/english/' ) ) );
		} finally {
			$_GET = $before;
		}
	}

	/**
	 * Public URLs that already carry noindex.
	 *
	 * @return list<array{string}>
	 */
	public function excluded_documents(): array {
		return array( array( 'is_404' ), array( 'is_attachment' ), array( 'seopress_titles_noindex_bypass' ), array( 'replytocom' ), array( 'post' ), array( 'term' ) );
	}

	/**
	 * No 404 guessing: it would cross languages.
	 */
	public function test_no_404_guessing(): void {
		$this->assertFalse( ( new Seo() )->guess_404() );
	}

	/**
	 * The 404 title is the request's: SEOPress's stored template is rewritten
	 * with WordPress's own 404 sentence, which the core language pack holds in
	 * the request's locale (the German request reads "Seite nicht gefunden").
	 * A title that does not carry that sentence passes through untouched.
	 */
	public function test_the_404_title_speaks_the_requests_language(): void {
		WP_Mock::userFunction( 'is_404', array( 'return' => true ) );
		WP_Mock::userFunction( '__' )->with( 'Page not found', 'default' )->andReturn( 'Seite nicht gefunden' );

		$this->assertSame(
			'Seite nicht gefunden | Linker',
			( new Seo() )->not_found_title( 'Page not found | Linker' )
		);

		// Another page's title is not the 404 title, whatever matches.
		$this->assertSame( 'Genie - Linker\'s AI assistant | Linker', ( new Seo() )->not_found_title( 'Genie - Linker\'s AI assistant | Linker' ) );
	}

	/**
	 * The English request: the core pack answers with the English words, so the
	 * title comes back as SEOPress wrote it.
	 */
	public function test_the_english_404_title_is_unchanged(): void {
		WP_Mock::userFunction( 'is_404', array( 'return' => true ) );
		WP_Mock::userFunction( '__' )->with( 'Page not found', 'default' )->andReturn( 'Page not found' );

		$this->assertSame( 'Page not found | Linker', ( new Seo() )->not_found_title( 'Page not found | Linker' ) );
	}

	/**
	 * Not a 404: the filter leaves the title alone.
	 */
	public function test_a_page_title_is_left_alone(): void {
		WP_Mock::userFunction( 'is_404', array( 'return' => false ) );

		$this->assertSame( 'Page not found | Linker', ( new Seo() )->not_found_title( 'Page not found | Linker' ) );
	}

	/**
	 * SEOPress's own noindex decision is retained on the English source, but
	 * the German twin inherits the source's per-page ruling at render time.
	 */
	public function test_the_german_twin_inherits_the_english_noindex_ruling(): void {
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_singular', array( 'return' => true ) );
		WP_Mock::userFunction(
			'get_queried_object',
			array(
				'return' => PolylangDouble::post(
					6873,
					array( 'post_type' => 'page' )
				),
			)
		);
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 6873, 'en' ),
				'return' => 623,
			)
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 623, '_seopress_robots_index', true ),
				'return' => 'yes',
			)
		);

		$this->assertSame( '1', ( new Seo() )->twin_noindex( '' ) );
		$this->assertSame(
			array( 'follow', 'noindex' ),
			( new Seo() )->twin_robots( array( 'index', 'follow' ) )
		);
		$this->assertConditionsMet();
	}

	/**
	 * The English source is not touched, and an ordinary German twin keeps
	 * SEOPress's own decision.
	 */
	public function test_the_noindex_mirror_is_scoped_to_a_different_twin(): void {
		WP_Mock::userFunction( 'is_admin', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_singular', array( 'return' => true ) );
		WP_Mock::userFunction(
			'get_queried_object',
			array(
				'return' => PolylangDouble::post(
					623,
					array( 'post_type' => 'page' )
				),
			)
		);
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 623, 'en' ),
				'return' => 623,
			)
		);

		$this->assertSame( '', ( new Seo() )->twin_noindex( '' ) );
		$this->assertSame(
			array( 'index', 'follow' ),
			( new Seo() )->twin_robots( array( 'index', 'follow' ) )
		);
		$this->assertConditionsMet();
	}

	/**
	 * Pages, posts, products and LiveCanvas partials and templates are translated;
	 * so are product categories and the attributes whose values are words.
	 */
	public function test_translated_types(): void {
		$types = new TranslatedTypes();
		$this->assertSame( array( 'page', 'post', 'product' ), TranslatedTypes::POST_TYPES );

		$post_types = $types->post_types( array( 'page' => 'page' ), false );
		$taxonomies = $types->taxonomies( array(), true );

		foreach ( array( 'page', 'post', 'product', 'lc_partial', 'lc_dynamic_template' ) as $post_type ) {
			$this->assertSame( $post_type, $post_types[ $post_type ] );
		}
		$this->assertArrayHasKey( 'product_cat', $taxonomies );
		$this->assertArrayHasKey( 'pa_phase', $taxonomies );
		$this->assertArrayNotHasKey( 'pa_brand', $taxonomies );
		$this->assertArrayNotHasKey( 'pa_model', $taxonomies );
	}

	/**
	 * Language follows Polylang on public pages and the URL on early routes.
	 *
	 * @dataProvider header_routes
	 * @param string $uri Requested URI.
	 * @param string $language Resolved language or an empty result.
	 * @param string $expected Language header, empty for an excluded response.
	 */
	public function test_content_language( string $uri, string $language, string $expected ): void {
		$before_uri = $_SERVER['REQUEST_URI'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Preserve the original request fixture.
		$params     = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore request fixture.
		try {
			$_SERVER['REQUEST_URI'] = $uri;
			parse_str( explode( '?', $uri, 2 )[1] ?? '', $query );
			$_GET = $query;
			WP_Mock::userFunction( 'is_admin' )->andReturn( '/wp-admin/' === $uri );
			foreach ( array( 'wp_doing_ajax', 'wp_doing_cron', 'is_robots', 'is_trackback', 'is_favicon' ) as $fn ) {
				WP_Mock::userFunction( $fn )->andReturn( false );
			}
			WP_Mock::userFunction( 'get_query_var' )->andReturn( '' );
			WP_Mock::passthruFunction( 'wp_unslash' );
			WP_Mock::userFunction( 'pll_current_language' )->with( 'slug' )->andReturn( $language );
			$headers = ( new Seo() )->content_language( array( 'Vary' => 'Accept' ) );
			$this->assertSame( 'Accept', $headers['Vary'] );
			$this->assertSame( $expected, $headers['Content-Language'] ?? '' );
		} finally {
			$_GET = $params;
			if ( null === $before_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $before_uri;
			}
		}
	}

	/**
	 * Content, machine-readable resources and document endpoints.
	 *
	 * @return list<array{string,string,string}>
	 */
	public static function header_routes(): array {
		return array(
			array( '/blog/', 'en', 'en' ),
			array( '/de/?format=md', 'de', 'de-DE' ),
			array( '/de/blog/seite/2/', '', 'de-DE' ),
			array( '/de', '', 'de-DE' ),
			array( '/?linker_public_document=1', 'en', '' ),
			array( '/wp-content/uploads/technical.pdf', 'de', '' ),
			array( '/downloads/engineering-toolkit/linker-vorlage-lastgang-15min-de.csv', 'en', '' ),
			array( '/page-sitemap1.xml', 'en', '' ),
			array( '/wp-login.php', 'en', '' ),
			array( '/wp-admin/', 'de', '' ),
			array( '/wp-json/wp/v2/pages', 'de', '' ),
		);
	}
}
