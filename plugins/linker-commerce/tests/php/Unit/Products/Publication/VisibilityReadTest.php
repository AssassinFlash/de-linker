<?php
/**
 * Native archive permissions refresh once per batch, never once per product.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\Visibility;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;

/**
 * A cache-shaped fixture distinguishes native persisted state from runtime copies.
 *
 * @covers \Linker\Commerce\Products\Publication
 * @covers \Linker\Commerce\Products\Publication\Visibility
 */
final class VisibilityReadTest extends TestCase {

	/** A collection and its next read see source/mirror changes without PDF IO. */
	public function test_archive_refreshes_once_and_the_next_read_observes_withdrawal(): void {
		$persisted = array(
			11 => 'publish',
			12 => 'publish',
			13 => 'draft',
			14 => 'publish',
		);
		$runtime   = $persisted;
		$refreshes = 0;
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_supports' )->with( 'flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturnUsing(
			static function () use ( &$runtime, &$persisted, &$refreshes ): bool {
				$runtime = $persisted;
				++$refreshes;
				return true;
			}
		);
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $args ): array {
				self::assertFalse( $args['cache_results'] );
				self::assertTrue( $args['linker_publication_internal'] );
				return array( 11, 12, 13, 14 );
			}
		);
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing(
			static function ( int $id ) use ( &$runtime ): string {
				return $runtime[ $id ];
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing( static fn ( int $id, string $key ): string => 14 === $id && EngineeringReference::ROLE_META_KEY === $key ? EngineeringReference::CABLE : '' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( true );
		foreach ( array(
			11 => 11,
			12 => 11,
			13 => 13,
			14 => 14,
		) as $locale => $source ) {
			$this->filter_returns( 'linker_commerce_facts_product_id', $source, array( $locale ) );
		}
		WP_Mock::userFunction( 'wp_upload_dir' )->andReturnUsing(
			static function (): never {
				throw new \LogicException( 'Archive permission batches must not inspect PDF files.' );
			}
		);
		$allowed = null;
		$query   = Mockery::mock( \WP_Query::class );
		$query->allows( 'get' )->with( 'post_type' )->andReturn( 'product' );
		$query->allows( 'get' )->with( 'linker_publication_internal' )->andReturn( false );
		$query->allows( 'get' )->with( 'linker_rest_product_read' )->andReturn( false );
		$query->allows( 'get' )->with( 'post__in' )->andReturn( array( 11, 12, 13, 14 ) );
		$query->allows( 'is_preview' )->andReturn( false );
		$query->allows( 'set' )->with( 'post__in', Mockery::any() )->andReturnUsing(
			static function ( string $key, array $ids ) use ( &$allowed ): void {
				$allowed = $ids;
			}
		);
		$visibility = new Visibility();
		$visibility->query( $query );
		$this->assertSame( array( 11, 12 ), $allowed );
		$this->assertSame( 1, $refreshes );
		// A second process changes persisted state; the first read left a stale copy.
		$persisted[11] = 'draft';
		$visibility->query( $query );
		$this->assertSame( array( 0 ), $allowed );
		$this->assertSame( 2, $refreshes );
		$persisted[11] = 'publish';
		$persisted[12] = 'draft';
		$this->assertSame( array( 11 ), Publication::published_ids( array( 11, 12 ) ) );
		$this->assertSame( 3, $refreshes );
		$this->assertFalse( Publication::is_published( 12 ) );
		$this->assertSame( 4, $refreshes, 'The independent single-product authority remains fresh.' );
		$persisted[11]   = 'draft';
		$candidate_reads = 0;
		$ids             = Publication::published_ids(
			static function () use ( &$runtime, &$candidate_reads ): array {
				self::assertSame( 'draft', $runtime[11], 'The native candidate reader starts after runtime refresh.' );
				++$candidate_reads;
				return array( 11, 12 );
			}
		);
		$this->assertSame( array(), $ids );
		$this->assertSame( 1, $candidate_reads );
		$this->assertSame( 5, $refreshes, 'Candidate selection and permission use one fresh assembly.' );
		// General search must retain pages/posts while excluding every current
		// forbidden product, including drafts and engineering-only references.
		$persisted[11] = 'publish';
		$persisted[12] = 'publish';
		WP_Mock::userFunction( 'get_post_stati' )->andReturn( array( 'publish', 'draft', 'private' ) );
		WP_Mock::userFunction( 'absint' )->andReturnUsing( static fn ( mixed $value ): int => abs( (int) $value ) );
		$include = array();
		$writes  = array();
		$mixed   = Mockery::mock( \WP_Query::class );
		$mixed->allows( 'get' )->with( 'post_type' )->andReturn( array( 'post', 'page', 'product' ) );
		$mixed->allows( 'get' )->with( 'linker_publication_internal' )->andReturn( false );
		$mixed->allows( 'get' )->with( 'linker_rest_product_read' )->andReturn( false );
		$mixed->allows( 'get' )->with( 'post__in' )->andReturnUsing(
			static function () use ( &$include ): array {
				return $include;
			}
		);
		$mixed->allows( 'get' )->with( 'post__not_in' )->andReturn( array( 91 ) );
		$mixed->allows( 'is_preview' )->andReturn( false );
		$mixed->allows( 'set' )->andReturnUsing(
			static function ( string $key, array $ids ) use ( &$writes ): void {
				$writes[ $key ] = $ids;
			}
		);
		$visibility->query( $mixed );
		$this->assertSame( array( 91, 13, 14 ), $writes['post__not_in'] ?? null );
		$this->assertArrayNotHasKey( 'post__in', $writes, 'A product-only allow-list would erase matching pages and posts.' );
		$this->assertSame( 6, $refreshes );

		// WordPress gives post__in precedence over post__not_in. Filter that
		// original list itself instead of adding an ineffective deny-list.
		$include = array( 11, '014', '-13', 100 );
		$writes  = array();
		$visibility->query( $mixed );
		/**
		 * Mockery applies captured set() writes outside static analysis.
		 *
		 * @var array<string, list<int>> $writes
		 */
		$this->assertSame( array( 11, 100 ), $writes['post__in'] ?? null );
		$this->assertArrayNotHasKey( 'post__not_in', $writes );
		$this->assertSame( 7, $refreshes );
		$include = array( 13, 14 );
		$visibility->query( $mixed );
		$this->assertSame( array( 0 ), $writes['post__in'], 'An empty filtered include list must never become an unrestricted query.' );
		$this->assertSame( 8, $refreshes );
	}
}
