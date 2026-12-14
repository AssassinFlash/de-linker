<?php
/**
 * Public page graph contracts.
 *
 * @package Linker\Commerce
 */

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Products\OpenDatasetRegistry;
use Linker\Commerce\Storefront\PageSchema;
use Linker\Commerce\Tests\Fixtures\BenchmarkProducts;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_Post;

/**
 * Keep translated navigation and visible labels in the structured data.
 *
 * @covers \Linker\Commerce\Storefront\PageSchema
 */
final class PageSchemaTest extends TestCase {

	/** Individual pages are the default request for these fixtures. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'is_home' )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'get_post_meta' )->with( \Mockery::type( 'int' ), '_seopress_pro_schemas_manual', true )->andReturn( array() )->byDefault();
		WP_Mock::userFunction( 'get_post_meta' )->with( \Mockery::type( 'int' ), '_sku', true )->andReturn( '' )->byDefault();
		WP_Mock::userFunction( 'has_filter' )->andReturn( false )->byDefault();
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() )->byDefault();
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true )->byDefault();
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true )->byDefault();
		if ( function_exists( 'pll_get_post_language' ) ) {
			WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( false )->byDefault();
		}
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false )->byDefault();
	}

	/**
	 * The localized homepage identifies its service, visible hubs and current guide.
	 *
	 * @dataProvider public_languages
	 * @param string $lang Public language.
	 * @param string $home Localized homepage URL.
	 */
	public function test_front_page_graph_describes_services_and_featured_resources( string $lang, string $home ): void {
		$root = 'https://example.org/';
		$de   = 'de' === $lang;
		$page = new WP_Post( (object) array( 'ID' => 90 ) );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $page );
		WP_Mock::userFunction( 'get_the_title' )->with( $page )->andReturn( '<b>Linker &amp; Partner</b>' );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 90, '_seopress_titles_desc', true )->andReturn( 'Linker BESS' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->with( $lang )->andReturn( $home );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );

		$paths = array(
			'solution/residential-storage'   => 'loesung/heimspeicher',
			'solution/commercial-storage'    => 'loesung/gewerbespeicher',
			'solution/utility-storage'       => 'loesung/grossspeicher',
			'inverter-battery-compatibility' => 'wechselrichter-speicher-kompatibilitaet',
			'eu-grid-compliance'             => 'eu-netzkonformitaet',
		);
		$urls  = array();
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null )->byDefault();
		foreach ( $paths as $slug => $translation ) {
			$id            = count( $urls ) + 1;
			$twin          = $de ? $id + 10 : $id;
			$urls[ $twin ] = $home . ( $de ? $translation : $slug ) . '/';
			WP_Mock::userFunction( 'get_page_by_path' )->with( $slug )->andReturn( new WP_Post( (object) array( 'ID' => $id ) ) );
			WP_Mock::userFunction( 'pll_get_post' )->with( $id, $lang )->andReturn( $twin );
		}
		$guide              = new WP_Post(
			(object) array(
				'ID'        => 70,
				'post_name' => 'installer-checklist-inverter-battery-pairing',
			)
		);
		$urls[ $guide->ID ] = $home . ( $de ? 'checkliste' : 'checklist' ) . '/';
		WP_Mock::userFunction( 'get_terms' )->andReturn( array( 20 ) );
		WP_Mock::userFunction( 'pll_get_term' )->with( 20, 'de' )->andReturn( 21 );
		WP_Mock::userFunction( 'get_term_field' )->with( 'term_taxonomy_id', 'de' === $lang ? 21 : 20, 'category', 'raw' )->andReturn( 30 );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $guide ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 70, 'en' )->andReturn( 70 );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( $guide )->andReturn( 80 );
		WP_Mock::userFunction( 'get_post_meta' )->with( 80, '_wp_attached_file', true )->andReturn( 'guide.webp' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 80, '_wp_attachment_image_alt', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $post ): string => $urls[ $post instanceof WP_Post ? $post->ID : $post ] );

		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $scripts );
		$nodes = array_map( static fn( string $json ): array => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] );
		self::assertSame( array( 'WebPage', 'Service', 'ItemList' ), array_column( $nodes, '@type' ) );
		list( $page, $service, $list ) = $nodes;
		self::assertSame( $home . '#webpage', $page['@id'] );
		self::assertSame( $home, $page['url'] );
		self::assertSame( 'Linker & Partner', $page['name'] );
		self::assertSame( 'Linker BESS', $page['description'] );
		self::assertSame( $lang, $page['inLanguage'] );
		self::assertSame( array( '@id' => $home . '#website' ), $page['isPartOf'] );
		self::assertSame( array( '@id' => $root . '#organization' ), $service['provider'] );
		self::assertSame( $service['provider'], $page['about'] );
		self::assertSame( $service['provider'], $page['publisher'] );
		self::assertSame( $home . '#service', $service['@id'] );
		self::assertSame( $home, $service['url'] );
		self::assertSame( array( '@id' => $service['@id'] ), $page['mainEntity'] );
		self::assertSame( $home . '#featured-resources', $list['@id'] );
		self::assertSame( array( '@id' => $list['@id'] ), $page['mentions'] );
		$items = $list['itemListElement'];
		self::assertSame( count( $urls ), $list['numberOfItems'] );
		self::assertSame( array_values( $urls ), array_column( $items, 'url' ) );
		self::assertSame( range( 1, count( $urls ) ), array_column( $items, 'position' ) );
		self::assertSame( array( 'ListItem' ), array_values( array_unique( array_column( $items, '@type' ) ) ) );
		self::assertSame( $de ? 'Heimspeichersysteme' : 'Residential Storage Systems', $items[0]['name'] );
		self::assertSame( $de ? 'Wechselrichter-Speicher-Kompatibilitätsmatrix' : 'Inverter-Battery Compatibility Matrix', $items[3]['name'] );
		self::assertSame( $de ? 'Checkliste Wechselrichter & Speicher: 4 Prüfungen vor Montage' : 'Inverter & Battery Pairing Checklist: 4 Pre-Install Checks', $items[5]['name'] );
		preg_match_all( '/"@type":"([^"]+)"/', $html, $types );
		self::assertEqualsCanonicalizing( array( 'WebPage', 'Service', 'ItemList', 'ListItem' ), array_unique( $types[1] ) );
		preg_match_all( '/"([\w@]+)"\s*:/', $html, $properties );
		self::assertEqualsCanonicalizing(
			array( '@context', '@type', '@id', 'url', 'name', 'description', 'inLanguage', 'isPartOf', 'about', 'publisher', 'mainEntity', 'mentions', 'provider', 'areaServed', 'serviceType', 'numberOfItems', 'itemListElement', 'position' ),
			array_unique( $properties[1] )
		);
	}

	/** A homepage without resolved destinations still describes its service. */
	public function test_front_page_without_resources_omits_the_list_and_its_reference(): void {
		$home = 'https://example.org/';
		WP_Mock::userFunction( 'is_front_page' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $home );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null )->byDefault();
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution/residential-storage' )->andReturn( new WP_Post( (object) array( 'ID' => 8 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 8, 'en' )->andReturn( 8 );
		WP_Mock::userFunction( 'get_permalink' )->with( 8 )->andReturn( $home );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $scripts );
		$nodes = array_map( static fn( string $json ): array => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] );
		self::assertSame( array( 'WebPage', 'Service' ), array_column( $nodes, '@type' ) );
		self::assertArrayNotHasKey( 'mentions', $nodes[0] );
		self::assertSame( 'Linker Technology GmbH', $nodes[0]['name'] );
		self::assertSame( $nodes[1]['description'], $nodes[0]['description'] );
	}

	/** Native language/topic pairs.
	 *
	 * @return iterable<string,array{string,string}>
	 */
	public static function compliance_pages(): iterable {
		foreach ( \Linker\Commerce\Storefront\ComplianceHubs::definitions() as $id => $pair ) {
			foreach ( array_keys( $pair ) as $lang ) {
				yield $id . ':' . $lang => array( $id, $lang );
			}
		}
	}

	/**
	 * Parent and child graphs describe their respective visible page and questions.
	 *
	 * @dataProvider compliance_pages
	 * @param string $id Topic key.
	 * @param string $lang Language.
	 */
	public function test_compliance_graph_matches_the_guide( string $id, string $lang ): void {
		$entry = \Linker\Commerce\Storefront\ComplianceHubs::definitions()[ $id ][ $lang ];
		$post  = new WP_Post(
			(object) array(
				'ID'           => 72,
				'post_type'    => 'page',
				'post_name'    => $entry['slug'],
				'post_content' => $entry['content'],
			)
		);
		$base  = 'de' === $lang ? 'https://linker.test/de/eu-netzkonformitaet/' : 'https://linker.test/eu-grid-compliance/';
		$url   = 'overview' === $id ? $base : $base . $entry['slug'] . '/';
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'is_shop' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( $post->ID );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn( string $path ): string => 'https://linker.test/wp-content/plugins/linker-commerce/' . $path );
		WP_Mock::passthruFunction( '_x' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( 'https://linker.test/' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( string $v ): string => rtrim( $v, '/' ) . '/' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( static fn( $v, $flags ): string => (string) json_encode( $v, $flags ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing( 'strip_tags' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( $url );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( $entry['title'] );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $scripts );
		$nodes = array_map( static fn( string $json ): array => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] );
		$files = match ( $id ) {
			'overview' => array( 'eu-bess-vde-4105-vs-4110-thresholds.csv', 'eu-bess-de-at-ch-dk-grid-rules.csv', 'eu-bess-cn2026-adr-classification.csv' ),
			'vde-ar-n-4105-vs-4110' => array( 'eu-bess-vde-4105-vs-4110-thresholds.csv' ),
			'de-at-ch-dk-compliance-boundaries' => array( 'eu-bess-de-at-ch-dk-grid-rules.csv', 'eu-bess-cn2026-adr-classification.csv' ),
			default => array(),
		};
		$this->assertCount( $files ? 4 : 3, $nodes );
		if ( $files ) {
			$dataset = $nodes[3];
			$this->assertSame( 'Dataset', $dataset['@type'] );
			$this->assertSame( $url . '#dataset', $dataset['@id'] );
			$this->assertSame( $lang, $dataset['inLanguage'] );
			$this->assertSame( 'https://creativecommons.org/licenses/by/4.0/', $dataset['license'] );
			$this->assertTrue( $dataset['isAccessibleForFree'] );
			$this->assertSame( 'Europe (primary), worldwide (secondary)', $dataset['spatialCoverage'] );
			$this->assertSame( OpenDatasetRegistry::LAST_MODIFIED, $dataset['dateModified'] );
			$this->assertNotEmpty( $dataset['keywords'] );
			$this->assertSame( 'Organization', $dataset['creator']['@type'] );
			$this->assertSame( 'https://linker.test/#organization', $dataset['creator']['@id'] );
			$this->assertSame( 'Linker Technology GmbH', $dataset['creator']['name'] );
			$this->assertCount( count( $files ), $dataset['distribution'] );
			foreach ( $files as $index => $filename ) {
				$download = $dataset['distribution'][ $index ];
				$this->assertSame( 'DataDownload', $download['@type'] );
				$this->assertSame( 'text/csv', $download['encodingFormat'] );
				$this->assertSame( 'https://linker.test/downloads/engineering-toolkit/' . $filename, $download['contentUrl'] );
			}
		}
		$this->assertSame( $url, $nodes[0]['url'] );
		$this->assertSame( $lang, $nodes[0]['inLanguage'] );
		$this->assertSame( 'BreadcrumbList', $nodes[1]['@type'] );
		$this->assertSame( 'FAQPage', $nodes[2]['@type'] );
		$copy = \Linker\Commerce\Storefront\ComplianceHubs::copy( $id, $lang );
		$this->assertNotNull( $copy );
		$this->assertSame( array_column( $copy['faqs'], 'question' ), array_column( $nodes[2]['mainEntity'], 'name' ) );
		if ( 'overview' === $id ) {
			$this->assertContains( 'CollectionPage', $nodes[0]['@type'] );
			$this->assertSame( 4, $nodes[0]['mainEntity']['numberOfItems'] );
		} else {
			$this->assertSame( 'TechArticle', $nodes[0]['@type'] );
			$this->assertSame( '2026-11-29T00:00:00+00:00', $nodes[0]['datePublished'] );
			$this->assertSame( '2026-11-29T00:00:00+00:00', $nodes[0]['dateModified'] );
			$this->assertSame( $url . '#article', $nodes[0]['@id'] );
			$this->assertSame( 'Person', $nodes[0]['author']['@type'] );
			$this->assertSame( 'Chester John', $nodes[0]['author']['name'] );
			$this->assertArrayNotHasKey( 'reviewedBy', $nodes[0] );
			$this->assertSame( 'WebPage', $nodes[0]['mainEntityOfPage']['@type'] );
			$this->assertSame( $url . '#webpage', $nodes[0]['mainEntityOfPage']['@id'] );
			$this->assertSame( 'https://linker.test/#chester-john', $nodes[0]['mainEntityOfPage']['reviewedBy']['@id'] );
			$this->assertSame( $nodes[0]['mainEntityOfPage']['reviewedBy']['@id'], $nodes[0]['author']['@id'] );
			$this->assertSame( 'ImageObject', $nodes[0]['image']['@type'] );
			$this->assertStringEndsWith( '/cards/compliance/' . $entry['slug'] . '-' . $lang . '.jpg', $nodes[0]['image']['url'] );
			$this->assertSame( 1200, $nodes[0]['image']['width'] );
			$this->assertSame( 630, $nodes[0]['image']['height'] );
			$this->assertCount( 3, $nodes[1]['itemListElement'] );
		}
	}

	/**
	 * The six child graphs use the same published model list and four FAQ answers as the visible page.
	 *
	 * @dataProvider manufacturer_pages
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param string $brand Manufacturer slug.
	 * @param string $lang Page language.
	 */
	public function test_manufacturer_compatibility_graph( string $brand, string $lang ): void {
		$origin  = 'https://linker.test/';
		$base    = 'de' === $lang ? $origin . 'de/wechselrichter-speicher-kompatibilitaet/' : $origin . 'inverter-battery-compatibility/';
		$parent  = 'de' === $lang ? 20 : 10;
		$page    = new WP_Post(
			(object) array(
				'ID'          => 50,
				'post_type'   => 'page',
				'post_parent' => $parent,
				'post_name'   => $brand,
			)
		);
		$title   = ucfirst( $brand ) . ' models';
		$profile = \Linker\Commerce\Storefront\BrandCompatibilityProfiles::pages()[ $brand ];
		$index   = \Mockery::mock( 'alias:Linker\Commerce\Products\CompatibilityIndex' );
		$index->shouldReceive( 'manifest' )->once()->andReturn(
			array(
				'products' => array(
					array(
						'product_id'           => 1,
						'brand'                => $profile['name'],
						'model'                => 'Model Z',
						'engineering_role'     => '',
						'published_locale_ids' => array( 1, 21 ),
						'locale_product_ids'   => array(
							'en' => 1,
							'de' => 21,
						),
					),
				),
			)
		);
		$index->shouldReceive( 'declarations' )->once()->andReturn( array( 'available' => true ) );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $page );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $id ): string => $id === $page ? $base . $brand . '/' : ( $parent === $id ? $base : $base . 'model-' . $id . '/' ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( $title );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( 'de' === $lang ? $origin . 'de/' : $origin );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $origin );
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'inverter-battery-compatibility' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 10, 'de' )->andReturn( 20 );
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
		WP_Mock::userFunction( '_x' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $scripts );
		$graph = array_column( array_map( static fn( $json ) => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] ), null, '@type' );
		self::assertSame( $lang, $graph['WebPage']['inLanguage'] );
		self::assertSame( 'ItemList', $graph['WebPage']['mainEntity']['@type'] );
		self::assertSame( 1, $graph['WebPage']['mainEntity']['numberOfItems'] );
		self::assertSame( $base . 'model-' . ( 'de' === $lang ? 21 : 1 ) . '/', $graph['WebPage']['mainEntity']['itemListElement'][0]['url'] );
		self::assertSame( $base, $graph['BreadcrumbList']['itemListElement'][1]['item'] );
		self::assertSame( $profile['name'], $graph['BreadcrumbList']['itemListElement'][2]['name'] );
		self::assertSame( array_column( $profile[ $lang ]['faq'], 'question' ), array_column( $graph['FAQPage']['mainEntity'], 'name' ) );
		self::assertSame( array_column( $profile[ $lang ]['faq'], 'answer' ), array_column( array_column( $graph['FAQPage']['mainEntity'], 'acceptedAnswer' ), 'text' ) );
	}

	/**
	 * Both language editions of each child.
	 *
	 * @return list<array{string,string}>
	 */
	public static function manufacturer_pages(): array {
		return array( array( 'goodwe', 'en' ), array( 'goodwe', 'de' ), array( 'saj', 'en' ), array( 'saj', 'de' ), array( 'pylontech', 'en' ), array( 'pylontech', 'de' ) );
	}

	/** Only visible FAQ questions become graph entities, even when the page contains other drawers. */
	public function test_solution_faq_reads_only_visible_questions(): void {
		$post = new WP_Post(
			(object) array(
				'ID'           => 1755,
				'post_content' => '<details><summary>CRRC models</summary>Container</details><section id="faq"><details><summary>Grid connection?<span class="app-disclosure">+</span></summary><p>Talk to the DSO.</p><span hidden>Private note</span></details><div class="d-none"><details><summary>Hidden?</summary>Hidden answer</details></div></section>',
			)
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( array() );
		WP_Mock::userFunction( 'has_block' )->andReturn( false );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://example.org/solution/utility-storage/' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		$faq = ( new PageSchema() )->solution_faq( $post );
		self::assertSame( 'https://example.org/solution/utility-storage/#faq', $faq['@id'] );
		self::assertCount( 1, $faq['mainEntity'] );
		self::assertSame( 'Grid connection?', $faq['mainEntity'][0]['name'] );
		self::assertSame( 'Talk to the DSO.', $faq['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	/** Product pages link the localized four-level trail and the product entity.
	 *
	 * @dataProvider product_locales
	 * @param string $lang Language of the current product.
	 * @param string $home_label Translated home crumb.
	 */
	public function test_product_page_and_breadcrumb( string $lang, string $home_label ): void {
		$root = 'https://example.org/';
		$home = 'de' === $lang ? $root . 'de/' : $root;
		$url  = $home . 'model/';
		$post = new WP_Post(
			(object) array(
				'ID'        => 12,
				'post_type' => 'product',
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Model A' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( $url );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnArg( 0 );
		WP_Mock::userFunction( '_x' )->andReturn( $home_label );
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wc_get_page_permalink' )->andReturn( $home . 'products/' );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array( (object) array( 'name' => 'Equipment' ) ) );
		WP_Mock::userFunction( 'get_term_link' )->andReturn( $home . 'equipment/' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( static fn( $v, $flags ) => json_encode( $v, $flags ) );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $matches );
		$this->assertCount( 2, $matches[1] );
		$this->assertDoesNotMatchRegularExpression( '/"(?:Product|ProductGroup|hasVariant|offers|price)"/', $html );
		$page = json_decode( $matches[1][0], true );
		$this->assertSame( array( 'ItemPage', 'WebPage' ), $page['@type'] );
		$this->assertSame( $url . '#webpage', $page['@id'] );
		$this->assertSame( $lang, $page['inLanguage'] );
		$this->assertSame( array( '@id' => $root . '#organization' ), $page['publisher'] );
		$this->assertSame( array( '@id' => $url . '#product' ), $page['mainEntity'] );
		$trail = json_decode( $matches[1][1], true )['itemListElement'];
		$this->assertSame( array( $home_label, 'Products', 'Equipment', 'Model A' ), array_column( $trail, 'name' ) );
		$this->assertSame( array( $home, $home . 'products/', $home . 'equipment/', $url ), array_column( $trail, 'item' ) );
	}

	/**
	 * Each edition of the journal describes its current page and links to its landing page.
	 *
	 * @dataProvider product_locales
	 * @param string $lang   Language.
	 * @param string $label  Home link text.
	 */
	public function test_journal_page_and_breadcrumb( string $lang, string $label ): void {
		$root = 'https://example.org/';
		$home = 'de' === $lang ? $root . 'de/' : $root;
		$blog = $home . 'blog/';
		$page = $blog . ( 'de' === $lang ? 'seite' : 'page' ) . '/2/';
		$post = new WP_Post( (object) array( 'ID' => 7 ) );
		WP_Mock::userFunction( 'is_home' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'blog' )->andReturn( $post );
		WP_Mock::userFunction( 'pll_get_post' )->with( 7, 'de' )->andReturn( 8 );
		WP_Mock::userFunction( 'get_permalink' )->with( 'de' === $lang ? 8 : 7 )->andReturn( $blog );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'get_query_var' )->with( 'paged' )->andReturn( 2 );
		WP_Mock::userFunction( 'get_pagenum_link' )->with( 2 )->andReturn( $page );
		WP_Mock::userFunction( '_x' )->andReturn( $label );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $matches );
		list( $collection, $trail ) = array_map( static fn( $node ) => json_decode( $node, true, 512, JSON_THROW_ON_ERROR ), $matches[1] );
		self::assertContains( 'CollectionPage', $collection['@type'] );
		self::assertSame( $page, $collection['url'] );
		self::assertSame( $home . '#website', $collection['isPartOf']['@id'] );
		self::assertSame( $root . '#organization', $collection['publisher']['@id'] );
		self::assertSame( array( $home, $blog ), array_column( $trail['itemListElement'], 'item' ) );
		self::assertSame( array( $label, 'Blog' ), array_column( $trail['itemListElement'], 'name' ) );
	}

	/** Product graph languages.
	 *
	 * @return array<int,array{string,string}>
	 */
	public static function product_locales(): array {
		return array( array( 'en', 'Home' ), array( 'de', 'Startseite' ) );
	}

	/** Both languages identify one publisher and preserve both public team contacts. */
	public function test_organization_retains_the_graph_id_and_public_contacts(): void {
		WP_Mock::userFunction( 'is_front_page', array( 'return' => false ) );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( $key ) => match ( $key ) {
			'home' => 'https://example.org/',
			'seopress_social_option_name' => array( 'seopress_social_knowledge_img' => 'https://example.org/logo.png' ),
			default => 'sales@de-linker.com' }
		);
		WP_Mock::userFunction( 'attachment_url_to_postid' )->with( 'https://example.org/logo.png' )->andReturn( 17 );
		WP_Mock::userFunction( 'wp_get_attachment_metadata' )->with( 17 )->andReturn(
			array(
				'width'  => 717,
				'height' => 354,
			)
		);
		WP_Mock::userFunction( 'sanitize_email', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'en' ) );
		WP_Mock::userFunction( 'pll_home_url', array( 'return' => 'https://example.org/' ) );
		WP_Mock::userFunction( 'trailingslashit', array( 'return_arg' => 0 ) );
		$node = ( new PageSchema() )->organization(
			array(
				'logo'  => '%%social_knowledge_image%%',
				'@id'   => 'https://example.org/de/#organization',
				'taxID' => 'DE367367711',
			)
		);
		$this->assertSame( 'https://example.org/#organization', $node['@id'] );
		$this->assertSame( '2024-01-24', $node['foundingDate'] );
		$this->assertArrayNotHasKey( 'taxID', $node );
		$this->assertSame( 'Sachsen-Anhalt', $node['address']['addressRegion'] );
		$this->assertSame( array( 'DE', 'AT', 'CH', 'EU' ), $node['areaServed'] );
		$this->assertContains( 'Battery Energy Storage Systems (BESS)', $node['knowsAbout'] );
		$this->assertSame( array( 'Linker Technology GmbH', 'de-linker.com' ), $node['alternateName'] );
		$this->assertSame(
			array(
				'@type'  => 'ImageObject',
				'url'    => 'https://example.org/logo.png',
				'width'  => 717,
				'height' => 354,
			),
			$node['logo']
		);
		$this->assertSame( 'DE367367711', $node['vatID'] );
		$this->assertSame( ContactChannels::company_same_as(), $node['sameAs'] );
		$this->assertStringNotContainsString( 'EcoFlow', $node['description'] );
		$this->assertSame( 'Amtsgericht Stendal HRB 33824', $node['identifier']['value'] );
		$this->assertSame( array( 'sales@de-linker.com', 'chester@de-linker.com' ), array_column( $node['contactPoint'], 'email' ) );
	}

	/**
	 * The journal's site, author and publisher belong to its published language.
	 *
	 * @dataProvider public_languages
	 * @param string $language Polylang slug.
	 * @param string $home Localized homepage.
	 * @param string $about Localized About page.
	 * @param string $role Localized job title.
	 */
	public function test_localized_journal_graph( string $language, string $home, string $about, string $role ): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $language );
		WP_Mock::userFunction( 'pll_home_url' )->andReturnUsing( static fn( $lang ) => 'de' === $lang ? 'https://example.org/de/' : 'https://example.org/' );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://example.org/plugin/assets/chester-john.webp' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( false );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'about/chester-john' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 10, 'de' )->andReturn( 11 );
		WP_Mock::userFunction( 'get_permalink' )->with( 'de' === $language ? 11 : 10 )->andReturn( $about );
		$schema  = new PageSchema();
		$website = $schema->website( array( 'description' => 'EcoFlow' ) );
		$this->assertSame( $home, $website['url'] );
		$this->assertSame( array( '@id' => 'https://example.org/#organization' ), $website['publisher'] );
		$this->assertSame( 'Linker Technology GmbH', $website['alternateName'] );
		$this->assertSame( $language, $website['inLanguage'] );
		$this->assertStringContainsString( 'de' === $language ? 'PV- und Batteriespeichersysteme' : 'Residential and C&I', $website['description'] );
		$this->assertStringNotContainsString( 'EcoFlow', $website['description'] );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( null );
		$node = $schema->article_schema(
			array(
				'author'    => array( 'name' => 'Chester John' ),
				'publisher' => array( 'logo' => 'logo' ),
			)
		);
		$this->assertSame( $about, $node['author']['url'] );
		$this->assertSame( 'https://example.org/#chester-john', $node['author']['@id'] );
		$this->assertSame( $role, $node['author']['jobTitle'] );
		$this->assertContains( 'ZEREZ-ID (NELEV § 4)', $node['author']['knowsAbout'] );
		$this->assertContains( 'VDE-AR-N 4110', $node['author']['knowsAbout'] );
		$this->assertSame( 'https://example.org/#organization', $node['author']['worksFor']['@id'] );
		$this->assertSame( ContactChannels::chester_same_as(), $node['author']['sameAs'] );
		$this->assertSame( array( '@id' => 'https://example.org/#organization' ), $node['publisher'] );
		$template_author                = new \WP_User();
		$template_author->user_nicename = 'chester-john';
		$post                           = new WP_Post( (object) array( 'post_author' => '61' ) );
		WP_Mock::userFunction( 'get_userdata' )->with( 61 )->andReturn( $template_author );
		$person = $schema->author_schema( array( 'name' => '[[name]]' ), array( 'post' => $post ) );
		$this->assertSame( $node['author'], $person );
		$team = array( 'name' => 'Editorial team' );
		$this->assertSame( $team, $schema->author_schema( $team ) );
	}

	/** BlogPosting timestamps use UTC ISO-8601 and modified is never earlier than published. */
	public function test_article_schema_emits_utc_iso_timestamps_with_modified_never_before_published(): void {
		$post                  = new WP_Post(
			(object) array(
				'ID'                => 77,
				'post_type'         => 'post',
				'post_name'         => 'same-day-chester-guide',
				'post_author'       => '61',
				'post_status'       => 'publish',
				'post_password'     => '',
				'post_date_gmt'     => '2026-12-14 01:32:46',
				'post_modified_gmt' => '2026-12-14 01:32:46',
			)
		);
		$author                = new \WP_User();
		$author->user_nicename = 'chester-john';
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_userdata' )->with( 61 )->andReturn( $author );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( 'https://example.org/plugin/assets/chester-john.webp' );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'about/chester-john' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( $id ): string => $id instanceof WP_Post ? 'https://example.org/guide/' : 'https://example.org/about/chester-john/'
		);
		$node = ( new PageSchema() )->article_schema(
			array(
				'datePublished' => '2026-12-14T09:32:46+08:00',
			)
		);
		$this->assertSame( '2026-12-14T01:32:46+00:00', $node['datePublished'] );
		$this->assertSame( '2026-12-14T01:32:46+00:00', $node['dateModified'] );
	}

	/** Woo's manufacturer and product facts survive the removal of its retail entity. */
	public function test_only_retail_entity_removed(): void {
		$this->assertSame( array( 'breadcrumblist' ), ( new PageSchema() )->strip_online_store_type( array( 'product', 'onlinestore', 'breadcrumblist' ) ) );
	}

	/**
	 * The configured English About and Contact templates reference the public graph.
	 *
	 * @dataProvider custom_page_types
	 * @param string $slug English page slug.
	 * @param string $type Page schema type.
	 * @param string $field Organization relation.
	 */
	public function test_custom_graph_nodes( string $slug, string $type, string $field ): void {
		$post = new WP_Post(
			(object) array(
				'post_type' => 'page',
				'post_name' => $slug,
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$input  = array(
			'@type' => array( $type, 'WebPage' ),
			$field  => array(
				'@type' => 'Organization',
				'name'  => 'Linker',
			),
		);
		$result = ( new PageSchema() )->about_publisher( '<script type="application/ld+json">' . json_encode( $input ) . '</script>' );
		$node   = json_decode( strip_tags( $result ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( array( '@id' => 'https://example.org/#organization' ), $node[ $field ] );
		$this->assertSame( array( '@id' => 'https://example.org/#website' ), $node['isPartOf'] );
		if ( 'about' === $slug ) {
			$this->assertSame( array( array( '@id' => 'https://example.org/#chester-john' ) ), $node['mentions'] );
		}
	}

	/**
	 * English custom page templates.
	 *
	 * @return list<list<string>>
	 */
	public static function custom_page_types(): array {
		return array( array( 'about', 'AboutPage', 'about' ), array( 'contact', 'ContactPage', 'mainEntity' ) );
	}

	/**
	 * Public journal languages.
	 *
	 * @return array<string,list<string>>
	 */
	public static function public_languages(): array {
		return array(
			'English' => array( 'en', 'https://example.org/', 'https://example.org/about/chester-john/', 'Storage Solutions Specialist' ),
			'German'  => array( 'de', 'https://example.org/de/', 'https://example.org/de/ueber-uns/chester-john/', 'Spezialist für Speicherlösungen' ),
		);
	}

	/**
	 * Resolved English and German public page graphs.
	 *
	 * @dataProvider page_graphs
	 * @param string $slug Page slug.
	 * @param string $lang Page language.
	 * @param string $type Expected local page schema type; blank for SEOPress-owned pages.
	 * @param int    $depth Breadcrumb depth.
	 * @param int    $matrix_nodes Total nodes on a compatibility matrix parent.
	 */
	public function test_public_page_graphs( string $slug, string $lang, string $type, int $depth, int $matrix_nodes = 0 ): void {
		$root  = 'https://example.org/';
		$home  = 'de' === $lang ? $root . 'de/' : $root;
		$about = $home . ( 'de' === $lang ? 'ueber-uns/' : 'about/' );
		$url   = $home . $slug . '/';
		$post  = new WP_Post(
			(object) array(
				'ID'          => 5,
				'post_name'   => $slug,
				'post_type'   => 'page',
				'post_parent' => 10,
			)
		);
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		WP_Mock::userFunction( 'get_permalink' )->with( $post )->andReturn( $url );
		WP_Mock::userFunction( 'get_permalink' )->with( 10 )->andReturn( $about );
		WP_Mock::userFunction( 'get_the_title' )->with( $post )->andReturn( $slug );
		WP_Mock::userFunction( 'get_the_title' )->with( 10 )->andReturn( 'About' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( $root );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'about' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'about/chester-john' )->andReturn( new WP_Post( (object) array( 'ID' => 10 ) ) );
		WP_Mock::userFunction( 'pll_get_post' )->with( 10, 'de' )->andReturn( 10 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( $lang );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturnUsing( static fn( $set ) => in_array( $slug, (array) $set, true ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( 'Page description' );
		WP_Mock::userFunction( 'plugins_url' )->andReturn( $root . 'assets/chester-john.webp' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		WP_Mock::userFunction( '_x' )->andReturn( 'Home' );
		WP_Mock::userFunction( '__' )->andReturnArg( 0 );
		ob_start();
		( new PageSchema() )->print_blocks();
		$html = (string) ob_get_clean();
		preg_match_all( '#<script[^>]+>(.*?)</script>#s', $html, $scripts );
		$nodes = array_map( static fn( $json ) => json_decode( $json, true, 512, JSON_THROW_ON_ERROR ), $scripts[1] );
		if ( $matrix_nodes ) {
			self::assertCount( $matrix_nodes, $nodes );
			$faq = array_shift( $nodes );
			self::assertSame( 'FAQPage', $faq['@type'] );
			self::assertSame( $url . '#faq', $faq['@id'] );
			self::assertSame( $lang, $faq['inLanguage'] );
			self::assertCount( 4, $faq['mainEntity'] );
			$rows = \Linker\Commerce\Presentation\CompatibilityMatrixPage::faqs();
			self::assertSame( array_column( $rows, 'question' ), array_column( $faq['mainEntity'], 'name' ) );
			self::assertSame( array_column( $rows, 'answer' ), array_column( array_column( $faq['mainEntity'], 'acceptedAnswer' ), 'text' ) );
		}
		$crumb = array_pop( $nodes );
		$this->assertSame( 'BreadcrumbList', $crumb['@type'] );
		$this->assertCount( $depth, $crumb['itemListElement'] );
		$this->assertSame( $url, $crumb['itemListElement'][ $depth - 1 ]['item'] );
		if ( 3 === $depth ) {
			$this->assertSame( $about, $crumb['itemListElement'][1]['item'] );
		}
		if ( in_array( $slug, array( 'about', 'ueber-uns' ), true ) ) {
			$person = array_shift( $nodes );
			$this->assertSame( 'Person', $person['@type'] );
			$this->assertSame( $root . '#chester-john', $person['@id'] );
			$this->assertSame( $root . 'assets/chester-john.webp', $person['image'] );
			$this->assertContains( 'Inverter-Battery Pairing', $person['knowsAbout'] );
		}
		if ( '' === $type ) {
			$this->assertSame( array(), $nodes );
			return;
		}
		$this->assertCount( 1, $nodes );
		$this->assertContains( $type, (array) $nodes[0]['@type'] );
		$this->assertSame( $root . '#organization', $nodes[0]['publisher']['@id'] );
		$this->assertSame( $home . '#website', $nodes[0]['isPartOf']['@id'] );
		if ( in_array( $slug, array( 'solution-configurator', 'loesungskonfigurator' ), true ) ) {
			$service = $nodes[0]['mainEntity'];
			$this->assertSame( $lang, $nodes[0]['inLanguage'] );
			$this->assertSame( $url . '#webpage', $nodes[0]['@id'] );
			$this->assertSame( 'Service', $service['@type'] );
			$this->assertSame( $url . '#service', $service['@id'] );
			$this->assertSame( 'Page description', $service['description'] );
			$this->assertSame( $nodes[0]['publisher'], $service['provider'] );
			$this->assertSame( 'EU', $service['areaServed'] );
			$this->assertSame( 'de' === $lang ? 'Online-Auslegung für PV- und Batteriespeichersysteme' : 'Online PV and Battery Storage System Sizing Tool', $service['serviceType'] );
		}
		if ( str_contains( $slug, 'kompatibilitaet' ) || str_contains( $slug, 'compatibility' ) ) {
			$this->assertSame( $lang, $nodes[0]['inLanguage'] );
			$this->assertSame( 'Dataset', $nodes[0]['mainEntity']['@type'] );
			$this->assertSame( $url . '#dataset', $nodes[0]['mainEntity']['@id'] );
			$this->assertNotContains( 'TOR Erzeuger', $nodes[0]['mainEntity']['variableMeasured'] );
			$dataset = $nodes[0]['mainEntity'];
			$this->assertSame( OpenDatasetRegistry::LICENSE_URL, $dataset['license'] );
			$this->assertSame( OpenDatasetRegistry::SPATIAL_COVERAGE, $dataset['spatialCoverage'] );
			$this->assertTrue( $dataset['isAccessibleForFree'] );
			$this->assertNotEmpty( $dataset['keywords'] );
			$this->assertSame( OpenDatasetRegistry::LAST_MODIFIED, $dataset['dateModified'] );
			$this->assertSame( $root . '#organization', $dataset['creator']['@id'] );
			$this->assertCount( 1, $dataset['distribution'] );
			$this->assertSame( 'text/csv', $dataset['distribution'][0]['encodingFormat'] );
			$this->assertSame( $root . 'downloads/engineering-toolkit/linker-inverter-battery-compatibility-matrix.csv', $dataset['distribution'][0]['contentUrl'] );
		}
	}

	/**
	 * Public pages and the template responsible for their top-level node.
	 *
	 * @return list<array{string,string,string,int,4?:int}>
	 */
	public static function page_graphs(): array {
		$cases = array(
			array( 'inverter-battery-compatibility', 'en', 'WebPage', 2, 3 ),
			array( 'wechselrichter-speicher-kompatibilitaet', 'de', 'WebPage', 2, 3 ),
			array( 'solution-configurator', 'en', 'WebPage', 2 ),
			array( 'loesungskonfigurator', 'de', 'WebPage', 2 ),
			array( 'contact', 'en', '', 2 ),
			array( 'kontakt', 'de', 'ContactPage', 2 ),
			array( 'faq-download', 'en', '', 2 ),
			array( 'faq-dokumente', 'de', 'CollectionPage', 2 ),
			array( 'sitemap', 'en', 'CollectionPage', 2 ),
			array( 'seitenverzeichnis', 'de', 'CollectionPage', 2 ),
			array( 'about', 'en', '', 2 ),
			array( 'ueber-uns', 'de', 'AboutPage', 2 ),
			array( 'capability', 'en', 'WebPage', 3 ),
			array( 'leistungsfaehigkeit', 'de', 'WebPage', 3 ),
		);
		foreach ( array( 'imprint', 'privacy-policy', 'terms-of-sale', 'refund-returns' ) as $slug ) {
			$cases[] = array( $slug, 'en', 'WebPage', 2 );
		}
		foreach ( array( 'impressum', 'datenschutz', 'verkaufsbedingungen', 'rueckgabe-erstattung' ) as $slug ) {
			$cases[] = array( $slug, 'de', 'WebPage', 2 );
		}
		return $cases;
	}

	/**
	 * The public comparison landing is discoverable; shared selections keep their noindex contract.
	 *
	 * @dataProvider comparison_queries
	 * @param array<string,string> $query Selection query.
	 */
	public function test_comparison_schema_only_for_clean_landing( array $query ): void {
		$post = new WP_Post(
			(object) array(
				'ID'        => 25,
				'post_name' => 'produkte-vergleichen',
				'post_type' => 'page',
			)
		);
		$url  = 'https://example.org/de/produkte-vergleichen/';
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );
		$skus = BenchmarkProducts::skus();
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $id ): string => is_int( $id ) && $id > 10000 ? 'https://example.org/de/produkt/' . $id . '/' : $url );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( $post );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id ): int => 25 === $id ? $id : $id + 10000 );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->andReturn( 0 );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Produkte vergleichen' );
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de' );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( 'https://example.org/de/' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturnUsing( static fn( $names ): bool => in_array( $post->post_name, (array) $names, true ) );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://example.org/' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing( static fn( $id, $key ): string => '_sku' === $key ? ( $skus[ $id ] ?? '' ) : ( 25 === $id ? 'Modelle vergleichen' : '' ) );
		WP_Mock::userFunction( '_x' )->andReturn( 'Startseite' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );
		$previous = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the test’s query fixture.
		try {
			$_GET = $query;
			ob_start();
			( new PageSchema() )->print_blocks();
			$html = (string) ob_get_clean();
		} finally {
			$_GET = $previous;
		}
		if ( $query ) {
			$this->assertSame( '', $html );
			return;
		}
		if ( 1 !== preg_match( '#<script[^>]*>(.*?)</script>#s', $html, $script ) ) {
			self::fail( 'Missing comparison page graph.' );
		}
		$page = json_decode( $script[1], true, 512, JSON_THROW_ON_ERROR );
		self::assertSame( 'de', $page['inLanguage'] );
		self::assertSame( 'ItemList', $page['mainEntity']['@type'] );
		self::assertSame( count( $skus ), $page['mainEntity']['numberOfItems'] );
		$urls = array_column( $page['mainEntity']['itemListElement'], 'url' );
		self::assertCount( 16, array_unique( $urls ) );
		foreach ( $urls as $item ) {
			self::assertStringStartsWith( 'https://example.org/de/produkt/', $item );
		}
		$this->assertStringContainsString( '"@type":"WebPage"', $html );
		$this->assertStringContainsString( '"@type":"BreadcrumbList"', $html );
		$this->assertStringContainsString( '"name":"Startseite"', $html );
		$this->assertStringContainsString( '"name":"Produkte vergleichen"', $html );
	}

	/**
	 * Clean and shared comparison URLs.
	 *
	 * @return array<string,array{array<string,string>}>
	 */
	public static function comparison_queries(): array {
		return array(
			'landing'   => array( array() ),
			'selection' => array( array( 'ids' => '12,19' ) ),
			'empty cap' => array( array( 'capped' => '' ) ),
		);
	}

	/** A breadcrumb names what the browser displays, including decoded ampersands. */
	public function test_article_breadcrumb_follows_the_localized_journal(): void {
		$post = new WP_Post(
			(object) array(
				'ID'        => 20,
				'post_type' => 'post',
			)
		);
		$blog = new WP_Post(
			(object) array(
				'ID'        => 14,
				'post_type' => 'page',
			)
		);
		WP_Mock::userFunction( 'get_queried_object', array( 'return' => $post ) );
		WP_Mock::userFunction(
			'get_the_title',
			array(
				'args'   => array( $post ),
				'return' => 'C&#038;I-Speicher',
			)
		);
		WP_Mock::userFunction(
			'get_the_title',
			array(
				'args'   => array( 14 ),
				'return' => 'Blog',
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( $post ),
				'return' => 'https://example.org/de/ci/',
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( 15 ),
				'return' => 'https://example.org/de/blog/',
			)
		);
		WP_Mock::userFunction(
			'get_page_by_path',
			array(
				'args'   => array( 'blog' ),
				'return' => $blog,
			)
		);
		WP_Mock::userFunction(
			'get_option',
			array(
				'args'   => array( 'page_for_posts' ),
				'return' => 14,
			)
		);
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'product' ),
				'return' => false,
			)
		);
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'post' ),
				'return' => true,
			)
		);
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction(
			'pll_home_url',
			array(
				'args'   => array( 'de' ),
				'return' => 'https://example.org/de/',
			)
		);
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 14, 'de' ),
				'return' => 15,
			)
		);
		WP_Mock::userFunction( 'trailingslashit', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_strip_all_tags', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( '_x', array( 'return' => 'Startseite' ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( $v, $flags ) => json_encode( $v, $flags ) ) );

		ob_start();
		( new PageSchema() )->print_blocks();
		$json  = trim( strip_tags( (string) ob_get_clean() ) );
		$trail = json_decode( $json, true, 512, JSON_THROW_ON_ERROR )['itemListElement'];
		$this->assertSame( array( 'Startseite', 'Blog', 'C&I-Speicher' ), array_column( $trail, 'name' ) );
		$this->assertSame( array( 'https://example.org/de/', 'https://example.org/de/blog/', 'https://example.org/de/ci/' ), array_column( $trail, 'item' ) );
	}
}
