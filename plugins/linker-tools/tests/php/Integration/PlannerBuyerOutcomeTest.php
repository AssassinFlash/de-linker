<?php
/**
 * Operational selection signals across cache eviction.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Integration;

use Linker\Tools\Planner\BuyerOutcome;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/** A stopped selection must remain visible to a later read-only collection. */
final class PlannerBuyerOutcomeTest extends TestCase {

	/** Lose just the cache entry used in the test. Other planner records stay untouched. */
	public function test_failed_read_survives_eviction_without_persisting_trace_or_replaying_expired_state(): void {
		$key = 'linker_planner_event_products_failed';
		self::assertFalse( get_option( $key ) );
		self::assertFalse( get_transient( $key ) );
		$event   = array(
			'stage'   => 'products',
			'outcome' => 'failed',
			'reason'  => 'gateway',
			'trace'   => '0123456789abcdef',
		);
		$request = new WP_REST_Request( 'POST' );
		$request->set_body( (string) wp_json_encode( array( 'events' => array( $event ) ) ) );
		try {
			self::assertInstanceOf( WP_REST_Response::class, BuyerOutcome::record( $request ) );
			$before = BuyerOutcome::recent()['products']['failed'];
			self::assertSame( substr( hash( 'sha256', $event['trace'] ), 0, 16 ), $before['trace'] );
			delete_transient( $key );
			wp_cache_delete( $key, 'options' );
			$expected = array(
				'at'     => $before['at'],
				'reason' => 'gateway',
			);
			self::assertSame( $expected, BuyerOutcome::recent()['products']['failed'] ?? null );
			self::assertSame( wp_json_encode( $expected ), get_option( $key ) );
			self::assertArrayNotHasKey( $key, wp_load_alloptions() );
			// A late cache write for an older failure cannot replace the newer reason.
			++$expected['at'];
			$expected['reason'] = 'timeout';
			update_option( $key, wp_json_encode( $expected ), false );
			set_transient( $key, $before, DAY_IN_SECONDS );
			self::assertSame( $expected, BuyerOutcome::recent()['products']['failed'] );

		} finally {
			delete_option( $key );
			delete_transient( $key );
		}
	}

	/** The fixed-size slots must not replay a previous day's observation. */
	public function test_expired_reading_is_ignored(): void {
		$key = 'linker_planner_event_products_failed';
		self::assertFalse( get_option( $key ) );
		self::assertFalse( get_transient( $key ) );
		$expired = array(
			'at'     => ( time() - DAY_IN_SECONDS - 1 ) * 1000000,
			'reason' => 'network',
		);
		try {
			self::assertTrue( update_option( $key, wp_json_encode( $expired ), false ) );
			self::assertNull( BuyerOutcome::recent()['products']['failed'] ?? null );
		} finally {
			delete_option( $key );
		}
	}

	/** Never acknowledge a diagnostic that only made it to cache. */
	public function test_failure_to_persist_an_observation_is_reported(): void {
		$key = 'linker_planner_event_inputs_failed';
		self::assertFalse( get_option( $key ) );
		self::assertFalse( get_transient( $key ) );
		$request = new WP_REST_Request( 'POST' );
		$request->set_body( '{"events":[{"stage":"inputs","outcome":"failed","reason":"timeout","trace":"0123456789abcdef"}]}' );
		$reject = static fn( string $sql ): string => str_contains( $sql, 'INSERT INTO' ) && str_contains( $sql, $key ) ? '' : $sql;
		add_filter( 'query', $reject );
		try {
			$response = BuyerOutcome::record( $request );
			self::assertInstanceOf( \WP_Error::class, $response );
			self::assertSame( 503, $response->get_error_data()['status'] );
			self::assertFalse( get_transient( $key ) );
		} finally {
			remove_filter( 'query', $reject );
			delete_option( $key );
			delete_transient( $key );
		}
	}

	/** An earlier request can resume after a newer failure has been recorded. */
	public function test_older_writer_cannot_hide_the_last_failure_after_eviction(): void {
		$key = 'linker_planner_event_products_failed';
		self::assertFalse( get_option( $key ) );
		self::assertFalse( get_transient( $key ) );
		$newer   = array(
			'at'     => ( time() + 10 ) * 1000000,
			'reason' => 'gateway',
		);
		$request = new WP_REST_Request( 'POST' );
		$request->set_body( '{"events":[{"stage":"products","outcome":"failed","reason":"timeout","trace":"0123456789abcdef"}]}' );
		try {
			self::assertTrue( update_option( $key, wp_json_encode( $newer ), false ) );
			self::assertInstanceOf( WP_REST_Response::class, BuyerOutcome::record( $request ) );
			delete_transient( $key );
			wp_cache_delete( $key, 'options' );
			self::assertSame( $newer, BuyerOutcome::recent()['products']['failed'] );
		} finally {
			delete_option( $key );
			delete_transient( $key );
		}
	}
}
