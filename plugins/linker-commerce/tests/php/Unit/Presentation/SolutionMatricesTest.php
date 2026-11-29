<?php
/**
 * Solution engineering table scope, evidence and bilingual destinations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\SolutionMatrices;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Each scope shares the same evidence map and only its applicable equipment tables.
 *
 * @covers \Linker\Commerce\Presentation\SolutionMatrices
 */
final class SolutionMatricesTest extends TestCase {
	/** Both languages lead to their own toolkit; the commercial matrix distinguishes bypass and inverter ports. */
	public function test_visible_tables_and_documents(): void {
		$this->plain_text();
		$lang = 'en';
		WP_Mock::userFunction( 'determine_locale' )->andReturnUsing(
			static function () use ( &$lang ): string {
				return 'en' === $lang ? 'en_US' : 'de_DE_formal';
			}
		);
		WP_Mock::userFunction( 'pll_current_language' )->andReturnUsing(
			static function () use ( &$lang ): string {
				return $lang;
			}
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( string $slug ): \WP_Post => new \WP_Post( (object) array( 'ID' => 'faq-download' === $slug ? 1 : 2 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id ): int => $id + 2 );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int $id ): string => array(
				1 => '/faq-download/',
				2 => '/compare-products/',
				3 => '/de/faq-dokumente/',
				4 => '/de/produkte-vergleichen/',
			)[ $id ]
		);
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		foreach ( array( 'en', 'de' ) as $lang ) {
			foreach ( array(
				'hub'         => 1,
				'residential' => 2,
				'commercial'  => 3,
				'utility'     => 2,
			) as $scope => $tables ) {
				WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
				WP_Mock::expectAction( 'litespeed_tag_add', 'LK.pdf' );
				$html = SolutionMatrices::render( array( 'scope' => $scope ) );
				self::assertSame( $tables, substr_count( $html, '<table>' ) );
				preg_match_all( '~href="([^"]+\.pdf)" target="_blank" rel="noopener"~', $html, $links );
				self::assertCount( 19, array_unique( $links[1] ) );
				self::assertStringContainsString( 'en' === $lang ? '/faq-download/' : '/de/faq-dokumente/', $html );
				if ( 'commercial' === $scope ) {
					self::assertStringContainsString( 'GW60K-STS-G10', $html );
					self::assertStringContainsString( '30 kW / 63 A', $html );
					self::assertStringContainsString( 'lk-sol-port-limit', $html );
				}
			}
		}
	}
}
