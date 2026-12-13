<?php
/**
 * Server-owned mail priority contexts.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

/**
 * No header, model decision or public input can enter this context.
 */
final class Producer {

	/**
	 * Server-owned nested producer context, restored after every call.
	 *
	 * @var bool
	 */
	private static bool $critical = false;
	/** Native authorization contract.
	 *
	 * @var array<string,mixed> Native producer identity, never a public header.
	 */
	private static array $origin = array();
	/** Native WordPress password-reset calls awaiting wp_mail.
	 *
	 * @var array<string, string>
	 */
	private static array $resets = array();

	/** Current trusted producer scope; restored on every nested exit.
	 *
	 * @var string
	 */
	private static string $scope = '';

	/**
	 * Bind only a trusted synchronous producer; restore a nested native caller.
	 *
	 * @param array<string,mixed>|string $reservation Server pre-reservation.
	 * @param callable                   $send Native producer, not a public callback.
	 * @return mixed Native outcome.
	 */
	public static function within( array|string $reservation, callable $send ): mixed {
		$previous    = self::$scope;
		self::$scope = is_string( $reservation ) ? $reservation : (string) ( $reservation['key'] ?? '' );
		try {
			return $send();
		} finally {
			self::$scope = $previous;
		}
	}

	/** Opaque current server producer; not a public authorization proof. */
	public static function current(): string {
		return self::$scope;
	}

	/**
	 * Bind a native mail callback to its server-selected origin.
	 *
	 * @param array<string,mixed> $origin Native producer identity.
	 * @param callable            $send Native send operation.
	 */
	public static function with_origin( array $origin, callable $send ): mixed {
		$previous     = self::$origin;
		self::$origin = $origin;
		try {
			return $send();
		} finally {
			self::$origin = $previous;
		}
	}

	/**
	 * Match a native notice exactly once when wp_mail receives it.
	 *
	 * @param array<string,mixed> $email Formatted native message.
	 * @param string              $kind Native notification type.
	 */
	public static function remember( array $email, string $kind ): void {
		self::$resets[ self::signature( $email ) ] = $kind;
	}

	/**
	 * Run a trusted critical producer.
	 *
	 * @param  callable $send Native producer's send operation.
	 * @return mixed Native result.
	 */
	public static function critical( callable $send ): mixed {
		$previous_origin = self::$origin;
		self::$origin    = array(
			'kind'     => 'security',
			'producer' => self::$origin['producer'] ?? 'health_alert',
		);
		$previous        = self::$critical;
		self::$critical  = true;
		try {
			return $send();
		} finally {
			self::$critical = $previous;
			self::$origin   = $previous_origin;
		}
	}

	/**
	 * Read and consume the current producer priority.
	 *
	 * @param array<string, mixed> $atts Actual native wp_mail arguments.
	 */
	public static function priority( array $atts ): bool {
		if ( array() === self::$resets ) {
			return self::$critical || '' !== self::current();
		}
		$key   = self::signature( $atts );
		$reset = isset( self::$resets[ $key ] );
		unset( self::$resets[ $key ] );
		return self::$critical || $reset || '' !== self::current();
	}

	/** Exact native call.
	 *
	 * @param array<string,mixed> $atts Exact native call.
	 * @return array<string,mixed>
	 */
	public static function origin( array $atts ): array {
		return isset( self::$resets[ self::signature( $atts ) ] ) ? array(
			'kind'     => 'security',
			'producer' => self::$resets[ self::signature( $atts ) ],
		) : self::$origin;
	}

	/**
	 * Bind the native reset producer to its exact next mail.
	 *
	 * @param array<string, mixed> $atts Native mail arguments.
	 */
	private static function signature( array $atts ): string {
		$to = $atts['to'] ?? '';
		$to = is_array( $to ) ? $to : explode( ',', is_string( $to ) ? $to : '' );
		return hash( 'sha256', (string) wp_json_encode( array( array_values( array_map( 'trim', $to ) ), $atts['subject'] ?? '', $atts['message'] ?? '' ) ) );
	}
}
