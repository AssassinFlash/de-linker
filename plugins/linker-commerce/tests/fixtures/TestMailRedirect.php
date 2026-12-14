<?php
/**
 * Test mail routing shared by the native MFA and Commerce fixtures.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Fixtures;

use Linker\Commerce\Mail\TestMode;
use RuntimeException;

/** Never borrow a previous test's cached recipient as a restoration target. */
final class TestMailRedirect {

	/**
	 * Read the stored value, distinguishing an absent option from an empty one.
	 *
	 * @phpstan-impure
	 * @throws RuntimeException The row and WordPress cannot be reconciled.
	 */
	public static function read(): string|false {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A rollback can leave a positive object-cache entry without a row.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, TestMode::OPTION ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'Cannot read the stored test mail option.' );
		}
		$stored = null === $row ? false : $row['option_value'];
		wp_cache_delete( TestMode::OPTION, 'options' );
		if ( get_option( TestMode::OPTION ) !== $stored ) {
			throw new RuntimeException( 'Stored and effective test mail options disagree.' );
		}
		return $stored;
	}

	/**
	 * Verify both the active redirect and its persistence before fixture writes.
	 *
	 * @param string $address Synthetic tester.
	 * @throws RuntimeException Test delivery would not be isolated.
	 */
	public static function enable( string $address ): void {
		if ( ! ( new TestMode() )->enable( $address ) || self::read() !== $address ) {
			throw new RuntimeException( 'Local tester mail routing could not be enabled.' );
		}
	}

	/**
	 * Restore only the captured mail option and verify its readback.
	 *
	 * @param string|false $previous Stored recipient or false for an absent row.
	 * @throws RuntimeException Restore failed. Keep the ownership record for retry.
	 */
	public static function restore( string|false $previous ): void {
		if ( self::read() === $previous ) {
			return;
		}
		if ( false === $previous ) {
			delete_option( TestMode::OPTION );
		} else {
			update_option( TestMode::OPTION, $previous, false );
		}
		if ( self::read() !== $previous ) {
			throw new RuntimeException( 'Local tester mail routing could not be restored.' );
		}
	}
}
