<?php
/**
 * Current evidence for an exact product search.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Abilities\GetProduct;
use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Products\EngineeringData;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\DocumentFiles;
use Linker\Commerce\Tests\Support\CurrentFaqProduct;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * The exact-model path shares one authority with the full catalogue.
 *
 * @covers \Linker\Commerce\Products\Publication
 */
final class ScopedCatalogTest extends TestCase {
	use CurrentFaqProduct;

	/** Genie resolves a named model through get-product, not only the search endpoint. */
	public function test_get_product_uses_the_same_narrow_scope_on_both_reads(): void {
		WP_Mock::userFunction( 'pll_get_post' )->with( 12, 'en' )->andReturn( 12 );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Example' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://de-linker.com/product/example/' );
		WP_Mock::userFunction( 'get_the_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'wc_get_product' )->andReturn( false );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		$unrelated = 0;
		WP_Mock::userFunction( 'get_post_meta' )->with( 11 )->andReturnUsing(
			static function () use ( &$unrelated ): array {
				++$unrelated;
				return array();
			}
		);
		$result = ( new GetProduct() )->execute(
			array(
				'product_id' => 12,
				'lang'       => 'en',
			)
		);
		self::assertSame( 'Example', $result['title'] );
		self::assertSame( 'First published manual', $result['documents'][0]['title'] );
		self::assertSame( 0, $unrelated );
	}

	/** A subset keeps the shared hash cache and can still resolve all PDF attachments at once. */
	public function test_scoped_lookup_batches_exact_matches_only(): void {
		global $wpdb;
		$previous = $wpdb;
		$base     = 'https://de-linker.com/wp-content/uploads';
		WP_Mock::userFunction( 'wp_get_upload_dir' )->andReturn( array( 'baseurl' => $base ) );
		$store             = \Mockery::mock( \wpdb::class );
		$store->postmeta   = 'test_postmeta';
		$store->last_error = '';
		$rows              = array();
		foreach ( array(
			301 => 'manual.pdf',
			302 => 'shared.pdf',
			303 => 'shared.pdf',
		) as $id => $file ) {
			$row             = new \stdClass();
			$row->post_id    = $id;
			$row->meta_value = $file;
			$rows[]          = $row;
		}
		$store->shouldReceive( 'get_results' )->once()->andReturn( $rows );
		$wpdb = $store;
		try {
			DocumentFiles::begin_read( true, true, true );
			self::assertSame( 301, DocumentFiles::manifest_attachment_id( null, $base . '/manual.pdf' ) );
			self::assertNull( DocumentFiles::manifest_attachment_id( null, $base . '/shared.pdf' ) );
			self::assertSame( 315, DocumentFiles::manifest_attachment_id( 315, $base . '/manual.pdf' ) );
		} finally {
			DocumentFiles::end_read();
			$wpdb = $previous;
		}
		self::assertNull( DocumentFiles::manifest_attachment_id( null, $base . '/manual.pdf' ) );
	}

	/** A second product shares this manual and controls its first published title. */
	public function setUp(): void {
		parent::setUp();
		$this->current_faq_product( 12, array() );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( 11, 12 ) );
		WP_Mock::userFunction( 'get_post_type' )->with( 11 )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->with( 11 )->andReturn( 'publish' )->byDefault();
		$first = get_post( 12 );
		self::assertNotNull( $first );
		$other     = clone $first;
		$other->ID = 11;
		WP_Mock::userFunction( 'get_post' )->with( 11 )->andReturn( $other );
		$meta = $this->current_faq_meta;
		$meta[ EngineeringData::DOCUMENTS_META_KEY ][0]['title'] = 'First published manual';
		WP_Mock::userFunction( 'get_post_meta' )->with( 11, \Mockery::type( 'string' ), true )->andReturnUsing(
			static fn( int $id, string $key ): mixed => $meta[ $key ] ?? ''
		);
	}

	/** Select one model without changing its revision or shared document interpretation. */
	public function test_reading_one_product_preserves_shared_document_ownership(): void {
		$full = Publication::catalog();
		$only = ( new PublicationData() )->manifest( 12 );
		self::assertSame( array( 11, 12 ), array_column( $full['products'], 'product_id' ) );
		self::assertSame( 'First published manual', $full['documents'][0]['title'] );
		self::assertSame( $full['documents'], $only['documents'] );
		self::assertSame( array( $full['products'][1] ), $only['products'] );
		self::assertSame( $full, Publication::catalog() );
	}

	/** A change in another primary owner's eligibility changes the selected file revision. */
	public function test_second_read_withdraws_shared_metadata_and_invalidates_the_card(): void {
		$state = 'publish';
		WP_Mock::userFunction( 'get_post_status' )->with( 11 )->andReturnUsing(
			static function () use ( &$state ): string {
				return $state;
			}
		);
		$reader = new PublicationData();
		$first  = $reader->manifest( 12 );
		$deps   = $reader->dependencies( array( 12 ), $first );
		$state  = 'draft';
		$second = $reader->manifest( 12 );
		self::assertSame( '', $second['documents'][0]['title'] );
		self::assertFalse( Publication::validate_manifest( $deps, $second )['valid'] );
	}

	/** A single-model request must not fetch all metadata for another buyer-facing product. */
	public function test_no_unrelated_full_product_reads(): void {
		WP_Mock::userFunction( 'get_post_meta' )->with( 11 )->never()->andReturn( array() );
		$only = ( new PublicationData() )->manifest( 12 );
		self::assertSame( array( 12 ), array_column( $only['products'], 'product_id' ) );
	}

	/** Absence must not fall back to the first published model. */
	public function test_missing_id_cannot_return_any_product_or_document(): void {
		WP_Mock::userFunction( 'get_post_type' )->with( 913 )->andReturn( false );
		$only = ( new PublicationData() )->manifest( 913 );
		self::assertSame( array(), $only['products'] );
		self::assertSame( array(), $only['documents'] );
	}
}
