<?php
/**
 * Frontend styles emitted around the WindPress cache.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\WindPressPageStyles;
use Linker\Commerce\Presentation\WindPressVolume;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Public component stylesheet selection.
 *
 * @covers \Linker\Commerce\Presentation\WindPressPageStyles
 */
final class WindPressPageStylesTest extends TestCase {

	/**
	 * The compiled rules determine the version in the stylesheet URL.
	 *
	 * @dataProvider compiled_styles
	 * @param string $css  Complete published file.
	 * @param string $body Rules that contribute to the version.
	 */
	public function test_stable_tailwind_cache_version_ignores_header_timestamp_comment( string $css, string $body ): void {
		$dir   = sys_get_temp_dir() . '/linker-tailwind-' . uniqid();
		$cache = $dir . '/windpress/cache';
		$file  = $cache . '/tailwind.css';
		$base  = 'https://linker.test/uploads/windpress/cache/tailwind.css?lang=de';
		$src   = $base . '&ver=1700000000';
		mkdir( $cache, 0777, true );
		file_put_contents( $file, $css );
		try {
			WP_Mock::userFunction( 'wp_get_upload_dir' )->andReturn( array( 'basedir' => $dir ) );
			WP_Mock::userFunction( 'remove_query_arg' )->with( 'ver', $src )->andReturn( $base );
			WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn ( $key, $value, $url ) => $url . '&' . $key . '=' . $value );
			$styles = new WindPressPageStyles();
			self::assertSame( $base . '&ver=' . substr( md5( $body ), 0, 12 ), $styles->stable_tailwind_cache_version( $src, 'windpress-cached' ) );
		} finally {
			unlink( $file );
			rmdir( $cache );
			rmdir( dirname( $cache ) );
			rmdir( $dir );
		}
	}


	/** The consent sheet is published and loaded on every frontend page. */
	public function test_enqueue_global_uses_the_published_consent_sheet(): void {
		$dir  = sys_get_temp_dir() . '/linker-consent-style-' . uniqid();
		$file = $dir . '/windpress/cache/linker/consent.css';
		mkdir( dirname( $file ), 0777, true );
		file_put_contents( $file, '.cky-consent-container { bottom: 0; }' );
		$hash = substr( (string) md5_file( $file ), 0, 12 );
		WP_Mock::userFunction( 'wp_get_upload_dir' )->once()->andReturn(
			array(
				'basedir' => $dir,
				'baseurl' => 'https://linker.test/uploads',
			)
		);
		WP_Mock::userFunction( 'wp_enqueue_style' )->once()->with(
			'linker-volume-consent',
			'https://linker.test/uploads/windpress/cache/linker/consent.css',
			array(),
			$hash
		);
		try {
			( new WindPressPageStyles() )->enqueue_global();
			self::assertFileExists( $file );
		} finally {
			unlink( $file );
			rmdir( dirname( $file ) );
			rmdir( dirname( dirname( $file ) ) );
			rmdir( dirname( dirname( dirname( $file ) ) ) );
			rmdir( $dir );
		}
	}

	/** Compilations with equivalent rules and edits to the rules themselves.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function compiled_styles(): array {
		$body = ".site { color: red; }\n";
		$edit = ".site { color: blue; }\n";
		$line = "/*! license */ .site { color: blue; } /* theme */\n";
		return array(
			'first compilation'   => array( "/*! generated 1700000000 */\n" . $body, $body ),
			'next compilation'    => array( "/*! generated 1700000123 */\r\n" . $body, $body ),
			'edited rules'        => array( "/*! generated 1700000123 */\n" . $edit, $edit ),
			'no banner'           => array( $body, $body ),
			'rules on first line' => array( $line, $line ),
		);
	}

	/** A cached five-column layout must never render current equipment cards. */
	public function test_equipment_cards_use_current_source_when_public_copy_is_stale_or_missing(): void {
		$dir     = sys_get_temp_dir() . '/linker-cards-' . uniqid();
		$path    = $dir . '/windpress/cache/linker';
		$asset   = 'content/windpress/model-links.css';
		$url     = 'https://linker.test/plugins/linker-commerce/' . $asset;
		$version = substr( (string) md5_file( WindPressVolume::path() . '/model-links.css' ), 0, 12 );
		WP_Mock::userFunction( 'wp_get_upload_dir' )->andReturn(
			array(
				'basedir' => $dir,
				'baseurl' => 'https://linker.test/uploads',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( new WP_Post( (object) array( 'post_content' => '[linker_solution_products scope="residential"]' ) ) );
		foreach ( array( 'is_shop', 'is_product_taxonomy', 'is_cart', 'is_checkout', 'is_account_page', 'is_front_page', 'is_home', 'is_category', 'is_search', 'is_404', 'is_singular' ) as $query ) {
			WP_Mock::userFunction( $query )->andReturn( false );
		}
		WP_Mock::userFunction( 'plugins_url' )->with( $asset, dirname( __DIR__, 4 ) . '/linker-commerce.php' )->andReturn( $url );
		WP_Mock::userFunction( 'wp_enqueue_style' )->twice()->with( 'linker-volume-model-links', $url, array(), $version );
		WP_Mock::userFunction( 'wp_print_styles' )->twice()->with( array( 'linker-volume-model-links' ) );
		mkdir( $path, 0777, true );
		try {
			( new WindPressPageStyles() )->before_cache();
			self::assertFileDoesNotExist( $path . '/model-links.css' );
			$old = '.lk-model-links{grid-template-columns:repeat(5,1fr)}';
			file_put_contents( $path . '/model-links.css', $old );
			( new WindPressPageStyles() )->before_cache();
			self::assertStringEqualsFile( $path . '/model-links.css', $old );
		} finally {
			if ( file_exists( $path . '/model-links.css' ) ) {
				unlink( $path . '/model-links.css' );
			}
			rmdir( $path );
			rmdir( dirname( $path ) );
			rmdir( dirname( $path, 2 ) );
			rmdir( $dir );
		}
	}

	/** An unrelated stylesheet or a missing local cache keeps its registered URL. */
	public function test_only_versions_the_published_tailwind_cache(): void {
		$styles = new WindPressPageStyles();
		$src    = '/uploads/windpress/cache/tailwind.css?ver=123';
		$other  = '/uploads/windpress/cache/linker/pdp.css?ver=456';
		WP_Mock::userFunction( 'wp_get_upload_dir' )->once()->andReturn( array( 'basedir' => __DIR__ ) );
		self::assertSame( $src, $styles->stable_tailwind_cache_version( $src, 'other-handle' ) );
		self::assertSame( $other, $styles->stable_tailwind_cache_version( $other, 'windpress-cached' ) );
		self::assertSame( $src, $styles->stable_tailwind_cache_version( $src, 'windpress-cached' ) );
	}

	/**
	 * The visible consumer chooses the published stylesheet, including pages
	 * that mount a shortcode outside its usual permalink.
	 *
	 * @dataProvider pages
	 * @param string        $native  WordPress or Woo query.
	 * @param string        $body    Page content.
	 * @param string        $render  Active LiveCanvas template result.
	 * @param array<string> $before Files before the common cache.
	 * @param array<string> $after  Files after it.
	 */
	public function test_page_loads_its_volume_styles( string $native, string $body, string $render, array $before, array $after ): void {
		$dir  = sys_get_temp_dir() . '/linker-volume-' . uniqid();
		$path = $dir . '/windpress/cache/linker';
		mkdir( $path, 0777, true );
		foreach ( array_merge( $before, $after ) as $file ) {
			if ( 'model-links.css' === $file ) {
				copy( WindPressVolume::path() . '/' . $file, $path . '/' . $file );
			} else {
				file_put_contents( $path . '/' . $file, $file );
			}
		}

		$post = new WP_Post( (object) array( 'post_content' => $body ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'wp_get_upload_dir' )->andReturn(
			array(
				'baseurl' => 'https://linker.test/uploads',
				'basedir' => $dir,
			)
		);
		foreach ( array( 'is_shop', 'is_product_taxonomy', 'is_cart', 'is_checkout', 'is_account_page', 'is_front_page', 'is_home', 'is_category', 'is_search', 'is_404' ) as $query ) {
			WP_Mock::userFunction( $query )->andReturn( $query === $native );
		}
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn ( string $type ): bool => $type === $native );
		$emitted = array();
		WP_Mock::userFunction( 'wp_enqueue_style' )->andReturnUsing(
			function ( string $handle, string $url, array $dependencies, string $version ) use ( &$emitted ): void {
				$file      = basename( $url );
				$emitted[] = $file;
				$this->assertSame( 'https://linker.test/uploads/windpress/cache/linker/' . $file, $url );
				$hash = 'model-links.css' === $file ? md5_file( WindPressVolume::path() . '/' . $file ) : md5( $file );
				$this->assertSame( substr( (string) $hash, 0, 12 ), $version );
			}
		);
		foreach ( array( 'living-proof', 'home-configurator' ) as $module ) {
			if ( ! in_array( $module . '.css', $after, true ) ) {
				continue;
			}
			$asset = 'assets/' . $module . '.js';
			$url   = 'https://linker.test/' . $asset;
			WP_Mock::userFunction( 'plugins_url' )->with( $asset, dirname( __DIR__, 4 ) . '/linker-commerce.php' )->andReturn( $url );
			WP_Mock::userFunction( 'wp_enqueue_script' )->once()->with(
				'linker-' . $module,
				$url,
				array(),
				substr( (string) md5_file( dirname( __DIR__, 4 ) . '/' . $asset ), 0, 12 ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
		WP_Mock::userFunction( 'wp_print_styles' )->andReturn( null );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This is the active LiveCanvas template's global.
		$GLOBALS['lc_main_html'] = $render;
		try {
			$styles = new WindPressPageStyles();
			$styles->before_cache();
			$this->assertSame( $before, $emitted );
			$emitted = array();
			$styles->after_cache();
			$this->assertSame( $after, $emitted );
		} finally {
			unset( $GLOBALS['lc_main_html'] );
			foreach ( array_merge( $before, $after ) as $file ) {
				unlink( $path . '/' . $file );
			}
			rmdir( $path );
			rmdir( dirname( $path ) );
			rmdir( dirname( $path, 2 ) );
			rmdir( $dir );
		}
	}

	/** Published native pages, template assignments and custom mounts.
	 *
	 * @return array<string,array{string,string,string,list<string>,list<string>}>
	 */
	public static function pages(): array {
		return array(
			'current homepage'         => array( 'is_front_page', '', '<section id="home-a"><div data-lk-launchbar></div></section>', array(), array( 'marketing-rhythm.css', 'home-bundle.css', 'capability-cards.css', 'app-details.css', 'reference-photo-scenes.css' ) ),
			'home showcase'            => array( 'is_front_page', '', '<section id="configurator-showcase"><a href="/solution-configurator/" data-linker-planner-entry>Plan</a></section>', array(), array( 'marketing-rhythm.css', 'home-bundle.css', 'home-configurator.css', 'capability-cards.css', 'app-details.css', 'reference-photo-scenes.css' ) ),
			'custom showcase'          => array( '', '<section id="configurator-showcase">', '', array(), array( 'home-configurator.css' ) ),

			'product category'         => array( 'is_product_taxonomy', '', '', array( 'model-links.css', 'products-mounts.css', 'products.css', 'storefront.css' ), array() ),
			'site directory shortcode' => array( '', '[linker_site_directory]', '', array(), array( 'site-directory.css' ) ),
			'rendered site directory'  => array( '', '', '<div id="linker-site-directory">', array(), array( 'site-directory.css' ) ),
			'expert profile'           => array( '', '[linker_expert_profile]', '', array(), array( 'expert-profile.css' ) ),
			'compliance hub'           => array( '', '[linker_eu_grid_compliance_hub topic="zerez-id-nelev-4"]', '', array(), array( 'compliance-hub.css' ) ),
			'matrix body'              => array( '', '[linker_compatibility_matrix]', '', array( 'compatibility-matrix.css', 'model-links.css' ), array() ),
			'matrix link only'         => array( '', '[linker_compatibility_matrix_link]', '', array(), array() ),
			'translated FAQ'           => array( '', '', '<div id="linker-faq-page">', array( 'faq.css' ), array() ),
			'product detail'           => array( 'product', '', '', array( 'pdp.css', 'model-links.css', 'storefront.css' ), array() ),
			'solution engineering'     => array( '', '[linker_solution_matrices scope="hub"]', '', array( 'model-links.css' ), array( 'solution-matrices.css' ) ),
			'solution product links'   => array( '', '[linker_solution_products scope="utility"]', '', array( 'model-links.css' ), array() ),
			'native search'            => array( 'is_search', '', '', array( 'blog-search.css' ), array( 'journal.css' ) ),
			'contact shortcode'        => array( '', '[linker_contact_form]', '', array( 'inquiry-forms.css', 'contact-card.css' ), array( 'contact-journal.css' ) ),
			'guest approval gate'      => array( '', '<section class="linker-gate">', '', array( 'auth.css' ), array() ),
			'account endpoint'         => array( 'is_account_page', '', '', array( 'account.css', 'auth.css', 'inquiry-forms.css', 'storefront.css' ), array() ),
			'planner inside post'      => array( 'post', '[linker_planner]', '', array( 'inquiry-forms.css', 'model-links.css', 'blog.css', 'contact-invitation.css' ), array( 'planner.css', 'planner-equipment.css', 'planner-report.css', 'planner-site-energy.css', 'roof-studio.css' ) ),
			'translated services'      => array( '', '<main id="service-redesign">', '', array(), array( 'service-intro.css', 'marketing-rhythm.css', 'capability-cards.css', 'app-details.css' ) ),
			'installer stage controls' => array( '', '<main id="installer-journal">', '', array(), array( 'service-intro.css', 'marketing-rhythm.css', 'capability-cards.css', 'app-details.css' ) ),
			'utility application dots' => array( '', '<main id="tv-utility-page-v1">', '', array(), array( 'service-intro.css', 'marketing-rhythm.css', 'utility-journal.css', 'utility-middle.css', 'solution-matrices.css' ) ),
			'about inline'             => array( '', '<main id="about-journal"><style data-site-css="about-journal.css">', '', array(), array( 'marketing-rhythm.css', 'app-details.css', 'reference-photo-scenes.css' ) ),
			'about published'          => array( '', '<main id="about-journal">', '', array(), array( 'marketing-rhythm.css', 'app-details.css', 'reference-photo-scenes.css', 'about-journal.css', 'mobile-photo-topics.css' ) ),
			'solutions published'      => array( '', '<main id="tv-solution-v1">', '', array(), array( 'marketing-rhythm.css', 'solution-journal.css', 'capability-cards.css', 'app-details.css', 'solution-matrices.css' ) ),
			'living shorts'            => array( '', '[linker_living_shorts scene="home"]', '', array(), array( 'living-proof.css' ) ),
			'tool walkthrough'         => array( '', '[linker_tool_walkthrough]', '', array(), array( 'living-proof.css' ) ),
			'journal spotlight'        => array( '', '[linker_journal_spotlight]', '', array(), array( 'living-proof.css' ) ),
			'rendered living proof'    => array( '', '', '<section id="living-proof-guides">', array(), array( 'living-proof.css' ) ),
			'no component'             => array( '', '<p>Legal notice</p>', '', array(), array() ),
		);
	}

	/** A compound title must not widen the single-column article header on phones. */
	public function test_article_titles_fit_the_mobile_grid(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/blog.css' );
		self::assertMatchesRegularExpression( '/\.reader-head\s*\{[^}]*grid-template-columns:\s*minmax\(0,\s*1fr\)/', $css );
		self::assertMatchesRegularExpression( '/\.tv-blog-single-hero-title\s*\{[^}]*overflow-wrap:\s*anywhere/', $css );
	}

	/** Editorial tables may carry their own minimum width in the article HTML. */
	public function test_fixed_width_tables_scroll_inside_their_wrapper(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/blog.css' );
		self::assertStringContainsString( 'div:has(> table[style*="min-width"]) { max-width: 100%; overflow-x: auto; }', $css );
	}
}
