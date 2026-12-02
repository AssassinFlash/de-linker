<?php
/**
 * Visible SSR content for the EU grid guides.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ComplianceHubPage;
use Linker\Commerce\Presentation\DirectInquiryLink;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Check usable cards, filing steps and FAQs before JavaScript.
 *
 * @covers \Linker\Commerce\Presentation\ComplianceHubPage
 */
final class ComplianceHubPageTest extends TestCase {
	/**
	 * The inquiry header and guide actions use the same title as the published guide.
	 *
	 * @dataProvider boundary_editions
	 * @param string $lang   Guide language.
	 * @param string $old    Stored WordPress title.
	 * @param string $title  Reviewed guide title.
	 */
	public function test_boundary_inquiry_title( string $lang, string $old, string $title ): void {
		$this->plain_text();
		$pages   = ComplianceHubs::definitions();
		$topic   = 'de-at-ch-dk-compliance-boundaries';
		$edition = $pages[ $topic ][ $lang ];
		$path    = $pages['overview'][ $lang ]['slug'] . '/' . $edition['slug'];
		$post    = new \WP_Post(
			(object) array(
				'ID'           => 123,
				'post_type'    => 'page',
				'post_name'    => $edition['slug'],
				'post_content' => $edition['content'],
				'post_title'   => $old,
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_page_uri' )->with( $post )->andReturn( $path );
		WP_Mock::userFunction( 'get_permalink' )->with( 123 )->andReturn( '/' . $path . '/' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$this->assertSame( $title, DirectInquiryLink::context( 'header' )['title'] );
		$hub = ComplianceHubs::copy( $topic, $lang );
		$this->assertNotNull( $hub );
		$hub['models'] = array();
		$hub['pdfs']   = array();
		$html          = ( new ComplianceHubPage() )->guide( $topic, $lang, $hub );
		$this->assertStringContainsString( 'data-linker-direct-inquiry', $html );
		$this->assertDoesNotMatchRegularExpression( '/Honest Certificate|ehrliche Zertifikatsgrenzen/iu', $html );
	}

	/** Stored and reviewed titles for the two native guide pages.
	 *
	 * @return array<string,array{string,string,string}>
	 */
	public static function boundary_editions(): array {
		return array(
			'English' => array( 'en', 'Honest Certificate Boundaries', 'DE / AT / CH / DK Grid Compliance & CN 2026 Scope' ),
			'Deutsch' => array( 'de', 'Ehrliche Zertifikatsgrenzen', 'DE / AT / CH / DK Netzkonformität & EU-KN 2026' ),
		);
	}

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
				$this->assertSame( 1.0, $xp->evaluate( 'count(//*[@class="lk-inquiry-handoff"]/div[@class="lk-handoff-copy"]/h2)' ) );
				$this->assertSame( 2.0, $xp->evaluate( 'count(//*[@class="lk-inquiry-handoff"]/div[@class="lk-inquiry-actions"]/a)' ) );
				$this->assertDoesNotMatchRegularExpression( '/\b0\s+(?:standalone|hosted|hinterlegte|matched|ZEREZ|certs|Zertifikate|PDFs)\b|91 published models/iu', $html );
			}
		}
	}

	/** Published models drive both row thumbnails and their own inquiry context. */
	public function test_referenced_model_thumbnail_and_quote(): void {
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing( static fn( string $value ): string => htmlspecialchars( $value, ENT_QUOTES ) );
		WP_Mock::passthruFunction( 'strip_shortcodes' );
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$hub = ComplianceHubs::copy( 'vde-ar-n-4105-vs-4110', 'en' );
		$this->assertNotNull( $hub );
		$context       = array(
			'surface'    => 'compliance-model',
			'product_id' => 101,
			'title'      => 'GoodWe GW29.999K-ETA-G20',
			'sku'        => 'DLK-GOODWE-GW29999KETAG20',
			'thumb_url'  => '/media/eta.webp',
			'url'        => '/product/goodwe-eta/',
		);
		$hub['models'] = array(
			$context + array(
				'context' => $context,
				'model'   => 'GW29.999K-ETA-G20',
				'brand'   => 'GoodWe',
				'rating'  => '29.999 kW',
				'status'  => 'hosted_vde',
			),
		);
		$hub['pdfs']   = array();
		$html          = ( new ComplianceHubPage() )->guide( 'vde-ar-n-4105-vs-4110', 'en', $hub );
		$doc           = new \DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xp     = new \DOMXPath( $doc );
		$button = $xp->evaluate( 'string(//*[@class="lk-ch-models"]//article//button/@data-linker-direct-inquiry)' );
		$this->assertSame( $context, json_decode( $button, true ) );
		$this->assertSame( 0.0, $xp->evaluate( 'count(//*[@class="lk-ch-models"]//a//button)' ) );
		$this->assertSame( '/media/eta.webp', $xp->evaluate( 'string(//table//th[@scope="row"]//img[@width="40" and @alt="" and @loading="lazy" and @decoding="async"]/@src)' ) );
		$this->assertSame( 0.0, $xp->evaluate( 'count(//*[@aria-labelledby="lk-ch-vde_4105_vs_4110_rules"]//table//img)' ) );
		$this->assertStringNotContainsString( 'Quick quote', ( new \Linker\Commerce\Storefront\AgentMarkdown() )->html_to_markdown( null, $html ) );
		$zerez = ComplianceHubs::copy( 'zerez-id-nelev-4', 'en' );
		$this->assertNotNull( $zerez );
		$zerez['models']   = $hub['models'];
		$zerez['models'][] = array_replace(
			$hub['models'][0],
			array(
				'model'     => 'HS2-10K-T2-X',
				'thumb_url' => '/media/hs2.webp',
			)
		);
		$zerez['pdfs']     = array();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . ( new ComplianceHubPage() )->guide( 'zerez-id-nelev-4', 'en', $zerez ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$series = new \DOMXPath( $doc );
		$this->assertSame( '/media/eta.webp', $series->evaluate( 'string(//th[contains(., "GoodWe ETA-G20")]//img/@src)' ) );
		$this->assertSame( 0.0, $series->evaluate( 'count(//th[contains(., "GoodWe EHA-G20")]//img)' ) );
		$this->assertSame( '/media/hs2.webp', $series->evaluate( 'string(//th[contains(., "SAJ HS2-T2-X")]//img/@src)' ) );
	}

	/** The AC connection label must not substitute a battery image for the named transfer equipment. */
	public function test_customs_row_uses_switchgear_thumbnail(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$hub = ComplianceHubs::copy( 'de-at-ch-dk-compliance-boundaries', 'en' );
		$this->assertNotNull( $hub );
		$models        = array(
			'GW112.6-BAT-AC-G10' => '/battery.webp',
			'GW125K-STS-G10'     => '/switch.webp',
		);
		$hub['models'] = array();
		foreach ( $models as $code => $url ) {
			$model           = array(
				'model'     => $code,
				'thumb_url' => $url,
				'title'     => $code,
				'brand'     => 'GoodWe',
				'sku'       => $code,
				'url'       => '/product/' . $code,
				'rating'    => '',
				'status'    => '',
			);
			$hub['models'][] = $model + array( 'context' => $model );
		}
		$hub['pdfs'] = array();
		$doc         = new \DOMDocument();
		$doc->loadHTML( ( new ComplianceHubPage() )->guide( 'de-at-ch-dk-compliance-boundaries', 'en', $hub ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$xp = new \DOMXPath( $doc );
		$this->assertSame( '/switch.webp', $xp->evaluate( 'string(//th[contains(., "STS/ATS")]//img/@src)' ) );
	}
}
