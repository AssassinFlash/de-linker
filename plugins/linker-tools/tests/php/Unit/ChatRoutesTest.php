<?php
/**
 * Genie v2 REST boundaries.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatCapability;
use Linker\Tools\Genie\ChatOffer;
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
	/**
	 * Localized labels leave the cart identity, SKU and quantity intact.
	 *
	 * @dataProvider draft_labels
	 *
	 * @param string $locale Requested UI language.
	 * @param int    $id Translation ID, or zero if absent.
	 * @param string $status Translation status.
	 * @param string $label Expected display name.
	 */
	public function test_draft_labels_follow_the_surface_language( string $locale, int $id, string $status, string $label ): void {
		$inverter = \Mockery::mock( \WC_Product::class );
		$inverter->allows( 'get_name' )->andReturn( 'Hybrid inverter' );
		$inverter->allows( 'get_sku' )->andReturn( 'INV-10' );
		$twin = \Mockery::mock( \WC_Product::class );
		$twin->allows( 'get_name' )->andReturn( 'Hybrid-Wechselrichter' );
		$twin->allows( 'get_status' )->andReturn( $status );
		WP_Mock::userFunction( 'wc_get_product' )->with( 42 )->andReturn( $inverter );
		WP_Mock::userFunction( 'wc_get_product' )->with( 84 )->andReturn( $twin );
		WP_Mock::userFunction( 'pll_get_post' )->with( 42, 'de' )->andReturn( $id );
		$line     = array(
			'product_id' => 42,
			'quantity'   => 3,
		);
		$expected = $line + array(
			'name' => $label,
			'sku'  => 'INV-10',
		);
		$this->assertSame( array( $expected ), ChatOffer::names( array( $line ), $locale ) );
	}

	/**
	 * Only a published translation may replace the canonical name.
	 *
	 * @return array<string,array{string,int,string,string}>
	 */
	public static function draft_labels(): array {
		return array(
			'canonical'   => array( 'en', 84, 'publish', 'Hybrid inverter' ),
			'translated'  => array( 'de', 84, 'publish', 'Hybrid-Wechselrichter' ),
			'unpublished' => array( 'de', 84, 'draft', 'Hybrid inverter' ),
			'missing'     => array( 'de', 0, '', 'Hybrid inverter' ),
		);
	}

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

	/** A save must have a Woo nonce, an owner and a card reference before any receipt lookup. */
	public function test_solution_permission_precedes_the_saved_reply(): void {
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url ) => parse_url( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://shop.example.test' ) );
		WP_Mock::userFunction( 'wp_verify_nonce', array( 'return' => static fn( string $value, string $action ) => 'woo' === $value && 'wc_store_api' === $action ) );
		WP_Mock::userFunction( 'get_post_type', array( 'return' => Conversations::POST_TYPE ) );
		WP_Mock::userFunction( 'get_post_field', array( 'return' => static fn( string $field, int $id ) => 51 === $id ? 7 : 8 ) );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 7 ) );
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_insert_post', array( 'times' => 0 ) );
		$handlers = array();
		WP_Mock::userFunction(
			'register_rest_route',
			array(
				'return' => static function ( string $rest_namespace, string $path, array $handler ) use ( &$handlers ): bool {
					$handlers[ $rest_namespace . $path ] = $handler;
					return true;
				},
			)
		);
		$routes = new ChatRoutes( new Conversations(), new Thread(), new PageContext(), new UserContext(), 'fixture' );
		WP_Mock::expectFilterAdded( 'rest_pre_serve_request', array( $routes, 'serve_stream' ), 100, 3 );
		$routes->register();
		$solution = $handlers['linker/v1/genie/solution'];
		$offers   = $solution['callback'][0];
		$this->assertInstanceOf( ChatOffer::class, $offers );
		$this->assertSame( 'POST', $solution['methods'] );
		$this->assertSame( array( $offers, 'save' ), $solution['callback'] );
		$this->assertSame( array( $offers, 'permission' ), $solution['permission_callback'] );
		$this->assertSame( $solution['permission_callback'], $handlers['linker/v1/genie/draft']['permission_callback'] );
		$request = new WP_REST_Request( 'POST', '/linker/v1/genie/solution' );
		$request->set_header( 'origin', 'https://shop.example.test' );
		$request->set_param( 'conversation_id', 51 );
		$request->set_param( 'tool_call_id', 'offer' );
		$this->assertInstanceOf( WP_Error::class, $offers->permission( $request ) );
		$request->set_header( 'Nonce', 'woo' );
		$this->assertTrue( $offers->permission( $request ) );
		$request->set_param( 'conversation_id', 52 );
		$this->assertInstanceOf( WP_Error::class, $offers->permission( $request ) );
		$request->set_param( 'conversation_id', 51 );
		$request->set_header( 'origin', 'https://other.example.test' );
		$this->assertInstanceOf( WP_Error::class, $offers->permission( $request ) );
		$request->set_header( 'origin', 'https://shop.example.test' );
		$request->set_param( 'items', array( array( 'product_id' => 5 ) ) );
		$this->assertInstanceOf( WP_Error::class, $offers->permission( $request ) );
		$request->set_param( 'items', null );
		$request->set_param( 'proof', 'client-supplied' );
		$this->assertInstanceOf( WP_Error::class, $offers->permission( $request ) );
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
