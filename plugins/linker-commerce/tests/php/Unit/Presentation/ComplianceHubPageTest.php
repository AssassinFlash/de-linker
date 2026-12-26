<?php
/**
 * Visible SSR content for the EU grid guides.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ComplianceHubPage;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\DirectInquiryLink;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Check usable cards, filing steps and FAQs before JavaScript.
 *
 * @covers \Linker\Commerce\Presentation\ComplianceHubPage
 */
final class ComplianceHubPageTest extends TestCase {
	/** Provide the canonical site root for toolkit PDF links on compliance guides. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' )->byDefault();
	}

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
		$context = DirectInquiryLink::context( 'header' );
		$this->assertSame( $title, ComplianceHubs::title_for_page( $post ) );
		$this->assertSame( $title, $context['title'] );
		$this->assertSame( '/' . $path . '/', $context['url'] );
		$message = 'Hello Linker team, I would like a project quote for ' . $title . '.';
		$this->assertSame( $message, DirectInquiryLink::message( $context ) );
		$this->assertStringContainsString(
			'class="linker-whatsapp lk-wa-pill" href="https://wa.me/8613312892178?text=' . rawurlencode( $message ) . '"',
			ContactChannels::shortcode( array( 'style' => 'pill' ) )
		);
		$hub = ComplianceHubs::copy( $topic, $lang );
		$this->assertNotNull( $hub );
		$hub['models'] = array();
		$hub['pdfs']   = array();
		$html          = ( new ComplianceHubPage() )->guide( $topic, $lang, $hub );
		$this->assertStringContainsString( 'data-linker-direct-inquiry', $html );
		$this->assertDoesNotMatchRegularExpression( '/Honest Certificate|ehrliche Zertifikatsgrenzen/iu', $html );
	}

	/** The model card carries its own localized product, independent of the guide query. */
	public function test_model_uses_one_product_snapshot_for_chat_and_quote(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->never();
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->once()->with( 514, 'woocommerce_thumbnail' )->andReturn( '/uploads/a.jpg' );
		$item = Mockery::mock( WC_Product::class );
		$item->expects( 'get_id' )->andReturn( 14 );
		$item->expects( 'get_sku' )->andReturn( 'DLK-M14' );
		$item->expects( 'get_image_id' )->andReturn( 514 );
		$item->expects( 'get_name' )->andReturn( 'PV &amp; Speicher' );
		$item->expects( 'get_permalink' )->andReturn( '/de/produkt/m14/' );
		WP_Mock::userFunction( 'wc_get_product' )->with( 14 )->once()->andReturn( $item );
		$record = array(
			'model'              => 'M14',
			'brand'              => 'SAJ',
			'locale_product_ids' => array( 'de' => 14 ),
		);
		$models = ComplianceHubs::resolve_models( array( 'M14' ), 'de', array( 'products' => array( $record ) ) );
		$this->assertSame(
			array(
				'surface'    => 'compliance-model',
				'product_id' => 14,
				'sku'        => 'DLK-M14',
				'title'      => 'PV & Speicher',
				'thumb_url'  => '/uploads/a.jpg',
				'url'        => '/de/produkt/m14/',
			),
			$models[0]['context']
		);
		$html = DirectInquiryLink::actions( 'Anfrage', $models[0]['context'], '/de/kontakt/' );
		$this->assertStringContainsString( 'href="/de/kontakt/" data-linker-direct-inquiry=', $html );
		$this->assertStringContainsString( 'href="https://wa.me/8613312892178?text=' . rawurlencode( 'Hello Linker team, I have a question about PV & Speicher (Item DLK-M14).' ) . '"', $html );
	}

	/** Private pages must never enter a link sent to the external chat desk. */
	public function test_private_page_and_outline_keep_the_generic_greeting(): void {
		$this->plain_text();
		$post = new \WP_Post(
			(object) array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => 'Private project',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( $post );
		WP_Mock::userFunction( 'get_permalink' )->never();
		$url = 'href="https://wa.me/8613312892178?text=' . rawurlencode( 'Hello Linker team, I would like to discuss a solar storage inquiry.' ) . '"';
		$this->assertStringContainsString( $url, ContactChannels::shortcode( array( 'style' => 'pill' ) ) );
		$this->assertStringContainsString( $url, ContactChannels::shortcode( array( 'style' => 'outline' ) ) );
		$this->assertStringContainsString( $url, ContactChannels::shortcode( '' ) );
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
		$this->assertSame( 'GoodWe GW29.999K-ETA-G20', $xp->evaluate( 'string(//*[@class="lk-ch-photo"]/img/@alt)' ) );
		$this->assertSame( $context, json_decode( $button, true ) );
		$this->assertSame( 0.0, $xp->evaluate( 'count(//*[@class="lk-ch-models"]//a//button)' ) );
		$this->assertSame( '/media/eta.webp', $xp->evaluate( 'string(//table//th[@scope="row"]//img[@width="40" and @alt="GoodWe GW29.999K-ETA-G20" and @loading="lazy" and @decoding="async"]/@src)' ) );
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

	/** Only the ZEREZ-ID and EnWG § 14a guides mount their bilingual PDF strips, which also carry into Markdown. */
	public function test_compliance_guides_mount_bilingual_toolkit_pdfs(): void {
		$this->plain_text();
		WP_Mock::passthruFunction( 'strip_shortcodes' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$suites = array(
			'zerez-id-nelev-4'            => array(
				'section_id' => 'zerez-toolkit-guide',
				'en'         => array(
					'primary' => 'https://linker.test/downloads/engineering-toolkit/linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf',
					'alt'     => 'https://linker.test/downloads/engineering-toolkit/linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf',
				),
				'de'         => array(
					'primary' => 'https://linker.test/downloads/engineering-toolkit/linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf',
					'alt'     => 'https://linker.test/downloads/engineering-toolkit/linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf',
				),
			),
			'enwg-14a-solarspitzengesetz' => array(
				'section_id' => 'enwg-14a-toolkit-guide',
				'en'         => array(
					'primary' => 'https://linker.test/downloads/engineering-toolkit/linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf',
					'alt'     => 'https://linker.test/downloads/engineering-toolkit/linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf',
				),
				'de'         => array(
					'primary' => 'https://linker.test/downloads/engineering-toolkit/linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf',
					'alt'     => 'https://linker.test/downloads/engineering-toolkit/linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf',
				),
			),
		);
		foreach ( $suites as $topic => $spec ) {
			$section_id = $spec['section_id'];
			foreach ( array( 'en', 'de' ) as $lang ) {
				$urls = $spec[ $lang ];
				$hub  = ComplianceHubs::copy( $topic, $lang );
				$this->assertNotNull( $hub );
				$hub['models'] = array();
				$hub['pdfs']   = array();
				$html          = ( new ComplianceHubPage() )->guide( $topic, $lang, $hub );
				$doc           = new \DOMDocument();
				$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
				$xp = new \DOMXPath( $doc );
				$this->assertSame( 1.0, $xp->evaluate( 'count(//section[@id="' . $section_id . '" and contains(@class,"lk-ch-toolkit")])' ) );
				$this->assertSame( $urls['primary'], $xp->evaluate( 'string(//section[@id="' . $section_id . '"]//a[contains(@class,"lk-ch-toolkit-cta")]/@href)' ) );
				$this->assertSame( $urls['alt'], $xp->evaluate( 'string(//section[@id="' . $section_id . '"]//a[contains(@class,"lk-ch-toolkit-alt")]/@href)' ) );
				$markdown = ( new \Linker\Commerce\Storefront\AgentMarkdown() )->html_to_markdown( null, $html );
				$this->assertStringContainsString( $urls['primary'], $markdown );
				$this->assertStringContainsString( $urls['alt'], $markdown );
			}
		}
		$other = ComplianceHubs::copy( 'vde-ar-n-4105-vs-4110', 'en' );
		$this->assertNotNull( $other );
		$other['models'] = array();
		$other['pdfs']   = array();
		$other_html      = ( new ComplianceHubPage() )->guide( 'vde-ar-n-4105-vs-4110', 'en', $other );
		$this->assertStringNotContainsString( 'zerez-toolkit-guide', $other_html );
		$this->assertStringNotContainsString( 'enwg-14a-toolkit-guide', $other_html );
	}
}
