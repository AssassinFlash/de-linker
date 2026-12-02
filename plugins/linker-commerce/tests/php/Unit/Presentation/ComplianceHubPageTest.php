<?php
/**
 * Visible SSR content for the EU grid guides.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ComplianceHubPage;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Check usable cards, filing steps and FAQs before JavaScript.
 *
 * @covers \Linker\Commerce\Presentation\ComplianceHubPage
 */
final class ComplianceHubPageTest extends TestCase {
	/** All ten native guides include their filing checklist and published document captions. */
	public function test_each_guide_renders_the_reviewed_edition(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		foreach ( array( 'en', 'de' ) as $lang ) {
			foreach ( ComplianceHubs::definitions() as $id => $pair ) {
				$hub = ComplianceHubs::copy( $id, $lang );
				$this->assertNotNull( $hub );
				$hub['models'] = array();
				$hub['pdfs']   = array(
					array(
						'url'   => 'https://linker.test/oem.pdf',
						'title' => 'EN 50549',
					),
				);
				$html          = ( new ComplianceHubPage() )->guide( $id, $lang, $hub );
				$doc           = new \DOMDocument();
				$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
				$xp = new \DOMXPath( $doc );
				$this->assertSame( $pair[ $lang ]['title'], $xp->evaluate( 'string(//h1)' ) );
				$this->assertSame( 4.0, $xp->evaluate( 'count(//*[@class="lk-ch-thresholds"]/article)' ) );
				$this->assertSame( 4.0, $xp->evaluate( 'count(//*[@class="lk-ch-steps"]//li)' ) );
				$this->assertSame( 1.0, $xp->evaluate( 'count(//details[@class="lk-ch-checklist"])' ) );
				$this->assertSame( (float) count( $hub['faqs'] ), $xp->evaluate( 'count(//*[@id="compliance-faq"]/details)' ) );
				$this->assertStringContainsString( 'target="_blank" rel="noopener">', $html );
				$this->assertStringContainsString( $hub['disclaimer'], $html );
			}
		}
	}
}
