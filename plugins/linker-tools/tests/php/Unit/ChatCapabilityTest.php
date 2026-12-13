<?php
/**
 * Browser capabilities for direct Genie chat.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatCapability;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/** Stream credential boundary.
 *
 * @covers \Linker\Tools\Genie\ChatCapability
 */
final class ChatCapabilityTest extends TestCase {

	/** A credential is scoped to one authority, user and conversation for ten minutes. */
	public function test_private_claims_cannot_be_modified_or_reused_after_expiry(): void {
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native wire fixture.
		$signer = new ChatCapability( str_repeat( 'x', 32 ) );
		$token  = $signer->issue( 12, 3, true, 'de', str_repeat( 'a', 64 ), 100 );
		$claims = $signer->verify( $token, 699 );
		$this->assertNotNull( $claims );
		$this->assertSame( 12, $claims['conv_id'] );
		$this->assertSame( 3, $claims['uid'] );
		$this->assertTrue( $claims['sees_prices'] );
		$this->assertSame( 'de', $claims['locale'] );
		$this->assertSame( 'genie:chat', $claims['scope'] );
		$this->assertSame( 700, $claims['exp'] );
		$this->assertMatchesRegularExpression( '/^[\w-]+\.[\w-]{43}$/', $token );
		$this->assertNull( $signer->verify( $token, 700 ) );
		$this->assertNull( $signer->verify( $token, 99 ) );
		$this->assertNull( $signer->verify( 'A' . substr( $token, 1 ), 100 ) );
		$this->assertNull( ( new ChatCapability( '' ) )->verify( $token, 100 ) );
		$this->assertSame( '', ( new ChatCapability( '' ) )->issue( 12, 3, true, 'de', str_repeat( 'a', 64 ), 100 ) );
	}

	/** A probe cannot obtain a private context or use a normal ticket's lifetime. */
	public function test_synthetic_guest_ticket_is_read_only(): void {
		$key    = str_repeat( 'z', 32 );
		$signer = new ChatCapability( $key );
		$claims = array(
			'scope'       => 'genie:probe',
			'uid'         => 0,
			'conv_id'     => 0,
			'iat'         => 100,
			'exp'         => 145,
			'locale'      => 'en',
			'sees_prices' => false,
			'jti'         => str_repeat( 'b', 32 ),
			'subject'     => str_repeat( 'c', 64 ),
		);
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Independent service wire fixture.
		$encode = static fn( string $value ): string => rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
		$sign   = static function ( array $ticket ) use ( $encode, $key ): string {
			$body = $encode( (string) json_encode( $ticket ) );
			return $body . '.' . $encode( hash_hmac( 'sha256', $body, $key, true ) );
		};
		// phpcs:enable
		$legacy = array(
			'scope'   => 'genie:chat',
			'conv_id' => 42,
			'exp'     => 700,
		) + $claims;
		$this->assertSame( $legacy, $signer->verify( $sign( $legacy ), 104 ) );
		foreach ( array( null, true, 0, '1', 2 ) as $invalid ) {
			$this->assertNull( $signer->verify( $sign( array( 'ctx' => $invalid ) + $legacy ), 104 ) );
		}
		$this->assertSame( $claims, $signer->verify( $sign( $claims ), 104, true ) );
		$this->assertNull( $signer->verify( $sign( $claims ), 104 ) );
		$this->assertNull( $signer->verify( $sign( $claims ), 145, true ) );
		foreach ( array(
			'uid'         => 3,
			'ctx'         => 1,
			'conv_id'     => 7,
			'sees_prices' => true,
			'exp'         => 700,
			'locale'      => 'de',
		) as $name => $bad ) {
			$this->assertNull( $signer->verify( $sign( array( $name => $bad ) + $claims ), 104, true ) );
		}
	}
}
