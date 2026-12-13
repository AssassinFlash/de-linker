<?php
/**
 * Short-lived Genie stream capabilities.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** The browser may present this ticket to chat, never to an account ability. */
final class ChatCapability {
	public const TTL    = 600;
	public const HEADER = 'X-Linker-Chat-Cap';

	/**
	 * The signing key is independent of the private callback credential.
	 *
	 * @param string $key Shared only between WordPress and Genie.
	 */
	public function __construct( private readonly string $key ) {}

	/**
	 * Issue a ten-minute ticket. Page facts and account credentials stay on the server.
	 *
	 * @param int    $conversation Owned post.
	 * @param int    $user Current account or zero.
	 * @param bool   $prices Current Woo price permission.
	 * @param string $locale Customer language.
	 * @param string $subject Existing resource identity hash.
	 * @param int    $now Unix time.
	 */
	public function issue( int $conversation, int $user, bool $prices, string $locale, string $subject, int $now ): string {
		if ( strlen( $this->key ) < 32 ) {
			return '';
		}
		$claims = array(
			'conv_id'     => $conversation,
			'uid'         => $user,
			'sees_prices' => $prices,
			'locale'      => $locale,
			'subject'     => $subject,
			'scope'       => 'genie:chat',
			'ctx'         => 1,
			'iat'         => $now,
			'exp'         => $now + self::TTL,
			'jti'         => bin2hex( random_bytes( 16 ) ),
		);
		$body   = self::encode( (string) wp_json_encode( $claims ) );
		return $body . '.' . $this->signature( $body );
	}

	/**
	 * Verify the signature before decoding any claims.
	 *
	 * @param string $token Received credential.
	 * @param int    $now Unix time.
	 * @param bool   $allow_probe Only the read-only stream entry accepts a synthetic probe.
	 * @return array<string,mixed>|null
	 */
	public function verify( string $token, int $now, bool $allow_probe = false ): ?array {
		if ( strlen( $this->key ) < 32 || 1 !== preg_match( '/\A([\w-]{1,1024})\.([\w-]{43})\z/', $token, $match ) || ! hash_equals( $this->signature( $match[1] ), $match[2] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Authenticated JSON, never executable.
		$decoded = base64_decode( strtr( $match[1], '-_', '+/' ), true );
		$data    = false === $decoded ? null : json_decode( $decoded, true );
		$probe   = $allow_probe && 'genie:probe' === ( $data['scope'] ?? '' );
		if ( ! is_array( $data ) || ( ! $probe && 'genie:chat' !== ( $data['scope'] ?? '' ) )
			|| ( array_key_exists( 'ctx', $data ) && ( $probe || 1 !== $data['ctx'] ) )
			|| ! is_int( $data['conv_id'] ?? null ) || ( ! $probe && $data['conv_id'] < 1 )
			|| ! is_int( $data['uid'] ?? null ) || $data['uid'] < 0
			|| ! is_bool( $data['sees_prices'] ?? null ) || ( 0 === $data['uid'] && $data['sees_prices'] )
			|| ! in_array( $data['locale'] ?? '', array( 'en', 'de' ), true )
			|| ! is_string( $data['subject'] ?? null ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $data['subject'] )
			|| ! is_string( $data['jti'] ?? null ) || ! preg_match( '/\A[a-f0-9]{32}\z/', $data['jti'] )
			|| ! is_int( $data['iat'] ?? null ) || ! is_int( $data['exp'] ?? null )
			|| $data['iat'] > $now || $data['exp'] <= $now || ( $probe ? 45 : self::TTL ) !== $data['exp'] - $data['iat']
			|| ( $probe && ( 0 !== $data['conv_id'] || 0 !== $data['uid'] || 'en' !== $data['locale'] ) ) ) {
			return null;
		}
		return $data;
	}

	/** Authenticate the transmitted representation.
	 *
	 * @param string $body First segment as transmitted.
	 */
	private function signature( string $body ): string {
		return self::encode( hash_hmac( 'sha256', $body, $this->key, true ) );
	}

	/** Encode without padding.
	 *
	 * @param string $value Binary or JSON segment.
	 */
	private static function encode( string $value ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe HMAC wire format.
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}
}
