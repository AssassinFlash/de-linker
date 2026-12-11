<?php
/**
 * Dedicated page route and closed discovery surface.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Landing;

use Linker\Commerce\Landing\SolutionLandingPage;
use Linker\Commerce\Storefront\AgentMarkdown;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Exercise the virtual route and its discovery boundary.
 *
 * @covers \Linker\Commerce\Landing\SolutionLandingPage
 */
final class SolutionLandingPageTest extends TestCase {

	/** Both languages own exactly one spelling and its redirect. */
	public function test_only_the_two_canonical_paths_and_slash_redirects_match(): void {
		foreach ( array(
			'de' => '/de/lp/projektanfrage',
			'en' => '/lp/project-inquiry',
		) as $surface => $path ) {
			$this->assertSame( $surface, SolutionLandingPage::surface( $path ) );
			$this->assertSame( $surface, SolutionLandingPage::surface( $path . '/' ) );
			$this->assertNull( SolutionLandingPage::surface( $path . '//' ) );
			$this->assertNull( SolutionLandingPage::surface( $path . '/subpage/' ) );
		}
		$this->assertNull( SolutionLandingPage::surface( '/de/lp/project-inquiry/' ) );
		$this->assertNull( SolutionLandingPage::surface( '/project-inquiry/' ) );
	}

	/**
	 * Preserve the exact campaign query across the redirect.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_missing_slash_redirects_without_decoding_or_reordering(): void {
		$previous = $_SERVER;
		try {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$uri                       = '/de/lp/projektanfrage?utm_term=a%2Bb&gclid=x.Y&gbraid=A~b';
			WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
			WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( 'strtolower' );
			WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
			WP_Mock::userFunction( 'trailingslashit' )->andReturn( 'https://linker.test/' );
			WP_Mock::userFunction( 'wp_safe_redirect' )
				->once()->with( 'https://linker.test/de/lp/projektanfrage/?utm_term=a%2Bb&gclid=x.Y&gbraid=A~b', 301 )
				->andThrow( new \RuntimeException( 'redirect sent' ) );
			$method = new \ReflectionMethod( SolutionLandingPage::class, 'serve' );
			$this->expectExceptionMessage( 'redirect sent' );
			$method->invoke( new SolutionLandingPage(), $uri, '/de/lp/projektanfrage', 'de' );
		} finally {
			$_SERVER = $previous; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Restore the test process.
		}
	}

	/** Even a future subpage under either reserved prefix cannot advertise Markdown. */
	public function test_discovery_removes_markdown_from_both_landing_namespaces(): void {
		$previous = $_SERVER;
		try {
			WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
			WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
			WP_Mock::userFunction( 'trailingslashit' )->andReturn( 'https://linker.test/' );
			WP_Mock::userFunction( 'esc_url_raw' )->andReturnArg( 0 );
			foreach ( array( '/lp/project-inquiry/?format=md', '/de/lp/weitere/' ) as $url ) {
				$_SERVER['REQUEST_URI'] = $url;
				$this->assertSame(
					array( '<https://linker.test/.well-known/ard.json>; rel="ard"' ),
					( new AgentMarkdown() )->archive_links( array( '<https://linker.test/?format=md>; rel="alternate"; type="text/markdown"' ) )
				);
			}
		} finally {
			$_SERVER = $previous;
		}
	}
}
