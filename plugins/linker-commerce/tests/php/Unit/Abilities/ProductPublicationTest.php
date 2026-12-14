<?php
/**
 * Current publication/evidence at the public product abilities.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Abilities;

use Linker\Commerce\Abilities\CheckCompatibility;
use Linker\Commerce\Abilities\CompareProducts;
use Linker\Commerce\Abilities\GetProduct;
use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Abilities\SearchProducts;
use Linker\Commerce\Tests\Support\MocksLiveProducts;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Publication changes cannot leave facts in a public ability response.
 *
 * @covers \Linker\Commerce\Abilities\PublicationData
 */
final class ProductPublicationTest extends TestCase {
	use MocksLiveProducts;

	/** Use the existing captured product inputs and a permission-only fixture. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::passthruFunction( '__' );
		$this->mock_live_products( array( 4107, 1832, 3556, 6519 ) );
	}

	/** Reading more candidates must not reset native caches per product or displayed field. */
	public function test_search_uses_its_publication_snapshot_for_candidates_and_cards(): void {
		$result = ( new SearchProducts( $this->publication_data() ) )->select( array( 4107, 1832, 3556 ), array(), 'en', 12 );
		$this->assertCount( 3, $result['qualified'] );
		$this->assertSame( 0, $this->runtime_flushes, 'The injected manifest supplies both authority reads.' );
	}

	/** Removing the association removes both figures and derived scalar facts. */
	public function test_removed_evidence_cannot_leak_through_scalar_facts(): void {
		$manifest              = $this->publication_data()->manifest();
		$manifest['documents'] = array();
		$data                  = new PublicationData( static fn(): array => $manifest );
		$result                = ( new GetProduct( $data ) )->execute( array( 'product_id' => 4107 ) );
		$this->assertSame( array(), $result['documents'] );
		$this->assertSame( array(), (array) $result['figures'] );
		$this->assertSame( 'unknown', $result['facts']['ac_power_kw'] );
		$this->assertSame( 3, $result['facts']['phase'] );
	}

	/** A source change after assembling facts invalidates the whole read. */
	public function test_inflight_withdrawal_releases_no_product_facts(): void {
		$manifest = $this->publication_data()->manifest();
		$calls    = 0;
		$data     = new PublicationData(
			static function () use ( $manifest, &$calls ): array {
				++$calls;
				if ( $calls > 1 ) {
					$manifest['products'] = array();
				}
				return $manifest;
			}
		);
		$result   = ( new GetProduct( $data ) )->execute( array( 'product_id' => 4107 ) );
		$this->assertSame( '', $result['title'] );
		$this->assertSame( array(), (array) $result['facts'] );
	}

	/** Withdrawal among any considered candidates discards the selection. */
	public function test_candidate_set_changes_before_release(): void {
		$manifest = $this->publication_data()->manifest();
		$calls    = 0;
		$data     = new PublicationData(
			static function () use ( $manifest, &$calls ): array {
				++$calls;
				if ( $calls > 1 ) {
					$manifest['products'] = array_values( array_filter( $manifest['products'], static fn( array $product ): bool => 3556 !== $product['product_id'] ) );
				}
				return $manifest;
			}
		);
		$result   = ( new SearchProducts( $data ) )->select( array( 4107, 3556 ), array(), 'en', 12 );
		$this->assertSame( array(), $result['qualified'] );
	}

	/** A compatibility file without current association grants no verdict. */
	public function test_withdrawn_document_invalidates_compatibility(): void {
		$manifest              = $this->publication_data()->manifest();
		$manifest['documents'] = array();
		$result                = ( new CheckCompatibility( new PublicationData( static fn(): array => $manifest ) ) )->execute(
			array(
				'inverter_id' => 3556,
				'battery_id'  => 6519,
			)
		);
		$this->assertSame(
			array(
				'verdict'    => 'unknown',
				'conditions' => array(),
				'documents'  => array(),
			),
			$result
		);
	}

	/** A partial comparison cannot silently replace the requested whole pair. */
	public function test_unavailable_member_refuses_entire_comparison(): void {
		$manifest             = $this->publication_data()->manifest();
		$manifest['products'] = array_values( array_filter( $manifest['products'], static fn( array $product ): bool => 3556 !== $product['product_id'] ) );
		$result               = ( new CompareProducts( null, new PublicationData( static fn(): array => $manifest ) ) )->execute( array( 'product_ids' => array( 4107, 3556 ) ) );
		$this->assertSame(
			array(
				'products' => array(),
				'rows'     => array(),
			),
			$result
		);
	}
	/** An English published source cannot expose an unpublished German twin. */
	public function test_published_source_with_draft_locale_releases_no_locale_facts(): void {
		WP_Mock::userFunction( 'get_post_type', array( 'return' => static fn( int $id ): string => in_array( $id, array( 4107, 1832, 3556, 6519, 99991 ), true ) ? 'product' : '' ) );
		WP_Mock::userFunction( 'get_post_status', array( 'return' => static fn( int $id ): string => 99991 === $id ? 'draft' : 'publish' ) );
		WP_Mock::userFunction( 'get_the_title', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => static fn( int $id, string $lang ): int => 'de' === $lang && 4107 === $id ? 99991 : 0 ) );
		$data    = $this->publication_data();
		$product = ( new GetProduct( $data ) )->execute(
			array(
				'product_id' => 4107,
				'lang'       => 'de',
			)
		);
		$this->assertSame( '', $product['title'] );
		$this->assertSame( '', $product['url'] );
		$this->assertSame( array(), (array) $product['facts'] );
		$search = ( new SearchProducts( $data ) )->select( array( 4107 ), array(), 'de', 12 );
		$this->assertSame( array(), $search['qualified'] );
		$comparison = ( new CompareProducts( null, $data ) )->execute(
			array(
				'product_ids' => array( 4107, 1832 ),
				'lang'        => 'de',
			)
		);
		$this->assertSame( array(), $comparison['products'] );
		$this->assertSame( '', \Linker\Commerce\Abilities\ProductText::title( 4107, 'de' ) );
		$this->assertSame( '', \Linker\Commerce\Abilities\ProductText::url( 4107, 'de' ) );
	}

	/** The first attached sheet is also the one Genie uses for an exact model. */
	public function test_customer_sheets_agree_across_search_and_details(): void {
		$manifest              = $this->publication_data()->manifest();
		$manifest['documents'] = array();
		foreach ( array(
			array( 1832, 'de', 'datasheet' ),
			array( 4107, 'de', 'datasheet' ),
			array( 4107, 'de', 'manual' ),
			array( 4107, 'EN', 'datasheet' ),
			array( 4107, 'de', 'datasheet' ),
			array( 4107, 'en', 'datasheet' ),
		) as $index => [ $owner, $lang, $type ] ) {
			$manifest['documents'][] = array(
				'product_ids'       => array( $owner ),
				'document_id'       => 'doc-' . $index,
				'document_revision' => 'rev-' . $index,
				'aliases'           => array(),
				'type'              => $type,
				'lang'              => $lang,
				'url'               => 'https://de-linker.com/wp-content/uploads/fixture/file-' . $index . '.pdf',
			);
		}
		$data    = new PublicationData( static fn(): array => $manifest );
		$details = ( new GetProduct( $data ) )->customer_fields( 4107, 'en', $manifest );
		$search  = ( new SearchProducts( $data ) )->select( array( 4107 ), array(), 'en', 1 );
		$this->assertSame( array( 'doc-3', 'doc-2', 'doc-5', 'doc-1', 'doc-4' ), array_column( $details['documents'], 'document_id' ) );
		$this->assertSame( $details['documents'][0]['url'], $search['qualified'][0]['datasheet_url'] );
		$this->assertSame( 'doc-1', $data->documents( 4107, $manifest )[0]['document_id'] );
	}

	/** Regional editions and bilingual sheets keep the library's preference order. */
	public function test_customer_sheet_fallback_uses_the_published_language(): void {
		$data = $this->publication_data();
		foreach ( array(
			array( 'de', array( 'EN', 'DE-DE' ), 'DE-DE' ),
			array( 'de', array( 'FR', 'EN-GB' ), 'EN-GB' ),
			array( 'en', array( 'de', 'en-GB' ), 'en-GB' ),
			array( 'en', array( 'de', 'EN-EU' ), 'EN-EU' ),
			array( 'de', array( 'EN', 'de/en' ), 'de/en' ),
			array( 'de', array( 'EN', 'MULTI' ), 'MULTI' ),
		) as [ $lang, $labels, $expected ] ) {
			$rows = array_map(
				static fn( string $label ): array => array(
					'lang'        => $label,
					'type'        => 'datasheet',
					'product_ids' => array( 4107 ),
				),
				$labels
			);
			$docs = $data->documents( 4107, array( 'documents' => $rows ), $lang );
			$this->assertSame( $expected, PublicationData::first_datasheet( $docs )['lang'] ?? null );
		}
	}

	/** Legacy labels and known regional exceptions use the register's metadata. */
	public function test_customer_sheet_edition_and_localized_type(): void {
		$au       = array(
			'lang'        => 'EN',
			'type'        => 'datasheet',
			'product_ids' => array( 4107 ),
			'url'         => 'https://de-linker.test/wp-content/uploads/2026/09/B2-5.0-25.0-HV1HV5_datasheet_en_AU.pdf',
		);
		$general  = array_merge( $au, array( 'url' => 'https://de-linker.test/global.pdf' ) );
		$legacy   = array_merge(
			$general,
			array(
				'type' => 'Datenblatt',
				'lang' => 'DE',
				'url'  => 'https://de-linker.test/de.pdf',
			)
		);
		$data     = $this->publication_data();
		$manifest = array( 'documents' => array( $au, $general, $legacy ) );
		foreach ( array(
			'en' => $general,
			'de' => $legacy,
		) as $lang => $expected ) {
			$docs = $data->documents( 4107, $manifest, $lang );
			$this->assertSame( $expected['url'], $docs[0]['url'] );
			$this->assertSame( 'datasheet', $docs[0]['type'] );
			$this->assertSame( $au['url'], $docs[2]['url'] );
		}
		$this->assertSame( $manifest['documents'], $data->documents( 4107, $manifest ) );
	}
}
