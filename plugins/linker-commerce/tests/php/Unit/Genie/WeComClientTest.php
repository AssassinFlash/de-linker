<?php
/**
 * Isolated enterprise notification transport.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Genie;

use Linker\Commerce\Genie\WeComClient;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * No real provider or recipient.
 *
 * @covers \Linker\Commerce\Genie\WeComClient
 */
final class WeComClientTest extends TestCase {
	/** Disabled, incomplete and non-provider destinations cannot make a request. */
	public function test_unconfigured_client_never_makes_a_request(): void {
		WP_Mock::userFunction( 'wp_safe_remote_get', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'wp_safe_remote_post', array( 'times' => 0 ) );
		foreach ( array(
			array(),
			array( 'WEBHOOK_URL' => 'https://invalid.example.test/send' ),
			array(
				'CORP_ID'  => 'demo',
				'AGENT_ID' => '1',
				'SECRET'   => 'fixture',
				'TO_USER'  => '@all',
			),
		) as $config ) {
			$client = new WeComClient( $config );
			$this->assertFalse( $client->configured() );
			$this->assertFalse( $client->send( 'title', 'summary', 'https://admin.example.test' ) );
		}
	}

	/** The application refreshes an expired session exactly once. */
	public function test_app_refreshes_invalid_token_and_limits_utf8_payload(): void {
		$this->wire();
		$client = new WeComClient(
			array(
				'CORP_ID'  => 'demo',
				'AGENT_ID' => '1',
				'SECRET'   => 'fixture',
				'TO_USER'  => 'sales',
			)
		);
		WP_Mock::userFunction(
			'wp_safe_remote_get',
			array(
				'times'  => 2,
				'return' => array(
					'errcode'      => 0,
					'access_token' => 'fake',
					'expires_in'   => 7200,
				),
			)
		);
		$calls = 0;
		WP_Mock::userFunction(
			'wp_safe_remote_post',
			array(
				'times'  => 2,
				'return' => function ( string $url, array $options ) use ( &$calls ): array {
					$this->assertStringStartsWith( 'https://qyapi.weixin.qq.com/cgi-bin/message/send?', $url );
					$this->assertSame( 0, $options['redirection'] );
					$body = json_decode( $options['body'], true );
					$this->assertSame( 'textcard', $body['msgtype'] );
					$this->assertSame( 'sales', $body['touser'] );
					$this->assertSame( 1, $body['enable_duplicate_check'] );
					$this->assertLessThanOrEqual( 128, strlen( $body['textcard']['title'] ) );
					$this->assertLessThanOrEqual( 512, strlen( $body['textcard']['description'] ) );
					$this->assertTrue( mb_check_encoding( $body['textcard']['description'] ) );
					return array( 'errcode' => 1 === ++$calls ? 42001 : 0 );
				},
			)
		);
		$this->assertTrue( $client->send( str_repeat( 'Ü', 120 ), str_repeat( '储能', 180 ), 'https://admin.example.test' ) );
	}

	/** Robot webhooks receive a linked text notification card and no app token. */
	public function test_webhook_uses_a_linked_template_card(): void {
		$this->wire();
		$client = new WeComClient( array( 'WEBHOOK_URL' => 'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=fixture' ) );
		WP_Mock::userFunction( 'wp_safe_remote_get', array( 'times' => 0 ) );
		WP_Mock::userFunction(
			'wp_safe_remote_post',
			array(
				'times'  => 1,
				'return' => function ( string $url, array $options ): array {
					$this->assertStringContainsString( '/webhook/send?', $url );
					$body = json_decode( $options['body'], true );
					$this->assertSame( 'template_card', $body['msgtype'] );
					$this->assertSame( 'text_notice', $body['template_card']['card_type'] );
					$this->assertSame( 'https://admin.example.test', $body['template_card']['card_action']['url'] );
					return array( 'errcode' => 0 );
				},
			)
		);
		$this->assertTrue( $client->send( 'Genie', 'test@example.test', 'https://admin.example.test' ) );
	}

	/** Provider wire format only. */
	private function wire(): void {
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( $value ) => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixture wire.
		WP_Mock::userFunction( 'is_wp_error', array( 'return' => false ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code', array( 'return' => 200 ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_body', array( 'return' => static fn( $value ) => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixture wire.
	}
}
