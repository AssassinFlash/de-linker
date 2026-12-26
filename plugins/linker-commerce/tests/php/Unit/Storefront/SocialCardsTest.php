<?php
/**
 * Social preview image selection.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\SocialCards;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Select the image group a visitor shares.
 *
 * @covers \Linker\Commerce\Storefront\SocialCards
 */
final class SocialCardsTest extends TestCase {

	/**
	 * The queried object determines the card. Archives keep their first-page artwork.
	 *
	 * @dataProvider card_requests
	 * @param string $surface WordPress query type.
	 * @param string $lang Current edition.
	 * @param string $native Native permalink or archive path.
	 * @param string $request_path Actual request including pagination or query.
	 * @param string $file Expected JPG relative to the library.
	 * @param string $alt_path Manifest row supplying the accessible label.
	 */
	public function test_manifest_serves_the_localized_image_group( string $surface, string $lang, string $native, string $request_path, string $file, string $alt_path ): void {
		$root = 'https://linker.test';
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'is_404' )->andReturn( '404' === $surface );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( 'front' === $surface );
		WP_Mock::userFunction( 'is_home' )->andReturn( 'blog' === $surface );
		WP_Mock::userFunction( 'is_shop' )->andReturn( 'shop' === $surface );
		WP_Mock::userFunction( 'is_tax' )->andReturn( in_array( $surface, array( 'product_brand', 'product_cat' ), true ) );
		WP_Mock::userFunction( 'is_category' )->andReturn( 'category' === $surface );
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn ( $kind = '' ): bool => in_array( $surface, array( 'post', 'page', 'product' ), true ) && ( '' === $kind || $kind === $surface ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn(
			new \WP_Term(
				(object) array(
					'taxonomy' => $surface,
					'slug'     => 'goodwe',
				)
			)
		);
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 17 );
		WP_Mock::userFunction( 'wc_get_page_permalink' )->with( 'shop' )->andReturn( $root . $native );
		WP_Mock::userFunction( 'get_option' )->with( 'page_for_posts' )->andReturn( 11 );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'pll_get_post' )->with( 11, 'de' )->andReturn( 12 );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( $root . $native );
		WP_Mock::userFunction( 'get_term_link' )->andReturn( $root . $native );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $root . $native );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn ( $value ) => rtrim( $value, '/' ) . '/' );
		WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'sanitize_url' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn ( $path ) => $root . '/plugin/' . $path );
		WP_Mock::userFunction( 'esc_url' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing( static fn ( $value ) => htmlspecialchars( $value, ENT_QUOTES ) );
		$previous               = $_SERVER;
		$_SERVER['REQUEST_URI'] = $request_path;
		try {
			$cards = new SocialCards();
			$tags  = $cards->open_graph( '<meta property="og:image" content="https://linker.test/old-product.webp">' );
			$url   = $root . '/plugin/assets/social/cards/' . $file;
			$alt   = SocialCards::manifest_by_path()[ $alt_path ]['alt'];
			self::assertStringContainsString( '<meta property="og:image" content="' . $url . '">', $tags );
			self::assertStringContainsString( '<meta property="og:image:secure_url" content="' . $url . '">', $tags );
			self::assertStringContainsString( '<meta property="og:image:type" content="image/jpeg">', $tags );
			self::assertStringContainsString( '<meta property="og:image:width" content="1200">', $tags );
			self::assertStringContainsString( '<meta property="og:image:height" content="630">', $tags );
			self::assertStringContainsString( '<meta property="og:image:alt" content="' . htmlspecialchars( $alt, ENT_QUOTES ) . '">', $tags );
			self::assertStringNotContainsString( '.webp', $tags );
			self::assertSame( '<meta name="twitter:image" content="' . $url . '">', $cards->twitter_image( '' ) );
			self::assertSame( $cards->twitter_image( '' ), ( new SocialCards() )->twitter_image( '' ) );
			if ( '404' === $surface ) {
				ob_start();
				$cards->not_found_card();
				$head = (string) ob_get_clean();
				self::assertStringContainsString( $cards->summary(), $head );
				self::assertStringContainsString( $tags, $head );
			}
		} finally {
			$_SERVER = $previous;
		}
	}

	/**
	 * Routes, requested aliases and fallback pages.
	 *
	 * @return array<string,list<string>>
	 */
	public static function card_requests(): array {
		return array(
			'front de'            => array( 'front', 'de', '/de/', '/de/', 'hubs/home-de.jpg', '/de/' ),
			'front de page slug'  => array( 'front', 'de', '/de/startseite/', '/de/startseite/', 'hubs/home-de.jpg', '/de/' ),
			'front en'            => array( 'front', 'en', '/', '/', 'hubs/home-en.jpg', '/' ),
			'profile'             => array( 'page', 'en', '/about/chester-john/', '/about/chester-john/', 'hubs/chester-john-en.jpg', '/about/chester-john/' ),
			'product'             => array( 'product', 'de', '/de/produkt/goodwe-gw100k-ht/', '/?p=17', 'products/de/goodwe-gw100k-ht.jpg', '/de/produkt/goodwe-gw100k-ht/' ),
			'journal'             => array( 'blog', 'de', '/de/blog/', '/de/blog/seite/2/', 'hubs/blog-de.jpg', '/de/blog/' ),
			'brand pagination'    => array( 'product_brand', 'de', '/brand/goodwe/', '/de/marke/goodwe/seite/2/', 'archives/brand-de-goodwe.jpg', '/de/marke/goodwe/' ),
			'shop pagination'     => array( 'shop', 'en', '/products/page/2/', '/products/page/2/', 'hubs/products-en.jpg', '/products/' ),
			'category'            => array( 'product_cat', 'en', '/product-category/inverters/', '/product-category/inverters/page/2/', 'archives/cat-en-inverters.jpg', '/product-category/inverters/' ),
			'future post'         => array( 'post', 'en', '/new-guide/', '/new-guide/', 'hubs/blog-en.jpg', '/blog/' ),
			'404 fallback'        => array( '404', 'de', '', '/de/nicht-vorhanden/', 'hubs/default-de.jpg', '/de/impressum/' ),
			'404 pagination'      => array( '404', 'de', '', '/de/seite/999/', 'hubs/default-de.jpg', '/de/impressum/' ),
			'unmapped page'       => array( 'page', 'en', '/help/', '/help/', 'hubs/default-en.jpg', '/imprint/' ),
			'fallback with query' => array( 'other', 'en', '', '/products/page/2/?view=grid', 'hubs/products-en.jpg', '/products/' ),
		);
	}

	/** A native social creator tag belongs only to a journal entry written by Chester. */
	public function test_creator_uses_the_queried_posts_own_author(): void {
		$chester                = new \WP_User();
		$chester->user_nicename = 'chester-john';
		$team                   = new \WP_User();
		$team->user_nicename    = 'linker-team';
		$post                   = new \WP_Post( (object) array( 'post_author' => '12' ) );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( true, true, false );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 55 );
		WP_Mock::userFunction( 'get_post' )->with( 55 )->andReturn( $post );
		WP_Mock::userFunction( 'get_userdata' )->with( 12 )->andReturn( $chester, $team );
		$cards = new SocialCards();
		$this->assertSame(
			array( '<meta name="twitter:creator" content="@chester_linker">', '', '' ),
			array( $cards->creator(), $cards->creator(), $cards->creator() )
		);
	}

	/** The image service uses these same filters on the image URL before constructing its tags. */
	public function test_raw_seopress_image_service_urls_pass_through(): void {
		$cards = new SocialCards();
		$url   = 'https://example.org/product-cover.webp';
		self::assertSame( $url, $cards->open_graph( $url ) );
		self::assertSame( $url, $cards->twitter_image( $url ) );
	}
	/** SEOPress's object placeholder on archives is a website card. */
	public function test_archive_type_preserves_other_card_types(): void {
		WP_Mock::userFunction( 'is_shop', array( 'return' => true ) );
		$cards = new SocialCards();
		$this->assertSame( '<meta property="og:type" content="website">', $cards->open_graph_type( '<meta property="og:type" content="object">' ) );
		$this->assertSame( '<meta property="og:type" content="product">', $cards->open_graph_type( '<meta property="og:type" content="product">' ) );
	}

	/** Icons declare the dimensions of their actual PNG resources. */
	public function test_icons_offer_exact_raster_sizes_and_one_root_ico(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'trailingslashit', array( 'return' => static fn( $s ) => rtrim( $s, '/' ) . '/' ) );
		WP_Mock::userFunction( 'plugins_url', array( 'return' => 'https://linker.test/plugin/assets/icons/' ) );
		WP_Mock::userFunction( 'esc_url', array( 'return_arg' => 0 ) );
		$tags = ( new SocialCards() )->site_icons( array( '<link rel="icon" sizes="32x32" href="old.png">', '<meta name="msapplication-TileImage" content="tile.png">' ) );
		$html = implode( '', $tags );
		$this->assertStringContainsString( 'https://linker.test/favicon.ico', $html );
		$this->assertStringNotContainsString( 'old.png', $html );
		$this->assertStringContainsString( 'tile.png', $html );
		foreach ( array( 48, 96, 192, 180 ) as $size ) {
			$this->assertStringContainsString( 'sizes="' . $size . 'x' . $size . '"', $html );
		}
	}

	/**
	 * The front page mirrors the active search title and description into its social tags.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_front_page_copy_mirrors_active_search_title_and_description(): void {
		$is_front_page = true;
		$filter        = '';
		$title         = 'Linker &amp; Energy – Hybrid Inverters';
		$description   = '&quot;Storage&quot; &amp; PV systems for installers';
		WP_Mock::userFunction( 'is_front_page' )->andReturnUsing(
			static function () use ( &$is_front_page ): bool {
				return $is_front_page;
			}
		);
		WP_Mock::userFunction( 'current_filter' )->andReturnUsing(
			static function () use ( &$filter ): string {
				return $filter;
			}
		);
		WP_Mock::userFunction( 'seopress_titles_the_title' )->andReturnUsing(
			static function () use ( &$title ): string {
				return $title;
			}
		);
		WP_Mock::userFunction( 'seopress_titles_the_description_content' )->andReturnUsing(
			static function () use ( &$description ): string {
				return $description;
			}
		);
		$cards = new SocialCards();

		$filter = 'seopress_social_og_title';
		$this->assertSame( 'Raw title', $cards->front_page_copy( 'Raw title' ) );

		$cases = array(
			array( 'seopress_social_og_title', '<meta property="og:title" content="Stale title">', 'property', 'og:title', 'Linker & Energy – Hybrid Inverters' ),
			array( 'seopress_social_twitter_card_title', '<meta name="twitter:title" content="Stale title">', 'name', 'twitter:title', 'Linker & Energy – Hybrid Inverters' ),
			array( 'seopress_social_og_desc', '<meta property="og:description" content="Stale description">', 'property', 'og:description', '"Storage" & PV systems for installers' ),
			array( 'seopress_social_twitter_card_desc', '<meta name="twitter:description" content="Stale description">', 'name', 'twitter:description', '"Storage" & PV systems for installers' ),
		);
		foreach ( $cases as $case ) {
			list( $filter, $input, $attr, $expected_name, $expected_content ) = $case;
			$tag = $cards->front_page_copy( $input );
			$doc = new \DOMDocument();
			$doc->loadHTML( '<meta charset="utf-8">' . $tag );
			$meta = $doc->getElementsByTagName( 'meta' )->item( 1 );
			$this->assertInstanceOf( \DOMElement::class, $meta );
			$this->assertSame( $expected_name, $meta->getAttribute( $attr ) );
			$this->assertSame( $expected_content, $meta->getAttribute( 'content' ) );
		}

		$is_front_page = false;
		$filter        = 'seopress_social_og_title';
		$this->assertSame(
			'<meta property="og:title" content="Stale title">',
			$cards->front_page_copy( '<meta property="og:title" content="Stale title">' )
		);

		$is_front_page = true;
		$title         = '';
		$description   = '   ';
		$this->assertSame(
			'<meta property="og:title" content="Stale title">',
			$cards->front_page_copy( '<meta property="og:title" content="Stale title">' )
		);
		$filter = 'seopress_social_og_desc';
		$this->assertSame(
			'<meta property="og:description" content="Stale description">',
			$cards->front_page_copy( '<meta property="og:description" content="Stale description">' )
		);
	}

	/** Meta reads its verification tag from the front page head. */
	public function test_front_page_outputs_domain_verification(): void {
		WP_Mock::userFunction( 'is_front_page' )->andReturn( true );
		WP_Mock::userFunction( 'esc_attr' )->andReturnArg( 0 );
		$this->expectOutputString( '<meta name="facebook-domain-verification" content="wmuo0z9zanm2ye6l5fpzqywavsy6v2" />' . "\n" );
		( new SocialCards() )->domain_verification();
	}

	/** Inner pages omit the verification tag. */
	public function test_inner_page_omits_domain_verification(): void {
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		$this->expectOutputString( '' );
		( new SocialCards() )->domain_verification();
	}
}
