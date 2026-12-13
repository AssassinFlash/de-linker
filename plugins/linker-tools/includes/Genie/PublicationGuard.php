<?php
/**
 * Current Woo permission at Genie's proxy and receipt boundaries.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Products\Publication;
use Linker\Tools\Protection\EnginePublication;
use WP_Error;
use WP_REST_Response;

/** History remains a snapshot; a replayed turn is a new current read. */
class PublicationGuard {
	/** Current Woo account price permission for the service input and any later release. */
	public static function sees_prices(): bool {
		/**
		 * Whether the visitor sees prices: linker-commerce answers with its
		 * one price rule (CommerceState::visitor_sees_prices, #242); without
		 * it the default stands and nobody is a partner.
		 *
		 * @since 0.1.0
		 *
		 * @param bool $sees False unless the price rule says otherwise.
		 */
		return true === apply_filters( 'linker_commerce_visitor_sees_prices', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- linker-commerce's filter, read here; not this plugin's own hook.
	}

	/** Current Woo permission also applies to a stored card read on a different day.
	 *
	 * @param string $stream Historical reply, unsigned.
	 */
	public static function history_prices( string $stream ): string {
		if ( ! str_contains( $stream, '"prices"' ) || self::sees_prices() ) {
			return $stream;
		}
		$events = explode( "\n\n", $stream );
		foreach ( $events as $index => $event ) {
			if ( ! str_starts_with( $event, "event: block\ndata: " ) ) {
				continue;
			}
			$block = json_decode( substr( $event, strlen( "event: block\ndata: " ) ), true );
			if ( 'cards' === ( $block['type'] ?? '' ) && is_array( $block['prices'] ?? null ) ) {
				// Non-price notices (login, pending, unpriced…) stay with their cards.
				$notices = array_values( array_filter( $block['prices'], static fn( $line ) => ! empty( $line['reason'] ) ) );
				if ( $notices !== $block['prices'] ) {
					$block['prices']  = $notices;
					$events[ $index ] = "event: block\ndata: " . wp_json_encode( $block );
				}
			}
		}
		return implode( "\n\n", $events );
	}

	/**
	 * Real current source readers or explicit fixture transports.
	 *
	 * @param callable():array<string,mixed>|null                    $read Current manifest.
	 * @param callable(array<string,mixed>):array<string,mixed>|null $check Fresh validation.
	 */
	public function __construct( private $read = null, private $check = null ) {}

	/**
	 * Recheck immediately before committing or reusing the current turn.
	 *
	 * @param array<string,mixed> $dependencies Server's original dependency set.
	 * @return true|WP_Error
	 */
	public function validate( array $dependencies ): true|WP_Error {
		if ( ! class_exists( Publication::class ) ) {
			return PublicationDependencies::refused( 503 );
		}
		try {
			$result = is_callable( $this->check ) ? ( $this->check )( $dependencies ) : Publication::validate( $dependencies );
		} catch ( \RuntimeException $error ) {
			return PublicationDependencies::refused( 503 );
		}
		if ( true !== ( $result['valid'] ?? false ) ) {
			return PublicationDependencies::refused();
		}
		return true;
	}

	/**
	 * Validate and present against the same fresh authority after the conversation commit.
	 *
	 * @param string              $stream Normalized server stream without private readings.
	 * @param array<string,mixed> $dependencies Original full dependency set.
	 * @param string              $locale Turn language.
	 */
	public function release( string $stream, array $dependencies, string $locale ): string|WP_Error {
		try {
			$manifest = is_callable( $this->read ) ? ( $this->read )() : Publication::catalog();
		} catch ( \RuntimeException $error ) {
			return PublicationDependencies::refused( 503 );
		}
		$released = ( new DraftProof() )->stream( $stream, $dependencies, $manifest, $locale );
		return is_string( $released ) ? self::history_prices( $released ) : $released;
	}

	/**
	 * Keep permission as server-only receipt metadata.
	 *
	 * @param WP_REST_Response    $reply Response being stored.
	 * @param array<string,mixed> $dependencies Current dependency proof.
	 */
	public function remember( WP_REST_Response $reply, array $dependencies ): void {
		EnginePublication::remember( $reply, $dependencies, 'genie' );
	}

	/**
	 * Old Genie receipts contain no permission proof and cannot be replayed.
	 *
	 * @param WP_REST_Response|WP_Error $reply Restored response.
	 * @param array<string,mixed>       $stored Receipt payload.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restored( WP_REST_Response|WP_Error $reply, array $stored ): WP_REST_Response|WP_Error {
		$data = $stored['data'] ?? null;
		if ( is_array( $data ) && isset( $data['stream'] ) && ( ! is_array( $stored['publication'] ?? null ) || ! array_key_exists( 'products', $stored['publication'] ) || ! array_key_exists( 'documents', $stored['publication'] ) ) ) {
			return PublicationDependencies::refused();
		}
		return $reply;
	}

	/**
	 * Every current candidate/evidence dependency, never a browser-supplied list.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function dependencies(): array|WP_Error {
		return PublicationDependencies::read( $this->read );
	}
}
