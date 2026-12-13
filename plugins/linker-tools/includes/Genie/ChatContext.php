<?php
/**
 * A ten-minute server-side context for an authenticated Genie ticket.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/**
 * The signed generation chooses a single authority. A revoked, missing or
 * damaged row cannot fall back to a transient. No object cache read can
 * revive an erased record or discard a valid one during publication.
 */
final class ChatContext {
	private const PREFIX = 'linker_genie_ctx_';

	/**
	 * An indexed expiry prefix lets the hourly sweep ignore live contexts.
	 *
	 * @param array<string,mixed> $claims Verified chat ticket.
	 */
	private static function name( array $claims ): string {
		return self::PREFIX . sprintf( '%010d', $claims['exp'] ) . '_' . $claims['jti'];
	}

	/**
	 * Bind the sealed bytes to this exact signed ticket and this installation.
	 *
	 * @param string $token Private signed capability, never stored.
	 */
	private static function key( string $token ): string {
		return hash_hmac( 'sha256', 'linker-genie-context-v1|' . $token, wp_salt( 'auth' ), true );
	}

	/**
	 * Insert once. Even the private planning context stays encrypted at rest.
	 *
	 * @param array<string,mixed> $claims Verified chat ticket.
	 * @param string              $token Original capability.
	 * @param array<string,mixed> $context Existing private page and session facts.
	 */
	public static function put( array $claims, string $token, array $context ): bool {
		if ( 1 !== ( $claims['ctx'] ?? null ) || $claims['exp'] <= time() || ! function_exists( 'sodium_crypto_secretbox' ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return false;
		}
		$json = wp_json_encode( $context );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( $json, $nonce, self::key( $token ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One immutable, non-autoloaded row, never put in the object cache.
		return 1 === $wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => self::name( $claims ),
				'option_value' => base64_encode( $nonce . $box ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode binary authenticated ciphertext for a text column.
				'autoload'     => 'off',
			)
		);
	}

	/**
	 * Read only after the signature, audience and expiry have been verified.
	 * A session may have been revoked between reads of the same ticket.
	 *
	 * @phpstan-impure
	 *
	 * @param array<string,mixed> $claims Verified chat ticket.
	 * @param string              $token Original capability.
	 * @return array<string,mixed>|null
	 */
	public static function read( array $claims, string $token ): ?array {
		if ( $claims['exp'] <= time() ) {
			return null;
		}
		if ( ! array_key_exists( 'ctx', $claims ) ) {
			$context = get_transient( 'linker_genie_cap_' . $claims['jti'] );
		} elseif ( 1 === $claims['ctx'] && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A revoked ticket must fail even with a stale object cache.
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::name( $claims ) ) );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the stored binary ciphertext.
			$raw  = is_string( $value ) ? base64_decode( $value, true ) : false;
			$size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			if ( ! is_string( $raw ) || strlen( $raw ) <= $size + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
				return null;
			}
			$json    = sodium_crypto_secretbox_open( substr( $raw, $size ), substr( $raw, 0, $size ), self::key( $token ) );
			$context = is_string( $json ) ? json_decode( $json, true ) : null;
		} else {
			return null;
		}
		if ( ! is_array( $context ) || ! is_string( $context['digest'] ?? null ) || ! hash_equals( $context['digest'], hash( 'sha256', $token ) ) ) {
			return null;
		}
		if ( $claims['uid'] > 0 ) {
			// A new login to the same account cannot revive the issuing session.
			// WP_User_Meta_Session_Tokens also accepts legacy integer expiries.
			$sessions = get_user_meta( $claims['uid'], 'session_tokens', true );
			$verifier = $context['session'] ?? null;
			$session  = is_array( $sessions ) && is_string( $verifier ) && '' !== $verifier ? $sessions[ $verifier ] ?? null : null;
			$expiry   = is_array( $session ) ? $session['expiration'] ?? null : $session;
			if ( ! is_int( $expiry ) || $expiry <= time() ) {
				return null;
			}
		}
		return $context;
	}

	/**
	 * Explicitly revoke one ticket, including a pre-upgrade one.
	 *
	 * @param array<string,mixed> $claims Verified chat ticket.
	 */
	public static function revoke( array $claims ): bool {
		if ( ! array_key_exists( 'ctx', $claims ) ) {
			return delete_transient( 'linker_genie_cap_' . $claims['jti'] );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same authoritative row used for every read.
		return 1 === $claims['ctx'] && 1 === $wpdb->delete( $wpdb->options, array( 'option_name' => self::name( $claims ) ) );
	}

	/** Reclaim only expired ticket rows. Authorization ends at exp even if cron is late. */
	public static function expire(): void {
		global $wpdb;
		$before = self::PREFIX . sprintf( '%010d', time() + 1 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One bounded indexed range of private, non-cached rows.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s AND option_name REGEXP %s ORDER BY option_name LIMIT 10000",
				$wpdb->esc_like( self::PREFIX ) . '%',
				$before,
				'^' . self::PREFIX . '[0-9]{10}_[0-9a-f]{32}$'
			)
		);
	}
}
