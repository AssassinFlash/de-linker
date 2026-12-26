<?php
/**
 * Bilingual public matrix sections.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use DOMDocument;
use DOMXPath;
use Linker\Commerce\Presentation\CompatibilityMatrixPage;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Public model and document bindings in the bilingual matrix.
 *
 * @covers \Linker\Commerce\Presentation\CompatibilityMatrixPage
 */
final class CompatibilityMatrixPageTest extends TestCase {
	/**
	 * Only known releases with a published counterpart and accessory can enter either pairing table.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_published_declarations_and_documented_boundaries(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		$path = 'https://linker.test/inverter-battery-compatibility/';
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn ( $id = 0 ): string => $path . ( $id ? array(
				11 => 'goodwe/',
				12 => 'saj/',
				13 => 'pylontech/',
			)[ $id ] : '' )
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing(
			static function ( string $slug ) {
				$ids = array(
					'inverter-battery-compatibility/goodwe' => 11,
					'inverter-battery-compatibility/saj' => 12,
					'inverter-battery-compatibility/pylontech' => 13,
				);
				return isset( $ids[ $slug ] ) ? new \WP_Post( (object) array( 'ID' => $ids[ $slug ] ) ) : null;
			}
		);
		WP_Mock::userFunction( 'get_locale' )->andReturn( 'en_US' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( false );
		$products = array();
		foreach ( array(
			1 => 'Home inverter',
			2 => 'Battery A',
			3 => 'Battery B',
			4 => 'Controller',
			5 => 'Commercial inverter',
		) as $id => $model ) {
			$products[ $id ] = array(
				'id'           => $id,
				'model'        => $model,
				'name'         => $model,
				'url'          => 'https://linker.test/product/' . $id,
				'thumb_url'    => 1 === $id ? '/media/inverter.webp' : '',
				'application'  => 5 === $id ? 'commercial' : 'home',
				'brand'        => 1 === $id ? 'SAJ' : 'GoodWe',
				'series'       => 1 === $id ? 'SAJ H2' : 'GoodWe BAT-C',
				'rating'       => '',
				'category'     => '',
				'certificates' => array(),
			);
		}
		$url                           = 'https://linker.test/uploads/manual.pdf';
		$pdf                           = array(
			'url'         => $url,
			'name'        => 'Document',
			'product_ids' => array( 1 ),
			'brand_kind'  => 'certificate',
		);
		$products[1]['certificates'][] = array(
			'url'       => $url,
			'standards' => array( 'EN 50549' ),
		);
		$pair                          = array(
			'inverter_product_id' => 1,
			'battery_product_id'  => 2,
			'verdict'             => 'released_with_accessory',
			'conditions'          => array(
				array(
					'en' => 'Two battery modules require the control module specified by the manufacturer on page seven of the document.',
					'de' => 'Zwei Module.',
				),
			),
			'accessories'         => array(
				array(
					'product_id' => 4,
					'per'        => 'stack',
					'quantity'   => 1,
				),
			),
			'documents'           => array(
				array(
					'url'  => $url,
					'page' => 7,
				),
			),
		);
		$claims                        = array(
			'available'    => true,
			'pairs'        => array(
				$pair,
				array_merge( $pair, array( 'conditions' => array() ) ),
				array_merge(
					$pair,
					array(
						'inverter_product_id' => 5,
						'verdict'             => 'released',
						'accessories'         => array(),
					)
				),
				array_merge(
					$pair,
					array(
						'battery_product_id' => 3,
						'verdict'            => 'not_released',
					)
				),
				array_merge( $pair, array( 'battery_product_id' => 60 ) ),
				array_merge( $pair, array( 'accessories' => array( array( 'product_id' => 61 ) ) ) ),
			),
			'requirements' => array(
				array_merge(
					$pair,
					array(
						'kind'     => 'parallel_controller',
						'included' => false,
					)
				),
			),
		);
		$html                          = CompatibilityMatrixPage::body( $products, $claims, array( '/uploads/manual.pdf' => $pdf ) );
		$dom                           = new DOMDocument();
		$dom->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath    = new DOMXPath( $dom );
		$featured = '//section[@id="featured-pairings"]';
		$this->assertLessThan( 110000, strlen( $html ) );
		$this->assertStringContainsString( 'cover 2 inverter and battery combinations. An accessory is required for 1 of them.', $html );
		$this->assertSame( 4.0, $xpath->evaluate( 'count(//dl[@class="lk-matrix-kpis"]/div)' ) );
		$this->assertSame( '3', $xpath->evaluate( 'string(//header//dt[.="Release declarations"]/following-sibling::dd)' ) );
		$this->assertSame( '2', $xpath->evaluate( 'string(//header//dt[.="Declarations requiring an accessory"]/following-sibling::dd)' ) );
		foreach ( array( 'manufacturer-matrices', 'featured-pairings', 'compatibility-toolkit', 'faq' ) as $id ) {
			$this->assertSame( 1.0, $xpath->evaluate( 'count(//nav[@class="lk-matrix-anchors"]/a[@href="' . $path . '#' . $id . '"])' ) );
		}
		foreach ( array(
			'goodwe'    => 3,
			'saj'       => 2,
			'pylontech' => 0,
		) as $slug => $releases ) {
			$card = '//section[@id="manufacturer-matrices"]/article[a[@class="lk-matrix-brand-cta" and @href="' . $path . $slug . '/"]]';
			$this->assertSame( 1.0, $xpath->evaluate( 'count(' . $card . ')' ) );
			if ( 'pylontech' === $slug ) {
				$this->assertStringContainsString( '260 kWh', (string) $xpath->evaluate( 'string(' . $card . ')' ) );
				$this->assertSame( 0.0, $xpath->evaluate( 'count(' . $card . '//dl)' ) );
			} else {
				$this->assertSame( (string) $releases, $xpath->evaluate( 'string(' . $card . '//dt[.="Release declarations"]/following-sibling::dd)' ) );
				$this->assertSame( 'saj' === $slug ? '1' : '0', $xpath->evaluate( 'string(' . $card . '//dt[.="Grid-code certificate PDFs"]/following-sibling::dd)' ) );
			}
		}
		$this->assertSame( 1.0, $xpath->evaluate( 'count(//table)' ) );
		$this->assertSame( 2.0, $xpath->evaluate( 'count(' . $featured . '//tbody/tr)' ) );
		$this->assertSame( 2.0, $xpath->evaluate( 'count(' . $featured . '//span[contains(@class,"lk-matrix-status")])' ) );
		$this->assertStringNotContainsString( 'Battery B', (string) $xpath->evaluate( 'string(' . $featured . ')' ) );
		$this->assertSame( '/media/inverter.webp', $xpath->evaluate( 'string(' . $featured . '//span[@class="lk-compat-thumb"]/img[@alt="Home inverter" and @width="36" and @height="36" and @loading="lazy" and @decoding="async"]/@src)' ) );
		$logos = '//section[@id="manufacturer-matrices"]//article/h3/img';
		$this->assertSame( $xpath->evaluate( 'count(' . $logos . ')' ), $xpath->evaluate( 'count(' . $logos . '[string-length(@alt) > 0])' ) );
		$this->assertStringNotContainsString( '<img src=""', $html );
		$this->assertSame( $url . '#page=7', $xpath->evaluate( 'string(' . $featured . '//a[@target="_blank"]/@href)' ) );
		$this->assertStringContainsString( 'Controller', (string) $xpath->evaluate( 'string(' . $featured . '//details[contains(@class,"lk-matrix-cond")]/summary/span[@class="lk-cond-preview"][contains(.,"Controller")])' ) );
		$this->assertStringContainsString( 'specified by the manufacturer', (string) $xpath->evaluate( 'string(' . $featured . '//details[contains(@class,"lk-matrix-cond")]/div[contains(@class,"lk-drawer-body")])' ) );
		foreach ( array( 'linker-inverter-battery-compatibility-list-2026-11-en.pdf', 'linker-inverter-battery-compatibility-matrix.csv' ) as $filename ) {
			$this->assertSame( 1.0, $xpath->evaluate( 'count(//section[@id="compatibility-toolkit"]//a[@href="https://linker.test/downloads/engineering-toolkit/' . $filename . '"])' ) );
		}
		$this->assertSame( 0.0, $xpath->evaluate( 'count(//section[@id="manufacturer-matrices" or @id="compatibility-toolkit" or @id="featured-pairings"]//a[contains(@rel,"nofollow")])' ) );
		$this->assertSame( 4.0, $xpath->evaluate( 'count(//section[@id="faq"]/details)' ) );
		foreach ( CompatibilityMatrixPage::faqs() as $i => $faq ) {
			$row = '//section[@id="faq"]/details[' . ( $i + 1 ) . ']';
			self::assertSame( $faq['question'], $xpath->evaluate( 'string(' . $row . '/summary)' ) );
			self::assertSame( $faq['answer'], $xpath->evaluate( 'string(' . $row . '/p)' ) );
		}
		$brand_html = CompatibilityMatrixPage::body( $products, $claims, array( '/uploads/manual.pdf' => $pdf ), 'saj' );
		$dom->loadHTML( $brand_html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new DOMXPath( $dom );
		$this->assertSame( 2.0, $xpath->evaluate( 'count(//section[@id="residential-pairings"]//tbody/tr)' ) );
		$this->assertStringContainsString( 'Supplied separately', (string) $xpath->evaluate( 'string(//section[@id="system-requirements"])' ) );
		$this->assertStringContainsString( 'EN 50549', (string) $xpath->evaluate( 'string(//section[@id="grid-certificates"])' ) );
		$this->assertStringContainsString( 'Battery B', (string) $xpath->evaluate( 'string(//section[@id="not-released-boundaries"])' ) );
		$this->assertStringContainsString( 'SAJ H2 × GoodWe BAT-C', $brand_html );
		$this->assertStringNotContainsString( 'GoodWe GoodWe', $brand_html );
		$this->assertStringNotContainsString( 'SAJ SAJ', $brand_html );

		// Commercial series keep their place when more than 18 series have releases.
		foreach ( range( 10, 28 ) as $id ) {
			$products[ $id ]   = array( 'series' => "Home series $id" ) + $products[1];
			$claims['pairs'][] = array( 'inverter_product_id' => $id ) + $pair;
		}
		$html = CompatibilityMatrixPage::body( $products, $claims, array( '/uploads/manual.pdf' => $pdf ) );
		$dom->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new DOMXPath( $dom );
		$this->assertSame( 18.0, $xpath->evaluate( 'count(' . $featured . '//tbody/tr)' ) );
		$this->assertStringContainsString( 'Commercial inverter', (string) $xpath->evaluate( 'string(' . $featured . '//tbody)' ) );
	}

	/** A missing projection retains the page title and navigation without reporting zero releases. */
	public function test_unavailable_declarations(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$html = CompatibilityMatrixPage::body( array(), array( 'available' => false ), array() );
		$this->assertStringContainsString( '<h1>', $html );
		$this->assertStringContainsString( 'temporarily unavailable', $html );
		$this->assertStringContainsString( 'lk-matrix-crumb', $html );
		$this->assertStringNotContainsString( 'lk-matrix-kpis', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}
}
