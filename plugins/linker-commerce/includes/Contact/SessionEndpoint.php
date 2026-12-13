<?php
/**
 * Issue the private fields for a native contact form.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Protection\Identity;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Binds the public form to the browser on first interaction. */
final class SessionEndpoint {
	public const NAMESPACE = 'linker/v1';
	public const ROUTE     = '/contact-session';

	/** Register the same-origin session bootstrap. */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'issue' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Issue the same fields as the native form.
	 *
	 * @param WP_REST_Request $request Browser request.
	 */
	public function issue( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! self::same_origin( $request ) ) {
			return new WP_Error( 'linker_contact_origin', 'Invalid contact origin.', array( 'status' => 403 ) );
		}
		DynamicHtml::forbid( 'contact session' );
		if ( ! Identity::ensure_browser_cookie() ) {
			return new WP_Error( 'linker_contact_session_unavailable', 'Contact session unavailable.', array( 'status' => 503 ) );
		}
		$customer = null;
		if ( is_user_logged_in() ) {
			$user     = wp_get_current_user();
			$name     = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
			$customer = array(
				'name'    => '' !== $name ? $name : trim( $user->display_name ),
				'email'   => (string) $user->user_email,
				'company' => (string) get_user_meta( $user->ID, 'billing_company', true ),
			);
		}
		return self::private_response(
			array(
				'nonce'     => wp_create_nonce( FormFields::NONCE_ACTION ),
				'requestId' => wp_generate_uuid4(),
				'loggedIn'  => null !== $customer,
				'customer'  => $customer,
			)
		);
	}

	/**
	 * Both contact routes accept a browser interaction from this site.
	 *
	 * @param WP_REST_Request $request Browser request.
	 */
	public static function same_origin( WP_REST_Request $request ): bool {
		$source = $request->get_header( 'origin' ) ?? $request->get_header( 'referer' );
		return is_string( $source ) && SelectionContext::same_origin( $source );
	}

	/**
	 * Session fields and submission outcomes belong to their requesting browser.
	 *
	 * @param array<string,mixed> $data   Contact session or result.
	 * @param int                 $status HTTP status.
	 */
	public static function private_response( array $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		$response->header( 'Vary', 'Origin, Cookie' );
		return $response;
	}
}
