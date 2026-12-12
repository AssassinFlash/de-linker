<?php
/**
 * Read an existing Woo draft for both header links on cached pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Contact\SessionEndpoint;

/** A quantity read must never start, renew or migrate a cart session. */
final class DraftCountEndpoint {
	/** Register the private quantity read. */
	public static function register(): void {
		register_rest_route(
			'linker/v1',
			'/draft-count',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'response' ),
			)
		);
	}

	/**
	 * A null quantity means the browser should hide any unverified badge.
	 *
	 * @param \WP_REST_Request $request Browser request.
	 */
	public static function response( \WP_REST_Request $request ): \WP_REST_Response {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			DynamicHtml::forbid( 'draft quantity' );
		}
		if ( ! SessionEndpoint::same_origin( $request ) ) {
			return SessionEndpoint::private_response( array( 'items_count' => null ), 403 );
		}
		return SessionEndpoint::private_response( array( 'items_count' => self::quantity() ) );
	}

	/** Verify Woo's signature without init(), then read only the unexpired row. */
	private static function quantity(): ?int {
		global $wpdb;
		if ( ! class_exists( \WC_Session_Handler::class ) ) {
			return null;
		}
		$cookie = ( new \WC_Session_Handler() )->get_session_cookie();
		if ( ! is_array( $cookie ) || ! ctype_digit( (string) $cookie[1] ) || (int) $cookie[1] <= time() ) {
			return null;
		}
		// REST resets the current user without a nonce. A numeric Woo ID also needs a matching login.
		$id   = $cookie[0];
		$user = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $user ? (string) $user !== $id : ! preg_match( '/\At_[a-zA-Z0-9]{30}\z/', $id ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached row can outlive its owner or a cart change.
		$value   = $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s AND session_expiry > %d', $wpdb->prefix . 'woocommerce_sessions', $id, time() ) );
		$session = maybe_unserialize( $value );
		if ( ! is_array( $session ) ) {
			return null;
		}
		$cart = maybe_unserialize( $session['cart'] ?? array() );
		if ( ! is_array( $cart ) ) {
			return null;
		}
		$total = 0;
		foreach ( $cart as $line ) {
			$quantity = $line['quantity'] ?? null;
			if ( ! ( is_int( $quantity ) || is_string( $quantity ) ) || ! ctype_digit( (string) $quantity ) || (int) $quantity <= 0 ) {
				return null;
			}
			$total += (int) $quantity;
		}
		return $total;
	}
}
