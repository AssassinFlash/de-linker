<?php
/**
 * Guard the native template writes used by the presentation command.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\Templates;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;
use WP_Post;

/**
 * Refused writes stop the batch and preserve the command's rollback targets.
 *
 * @covers \Linker\Commerce\Presentation\Templates
 */
final class TemplateWritesTest extends TestCase {
	/** Native storage without optional product taxonomies. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array() );
		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing( static fn( $value ): bool => $value instanceof \WP_Error );
		WP_Mock::userFunction( 'pll_get_post' )->andReturn( 0 );
		WP_Mock::passthruFunction( 'wp_slash' );
	}

	/**
	 * A refusal must stop the batch at the first stale template.
	 *
	 * @dataProvider refused_updates
	 * @param string $target LiveCanvas assignment or tool slug.
	 * @param bool   $error Whether the refusal carries a native error object.
	 */
	public function test_refused_update_stops_sync( string $target, bool $error ): void {
		$paths = Templates::paths();
		$posts = array();
		foreach ( $paths as $key => $path ) {
			$id            = count( $posts ) + 1;
			$posts[ $key ] = new WP_Post(
				(object) array(
					'ID'           => $id,
					'post_type'    => 'lc_dynamic_template',
					'post_status'  => 'publish',
					'post_content' => $key === $target ? 'old HTML' : (string) file_get_contents( $path ),
					'post_title'   => 'Compare products',
				)
			);
		}
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $query ) use ( $posts ): array {
				$key = $query['name'] ?? $query['meta_key'] ?? '';
				return isset( $posts[ $key ] ) ? array( $posts[ $key ] ) : array();
			}
		);
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( int $id ): WP_Post => array_values( $posts )[ $id - 1 ] );
		WP_Mock::userFunction( 'wp_insert_post' )->never();
		$failure = Mockery::mock( \WP_Error::class );
		$failure->allows( 'get_error_message' )->andReturn( 'write failed' );
		WP_Mock::userFunction( 'wp_update_post' )->once()->andReturn( $error ? $failure : 0 );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( $target );
		( new Templates() )->sync();
	}

	/**
	 * Exercise both forms of refusal and each native lookup.
	 *
	 * @return array<string,array{string,bool}>
	 */
	public static function refused_updates(): array {
		return array(
			'page type' => array( 'is_shop_page', true ),
			'tool page' => array( 'linker-compare', false ),
		);
	}

	/** A partial insert must be visible to the command's rollback even if a hook throws. */
	public function test_failed_assignment_retains_the_new_template_id(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturn( 507 );
		WP_Mock::userFunction( 'update_post_meta' )->with( 507, 'is_shop_page', '1' )->once()->andThrow( new \RuntimeException( 'hook failed' ) );
		$templates = new Templates();
		try {
			$templates->sync();
			self::fail( 'An assignment hook failure must stop sync.' );
		} catch ( \RuntimeException $error ) {
			self::assertSame( 'hook failed', $error->getMessage() );
			self::assertSame( array( 507 ), $templates->created_ids() );
		}
	}

	/** A native false result can mean unchanged, so only missing metadata is fatal. */
	public function test_missing_native_assignment_cannot_report_success(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturn( 507 );
		WP_Mock::userFunction( 'update_post_meta' )->with( 507, 'is_shop_page', '1' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->with( 507, 'is_shop_page', true )->once()->andReturn( '' );
		$templates = new Templates();
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'is_shop_page' );
		try {
			$templates->sync();
		} finally {
			self::assertSame( array( 507 ), $templates->created_ids() );
		}
	}

	/** An incomplete language pair must be rejected before native writes begin. */
	public function test_missing_second_header_source_stops_before_the_first_insert(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->never();
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Header partial' );
		( new Templates() )->sync( array( Templates::header_partials()[0] ) );
	}

	/** A missing post ID is not a rollback target or a successful creation. */
	public function test_zero_insert_stops_before_setting_metadata(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturn( 0 );
		WP_Mock::userFunction( 'update_post_meta' )->never();
		$templates = new Templates();
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'is_shop_page' );
		try {
			$templates->sync();
		} finally {
			self::assertSame( array(), $templates->created_ids() );
		}
	}
}
