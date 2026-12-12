<?php
/**
 * WordPress ownership and publication authority for streamed Genie conversations.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Abilities\SearchProducts;
use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Protection\Identity;
use Linker\Tools\Planner\GenieContext;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** The browser obtains a scoped ticket. Only the private service can commit answers. */
final class ChatRoutes {
	private const PREFIX = '/genie/';
	private const NS     = 'linker/v1';
	/** Chat credential verifier.
	 *
	 * @var ChatCapability
	 */
	private readonly ChatCapability $signer;

	/**
	 * Share the same WordPress readers as native contact, mail and conversation history.
	 *
	 * @param Conversations       $conversations Native cookie and account owners.
	 * @param Thread              $thread Existing persistent thread.
	 * @param PageContext         $pages Native page and draft reader.
	 * @param UserContext         $users Private ability credentials.
	 * @param string              $service Existing private service credential.
	 * @param ChatCapability|null $signer Independent chat signer.
	 */
	public function __construct(
		private readonly Conversations $conversations,
		private readonly Thread $thread,
		private readonly PageContext $pages,
		private readonly UserContext $users,
		private readonly string $service,
		?ChatCapability $signer = null
	) {
		$this->signer = $signer ?? new ChatCapability( self::setting( 'LINKER_GENIE_CHAT_SECRET' ) );
	}

	/** Register callbacks whose credentials are checked in the handler before any lookup. */
	public function register(): void {
		$handoff = new ChatHandoff( $this->conversations, $this->thread, $this->pages, $this->signer );
		foreach ( array(
			'session-cap' => array( $this, 'session' ),
			'context'     => array( $this, 'context' ),
			'commit'      => array( $this, 'commit' ),
			'draft'       => array( $this, 'draft' ),
			'handoff'     => array( $handoff, 'send' ),
			'chat'        => array( $this, 'chat' ),
		) as $path => $callback ) {
			register_rest_route(
				self::NS,
				self::PREFIX . $path,
				array(
					'methods'             => 'POST',
					'callback'            => $callback,
					'permission_callback' => '__return_true',
				)
			);
		}
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_stream' ), 100, 3 );
	}

	/** Read the site's own configuration.
	 *
	 * @param string $name WordPress constant or deployment environment setting.
	 */
	private static function setting( string $name ): string {
		return defined( $name ) ? (string) constant( $name ) : (string) getenv( $name );
	}

	/**
	 * Browser interaction only. No model call and no private credential in the response.
	 *
	 * @param WP_REST_Request $request Same-origin request.
	 */
	public function session( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! class_exists( SessionEndpoint::class ) || ! SessionEndpoint::same_origin( $request ) ) {
			return self::error( 403 );
		}
		if ( '' === $this->service || strlen( $request->get_body() ) > 32768 ) {
			return self::error( 503 );
		}
		$address = hash_hmac( 'sha256', FormGuard::address(), wp_salt( 'auth' ) );
		if ( ! ( new RateLimit( 'chat_session', 60, 60 ) )->take( $address ) ) {
			return self::error( 429 );
		}
		$identity = Identity::current();
		if ( $identity instanceof WP_Error ) {
			return $identity;
		}
		$id = $request->get_param( 'conversation_id' ) ?? 0;
		if ( ! is_int( $id ) || $id < 0 ) {
			return self::error( 400 );
		}
		if ( $id > 0 && ! $this->conversations->activate( $id ) ) {
			return self::error( 404 );
		}
		$id  = $id > 0 ? $id : $this->conversations->current_id();
		$uid = get_current_user_id();
		if ( ! self::owned( $id, $uid ) || ! $this->conversations->may_use( $id ) ) {
			return self::error( 403 );
		}
		$locale = 'de' === $request->get_param( 'locale' ) ? 'de' : 'en';
		$now    = time();
		$token  = $this->signer->issue( $id, $uid, PublicationGuard::sees_prices(), $locale, '' !== $identity->account ? $identity->account : $identity->browser, $now );
		$claims = $this->signer->verify( $token, $now );
		if ( null === $claims ) {
			return self::error( 503 );
		}
		$page = $this->pages->sanitize( $request->get_param( 'page' ) );
		if ( isset( $page['url'] ) ) {
			$page['url'] = self::page_url( $page['url'] );
		}
		$draft = $this->pages->draft_lines();
		if ( 'draft' === $page['type'] ) {
			$page['draft_ids']   = array_column( $draft, 'product_id' );
			$page['draft_lines'] = $draft;
		}
		$context  = array(
			'page_context' => $page,
			'draft'        => $draft,
			'digest'       => hash( 'sha256', $token ),
		);
		$planning = ( new GenieContext() )->read( $request, $page, $locale );
		if ( null !== $planning ) {
			$context['planning_context'] = $planning;
		}
		if ( $uid > 0 ) {
			// WordPress stores only the SHA-256 verifier. Never copy a session cookie to a callback.
			$context['session'] = hash( 'sha256', wp_get_session_token() );
		}
		if ( ! set_transient( 'linker_genie_cap_' . $claims['jti'], $context, ChatCapability::TTL ) ) {
			return self::error( 503 );
		}
		$revision = '';
		if ( array() !== $this->thread->read( $id )['messages'] ) {
			try {
				$revision = Publication::catalog()['source_revision'];
			} catch ( \RuntimeException $error ) {
				return PublicationGuard::refused( 503 );
			}
		}
		return SessionEndpoint::private_response(
			array(
				'cap'             => $token,
				'conversation_id' => $id,
				'expires_at'      => $claims['exp'],
				'stream_url'      => rest_url( self::NS . self::PREFIX . 'chat' ),
				'messages'        => $this->thread->ui_messages( $id, $revision, $locale ),
				'email'           => $uid > 0 ? (string) wp_get_current_user()->user_email : '',
				'draft'           => self::names( $draft ),
				'contacts'        => ContactRequest::cards( $id ),
				'inquiries'       => InquiryRequest::cards( $id ),
			)
		);
	}

	/**
	 * Private account authority and canonical history at the start of a turn.
	 *
	 * @param WP_REST_Request $request Authenticated service request.
	 */
	public function context( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->service_call( $request, false );
	}

	/**
	 * Called before sending the finish event. The service sends one new pair only.
	 *
	 * @param WP_REST_Request $request Authenticated service request.
	 */
	public function commit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->service_call( $request, true );
	}

	/**
	 * Re-read the current post owner, session and account price permission on both calls.
	 * Session revocation, login claims and deletion all invalidate outstanding tickets.
	 *
	 * @param WP_REST_Request $request Service callback.
	 * @param bool            $commit Write a completed service answer.
	 */
	private function service_call( WP_REST_Request $request, bool $commit ): WP_REST_Response|WP_Error {
		if ( '' === $this->service || ! hash_equals( $this->service, (string) $request->get_header( Proxy::TOKEN_HEADER ) ) ) {
			return self::error( 403 );
		}
		$token  = (string) $request->get_header( ChatCapability::HEADER );
		$claims = $this->signer->verify( $token, time() );
		if ( null === $claims ) {
			return self::error( 403 );
		}
		$id      = $claims['conv_id'];
		$uid     = $claims['uid'];
		$context = get_transient( 'linker_genie_cap_' . $claims['jti'] );
		if ( ! is_array( $context ) || ! hash_equals( (string) ( $context['digest'] ?? '' ), hash( 'sha256', $token ) ) || ! self::owned( $id, $uid ) ) {
			return self::error( 403 );
		}
		if ( $uid > 0 ) {
			$sessions = get_user_meta( $uid, 'session_tokens', true );
			if ( ! is_array( $sessions ) || ( $sessions[ $context['session'] ?? '' ]['expiration'] ?? 0 ) <= time() ) {
				return self::error( 403 );
			}
		}
		$previous = get_current_user_id();
		try {
			wp_set_current_user( $uid );
			if ( get_current_user_id() !== $uid || PublicationGuard::sees_prices() !== $claims['sees_prices'] ) {
				return self::error( 403 );
			}
			$manifest = Publication::manifest();
			if ( $commit ) {
				return $this->store( $request, $id, $manifest['source_revision'] );
			}
			unset( $context['digest'], $context['session'] );
			$context['publication']  = $manifest + array( 'revision_check' => 1 );
			$context['user_context'] = $this->users->mint();
			$context['messages']     = $this->thread->ui_messages( $id, $manifest['source_revision'] );
			$context['readings']     = $this->thread->readings( $id );
			return SessionEndpoint::private_response( $context );
		} catch ( \RuntimeException $error ) {
			return PublicationGuard::refused( 503 );
		} finally {
			wp_set_current_user( $previous );
		}
	}

	/**
	 * Commit only a current complete pair. Attachment bytes never enter post meta.
	 *
	 * @param WP_REST_Request $request Service callback.
	 * @param int             $id Verified conversation.
	 * @param string          $revision Fresh authority.
	 */
	private function store( WP_REST_Request $request, int $id, string $revision ): WP_REST_Response|WP_Error {
		if ( '' === $revision || $revision !== $request->get_param( 'source_revision' ) ) {
			return PublicationGuard::refused();
		}
		$user      = $request->get_param( 'user' );
		$assistant = $request->get_param( 'assistant' );
		$readings  = $request->get_param( 'readings' ) ?? array();
		$turn      = $request->get_param( 'turn_id' ) ?? 0;
		if ( ! is_array( $user ) || ! is_array( $assistant ) || ! is_int( $turn ) || ! is_array( $readings ) || ! array_is_list( $readings ) || count( $readings ) > Thread::READINGS_LIMIT || strlen( $request->get_body() ) > 2 * MB_IN_BYTES ) {
			return self::error( 400 );
		}
		foreach ( $readings as $reading ) {
			if ( ! is_array( $reading ) || ! is_string( $reading['id'] ?? null ) || isset( $reading['data'] ) || isset( $reading['base64'] ) || isset( $reading['url'] ) ) {
				return self::error( 400 );
			}
		}
		if ( ! $this->thread->append( $id, $user, $assistant, $revision, $readings, $turn ) ) {
			return self::error( 409 );
		}
		$first = $this->thread->read( $id )['messages'][0]['content'] ?? '';
		$this->conversations->title_from_first_message( $id, mb_substr( sanitize_text_field( $first ), 0, 80 ) );
		return SessionEndpoint::private_response( array( 'ok' => true ) );
	}

	/**
	 * Sign the current saved offer, then hand it to the existing atomic Woo writer.
	 *
	 * @param WP_REST_Request $request Customer clicked a committed card.
	 */
	public function draft( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$actions = new DraftActions();
		$allowed = $actions->permission( $request );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		$id      = $request->get_param( 'conversation_id' );
		$tool    = $request->get_param( 'tool_call_id' );
		$product = $request->get_param( 'product_id' ) ?? 0;
		if ( ! SessionEndpoint::same_origin( $request ) || ! is_int( $id ) || $id < 1 || ! is_string( $tool ) || '' === $tool || ! is_int( $product ) || $product < 0 || ! $this->conversations->may_use( $id ) ) {
			return self::error( 403 );
		}
		try {
			$manifest = Publication::catalog();
		} catch ( \RuntimeException $error ) {
			return PublicationGuard::refused( 503 );
		}
		$items = $this->thread->draft_items( $id, $tool, $product, $manifest['source_revision'] );
		if ( array() === $items ) {
			return DraftProof::changed();
		}
		$proof = ( new DraftProof() )->offer( $items, $manifest );
		if ( $proof instanceof WP_Error ) {
			return $proof;
		}
		$request->set_param( 'proof', $proof );
		$reply = $actions->draft( $request );
		if ( $reply instanceof WP_REST_Response ) {
			$lines = self::names( $this->pages->draft_lines() );
			$reply->set_data( array( 'items' => array_map( static fn( array $line ): array => array( 'id' => $line['product_id'] ) + $line, $lines ) ) );
		}
		return $reply;
	}

	/**
	 * Relay an authorized turn to the private service. Inline the native context
	 * to avoid a second WordPress bootstrap before the first answer token.
	 *
	 * @param WP_REST_Request $request Same-origin UIMessage input.
	 */
	public function chat( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$token  = (string) $request->get_header( ChatCapability::HEADER );
		$claims = $this->signer->verify( $token, time(), true );
		if ( null === $claims || get_current_user_id() !== $claims['uid'] || ! SessionEndpoint::same_origin( $request ) ) {
			return self::error( 403 );
		}
		if ( strlen( $request->get_body() ) > 20 * MB_IN_BYTES ) {
			return self::error( 413 );
		}
		$base   = rtrim( (string) get_option( Proxy::OPTION, '' ), '/' );
		$origin = untrailingslashit( (string) get_option( 'home' ) );
		if ( '' === $this->service || ! ChatStream::target( $base ) || ! function_exists( 'curl_init' ) ) {
			return self::error( 503 );
		}
		if ( 'genie:probe' === $claims['scope'] ) {
			if ( $request->get_header( 'origin' ) !== $origin ) {
				return self::error( 403 );
			}
			$input = array(
				'id'       => 'probe',
				'messages' => array(
					array(
						'role'  => 'user',
						'id'    => $claims['jti'],
						'parts' => array(
							array(
								'type' => 'text',
								'text' => 'saj',
							),
						),
					),
				),
			);
			try {
				$context = array(
					'publication'  => Publication::manifest() + array( 'revision_check' => 1 ),
					'page_context' => array( 'type' => 'home' ),
					'draft'        => array(),
					'messages'     => array(),
					'readings'     => array(),
					'user_context' => '',
				);
			} catch ( \RuntimeException $error ) {
				return PublicationGuard::refused( 503 );
			}
		} else {
			$identity = Identity::current();
			if ( ! $identity instanceof Identity || ! hash_equals( $claims['subject'], '' !== $identity->account ? $identity->account : $identity->browser ) || ! $this->conversations->may_use( $claims['conv_id'] ) ) {
				return self::error( 403 );
			}
			$address = hash_hmac( 'sha256', FormGuard::address(), wp_salt( 'auth' ) );
			if ( ! ( new RateLimit( 'chat_ip', 20, 60 ) )->take( $address ) || ! ( new RateLimit( 'chat_subject', 20, 60 ) )->take( $claims['subject'] ) ) {
				return self::error( 429 );
			}
			$input = json_decode( $request->get_body(), true, 64 );
			if ( ! is_array( $input ) ) {
				return self::error( 400 );
			}
			$internal = new WP_REST_Request( 'POST' );
			$internal->set_header( ChatCapability::HEADER, $token );
			$internal->set_header( Proxy::TOKEN_HEADER, $this->service );
			$read = $this->context( $internal );
			if ( $read instanceof WP_Error ) {
				return $read;
			}
			$context          = $read->get_data();
			$context['draft'] = $this->pages->draft_lines();
			if ( 'draft' === $context['page_context']['type'] ) {
				$context['page_context']['draft_lines'] = $context['draft'];
				$context['page_context']['draft_ids']   = array_column( $context['draft'], 'product_id' );
			}
		}
		$body = ChatStream::payload( $input, $context, $claims['locale'] );
		if ( null === $body ) {
			return self::error( 400 );
		}
		$parts = $body['messages'][0]['parts'];
		$query = 1 === count( $parts ) && is_string( $parts[0]['text'] ?? null ) ? mb_strtolower( trim( $parts[0]['text'] ) ) : '';
		if ( '' !== $query && mb_strlen( $query ) <= 80 ) {
			foreach ( $context['publication']['products'] as $product ) {
				if ( mb_strtolower( (string) ( $product['brand'] ?? '' ) ) === $query ) {
					// Share the initial publication read, but let SearchProducts perform
					// its normal second, fresh check before releasing the selected rows.
					$initial                                  = true;
					$source                                   = new PublicationData(
						static function () use ( &$initial, $context ): array {
							if ( $initial ) {
								$initial = false;
								return $context['publication'];
							}
							return Publication::catalog();
						}
					);
					$body['server_context']['brand_query']    = $query;
					$body['server_context']['brand_products'] = ( new SearchProducts( $source ) )->execute(
						array(
							'brand' => $query,
							'lang'  => $claims['locale'],
							'limit' => 3,
						)
					);
					break;
				}
			}
		}
		$wire = wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $wire ) ) {
			return self::error( 400 );
		}
		$reply = new WP_REST_Response( new ChatStream( $base, $origin, $this->service, $token, $wire ) );
		$reply->header( 'Content-Type', 'text/event-stream; charset=utf-8' );
		$reply->header( 'x-vercel-ai-ui-message-stream', 'v1' );
		return $reply;
	}

	/**
	 * Emit the authenticated stream after WordPress has finalized its response.
	 *
	 * @param mixed           $served Whether another handler served this request.
	 * @param mixed           $response Current response.
	 * @param WP_REST_Request $request Original request.
	 */
	public function serve_stream( mixed $served, mixed $response, WP_REST_Request $request ): bool {
		if ( ! $served && '/' . self::NS . self::PREFIX . 'chat' === strtolower( $request->get_route() ) && $response instanceof WP_REST_Response && 200 === $response->get_status() && $response->get_data() instanceof ChatStream ) {
			$response->get_data()->output();
			return true;
		}
		return (bool) $served;
	}

	/**
	 * Resolve a read-only draft summary in Woo, separate from a write proof.
	 *
	 * @param list<array{product_id:int,quantity:int}> $lines Canonical draft.
	 * @return list<array{product_id:int,quantity:int,name:string,sku:string}>
	 */
	private static function names( array $lines ): array {
		$out = array();
		foreach ( $lines as $line ) {
			$product = wc_get_product( $line['product_id'] );
			if ( $product instanceof \WC_Product ) {
				$out[] = $line + array(
					'name' => (string) $product->get_name(),
					'sku'  => (string) $product->get_sku(),
				);
			}
		}
		return $out;
	}

	/**
	 * Re-evaluate ownership independently of the browser's selected conversation.
	 *
	 * @param int $id Conversation post.
	 * @param int $uid Verified principal.
	 */
	private static function owned( int $id, int $uid ): bool {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof \WP_Post && Conversations::POST_TYPE === $post->post_type && 'private' === $post->post_status && $uid === (int) $post->post_author;
	}

	/**
	 * Keep only the canonical site path. Discard credentials, queries and fragments.
	 *
	 * @param mixed $url Customer page.
	 */
	public static function page_url( mixed $url ): string {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\\\\]/', $url ) || ! SelectionContext::same_origin( $url ) ) {
			return '';
		}
		return esc_url_raw( (string) preg_replace( '/[?#].*$/', '', $url ) );
	}

	/**
	 * Keep refusal codes independent of the identifier supplied.
	 *
	 * @param int $status HTTP status.
	 */
	public static function error( int $status ): WP_Error {
		return new WP_Error( 'linker_genie_chat_' . $status, 'Genie request unavailable.', array( 'status' => $status ) );
	}
}
