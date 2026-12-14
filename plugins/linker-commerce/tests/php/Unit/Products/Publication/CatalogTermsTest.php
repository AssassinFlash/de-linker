<?php
/**
 * The publication read owns one exact set of current native term assignments.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Tests\Support\CurrentFaqProduct;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Validate the public projection at each independent Woo read.
 *
 * @covers \Linker\Commerce\Products\Publication
 */
final class CatalogTermsTest extends TestCase {
	use CurrentFaqProduct;

	/** Set up a current product with a hosted PDF. */
	public function setUp(): void {
		parent::setUp();
		$this->current_faq_product( 12, array() );
	}

	/** Release the generated upload even after an interrupted read. */
	public function tearDown(): void {
		$this->remove_managed_documents();
		parent::tearDown();
	}

	/** Reuse this fresh assembly's terms, keeping miss/error and revision semantics. */
	public function test_primed_terms_preserve_manifest_without_repeating_object_queries(): void {
		$names   = array(
			'pa_model'    => array( 'Z model', 'A model' ),
			'pa_brand'    => array(),
			'product_cat' => new \WP_Error( 'invalid_taxonomy', 'Fixture unavailable taxonomy.' ),
		);
		$queries = 0;
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array_keys( $names ) );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->times( 3 )->andReturn( true );
		WP_Mock::userFunction( '_prime_post_caches' )->with( array( 12 ), true, true )->times( 3 );
		WP_Mock::userFunction( 'get_object_term_cache' )->with( 12, 'pa_model' )->andReturn(
			false,
			array( (object) array( 'name' => 'Z model' ), (object) array( 'name' => 'A model' ) ),
			array( (object) array( 'name' => 'Changed current model' ) )
		);
		WP_Mock::userFunction( 'get_object_term_cache' )->with( 12, 'pa_brand' )->andReturn( false, array(), array() );
		WP_Mock::userFunction( 'get_object_term_cache' )->with( 12, 'product_cat' )->andReturn( false, $names['product_cat'], $names['product_cat'] );
		foreach ( array_keys( $names ) as $taxonomy ) {
			WP_Mock::userFunction( 'wp_get_object_terms' )->with( 12, $taxonomy, array( 'fields' => 'names' ) )->andReturnUsing(
				static function () use ( &$names, &$queries, $taxonomy ): mixed {
					++$queries;
					return $names[ $taxonomy ];
				}
			);
		}
		$fallback = Publication::manifest();
		$this->assertSame( 3, $queries );
		$queries = 0;
		$reused  = Publication::manifest();
		$this->assertSame( 0, $queries );
		$this->assertSame( $fallback, $reused );
		$this->assertSame( 'A model, Z model', $reused['products'][0]['model'] );
		$changed = Publication::manifest();
		$this->assertSame( 0, $queries );
		$this->assertNotSame( $reused['source_revision'], $changed['source_revision'] );
		$this->assertNotSame( $reused['products'][0]['product_revision'], $changed['products'][0]['product_revision'] );
		$this->assertSame( $reused['documents'], $changed['documents'] );
	}

	/** A failed authority scan must not evict hashes written by the preceding complete read. */
	public function test_incomplete_catalog_preserves_shared_digests(): void {
		$cache = 'linker_publication_document_hashes_v1';
		WP_Mock::userFunction( 'get_option' )->with( $cache, array() )->andReturn( array( 'preserved' => array() ) );
		WP_Mock::userFunction( 'update_option' )->with( $cache, \Mockery::any(), false )->never();
		WP_Mock::userFunction( 'get_posts' )->andThrow( new \RuntimeException( 'Candidate query interrupted' ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Candidate query interrupted' );
		Publication::catalog();
	}

	/** A later candidate can be withdrawn while the first product is being assembled. */
	public function test_later_candidate_rechecks_publication_in_the_loop(): void {
		$later = 'publish';
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( 12, 13 ) );
		WP_Mock::userFunction( 'get_post_type' )->with( 13 )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->with( 13 )->andReturnUsing(
			static function () use ( &$later ): string {
				return $later;
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->with( 13, \Mockery::type( 'string' ), true )->andReturn( '' );
		WP_Mock::userFunction( 'get_post' )->with( 13 )->never();
		WP_Mock::userFunction( 'get_post_meta' )->with( 12 )->andReturnUsing(
			static function () use ( &$later ): array {
				$later = 'draft';
				return array();
			}
		);
		$catalog = Publication::catalog();
		$this->assertSame( 'draft', $later );
		$this->assertSame( array( 12 ), array_column( $catalog['products'], 'product_id' ) );
		$this->assertSame( array( 12 ), $catalog['documents'][0]['product_ids'] );
	}
}
