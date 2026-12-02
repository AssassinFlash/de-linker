<?php
/**
 * Tests for the product view's scenario reader.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Storefront\ProductView;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * The application scenarios (#16 GAP-2): both record shapes of the legacy
 * ACF JSON parse, rows without a title are skipped.
 *
 * @covers \Linker\Commerce\Storefront\ProductView::scenarios
 */
final class ProductViewTest extends TestCase {
	use \Linker\Commerce\Tests\Support\CurrentFaqProduct;

	/** Reclaim the single generated PDF when a document-boundary case uses it. */
	public function tearDown(): void {
		$this->remove_managed_documents();
		parent::tearDown();
	}

	/**
	 * New engineering classification must not leak a machine value onto PDPs.
	 *
	 * @covers \Linker\Commerce\Storefront\ProductView::figures
	 */
	public function test_engineering_sales_unit_preserves_public_specification_rows(): void {
		$figures = array(
			'module_energy_kwh_usable' => array(
				'value' => '4.5',
				'unit'  => 'kWh',
			),
			'sales_unit_kind'          => array(
				'value' => 'battery_module',
				'unit'  => null,
			),
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 2090, '_tv_b2b_figures', true ),
				'return' => (string) json_encode( $figures ),
			)
		);
		$this->assertSame(
			array(
				array(
					'label' => 'module_energy_kwh_usable',
					'value' => '4.5 kWh',
				),
			),
			( new ProductView( new CommerceState() ) )->figures( 2090 )
		);
	}

	/**
	 * Array post meta values must not raise Array to string conversion warnings.
	 *
	 * @covers \Linker\Commerce\Storefront\ProductView::figures
	 */
	public function test_figures_accepts_array_post_meta_without_string_cast(): void {
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 8467, '_tv_b2b_figures', true ),
				'return' => array(),
			)
		);
		$this->assertSame( array(), ( new ProductView( new CommerceState() ) )->figures( 8467 ) );
	}

	/**
	 * Translation and escaping return their input.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
	}

	/**
	 * The rich shape (situation, fit, verdict, checklist, image) and the
	 * plain shape (body, link) come back with the fields they carry.
	 */
	public function test_scenarios_parse_both_record_shapes(): void {
		$legacy = array(
			'application_scenarios' => array(
				array(
					'scenario_kind'      => 'application',
					'scenario_title'     => 'A larger storage step',
					'scenario_situation' => 'The project needs four modules of storage.',
					'scenario_fit'       => '<p>The assembled tower measures 600 × 935 mm.</p>',
					'scenario_verdict'   => 'Our engineers plan it where the footprint allows 935 mm.',
					'scenario_checklist' => array(
						array( 'check_text' => 'Floor carries 201 kg' ),
						array( 'check_text' => '  ' ),
						'A plain string row',
					),
					'scenario_image'     => 4818,
				),
				array(
					'scenario_title' => 'Backup autonomy sizing',
					'scenario_body'  => 'Size outage coverage in 10.65 kWh steps.',
					'scenario_image' => 0,
					'scenario_link'  => array(
						'url'    => 'https://de-linker.com/product-category/battery-storage/',
						'target' => '_self',
					),
				),
				array( 'scenario_kind' => 'broken — no title' ),
			),
		);
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => static fn ( int $id, string $key ): string => '_tv_legacy_acf_json' === $key
					? (string) json_encode( $legacy )
					: '',
			)
		);

		$scenarios = ( new ProductView( new CommerceState() ) )->scenarios( 1178 );

		$this->assertCount( 2, $scenarios );
		$this->assertSame( 'A larger storage step', $scenarios[0]['title'] );
		$this->assertSame( 'The project needs four modules of storage.', $scenarios[0]['situation'] );
		$this->assertSame( '<p>The assembled tower measures 600 × 935 mm.</p>', $scenarios[0]['fit'] );
		$this->assertSame( array( 'Floor carries 201 kg', 'A plain string row' ), $scenarios[0]['checklist'] );
		$this->assertSame( 4818, $scenarios[0]['image'] );
		$this->assertSame( '', $scenarios[0]['url'] );
		$this->assertSame( 'Backup autonomy sizing', $scenarios[1]['title'] );
		$this->assertSame( 'Size outage coverage in 10.65 kWh steps.', $scenarios[1]['situation'] );
		$this->assertSame( '', $scenarios[1]['fit'] );
		$this->assertSame( 'https://de-linker.com/product-category/battery-storage/', $scenarios[1]['url'] );
	}

	/**
	 * A product without the branch answers an empty list.
	 */
	public function test_scenarios_are_empty_without_the_branch(): void {
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'return' => '',
			)
		);

		$this->assertSame( array(), ( new ProductView( new CommerceState() ) )->scenarios( 6521 ) );
	}

	/**
	 * The German series label is the manufacturer's label with the German
	 * compound word (#264 M4): "ET Series" becomes "ET-Serie", the stored
	 * English phase word becomes the German one, and labels that carry no
	 * English suffix stay as they are.
	 */
	public function test_the_german_series_label_uses_serie_and_the_german_phase_word(): void {
		$this->assertSame( 'ET-Serie', ProductView::series_label( 'ET Series', true ) );
		$this->assertSame( 'ESA-Serie', ProductView::series_label( 'ESA Series', true ) );
		$this->assertSame( 'STS-Serie', ProductView::series_label( 'STS Series', true ) );
		$this->assertSame( 'EcoFlow OCEAN 2 (dreiphasig)', ProductView::series_label( 'EcoFlow OCEAN 2 (Three-Phase)', true ) );
		$this->assertSame( 'GoodWe BAT-C', ProductView::series_label( 'GoodWe BAT-C', true ) );
		$this->assertSame( 'ET-Serie', ProductView::series_label( 'ET-Serie', true ) );
	}

	/**
	 * The English page keeps the stored label byte for byte.
	 */
	public function test_the_english_series_label_is_unchanged(): void {
		$this->assertSame( 'ET Series', ProductView::series_label( 'ET Series', false ) );
		$this->assertSame( 'EcoFlow OCEAN 2 (Three-Phase)', ProductView::series_label( 'EcoFlow OCEAN 2 (Three-Phase)', false ) );
	}

	/**
	 * The "Ask about this product" button opens the contact page of the
	 * product page's language, so the contact form's receipt speaks it too
	 * (AUDIT.md H1).
	 */
	public function test_ask_url_opens_the_contact_page_of_the_current_language(): void {
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction(
			'pll_home_url',
			array(
				'args'   => array( 'de' ),
				'return' => 'http://linker.test/de/',
			)
		);
		WP_Mock::userFunction( 'trailingslashit', array( 'return' => static fn( string $url ): string => rtrim( $url, '/' ) . '/' ) );
		WP_Mock::userFunction(
			'get_page_by_path',
			array(
				'args'   => array( 'contact' ),
				'return' => new \WP_Post( (object) array( 'ID' => 33 ) ),
			)
		);
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 33, 'de' ),
				'return' => 58,
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'args'   => array( 58 ),
				'return' => 'http://linker.test/de/kontakt/',
			)
		);
		WP_Mock::userFunction(
			'add_query_arg',
			array(
				'return' => static function ( array $args, string $url ): string {
					return $url . '?' . implode( '&', array_map( static fn( $key, $value ) => $key . '=' . $value, array_keys( $args ), $args ) );
				},
			)
		);
		WP_Mock::userFunction( 'esc_url_raw', array( 'return' => static fn( string $url ): string => $url ) );
		$product = \Mockery::mock( \WC_Product::class );
		$product->allows( 'get_id' )->andReturn( 7 );
		$product->allows( 'get_name' )->andReturn( 'SAJ CB2-100.3-HV5 (100.3 kWh C&amp;I battery cabinet)' );
		$product->allows( 'get_permalink' )->andReturn( 'http://linker.test/de/produkt/goodwe-gw10k-et/' );

		$url = \Linker\Commerce\Presentation\PageUrls::product_contact( $product );

		$this->assertStringStartsWith( 'http://linker.test/de/kontakt/?', $url );
		$this->assertStringContainsString( 'intent=product', $url );
		$this->assertStringContainsString( 'product_id=7', $url );
		$this->assertStringContainsString( 'source=http%3A%2F%2Flinker.test%2Fde%2Fprodukt%2Fgoodwe-gw10k-et%2F', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Standalone request fixture.
		$this->assertSame( $product->get_permalink(), $query['source'] );
		$this->assertStringNotContainsString( 'amp', $url );
	}

	/** Rejected URLs cannot borrow an allowed path's identity or consume its row. */
	public function test_download_labels_come_only_from_permitted_native_rows(): void {
		$this->current_faq_product( 12, array() );
		$url  = 'https://de-linker.com/wp-content/uploads/2026/manual.pdf';
		$rows = array();
		foreach ( array( str_replace( 'de-linker.com', 'other.example', $url ), $url . '?override=1' ) as $rejected ) {
			$rows[] = array(
				'url'   => $rejected,
				'title' => 'Rejected title',
				'type'  => 'datasheet',
				'lang'  => 'DE',
			);
		}
		$rows[] = array(
			'url'   => $url,
			'title' => 'Current product manual',
			'type'  => 'manual',
			'lang'  => 'EN',
		);
		$this->current_faq_meta[ \Linker\Commerce\Products\EngineeringData::DOCUMENTS_META_KEY ] = $rows;
		$this->assertSame(
			array(
				array(
					'title'    => 'Current product manual',
					'url'      => $url,
					'type'     => 'manual',
					'role'     => '',
					'language' => 'EN',
				),
			),
			( new ProductView() )->downloads( 12 )
		);
	}
	/** German and multilingual files precede English files without reordering peers. */
	public function test_german_downloads_keep_most_relevant_languages_first(): void {
		WP_Mock::userFunction( 'linker_i18n_is_de', array( 'return' => true ) );
		$rows = array();
		foreach ( array( 'EN', 'DE/EN', 'DE', 'MULTI', 'EN' ) as $index => $language ) {
			$rows[] = array(
				'title'    => (string) $index,
				'url'      => 'https://de-linker.test/' . $index . '.pdf',
				'type'     => 'manual',
				'role'     => 'manual',
				'language' => $language,
			);
		}
		$view = new ProductView( document_reader: static fn (): array => $rows );
		self::assertSame( array( '2', '1', '3', '0', '4' ), array_column( $view->downloads( 7 ), 'title' ) );
	}
}
