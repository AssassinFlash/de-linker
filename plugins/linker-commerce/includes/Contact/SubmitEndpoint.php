<?php
/**
 * Submit a direct inquiry without leaving the current page.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Protection\Outcome;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** The REST entry to the native contact handler. */
final class SubmitEndpoint {
	public const NAMESPACE = 'linker/v1';
	public const ROUTE     = '/contact-submit';

	/**
	 * Share the handler with the native form.
	 *
	 * @param Handler $handler Native contact submission and receipt.
	 */
	public function __construct( private readonly Handler $handler ) {}

	/** Register the same-origin submission route. */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Submit the same fields and return the same outcome as the contact page.
	 *
	 * @param WP_REST_Request $request Browser request.
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! SessionEndpoint::same_origin( $request ) ) {
			return new WP_Error( 'linker_contact_origin', 'Invalid contact origin.', array( 'status' => 403 ) );
		}
		DynamicHtml::forbid( 'contact submit' );
		$post  = $request->is_json_content_type() ? (array) $request->get_json_params() : $request->get_body_params();
		$post += array(
			Submission::INTENT_FIELD        => 'project',
			SelectionContext::INCLUDE_FIELD => '1',
		);

		$state = $this->handler->process( $post );
		$order = $this->handler->last_order();
		if ( null !== $order ) {
			$number = (string) $order->get_order_number();
			/* translators: %s: inquiry number. */
			$reference = sprintf( __( 'Inquiry #%s', 'linker-commerce' ), $number );
			$receipt   = array(
				'ok'          => true,
				'state'       => $state,
				'orderNumber' => $number,
				'message'     => Form::status_message( $state, $order ),
				'whatsappUrl' => ContactChannels::url( ContactChannels::message() . ' ' . $reference ),
			);
			if ( InquiryReference::owned( $order ) ) {
				$receipt['inquiryUrl'] = $order->get_view_order_url();
			}
			return SessionEndpoint::private_response( $receipt );
		}

		$error   = $this->handler->last_error();
		$code    = $error ? (string) $error->get_error_code() : '';
		$message = 'invalid' === $state && $error && 'linker_contact_invalid' !== $code
			? $error->get_error_message()
			: Form::status_message( $state );
		$status  = match ( $state ) {
			'throttled', 'reception_full' => 429,
			'invalid', 'pending'          => 422,
			default                       => 400,
		};
		$refused = Outcome::REFUSED === Outcome::of( $code );
		return SessionEndpoint::private_response(
			array(
				'ok'           => false,
				'state'        => $state,
				'code'         => $code,
				'retryMode'    => $refused ? 'rotate' : 'same_request',
				'previewNonce' => $refused ? FormFields::preview_nonce() : '',
				'message'      => $message,
			),
			$status
		);
	}
}
