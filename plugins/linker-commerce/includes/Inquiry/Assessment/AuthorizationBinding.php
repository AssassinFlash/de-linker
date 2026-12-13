<?php
/**
 * Bind a permit to the live order, review revision, delivery route and message.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Mail\HoldState;
use Linker\Commerce\Mail\Message;
use WC_Order;

/** Bind a permit to the live order, review revision, delivery route and message. */
final class AuthorizationBinding {

	/** Source.
	 *
	 * @param WC_Order            $order Source.
	 * @param array<string,mixed> $state Server decision.
	 */
	public static function current( WC_Order $order, array $state ): bool {
		return '' === self::mismatch( $order, $state );
	}

	/**
	 * Return the first failed binding, keeping the same checks at dispatch and classification.
	 *
	 * @param WC_Order            $order Native inquiry.
	 * @param array<string,mixed> $state Stored authorization.
	 */
	public static function mismatch( WC_Order $order, array $state ): string {
		$expected = $state['source_sha256'] ?? null;
		return match ( true ) {
			SendVerdict::POLICY !== ( $state['policy'] ?? '' ) => 'policy_changed',
			! is_string( $expected ) || '' === $expected || self::source( $order, $expected ) !== $expected => 'source_changed',
			self::review( $order ) !== ( $state['review'] ?? '' ) => 'review_changed',
			self::routing() !== ( $state['routing'] ?? '' ) => 'routing_changed',
			default => '',
		};
	}

	/** The old shape can only pass with its original exact digest, never by rebinding changed data.
	 *
	 * @param WC_Order $order Native business facts without unrelated browser history.
	 * @param string   $expected Frozen digest for an existing permission.
	 */
	public static function source( WC_Order $order, string $expected = '' ): string {
		$current = CurrentSource::order( $order->get_id() );
		if ( ! $current instanceof WC_Order ) {
			return '';
		}
		$registration = AssessmentRecord::data( $current )['snapshot']['account']['registration'] ?? null;
		$legacy       = is_array( $registration ) && array() !== $registration && array_is_list( $registration );
		$hash         = self::snapshot_source( Snapshot::make( $current, array(), false, $legacy ) );
		if ( ! $legacy || '' === $expected || $hash === $expected || ! switch_to_locale( \Linker\Commerce\Inquiry\OrderLocale::of( $current ) ) ) {
			return $hash;
		}
		try {
			return self::snapshot_source( Snapshot::make( $current, array(), false, true ) );
		} finally {
			restore_previous_locale();
		}
	}

	/** Compare exactly the classified business source; unrelated live browser context is excluded.
	 *
	 * @param array<string,mixed> $snapshot Frozen or freshly read native facts.
	 */
	public static function snapshot_source( array $snapshot ): string {
		unset( $snapshot['context'] );
		return self::hash( $snapshot );
	}

	/** Current staff and erasure revision.
	 *
	 * @param WC_Order $order Current staff and erasure revision.
	 */
	public static function review( WC_Order $order ): string {
		return self::hash( array( ReviewState::state( $order ), $order->get_meta( ReviewState::OVERRIDE ), $order->get_meta( ReviewState::ERASED ) ) );
	}

	/** Current configuration affects native sender, real recipient and blind-copy route. */
	public static function routing(): string {
		// A long-running provider or SMTP request must observe another process's route edit.
		foreach ( array( \Linker\Commerce\Settings\Options::NOTIFY_TO, \Linker\Commerce\Settings\Options::NOTIFY_BCC, \Linker\Commerce\Settings\Options::NOTIFY_FROM, 'woocommerce_email_from_name', 'woocommerce_email_from_address' ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$options = new \Linker\Commerce\Settings\Options();
		return self::hash( array( $options->notify_to(), $options->notify_bcc(), $options->notify_sender(), get_option( 'woocommerce_email_from_name' ), get_option( 'woocommerce_email_from_address' ) ) );
	}

	/** Native canonical structure.
	 *
	 * @param mixed $value Native canonical structure.
	 */
	public static function hash( mixed $value ): string {
		$json = wp_json_encode( $value );
		return is_string( $json ) ? hash( 'sha256', $json ) : '';
	}

	/** Full arguments and actual attachment contents.
	 *
	 * @param Message $message Full arguments and actual attachment contents.
	 */
	public static function message_hash( Message $message ): string {
		$files = array();
		foreach ( $message->attachments as $path ) {
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				return '';
			}
			$digest = hash_file( 'sha256', $path );
			if ( ! is_string( $digest ) ) {
				return '';
			}
			$files[] = array(
				'path'   => $path,
				'sha256' => $digest,
			);
		}
		return self::hash( array( $message->to_array(), $files ) );
	}

	/**
	 * Bind the staff control to this precise server-side hold and original job.
	 *
	 * @param WC_Order $order Fresh native inquiry.
	 */
	public static function hold_reference( WC_Order $order ): string {
		if ( ReceiptPolicy::awaiting_staff_receipt( $order ) ) {
			return self::source( $order );
		}
		$job = (int) ( AssessmentRecord::data( $order )['notification_job'] ?? 0 );
		return hash( 'sha256', (string) wp_json_encode( array( $order->get_id(), $job, $order->get_meta( HoldState::META ), get_post_meta( $job, HoldState::META, true ), $order->get_meta( AssessmentRecord::PENDING ), self::source( $order ) ) ) );
	}
}
