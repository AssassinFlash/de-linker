<?php
/**
 * Staff API for uncertain customer entity associations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Human confirmation boundary for ambiguous channel associations. */
final class ReviewController {
	/** Construct the staff review controller.
	 *
	 * @param EntityStore $store Customer domain store.
	 */
	public function __construct( private readonly EntityStore $store ) {}

	/** Register the staff review collection and resolution route. */
	public function register_routes(): void {
		register_rest_route(
			'linker/v1',
			'/customer-entities/review',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'read' ),
				'permission_callback' => array( $this, 'permissions' ),
			)
		);
		register_rest_route(
			'linker/v1',
			'/customer-entities/review/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'resolve' ),
				'permission_callback' => array( $this, 'permissions' ),
				'args'                => array(
					'entity_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
	}

	/** Check the staff capability for customer association review.
	 *
	 * @return true|WP_Error Permission result.
	 */
	public function permissions() {
		return current_user_can( 'edit_shop_orders' ) ? true : new WP_Error( 'linker_customer_review_forbidden', __( 'You are not allowed to review customer associations.', 'linker-commerce' ), array( 'status' => 403 ) );
	}

	/** Read unresolved customer associations. */
	public function read(): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => $this->store->review_queue() ) );
	}

	/** Resolve one association to a selected entity.
	 *
	 * @param WP_REST_Request $request Staff request.
	 * @return WP_REST_Response|WP_Error Result.
	 */
	public function resolve( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id_value     = $request->get_param( 'id' );
		$entity_value = $request->get_param( 'entity_id' );
		$id           = is_numeric( $id_value ) ? (int) $id_value : 0;
		$entity_id    = is_numeric( $entity_value ) ? (int) $entity_value : 0;
		if ( ! $this->store->resolve_inquiry( $id, $entity_id, get_current_user_id() ) ) {
			return new WP_Error( 'linker_customer_review_unavailable', __( 'This association is no longer awaiting review.', 'linker-commerce' ), array( 'status' => 409 ) );
		}
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'id'        => $id,
				'entity_id' => $entity_id,
			)
		);
	}
}
