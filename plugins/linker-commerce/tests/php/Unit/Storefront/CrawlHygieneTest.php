<?php
/**
 * Feed and media responses on the public site.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\CrawlHygiene;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;

/**
 * Responses for public feed and attachment URLs.
 *
 * @covers \Linker\Commerce\Storefront\CrawlHygiene
 */
final class CrawlHygieneTest extends TestCase {
	/**
	 * Equipment and journal feeds remain readable, while item, term and comment feeds retire.
	 *
	 * @dataProvider feed_requests
	 * @param string $kind Request type.
	 */
	public function test_feed_responses( string $kind ): void {
		WP_Mock::userFunction( 'is_feed' )->andReturn( 'none' !== $kind );
		WP_Mock::userFunction( 'is_comment_feed' )->andReturn( 'comments' === $kind );
		WP_Mock::userFunction( 'is_post_type_archive' )->with( 'product' )->andReturn( 'archive' === $kind );
		WP_Mock::userFunction( 'is_tax' )->with( array( 'product_cat', 'product_brand' ) )->andReturn( 'term' === $kind );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( 'single' === $kind );
		foreach ( array( 'product_cat', 'product_brand', 'product' ) as $name ) {
			WP_Mock::userFunction( 'get_query_var' )->with( $name, '' )->andReturn( 'removed-' . $name === $kind ? 'previous-model' : '' );
		}
		$policy = new CrawlHygiene();
		if ( in_array( $kind, array( 'none', 'blog', 'archive' ), true ) ) {
			self::assertSame( 'none' !== $kind ? array( 'X-Robots-Tag' => 'noindex, follow' ) : array(), $policy->headers( array() ) );
			return;
		}
		WP_Mock::userFunction( 'status_header' )->with( 410 )->once()->andThrow( new \RuntimeException( 'Gone' ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Gone' );
		$policy->headers( array() );
	}

	/**
	 * Native WordPress feed contexts.
	 *
	 * @return list<array{string}>
	 */
	public function feed_requests(): array {
		return array( array( 'none' ), array( 'blog' ), array( 'comments' ), array( 'archive' ), array( 'term' ), array( 'single' ), array( 'removed-product_cat' ), array( 'removed-product_brand' ), array( 'removed-product' ) );
	}

	/** Keep retired root searches reachable while both groups skip dynamic archive URLs. */
	public function test_robots_txt_keeps_crawler_groups_and_site_search(): void {
		$policy   = new CrawlHygiene();
		$special  = "User-agent: ArchiveBot\nDisallow: /\n";
		$original = $special . "User-agent: *\nDisallow: /*?intent=\nDisallow: /*?add-to-cart=\nDisallow: /*?*add-to-cart=\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: https://example.test/sitemaps.xml\n";
		$robots   = $policy->robots_txt( $original, true );

		list( $general, $audit ) = explode( "\n\nUser-agent: OpenSEO-Audit\n", $robots, 2 );
		self::assertStringStartsWith( $special . "User-agent: *\n", $general );
		self::assertStringEndsWith( "Allow: /wp-admin/admin-ajax.php\n\nSitemap: https://example.test/sitemaps.xml", $general );
		self::assertStringStartsWith( "User-agent: AhrefsBot\nUser-agent: AhrefsSiteAudit\nUser-agent: SemrushBot\nUser-agent: MJ12bot\nUser-agent: DotBot\n", $audit );
		self::assertStringNotContainsString( 'Crawl-delay', $general );
		self::assertStringEndsWith( "Crawl-delay: 2\n", $audit );
		self::assertStringNotContainsString( 'Googlebot', $audit );
		self::assertStringNotContainsString( 'Bingbot', $audit );
		self::assertSame( $robots, $policy->robots_txt( $robots, true ) );
		foreach ( array( 'redirect_to', 'intent', 'linker_contact_selection', 'wc-ajax', 'add-to-cart' ) as $key ) {
			foreach ( array( $general, $audit ) as $group ) {
				self::assertSame( 1, substr_count( $group, 'Disallow: /*?' . $key . '=' ) );
				self::assertSame( 1, substr_count( $group, 'Disallow: /*?*' . $key . '=' ) );
			}
		}
		foreach ( array( $general, $audit ) as $group ) {
			self::assertSame( 1, substr_count( $group, "Allow: /*?format=md\n" ) );
			foreach ( array( '/products/', '/de/produkte/', '/product-category/*', '/de/produkt-kategorie/*', '/brand/*', '/de/marke/*', '/compare-products/', '/de/produkte-vergleichen/', '/solution-configurator/', '/de/loesungskonfigurator/' ) as $path ) {
				self::assertSame( 1, substr_count( $group, 'Disallow: ' . $path . "?\n" ) );
				self::assertStringContainsString( 'Allow: ' . $path . '?format=md$', $group );
			}
		}
		foreach ( array( '/products/', '/de/produkte/', '/product-category/*', '/de/produkt-kategorie/*' ) as $path ) {
			foreach ( array( 'filter_', 'query_type_', 'min_price=', 'max_price=', 'rating_filter=', 'orderby=' ) as $prefix ) {
				$allow = 'Allow: ' . $path . '?' . $prefix;
				self::assertStringContainsString( $allow, $general );
				self::assertStringNotContainsString( $allow, $audit );
			}
		}
		self::assertStringNotContainsString( 'Allow: /brand/*?filter_', $robots );
		$bare = $policy->robots_txt( "User-agent: *\n", true );
		self::assertSame( 2, substr_count( $bare, 'Disallow: /*?add-to-cart=' ) );
		self::assertSame( 2, substr_count( $bare, 'Disallow: /*?*add-to-cart=' ) );
		foreach ( array( 'application', 'anwendung', 'brand', 'marke', 'phase', 'stromart', 'power', 'leistung', 'kw_min', 'kw_max', 'kwh_min', 'kwh_max', 'sort', 'ids', 'step' ) as $key ) {
			foreach ( array( '/*?', '/*?*' ) as $prefix ) {
				self::assertStringNotContainsString( 'Disallow: ' . $prefix . $key . '=', $general );
				self::assertStringContainsString( 'Disallow: ' . $prefix . $key . '=', $audit );
			}
		}
		self::assertStringContainsString( 'Allow: /wp-admin/admin-ajax.php', $audit );
		self::assertStringNotContainsString( '/*?s=', $robots );
		self::assertStringNotContainsString( 'Agentmap:', $robots );
		self::assertSame( $original, $policy->robots_txt( $original, false ) );
	}

	/**
	 * Historical product searches and malformed selections retire on public reads.
	 *
	 * @dataProvider catalog_queries
	 * @param string $query Query fixture.
	 * @param bool   $shop On a catalog archive.
	 * @param bool   $gone Expected retirement.
	 */
	public function test_query_responses( string $query, bool $shop, bool $gone ): void {
		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore request fixture.
		parse_str( $query, $params );
		$_GET = $params;
		try {
			WP_Mock::userFunction( 'is_admin' )->andReturn( false );
			WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( isset( $params['wc-ajax'] ) );
			WP_Mock::userFunction( 'is_feed' )->andReturn( false );
			WP_Mock::userFunction( 'is_shop' )->andReturn( $shop );
			WP_Mock::userFunction( 'is_product_taxonomy' )->andReturn( false );
			if ( $gone ) {
				WP_Mock::userFunction( 'status_header' )->with( 410 )->once()->andThrow( new \RuntimeException( 'Gone' ) );
				$this->expectExceptionMessage( 'Gone' );
			}
			self::assertSame( array(), ( new CrawlHygiene() )->headers( array() ) );
		} finally {
			$_GET = $before;
		}
	}

	/**
	 * Real search and archive query shapes.
	 *
	 * @return list<array{string,bool,bool}>
	 */
	public static function catalog_queries(): array {
		return array(
			array( 's&post_type=product&power=mid,high', false, true ),
			array( 's=goodwe', false, false ),
			array( 's=goodwe&post_type=post', false, false ),
			array( 'wc-ajax=%25%25endpoint%25%25', false, true ),
			array( 'wc-ajax=get_refreshed_fragments', false, false ),
			array( 'phase=3,1,1', true, true ),
			array( 'phase=3,1,1', false, false ),
			array( 'phase=3,1', true, false ),
			array( 'marke=goodwe,goodwe', true, true ),
			array( 'stromart=3,3', true, true ),
			array( 'anwendung=home,home', true, true ),
			array( 'leistung=mid,mid', true, true ),
			array( 'anwendung=home%2Ccommercial', true, false ),
		);
	}

	/** Only publicly viewable published parents receive an attachment redirect. */
	public function test_attachment_parent(): void {
		$parent = new \WP_Post(
			(object) array(
				'ID'          => 50,
				'post_status' => 'publish',
			)
		);
		WP_Mock::userFunction( 'get_post' )->with( 50 )->andReturn( $parent );
		WP_Mock::userFunction( 'is_post_publicly_viewable' )->with( $parent )->andReturn( true );
		WP_Mock::userFunction( 'get_permalink' )->with( $parent )->andReturn( 'https://example.test/about/' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( string $p ): string => rtrim( $p, '/' ) . '/' );
		$attachment = new \WP_Post(
			(object) array(
				'ID'          => 9,
				'post_parent' => 50,
			)
		);
		$policy     = new CrawlHygiene();
		self::assertSame( 'https://example.test/about/', $policy->attachment_parent( $attachment ) );
		$parent->post_status = 'draft';
		self::assertNull( $policy->attachment_parent( $attachment ) );
		$attachment->post_parent = 0;
		self::assertNull( $policy->attachment_parent( $attachment ) );
	}

	/** Missing products, hidden products and preview requests use distinct responses. */
	public function test_product_shortlinks(): void {
		$policy = new CrawlHygiene();
		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore request fixture.
		$post   = new \WP_Post(
			(object) array(
				'ID'        => 42,
				'post_type' => 'product',
			)
		);
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( $id ) => 42 === $id ? $post : null );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'has_term' )->with( 'exclude-from-catalog', 'product_visibility', 42 )->andReturn( false, true );
		WP_Mock::userFunction( 'status_header' )->with( 410 )->andThrow( new \RuntimeException( 'Gone', 410 ) );
		try {
			$_GET = array(
				'post_type' => 'product',
				'p'         => '42',
			);
			self::assertSame( array(), $policy->headers( array() ) );
			foreach ( array( '42', '3255', '3588', '3589', '6593', '6652', '6668', '6671', '6675', '42abc', '0' ) as $id ) {
				$_GET['p'] = $id;
				try {
					$policy->headers( array() );
					self::fail( 'Retired product query reached the template.' );
				} catch ( \RuntimeException $error ) {
					self::assertSame( 410, $error->getCode() );
				}
			}
			$_GET['preview'] = 'true';
			WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
			self::assertSame( array(), $policy->headers( array() ) );
		} finally {
			$_GET = $before;
		}
	}

	/** Only the clean localized configurator links stay followable. */
	public function test_configurator_link_targets(): void {
		foreach ( array( '/solution-configurator/', '/de/loesungskonfigurator/' ) as $url ) {
			self::assertFalse( CrawlHygiene::nofollow_path( $url ) );
			foreach ( array( 'step=roof', 'utm_source=site&scope=storage_addition', 'compare=preliminary', 'projects=1', 'view=equipment' ) as $state ) {
				self::assertTrue( CrawlHygiene::nofollow_path( $url . '?' . $state ) );
			}
		}
	}

	/** Invalid changes never reach the SEOPress callback, while clean deletions notify IndexNow. */
	public function test_indexnow_forwards_only_indexable_public_posts(): void {
		$policy = new CrawlHygiene();
		$post   = new \WP_Post(
			(object) array(
				'ID'        => 7,
				'post_type' => 'post',
				'post_name' => 'news',
			)
		);
		WP_Mock::userFunction( 'seopress_instant_indexing_on_post_publish' )->with( 'publish', 'draft', $post )->once();
		WP_Mock::userFunction( 'seopress_instant_indexing_on_post_publish' )->with( 'trash', 'publish', $post )->once();
		foreach ( array( 'draft', 'private', 'future' ) as $status ) {
			$policy->guard_instant_indexing( $status, 'publish', $post );
		}
		$post->post_password = 'private';
		$policy->guard_instant_indexing( 'publish', 'publish', $post );
		$policy->guard_instant_indexing( 'trash', 'publish', $post );
		$post->post_password = '';
		WP_Mock::userFunction( 'get_post_meta' )->with( 7, '_seopress_robots_index', true )->andReturn( 'yes', '' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn(
			'https://example.test/?p=7',
			'https://example.test/news__trashed/',
			'https://example.test/news/',
			'https://example.test/?p=7',
			'https://example.test/news/'
		);
		foreach ( range( 1, 4 ) as $attempt ) {
			$policy->guard_instant_indexing( 'publish', 'draft', $post );
		}
		$post->post_name = 'news__trashed';
		$policy->guard_instant_indexing( 'trash', 'publish', $post );
		$policy->guard_instant_indexing( 'trash', 'publish', $post );
		$post->post_type = 'product';
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 7, '_linker_engineering_role', true )->andReturn( '' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'has_term' )->with( 'exclude-from-catalog', 'product_visibility', 7 )->andReturn( true );
		$policy->guard_instant_indexing( 'publish', 'draft', $post );
		$policy->guard_instant_indexing( 'trash', 'publish', $post );
		$this->assertConditionsMet();
	}

	/** SEOPress batches are sanitized before the transport and unrelated requests pass through. */
	public function test_indexnow_filters_mixed_and_empty_batches(): void {
		$policy   = new CrawlHygiene();
		$endpoint = 'https://api.indexnow.org/indexnow/';
		$bad      = array( 'https://example.test/?post_type=product&p=1', 'https://example.test/?p=1', 'https://example.test/?page_id=2', 'https://example.test/news__trashed/' );
		$good     = 'https://example.test/news/';
		$mixed    = array_merge( $bad, array( $good ) );
		$args     = $policy->indexnow_args( array( 'body' => wp_json_encode( array( 'urlList' => $mixed ) ) ) );
		self::assertSame( array( $good ), json_decode( $args['body'], true )['urlList'] );
		$http = array( 'method' => 'POST' );
		self::assertFalse( $policy->skip_empty_indexnow( false, $http, $endpoint ) );
		$policy->indexnow_args( array( 'body' => wp_json_encode( array( 'urlList' => $bad ) ) ) );
		self::assertFalse( $policy->skip_empty_indexnow( false, $http, 'https://example.test/' ) );
		$response = $policy->skip_empty_indexnow( false, $http, $endpoint );
		self::assertSame( 200, $response['response']['code'] );
		self::assertFalse( $policy->skip_empty_indexnow( false, $http, $endpoint ) );
	}

	/** SEOPress keeps its other directives when training is enabled. */
	public function test_content_signal_allows_ai_training(): void {
		$signals = array(
			'search'   => 'yes',
			'ai-input' => 'yes',
			'ai-train' => 'no',
		);
		self::assertSame( array_merge( $signals, array( 'ai-train' => 'yes' ) ), ( new CrawlHygiene() )->content_signal( $signals ) );
	}

	/**
	 * Only the two main feed formats advertise the hub and their canonical URL.
	 *
	 * @dataProvider websub_feeds
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param string $lang Feed language.
	 * @param string $feed Format query variable.
	 * @param string $scope Request context.
	 */
	public function test_websub_hub_tags_and_headers_output_for_active_bilingual_feeds( string $lang, string $feed, string $scope ): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( true );
		WP_Mock::userFunction( 'is_comment_feed' )->andReturn( 'comments' === $scope );
		WP_Mock::userFunction( 'is_category' )->andReturn( 'category' === $scope );
		WP_Mock::userFunction( 'is_post_type_archive' )->andReturn( 'equipment' === $scope );
		foreach ( array( 'is_tax', 'is_singular', 'is_404', 'is_search', 'is_tag', 'is_author', 'is_date' ) as $fn ) {
			WP_Mock::userFunction( $fn )->andReturn( false );
		}
		foreach ( array( 'product_cat', 'product_brand', 'product' ) as $name ) {
			WP_Mock::userFunction( 'get_query_var' )->with( $name, '' )->andReturn( '' );
		}
		WP_Mock::userFunction( 'get_query_var' )->with( 'feed', '' )->andReturn( $feed );
		WP_Mock::userFunction( 'pll_current_language' )->with( 'slug' )->andReturn( $lang );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::passthruFunction( 'esc_url' );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		WP_Mock::userFunction( 'Linker\Commerce\Storefront\headers_sent' )->andReturn( false );
		$header = 'Linker\Commerce\Storefront\header';
		$hub    = 'https://pubsubhubbub.appspot.com/';
		$atom   = 'atom' === $feed;
		$self   = 'https://linker.test/native/';
		if ( in_array( $scope, array( 'main', 'equipment' ), true ) ) {
			$path = 'equipment' === $scope ? ( 'de' === $lang ? 'de/produkte/' : 'products/' ) : ( 'de' === $lang ? 'de/' : '' );
			$self = 'https://linker.test/' . $path . 'feed/' . ( $atom ? 'atom/' : '' );
			WP_Mock::userFunction( $header )->with( 'Link: <' . $hub . '>; rel="hub"', false )->once();
			WP_Mock::userFunction( $header )->with( 'Link: <' . $self . '>; rel="self"', false )->once();
			$this->expectOutputString( "\t<" . ( $atom ? 'link' : 'atom:link' ) . ' rel="hub" href="' . $hub . '" />' . "\n" );
		} else {
			WP_Mock::userFunction( $header )->never();
			$this->expectOutputString( '' );
		}
		$policy = new CrawlHygiene();
		self::assertSame( $self, $policy->feed_self_link( 'https://linker.test/native/' ) );
		$policy->feed_link_headers();
		if ( $atom ) {
			$policy->atom_hub();
		} else {
			$policy->rss2_hub();
		}
	}

	/**
	 * Main and filtered blog feeds in both languages.
	 *
	 * @return list<array{string,string,string}>
	 */
	public static function websub_feeds(): array {
		return array(
			array( 'en', 'rss2', 'main' ),
			array( 'de', 'rss2', 'main' ),
			array( 'en', 'atom', 'main' ),
			array( 'de', 'atom', 'main' ),
			array( 'en', 'feed', 'equipment' ),
			array( 'de', 'rss2', 'equipment' ),
			array( 'en', 'atom', 'equipment' ),
			array( 'de', 'atom', 'equipment' ),
			array( 'en', 'rss2', 'category' ),
			array( 'de', 'atom', 'comments' ),
		);
	}

	/**
	 * The two editions include a member, an unlisted model and an EN-only model.
	 *
	 * @param bool $available The equipment collection contains any models.
	 */
	private function equipment_fixtures( bool $available = true ): void {
		$skus = array(
			7   => 'DLK-GOODWE-GW120KHT',
			8   => 'DLK-GOODWE-GW100KHT',
			9   => 'DLK-CHINT-DTSU666',
			10  => 'DLK-SAJ-ESOLAR-AIO3',
			11  => 'DLK-GOODWE-GM330',
			107 => 'DLK-GOODWE-GW120KHT',
			108 => 'DLK-GOODWE-GW100KHT',
			109 => 'DLK-CHINT-DTSU666',
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( $available ? array_keys( $skus ) : array() );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturnUsing( static fn( int $id ): string => $id >= 100 ? 'de' : 'en' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_sku' => $skus[ $id ] ?? '',
				'_seopress_robots_index' => 11 === $id ? 'yes' : '',
				default => '',
			}
		);
		WP_Mock::userFunction( 'has_term' )->andReturnUsing( static fn( $term, $taxonomy, $id ): bool => in_array( $id, array( 9, 109 ), true ) );
	}

	/**
	 * The native feed contains only public representatives in the requested language.
	 *
	 * @dataProvider equipment_feed_availability
	 * @param bool $available The equipment collection contains any models.
	 */
	public function test_product_feed_limits_membership_and_content( bool $available ): void {
		$this->equipment_fixtures( $available );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de', 'en' );
		$policy = new CrawlHygiene();
		foreach ( array(
			'atom' => $available ? array( 107 ) : array( 0 ),
			'rss2' => $available ? array( 7, 10 ) : array( 0 ),
		) as $format => $ids ) {
			$query = Mockery::mock( \WP_Query::class );
			$query->allows( 'is_main_query' )->andReturn( true );
			$query->allows( 'is_feed' )->withNoArgs()->andReturn( true );
			$query->allows( 'is_feed' )->with( 'atom' )->andReturn( 'atom' === $format );
			$query->allows( 'is_post_type_archive' )->with( 'product' )->andReturn( true );
			foreach ( array(
				'post__in'      => $ids,
				'has_password'  => false,
				'post_status'   => 'publish',
				'orderby'       => 'modified',
				'order'         => 'DESC',
				'posts_per_rss' => 34,
			) as $key => $value ) {
				$query->expects( 'set' )->with( $key, $value );
			}
			WP_Mock::expectFilterAdded( 'pre_option_rss_use_excerpt', '__return_true' );
			WP_Mock::expectFilterAdded( 'the_excerpt_rss', 'get_the_title_rss', 20, 0 );
			WP_Mock::expectFilterAdded( 'pre_get_lastpostmodified', array( $policy, 'equipment_feed_modified' ), 10, 3 );
			if ( 'atom' === $format ) {
				WP_Mock::expectFilterAdded( 'bloginfo_url', array( $policy, 'equipment_atom_id' ), 20, 2 );
			}
			$policy->product_feed( $query );
		}
		$this->assertConditionsMet();
	}

	/**
	 * Populated and empty equipment collections.
	 *
	 * @return list<array{bool}>
	 */
	public static function equipment_feed_availability(): array {
		return array( array( true ), array( false ) );
	}

	/** Equipment Atom IDs differ from the journal and from the single-model identities. */
	public function test_equipment_atom_has_its_own_identity_in_each_language(): void {
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de', 'en' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::passthruFunction( 'esc_url' );
		$policy = new CrawlHygiene();
		self::assertSame( 'https://linker.test/de/produkte/feed/atom/', $policy->equipment_atom_id( 'https://linker.test/de/feed/atom/', 'atom_url' ) );
		self::assertSame( 'https://linker.test/products/feed/atom/', $policy->equipment_atom_id( 'https://linker.test/feed/atom/', 'atom_url' ) );
		self::assertSame( 'https://linker.test/', $policy->equipment_atom_id( 'https://linker.test/', 'url' ) );
	}

	/** A model updated by Woo can have a fresher date than the cached site-wide validator. */
	public function test_conditional_feed_reads_the_current_representatives(): void {
		global $wp_query;
		$original = $wp_query;
		try {
			$policy   = new CrawlHygiene();
			$cached   = '2026-11-25 10:00:00';
			$updated  = '2026-11-27 19:43:02';
			$wp_query = (object) array( 'posts' => array() );
			self::assertFalse( $policy->equipment_feed_modified( false, 'GMT', 'any' ) );
			$wp_query->posts = array(
				(object) array( 'post_modified_gmt' => $cached ),
				(object) array( 'post_modified_gmt' => $updated ),
			);
			self::assertSame( $updated, $policy->equipment_feed_modified( $cached, 'GMT', 'any' ) );
			self::assertSame( $cached, $policy->equipment_feed_modified( $cached, 'blog', 'any' ) );
			self::assertSame( $cached, $policy->equipment_feed_modified( $cached, 'GMT', 'post' ) );
		} finally {
			$wp_query = $original;
		}
	}

	/** Final SKU, visibility and language decide which published models notify the hub. */
	public function test_equipment_updates_ping_the_localized_representative_once(): void {
		$this->equipment_fixtures();
		WP_Mock::userFunction( 'wp_is_post_revision' )->andReturn( false );
		WP_Mock::userFunction( 'wp_is_post_autosave' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing(
			static fn( int $id ): \WP_Post => new \WP_Post(
				(object) array(
					'ID'          => $id,
					'post_type'   => 'product',
					'post_status' => 'publish',
				)
			)
		);
		foreach ( array( 'products/feed/', 'de/produkte/feed/' ) as $path ) {
			foreach ( array( '', 'atom/' ) as $format ) {
				WP_Mock::userFunction( 'wp_remote_post' )->with(
					CrawlHygiene::WEBSUB_HUB,
					array(
						'timeout'  => 2,
						'blocking' => false,
						'body'     => array(
							'hub.mode' => 'publish',
							'hub.url'  => 'https://linker.test/' . $path . $format,
						),
					)
				)->once();
			}
		}
		$policy = new CrawlHygiene();
		foreach ( array( 7, 8, 9, 11, 107, 107, 108, 109 ) as $id ) {
			$policy->queue_product( $id );
		}
		$policy->ping_changed_products();
		$policy->ping_changed_products();
		$this->assertConditionsMet();
	}

	/**
	 * Each eligible post updates both feed formats in its language.
	 *
	 * @dataProvider websub_posts
	 * @param string $lang Post language.
	 * @param string $kind Publication state.
	 */
	public function test_ping_websub_notifies_only_public_indexable_blog_posts_in_post_language( string $lang, string $kind ): void {
		$post = new \WP_Post(
			(object) array(
				'ID'            => 7,
				'post_status'   => 'draft' === $kind ? 'draft' : 'publish',
				'post_type'     => 'page' === $kind ? 'page' : 'post',
				'post_password' => 'protected' === $kind ? 'private' : '',
			)
		);
		WP_Mock::userFunction( 'wp_is_post_revision' )->with( 7 )->andReturn( 'revision' === $kind ? 3 : false );
		WP_Mock::userFunction( 'wp_is_post_autosave' )->with( 7 )->andReturn( 'autosave' === $kind ? 3 : false );
		WP_Mock::userFunction( 'get_post_meta' )->with( 7, '_seopress_robots_index', true )->andReturn( 'noindex' === $kind ? 'yes' : '' );
		if ( 'public' === $kind ) {
			WP_Mock::userFunction( 'pll_get_post_language' )->with( 7, 'slug' )->andReturn( $lang );
			WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
			$feed = 'de' === $lang ? 'https://linker.test/de/feed/' : 'https://linker.test/feed/';
			foreach ( array( $feed, $feed . 'atom/' ) as $url ) {
				WP_Mock::userFunction( 'wp_remote_post' )->with(
					CrawlHygiene::WEBSUB_HUB,
					array(
						'timeout'  => 2,
						'blocking' => false,
						'body'     => array(
							'hub.mode' => 'publish',
							'hub.url'  => $url,
						),
					)
				)->once();
			}
		} else {
			WP_Mock::userFunction( 'wp_remote_post' )->never();
		}
		( new CrawlHygiene() )->ping_websub( 7, $post );
		$this->assertConditionsMet();
	}

	/**
	 * Publication states that can reach the WebSub callback.
	 *
	 * @return list<array{string,string}>
	 */
	public static function websub_posts(): array {
		return array(
			array( 'en', 'public' ),
			array( 'de', 'public' ),
			array( 'de', 'protected' ),
			array( 'en', 'noindex' ),
			array( 'en', 'draft' ),
			array( 'en', 'page' ),
			array( 'en', 'revision' ),
			array( 'en', 'autosave' ),
		);
	}

	/** Public feed items use their permalink as the GUID. */
	public function test_feed_guid_uses_the_item_permalink_in_public_feeds(): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( true );
		WP_Mock::userFunction( 'get_permalink' )->with( 7 )->once()->andReturn( 'https://linker.test/de/ueber-uns/' );
		self::assertSame( 'https://linker.test/de/ueber-uns/', ( new CrawlHygiene() )->feed_guid( 'https://linker.test/?p=7', 7 ) );
		$this->assertConditionsMet();
	}

	/** A feed item without an ID asks WordPress for the current post's permalink. */
	public function test_feed_guid_uses_the_current_post_when_no_id_is_given(): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( true );
		WP_Mock::userFunction( 'get_permalink' )->with()->once()->andReturn( 'https://linker.test/journal/post/' );
		self::assertSame( 'https://linker.test/journal/post/', ( new CrawlHygiene() )->feed_guid( 'https://linker.test/?p=7' ) );
		$this->assertConditionsMet();
	}

	/** Missing permalinks keep the native GUID so subscribers always have an identifier. */
	public function test_feed_guid_keeps_the_native_guid_without_a_permalink(): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( true );
		WP_Mock::userFunction( 'get_permalink' )->with( 7 )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->with( 8 )->andReturn( '' );
		$policy = new CrawlHygiene();
		self::assertSame( 'https://linker.test/?p=7', $policy->feed_guid( 'https://linker.test/?p=7', 7 ) );
		self::assertSame( 'https://linker.test/?p=8', $policy->feed_guid( 'https://linker.test/?p=8', 8 ) );
		$this->assertConditionsMet();
	}

	/** Outside feeds the native GUID is returned unchanged. */
	public function test_feed_guid_is_inert_outside_feeds(): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->never();
		self::assertSame( 'https://linker.test/?p=7', ( new CrawlHygiene() )->feed_guid( 'https://linker.test/?p=7', 7 ) );
		$this->assertConditionsMet();
	}

	/** Admin screens keep the stored GUID. */
	public function test_feed_guid_is_inert_in_the_admin(): void {
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::userFunction( 'is_feed' )->never();
		WP_Mock::userFunction( 'get_permalink' )->never();
		self::assertSame( 'https://linker.test/?p=7', ( new CrawlHygiene() )->feed_guid( 'https://linker.test/?p=7', 7 ) );
		$this->assertConditionsMet();
	}

	/**
	 * A unique published German object behind an unprefixed English URL resolves to its permalink.
	 *
	 * @dataProvider german_target_requests
	 * @param string $slug      Requested root slug.
	 * @param string $query     Raw query string, or empty.
	 * @param string $permalink Published German permalink without a query string.
	 * @param string $expected  Expected redirect target.
	 */
	public function test_unprefixed_german_target_redirects_unique_published_german_object( string $slug, string $query, string $permalink, string $expected ): void {
		$post = new \WP_Post(
			(object) array(
				'ID'            => 42,
				'post_parent'   => 0,
				'post_password' => '',
			)
		);

		$server                    = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/' . $slug . '/';
		if ( '' === $query ) {
			unset( $_SERVER['QUERY_STRING'] );
		} else {
			$_SERVER['QUERY_STRING'] = $query;
		}
		try {
			WP_Mock::userFunction( 'is_404' )->andReturn( true );
			WP_Mock::userFunction( 'is_admin' )->andReturn( false );
			WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
			WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing( static fn( string $value ): string => $value );
			WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( static fn( string $url, int $component = -1 ): mixed => parse_url( $url, $component ) );
			WP_Mock::userFunction( 'get_posts' )->with(
				array(
					'post_type'   => array( 'post', 'page' ),
					'post_status' => 'publish',
					'name'        => $slug,
					'numberposts' => 5,
				)
			)->once()->andReturn( array( $post ) );
			WP_Mock::userFunction( 'pll_get_post_language' )->with( 42, 'slug' )->andReturn( 'de' );
			WP_Mock::userFunction( 'get_permalink' )->with( $post )->andReturn( $permalink );
			self::assertSame( $expected, ( new CrawlHygiene() )->unprefixed_german_target() );
			$this->assertConditionsMet();
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Published German post and policy page requests, with and without a query string.
	 *
	 * @return list<array{string,string,string,string}>
	 */
	public static function german_target_requests(): array {
		return array(
			array( 'about', '', 'https://linker.test/de/about/', 'https://linker.test/de/about/' ),
			array( 'about', 'utm_source=newsletter&ref=2', 'https://linker.test/de/about/', 'https://linker.test/de/about/?utm_source=newsletter&ref=2' ),
			array( 'privacy', '', 'https://linker.test/de/datenschutz/', 'https://linker.test/de/datenschutz/' ),
			array( 'privacy', 'ref=2', 'https://linker.test/de/datenschutz/?lang=de', 'https://linker.test/de/datenschutz/?lang=de' ),
		);
	}

	/**
	 * Requests without exactly one published German object keep the native 404.
	 *
	 * @dataProvider german_target_negatives
	 * @param string $kind Fixture kind.
	 */
	public function test_unprefixed_german_target_ignores_ineligible_requests( string $kind ): void {
		$post   = new \WP_Post(
			(object) array(
				'ID'            => 42,
				'post_parent'   => 'parent' === $kind ? 9 : 0,
				'post_password' => 'protected' === $kind ? 'secret' : '',
			)
		);
		$second = new \WP_Post(
			(object) array(
				'ID'            => 43,
				'post_parent'   => 0,
				'post_password' => '',
			)
		);

		$server                    = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'post' === $kind ? 'POST' : 'GET';
		$_SERVER['REQUEST_URI']    = match ( $kind ) {
			'language' => '/de/',
			'prefixed' => '/de/about/',
			'multi'    => '/a/b/',
			default    => '/about/',
		};
		unset( $_SERVER['QUERY_STRING'] );
		try {
			WP_Mock::userFunction( 'is_404' )->andReturn( 'missing' !== $kind );
			WP_Mock::userFunction( 'is_admin' )->andReturn( false );
			WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
			WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing( static fn( string $value ): string => $value );
			WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( static fn( string $url, int $component = -1 ): mixed => parse_url( $url, $component ) );
			WP_Mock::userFunction( 'get_posts' )->andReturn( in_array( $kind, array( 'duplicate', 'shared_slug' ), true ) ? array( $post, $second ) : array( $post ) );
			WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( 'english' === $kind || 'shared_slug' === $kind ? 'en' : 'de', 'de' );
			WP_Mock::userFunction( 'get_permalink' )->with( $post )->andReturn( 'unprefixed_permalink' === $kind ? 'https://linker.test/about/' : 'https://linker.test/de/about/' );
			self::assertNull( ( new CrawlHygiene() )->unprefixed_german_target() );
			$this->assertConditionsMet();
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Request shapes that do not identify one published German object.
	 *
	 * @return list<array{string}>
	 */
	public static function german_target_negatives(): array {
		return array(
			array( 'missing' ),
			array( 'language' ),
			array( 'prefixed' ),
			array( 'multi' ),
			array( 'post' ),
			array( 'parent' ),
			array( 'protected' ),
			array( 'english' ),
			array( 'duplicate' ),
			array( 'shared_slug' ),
			array( 'unprefixed_permalink' ),
		);
	}

	/**
	 * Unprefixed German targets redirect permanently and cache only public destinations.
	 *
	 * @dataProvider german_redirect_requests
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param string $slug      Requested root slug.
	 * @param string $query     Raw query string, or empty.
	 * @param string $permalink Published German permalink without a query string.
	 * @param bool   $logged_in Whether a user is signed in.
	 * @param string $cache     Expected Cache-Control header.
	 */
	public function test_respond_redirects_unprefixed_german_targets_with_their_cache_scope( string $slug, string $query, string $permalink, bool $logged_in, string $cache ): void {
		$post = new \WP_Post(
			(object) array(
				'ID'            => 42,
				'post_parent'   => 0,
				'post_password' => '',
			)
		);

		$target                    = '' === $query ? $permalink : $permalink . '?' . $query;
		$server                    = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/' . $slug . '/';
		if ( '' === $query ) {
			unset( $_SERVER['QUERY_STRING'] );
		} else {
			$_SERVER['QUERY_STRING'] = $query;
		}
		try {
			WP_Mock::userFunction( 'is_attachment' )->andReturn( false );
			WP_Mock::userFunction( 'is_404' )->andReturn( true );
			WP_Mock::userFunction( 'is_admin' )->andReturn( false );
			WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
			WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( $logged_in );
			WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing( static fn( string $value ): string => $value );
			WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( static fn( string $url, int $component = -1 ): mixed => parse_url( $url, $component ) );
			WP_Mock::userFunction( 'get_posts' )->andReturn( array( $post ) );
			WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( 'de' );
			WP_Mock::userFunction( 'get_permalink' )->with( $post )->andReturn( $permalink );
			WP_Mock::userFunction( 'Linker\Commerce\Storefront\headers_sent' )->once()->andReturn( false );
			WP_Mock::userFunction( 'Linker\Commerce\Storefront\header' )->with( $cache )->once();
			WP_Mock::userFunction( 'wp_safe_redirect' )->with( $target, 301 )->once()->andReturn( false );
			( new CrawlHygiene() )->respond();
			$this->assertConditionsMet();
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Public pages, query-bearing policy pages and private account destinations.
	 *
	 * @return list<array{string,string,string,bool,string}>
	 */
	public static function german_redirect_requests(): array {
		return array(
			array( 'about', '', 'https://linker.test/de/about/', false, 'Cache-Control: public, max-age=3600' ),
			array( 'privacy', 'utm_source=newsletter', 'https://linker.test/de/datenschutz/', false, 'Cache-Control: public, max-age=3600' ),
			array( 'mein-konto', '', 'https://linker.test/de/mein-konto/', false, 'Cache-Control: private, no-store' ),
			array( 'about', 'key=abc123', 'https://linker.test/de/about/', false, 'Cache-Control: private, no-store' ),
			array( 'about', '', 'https://linker.test/de/about/', true, 'Cache-Control: private, no-store' ),
		);
	}
}
