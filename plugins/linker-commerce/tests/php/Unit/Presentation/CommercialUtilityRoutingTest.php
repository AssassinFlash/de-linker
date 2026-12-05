<?php
/**
 * Tests for commercial cabinet and utility-scale project routing.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\CommercialUtilityRouting;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Public cabinet and utility-scale routes in both site languages.
 *
 * @covers \Linker\Commerce\Presentation\CommercialUtilityRouting
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class CommercialUtilityRoutingTest extends TestCase {

	private const PAGE = '<div id="tv-cs-page-v1"><section class="lk-sec lk-sec-slate" id="authorized-hardware"></section><section class="lk-sec" id="engineering-tools"></section></div>';

	/**
	 * Both editions place a single link between the hardware and engineering tools.
	 *
	 * @testWith ["en_US", "/solution/utility-storage/", "30 kW – 500 kWh · C&I Cabinet Systems", "Explore Utility-Scale & Container BESS →"]
	 *           ["de_DE_formal", "/de/loesung/grossspeicher/", "30 kW – 500 kWh · C&I-Schranksysteme", "Zu Batteriegroßspeicher & Container-BESS →"]
	 *
	 * @param string $locale Page locale.
	 * @param string $url    Localized destination.
	 * @param string $title  Cabinet heading.
	 * @param string $label  Link label.
	 */
	public function test_capacity_tiers( string $locale, string $url, string $title, string $label ): void {
		$de = 'de_DE_formal' === $locale;
		WP_Mock::userFunction( 'get_locale' )->andReturn( $locale );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution/utility-storage' )->once()->andReturn( new WP_Post( (object) array( 'ID' => 1755 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 1755, $de ? 'de' : 'en' )->andReturn( $de ? 6917 : 1755 );
		WP_Mock::userFunction( 'get_permalink' )->with( $de ? 6917 : 1755 )->andReturn( $url );
		WP_Mock::passthruFunction( 'esc_url' );

		$html = CommercialUtilityRouting::inject( self::PAGE );
		$dom  = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );
		$xp      = new \DOMXPath( $dom );
		$routing = '//*[@id="utility-scale-routing"]';
		$cta     = $routing . '//a[@class="lk-ci-utility-cta"]';

		self::assertSame( 1.0, $xp->evaluate( 'count(' . $routing . ')' ) );
		self::assertSame( 'authorized-hardware', $xp->evaluate( 'string(' . $routing . '/preceding-sibling::*[1]/@id)' ) );
		self::assertSame( 'engineering-tools', $xp->evaluate( 'string(' . $routing . '/following-sibling::*[1]/@id)' ) );
		self::assertSame( $title, $xp->evaluate( 'string(' . $routing . '//h2[1])' ) );
		self::assertSame( $url, $xp->evaluate( 'string(' . $cta . '/@href)' ) );
		self::assertSame( $label, $xp->evaluate( 'string(' . $cta . ')' ) );
		self::assertSame( '', $xp->evaluate( 'string(' . $cta . '/@rel)' ) );
		self::assertSame( $html, CommercialUtilityRouting::inject( $html ) );
	}

	/** A shared engineering-tools section on another page cannot trigger the banner. */
	public function test_both_page_markers_are_required(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->never();
		foreach ( array( 'tv-cs-page-v1', 'engineering-tools' ) as $marker ) {
			$html = str_replace( $marker, 'different-section', self::PAGE );
			self::assertSame( $html, CommercialUtilityRouting::inject( $html ) );
		}
	}

	/** A missing utility translation keeps the commercial page intact. */
	public function test_missing_translation(): void {
		WP_Mock::userFunction( 'get_locale' )->andReturn( 'de_DE_formal' );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution/utility-storage' )->andReturn( new WP_Post( (object) array( 'ID' => 1755 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 1755, 'de' )->andReturn( 0 );
		self::assertSame( self::PAGE, CommercialUtilityRouting::inject( self::PAGE ) );
	}
}
