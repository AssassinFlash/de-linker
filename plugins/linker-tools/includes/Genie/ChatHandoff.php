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
use Linker\Commerce\Products\Publication;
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
			return ServiceEndpoint::error( 403 );
		}
		$now      = time();
		$address  = hash_hmac( 'sha256', FormGuard::address(), wp_salt( 'auth' ) );
		$key      = 'linker_genie_guess_' . $address;
		$failures = array_values( array_filter( (array) get_transient( $key ), static fn( $at ): bool => is_int( $at ) && $at > $now - MINUTE_IN_SECONDS ) );
		if ( count( $failures ) >= 10 ) {
			return ServiceEndpoint::error( 429 );
		}
		$token  = (string) $request->get_header( ChatCapability::HEADER );
		$claims = $this->signer->verify( $token, $now );
		if ( null === $claims || get_current_user_id() !== $claims['uid'] ) {
			$failures[] = $now;
			set_transient( $key, $failures, MINUTE_IN_SECONDS );
			return ServiceEndpoint::error( 403 );
		}
		$started = $request->get_param( 'started_at' );
		if ( ! is_int( $started ) || $started >= $now || $started < $now - HOUR_IN_SECONDS ||
			'1' !== $request->get_param( 'consent' ) || FormGuard::trapped( array( 'website' => $request->get_param( 'website' ) ?? '' ) ) ) {
			return ServiceEndpoint::error( 400 );
		}
		$email = $claims['uid'] > 0 ? wp_get_current_user()->user_email : $request->get_param( 'email' );
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		if ( strlen( $email ) > 100 || ! is_email( $email ) || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return ServiceEndpoint::error( 400 );
		}
		$url = ServiceEndpoint::page_url( $request->get_param( 'page_url' ) );
		if ( '' === $url || strlen( $request->get_body() ) > 16384 ) {
			return ServiceEndpoint::error( 400 );
		}
		$id       = $claims['conv_id'];
		$identity = Identity::current();
		$context  = ChatContext::read( $claims, $token );
		if ( ! $identity instanceof Identity || ! hash_equals( $claims['subject'], '' !== $identity->account ? $identity->account : $identity->browser )
			|| null === $context
			|| ! $this->conversations->may_use( $id ) || 'private' !== get_post_status( $id ) ) {
			$failures[] = $now;
			set_transient( $key, $failures, MINUTE_IN_SECONDS );
			return ServiceEndpoint::error( 403 );
		}
		$page        = $context['page_context'];
		$page['url'] = $url;
		$request->set_param( 'page', $page );
		$request->set_param( 'locale', $claims['locale'] );
		$request->set_param( 'reason', 'asked' );
		$request->set_param( 'email', $email );
		$reply = ServiceEndpoint::error( 409 );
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
		if ( ! $this->conversations->may_use( $id ) || 'private' !== get_post_status( $id ) ) {
			return ServiceEndpoint::error( 403 );
		}
		$messages = $this->thread->read( $id )['messages'];
		$tool     = $request->get_param( 'tool_call_id' );
		$anchor   = ChatMessages::anchor( $messages, 'handoff', $tool );
		if ( array() === $anchor ) {
			return ServiceEndpoint::error( 409 );
		}
		$contact  = new ContactRequest( $this->conversations, $this->thread, $this->pages );
		$customer = array(
			'user_id' => get_current_user_id(),
			'email'   => $email,
			'name'    => is_user_logged_in() ? (string) wp_get_current_user()->display_name : '',
		);
		$handoff  = $contact->handoff( $id, $customer, $request );
		foreach ( (array) get_post_meta( $id, ContactRequest::NOTE, false ) as $note ) {
			if ( empty( $note['handoff'] ) ) {
				continue;
			}
			$order = wc_get_order( (int) ( $note['order'] ?? 0 ) );
			if ( ! $order instanceof \WC_Order || $id !== (int) $order->get_meta( '_linker_genie_thread_id' ) ) {
				return ServiceEndpoint::error( 409 );
			}
			$original = $order->get_meta( '_linker_genie_handoff' );
			$thread   = (int) ( $original['conversation']['id'] ?? 0 );
			if ( ! is_array( $original ) || $id !== $thread ) {
				return ServiceEndpoint::error( 409 );
			}
			// Earlier receipts kept their card IDs only in the private note.
			$confirmation = $original['conversation']['confirmation'] ?? array_intersect_key( $note, $anchor );
			if ( $confirmation === $anchor && array() === array_diff_assoc( $anchor, $note )
				&& (int) $order->get_customer_id() === $customer['user_id']
				&& ( $original['customer']['user_id'] ?? null ) === $customer['user_id']
				&& ( $original['customer']['email'] ?? null ) === $email && strtolower( (string) $order->get_billing_email() ) === $email
				&& ( $original['draft'] ?? null ) === $handoff['draft'] ) {
				return self::received( $email, $order, (string) $request->get_param( 'locale' ) );
			}
			// The existing assessment and recipient are immutable. A fresh card or
			// changed draft must never look like a newly accepted submission.
			return new WP_Error(
				'linker_genie_handoff_received',
				'This conversation already has an inquiry.',
				array(
					'status'       => 409,
					'order_number' => (string) $order->get_order_number(),
					'contact'      => $contact->mailbox(),
				)
			);
		}
		$key = 'linker_genie_handoff_' . $id . '_' . $address;
		if ( get_transient( $key ) ) {
			return ServiceEndpoint::error( 429 );
		}
		try {
			$current = ChatMessages::view( $messages, Publication::catalog()['source_revision'] );
		} catch ( \RuntimeException $error ) {
			return PublicationDependencies::refused( 503 );
		}
		if ( ChatMessages::anchor( $current, 'handoff', $tool ) !== $anchor ) {
			return PublicationDependencies::refused();
		}
		$handoff['conversation']['confirmation'] = $anchor;
		$handoff['summary']                      = HandoffContext::questions( $current, $handoff['summary'] );
		$handoff                                += HandoffContext::equipment( $current );
		$handoff['transcript']                   = array_map(
			static fn( array $message ): array => array(
				'role' => $message['role'],
				'text' => mb_substr( wp_strip_all_tags( $message['content'] ), 0, 1000 ),
			),
			array_slice( $messages, -20 )
		);
		$request->set_param( 'source', $handoff['conversation']['source'] );
		$order = $contact->submit( $handoff, $request );
		if ( $order instanceof WP_Error ) {
			return $order;
		}
		set_transient( $key, 1, MINUTE_IN_SECONDS );
		return self::received( $email, $order, (string) $request->get_param( 'locale' ) );
	}

	/**
	 * Report durable intake only. Actual delivery remains subject to native policy.
	 *
	 * @param string    $email  Original recipient.
	 * @param \WC_Order $order  Native record.
	 * @param string    $locale Current workspace language.
	 */
	private static function received( string $email, \WC_Order $order, string $locale ): WP_REST_Response {
		return SessionEndpoint::private_response(
			array(
				'ok'           => true,
				'email'        => $email,
				'order_number' => (string) $order->get_order_number(),
				'status'       => 'received',
				'url'          => ChatReceipts::url( $order, $locale ),
			)
		);
	}
}
