<?php
/**
 * Public product search against a current Woo publication.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Abilities;

use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Abilities\SearchProducts;
use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Tests\Support\MocksLiveProducts;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Current product and locale permissions at both search entry points.
 *
 * @covers \Linker\Commerce\Abilities\SearchProducts
 */
final class SearchProductsPublicationTest extends TestCase {
	use MocksLiveProducts;

	/** A newly eligible product changes the set over which an extreme was computed. */
	public function test_catalogue_growth_invalidates_a_cheapest_claim(): void {
		WP_Mock::passthruFunction( '__' );
		$this->mock_live_products( array( 1954, 2068 ), false, true );
		$manifest = $this->publication_data()->manifest();
		$records  = array_column( $manifest['products'], null, 'product_id' );
		$initial  = true;
		$source   = new PublicationData(
			static function () use ( &$initial, $records, $manifest ): array {
				$manifest['products'] = $initial ? array( $records[2068] ) : array( $records[2068], $records[1954] );
				$initial              = false;
				return $manifest;
			}
		);

		$result = ( new SearchProducts( $source ) )->execute(
			array(
				'lang'    => 'en',
				'extreme' => 'cheapest',
			)
		);
		self::assertSame( array(), $result['qualified'] );
		self::assertArrayNotHasKey( 'extreme', $result );
	}

	/** Revocation during the final authority read invalidates both price and winner. */
	public function test_final_approval_controls_both_card_and_price_ranking(): void {
		WP_Mock::passthruFunction( '__' );
		$access = 'approved';
		WP_Mock::userFunction(
			'get_user_meta',
			array(
				'return' => static function () use ( &$access ): string {
					return $access;
				},
			)
		);
		$this->mock_live_products( array( 1954 ), false, true );
		$manifest = $this->publication_data()->manifest();
		$reads    = 0;
		$source   = new PublicationData(
			static function () use ( &$reads, &$access, $manifest ): array {
				if ( 2 === ++$reads ) {
					$access = 'restricted';
				}
				return $manifest;
			}
		);

		$result = ( new SearchProducts( $source ) )->select( array( 1954 ), array( 'extreme' => 'cheapest' ), 'en', 1 );
		self::assertSame( 2, $reads );
		self::assertSame( array(), $result['qualified'] );
		self::assertArrayNotHasKey( 'extreme', $result );
	}

	/** The fresh publication can contain a new model absent from an older WP_Query result. */
	public function test_current_publication_supplies_candidates_and_excludes_reference_equipment(): void {
		WP_Mock::passthruFunction( '__' );
		$this->mock_live_products( array( 3556, 4107 ) );
		$manifest             = $this->publication_data()->manifest();
		$records              = array_column( $manifest['products'], null, 'product_id' );
		$manifest['products'] = array(
			$records[3556] + array( 'engineering_role' => 'reference_cable' ),
			$records[4107],
		);
		WP_Mock::userFunction( 'get_posts', array( 'return' => array( 3556 ) ) );
		WP_Mock::userFunction( 'update_postmeta_cache' );
		WP_Mock::userFunction( 'update_object_term_cache' );

		$search = new SearchProducts( new PublicationData( static fn(): array => $manifest ) );
		$result = $search->execute( (object) array( 'lang' => 'en' ) );

		self::assertSame( array( 4107 ), array_column( $result['qualified'], 'product_id' ) );
		self::assertSame( array(), $result['excluded']['by_reason'] );
	}

	/** A draft translation cannot be used as an alias for a published source. */
	public function test_product_id_must_itself_be_published_before_canonicalization(): void {
		WP_Mock::passthruFunction( '__' );
		$this->translated_model();

		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			array( 4107 ),
			array( 'product_id' => 99991 ),
			'en',
			1
		);

		self::assertSame( array(), array_column( $result['qualified'], 'product_id' ) );
	}

	/** A German customer can find the product by the title shown on the German card. */
	public function test_public_translation_uses_its_title_and_datasheet_but_keeps_canonical_identity(): void {
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction( 'determine_locale', array( 'return' => 'de_DE_formal' ) );
		$this->translated_model();
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => static fn( int $id, string $lang ): int => 'de' === $lang ? 99991 : 4107 ) );
		WP_Mock::userFunction( 'get_the_title', array( 'return' => static fn( int $id ): string => 99991 === $id ? 'SAJ Wechselrichter H2-10K-T3' : 'SAJ Inverter H2-10K-T3' ) );
		$manifest                                = $this->publication_data()->manifest();
		$records                                 = array_column( $manifest['products'], null, 'product_id' );
		$records[4107]['published_locale_ids'][] = 99991;
		$manifest['products']                    = array( $records[4107] );
		$manifest['documents'][]                 = array(
			'document_id'       => 'de-pdf',
			'document_revision' => 'current',
			'url'               => 'https://example.org/h2-de.pdf',
			'aliases'           => array(),
			'product_ids'       => array( 4107 ),
			'type'              => 'datasheet',
			'lang'              => 'de',
		);

		$search = new SearchProducts( new PublicationData( static fn(): array => $manifest ) );
		$result = $search->select(
			array( 99991, 4107 ),
			array(
				'product_id' => 99991,
				'text'       => 'wechselrichter',
			),
			'de',
			3
		);

		self::assertSame( array( 4107 ), array_column( $result['qualified'], 'product_id' ) );
		$card = $result['qualified'][0];
		self::assertSame( 'SAJ Wechselrichter H2-10K-T3', $card['title'] );
		self::assertSame( 'https://de-linker.com/product/99991/', $card['url'] );
		self::assertSame( 'https://example.org/h2-de.pdf', $card['datasheet_url'] );
		self::assertArrayNotHasKey( 'price', $card['commerce'] );
	}

	/** The result must be withheld if even an unseen candidate loses its source document. */
	public function test_withdrawn_evidence_outside_the_short_list_invalidates_the_entire_answer(): void {
		WP_Mock::passthruFunction( '__' );
		$ids = array( 4107, 2064 );
		$this->mock_live_products( $ids );
		$manifest = $this->publication_data()->manifest();
		$initial  = true;
		$source   = new PublicationData(
			static function () use ( &$initial, $manifest ): array {
				if ( ! $initial ) {
					foreach ( $manifest['documents'] as &$document ) {
						$document['product_ids'] = array_diff( $document['product_ids'], array( 4107 ) );
					}
					unset( $document );
				}
				$initial = false;
				return $manifest;
			}
		);

		$result = ( new SearchProducts( $source ) )->select( $ids, array( 'extreme' => 'largest' ), 'en', 1 );

		self::assertSame(
			array(
				'qualified'      => array(),
				'excluded'       => array( 'by_reason' => array() ),
				'unknown_fields' => array(),
			),
			$result
		);
	}

	/** Both the annotation and list must use the same current documented partner. */
	public function test_targeted_search_keeps_only_authorized_partners_inside_the_original_scope(): void {
		WP_Mock::passthruFunction( '__' );
		$ids = array( 3556, 6519, 4107 );
		$this->mock_live_products( $ids );
		$search = new SearchProducts( $this->publication_data() );
		$input  = array(
			'product_id'    => 3556,
			'device_class'  => 'inverters',
			'future'        => array( 'battery' ),
			'with_pairings' => true,
		);
		$card   = $search->select( $ids, $input, 'en', 1 )['qualified'][0];
		self::assertSame( array( 6519 ), array_column( $card['pairings'], 'product_id' ) );
		$pair = $card['pairings'][0];
		self::assertSame( 'released', $pair['verdict'] );
		self::assertNotEmpty( $pair['documents'][0]['document_revision'] );
		self::assertNotEmpty( $pair['conditions'][0]['de'] );
		self::assertSame( 'documented', array_column( $card['why'], 'value', 'field' )['battery_pairing'] );

		$input['with_pairings'] = false;
		$card                   = $search->select( array( 3556 ), $input, 'en', 1 )['qualified'][0];
		self::assertArrayNotHasKey( 'pairings', $card );
		self::assertSame( 'unknown', array_column( $card['why'], 'value', 'field' )['battery_pairing'] );
	}

	/** Approved accounts must not rank project-only products on a stored price. */
	public function test_cheapest_skips_project_prices_and_has_no_winner_if_all_are_hidden(): void {
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 1954, CommerceState::MODE_META, true ),
				'return' => CommerceState::RFQ_ONLY,
			)
		);
		$ids = array( 1954, 2068 );
		$this->mock_live_products( $ids, false, true );
		$search = new SearchProducts( $this->publication_data() );
		$input  = array(
			'device_classes' => array( 'battery-systems', 'home-storage' ),
			'extreme'        => 'cheapest',
		);
		$result = $search->select( $ids, $input, 'en', 2 );
		self::assertSame( array( 2068 ), array_column( $result['qualified'], 'product_id' ) );
		self::assertSame( 2068, $result['extreme']['product_id'] ?? null );

		$result = $search->select( array( 1954 ), $input, 'en', 2 );
		self::assertFalse( $result['extreme']['applied'] ?? null );
		self::assertSame( 'none', $result['extreme']['reason'] ?? null );
		$commerce = $result['qualified'][0]['commerce'];
		self::assertTrue( $commerce['rfq_only'] );
		self::assertSame( 'project', $commerce['price_reason'] );
		self::assertArrayNotHasKey( 'price', $commerce );
	}

	/** Unknowns are reported for all matches, even if the best result fills the limit. */
	public function test_filters_keep_unknowns_outside_the_limit_and_count_only_first_exclusions(): void {
		WP_Mock::passthruFunction( '__' );
		$ids = array( 6519, 6480, 4107, 1954 );
		$this->mock_live_products( $ids );
		$result = ( new SearchProducts( $this->publication_data() ) )->select(
			$ids,
			array(
				'device_class' => 'inverters',
				'application'  => 'residential',
				'phase'        => 3,
				'pv_kwp'       => 10,
			),
			'en',
			1
		);
		self::assertSame( array( 4107 ), array_column( $result['qualified'], 'product_id' ) );
		self::assertSame( array( 'device_class' => 2 ), $result['excluded']['by_reason'] );
		self::assertContains( 'application', $result['unknown_fields'] );
		self::assertContains( 'pv_input', $result['unknown_fields'] );
		self::assertSame( array( 'device_class', 'application', 'phase', 'pv_input_kw' ), array_column( $result['qualified'][0]['why'], 'field' ) );
	}

	/** A caller cannot supply its own approval or price policy. */
	public function test_unknown_options_cannot_override_the_visitors_price_policy(): void {
		WP_Mock::passthruFunction( '__' );
		$this->mock_live_products( array( 4107 ) );
		$search = new SearchProducts( $this->publication_data() );
		$schema = $search->args()['input_schema'];
		self::assertFalse( $schema['additionalProperties'] );
		self::assertArrayNotHasKey( 'price_visible', $schema['properties'] );

		$result = $search->select(
			array( 4107 ),
			array(
				'price_visible' => true,
				'extreme'       => 'cheapest',
			),
			'en',
			1
		);
		self::assertSame( 'price_hidden', $result['extreme']['reason'] ?? null );
		self::assertArrayNotHasKey( 'price', $result['qualified'][0]['commerce'] );
	}

	/** Missing permission data must not be reported as a successful product search. */
	public function test_publication_read_failure_propagates_before_results_are_returned(): void {
		WP_Mock::passthruFunction( '__' );
		$this->mock_live_products( array( 4107 ) );
		$manifest = $this->publication_data()->manifest();
		$initial  = true;
		$source   = new PublicationData(
			static function () use ( &$initial, $manifest ): array {
				if ( ! $initial ) {
					throw new \RuntimeException( 'Current Woo publication unavailable.' );
				}
				$initial = false;
				return $manifest;
			}
		);
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Current Woo publication unavailable.' );

		( new SearchProducts( $source ) )->select( array( 4107 ), array(), 'en', 1 );
	}

	/** Map the German record to its original independently of its publication state. */
	private function translated_model(): void {
		WP_Mock::userFunction( 'has_filter', array( 'return' => true ) );
		$this->mock_live_products( array( 4107 ) );
		$filter = WP_Mock::onFilter( 'linker_commerce_facts_product_id' )->with( 99991 );
		self::assertInstanceOf( WP_Mock\Filter_Responder::class, $filter );
		$filter->reply( 4107 );
	}
}
