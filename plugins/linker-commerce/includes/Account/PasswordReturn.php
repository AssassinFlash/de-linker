<?php
/**
 * Browser-local navigation through WooCommerce password recovery.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Inquiry\AccountResume;
use WP_Error;
use WP_User;

/** The native reset email carries no selection, account link or return URL. */
final class PasswordReturn {
	private const SESSION = 'linker_public_after_reset';

	/**
	 * Only the browser submitting Woo's guest form can remember this selection.
	 *
	 * @param WP_Error      $errors Native form errors.
	 * @param WP_User|false $user   Account resolved by WooCommerce.
	 */
	public static function remember( WP_Error $errors, WP_User|false $user ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the lost-password nonce before lostpassword_post.
		if ( ! isset( $_POST['wc_reset_password'] ) || is_user_logged_in() ) {
			return;
		}
		$session = WC()->session;
		$session->set( self::SESSION, null );
		$target = AccountReturn::requested();
		if ( ! $user || $errors->has_errors() || '' === $target || '' === AccountReturn::validated( $target ) ) {
			return;
		}
		$session->set(
			self::SESSION,
			array(
				'user'   => $user->ID,
				'target' => $target,
				'ticket' => AccountResume::recovery_ticket(),
				'until'  => time() + HOUR_IN_SECONDS,
			)
		);
		if ( $session instanceof \WC_Session_Handler ) {
			$session->set_customer_session_cookie( true );
		}
	}

	/**
	 * A successful reset in this session opens a short window for the next sign-in.
	 *
	 * @param WP_User $user Account whose password WooCommerce reset.
	 */
	public static function confirmed( WP_User $user ): void {
		$session = WC()->session;
		$saved   = $session->get( self::SESSION );
		if ( ! is_array( $saved ) ) {
			return;
		}
		if ( $saved['user'] !== $user->ID || $saved['until'] <= time() ) {
			$session->set( self::SESSION, null );
			return;
		}
		$saved['confirmed'] = true;
		$saved['until']     = time() + 10 * MINUTE_IN_SECONDS;
		$session->set( self::SESSION, $saved );
	}

	/**
	 * Consume on first sign-in, even if a different account or receipt wins.
	 *
	 * @param WP_User $user Authenticated customer.
	 * @return array{target:string,ticket:string}|null
	 */
	public static function take( WP_User $user ): ?array {
		$session = WC()->session;
		$saved   = $session->get( self::SESSION );
		if ( ! is_array( $saved ) ) {
			return null;
		}
		$session->set( self::SESSION, null );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only Woo's confirmation page may resume a server-confirmed reset.
		if ( ! isset( $_GET['password-reset'] ) || isset( $_GET['redirect_to'] ) || isset( $_GET['linker_inquiry'] ) || isset( $_GET['linker_quotation'] ) ) {
			return null;
		}
		if ( empty( $saved['confirmed'] ) || $saved['user'] !== $user->ID || $saved['until'] <= time() ) {
			return null;
		}
		return array(
			'target' => $saved['target'],
			'ticket' => $saved['ticket'] ?? '',
		);
	}
}
