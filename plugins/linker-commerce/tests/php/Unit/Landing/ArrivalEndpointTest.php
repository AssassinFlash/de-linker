<?php
/**
 * Tests the cookieless arrival endpoint.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Landing;

use Linker\Commerce\Landing\ArrivalEndpoint;
use Linker\Commerce\Landing\Schema;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;
use WP_REST_Request;

/** Navigation payload and HTTP response contracts.
 *
 * @covers \Linker\Commerce\Landing\ArrivalEndpoint
 */
final class ArrivalEndpointTest extends TestCase {
	/** A probe cannot smuggle a foreign origin or update a real bucket. */
	public function test_same_origin_probe_and_invalid_dimensions(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		$ep = new ArrivalEndpoint();
		$r  = new WP_REST_Request();
		$r->set_header( 'x-linker-probe', '1' );
		self::assertSame( 403, $ep->record( $r )->get_status() );
		$r->set_header( 'origin', 'http://linker.test' );
		$response = $ep->record( $r );
		self::assertSame( 204, $response->get_status() );
		self::assertNull( $response->get_data() );
		self::assertSame( array( 'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0' ), $response->get_headers() );
		$request = Mockery::mock( WP_REST_Request::class )->makePartial();
		$request->set_header( 'referer', 'http://linker.test/' );
		$request->expects( 'get_json_params' )->andReturn(
			array(
				'surface'    => 'de',
				'click_kind' => 'gclid',
				'gclid'      => 'must-never-be-stored',
			)
		);
		self::assertSame( 422, $ep->record( $request )->get_status() );
	}

	/** The request classifies its user agent in memory; the update only receives enum values. */
	public function test_real_navigation_updates_only_the_js_counter(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		$request = Mockery::mock( WP_REST_Request::class )->makePartial();
		$request->set_header( 'origin', 'http://linker.test' );
		$request->set_header( 'user-agent', 'Googlebot/2.1' );
		$request->expects( 'get_json_params' )->andReturn(
			array(
				'surface'    => 'en',
				'click_kind' => 'wbraid',
			)
		);
		$db         = Mockery::mock( \stdClass::class );
		$db->prefix = 'wp_';
		$db->expects( 'prepare' )->once()->with( Mockery::type( 'string' ), 'wp_linker_lp_daily_stats', 'js_arrivals', Schema::day(), 'en', 'wbraid', 'bot', 'js_arrivals', 'js_arrivals' )->andReturn( 'prepared' );
		$db->expects( 'query' )->with( 'prepared' )->once()->andReturn( 1 );
		$previous        = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = $db;
		try {
			self::assertSame( 204, ( new ArrivalEndpoint() )->record( $request )->get_status() );
		} finally {
			$GLOBALS['wpdb'] = $previous;
		}
	}
}
