<?php
/**
 * Exercise the engineering worker's native REST claim, acknowledgement and retry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products\Publication;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\PreparationJobs;
use Linker\Commerce\Tests\Support\PublicationQueue;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * A worker can only acknowledge what the engine loaded under its active lease.
 *
 * @covers \Linker\Commerce\Products\Publication\PreparationJobs
 * @covers \Linker\Commerce\Products\Publication\Controller
 */
final class EngineeringReceiptTest extends TestCase {
	use PublicationQueue;

	/** Start with the worker's actual claim route and an empty queue. */
	public function setUp(): void {
		parent::setUp();
		$this->start_queue();
	}

	/** Restore the previous database and remove fixture uploads. */
	public function tearDown(): void {
		$this->stop_queue();
		parent::tearDown();
	}

	/**
	 * Match the fields sent by services/engine/ops/sync-feed.py.
	 *
	 * @return array<string,mixed>
	 */
	private function worker_ack(): array {
		WP_Mock::userFunction( 'delete_option' )->with( 'linker_publication_pending' )->andReturn( true );
		WP_Mock::userFunction( 'wp_generate_password' )->andReturn( 'fixture-lease' );
		$response = $this->dispatch(
			'jobs/claim',
			array(
				'consumer'      => 'engineering',
				'worker_id'     => 'engine-worker',
				'lease_seconds' => 300,
			)
		);
		self::assertInstanceOf( \WP_REST_Response::class, $response );
		$job = $response->get_data()['job'];
		self::assertIsArray( $job );
		$product = $job['manifest']['products'][0];
		return array(
			'job_id'            => $job['job_id'],
			'lease_token'       => $job['lease_token'],
			'source_revision'   => $job['source_revision'],
			'loaded_revision'   => $job['manifest']['source_revision'],
			'prepared_products' => array(
				array(
					'product_id'       => $product['product_id'],
					'product_revision' => $product['product_revision'],
				),
			),
			'status'            => 'ready',
		);
	}

	/**
	 * Both an old reader and missing product evidence must leave the live lease retryable.
	 *
	 * @dataProvider invalid_engine_receipts
	 * @param string $defect Invalid part of the worker's readback.
	 */
	public function test_rest_engineering_ack_requires_the_loaded_source_and_explicit_products( string $defect ): void {
		$request = $this->worker_ack();
		$before  = $this->state;
		$invalid = $request;
		if ( 'old' === $defect ) {
			$invalid['loaded_revision'] = hash( 'sha256', 'other loaded source' );
		} elseif ( 'missing' === $defect ) {
			unset( $invalid['prepared_products'] );
		} elseif ( 'null' === $defect ) {
			$invalid['prepared_products'] = null;
		} elseif ( 'duplicate' === $defect ) {
			$invalid['prepared_products'][] = $request['prepared_products'][0];
		} elseif ( 'stale-product' === $defect ) {
			$invalid['prepared_products'][0]['product_revision'] = hash( 'sha256', 'withdrawn model revision' );
		}
		$rejected = $this->dispatch( 'jobs/ack', $invalid );
		self::assertInstanceOf( \WP_Error::class, $rejected );
		self::assertSame( 'invalid_job_ack', $rejected->get_error_code() );
		self::assertSame( 400, $rejected->get_error_data()['status'] );
		self::assertSame( $before, $this->state );
		self::assertFalse( Publication::manifest()['products'][0]['ready']['engineering'] );
		$retry = $this->dispatch( 'jobs/ack', $request );
		self::assertInstanceOf( \WP_REST_Response::class, $retry );
		self::assertSame(
			array(
				'accepted' => true,
				'complete' => true,
			),
			$retry->get_data()
		);
		self::assertTrue( Publication::manifest()['products'][0]['ready']['engineering'] );
	}

	/**
	 * Malformed acknowledgements from a worker holding the right lease.
	 *
	 * @return list<array{string}>
	 */
	public static function invalid_engine_receipts(): array {
		return array( array( 'old' ), array( 'missing' ), array( 'null' ), array( 'duplicate' ), array( 'stale-product' ) );
	}

	/** An inconsistent previous readback cannot displace a valid lease already under way. */
	public function test_reconciliation_keeps_a_live_lease_but_clears_stale_evidence(): void {
		$request                                       = $this->worker_ack();
		$this->state['engineering']['loaded_revision'] = hash( 'sha256', 'obsolete feed' );
		$this->state['engineering']['loaded_products'] = array( 12 => $request['prepared_products'][0]['product_revision'] );
		self::assertFalse( Publication::manifest()['products'][0]['ready']['engineering'] );
		( new PreparationJobs() )->reconcile();
		self::assertSame( 'preparing', $this->state['engineering']['status'] );
		self::assertSame( $request['lease_token'], $this->state['engineering']['lease_token'] );
		self::assertSame( array(), $this->state['engineering']['loaded_products'] );
		$result = $this->dispatch( 'jobs/ack', $request );
		self::assertInstanceOf( \WP_REST_Response::class, $result );
		self::assertTrue( $result->get_data()['complete'] );
	}

	/** Explicit empty coverage is valid partial evidence. A failed worker reports no readback. */
	public function test_empty_and_failed_engine_reports_remain_retryable(): void {
		foreach ( array( 'ready', 'failed' ) as $status ) {
			$request           = $this->worker_ack();
			$request['status'] = $status;
			if ( 'ready' === $status ) {
				$request['prepared_products'] = array();
			} else {
				$request['loaded_revision'] = '';
				unset( $request['prepared_products'] );
			}
			$result = $this->dispatch( 'jobs/ack', $request );
			self::assertInstanceOf( \WP_REST_Response::class, $result );
			self::assertSame(
				array(
					'accepted' => true,
					'complete' => false,
				),
				$result->get_data()
			);
			self::assertSame( 'ready' === $status ? 'pending' : 'failed', $this->state['engineering']['status'] );
			self::assertFalse( Publication::manifest()['products'][0]['ready']['engineering'] );
		}
	}

	/** A blocked ACK is retryable under the original lease, not a stale claim. */
	public function test_busy_ack_is_retryable_without_losing_the_lease(): void {
		$GLOBALS['wpdb']->shouldReceive( 'get_var' )->times( 5 )->andReturn( '1', '1', '0', '1', '1' );
		$request = $this->worker_ack();
		$before  = $this->state;
		$result  = $this->dispatch( 'jobs/ack', $request );
		self::assertInstanceOf( \WP_Error::class, $result );
		self::assertSame( 'publication_busy', $result->get_error_code() );
		self::assertSame( 503, $result->get_error_data()['status'] );
		self::assertSame( $before, $this->state );
		$retry = $this->dispatch( 'jobs/ack', $request );
		self::assertInstanceOf( \WP_REST_Response::class, $retry );
		self::assertTrue( $retry->get_data()['complete'] );
	}
}
