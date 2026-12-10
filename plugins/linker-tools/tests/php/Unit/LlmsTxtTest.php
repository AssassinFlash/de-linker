<?php
/**
 * Public bilingual resource index.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Tools\LlmsTxt;
use WP_Mock;
use WP_Mock\Tools\TestCase;

require_once dirname( __DIR__, 4 ) . '/linker-commerce/vendor/autoload.php';

/**
 * Check the public text resource.
 *
 * @covers \Linker\Tools\LlmsTxt
 */
final class LlmsTxtTest extends TestCase {
	/**
	 * The equipment lists show each series once while declarations retain every released pairing.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider published_product_translations
	 * @param int[] $german_sources Source IDs with published German pages.
	 * @param int   $german_lead German inverter representative, or zero.
	 */
	public function test_canonical_equipment_retains_variant_compatibility_and_controller_rules( array $german_sources, int $german_lead ): void {
		$models   = array(
			9101 => 'GW100K-ET-G10',
			9102 => 'GW75K-ET-G10',
			9103 => 'GW8.3-BAT-D-G21',
			9104 => 'GW5.1-BAT-D-G20',
		);
		$skus     = array(
			9101 => 'DLK-GOODWE-GW100KETG10',
			9102 => 'DLK-GOODWE-GW75KETG10',
			9103 => 'DLK-GOODWE-GW83BATDG21',
			9104 => 'DLK-GOODWE-GW51BATDG20',
		);
		$products = array();
		foreach ( $models as $id => $model ) {
			$products[] = array(
				'product_id'         => $id,
				'model'              => $model,
				'brand'              => 'GoodWe',
				'engineering_role'   => '',
				'locale_product_ids' => array( 'en' => $id ) + ( in_array( $id, $german_sources, true ) ? array( 'de' => $id + 10 ) : array() ),
				'documents'          => array(),
			);
		}
		$manifest    = array(
			'products'  => $products,
			'documents' => array(),
		);
		$publication = \Mockery::mock( 'alias:Linker\Commerce\Products\Publication' );
		$publication->shouldReceive( 'manifest' )->once()->andReturn( $manifest );
		$publication->shouldReceive( 'canonical_id' )->andReturnUsing( static fn( int $id ) => $id > 9110 ? $id - 10 : $id );
		$publication->shouldReceive( 'published_ids' )->andReturn( array_merge( array_keys( $models ), array_map( static fn( int $id ) => $id + 10, $german_sources ) ) );
		$publication->shouldReceive( 'figures_in_manifest' )->andReturnUsing(
			static fn( int $id ) => array(
				'rated_power_kw' => array(
					'value'    => 9102 === $id ? 75 : 100,
					'unit'     => 'kW',
					'citation' => array(),
				),
			)
		);
		$proof = \Mockery::mock( 'alias:Linker\Commerce\Products\CompatibilityIndex' );
		$pair  = array(
			'verdict'     => 'released',
			'accessories' => array(),
			'conditions'  => array(),
		);
		$proof->shouldReceive( 'declarations' )->with( $manifest )->once()->andReturn(
			array(
				'available'    => true,
				'pairs'        => array(
					$pair + array(
						'inverter_product_id' => 9101,
						'battery_product_id'  => 9104,
					),
					$pair + array(
						'inverter_product_id' => 9102,
						'battery_product_id'  => 9103,
					),
				),
				'requirements' => array(
					$pair + array(
						'inverter_product_id' => 9102,
						'kind'                => 'meter',
						'included'            => true,
					),
				),
			)
		);
		$proof->shouldReceive( 'grid_standards' )->andReturn( array() );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturnUsing( static fn( int $id ) => $id > 9110 ? 'de' : 'en' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing( static fn( int $id, string $key ) => '_sku' === $key ? $skus[ $id ] : '' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'get_lastpostmodified' )->andReturn( '2026-12-06 12:00:00' );
		WP_Mock::userFunction( 'get_option' )->andReturn( 'sales@de-linker.com' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( int $id ) => $models[ $id > 9110 ? $id - 10 : $id ] );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ) => 'https://linker.test/' . $id . '/' );
		WP_Mock::passthruFunction( 'wp_strip_all_tags' );
		WP_Mock::passthruFunction( 'sanitize_email' );

		$home  = 'https://linker.test';
		$short = LlmsTxt::document( $home, $manifest );
		$full  = LlmsTxt::full_document( $home );
		foreach ( array( $short, $full ) as $document ) {
			foreach ( array_filter( array( 9101, 9103, 9113, $german_lead ) ) as $lead ) {
				self::assertStringContainsString( $home . '/' . $lead . '/', $document );
			}
			foreach ( array_diff( array( 9102, 9111, 9112, 9104, 9114 ), array( $german_lead ) ) as $variant ) {
				self::assertStringNotContainsString( $home . '/' . $variant . '/', $document );
			}
		}
		if ( 9112 === $german_lead ) {
			self::assertStringContainsString( '[GW100K-ET-G10](https://linker.test/9101/) · 100 kW · [GW75K-ET-G10](https://linker.test/9112/) · 75 kW', $short );
			self::assertStringContainsString( '| https://linker.test/9101/ | [GW75K-ET-G10](https://linker.test/9112/) |', $full );
		}
		self::assertSame( 2, substr_count( $full, '| GoodWe |' ) );
		self::assertStringContainsString( '| GW100K-ET-G10 | GW5.1-BAT-D-G20 | released |', $full );
		self::assertStringContainsString( '| GW75K-ET-G10 | GW8.3-BAT-D-G21 | released |', $full );
		self::assertStringContainsString( '| GW75K-ET-G10 | meter | Included |', $full );
	}

	/** Published language combinations for the two families.
	 *
	 * @return array<string,array{list<int>,int}>
	 */
	public static function published_product_translations(): array {
		return array(
			'matching leads' => array( array( 9101, 9102, 9103, 9104 ), 9111 ),
			'German 75 kW'   => array( array( 9102, 9103, 9104 ), 9112 ),
			'no German ET'   => array( array( 9103, 9104 ), 0 ),
		);
	}

	/** The curated document is a cacheable plain-text resource, outside search results. */
	public function test_document_headers(): void {
		$this->assertSame(
			array(
				'Content-Type'  => 'text/plain; charset=utf-8',
				'X-Robots-Tag'  => 'noindex, follow',
				'Cache-Control' => 'public, max-age=0, must-revalidate',
			),
			LlmsTxt::HEADERS
		);
	}

	/** Select representatives and translated links from the published WordPress records. */
	public function test_directory_resolves_published_series_and_translated_sections(): void {
		$home   = 'https://linker.test';
		$hub    = new \WP_Post( (object) array( 'ID' => 4101 ) );
		$names  = array(
			4101 => 'Solutions',
			4102 => 'Lösungen',
			4103 => 'RetiredSample and European storage',
			1101 => 'ESA One',
			1102 => 'ESA Eins',
			1103 => 'ESA Two',
			1104 => 'ESA Zwei',
			1105 => 'EcoFlow',
		);
		$routes = array(
			4101 => '/solution/',
			4102 => '/de/loesung/',
			4103 => '/retiredsample-and-european-storage/',
			1101 => '/product/esa-one/',
			1102 => '/de/produkt/esa-eins/',
			1103 => '/product/esa-two/',
			1104 => '/de/produkt/esa-zwei/',
		);
		$en     = (object) array(
			'term_id' => 1,
			'name'    => 'Inverters',
		);
		$de     = (object) array(
			'term_id' => 2,
			'name'    => 'Wechselrichter',
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( string $path ) => 'solution' === $path ? $hub : null );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id, string $lang ) => $id - ( 1 - $id % 2 ) + ( 'de' === $lang ? 1 : 0 ) );
		WP_Mock::userFunction( 'pll_get_term' )->andReturnUsing( static fn( int $id, string $lang ) => 'de' === $lang ? 2 : 1 );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		$brand = new \WP_Term(
			(object) array(
				'term_id'  => 42,
				'taxonomy' => 'product_brand',
				'name'     => 'GoodWe',
				'slug'     => 'goodwe',
			)
		);
		$rows  = array();
		foreach ( array( 'en', 'de' ) as $lang ) {
			$rows[] = (object) array(
				'post_type' => 'product',
				'taxonomy'  => 'product_brand',
				'term_id'   => 42,
				'lang'      => $lang,
				'modified'  => '2026-11-19 12:00:00',
			);
		}
		$db = $this->getMockBuilder( \stdClass::class )->addMethods( array( 'get_results' ) )->getMock();
		foreach ( array( 'posts', 'terms', 'term_relationships', 'term_taxonomy' ) as $table ) {
			$db->$table = 'wp_' . $table;
		}
		$db->expects( self::once() )->method( 'get_results' )->willReturn( $rows );
		$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress database test double.
		WP_Mock::userFunction( 'esc_url', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( $url ) => rtrim( $url, '/' ) . '/' );
		WP_Mock::userFunction( 'get_terms' )->andReturnUsing(
			static fn( $args ) => 'product_cat' === $args['taxonomy'] ? array( $en, $de ) : array(
				$brand,
				(object) array(
					'name' => 'RetiredSample',
					'slug' => 'retiredsample',
				),
			)
		);
		$term_paths = array(
			1  => '/product-category/inverters/',
			2  => '/de/produkt-kategorie/wechselrichter/',
			42 => '/brand/goodwe/',
		);
		WP_Mock::userFunction( 'get_term_link' )->andReturnUsing( static fn( $term ) => $home . $term_paths[ $term->term_id ] );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'wc_get_product_visibility_term_ids' )->andReturn( array( 'exclude-from-catalog' => 12 ) );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing( static fn( $args ) => 'post' === $args['post_type'] ? array( 4101, 4102, 4103 ) : array( 1101, 1102, 1103, 1104, 1105, 1106 ) );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( static fn( int $id ) => 1105 === $id ? 'draft' : 'publish' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $field ) => match ( $field ) {
				'_tv_legacy_acf_json' => '{"product_series":"ESA Series"}',
				'_tv_b2b_figures' => array(
					'rated_energy_kwh' => array(
						'value' => 112.6,
						'unit'  => 'kWh',
					),
				),
				default => '',
			}
		);
		WP_Mock::userFunction( 'get_the_terms' )->andReturnUsing( static fn( int $id, string $taxonomy ) => 'pa_brand' === $taxonomy ? array( (object) array( 'name' => 'GoodWe' ) ) : array() );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing( static fn( int $id ) => $names[ $id ] );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ) => $home . $routes[ $id ] );
		WP_Mock::userFunction( 'wp_strip_all_tags', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing( static fn( $option ) => 'home' === $option ? $home : 'sales@de-linker.com' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'sanitize_email', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'get_lastpostmodified' )->andReturnUsing( static fn( string $zone, string $type ) => 'product' === $type ? '2026-11-19 12:00:00' : '2026-11-17 09:00:00' );

		$products = array();
		foreach ( array( 1101, 1103 ) as $id ) {
			$products[] = array(
				'product_id'           => $id,
				'brand'                => 'GoodWe',
				'engineering_role'     => '',
				'published_locale_ids' => array( $id, $id + 1 ),
				'locale_product_ids'   => array(
					'en' => $id,
					'de' => $id + 1,
				),
			);
		}
		$text = LlmsTxt::document(
			$home,
			array(
				'products'  => $products,
				'documents' => array(),
			)
		);
		unset( $GLOBALS['wpdb'] );
		$this->assertStringContainsString( '[GoodWe (DE)](https://linker.test/de/marke/goodwe/)', $text );
		$this->assertStringNotContainsString( '112.6 kWh', $text );
		$this->assertStringNotContainsString( 'RetiredSample', $text );
		$this->assertSame( 1, substr_count( $text, 'GoodWe · ESA Series' ) );
		$this->assertStringContainsString( '[ESA One](https://linker.test/product/esa-one/)', $text );
		$this->assertStringContainsString( '## Technical journal', $text );
		$this->assertStringContainsString( '## Manufacturers', $text );
		$this->assertStringContainsString( '[ESA Two](https://linker.test/product/esa-two/)', $text );
		$this->assertStringContainsString( '/llms-full.txt', $text );
		$this->assertStringContainsString( '/wp-json/linker/v1/engineering-feed', $text );
		$this->assertStringContainsString( '[ESA Eins](https://linker.test/de/produkt/esa-eins/)', $text );
		$this->assertStringContainsString( '[Lösungen](https://linker.test/de/loesung/)', $text );
		$this->assertStringContainsString( '[Wechselrichter](https://linker.test/de/produkt-kategorie/wechselrichter/)', $text );
		$this->assertStringContainsString( 'Last updated: 2026-11-19', $text );
		$this->assertStringContainsString( 'Official YouTube: https://www.youtube.com/@linkerenergystorage', $text );
		$this->assertStringContainsString( 'Official Facebook: https://www.facebook.com/people/Linker-Energy-Storage/61596580037537/', $text );
		$this->assertStringNotContainsString( 'EcoFlow', $text );
	}

	/** The public directory lists engineering and company contacts without promoting the configurator. */
	public function test_directory_omits_frozen_solution_configurator(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null )->byDefault();
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution-configurator' )->never();
		WP_Mock::passthruFunction( 'wp_strip_all_tags' );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'get_lastpostmodified' )->andReturn( '2026-11-19 12:00:00' );
		WP_Mock::userFunction( 'get_option' )->andReturn( 'sales@de-linker.com' );
		WP_Mock::userFunction( 'sanitize_email', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		$text = LlmsTxt::document( 'https://linker.test', array( 'products' => array() ) );
		$this->assertStringNotContainsString( 'solution-configurator', $text );
		$this->assertStringNotContainsString( 'loesungskonfigurator', $text );
		$this->assertStringNotContainsString( 'serviceorca.com', $text );
		$this->assertStringContainsString( 'commercial, industrial and utility-scale (30 kW – 5 MWh)', $text );
		$this->assertStringNotContainsString( 'The solutions cover residential', $text );
		foreach ( array( 'ard.json', 'tdmrep.json', 'api-catalog', 'mcp/server-card.json' ) as $resource ) {
			$this->assertStringContainsString( '(https://linker.test/.well-known/' . $resource . ')', $text );
		}
		$this->assertCount( 66, ContactChannels::company_same_as() );
		$this->assertStringContainsString( AgentMarkdown::PUBLIC_MCP_ENDPOINT, $text );
		$this->assertStringContainsString( 'sales@de-linker.com · +49 174 4276991', $text );
		$this->assertStringContainsString( 'chester@de-linker.com · +86 133 1289 2178', $text );
		foreach ( ContactChannels::company_same_as() as $profile ) {
			$this->assertStringContainsString( $profile, $text );
		}
	}

	/** Both languages share the index and its date comes from published content. */
	public function test_public_resource_sections_and_freshness(): void {
		$sections = array(
			'Solutions'                    => array( '[Solutions](https://linker.test/solution/) · [Lösungen](https://linker.test/de/loesung/)' ),
			'Planning tools and documents' => array( '[Compare products](https://linker.test/compare-products/) · [Produkte vergleichen](https://linker.test/de/produkte-vergleichen/)' ),
			'Product categories'           => array( '[Inverters](https://linker.test/product-category/inverters/) · [Wechselrichter](https://linker.test/de/produkt-kategorie/wechselrichter/)' ),
			'Product families'             => array( '[SAJ H2](https://linker.test/product/saj-h2/)' ),
		);
		WP_Mock::userFunction( 'get_option', array( 'return' => 'sales@de-linker.com' ) );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'sanitize_email', array( 'return_arg' => 0 ) );
		$text = LlmsTxt::markdown( $sections, '2026-11-19', 'https://linker.test/sitemaps.xml' );
		$this->assertStringStartsWith( '# Linker Technology GmbH', $text );
		$this->assertStringContainsString( 'Last updated: 2026-11-19', $text );
		$this->assertStringContainsString( 'Official YouTube: https://www.youtube.com/@linkerenergystorage', $text );
		$this->assertStringContainsString( 'Official Facebook: https://www.facebook.com/people/Linker-Energy-Storage/61596580037537/', $text );
		foreach ( $sections as $name => $links ) {
			$this->assertStringContainsString( "## $name\n\n- " . $links[0], $text );
		}
		$this->assertStringContainsString( 'https://linker.test/sitemaps.xml', $text );
		$this->assertDoesNotMatchRegularExpression( '/EcoFlow|Read More|\b(?:cart|checkout|payment|shipping|Incoterms)\b/i', $text );
	}
}
