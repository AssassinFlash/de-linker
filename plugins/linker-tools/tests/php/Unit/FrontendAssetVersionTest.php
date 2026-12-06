<?php
/**
 * Content versions on storefront entry scripts.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\Entries;
use Linker\Tools\Genie\EntryAssets;
use Linker\Tools\SiteChrome;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_Post;

/**
 * Versions passed to the storefront script registry.
 *
 * @covers \Linker\Tools\Genie\EntryAssets
 * @covers \Linker\Tools\Genie\Entries
 * @covers \Linker\Tools\SiteChrome
 */
final class FrontendAssetVersionTest extends TestCase {

	/** Published files use their first twelve MD5 digits. */
	public function test_file_version(): void {
		$file = dirname( __DIR__, 3 ) . '/assets/genie-loader.js';
		self::assertSame( substr( (string) md5_file( $file ), 0, 12 ), EntryAssets::file_version( $file ) );
		self::assertSame( '', EntryAssets::file_version( __DIR__ . '/missing.js' ) );
	}

	/** The catalogue loads its versioned search entry. */
	public function test_search_assets_version(): void {
		$plugin = $this->expect_script( 'search-ask' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_shop' )->andReturn( true );
		WP_Mock::userFunction( 'determine_locale' )->andReturn( 'en_US' );
		WP_Mock::userFunction( 'rest_url' )->andReturn( '/wp-json/linker/v1/catalog-search' );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		( new Entries( $plugin ) )->search_assets();
		$this->assertConditionsMet();
	}

	/** A page with switchable modules loads its versioned hover script. */
	public function test_marketing_hover_version(): void {
		$plugin = $this->expect_script( 'marketing-hover' );
		WP_Mock::userFunction( 'is_singular' )->with( 'page' )->andReturn( true );
		WP_Mock::userFunction( 'get_post' )->andReturn( new WP_Post( (object) array( 'post_content' => '<button class="lk-serve-tab">' ) ) );
		( new SiteChrome( $plugin ) )->assets();
		$this->assertConditionsMet();
	}

	/**
	 * Expect the content version for the packaged entry.
	 *
	 * @param string $name Script basename.
	 */
	private function expect_script( string $name ): string {
		$root   = dirname( __DIR__, 3 ) . '/';
		$plugin = $root . 'linker-tools.php';
		$path   = 'assets/' . $name . '.js';
		$ver    = substr( (string) md5_file( $root . $path ), 0, 12 );
		WP_Mock::userFunction( 'plugin_dir_path' )->with( $plugin )->andReturn( $root );
		WP_Mock::userFunction( 'plugins_url' )->with( $path, $plugin )->andReturn( '/' . $path );
		WP_Mock::userFunction( 'wp_enqueue_script' )->once()->with( 'linker-tools-' . $name, '/' . $path, array(), $ver, array( 'in_footer' => true ) );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'wp_add_inline_script' );
		return $plugin;
	}
}
