<?php
/**
 * Tests for the presentation module's hooks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\AccountLinks;
use Linker\Commerce\Presentation\AccountTemplates;
use Linker\Commerce\Presentation\BlogPostStyles;
use Linker\Commerce\Presentation\BlogShortcodes;
use Linker\Commerce\Presentation\CatalogueLinks;
use Linker\Commerce\Presentation\ComparePage;
use Linker\Commerce\Presentation\FamilyNavigation;
use Linker\Commerce\Presentation\LibraryPage;
use Linker\Commerce\Presentation\JournalTitles;
use Linker\Commerce\Presentation\LoginGate;
use Linker\Commerce\Presentation\Module;
use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Presentation\Shortcodes;
use Linker\Commerce\Presentation\WindPress;
use Linker\Commerce\Presentation\WindPressPageStyles;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\ProductView;
use Linker\Commerce\Storefront\SocialCards;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Mock\Matcher\AnyInstance;

/**
 * Tests for Module.
 *
 * @covers \Linker\Commerce\Presentation\Module
 */
final class ModuleTest extends TestCase {

	/** Draft quantities and report references must never seed another design. */
	public function test_draft_configurator_offers_only_current_unbound_equipment(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( static fn ( int $id ): string => 42 === $id ? 'draft' : 'publish' );
		WP_Mock::userFunction( 'get_the_terms' )->andReturnUsing(
			static fn ( int $id, string $taxonomy ): array => 'product_cat' === $taxonomy && 43 !== $id
				? array(
					(object) array(
						'term_id' => 1,
						'slug'    => 'inverters',
					),
				)
				: array()
		);
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution-configurator' )->andReturn( new \WP_Post( (object) array( 'ID' => 15 ) ) );
		WP_Mock::userFunction( 'get_permalink' )->with( 15 )->andReturn( 'https://example.test/solution-configurator/' );
		WP_Mock::userFunction( 'add_query_arg' )->once()->with(
			array(
				'step'       => 'equipment',
				'product_id' => '41',
			),
			'https://example.test/solution-configurator/'
		)->andReturn( 'https://example.test/solution-configurator/?step=equipment&product_id=41' );
		$line = static function ( int $id ): array {
			$product = \Mockery::mock( \WC_Product::class );
			$product->allows( 'get_id' )->andReturn( $id );
			$product->allows( 'is_visible' )->andReturn( 44 !== $id );
			return array(
				'product_id' => $id,
				'quantity'   => 7,
				'data'       => $product,
			);
		};
		ob_start();
		CatalogueLinks::draft_configurator( $line( 41 ) + array( \Linker\Commerce\Planning\DraftContents::LINE_META => 'report' ) );
		CatalogueLinks::draft_configurator( $line( 42 ) );
		CatalogueLinks::draft_configurator( $line( 43 ) );
		CatalogueLinks::draft_configurator( $line( 44 ) );
		$this->assertSame( '', ob_get_clean() );
		ob_start();
		CatalogueLinks::draft_configurator( $line( 41 ) );
		$link = (string) ob_get_clean();
		$this->assertStringContainsString( 'data-linker-draft-configure', $link );
		$this->assertStringContainsString( 'href="https://example.test/solution-configurator/?step=equipment&product_id=41"', $link );
	}

	/**
	 * Only Woo batch cleanup is skipped on an aborted public request.
	 *
	 * @dataProvider shutdown_requests
	 * @param int  $aborted Client connection status.
	 * @param bool $cron    Cron request.
	 * @param bool $admin   Administrative request.
	 * @param int  $removals Expected removals.
	 */
	public function test_guard_aborted_shutdown_queries( int $aborted, bool $cron, bool $admin, int $removals ): void {
		$scope   = \Mockery::mock( 'alias:Automattic\WooCommerce\Internal\BatchProcessing\BatchProcessingController' );
		$cleanup = \Closure::bind( static fn() => null, null, get_class( $scope ) );
		self::assertInstanceOf( \Closure::class, $cleanup );
		$other                            = static fn() => null;
		$previous                         = $GLOBALS['wp_filter']['shutdown'] ?? null;
		$callbacks                        = array( 10 => array( array( 'function' => $other ), array( 'function' => $cleanup ), array( 'function' => 'wp_ob_end_flush_all' ) ) );
		$GLOBALS['wp_filter']['shutdown'] = (object) array( 'callbacks' => $callbacks );
		try {
			WP_Mock::userFunction( 'Linker\Commerce\Presentation\connection_aborted' )->andReturn( $aborted );
			WP_Mock::userFunction( 'wp_doing_cron' )->andReturn( $cron );
			WP_Mock::userFunction( 'is_admin' )->andReturn( $admin );
			WP_Mock::userFunction( 'remove_action' )->with( 'shutdown', $cleanup, 10 )->times( $removals );
			( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->guard_aborted_shutdown_queries();
		} finally {
			if ( null === $previous ) {
				unset( $GLOBALS['wp_filter']['shutdown'] );
			} else {
				$GLOBALS['wp_filter']['shutdown'] = $previous;
			}
		}
	}

	/**
	 * Requests with Woo batch cleanup registered.
	 *
	 * @return array<string,array{int,bool,bool,int}>
	 */
	public static function shutdown_requests(): array {
		return array(
			'connected'     => array( 0, false, false, 0 ),
			'aborted'       => array( 1, false, false, 1 ),
			'aborted cron'  => array( 1, true, false, 0 ),
			'aborted admin' => array( 1, false, true, 0 ),
		);
	}

	/** Only public page reads receive the LiteSpeed noabort flag. */
	public function test_engineering_read_rules(): void {
		$module = new Module( new Shortcodes(), new LoginGate(), new WindPress() );
		$rules  = $module->engineering_read_rules( "RewriteEngine On\nRewriteRule . /index.php [L]" );
		self::assertStringContainsString( 'RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$', $rules );
		$pattern = '/^RewriteCond %\{REQUEST_URI\} !(\S+)\nRewriteCond %\{QUERY_STRING\} !(\S+)\nRewriteRule (\S+) - \[E=noabort:1\]$/m';
		if ( 1 !== preg_match( $pattern, $rules, $matches ) ) {
			self::fail( 'The public read conditions and LiteSpeed noabort rule must be applied together.' );
		}
		list( , $paths, $queries, $reads ) = $matches;
		foreach ( array( '', 'inverter-battery-compatibility/', 'de/wechselrichter-speicher-kompatibilitaet/goodwe/', 'solution/commercial-storage/', 'de/loesung/', 'de/loesung/gewerbespeicher/', 'de/hybridwechselrichter-vs-ac-speicher/', 'product/goodwe-gw100k-ht/' ) as $route ) {
			self::assertDoesNotMatchRegularExpression( '~' . $paths . '~', '/' . $route );
			self::assertMatchesRegularExpression( '~' . $reads . '~', $route );
		}
		foreach ( array( 'wp-admin/', 'wp-json/linker/v1/inquiry', 'wp-login.php', 'wp-cron.php', 'xmlrpc.php', 'contact/', 'de/kontakt/', 'proforma-request/', 'de/proforma-anfrage/', 'my-account/register/', 'de/mein-konto/' ) as $route ) {
			self::assertMatchesRegularExpression( '~' . $paths . '~', '/' . $route );
		}
		foreach ( array( 'system.webp', 'manual.PDF', 'index.php' ) as $file ) {
			self::assertDoesNotMatchRegularExpression( '~' . $reads . '~', $file );
		}
		self::assertDoesNotMatchRegularExpression( '~' . $queries . '~', 's=inverter' );
		foreach ( array( 'rest_route=/linker/v1/inquiry', 'lang=de&wc-ajax=checkout', 'add-to-cart=15' ) as $query ) {
			self::assertMatchesRegularExpression( '~' . $queries . '~', $query );
		}
	}

	/** EN/DE workbench tabs keep their native identity, labels and control target. */
	public function test_epc_stage_numbers_wrap_the_existing_label(): void {
		$module  = new Module( new Shortcodes(), new LoginGate(), new WindPress() );
		$open    = '<button aria-controls="desk-pane-0" class="lk-desk-tab-btn" data-index="0" id="desk-tab-0" role="tab">';
		$content = $open . '<span class="dot"></span> 01 · Auslegung &amp; Architektur</button>';
		$page    = '<main id="tv-solutions-developers-v1">';
		self::assertSame( $content, $module->epc_stage_numbers( $content ) );
		self::assertSame( $page . $open . '<span class="lk-stage-number">01</span> Auslegung &amp; Architektur</button></main>', $module->epc_stage_numbers( $page . $content . '</main>' ) );
	}

	/**
	 * Preload the typefaces that appear on the current first screen.
	 *
	 * @testWith [false]
	 *           [true]
	 * @param bool $article Whether this is a journal article.
	 */
	public function test_preloads_the_first_paint_font_weights( bool $article ): void {
		WP_Mock::userFunction( 'plugins_url' )->andReturn( '/fonts/' );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( $article );
		WP_Mock::userFunction( 'is_product' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		$resources = ( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->preload_resources( array() );
		$fonts     = array_map( 'basename', array_column( $resources, 'href' ) );
		$expected  = array( 'plus-jakarta-sans-400.woff2', 'plus-jakarta-sans-700.woff2' );
		if ( $article ) {
			$expected[] = 'dm-serif-display-400.woff2';
		}
		$this->assertSame( $expected, $fonts );
	}

	/** A singular page preloads its eager hero image, skipping site logos and lazy images. */
	public function test_preloads_the_eager_hero_image_of_a_page(): void {
		$srcset = '/barleben-640.webp 640w, /barleben.webp 1024w';
		$sizes  = '100vw';
		WP_Mock::userFunction( 'plugins_url' )->andReturn( '/fonts/' );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_product' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 110 );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 110, 'raw' )->andReturn(
			'<img class="tv-brand-logo" loading="eager" src="/logo.webp"><img loading="lazy" src="/lazy.webp"><div class="lk-hero-cap-bg"><img loading="eager" src="/barleben.webp" srcset="' . $srcset . '" sizes="' . $sizes . '"></div>'
		);
		$resources = ( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->preload_resources( array() );
		$image     = end( $resources );
		$this->assertIsArray( $image );
		$this->assertSame( 'image', $image['as'] );
		$this->assertSame( '/barleben.webp', $image['href'] );
		$this->assertSame( 'high', $image['fetchpriority'] );
		$this->assertSame( $srcset, $image['imagesrcset'] );
		$this->assertSame( $sizes, $image['imagesizes'] );
	}

	/** Pages with only lazy images emit no image preload. */
	public function test_pages_without_an_eager_image_emit_no_image_hint(): void {
		WP_Mock::userFunction( 'plugins_url' )->andReturn( '/fonts/' );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_product' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 110 );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 110, 'raw' )->andReturn( '<img class="tv-brand-logo" loading="eager" src="/logo.webp"><img loading="lazy" src="/lazy.webp">' );
		$resources = ( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->preload_resources( array() );
		$images    = array_filter( $resources, static fn ( array $entry ): bool => 'image' === $entry['as'] );
		$this->assertSame( array(), $images );
	}

	/** The first eager content image receives LCP hints without replacing authored attributes. */
	public function test_prioritize_eager_hero_image(): void {
		$module  = new Module( new Shortcodes(), new LoginGate(), new WindPress() );
		$content = '<p>Body</p><img src="/lazy.webp" loading="lazy"><img src="/hero.webp" loading="eager"><img src="/next.webp" loading="eager">';
		$lazy    = '<p>Body</p><img src="/lazy.webp" loading="lazy">';
		self::assertSame( $lazy, $module->prioritize_eager_hero_image( $lazy ) );
		$prioritized = $module->prioritize_eager_hero_image( $content );
		self::assertStringContainsString( '<img src="/hero.webp" loading="eager" fetchpriority="high" decoding="async">', $prioritized );
		self::assertStringContainsString( '<img src="/next.webp" loading="eager">', $prioritized );
		self::assertStringContainsString( '<img src="/lazy.webp" loading="lazy">', $prioritized );
		$authored = '<img src="/hero.webp" loading="eager" fetchpriority="low" decoding="sync">';
		self::assertSame( $authored, $module->prioritize_eager_hero_image( $authored ) );
	}

	/** The homepage hint carries exactly the candidates and slot size stored on the hero. */
	public function test_preloads_the_stored_homepage_hero(): void {
		$srcset = '/hero-600.webp 600w, /hero-768.webp 768w, /hero.webp 1024w';
		$sizes  = '(max-width: 600px) 384px, 100vw';
		WP_Mock::userFunction( 'plugins_url' )->andReturn( '/fonts/' );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 6913 );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 6913, 'raw' )->andReturn(
			'<img src="/logo.webp"><img class="lk-hero-media" src="/hero.webp" srcset="' . $srcset . '" sizes="' . $sizes . '">'
		);
		$resources = ( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->preload_resources( array() );
		$image     = end( $resources );
		$this->assertIsArray( $image );
		$this->assertSame( '/hero.webp', $image['href'] );
		$this->assertSame( $srcset, $image['imagesrcset'] );
		$this->assertSame( $sizes, $image['imagesizes'] );
	}

	/** Local Site Kit entry points carry their bundled fingerprint in the cache key. */
	public function test_site_kit_script_versions(): void {
		$directory = 'https://linker.test/wp-content/plugins/google-site-kit/dist/assets/js/';
		WP_Mock::userFunction( 'plugins_url' )->with( 'google-site-kit/dist/assets/js/' )->andReturn( $directory );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn ( string $key, string $value, string $url ): string => $url . '?' . $key . '=' . $value );
		$module = new Module( new Shortcodes(), new LoginGate(), new WindPress() );
		foreach ( array(
			'googlesitekit-consent-mode'                   => '755f1678e260138d789e',
			'googlesitekit-events-provider-content-events' => '6b04077d00f0d606ba42',
			'googlesitekit-events-provider-woocommerce'    => '86c5a3ff303665006998',
		) as $handle => $hash ) {
			$src = $directory . $handle . '-' . $hash . '.js';
			$this->assertSame( $src . '?ver=' . $hash, $module->version_fingerprinted_scripts( $src, $handle ) );
			$versioned = $src . '?ver=existing';
			$this->assertSame( $versioned, $module->version_fingerprinted_scripts( $versioned, $handle ) );
			$third_party = str_replace( 'linker.test', 'example.org', $src );
			$this->assertSame( $third_party, $module->version_fingerprinted_scripts( $third_party, $handle ) );
		}
	}

	/**
	 * Only the rendered main picture participates in responsive image preloading.
	 *
	 * @dataProvider gallery_preloads
	 * @param bool                 $is_pdp  Whether Woo is rendering a product.
	 * @param string               $gallery Actual LiveCanvas gallery markup.
	 * @param array<string,string> $hint    The selected image resource, or no hint.
	 */
	public function test_preloads_only_the_rendered_main_image( bool $is_pdp, string $gallery, array $hint ): void {
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://linker.test/fonts/' );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_product' )->andReturn( $is_pdp );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( false );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- LiveCanvas's rendered dynamic template.
		$GLOBALS['lc_main_html'] = '<img class="pdp-brand-logo" src="/logo.png">' . $gallery;
		try {
			$resources = ( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->preload_resources( array() );
			$images    = array_values( array_filter( $resources, static fn ( array $entry ): bool => 'image' === $entry['as'] ) );
			$this->assertSame( $hint ? array( $hint ) : array(), $images );
		} finally {
			unset( $GLOBALS['lc_main_html'] );
		}
	}

	/** WordPress attachment candidates, gallery fallback and empty galleries.
	 *
	 * @return array<string,array{bool,string,array<string,string>}>
	 */
	public static function gallery_preloads(): array {
		return array(
			'responsive featured image' => array(
				true,
				'<img class="pdp-gallery-main" src="/original.jpg" srcset="/small.jpg 300w, /original.jpg 800w" sizes="(max-width: 768px) 100vw, 667px">',
				array(
					'as'            => 'image',
					'href'          => '/original.jpg',
					'fetchpriority' => 'high',
					'imagesrcset'   => '/small.jpg 300w, /original.jpg 800w',
					'imagesizes'    => '(max-width: 768px) 100vw, 667px',
				),
			),
			'first gallery attachment'  => array(
				true,
				'<img class="pdp-gallery-main" src="/gallery-only.jpg" sizes="100vw">',
				array(
					'as'            => 'image',
					'href'          => '/gallery-only.jpg',
					'fetchpriority' => 'high',
				),
			),
			'empty product gallery'     => array( true, '<div class="pdp-gallery-empty">Photography in preparation</div>', array() ),
			'other page'                => array( false, '<img class="pdp-gallery-main" src="/embedded.jpg">', array() ),
		);
	}

	/** The standalone native draft also receives the saved-quantity guard. */
	public function test_cart_loads_account_interactions(): void {
		WP_Mock::userFunction( 'is_account_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_checkout' )->andReturn( false );
		WP_Mock::userFunction( 'is_cart' )->andReturn( true );
		WP_Mock::userFunction( 'is_wc_endpoint_url' )->andReturn( false );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://example.test/assets/' );
		WP_Mock::userFunction( 'wp_enqueue_script' )->once()->with(
			'linker-draft-quantities',
			'https://example.test/assets/draft-quantities.js',
			array(),
			substr( (string) md5_file( dirname( __DIR__, 4 ) . '/assets/draft-quantities.js' ), 0, 12 ),
			true
		);
		WP_Mock::userFunction( 'wp_enqueue_script' )->once()->with(
			'linker-account-ui',
			'https://example.test/assets/account-ui.js',
			array( 'linker-draft-quantities' ),
			substr( (string) md5_file( dirname( __DIR__, 4 ) . '/assets/account-ui.js' ), 0, 12 ),
			true
		);
		( new Module( new Shortcodes(), new LoginGate(), new WindPress() ) )->enqueue_account_scripts();
		$this->assertConditionsMet();
	}

	/**
	 * The module's hooks, and no other: the shortcodes of the three page
	 * families (the product and checkout shortcodes, the comparison page's
	 * table and chip, the library page's two registers), the login gate's
	 * filter, the WindPress provider, and the comparison page's address
	 * normalizer, selection script and chip. WP_Mock's strict mode fails the
	 * run on any further hook — there is deliberately no body_class filter
	 * left, because the sf-account-page body class had no consumer after the
	 * storefront CSS was retired.
	 */
	public function test_register_adds_exactly_the_module_hooks(): void {
		$shortcodes = new Shortcodes();
		$gate       = new LoginGate();
		$windpress  = new WindPress();
		$compare    = new ComparePage();
		$library    = new LibraryPage();
		$account    = new AccountTemplates();
		$blog       = new BlogShortcodes();
		$products   = new ProductShortcodes(
			new ProductFilters(),
			new ProductView(),
		);
		$module     = new Module( $shortcodes, $gate, $windpress, $products, $compare, $library, $account, $blog );

		// Data shortcodes across the product, checkout, comparison,
		// library, account and blog families, including the product's configurator
		// entry and the FAQ section's scoped rows.
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_pdp_family_cards', array( $products->cards, 'pdp_family_cards' ) )->once();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_products_equipment_index', array( $products, 'products_equipment_index' ) )->once();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_site_directory', array( \Linker\Commerce\Presentation\SiteDirectoryPage::class, 'render' ) )->once();
		WP_Mock::userFunction( 'add_shortcode' )->with( 'linker_blog_categories', array( $blog, 'categories_nav' ) )->once();
		WP_Mock::userFunction( 'add_shortcode', array( 'times' => 98 ) );
		WP_Mock::expectFilterAdded( 'the_content', array( \Linker\Commerce\Presentation\CommercialUtilityRouting::class, 'inject' ), 9 );
		WP_Mock::expectActionAdded( 'woocommerce_after_cart_item_name', array( CatalogueLinks::class, 'draft_configurator' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_related_products', array( \Linker\Commerce\Presentation\EquipmentNavigation::class, 'related' ), 10, 3 );
		WP_Mock::expectFilterAdded( 'woocommerce_loop_add_to_cart_args', array( $products, 'loop_cart_attributes' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'wc_get_template', array( $account, 'template' ), 20, 2 );
		WP_Mock::expectFilterAdded( 'pre_get_document_title', array( $blog, 'empty_search_title' ), 60 );
		WP_Mock::expectActionAdded( 'template_redirect', array( $blog, 'redirect_chester_archive' ), -1 );
		WP_Mock::expectFilterAdded( 'seopress_disable_archives_redirect_url', array( $blog, 'archive_destination' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_my_account_my_orders_query', array( $account, 'orders_query' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_checkout_redirect_empty_cart', array( $gate, 'keep_empty_checkout' ) );
		WP_Mock::expectFilterAdded( 'f!windpress/core/cache:compile.providers', array( $windpress, 'providers' ) );
		WP_Mock::expectFilterAdded( 'f!windpress/integration/livecanvas/compile:get_contents.render', array( $windpress, 'render_raw' ), 10, 2 );
		WP_Mock::expectFilterAdded(
			'wp_get_attachment_image_attributes',
			array( $products, 'related_image_attributes' ),
			10,
			3,
		);
		WP_Mock::expectActionAdded( 'template_redirect', array( $compare, 'canonical_address' ), 5 );
		WP_Mock::expectActionAdded( 'wp_head', array( $library, 'print_schema' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( \Linker\Commerce\Presentation\LibraryIndexEndpoint::class, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( \Linker\Commerce\Presentation\FamilyCardsEndpoint::class, 'register' ) );
		$families     = new AnyInstance( FamilyNavigation::class );
		$family_hooks = array(
			array( 'action', 'template_redirect', 'redirect', 0 ),
			array( 'filter', 'seopress_titles_canonical', 'canonical', 10 ),
			array( 'filter', 'seopress_titles_paged_rel', 'page_links', 10 ),
			array( 'filter', 'pll_translation_url', 'translated_page', 55 ),
			array( 'filter', 'seopress_titles_title', 'paged_title', 50 ),
			array( 'filter', 'pre_get_document_title', 'paged_title', 50 ),
			array( 'filter', 'pll_rel_hreflang_attributes', 'hreflangs', 20 ),
		);
		$registered   = array_fill_keys( array_column( $family_hooks, 1 ), 0 );
		foreach ( $family_hooks as list( $type, $hook, $method, $priority ) ) {
			$responder = WP_Mock::onHookAdded( $hook, $type )->with( array( $families, $method ), $priority, 'pll_translation_url' === $hook ? 2 : 1 );
			self::assertInstanceOf( \WP_Mock\HookedCallbackResponder::class, $responder );
			$responder->perform(
				static function () use ( &$registered, $hook ): void {
					++$registered[ $hook ];
				}
			);
		}
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $compare, 'assets' ) );
		WP_Mock::expectActionAdded( 'wp_footer', array( $compare, 'standing_chip' ) );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $module, 'enqueue_product_scripts' ) );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $module, 'enqueue_account_scripts' ) );
		$planner_links = 0;
		$account_hook  = WP_Mock::onHookAdded( 'wp_enqueue_scripts', 'action' )->with( array( new AnyInstance( AccountLinks::class ), 'planner_links' ), 10, 1 );
		self::assertInstanceOf( \WP_Mock\HookedCallbackResponder::class, $account_hook );
		$account_hook->perform(
			static function () use ( &$planner_links ): void {
				++$planner_links;
			}
		);
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( \Linker\Commerce\Presentation\LegalNavigation::class, 'enqueue' ) );
		WP_Mock::expectFilterAdded( 'the_content', array( \Linker\Commerce\Presentation\LegalNavigation::class, 'protect_markup' ), 0 );
		WP_Mock::expectFilterAdded( 'the_content', array( \Linker\Commerce\Presentation\LegalNavigation::class, 'restore_wpautop' ), 11 );
		WP_Mock::expectActionAdded( 'wp_head', array( \Linker\Commerce\Presentation\ExternalAuthorityProof::class, 'print_styles' ), 28 );
		WP_Mock::expectFilterAdded( 'the_content', array( \Linker\Commerce\Presentation\ExternalAuthorityProof::class, 'append_page_sections' ), 14 );

		WP_Mock::expectActionAdded( 'init', array( JournalTitles::class, 'register' ) );
		WP_Mock::expectFilterAdded( 'the_content', array( $module, 'epc_stage_numbers' ), 8 );
		WP_Mock::expectFilterAdded( 'the_content', array( $module, 'prioritize_eager_hero_image' ), 9 );
		WP_Mock::expectFilterAdded( 'lc_modify_header_content', array( $module, 'header_menu' ) );
		WP_Mock::expectFilterAdded( 'mod_rewrite_rules', array( $module, 'engineering_read_rules' ) );
		WP_Mock::expectActionAdded( 'shutdown', array( $module, 'guard_aborted_shutdown_queries' ), 0 );
		WP_Mock::expectFilterAdded( 'wp_preload_resources', array( $module, 'preload_resources' ) );
		WP_Mock::expectFilterAdded( 'script_loader_src', array( $module, 'version_fingerprinted_scripts' ), 20, 2 );
		WP_Mock::expectActionAdded( 'after_setup_theme', array( $module, 'disable_woo_product_gallery' ), 99 );
		WP_Mock::expectActionAdded( 'wp', array( $module, 'position_related_price' ) );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $module, 'trim_woo_assets' ), 31 );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'style_loader_src', array( new AnyInstance( WindPressPageStyles::class ), 'stable_tailwind_cache_version' ), 20, 2 );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( WindPressPageStyles::class, 'enqueue_global' ), 30 );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_css_cache.before', WindPressPageStyles::class, 'before_cache' );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_css_cache.after', WindPressPageStyles::class, 'after_cache' );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_play_cdn.before', WindPressPageStyles::class, 'before_cache' );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_play_cdn.after', WindPressPageStyles::class, 'after_cache' );
		$this->expect_action_on_any( 'init', BlogPostStyles::class, 'register_meta' );
		$this->expect_action_on_any( 'wp_after_insert_post', BlogPostStyles::class, 'persist_extracted_styles', 5, 2 );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_css_cache.after', BlogPostStyles::class, 'print_post_css', 20 );
		$this->expect_action_on_any( 'a!windpress/core/runtime:enqueue_play_cdn.after', BlogPostStyles::class, 'print_post_css', 20 );
		$this->expect_action_on_any( 'wp_head', BlogPostStyles::class, 'print_post_css', 1000010 );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'pre_kses', array( new AnyInstance( BlogPostStyles::class ), 'filter_pre_kses_inputs' ), 10, 2 );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'wp_insert_post_data', array( new AnyInstance( BlogPostStyles::class ), 'extract_inline_styles' ), 5, 3 );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'wp_kses_allowed_html', array( new AnyInstance( BlogPostStyles::class ), 'allowed_post_html' ), 10, 2 );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'safe_style_css', array( new AnyInstance( BlogPostStyles::class ), 'allowed_inline_css' ) );
		// @phpstan-ignore argument.type (WP_Mock matches the registered instance.)
		WP_Mock::expectFilterAdded( 'the_content', array( new AnyInstance( BlogPostStyles::class ), 'stamp_local_image_dimensions' ), 12 );
		$cards = new AnyInstance( SocialCards::class );
		// @phpstan-ignore argument.type (WP_Mock matches array callbacks with AnyInstance.)
		WP_Mock::expectActionAdded( 'wp_head', array( $cards, 'domain_verification' ), 1 );
		// @phpstan-ignore argument.type (WP_Mock matches array callbacks with AnyInstance.)
		WP_Mock::expectActionAdded( 'wp_head', array( $cards, 'not_found_card' ), 1 );
		WP_Mock::expectFilterAdded( 'seopress_social_twitter_card_site', '__return_empty_string' );
		foreach ( array(
			'seopress_social_og_type'              => 'open_graph_type',
			'site_icon_meta_tags'                  => 'site_icons',
			'seopress_social_twitter_card_summary' => 'summary',
			'seopress_social_og_thumb'             => 'open_graph',
			'seopress_social_twitter_card_thumb'   => 'twitter_image',
			'seopress_social_twitter_card_creator' => 'creator',
		) as $hook => $method ) {
			// @phpstan-ignore argument.type (WP_Mock matches array callbacks with AnyInstance.)
			WP_Mock::expectFilterAdded( $hook, array( $cards, $method ), 10, in_array( $method, array( 'summary', 'creator' ), true ) ? 0 : 1 );
		}
		foreach ( array( 'seopress_social_og_title', 'seopress_social_twitter_card_title', 'seopress_social_og_desc', 'seopress_social_twitter_card_desc' ) as $hook ) {
			// @phpstan-ignore argument.type (WP_Mock matches array callbacks with AnyInstance.)
			WP_Mock::expectFilterAdded( $hook, array( $cards, 'front_page_copy' ), 45 );
		}
		$module->register();
		self::assertSame( 1, $planner_links );
		self::assertSame( array_fill_keys( array_column( $family_hooks, 1 ), 1 ), $registered );

		$this->assertConditionsMet();
	}
}
