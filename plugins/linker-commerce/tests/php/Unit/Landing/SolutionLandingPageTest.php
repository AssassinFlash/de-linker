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

	/** Only exact canonical and legacy spellings belong to the landing page. */
	public function test_surface_matches_only_registered_paths(): void {
		foreach ( array(
			'/commercial-energy-storage'  => 'en',
			'/de/gewerbespeicher-systeme' => 'de',
			'/lp/project-inquiry'         => 'en',
			'/de/lp/projektanfrage'       => 'de',
		) as $path => $surface ) {
			$this->assertSame( $surface, SolutionLandingPage::surface( $path ) );
			$this->assertSame( $surface, SolutionLandingPage::surface( $path . '/' ) );
			$this->assertNull( SolutionLandingPage::surface( $path . '//' ) );
			$this->assertNull( SolutionLandingPage::surface( $path . '/subpage/' ) );
		}
		foreach ( array( '/de/lp/project-inquiry/', '/lp/other/', '/project-inquiry/', '/solution/commercial-storage/', '/de/loesung/gewerbespeicher/' ) as $path ) {
			$this->assertNull( SolutionLandingPage::surface( $path ) );
		}
	}

	/**
	 * Paths accepted by the public request hook and their expected redirect, if any.
	 *
	 * @return list<array{string, string|null}>
	 */
	public static function campaign_requests(): array {
		return array(
			array( '/commercial-energy-storage/', null ),
			array( '/de/gewerbespeicher-systeme/', null ),
			array( '/commercial-energy-storage', '/commercial-energy-storage/' ),
			array( '/de/gewerbespeicher-systeme', '/de/gewerbespeicher-systeme/' ),
			array( '/lp/project-inquiry/', '/commercial-energy-storage/' ),
			array( '/lp/project-inquiry', '/commercial-energy-storage/' ),
			array( '/de/lp/projektanfrage/', '/de/gewerbespeicher-systeme/' ),
			array( '/de/lp/projektanfrage', '/de/gewerbespeicher-systeme/' ),
		);
	}

	/**
	 * Check the HTTP status and exact Location at the WordPress dispatch boundary.
	 *
	 * @dataProvider campaign_requests
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string      $path     Incoming path.
	 * @param string|null $redirect Expected redirect destination, or null for HTTP 200.
	 */
	public function test_campaign_request( string $path, ?string $redirect ): void {
		$query                     = '?utm_term=a%2Bb+PV&gclid=x.Y&gbraid=A~b&wbraid=c&utm_term=O\'Reilly+Solar&utm_content=cost$band&utm_term=%C3%96&empty=';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = $path . $query;
		WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( 'strtolower' );
		WP_Mock::userFunction( 'Linker\Commerce\Landing\header' )->once()->with( 'X-Robots-Tag: noindex' );
		WP_Mock::userFunction( 'Linker\Commerce\Landing\header' )->with( 'Referrer-Policy: strict-origin' );
		if ( null === $redirect ) {
			WP_Mock::userFunction( 'status_header' )->once()->with( 200 )->andThrow( new \RuntimeException( 'response sent' ) );
		} else {
			WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
			WP_Mock::userFunction( 'trailingslashit' )->andReturn( 'https://linker.test/' );
			WP_Mock::userFunction( 'Linker\Commerce\Landing\header' )->once()->with( 'Location: https://linker.test' . $redirect . $query, true, 301 )->andThrow( new \RuntimeException( 'response sent' ) );
		}
		WP_Mock::userFunction( 'Linker\Commerce\Landing\add_filter' )->once()->with( 'cky_current_language', \Mockery::type( \Closure::class ) );
		WP_Mock::userFunction( 'Linker\Commerce\Landing\add_filter' )->once()->with( 'do_parse_request', \Mockery::capture( $dispatch ), -20 );
		( new SolutionLandingPage() )->register();
		$this->assertIsCallable( $dispatch );
		$this->expectExceptionMessage( 'response sent' );
		$dispatch( true );
	}

	/** Even a future subpage under either reserved prefix cannot advertise Markdown. */
	public function test_discovery_removes_markdown_from_both_landing_namespaces(): void {
		$previous = $_SERVER;
		try {
			WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
			WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
			WP_Mock::userFunction( 'trailingslashit' )->andReturn( 'https://linker.test/' );
			WP_Mock::userFunction( 'esc_url_raw' )->andReturnArg( 0 );
			foreach ( array( '/commercial-energy-storage/?format=md', '/de/gewerbespeicher-systeme?format=md', '/lp/project-inquiry/?format=md', '/de/lp/projektanfrage/', '/de/lp/weitere/' ) as $url ) {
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
