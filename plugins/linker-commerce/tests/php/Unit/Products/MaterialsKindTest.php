<?php
/**
 * Tests for the identity kind's fallback to the product's own type.
 *
 * A product whose registry material is absent (never exported, or bound to a
 * pre-migration product id) carries the old system's own type in
 * `_delinker_type` — the vocabulary behind the delivered product sets
 * (inverter 83 / battery 79 / system 45 / meter 10 / ems 9 / ct 7 / other 31
 * on the 2026-10-15 production read). Without the fallback every such card
 * fell to the 'other' order and swapped its fourth row (measured live: the
 * ESA cabinet GW125/261 showed "Max. efficiency 98.6 % (PCS)" where the
 * catalogue card shows "Ingress protection IP54").
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products;

use Linker\Commerce\Products\DocumentLabels;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use ReflectionProperty;
use WC_Product;
use WP_Mock;

/**
 * The kind fallback and the card order it feeds.
 *
 * @covers \Linker\Commerce\Products\Materials::identity
 * @covers \Linker\Commerce\Products\Materials::card_facts
 */
final class MaterialsKindTest extends TestCase {

	/**
	 * Restores the registry statics after each test.
	 */
	public function tearDown(): void {
		$this->seed_registry( null );
		parent::tearDown();
	}

	/**
	 * The labels read the vocabulary arrays; translation returns its input.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'has_filter', array( 'return' => false ) );
		WP_Mock::userFunction( 'get_the_terms', array( 'return' => false ) );
		// The twin lookup a material-less product walks: function_exists is
		// stubbed true by the suite's pll handling, so answer the language
		// call the way an unpaired product does.
		WP_Mock::userFunction( 'pll_get_post_language', array( 'return' => static fn( int $id ) => 9295 === $id ? 'de' : false ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => static fn( int $id ) => 9295 === $id ? 9294 : 0 ) );
	}

	/** Woo can store figures as a native array on the English product. */
	public function test_translated_product_displays_native_source_figures(): void {
		WP_Mock::userFunction( 'get_post_meta' )->with( 9295, '_tv_b2b_figures', true )->andReturn( '' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 9294, '_tv_b2b_figures', true )->andReturn(
			array(
				'rated_ac_power_kw' => array(
					'value' => '5750',
					'unit'  => 'W',
				),
			)
		);

		$specs = Materials::specs( $this->product( 9295 ) );
		$this->assertSame( '5.75 kW', $specs['ac_power']['value'] );
	}

	/**
	 * A card keeps the requested language and row limit until the next Woo change.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_changes_invalidate_both_locales_and_card_limits(): void {
		$german = false;
		$watts  = '5750';
		WP_Mock::userFunction( 'linker_i18n_is_de' )->andReturnUsing(
			static function () use ( &$german ): bool {
				return $german;
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) use ( &$watts ): string {
				return match ( $key ) {
					'_delinker_type' => 'inverter',
					'_tv_b2b_figures' => (string) json_encode(
						array(
							'rated_ac_power_kw' => array(
								'value' => $watts,
								'unit'  => 'W',
							),
							'phase'             => array( 'value' => '3' ),
						)
					),
					default => '',
				};
			}
		);

		$product  = $this->product( 9294 );
		$revision = Materials::cache_revision();
		$this->assertSame( array( '5.75 kW' ), array_column( Materials::card_facts( $product, 1 ), 'value' ) );
		$german = true;
		$this->assertSame( array( '5,75 kW' ), array_column( Materials::card_facts( $product, 1 ), 'value' ) );
		$this->assertSame( array( '5,75 kW', '3-phasig' ), array_column( Materials::card_facts( $product, 2 ), 'value' ) );

		$watts = '29999';
		Materials::reset_cache();
		$this->assertGreaterThan( $revision, Materials::cache_revision() );
		$this->assertSame( array( '29,999 kW' ), array_column( Materials::card_facts( $product, 1 ), 'value' ) );
		$german = false;
		$this->assertSame( array( '29.999 kW' ), array_column( Materials::card_facts( $product, 1 ), 'value' ) );
	}

	/** An incomplete Woo row does not hide the product's other valid measurements. */
	public function test_incomplete_native_rows_leave_valid_measurements_visible(): void {
		WP_Mock::userFunction( 'get_post_meta' )->with( 9294, '_tv_b2b_figures', true )->andReturn(
			array(
				'rated_ac_power_kw' => null,
				'weight_kg'         => array(
					'value' => '35',
					'unit'  => 'kg',
				),
			)
		);
		$specs = Materials::specs( $this->product( 9294 ) );
		$this->assertSame( array( 'weight' ), array_keys( $specs ) );
		$this->assertSame( '35 kg', $specs['weight']['value'] );
	}

	/** The complete ESA cabinet uses its own published model and source document. */
	public function test_goodwe_esa_cabinet_has_one_material_binding(): void {
		$material = Materials::material_for_product( 6321 );
		$this->assertNotNull( $material );
		$this->assertSame( array( 6321 ), $material['bindings']['woo_product_ids'] );
		$this->assertSame( 'GW125/261-ESA-LCN-G10', $material['identity']['model'] );
		$this->assertSame( 'storage_system', $material['identity']['kind'] );
		$this->assertStringContainsString( 'GW_ESA-261kWh_Datasheet', $material['technical']['documents'][0]['url'] );
		$this->assertNotContains( 'woo:6321', array_column( Materials::registry()['unresolved_inputs'], 'input_id' ) );
		$native = array( 'ip_rating' => array( 'value' => 'IP54' ) );
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 6321, '_tv_b2b_figures', true ),
				'return' => (string) json_encode( $native ),
			)
		);
		$this->assertSame( $native, Materials::facts( $this->product( 6321 ) ) );
	}

	/** A B2-25.0 is one 25 kWh system containing five BU2 modules. */
	public function test_saj_ratings_distinguish_the_complete_system_from_each_internal_module(): void {
		$facts = Materials::facts( $this->product( 2070 ) );
		$this->assertSame( '5.0', $facts['module_energy_kwh_nominal']['value'] );
		$this->assertSame( '4.5', $facts['module_energy_kwh_usable']['value'] );
		$this->assertSame( '25.0', $facts['system_nominal_energy_kwh']['value'] );
		$this->assertSame( '22.5', $facts['system_usable_energy_kwh']['value'] );
	}

	/** A cabinet and its internal inverter must not share the inverter's figures. */
	public function test_duplicate_binding_uses_the_woo_models_matching_material_for_both_languages(): void {
		$this->seed_registry(
			array(
				'inverter' => array(
					'bindings'    => array( 'woo_product_ids' => array( 9294 ) ),
					'identity'    => array( 'model' => 'CH2-29.9K-T4' ),
					'material_id' => 'inverter',
					'technical'   => array( 'specifications' => array( 'weight' => array( 'value' => '76' ) ) ),
				),
				'cabinet'  => array(
					'bindings'    => array( 'woo_product_ids' => array( 9294 ) ),
					'identity'    => array( 'model' => 'CHS2-29.9K-T4-X' ),
					'material_id' => 'cabinet',
					'technical'   => array(
						'specifications' => array(
							'weight'               => array( 'value' => '1035 (57.3 kWh); 1365 (100.3 kWh)' ),
							'battery_rated_energy' => array(
								'value' => '100.3',
								'unit'  => 'kWh (merged value printed across all CHS2 models; see notes)',
							),
						),
					),
				),
			)
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ): string {
					if ( 9294 !== $id ) {
						return '';
					}
					return match ( $key ) {
						'_delinker_model' => 'CHS2-29.9K-T4-X',
						'_tv_b2b_figures' => (string) json_encode(
							array(
								'battery_rated_energy' => array(
									'value'    => '57.3–100.3',
									'value_de' => '57,3–100,3',
									'unit'     => 'kWh',
								),
							)
						),
						default => '',
					};
				},
			)
		);

		$this->assertSame( 'cabinet', Materials::material_for_product( 9294 )['material_id'] ?? null );
		$this->assertSame( 'cabinet', Materials::material_for_product( 9295 )['material_id'] ?? null );
		$this->assertSame( '1035 (57.3 kWh); 1365 (100.3 kWh)', Materials::facts( $this->product( 9294 ) )['weight']['value'] );
		$this->assertSame( '57.3–100.3', Materials::facts( $this->product( 9294 ) )['battery_rated_energy']['value'] );
		$this->assertSame( '57,3–100,3', Materials::facts( $this->product( 9295 ) )['battery_rated_energy']['value_de'] );
	}

	/** A merged upper limit alone is not a product-specific capacity. */
	public function test_merged_capacity_without_a_native_range_is_not_exposed_as_a_scalar(): void {
		$this->seed_registry(
			array(
				'cabinet' => array(
					'bindings'  => array( 'woo_product_ids' => array( 9297 ) ),
					'technical' => array(
						'specifications' => array(
							'battery_rated_energy' => array(
								'value' => '100.3',
								'unit'  => 'kWh (merged value printed across all CHS2 models; see notes)',
							),
						),
					),
				),
			)
		);
		WP_Mock::userFunction( 'get_post_meta', array( 'return' => '' ) );

		$this->assertArrayNotHasKey( 'battery_rated_energy', Materials::facts( $this->product( 9297 ) ) );
	}

	/** A missing or non-matching Woo model must not guess a material by order. */
	public function test_duplicate_binding_without_an_exact_model_is_not_selected(): void {
		$this->seed_registry(
			array(
				'inverter' => array(
					'bindings' => array( 'woo_product_ids' => array( 9296 ) ),
					'identity' => array( 'model' => 'CH2-29.9K-T4' ),
				),
				'cabinet'  => array(
					'bindings' => array( 'woo_product_ids' => array( 9296 ) ),
					'identity' => array( 'model' => 'CHS2-29.9K-T4-X' ),
				),
			)
		);
		WP_Mock::userFunction( 'get_post_meta', array( 'return' => static fn( int $id, string $key ) => '_delinker_model' === $key ? 'unknown model' : '' ) );

		$this->assertNull( Materials::material_for_product( 9296 ) );
	}

	/**
	 * A product with no registry binding reads its own type as the kind.
	 */
	public function test_identity_falls_back_to_the_products_own_type(): void {
		$this->seed_registry( array() );
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ) {
					return '_delinker_type' === $key ? 'system' : '';
				},
			)
		);

		$identity = Materials::identity( $this->product( 9101 ) );

		$this->assertSame( 'system', $identity['kind'] );
	}

	/**
	 * The card of such a product follows the system order: the ESA cabinet's
	 * fourth row is Ingress protection, not the 'other' order's efficiency.
	 */
	public function test_card_facts_read_the_system_order_for_a_typed_product(): void {
		$this->seed_registry( array() );
		$figures = array(
			'ac_output_kw_nominal'      => array(
				'value' => '125',
				'unit'  => 'kW',
			),
			'system_nominal_energy_kwh' => array(
				'value' => '261.25',
				'unit'  => 'kWh',
			),
			'phases'                    => array( 'value' => 'Three-phase' ),
			'ip_rating'                 => array( 'value' => 'IP54' ),
			'max_efficiency_pct'        => array(
				'value' => '98.6',
				'unit'  => '%',
			),
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ) use ( $figures ) {
					return match ( $key ) {
						'_tv_b2b_figures' => (string) json_encode( $figures ),
						'_delinker_type'  => 'system',
						default           => '',
					};
				},
			)
		);

		$card = Materials::card_facts( $this->product( 9102 ), 4 );

		$this->assertSame( array( 'ac_power', 'nominal_kwh', 'phase', 'ip' ), array_column( $card, 'key' ) );
	}

	/**
	 * The German product terms use the site's words for items and catalogues
	 * (#264 M3), while a legal citation keeps "Artikel".
	 */
	public function test_german_terms_name_products_and_catalogues_in_the_site_words(): void {
		$this->assertSame( 'Dieses Produkt ist ein Schrank', Materials::apply_terms( 'Dieser Artikel ist ein Schrank', true ) );
		$this->assertSame( 'ein eigenes Produkt', Materials::apply_terms( 'ein eigener Artikel', true ) );
		$this->assertSame( 'Produktnummer (Serie)', Materials::apply_terms( 'Artikelnummer (Serie)', true ) );
		$this->assertSame( 'Batteriespeicher-Produktübersicht', Materials::apply_terms( 'Batteriespeicher-Katalog', true ) );
		$this->assertSame( 'Verordnung (EU) 2023/1542 Artikel 10, 12 und 14', Materials::apply_terms( 'Verordnung (EU) 2023/1542 Artikel 10, 12 und 14', true ) );
		$this->assertSame( 'Dieser Artikel ist ein Schrank', Materials::apply_terms( 'Dieser Artikel ist ein Schrank', false ) );
	}

	/**
	 * The German document title names a catalogue by the site's word (#264
	 * M3); a catalogue number is a product number.
	 */
	public function test_a_german_document_title_says_product_overview(): void {
		$this->options( array() );
		$this->assertSame( 'Chint DTSU666 Produktübersicht (EN)', DocumentLabels::title( 'Chint DTSU666 Katalog (EN)', true ) );
		$this->assertSame( 'Produktnummer', DocumentLabels::title( 'Katalognummer', true ) );
	}

	/**
	 * An English page keeps the manufacturer's document title.
	 */
	public function test_an_english_document_title_is_unchanged(): void {
		$this->assertSame( 'Chint DTSU666 Katalog (EN)', DocumentLabels::title( 'Chint DTSU666 Katalog (EN)', false ) );
	}

	/**
	 * A reviewed German title replaces only the exact English string on a
	 * German page. English pages and official titles stay as stored.
	 */
	public function test_reviewed_german_document_titles_do_not_rewrite_english(): void {
		$this->options(
			array(
				Materials::DE_DOCUMENT_TITLES => array(
					'chint dtsu666 catalog en' => 'Chint DTSU666 Katalog (EN)',
					'EU declaration of conformity (names the H2-12K-T3)' => 'EU-Konformitätserklärung (nennt den H2-12K-T3)',
				),
			)
		);

		$this->assertSame( 'Chint DTSU666 Produktübersicht (EN)', Materials::localized_document_title( 'chint dtsu666 catalog en', true ) );
		$this->assertSame( 'chint dtsu666 catalog en', Materials::localized_document_title( 'chint dtsu666 catalog en', false ) );
		$this->assertSame( 'EU-Konformitätserklärung (nennt den H2-12K-T3)', Materials::localized_document_title( 'EU declaration of conformity (names the H2-12K-T3)', true ) );
		$this->assertSame( 'Official Datasheet (EN)', Materials::localized_document_title( 'Official Datasheet (EN)', true ) );
		$this->assertSame( 'Chint DTSU666 Produktübersicht (EN)', Materials::localized_document_title( 'Chint DTSU666 Katalog (EN)', true ) );
	}

	/**
	 * A product with neither a material nor a type keeps the fallback order.
	 */
	public function test_an_untyped_product_keeps_the_other_order(): void {
		$this->seed_registry( array() );
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static function ( int $id, string $key ) {
					return match ( $key ) {
						'_tv_b2b_figures' => (string) json_encode(
							array(
								'ac_output_kw_nominal' => array(
									'value' => '50',
									'unit'  => 'kW',
								),
								'max_efficiency_pct'   => array(
									'value' => '97.0',
									'unit'  => '%',
								),
							)
						),
						default            => '',
					};
				},
			)
		);

		$identity = Materials::identity( $this->product( 9103 ) );

		$this->assertSame( 'other', $identity['kind'] );
	}

	/**
	 * A bare product mock.
	 *
	 * @param int $id The product id.
	 */
	private function product( int $id ): WC_Product {
		$product = Mockery::mock( WC_Product::class );
		$product->allows( 'get_id' )->andReturn( $id );
		return $product;
	}

	/**
	 * Seeds (or clears) the registry statics. Reflection reads and writes
	 * non-public properties as of PHP 8.1 without setAccessible().
	 *
	 * @param array<string, mixed>|null $materials The registry's materials, null to reset.
	 */
	private function seed_registry( ?array $materials ): void {
		$registry = new ReflectionProperty( Materials::class, 'registry' );
		$registry->setValue( null, null === $materials ? null : array( 'materials' => $materials ) );
		$index = new ReflectionProperty( Materials::class, 'product_index' );
		$index->setValue( null, null );
	}
	/** The title follows the requested language; archived PDFs keep their own revision. */
	public function test_reviewed_manufacturer_file_has_two_customer_labels(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( static fn ( string $url, int $part ): mixed => parse_url( $url, $part ) );
		$url = 'https://de-linker.test/wp-content/uploads/2026/07/chint_dtsu666_catalog_en.pdf#page=1';
		$this->assertSame( 'Chint DTSU666 – Three-phase meter overview', Materials::localized_document_title( 'old', false, $url ) );
		$this->assertSame( 'Chint DTSU666 – Produktübersicht für den Drehstromzähler', Materials::localized_document_title( 'old', true, $url ) );
	}
}
