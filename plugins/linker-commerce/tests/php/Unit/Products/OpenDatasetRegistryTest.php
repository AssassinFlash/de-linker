<?php
/**
 * Public engineering CSV distributions and current WooCommerce permissions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products;

use Linker\Commerce\Products\OpenDatasetRegistry;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Published static tables and WooCommerce CSV projections.
 *
 * @covers \Linker\Commerce\Products\OpenDatasetRegistry
 */
final class OpenDatasetRegistryTest extends TestCase {
	/** Only the three reference tables resolve to bundled files. */
	public function test_static_tables_and_registered_paths(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		$tables = array(
			OpenDatasetRegistry::VDE_THRESHOLDS_CSV => array( 'dimension,vde_ar_n_4105_lv,transition_threshold,vde_ar_n_4110_mv_or_135kw,reference_url', 4 ),
			OpenDatasetRegistry::COUNTRY_RULES_CSV  => array( 'country_code,market,governing_framework,verification_boundary,reference_url', 4 ),
			OpenDatasetRegistry::CN2026_ADR_CSV     => array( 'equipment_class,eu_cn_2026_hs_code,adr_transport_status,engineering_note,reference_url', 6 ),
		);
		foreach ( $tables as $filename => list( $header, $count ) ) {
			$path = OpenDatasetRegistry::static_path( $filename );
			self::assertNotNull( $path );
			self::assertFileIsReadable( $path );
			$asset = OpenDatasetRegistry::resolve( $filename );
			if ( null === $asset || isset( $asset['error'] ) ) {
				self::fail( 'Unavailable distribution: ' . $filename );
			}
			$lines = explode( "\n", trim( $asset['body'] ) );
			self::assertSame( $header, array_shift( $lines ) );
			self::assertCount( $count, $lines );
			self::assertSame( file_get_contents( $path ), $asset['body'] );
			self::assertSame( $filename, $asset['filename'] );
			self::assertSame( 'https://linker.test/downloads/engineering-toolkit/' . $filename, $asset['url'] );
		}
		foreach ( array( 'other.csv', '../' . OpenDatasetRegistry::COUNTRY_RULES_CSV, 'foo/' . OpenDatasetRegistry::DOCUMENTS_CSV ) as $name ) {
			self::assertNull( OpenDatasetRegistry::static_path( $name ) );
			self::assertNull( OpenDatasetRegistry::resolve( $name ) );
		}
		self::assertNull( OpenDatasetRegistry::static_path( OpenDatasetRegistry::COMPATIBILITY_CSV ) );
	}

	/** Only published, released pairs survive, with the conditions and pages from their declarations. */
	public function test_released_pairs_with_published_accessories_and_evidence(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => 'https://linker.test/?p=' . $id );
		$manifest = self::manifest();
		$pair     = array(
			'inverter_product_id' => 10,
			'battery_product_id'  => 20,
			'verdict'             => 'released_with_accessory',
			'accessories'         => array(
				array(
					'product_id' => 30,
					'quantity'   => 2,
					'per'        => 'stack',
				),
			),
			'conditions'          => array(
				array(
					'en' => "The unit ships with\nan \"A, B\" switch.",
					'de' => 'Schalter',
				),
			),
			'modules'             => array(
				'min' => 2,
				'max' => 4,
			),
			'documents'           => array(
				array(
					'url'  => '/docs/z.pdf',
					'page' => 5,
				),
			),
		);
		$claims   = array(
			'available' => true,
			'pairs'     => array(
				$pair,
				array_replace(
					$pair,
					array(
						'inverter_product_id' => 11,
						'verdict'             => 'released',
						'accessories'         => array(),
					)
				),
				array_replace( $pair, array( 'verdict' => 'not_released' ) ),
				array_replace( $pair, array( 'battery_product_id' => 50 ) ),
				array_replace( $pair, array( 'inverter_product_id' => 40 ) ),
				array_replace(
					$pair,
					array(
						'accessories' => array(
							array(
								'product_id' => 40,
								'quantity'   => 1,
								'per'        => 'unit',
							),
						),
					)
				),
			),
		);
		$csv      = OpenDatasetRegistry::render_compatibility_csv( $manifest, $claims );
		self::assertNotNull( $csv );
		$rows = self::rows( $csv );
		self::assertSame( array( 'brand', 'inverter_model', 'battery_model', 'verdict', 'required_accessories', 'conditions_en', 'inverter_url_en', 'battery_url_en', 'source_documents' ), array_shift( $rows ) );
		self::assertCount( 2, $rows );
		self::assertSame( array( 'GW2', 'GW10' ), array_column( $rows, 1 ) );
		self::assertSame( array( 'GoodWe', 'GW10', 'Lynx C', 'released_with_accessory', 'Meter X × 2 per stack', 'The unit includes an "A, B" switch.; 2–4 battery modules', 'https://linker.test/?p=110', 'https://linker.test/?p=120', 'https://linker.test/docs/z.pdf#page=5' ), $rows[1] );
	}

	/** Document editions list all published sale models in stable URL order. */
	public function test_document_rows_aggregate_sale_models_and_escape_titles(): void {
		$csv = OpenDatasetRegistry::render_documents_csv( self::manifest() );
		self::assertNotNull( $csv );
		$rows = self::rows( $csv );
		self::assertSame( array( 'brand', 'document_title', 'document_type', 'language', 'document_url', 'product_models' ), array_shift( $rows ) );
		self::assertSame(
			array(
				array( 'Partner', 'Battery guide', 'manual', 'DE', 'https://linker.test/docs/a.pdf', 'Lynx C' ),
				array( 'GoodWe; Partner', 'Intro, "Grid" edition', 'certificate', 'EN', 'https://linker.test/docs/z.pdf', 'GW2; GW10; Lynx C' ),
			),
			$rows
		);
	}

	/** A valid empty authority retains the headers and product cache dependency of each distribution. */
	public function test_empty_publication_returns_csv_with_product_purge_tags(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'get_option' )->with( \Mockery::type( 'string' ), array() )->andReturn( array() );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_cache_supports' )->with( 'flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		foreach ( array( OpenDatasetRegistry::COMPATIBILITY_CSV, OpenDatasetRegistry::DOCUMENTS_CSV ) as $filename ) {
			$asset = OpenDatasetRegistry::resolve( $filename );
			if ( null === $asset || isset( $asset['error'] ) ) {
				self::fail( 'Unavailable distribution: ' . $filename );
			}
			self::assertContains( 'PT.product', $asset['tags'] );
			self::assertCount( 1, self::rows( $asset['body'] ) );
			if ( OpenDatasetRegistry::DOCUMENTS_CSV === $filename ) {
				self::assertContains( 'LK.pdf', $asset['tags'] );
			}
		}
	}

	/** Unreadable Woo data yields no downloads; invalid declarations cannot produce a header-only success. */
	public function test_unavailable_authority_is_a_service_error(): void {
		WP_Mock::userFunction( 'wp_cache_supports' )->with( 'flush_runtime' )->andReturn( false );
		self::assertNull( OpenDatasetRegistry::render_compatibility_csv() );
		self::assertNull( OpenDatasetRegistry::render_documents_csv() );
		self::assertNull( OpenDatasetRegistry::render_compatibility_csv( self::manifest(), array( 'available' => false ) ) );
		self::assertSame( array( 'error' => 503 ), OpenDatasetRegistry::resolve( OpenDatasetRegistry::COMPATIBILITY_CSV ) );
		self::assertSame( array( 'error' => 503 ), OpenDatasetRegistry::resolve( OpenDatasetRegistry::DOCUMENTS_CSV ) );
	}

	/** A shared publication with current, engineering-only and withdrawn records.
	 *
	 * @return array<string,mixed>
	 */
	private static function manifest(): array {
		$products = array();
		foreach ( array(
			10 => 'GW10',
			11 => 'GW2',
			20 => 'Lynx C',
			30 => 'Meter X',
			40 => 'Reference',
			50 => 'Withdrawn',
		) as $id => $model ) {
			$products[] = array(
				'product_id'           => $id,
				'brand'                => 20 === $id ? 'Partner' : 'GoodWe',
				'model'                => 20 === $id ? '' : $model,
				'title'                => $model,
				'engineering_role'     => 40 === $id ? 'cable' : '',
				'locale_product_ids'   => array( 'en' => $id + 100 ),
				'published_locale_ids' => 50 === $id ? array() : array( $id + 100 ),
			);
		}
		return array(
			'products'  => $products,
			'documents' => array(
				array(
					'url'         => 'https://linker.test/docs/z.pdf',
					'title'       => "Intro, \"Grid\"\nedition",
					'type'        => 'certificate',
					'lang'        => 'EN',
					'product_ids' => array( 10, 11, 20, 40 ),
				),
				array(
					'url'         => 'https://linker.test/docs/a.pdf',
					'title'       => 'Battery guide',
					'type'        => 'manual',
					'lang'        => 'DE',
					'product_ids' => array( 20 ),
				),
				array(
					'url'         => 'https://linker.test/docs/private.pdf',
					'title'       => 'Private',
					'type'        => 'manual',
					'lang'        => 'EN',
					'product_ids' => array( 40, 50 ),
				),
			),
		);
	}

	/** Parse each projected record, including embedded commas and doubled quotes.
	 *
	 * @param string $csv CSV bytes.
	 * @return list<array<int,string|null>>
	 */
	private static function rows( string $csv ): array {
		return array_map( static fn( string $line ): array => str_getcsv( $line, ',', '"', '' ), explode( "\r\n", rtrim( $csv, "\r\n" ) ) );
	}
}
