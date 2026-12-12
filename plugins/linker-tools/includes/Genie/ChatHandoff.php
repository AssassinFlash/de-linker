<?php
/**
 * Consent-bound Genie engineering contact requests.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Protection\Identity;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** One confirmed contact record per conversation, using the native Woo intake. */
final class ChatHandoff {
	/**
	 * Reuse the same owners as the contact card.
	 *
	 * @param Conversations  $conversations Visitor identity.
	 * @param Thread         $thread Private thread.
	 * @param PageContext    $pages Current page and draft.
	 * @param ChatCapability $signer Browser capability verifier.
	 */
	public function __construct(
		private readonly Conversations $conversations,
		private readonly Thread $thread,
		private readonly PageContext $pages,
		private readonly ChatCapability $signer
	) {}

	/**
	 * Reject repeated guesses before looking up the conversation. Count only the
	 * transport address, never a forwarded address supplied by the caller.
	 *
	 * @param WP_REST_Request $request Explicit card submission.
	 */
	public function send( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! SessionEndpoint::same_origin( $request ) ) {
			return ChatRoutes::error( 403 );
		}
		$now      = time();
		$address  = hash_hmac( 'sha256', FormGuard::address(), wp_salt( 'auth' ) );
		$key      = 'linker_genie_guess_' . $address;
		$failures = array_values( array_filter( (array) get_transient( $key ), static fn( $at ): bool => is_int( $at ) && $at > $now - MINUTE_IN_SECONDS ) );
		if ( count( $failures ) >= 10 ) {
			return ChatRoutes::error( 429 );
		}
		$token  = (string) $request->get_header( ChatCapability::HEADER );
		$claims = $this->signer->verify( $token, $now );
		if ( null === $claims || get_current_user_id() !== $claims['uid'] ) {
			$failures[] = $now;
			set_transient( $key, $failures, MINUTE_IN_SECONDS );
			return ChatRoutes::error( 403 );
		}
		$started = $request->get_param( 'started_at' );
		if ( ! is_int( $started ) || $started >= $now || $started < $now - HOUR_IN_SECONDS ||
			'1' !== $request->get_param( 'consent' ) || FormGuard::trapped( array( 'website' => $request->get_param( 'website' ) ?? '' ) ) ) {
			return ChatRoutes::error( 400 );
		}
		$email = $claims['uid'] > 0 ? wp_get_current_user()->user_email : $request->get_param( 'email' );
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		if ( strlen( $email ) > 100 || ! is_email( $email ) || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return ChatRoutes::error( 400 );
		}
		$url = ChatRoutes::page_url( $request->get_param( 'page_url' ) );
		if ( '' === $url || strlen( $request->get_body() ) > 16384 ) {
			return ChatRoutes::error( 400 );
		}
		$id       = $claims['conv_id'];
		$identity = Identity::current();
		$context  = get_transient( 'linker_genie_cap_' . $claims['jti'] );
		if ( ! $identity instanceof Identity || ! hash_equals( $claims['subject'], '' !== $identity->account ? $identity->account : $identity->browser )
			|| ! is_array( $context ) || ! hash_equals( (string) ( $context['digest'] ?? '' ), hash( 'sha256', $token ) )
			|| ! $this->conversations->may_use( $id ) || 'private' !== get_post_status( $id ) ) {
			$failures[] = $now;
			set_transient( $key, $failures, MINUTE_IN_SECONDS );
			return ChatRoutes::error( 403 );
		}
		$page        = $context['page_context'];
		$page['url'] = $url;
		$request->set_param( 'page', $page );
		$request->set_param( 'locale', $claims['locale'] );
		$request->set_param( 'reason', 'asked' );
		$request->set_param( 'email', $email );
		$reply = ChatRoutes::error( 409 );
		Lock::run(
			'genie-handoff-' . $id,
			function () use ( $id, $request, $email, $address, &$reply ): void {
				$reply = $this->submit( $id, $request, $email, $address );
			},
			1
		);
		return $reply;
	}

	/**
	 * Serialized by conversation. A retry sees the same native receipt, even if
	 * the client lost the first response. Never mutate an assessed recipient.
	 *
	 * @param int             $id Owned conversation.
	 * @param WP_REST_Request $request Verified request.
	 * @param string          $email Validated reply address.
	 * @param string          $address Pseudonymous connection key.
	 */
	private function submit( int $id, WP_REST_Request $request, string $email, string $address ): WP_REST_Response|WP_Error {
		wp_cache_delete( $id, 'post_meta' );
		if ( ! $this->conversations->may_use( $id ) ) {
			return ChatRoutes::error( 403 );
		}
		foreach ( (array) get_post_meta( $id, ContactRequest::NOTE, false ) as $note ) {
			if ( empty( $note['handoff'] ) ) {
				continue;
			}
			$order = wc_get_order( (int) $note['order'] );
			if ( ! $order instanceof \WC_Order || strtolower( (string) $order->get_billing_email() ) !== $email || $id !== (int) $order->get_meta( '_linker_genie_thread_id' ) ) {
				return ChatRoutes::error( 409 );
			}
			return self::received( $email, $order );
		}
		$key = 'linker_genie_handoff_' . $id . '_' . $address;
		if ( get_transient( $key ) ) {
			return ChatRoutes::error( 429 );
		}
		$records = $this->thread->transcript( $id );
		if ( ! in_array( 'user', array_column( $records, 'role' ), true ) || ! in_array( 'assistant', array_column( $records, 'role' ), true ) ) {
			return ChatRoutes::error( 409 );
		}
		$contact                  = new ContactRequest( $this->conversations, $this->thread, $this->pages );
		$customer                 = array(
			'user_id' => get_current_user_id(),
			'email'   => $email,
			'name'    => is_user_logged_in() ? (string) wp_get_current_user()->display_name : '',
		);
		$handoff                  = $contact->handoff( $id, $customer, $request );
		$brief                    = $request->get_param( 'project_brief' );
		$handoff['project_brief'] = is_string( $brief ) ? mb_substr( sanitize_textarea_field( $brief ), 0, 800 ) : '';
		$handoff['transcript']    = array_map(
			static fn( array $message ): array => array(
				'role' => $message['role'],
				'text' => mb_substr( wp_strip_all_tags( $message['content'] ), 0, 1000 ),
			),
			array_slice( $records, -20 )
		);
		$request->set_param( 'source', $handoff['conversation']['source'] );
		$order = $contact->submit( $handoff, $request );
		if ( $order instanceof WP_Error ) {
			return $order;
		}
		set_transient( $key, 1, MINUTE_IN_SECONDS );
		return self::received( $email, $order );
	}

	/**
	 * Report durable intake only. Actual delivery remains subject to native policy.
	 *
	 * @param string    $email Original recipient.
	 * @param \WC_Order $order Native record.
	 */
	private static function received( string $email, \WC_Order $order ): WP_REST_Response {
		return SessionEndpoint::private_response(
			array(
				'ok'           => true,
				'email'        => $email,
				'order_number' => (string) $order->get_order_number(),
				'status'       => 'received',
			)
		);
	}
}
