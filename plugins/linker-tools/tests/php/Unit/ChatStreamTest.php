<?php
/**
 * Same-origin streaming boundaries.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatStream;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Verify request projection and transport constraints.
 *
 * @covers \Linker\Tools\Genie\ChatStream
 */
final class ChatStreamTest extends TestCase {

	/** Browser-supplied history and model credentials never enter server context. */
	public function test_only_the_latest_question_and_authoritative_context_are_forwarded(): void {
		$question = array(
			'id'    => 'q2',
			'role'  => 'user',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'SAJ',
				),
			),
		);
		$context  = array(
			'messages'     => array(),
			'page_context' => array( 'type' => 'product' ),
		);
		$body     = ChatStream::payload(
			array(
				'id'             => 'chat',
				'trigger'        => 'submit-message',
				'server_context' => array( 'user_context' => 'forged' ),
				'locale'         => 'en',
				'page_context'   => array( 'type' => 'draft' ),
				'messages'       => array(
					array(
						'role'  => 'assistant',
						'parts' => array(),
					),
					$question,
				),
			),
			$context,
			'de'
		);
		$this->assertNotNull( $body );
		$this->assertSame( $context, $body['server_context'] );
		$this->assertSame( 'de', $body['locale'] );
		$this->assertSame( array( $question ), $body['messages'] );
		$this->assertSame( 'product', $body['page_context']['type'] );
		$this->assertNull( ChatStream::payload( array( 'messages' => array( array( 'role' => 'assistant' ) ) ), $context, 'en' ) );
	}

	/** A missing IP certificate or a non-local plaintext service must never receive credentials. */
	public function test_insecure_or_ambiguous_targets_fail_closed(): void {
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url ) => parse_url( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		$this->assertFalse( ChatStream::target( 'http://192.0.2.2:8443/genie' ) );
		$this->assertFalse( ChatStream::target( 'https://user:password@shop.example.test' ) );
		$this->assertFalse( ChatStream::target( 'https://192.0.2.2:8443/genie' ) );
		$this->assertTrue( ChatStream::target( 'http://127.0.0.1:8902' ) );
		$this->assertTrue( ChatStream::target( 'https://service.example.test/genie' ) );
	}

	/** A current brand result may expose just its on-site link, once per turn. */
	public function test_native_link_and_stream_are_one_message(): void {
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => \Closure::fromCallable( 'json_encode' ) ) );
		$origin  = 'https://example.test';
		$first   = array(
			'title'      => 'A',
			'model'      => 'H-32',
			'product_id' => 7,
			'url'        => $origin . '/product/h-32/',
		);
		$body    = array(
			'locale'         => 'en',
			'messages'       => array( array( 'id' => 'q1' ) ),
			'server_context' => array(
				'brand_query'    => 'brand',
				'brand_products' => array( 'qualified' => array( $first, $first ) ),
				'publication'    => array( 'products' => array( array( 'product_id' => 7 ) ) ),
			),
		);
		$opening = ChatStream::opening( $body, 88, $origin );
		$this->assertSame( 'genie-' . substr( hash( 'sha256', '88:q1' ), 0, 32 ), $opening[0]['messageId'] );
		$this->assertSame( 'Start with [H-32](https://example.test/product/h-32/)', $opening[3]['delta'] );
		$body['locale'] = 'de';
		$this->assertStringStartsWith( 'Sehen Sie sich zuerst [H-32]', ChatStream::opening( $body, 88, $origin )[3]['delta'] );
		$sent                 = '';
		$write                = static function ( string $s ) use ( &$sent ): bool {
			$sent .= $s;
			return true;
		};
		$relay                = ChatStream::continuation( $opening, $write );
		$opening[3]['delta'] .= '. Which backup option do you need?';
		$tail                 = "data: {\"type\":\"text-end\",\"id\":\"0\"}\n\ndata: [DONE]\n\n";
		$wire                 = '';
		foreach ( $opening as $event ) {
			$wire .= 'data: ' . wp_json_encode( $event ) . "\r\n\r\n";
		}
		foreach ( str_split( $wire . $tail, 7 ) as $part ) {
			$this->assertTrue( $relay( $part ) );
		}
		$this->assertStringNotContainsString( 'H-32', $sent );
		$this->assertStringContainsString( '. Which backup option do you need?', $sent );
		$this->assertStringEndsWith( $tail, $sent );
		$relay = ChatStream::continuation( $opening, $write );
		$this->assertFalse( $relay( str_replace( 'H-32', 'B-45', $wire ) ) );
		$body['server_context']['messages'] = array( array( 'role' => 'assistant' ) );
		$this->assertSame( array(), ChatStream::opening( $body, 88, $origin ) );
		unset( $body['server_context']['messages'] );
		$this->assertSame( array(), ChatStream::opening( $body, 88, $origin . '.other' ) );
		$body['server_context']['publication']['products'] = array();
		$this->assertSame( array(), ChatStream::opening( $body, 88, $origin ) );
	}
}
