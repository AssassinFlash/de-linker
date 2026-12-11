<?php
/**
 * Anonymous navigation counter for the two paid-search landing pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Contact\SessionEndpoint;
use WP_REST_Request;
use WP_REST_Response;

/** The browser sends only language and click category. */
final class ArrivalEndpoint {
	/** Register the public write-only endpoint. */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/** Attach the navigation callback when WordPress initializes its REST server. */
	public function register_routes(): void {
		register_rest_route(
			'linker/v1',
			'/lp-arrival',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'record' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** Count one eligible navigation in its server-side Berlin-day bucket.
	 *
	 * @param WP_REST_Request $request Browser JSON request.
	 */
	public function record( WP_REST_Request $request ): WP_REST_Response {
		DynamicHtml::forbid( 'lp arrival counter' );
		if ( ! SessionEndpoint::same_origin( $request ) ) {
			return self::response( null, 403 );
		}
		if ( '1' === $request->get_header( 'x-linker-probe' ) ) {
			return self::response( null, 204 );
		}
		$input = (array) $request->get_json_params();
		if ( 2 !== count( $input ) || ! in_array( $input['surface'] ?? null, Schema::SURFACES, true ) || ! in_array( $input['click_kind'] ?? null, Schema::KINDS, true ) ) {
			return self::response( null, 422 );
		}
		$written = Schema::increment( 'js_arrivals', $input['surface'], $input['click_kind'], Schema::is_bot( (string) $request->get_header( 'user-agent' ) ) );
		return self::response( null, $written ? 204 : 503 );
	}

	/** No route response is cacheable, including validation failures.
	 *
	 * @param array<string,mixed>|null $body   JSON result or empty body.
	 * @param int                      $status HTTP status.
	 */
	public static function response( ?array $body, int $status ): WP_REST_Response {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}
}
