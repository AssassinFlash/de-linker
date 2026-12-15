<?php
/**
 * Tests for the product page's structured data.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Storefront\ProductSchema;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Product;
use WP_Mock;

/**
 * Tests for ProductSchema: the equipment node carries the product's own facts,
 * never a price, and an unknown fact is left out rather than guessed.
 *
 * @covers \Linker\Commerce\Storefront\ProductSchema
 */
final class ProductSchemaTest extends TestCase {

	/**
	 * Search preserves an authored title and a product's descriptive Woo name.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_titles_respect_authored_descriptions(): void {
		$product = $this->product();
		WP_Mock::userFunction( 'is_singular', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_the_ID', array( 'return' => self::PRODUCT ) );
		WP_Mock::userFunction( 'wc_get_product', array( 'return' => $product ) );
		WP_Mock::userFunction( 'get_post_meta', array( 'return_in_order' => array( 'Authored title', '', '' ) ) );
		WP_Mock::userFunction( 'linker_i18n_is_de', array( 'return_in_order' => array( false, true ) ) );
		$schema = $this->schema();
		$this->assertSame( 'Authored title', $schema->title( 'Authored title' ) );
		$this->assertSame( 'GoodWe GW5.1-BAT-D-G21 – 5.1 kWh High-Voltage LFP Battery', $schema->title( 'Existing' ) );
		$this->assertSame( 'GoodWe GW5.1-BAT-D-G21 – 5,1 kWh Hochvolt-LFP-Speicher', $schema->title( 'Existing' ) );
	}

	/** Descriptive product names outside the curated set retain their existing title. */
	public function test_unlisted_model_keeps_its_title(): void {
		$name    = 'GoodWe GW10K-ET-20 – 10 kW 3-Phase Hybrid Inverter';
		$product = $this->product( model: array( 'GW10K-ET-20' ), name: $name );
		WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		WP_Mock::userFunction( 'get_the_ID' )->andReturn( self::PRODUCT );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( $product );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, '_seopress_titles_title', true )->andReturn( '' );
		$title = $name . ' | Linker';
		$this->assertSame( $title, $this->schema()->title( $title ) );
	}

	/** The curated model maps cover every model in both languages and their length contracts. */
	public function test_localized_model_title_contract(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled product copy.
		$map = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/data/product-seo-titles.json' ), true, 512, JSON_THROW_ON_ERROR );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled product copy.
		$descriptions = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/data/product-seo-descriptions.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertCount( 91, $map );
		$count = 0;
		foreach ( $map as $languages ) {
			foreach ( $languages as $locale => $title ) {
				++$count;
				$this->assertContains( $locale, array( 'en', 'de' ) );
				$this->assertGreaterThanOrEqual( 48, mb_strlen( $title ) );
				$this->assertLessThanOrEqual( 58, mb_strlen( $title ) );
				$this->assertStringNotContainsString( '|', $title );
				$this->assertDoesNotMatchRegularExpression( '/\d+[.,]?\d*[–-]\d+\s*kW/u', $title );
				$this->assertDoesNotMatchRegularExpression( '/\b(?:wholesal|distributor|reseller|gro[ßs]s?h[aä]ndl|gro[ßs]s?handel)\w*/iu', $title );
			}
		}
		$this->assertSame( 182, $count );
		$this->assertCount( 91, $descriptions );
		$description_count = 0;
		foreach ( $descriptions as $languages ) {
			foreach ( $languages as $locale => $description ) {
				++$description_count;
				$this->assertContains( $locale, array( 'en', 'de' ) );
				$this->assertGreaterThanOrEqual( 135, mb_strlen( $description ) );
				$this->assertLessThanOrEqual( 156, mb_strlen( $description ) );
				$this->assertDoesNotMatchRegularExpression( '/(?:Protection|Interface|Phases|Schutzart|Schnittstelle|Phasen):/u', $description );
				$this->assertDoesNotMatchRegularExpression( '/\b(?:wholesal|distributor|reseller|gro[ßs]s?h[aä]ndl|gro[ßs]s?handel)\w*/iu', $description );
			}
		}
		$this->assertSame( 182, $description_count );
	}

	private const PRODUCT = 6521;

	/** Public Woo record used by the structured data consumer.
	 *
	 * @param array<int,array<string,mixed>> $documents Authorized documents.
	 */
	private function schema( array $documents = array() ): ProductSchema {
		return new ProductSchema(
			array(
				'source_revision' => 'product-schema-test',
				'products'        => array(
					array(
						'product_id'           => self::PRODUCT,
						'published_locale_ids' => array( self::PRODUCT ),
						'locale_product_ids'   => array( 'en' => self::PRODUCT ),
						'model'                => 'GW5.1-BAT-D-G21',
						'brand'                => 'GoodWe',
					),
				),
				'documents'       => $documents,
			)
		);
	}

	/**
	 * JSON encoding is the real one; everything else the class touches is mocked per test.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, '_tv_legacy_acf_json', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, '_tv_b2b_figures', true )->andReturn( '' )->byDefault();
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, \Linker\Commerce\Products\Publication\CompatibilityClaims::META_KEY, true )->andReturn( '' );
		WP_Mock::userFunction( 'get_the_terms' )->with( self::PRODUCT, 'pa_application' )->andReturn( false );
		WP_Mock::userFunction( 'get_the_terms' )->with( self::PRODUCT, 'pa_phase' )->andReturn( false );

		WP_Mock::userFunction( 'pll_get_post' )->with( self::PRODUCT, 'en' )->andReturn( self::PRODUCT );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, 'linker_specs', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://de-linker.com' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( $value ) => rtrim( $value, '/' ) . '/' );
		WP_Mock::userFunction( 'sanitize_title' )->andReturnUsing( static fn( $value ) => strtolower( $value ) );
		WP_Mock::userFunction( 'get_the_title' )->with( self::PRODUCT )->andReturn( 'GoodWe GW5.1-BAT-D-G21' );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, '_sku', true )->andReturn( 'DLK-GOODWE-GW51BATDG21' );
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction(
			'wp_json_encode',
			array( 'return' => static fn( $value, $flags = 0 ) => json_encode( $value, $flags ) )
		);
		WP_Mock::userFunction(
			'wp_strip_all_tags',
			array( 'return' => static fn( $value ) => strip_tags( (string) $value ) )
		);
	}

	/**
	 * The hook the block is printed on.
	 */
	public function test_register_adds_the_block_to_the_head(): void {
		$schema = $this->schema();
		WP_Mock::expectActionAdded( 'wp_head', array( $schema, 'print_block' ) );
		WP_Mock::expectFilterAdded( 'seopress_titles_title', array( $schema, 'title' ), 45 );
		WP_Mock::expectFilterAdded( 'seopress_titles_desc', array( $schema, 'description' ), 45 );

		foreach ( array( 'seopress_social_og_title', 'seopress_social_twitter_card_title', 'seopress_social_og_desc', 'seopress_social_twitter_card_desc' ) as $filter ) {
			WP_Mock::expectFilterAdded( $filter, array( $schema, 'social' ), 45 );
		}
		$schema->register();

		$this->assertConditionsMet();
	}

	/**
	 * Keep a manually edited description; otherwise use the product's public facts.
	 *
	 * @dataProvider meta_sources
	 *
	 * @param string $stored    Saved value.
	 * @param bool   $generated Expect the public model summary.
	 */
	public function test_search_uses_the_native_or_generated_description( string $stored, bool $generated ): void {
		$product = $this->product();
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'product' ),
				'return' => true,
			)
		);
		WP_Mock::userFunction( 'get_the_ID', array( 'return' => self::PRODUCT ) );
		WP_Mock::userFunction(
			'wc_get_product',
			array(
				'args'   => array( self::PRODUCT ),
				'return' => $product,
			)
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( self::PRODUCT, '_seopress_titles_desc', true ),
				'return' => $stored,
			)
		);
		$schema = $this->schema();
		$value  = $schema->description( 'Project notes for GoodWe GW5.1-BAT-D-G21.' );
		if ( $generated ) {
			$this->assertSame( $schema->data( $product )['description'], $value );
			$this->assertGreaterThanOrEqual( 120, mb_strlen( $value ) );
			$this->assertLessThanOrEqual( 158, mb_strlen( $value ) );
		} else {
			$this->assertSame( 'Project notes for GoodWe GW5.1-BAT-D-G21.', $value );
		}
	}

	/**
	 * Product meta sources.
	 *
	 * @return array<string,array{string,bool}>
	 */
	public static function meta_sources(): array {
		return array(
			'auto'   => array( '', true ),
			'manual' => array( 'Project notes for %%post_title%%.', false ),
		);
	}

	/**
	 * Every fact the page shows about the product, under the name schema.org
	 * gives it. The values are the ones the live page carries today.
	 */
	public function test_the_block_carries_the_products_own_facts(): void {
		$document = array(
			'product_ids'      => array( self::PRODUCT ),
			'document_id'      => 'datasheet',
			'blob_sha256'      => 'fixture',
			'aliases'          => array(),
			'citation_aliases' => array( 'gw51.pdf' ),
			'url'              => 'https://de-linker.com/gw51.pdf',
			'title'            => 'Battery data sheet',
			'type'             => 'datasheet',
			'lang'             => 'EN',
		);
		$rating   = array(
			'value'    => 5.12,
			'unit'     => 'kWh',
			'citation' => array( 'doc' => 'gw51.pdf' ),
		);
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, '_tv_b2b_figures', true )->andReturn( array( 'rated_energy_kwh' => $rating ) );
		WP_Mock::userFunction( 'get_post_meta' )->with( self::PRODUCT, EvidenceBindings::META_KEY, true )->andReturn(
			array(
				'rated_energy_kwh' => array(
					'figure_revision' => Publication::figure_revision( $rating ),
					'document_id'     => $document['document_id'],
					'blob_sha256'     => $document['blob_sha256'],
				),
			)
		);
		$schema  = $this->schema( array( $document ) );
		$product = $this->product();
		$facts   = $schema->facts( $product );
		$data    = $schema->data( $product );

		$this->assertEqualsCanonicalizing( array( 'name', 'description', 'url', 'sku', 'mpn', 'brand', 'model', 'category', 'image', 'subjectOf', 'additionalProperty' ), array_keys( $facts ) );
		$this->assertSame(
			array(
				'@type' => 'Brand',
				'name'  => 'GoodWe',
			),
			$facts['brand']
		);
		$this->assertSame( 'https://schema.org', $data['@context'] );
		$this->assertSame( 'Thing', $data['@type'] );
		$this->assertSame( 'https://de-linker.com/product/gw51/#product', $data['@id'] );
		$this->assertSame( 'https://de-linker.com/product/gw51/', $data['mainEntityOfPage'] );
		$this->assertSame( 'GoodWe GW5.1-BAT-D-G21 (ESA battery module, 5.12 kWh)', $data['name'] );
		$this->assertSame( $data['mainEntityOfPage'], $data['url'] );
		$this->assertStringContainsString( '5.12 kWh', $data['description'] );
		$this->assertSame( 'https://de-linker.com/full.png', $data['image'] );
		$this->assertSame( 'DigitalDocument', $data['subjectOf'][0]['@type'] );
		$this->assertSame( $document['url'], $data['subjectOf'][0]['url'] );
		$this->assertSame( 'en', $data['subjectOf'][0]['inLanguage'] );
		$this->assertSame( $facts['subjectOf'], $data['subjectOf'] );
		$identifiers = array_column( $data['identifier'], null, 'propertyID' );
		foreach ( array(
			'sku'      => 'DLK-GOODWE-GW51BATDG21',
			'mpn'      => 'GW5.1-BAT-D-G21',
			'brand'    => 'GoodWe',
			'model'    => 'GW5.1-BAT-D-G21',
			'category' => 'Home Storage',
		) as $id => $value ) {
			$this->assertSame( 'PropertyValue', $identifiers[ $id ]['@type'] );
			$this->assertSame( $value, $identifiers[ $id ]['value'] );
		}
		$nominal = array_column( $facts['additionalProperty'], null, 'name' )['Nominal battery energy'];
		$this->assertSame( 5.12, $nominal['value'] );
		$this->assertContains( $nominal, $data['identifier'] );
		$this->assertEqualsCanonicalizing( array( '@context', '@type', '@id', 'mainEntityOfPage', 'name', 'url', 'description', 'image', 'subjectOf', 'identifier' ), array_keys( $data ) );
		$this->assertConditionsMet();
	}

	/** A cabinet's authorized operating voltage is available in the structured product specifications. */
	public function test_properties_use_the_operating_voltage_range(): void {
		$facts   = new \Linker\Commerce\Products\SelectionFactSet( 'battery-systems', 'commercial', 'unknown', 'unknown', 'unknown', 'unknown', 'unknown' );
		$values  = ( new \ReflectionMethod( ProductSchema::class, 'properties' ) )->invoke(
			$this->schema(),
			self::PRODUCT,
			$facts,
			array( 'operating_voltage_range_v' => array( 'value' => '700 ~ 1000' ) ),
			array()
		);
		$voltage = array_column( $values, null, 'name' )['Battery voltage range'];
		$this->assertSame( '700 ~ 1000', $voltage['value'] );
		$this->assertSame( 'VLT', $voltage['unitCode'] );
	}

	/**
	 * The gate #11 owns: this block lands in pages LiteSpeed serves to
	 * anonymous visitors, so a price in it would leak what the gate hides.
	 */
	public function test_the_block_never_carries_a_price(): void {
		$schema = $this->schema();
		$json   = $schema->encoded( $this->product() );

		foreach ( array( '"price"', 'priceCurrency', 'listPrice', 'lowPrice', 'Net price', '€' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $json, "the block must not carry $forbidden" );
		}
		$this->assertStringNotContainsString( '"offers"', $json );
		$this->assertConditionsMet();
	}

	/**
	 * A fact the product does not have is left out. An empty string is a
	 * claim that the value is nothing; an absent key is no claim at all.
	 */
	public function test_a_missing_fact_is_left_out_rather_than_emptied(): void {
		$schema = $this->schema();
		$data   = $schema->facts( $this->product( sku: '', model: array(), image: 0, category: array() ) );

		$this->assertArrayNotHasKey( 'sku', $data );
		$this->assertArrayNotHasKey( 'model', $data );
		$this->assertArrayNotHasKey( 'image', $data );
		$this->assertArrayNotHasKey( 'category', $data );
		$this->assertArrayHasKey( 'name', $data );
		$this->assertConditionsMet();
	}

	/**
	 * A product without a brand term gets no brand and no manufacturer: the
	 * one thing the block must never do is name this company as the maker of
	 * somebody else's inverter.
	 */
	public function test_a_product_without_a_brand_says_nothing_about_a_brand(): void {
		$schema = $this->schema();
		$data   = $schema->facts( $this->product( brand: array() ) );

		$this->assertArrayNotHasKey( 'brand', $data );
		$this->assertArrayNotHasKey( 'manufacturer', $data );
		$this->assertConditionsMet();
	}

	/**
	 * The German page's block must carry the German address, the way every
	 * link on that page does.
	 */
	public function test_the_url_is_the_permalink_of_the_page_that_prints_the_block(): void {
		$schema = $this->schema();
		$data   = $schema->data( $this->product( permalink: 'https://de-linker.com/de/produkt/gw51/' ) );

		$this->assertSame( 'https://de-linker.com/de/produkt/gw51/', $data['url'] );
		$this->assertConditionsMet();
	}

	/**
	 * A product named with a `<` would otherwise close the script element and
	 * spill the block onto the page as text.
	 */
	public function test_a_less_than_sign_cannot_end_the_script_element(): void {
		$schema = $this->schema();
		$json   = $schema->encoded( $this->product( name: 'Inverter &lt;/script&gt;&lt;b&gt;x' ) );

		// The name reaches the block HTML-decoded and tag-stripped, as the
		// page's own heading does; what is left is the character, not an entity.
		$this->assertStringNotContainsString( '<', $json );
		$this->assertStringContainsString( '\u003C/script>', $json );
		$this->assertStringContainsString( 'Inverter', $json );
		$this->assertConditionsMet();
	}

	/**
	 * The name the page prints is HTML-decoded first ('C&I'), because the
	 * encoder escapes for itself and the heading above the block is decoded.
	 */
	public function test_the_name_is_the_decoded_one_the_page_prints(): void {
		$schema = $this->schema();
		$data   = $schema->data( $this->product( name: 'C&amp;I inverter &lt;GW&gt;' ) );

		$this->assertSame( 'C&I inverter <GW>', $data['name'] );
		$this->assertConditionsMet();
	}

	/**
	 * Nothing is printed for a request that is not a product page.
	 */
	public function test_nothing_is_printed_off_a_product_page(): void {
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'product' ),
				'return' => false,
			)
		);
		$schema = $this->schema();

		ob_start();
		$schema->print_block();
		$printed = (string) ob_get_clean();

		$this->assertSame( '', $printed );
		$this->assertConditionsMet();
	}

	/**
	 * The product emitter contributes one equipment node to the unified graph.
	 */
	public function test_a_product_page_prints_one_equipment_node(): void {
		WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'product' ),
				'return' => true,
			)
		);
		WP_Mock::userFunction( 'get_the_ID', array( 'return' => self::PRODUCT ) );
		$product = $this->product();
		WP_Mock::userFunction(
			'wc_get_product',
			array(
				'args'   => array( self::PRODUCT ),
				'return' => $product,
			)
		);

		ob_start();
		( $this->schema() )->print_block();
		$printed = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $printed, 'type="application/ld+json"' ) );
		$this->assertStringContainsString( '"@type":"Thing"', $printed );
		$this->assertStringNotContainsString( '"ProductGroup"', $printed );
		$this->assertStringNotContainsString( '"Product"', $printed );
		$this->assertConditionsMet();
	}

	/**
	 * A product page of a product that is not a product (a deleted one, a
	 * variation whose parent is gone) prints nothing.
	 */
	public function test_a_page_without_a_product_prints_nothing(): void {
		WP_Mock::userFunction(
			'is_singular',
			array(
				'args'   => array( 'product' ),
				'return' => true,
			)
		);
		WP_Mock::userFunction( 'get_the_ID', array( 'return' => self::PRODUCT ) );
		WP_Mock::userFunction(
			'wc_get_product',
			array(
				'args'   => array( self::PRODUCT ),
				'return' => false,
			)
		);

		ob_start();
		( $this->schema() )->print_block();
		$printed = (string) ob_get_clean();

		$this->assertSame( '', $printed );
		$this->assertConditionsMet();
	}

	/**
	 * A product double with the values product 6521 holds on the live site.
	 *
	 * @param array<int, string>|null $brand       pa_brand terms (null: GoodWe).
	 * @param array<int, string>|null $model       pa_model terms (null: the model code).
	 * @param array<int, string>|null $category    product_cat terms (null: Home Storage).
	 * @param string                  $name        Product name.
	 * @param string                  $sku         SKU.
	 * @param string                  $stock_status WooCommerce stock status.
	 * @param int                     $image       Featured attachment ID.
	 * @param string                  $permalink   The page's own address.
	 */
	private function product(
		?array $brand = null,
		?array $model = null,
		?array $category = null,
		string $name = 'GoodWe GW5.1-BAT-D-G21 (ESA battery module, 5.12 kWh)',
		string $sku = 'DLK-GOODWE-GW51BATDG21',
		string $stock_status = 'instock',
		int $image = 900,
		string $permalink = 'https://de-linker.com/product/gw51/'
	): WC_Product {
		$terms = array(
			'pa_brand'    => null === $brand ? array( 'GoodWe' ) : $brand,
			'pa_series'   => array(),
			'pa_model'    => null === $model ? array( 'GW5.1-BAT-D-G21' ) : $model,
			'product_cat' => null === $category ? array( 'Home Storage' ) : $category,
		);
		foreach ( $terms as $taxonomy => $names ) {
			WP_Mock::userFunction(
				'get_the_terms',
				array(
					'args'   => array( self::PRODUCT, $taxonomy ),
					'return' => array() === $names ? false : array_map(
						static fn( string $term ) => (object) array(
							'name'    => $term,
							'slug'    => 'home-storage',
							'term_id' => 42,
						),
						array_values( $names )
					),
				)
			);
		}
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( self::PRODUCT ),
				'return' => $permalink,
			)
		);
		WP_Mock::userFunction(
			'wp_get_attachment_image_url',
			array(
				'args'   => array( $image, 'full' ),
				'return' => 0 === $image ? false : 'https://de-linker.com/full.png',
			)
		);

		$product = Mockery::mock( WC_Product::class );
		$product->shouldReceive( 'get_id' )->andReturn( self::PRODUCT );
		$product->shouldReceive( 'get_name' )->andReturn( $name );
		$product->shouldReceive( 'get_sku' )->andReturn( $sku );
		$product->shouldReceive( 'get_stock_status' )->andReturn( $stock_status );
		$product->shouldReceive( 'get_image_id' )->andReturn( $image );
		$product->shouldReceive( 'get_short_description' )->andReturn( '<p>GW5.1-BAT-D-G21 is the 5.12 kWh.</p>' );
		$product->shouldReceive( 'get_description' )->andReturn( '' );
		if ( 0 === $image ) {
			$product->shouldNotReceive( 'get_image_id' );
		}
		return $product;
	}
}
