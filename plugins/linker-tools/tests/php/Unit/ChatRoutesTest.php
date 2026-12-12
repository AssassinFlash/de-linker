<?php
/**
 * Genie v2 REST boundaries.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatCapability;
use Linker\Tools\Genie\ChatRoutes;
use Linker\Tools\Genie\ChatHandoff;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\PageContext;
use Linker\Tools\Genie\Proxy;
use Linker\Tools\Genie\Thread;
use Linker\Tools\Genie\UserContext;
use WP_Error;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_REST_Request;

require_once dirname( __DIR__, 4 ) . '/linker-commerce/vendor/autoload.php';

/** Stream credential boundary.
 *
 * @covers \Linker\Tools\Genie\ChatRoutes
 */
final class ChatRoutesTest extends TestCase {
	/** The public ticket alone can never read a private context or write a turn. */
	public function test_callbacks_require_service_and_capability_before_reading_any_thread(): void {
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native wire fixture.
		WP_Mock::userFunction( 'get_transient', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'get_post', array( 'times' => 0 ) );
		$signer = new ChatCapability( str_repeat( 'a', 32 ) );
		$routes = new ChatRoutes( new Conversations(), new Thread(), new PageContext(), new UserContext(), 'private', $signer );
		$req    = new WP_REST_Request( 'POST' );
		$req->set_header( ChatCapability::HEADER, $signer->issue( 2, 0, false, 'en', str_repeat( 'b', 64 ), time() ) );
		$this->assertInstanceOf( WP_Error::class, $routes->context( $req ) );
		$this->assertInstanceOf( WP_Error::class, $routes->commit( $req ) );
		$req->set_header( Proxy::TOKEN_HEADER, 'private' );
		$req->set_header( ChatCapability::HEADER, 'invalid' );
		$this->assertInstanceOf( WP_Error::class, $routes->context( $req ) );
		$this->assertInstanceOf( WP_Error::class, $routes->commit( $req ) );
	}

	/** No guest credential or cookie is created from a cross-site origin. */
	public function test_foreign_origin_is_rejected(): void {
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url ) => parse_url( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://shop.example.test' ) );
		WP_Mock::userFunction( 'wp_insert_post', array( 'times' => 0 ) );
		$routes  = new ChatRoutes( new Conversations(), new Thread(), new PageContext(), new UserContext(), 'private' );
		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'origin', 'https://other.example.test' );
		$response = $routes->session( $request );
		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 403, $response->get_error_data()['status'] );
	}

	/** Ten failures in one minute block the next guess before any post lookup. */
	public function test_handoff_limits_failures_on_the_connection_address(): void {
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'local-salt' ) );
		WP_Mock::userFunction( 'get_post', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'get_post_meta', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url ) => parse_url( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://shop.example.test' ) );
		$bucket = array( time() - 80 );
		WP_Mock::userFunction(
			'get_transient',
			array(
				'return' => static function () use ( &$bucket ) {
					return $bucket;
				},
			)
		);
		WP_Mock::userFunction(
			'set_transient',
			array(
				'return' => function ( string $key, array $values ) use ( &$bucket ): bool {
					$this->assertStringNotContainsString( '192.0.2.', $key );
					$this->assertStringContainsString( hash_hmac( 'sha256', '192.0.2.7', 'local-salt' ), $key );
					$bucket = $values;
					return true;
				},
			)
		);
		$original               = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
		try {
			$handler = new ChatHandoff( new Conversations(), new Thread(), new PageContext(), new ChatCapability( str_repeat( 'a', 32 ) ) );
			$request = new WP_REST_Request( 'POST' );
			$request->set_header( 'origin', 'https://shop.example.test' );
			for ( $i = 0; $i <= 10; ++$i ) {
				$request->set_header( 'X-Forwarded-For', '192.0.2.' . $i );
				$result = $handler->send( $request );
				$this->assertInstanceOf( WP_Error::class, $result );
				$this->assertSame( $i < 10 ? 403 : 429, $result->get_error_data()['status'] );
			}
		} finally {
			$_SERVER = $original;
		}
	}
}
