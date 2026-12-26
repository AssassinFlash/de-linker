<?php
/**
 * Bilingual cabinet films and project tool entry points.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use DOMDocument;
use DOMXPath;
use Linker\Commerce\Presentation\LivingProofSurfaces;
use Linker\Commerce\Tests\TestCase;
use Linker\Commerce\Tests\Unit\Storefront\EngineeringCopyTest;
use WP_Mock;
use WP_Post;

/** Cabinet destinations, recording sources and localized tool calls to action.
 *
 * @covers \Linker\Commerce\Presentation\LivingProofSurfaces
 */
final class LivingProofSurfacesTest extends TestCase {
	/**
	 * A Pylontech film goes live independently of the page publication.
	 *
	 * @dataProvider short_options
	 * @param string $lang   Edition.
	 * @param string $option Published film option.
	 * @param string $link   Expected cabinet destination.
	 * @param string $icon   Play or specification link.
	 * @param string $tag    Cabinet status.
	 */
	public function test_pylontech_film_and_product_link( string $lang, string $option, string $link, string $icon, string $tag ): void {
		$this->render_context( $lang );
		WP_Mock::userFunction( 'get_option' )->with( 'linker_pylontech_l260_short_url', '' )->andReturn( $option );
		if ( '' === $option ) {
			$this->destination( 'pylontech-optim-us-l260-omni', 'product', 11, $lang, $link );
		}
		$profile = 'https://linker.test/' . $lang . '/chester-john/';
		$scope   = 'https://linker.test/' . $lang . '/capability/';
		$this->destination( 'about/chester-john', 'page', 25, $lang, $profile );
		$this->destination( 'about/capability', 'page', 26, $lang, $scope );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 82 );
		WP_Mock::userFunction( 'get_permalink' )->with( 82 )->andReturn( 'https://linker.test/' );
		$page = $this->markup( LivingProofSurfaces::shorts() );
		self::assertSame( 2.0, $page->evaluate( 'count(//a[@href="' . $profile . '"])' ) );
		self::assertSame( 1.0, $page->evaluate( 'count(//a[@href="' . $scope . '"])' ) );
		$card = '//article[.//strong[text()="Pylontech L260-OMNI"]]';
		self::assertSame( 0.0, $page->evaluate( 'count(//img[not(normalize-space(@alt))])' ) );
		self::assertStringContainsString( 'CHS3', (string) $page->evaluate( 'string(//button[@data-lp-short="0"]/img/@alt)' ) );
		self::assertStringContainsString( 'GoodWe BAT 112.6', (string) $page->evaluate( 'string(//button[@data-lp-short="1"]/img/@alt)' ) );
		self::assertStringContainsString( 'Pylontech L260-OMNI', (string) $page->evaluate( 'string(//button[@data-lp-short="2"]/img/@alt)' ) );
		self::assertStringContainsString( 'de' === $lang ? 'Belgien' : 'Belgium', (string) $page->evaluate( 'string(//img[@data-lp-poster]/@alt)' ) );
		self::assertStringContainsString( 'ET50', (string) $page->evaluate( 'string(//button[@data-yt-id="T1gocp2tH34"]//img/@alt)' ) );
		self::assertDoesNotMatchRegularExpression( EngineeringCopyTest::INVENTORY_COPY, $page->evaluate( 'string(.)' ) );
		self::assertSame( $link, $page->evaluate( 'string(' . $card . '//a/@href)' ) );
		self::assertSame( $icon, $page->evaluate( 'string(' . $card . '//a)' ) );
		self::assertSame( $tag, $page->evaluate( 'string(' . $card . '//span[contains(@class, "lp-tag-pill")])' ) );
		self::assertSame( 4.0, $page->evaluate( 'count(//video[@preload="none"][@data-poster][not(@poster)][descendant::source[@data-src][@type="video/webm"]][descendant::source[@data-src][@type="video/mp4"]])' ) );
		self::assertSame( 0.0, $page->evaluate( 'count(//source[@src] | //video[@src] | //iframe)' ) );
	}

	/** Published and scheduled films in both editions.
	 *
	 * @return list<array{string,string,string,string,string}>
	 */
	public static function short_options(): array {
		$film = 'https://www.youtube.com/shorts/xyz123';
		return array(
			array( 'en', '', 'https://example.org/product/pylontech-optim-us-l260-omni/', '↗', 'PREMIERES 15:00 CST' ),
			array( 'de', '', 'https://example.org/de/produkt/pylontech-optim-us-l260-omni/', '↗', 'START 15:00 CST' ),
			array( 'en', $film, $film, '▶', 'CABINET WALKTHROUGH' ),
			array( 'de', $film, $film, '▶', 'SCHRANK-EINBLICK' ),
		);
	}

	/**
	 * The initial tool step has the same localized recording and destination on both screens.
	 *
	 * @dataProvider tool_editions
	 * @param string $lang     Edition.
	 * @param int    $selected Page default.
	 * @param string $media    Recording stem.
	 * @param string $cta      Active desktop CTA.
	 */
	public function test_default_tool( string $lang, int $selected, string $media, string $cta ): void {
		$this->render_context( $lang );
		$paths = array( 'solution-configurator', 'inverter-battery-compatibility', 'goodwe-lx-c101-10', 'contact' );
		$links = array();
		foreach ( $paths as $i => $path ) {
			$links[ $i ] = 'https://example.org/' . $lang . '/destination-' . $i . '/';
			$this->destination( $path, 2 === $i ? 'product' : 'page', $i + 1, $lang, $links[ $i ] );
		}
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 82 );
		WP_Mock::userFunction( 'get_permalink' )->with( 82 )->andReturn( 'https://example.org/' . $lang . '/services-support/' );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing(
			static function ( array $args, string $url ): string {
				return $url . '?' . http_build_query( $args );
			}
		);
		$page = $this->markup( LivingProofSurfaces::tools( array( 'default_step' => (string) $selected ) ) );
		self::assertSame( 2.0, $page->evaluate( 'count(//img[contains(@src, "chester-john.webp") and contains(@alt, "Chester John")])' ) );
		self::assertDoesNotMatchRegularExpression( EngineeringCopyTest::INVENTORY_COPY, $page->evaluate( 'string(.)' ) );
		self::assertSame( 2.0, $page->evaluate( 'count(//button[@data-lp-step="' . $selected . '"][@aria-pressed="true"])' ) );
		if ( 3 === $selected ) {
			self::assertSame( 2.0, $page->evaluate( 'count(//a[@data-lp-tool-url][contains(@href, "/destination-3/")][contains(@href, "intent=project")])' ) );
		} else {
			self::assertSame( 2.0, $page->evaluate( 'count(//a[@data-lp-tool-url][contains(@href, "/destination-' . $selected . '/")])' ) );
		}
		self::assertSame( $cta, $page->evaluate( 'string(//a[@data-lp-tool-url][@data-lp-copy="cta"])' ) );
		self::assertSame( 2.0, $page->evaluate( 'count(//div[contains(@class, "lp-tool-expert")]//a[contains(@href, "intent=project")] | //a[contains(@class, "lp-mobile-expert")][contains(@href, "intent=project")])' ) );
		$stem = '/assets/living-proof/tools-v2/' . $media . '-' . $lang;
		self::assertSame( 2.0, $page->evaluate( 'count(//video[@data-poster="' . $stem . '.webp"][not(@poster)][descendant::source[@data-src="' . $stem . '.webm"]][descendant::source[@data-src="' . $stem . '.mp4"]])' ) );
		self::assertSame( 0.0, $page->evaluate( 'count(//source[@src] | //video[@src])' ) );
	}

	/** Scene-specific steps on the services and about pages.
	 *
	 * @return list<array{string,int,string,string}>
	 */
	public static function tool_editions(): array {
		return array(
			array( 'en', 2, 'step3-genie', 'Try Genie on Product Page ↗' ),
			array( 'de', 3, 'step4-quotation', 'Projektanfrage senden ↗' ),
		);
	}

	/**
	 * Edition and escaping functions used by the shortcode templates.
	 *
	 * @param string $lang Public edition.
	 */
	private function render_context( string $lang ): void {
		WP_Mock::userFunction( 'determine_locale' )->andReturn( 'de' === $lang ? 'de_DE_formal' : 'en_US' );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn( string $path ): string => '/' . $path );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'esc_attr__' )->andReturnArg( 0 );
		WP_Mock::passthruFunction( 'sanitize_hex_color' );
		WP_Mock::passthruFunction( 'wp_kses' );
		foreach ( array( 'esc_html', 'esc_attr', 'esc_url' ) as $fn ) {
			WP_Mock::userFunction( $fn )->andReturnUsing( 'htmlspecialchars' );
		}
	}

	/**
	 * Resolve a real page or product lookup through Polylang's requested edition.
	 *
	 * @param string $slug      Canonical slug.
	 * @param string $post_type Page or product.
	 * @param int    $id        Canonical ID.
	 * @param string $lang      Current edition.
	 * @param string $link      Expected permalink.
	 */
	private function destination( string $slug, string $post_type, int $id, string $lang, string $link ): void {
		$lookup = WP_Mock::userFunction( 'get_page_by_path' );
		$args   = 'product' === $post_type ? array( $slug, OBJECT, 'product' ) : array( $slug );
		$lookup->with( ...$args )->andReturn( new WP_Post( (object) array( 'ID' => $id ) ) );
		$twin = 'de' === $lang ? $id + 100 : $id;
		WP_Mock::userFunction( 'pll_get_post' )->with( $id, $lang )->andReturn( $twin );
		WP_Mock::userFunction( 'get_permalink' )->with( $twin )->andReturn( $link );
		if ( 'page' === $post_type ) {
			$public = new WP_Post(
				(object) array(
					'ID'            => $twin,
					'post_type'     => 'page',
					'post_status'   => 'publish',
					'post_password' => '',
				)
			);
			WP_Mock::userFunction( 'get_post' )->with( $twin )->andReturn( $public );
			WP_Mock::userFunction( 'get_the_title' )->with( $twin )->andReturn( $slug );
		}
	}

	/**
	 * Parse the emitted markup in its real encoding.
	 *
	 * @param string $html Rendered section.
	 */
	private function markup( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}
}
