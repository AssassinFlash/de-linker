<?php
/**
 * Public brand matrix scopes and alternatives.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\CompatibilityMatrixPage;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Brand-specific release tables, equipment and route identity.
 *
 * @covers \Linker\Commerce\Presentation\BrandCompatibilityPage
 */
final class BrandCompatibilityPageTest extends TestCase {

	/** The brand page index and localized public model projection agree on identity. */
	public function test_localized_public_models_and_metadata(): void {
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $id ): string => "/model/$id/" );
		$template = array(
			'brand'                => 'GoodWe',
			'model'                => 'ET',
			'engineering_role'     => '',
			'published_locale_ids' => array( 1, 21 ),
			'locale_product_ids'   => array(
				'en' => 1,
				'de' => 21,
			),
		);
		$manifest = array(
			'products' => array(
				array( 'product_id' => 1 ) + $template,
				array(
					'product_id'           => 2,
					'published_locale_ids' => array( 2 ),
				) + $template,
				array(
					'product_id'       => 3,
					'engineering_role' => 'cable',
				) + $template,
				array(
					'product_id' => 4,
					'brand'      => 'SAJ',
				) + $template,
			),
		);
		$models   = BrandCompatibilityProfiles::models( $manifest, 'de', 'goodwe' );
		self::assertSame( array( 1 ), array_keys( $models ) );
		self::assertSame( '/model/21/', $models[1]['url'] );
		$pages = BrandCompatibilityProfiles::pages();
		self::assertSame( array( 'goodwe', 'saj', 'pylontech' ), array_keys( $pages ) );
		foreach ( $pages as $profile ) {
			foreach ( array( 'en', 'de' ) as $lang ) {
				self::assertCount( 4, $profile[ $lang ]['faq'] );
				self::assertLessThanOrEqual( 65, mb_strlen( $profile[ $lang ]['seo_title'] ) );
				self::assertGreaterThanOrEqual( 120, mb_strlen( $profile[ $lang ]['seo_description'] ) );
				self::assertLessThanOrEqual( 160, mb_strlen( $profile[ $lang ]['seo_description'] ) );
			}
		}
	}

	/** Native parent identity distinguishes the child from an unrelated page with the brand slug. */
	public function test_page_is_a_child_of_the_language_matrix(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'inverter-battery-compatibility' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 10, 'de' )->andReturn( 20 );
		foreach ( array(
			10 => true,
			20 => true,
			30 => false,
		) as $parent => $expected ) {
			$page = new WP_Post(
				(object) array(
					'post_type'   => 'page',
					'post_parent' => $parent,
					'post_name'   => 'goodwe',
				)
			);
			self::assertSame( $expected, BrandCompatibilityProfiles::is_child( $page ) );
		}
	}

	/**
	 * A released cross-manufacturer pairing belongs to both participants but a different brand's equipment requirement stays out.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_brand_scope_and_integrated_system(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( 'get_locale' )->andReturn( 'en_US' );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->andReturn( 0 );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://test.invalid/brand/' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://test.invalid/' );
		$products = array();
		foreach ( array(
			11   => 'GoodWe',
			12   => 'SAJ',
			13   => 'SAJ',
			14   => 'GoodWe',
			2003 => 'Pylontech',
			6321 => 'GoodWe',
			1959 => 'SAJ',
			1961 => 'SAJ',
		) as $id => $brand ) {
			$products[ $id ] = array(
				'id'           => $id,
				'model'        => "Model $id",
				'name'         => "$brand Model $id",
				'brand'        => $brand,
				'series'       => 'Home',
				'application'  => 'home',
				'rating'       => '',
				'category'     => '',
				'certificates' => array(),
				'url'          => "/product/$id/",
				'thumb_url'    => "/media/$id.webp",
			);
		}
		$pair   = array(
			'inverter_product_id' => 11,
			'battery_product_id'  => 12,
			'verdict'             => 'released',
			'accessories'         => array(),
			'conditions'          => array(),
			'documents'           => array(
				array(
					'url'  => '/cross.pdf',
					'page' => 2,
				),
			),
		);
		$claims = array(
			'available'    => true,
			'pairs'        => array( $pair, array( 'inverter_product_id' => 13 ) + $pair ),
			'requirements' => array(
				array(
					'kind'     => 'meter',
					'included' => true,
				) + $pair,
				array(
					'kind'                => 'meter',
					'included'            => true,
					'inverter_product_id' => 13,
				) + $pair,
			),
		);
		$pdfs   = array(
			'/cross.pdf' => array(
				'url'         => '/cross.pdf',
				'name'        => 'Compatibility sheet',
				'brand_kind'  => 'compatibility',
				'product_ids' => array( 11, 12 ),
			),
			'/pylon.pdf' => array(
				'url'         => '/pylon.pdf',
				'name'        => 'Cabinet manual',
				'brand_kind'  => 'manual',
				'product_ids' => array( 2003 ),
			),
		);
		foreach ( array(
			'goodwe'    => 1,
			'saj'       => 2,
			'pylontech' => 0,
		) as $slug => $pairs ) {
			$html = CompatibilityMatrixPage::body( $products, $claims, $pdfs, $slug );
			$dom  = new \DOMDocument();
			$dom->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
			$xp = new \DOMXPath( $dom );
			self::assertSame( (float) $pairs, $xp->evaluate( 'count(//section[@id="residential-pairings"]//tbody/tr)' ) );
			self::assertSame( 'pylontech' === $slug ? 0.0 : 1.0, $xp->evaluate( 'count(//section[@id="system-requirements"]//tbody/tr)' ) );
			self::assertSame( 4.0, $xp->evaluate( 'count(//section[@id="brand-compat-faq"]/details)' ) );
			self::assertGreaterThan( 0, $xp->evaluate( 'count(//details[contains(@class,"lk-brand-compat-models")]//li/span/img[@width="44" and @height="44" and string-length(@alt) > 0 and @loading="lazy" and @decoding="async"])' ) );
			$hardware_images = '//div[@class="lk-brand-compat-hardware"]//img';
			self::assertSame( $xp->evaluate( 'count(' . $hardware_images . ')' ), $xp->evaluate( 'count(' . $hardware_images . '[string-length(@alt) > 0])' ) );
			self::assertStringContainsString( 'are verified per connection point upon quotation request.', $html );
			self::assertDoesNotMatchRegularExpression( '/\b0\s+(?:standalone|hosted|hinterlegte|matched|ZEREZ|certs|Zertifikate|PDFs)\b|91 published models/iu', $html );
			if ( 'goodwe' === $slug ) {
				self::assertStringContainsString( '30 kW / 63 A', $html );
				self::assertStringContainsString( 'Not for DE · EHA-G20', $html );
			} elseif ( 'saj' === $slug ) {
				self::assertStringContainsString( '50 ms', $html );
				self::assertStringContainsString( 'ZE-T3PX-NSO1', $html );
			}
			if ( 'pylontech' === $slug ) {
				self::assertSame( 'EU C&I (non-DE)', $xp->evaluate( 'string(//dl[@class="lk-matrix-kpis"]/div[dt="Grid deployment scope"]/dd)' ) );
				self::assertSame( '/pylon.pdf', $xp->evaluate( 'string(//section[@id="brand-compat-documents"]//a/@href)' ) );
				$alternatives = '//section[@class="lk-brand-compat-alternatives"]/a';
				self::assertSame( 3.0, $xp->evaluate( "count($alternatives)" ) );
				foreach ( array( 6321, 1959, 1961 ) as $id ) {
					$image = $xp->evaluate( "string({$alternatives}[@href='/product/$id/']/span/img[@width='36' and @height='36' and string-length(@alt) > 0 and @loading='lazy' and @decoding='async']/@src)" );
					self::assertSame( "/media/$id.webp", $image );
				}
			} else {
				self::assertSame( '/cross.pdf#page=2', $xp->evaluate( 'string(//section[@id="residential-pairings"]//a[@target="_blank"]/@href)' ) );
			}
		}
	}
}
