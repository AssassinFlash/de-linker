<?php
/**
 * Protect private draft reads on cached pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\DraftCountEndpoint;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WP_Mock;

/**
 * Quantity and privacy on a cached header.
 *
 * @covers \Linker\Commerce\Presentation\DraftCountEndpoint
 */
final class DraftCountEndpointTest extends TestCase {
	/** A foreign origin cannot read a draft even with a local referer. */
	public function test_private_even_when_refused(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		$request = new \WP_REST_Request();
		$request->set_header( 'Origin', 'https://elsewhere.test' );
		$request->set_header( 'Referer', 'http://linker.test/de/' );
		$result = DraftCountEndpoint::response( $request );
		$this->assertSame( 403, $result->get_status() );
		$this->assertSame( array( 'items_count' => null ), $result->get_data() );
		$this->assertSame( 'private, no-store, max-age=0', $result->get_headers()['Cache-Control'] );
		$this->assertSame( 'no-cache', $result->get_headers()['X-LiteSpeed-Cache-Control'] );
		$this->assertSame( 'Origin, Cookie', $result->get_headers()['Vary'] );
	}

	/**
	 * Only a complete cart has a known quantity. Woo's cookie reader may be used without init().
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_existing_guest_total_counts_units_and_distinguishes_invalid_data(): void {
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'wp_validate_auth_cookie' )->andReturn( false );
		WP_Mock::passthruFunction( 'maybe_unserialize' );
		$request = new \WP_REST_Request();
		$request->set_header( 'Referer', 'http://linker.test/de/' );
		$id = 't_' . str_repeat( 'a', 30 );
		Mockery::mock( 'overload:WC_Session_Handler' )->expects( 'get_session_cookie' )->andReturn( array( $id, (string) ( time() + 60 ), '0', 'verified' ) );
		$db              = Mockery::mock( \wpdb::class );
		$GLOBALS['wpdb'] = $db;
		$db->expects( 'prepare' )->times( 4 )->with( Mockery::pattern( '/^SELECT .*session_expiry > %d/' ), 'wp_woocommerce_sessions', $id, Mockery::type( 'int' ) )->andReturn( 'count' );
		$db->expects( 'get_var' )->times( 4 )->with( 'count' )->andReturn(
			array( 'cart' => array( array( 'quantity' => 2 ), array( 'quantity' => '3' ) ) ),
			array( 'cart' => array() ),
			array( 'cart' => array( array( 'quantity' => 2 ), array() ) ),
			null
		);
		foreach ( array( 5, 0, null, null ) as $expected ) {
			$this->assertSame( array( 'items_count' => $expected ), DraftCountEndpoint::response( $request )->get_data() );
		}
	}
}
