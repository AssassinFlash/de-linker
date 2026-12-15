<?php
/**
 * On-demand archive family card member payloads.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\ProductView;

/** Public member rows loaded when a family card's model picker is used. */
final class FamilyCardsEndpoint {
	/** Register the route on REST requests. */
	public static function register(): void {
		register_rest_route(
			'linker/v1',
			'/family-cards',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'response' ),
				'args'                => array(
					'family' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'lang'   => array(
						'type'    => 'string',
						'default' => 'en',
						'enum'    => array( 'en', 'de' ),
					),
				),
			)
		);
	}

	/**
	 * Return the family's public member rows.
	 *
	 * @param \WP_REST_Request $request Validated family lead and language.
	 */
	public static function response( \WP_REST_Request $request ): \WP_REST_Response {
		$family_id = max( 0, (int) $request->get_param( 'family' ) );
		$lang      = 'de' === $request->get_param( 'lang' ) ? 'de' : 'en';
		$ids       = self::published_family_ids( $family_id );
		$payload   = array() === $ids ? array() : ( new FamilyCards( new ProductView() ) )->members_payload( $ids );
		$response  = new \WP_REST_Response( $payload );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		self::cache_policy( $request, $response, $family_id, $ids, $lang );
		return $response;
	}

	/**
	 * Published non-reference members of a canonical family lead.
	 *
	 * @param int $family_id Requested family lead id.
	 * @return list<int>
	 */
	private static function published_family_ids( int $family_id ): array {
		if ( $family_id <= 0 ) {
			return array();
		}
		$family = CanonicalProductFamilies::for_product( $family_id );
		if ( ! is_array( $family ) || $family['lead'] !== $family_id || count( $family['ids'] ) <= 1 ) {
			return array();
		}
		$published = Publication::published_ids( $family['ids'], true );
		$published = array_filter(
			$published,
			static fn ( int $id ): bool => ! EngineeringReference::is_reference( $id ) && 'publish' === get_post_status( $id )
		);
		return count( $published ) > 1 ? array_values( $published ) : array();
	}

	/**
	 * Only anonymous visitors without private Woo state may share the origin cache.
	 *
	 * @param \WP_REST_Request  $request   REST request.
	 * @param \WP_REST_Response $response  Member response.
	 * @param int               $family_id Requested family lead id.
	 * @param int[]             $ids       Published family member ids.
	 * @param string            $lang      Response language.
	 */
	private static function cache_policy( \WP_REST_Request $request, \WP_REST_Response $response, int $family_id, array $ids, string $lang ): void {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare the literal external GET and its only allowed query parameters.
		$uri    = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
		$method = wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' );
		// phpcs:enable
		$cookies   = (string) $request->get_header( 'cookie' );
		$private   = preg_match( '/(?:^|;\s*)(?:wordpress_(?:logged_in_[^=;]+|sec_[^=;]+|[a-f0-9]{32})|wp-postpass_[^=;]+|wp_woocommerce_session_[^=;]+|woocommerce_(?:items_in_cart|cart_hash))=/', $cookies );
		$canonical = wp_parse_url( rest_url( 'linker/v1/family-cards' ), PHP_URL_PATH ) . '?family=' . $family_id . '&lang=' . $lang;
		if ( $family_id <= 0 || count( $ids ) <= 1 || $uri !== $canonical || 'GET' !== $method || is_user_logged_in() || ( new CommerceState() )->visitor_sees_prices() || $private || $request->get_header( 'authorization' ) || $request->get_header( 'x-wp-nonce' ) || isset( $_SERVER['PHP_AUTH_USER'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			return;
		}

		$response->header( 'Cache-Control', 'public, max-age=3600, stale-while-revalidate=600' );
		$response->header( 'X-LiteSpeed-Cache-Control', 'public, max-age=3600' );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed finalizes the origin policy after the REST response.
		do_action( 'litespeed_tag_add', 'PT.product' );
		do_action( 'litespeed_control_force_public', 'Public family cards index' );
		do_action( 'litespeed_control_set_ttl', HOUR_IN_SECONDS );
		// phpcs:enable
	}
}
