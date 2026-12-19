<?php
/**
 * Characterization tests for the authenticated Genie transport seam.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\GenieTransport;
use Linker\Tools\Genie\ServiceEndpoint;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * The transport owns only URL, headers and upstream response projection.
 *
 * @covers \Linker\Tools\Genie\GenieTransport
 */
final class GenieTransportTest extends TestCase {

	/** Keep WordPress's global error predicate explicit in the unit fixture. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing( static fn ( $value ): bool => $value instanceof \WP_Error );
	}

	/** The configured URL is trimmed and the token is required before dispatch. */
	public function test_base_is_trimmed_and_closes_without_a_token(): void {
		WP_Mock::userFunction( 'get_option' )->with( ServiceEndpoint::OPTION, '' )->andReturn( 'https://genie.test///' );
		$transport = new GenieTransport( 'unit-token' );
		$this->assertSame( 'https://genie.test', $transport->base() );

		$closed = new GenieTransport( '' );
		$this->assertSame( '', $closed->base() );
	}

	/** Stream and status calls preserve the same token-only callable contract used by Proxy. */
	public function test_fetch_double_receives_the_transport_header_for_both_call_shapes(): void {
		$calls     = array();
		$fetch     = static function ( string $url, array $body, array $headers ) use ( &$calls ): string {
			$calls[] = array( $url, $body, $headers );
			return 'event: done\ndata: {}\n\n';
		};
		$transport = new GenieTransport( 'unit-token', $fetch );

		$this->assertSame( 'event: done\ndata: {}\n\n', $transport->post( 'https://genie.test/assistant/turn', array( 'conversation_id' => '51' ) ) );
		$this->assertSame( 200, $transport->post_status( 'https://genie.test/turn/51/vote', array( 'vote' => 1 ) ) );
		$this->assertSame(
			array(
				array( 'https://genie.test/assistant/turn', array( 'conversation_id' => '51' ), array( ServiceEndpoint::TOKEN_HEADER => 'unit-token' ) ),
				array( 'https://genie.test/turn/51/vote', array( 'vote' => 1 ), array( ServiceEndpoint::TOKEN_HEADER => 'unit-token' ) ),
			),
			$calls
		);
	}
}
