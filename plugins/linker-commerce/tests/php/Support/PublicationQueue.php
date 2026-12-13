<?php
/**
 * One product, the shared preparation option and the native worker dispatcher.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Support;

use Linker\Commerce\Products\Publication\Controller;
use Linker\Commerce\Products\Publication\PreparationJobs;
use Mockery;
use WP_Mock;

/** Exercise the queue and both consumers under a connection-owned lock. */
trait PublicationQueue {
	use CurrentFaqProduct;

	/**
	 * Current native queue fixture.
	 *
	 * @var array<string,mixed>
	 */
	private array $state = array();

	/**
	 * Previous global database object, restored after each case.
	 *
	 * @var mixed
	 */
	private mixed $previous_database;

	/** A current published product and a connection-owned queue lock. */
	private function start_queue(): void {
		$this->current_faq_product( 12, array() );
		$this->previous_database = $GLOBALS['wpdb'] ?? null;
		$database                = Mockery::mock( \wpdb::class );
		$database->prefix        = 'wp_';
		$database->shouldReceive( 'prepare' )->andReturn( 'fixture lock' );
		$database->shouldReceive( 'get_var' )->andReturn( '1' )->byDefault();
		$GLOBALS['wpdb'] = $database;
		WP_Mock::userFunction( 'sanitize_text_field' )->andReturnUsing( static fn ( string $value ): string => $value );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing( fn ( string $key ): array => PreparationJobs::OPTION === $key ? $this->state : array() );
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			function ( string $key, mixed $value ): bool {
				if ( PreparationJobs::OPTION === $key ) {
					$this->state = $value;
				}
				return true;
			}
		)->byDefault();
	}

	/** Keep queue and upload fixture effects local to this case. */
	private function stop_queue(): void {
		$GLOBALS['wpdb'] = $this->previous_database;
		$this->remove_managed_documents();
	}

	/**
	 * Run the real REST dispatcher without creating a WordPress instance.
	 *
	 * @param string              $path Registered action.
	 * @param array<string,mixed> $body Decoded request.
	 */
	private function dispatch( string $path, array $body ): \WP_REST_Response|\WP_Error {
		WP_Mock::userFunction( 'nocache_headers' );
		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing( static fn ( mixed $value ): bool => $value instanceof \WP_Error );
		$request = Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_body' )->andReturn( (string) json_encode( $body ) );
		$request->shouldReceive( 'get_json_params' )->andReturn( $body );
		return ( new Controller() )->dispatch( $path, $request );
	}
}
