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
 * Validate the public projection without depending on relationship-cache warmth.
 *
 * @covers \Linker\Commerce\Products\Publication
 */
final class CatalogTermsTest extends TestCase {
	use CurrentFaqProduct;

	/** A pair of published source products and two independent taxonomies. */
	public function setUp(): void {
		parent::setUp();
		$this->current_faq_product( 12, array() );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( 12, 13 ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array( 'pa_model', 'pa_brand', 'product_cat' ) );
		WP_Mock::userFunction( 'get_post_type' )->with( 13 )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->with( 13 )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 13, \Mockery::type( 'string' ), true )->andReturn( '' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 13 )->andReturn( array() );
		$post = get_post( 12 );
		self::assertNotNull( $post );
		$other     = clone $post;
		$other->ID = 13;
		WP_Mock::userFunction( 'get_post' )->with( 13 )->andReturn( $other );
	}

	/** Verify owner and taxonomy, empty sets and replacement of the whole read. */
	public function test_current_names_are_batched_sorted_and_removed_on_change(): void {
		$first = array(
			$this->term( 12, 'pa_model', 'Z model' ),
			$this->term( 13, 'pa_brand', 'Other brand' ),
			$this->term( 12, 'pa_model', 'A model' ),
			$this->term( 12, 'product_cat', 'PV' ),
		);
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->times( 4 )->andReturn( true );
		WP_Mock::userFunction( '_prime_post_caches' )->with( array( 12, 13 ), false, true )->times( 4 );
		WP_Mock::userFunction( 'get_object_term_cache' )->never();
		WP_Mock::userFunction( 'wp_get_object_terms' )
			->with(
				array( 12, 13 ),
				array( 'pa_model', 'pa_brand', 'product_cat' ),
				\Mockery::subset(
					array(
						'fields'        => 'all_with_object_id',
						'cache_results' => false,
						'lang'          => '',
					)
				)
			)
			->times( 4 )->andReturn( $first, array_reverse( $first ), array_slice( $first, 0, 3 ), array( $first[1] ) );
		$catalog = Publication::catalog();
		$this->assertSame( array( 'A model, Z model', '' ), array_column( $catalog['products'], 'model' ) );
		$this->assertSame( array( '', 'Other brand' ), array_column( $catalog['products'], 'brand' ) );
		$this->assertSame( $catalog, Publication::catalog() );

		$recategorized = Publication::catalog();
		$this->assertNotSame( $catalog['source_revision'], $recategorized['source_revision'] );
		$this->assertNotSame( $catalog['products'][0]['product_revision'], $recategorized['products'][0]['product_revision'] );
		$this->assertSame( $catalog['products'][1], $recategorized['products'][1] );
		$changed = Publication::catalog();
		$this->assertSame( '', $changed['products'][0]['model'] );
		$this->assertSame( $catalog['documents'], $changed['documents'] );
	}

	/**
	 * A German candidate resolves to its English source before asking for model names.
	 *
	 * @throws \LogicException If the native mock does not accept a source.
	 */
	public function test_translations_share_their_source_without_inheriting_each_others_terms(): void {
		WP_Mock::userFunction( 'has_filter' )->with( 'linker_commerce_facts_product_id' )->andReturn( true );
		foreach ( array( 12, 13 ) as $locale ) {
			$responder = WP_Mock::onFilter( 'linker_commerce_facts_product_id' )->with( $locale );
			if ( ! $responder instanceof \WP_Mock\Filter_Responder ) {
				throw new \LogicException( 'Missing native product filter.' );
			}
			$responder->reply( 12 );
		}
		WP_Mock::userFunction( 'pll_get_post_language' )->with( 13, 'slug' )->andReturn( 'de' );
		WP_Mock::userFunction( 'wp_get_object_terms' )->once()
			->with( array( 12 ), \Mockery::type( 'array' ), \Mockery::type( 'array' ) )
			->andReturn( array( $this->term( 12, 'pa_model', 'A model' ) ) );
		$catalog = Publication::catalog( 13 );
		$this->assertSame( array( 12 ), array_column( $catalog['products'], 'product_id' ) );
		$this->assertSame( array( 12, 13 ), $catalog['products'][0]['published_locale_ids'] );
		$this->assertSame( array( 'A model' ), $catalog['label_models'] );
	}

	/** A stray relationship must not add private facts to a current read. */
	public function test_unrelated_terms_cannot_change_other_products(): void {
		WP_Mock::userFunction( 'wp_get_object_terms' )->andReturn( array( $this->term( 14, 'pa_model', 'Unrelated' ) ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Invalid relationship' );
		Publication::catalog();
	}

	/** A failed native read must not masquerade as a product with no terms. */
	public function test_error_is_not_an_empty_taxonomy(): void {
		WP_Mock::userFunction( 'wp_get_object_terms' )->andReturn( new \WP_Error( 'unknown', 'Unavailable.' ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'product terms' );
		Publication::catalog();
	}

	/**
	 * Create a native term relationship.
	 *
	 * @param int    $id       Product ID.
	 * @param string $taxonomy Registered taxonomy.
	 * @param string $name     Public name.
	 */
	private function term( int $id, string $taxonomy, string $name ): object {
		return (object) array(
			'object_id' => $id,
			'taxonomy'  => $taxonomy,
			'name'      => $name,
		);
	}
}
