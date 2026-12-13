<?php
/**
 * Tests for the REST proxy to the Genie service.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\Attachments;
use Linker\Tools\Genie\ContactRequest;
use Linker\Tools\Genie\InquiryRequest;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\Proxy;
use Linker\Tools\Genie\PublicationGuard;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Tests for Proxy.
 *
 * @covers \Linker\Tools\Genie\Proxy
 */
final class ProxyTest extends TestCase {

	/**
	 * Without the option there is no service to talk to.
	 */
	public function test_turn_fails_closed_without_a_service_url(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => '' ) );

		$result = $this->proxy()->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_unconfigured', $result->get_error_code() );
		$this->assertSame( 503, $result->get_error_data( 'linker_genie_unconfigured' )['status'] );
		$this->assertConditionsMet();
	}

	/**
	 * Without the shared service token there is no Genie either: the
	 * service refuses every call without it (#236, review item 5).
	 */
	public function test_turn_fails_closed_without_the_shared_token(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$called = false;

		$result = $this->proxy(
			static function () use ( &$called ): string {
				$called = true;
				return '';
			},
			null,
			false,
			''
		)->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_unconfigured', $result->get_error_code() );
		$this->assertFalse( $called );
	}

	/**
	 * The first upload can still be in progress. Every conversation deletion
	 * reaches the authenticated service, even before the first reading lands.
	 */
	public function test_deleting_a_conversation_purges_its_readings_in_the_service(): void {
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890/' ) );
		WP_Mock::userFunction( 'is_wp_error', array( 'return' => static fn( $thing ): bool => $thing instanceof WP_Error ) );
		WP_Mock::userFunction(
			'get_post_type',
			array( 'return' => static fn( int $id ): string => in_array( $id, array( 51, 52, 53 ), true ) ? Conversations::POST_TYPE : 'post' )
		);
		$calls  = array();
		$thread = new RecordingThread();
		$proxy  = $this->proxy(
			static function ( string $url, array $body, array $headers ) use ( &$calls ): int {
				unset( $body );
				$calls[] = array( $url, $headers );
				return 200;
			},
			$thread
		);

		$proxy->forget( 52 );
		$this->assertSame(
			array( array( 'http://127.0.0.1:8890/assistant/conversation/52/forget', array( Proxy::TOKEN_HEADER => 'token' ) ) ),
			$calls
		);

		$proxy->forget( 53 );
		$thread->kept_readings = array(
			array(
				'id'   => 'att1',
				'kind' => 'nameplate',
			),
		);
		$proxy->forget( 7 );
		$proxy->forget( 51 );

		$this->assertSame(
			array(
				array( 'http://127.0.0.1:8890/assistant/conversation/52/forget', array( Proxy::TOKEN_HEADER => 'token' ) ),
				array( 'http://127.0.0.1:8890/assistant/conversation/53/forget', array( Proxy::TOKEN_HEADER => 'token' ) ),
				array( 'http://127.0.0.1:8890/assistant/conversation/51/forget', array( Proxy::TOKEN_HEADER => 'token' ) ),
			),
			$calls
		);
	}

	/**
	 * The turn carries the conversation, the normalized locale and the page
	 * context; the service's SSE comes back with the conversation ID.
	 */
	public function test_turn_posts_the_context_and_returns_the_stream(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		// The URL and body the fetch double received.
		$caught  = array( '', array() );
		$fetch   = static function ( string $url, array $body ) use ( &$caught ) {
			$caught = array( $url, $body );
			return "event: meta\ndata: {}\n\n";
		};
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'hi',
				),
			)
		);
		$request->set_param( 'locale', 'de-DE' );
		$request->set_param(
			'page',
			array(
				'type'       => 'product',
				'product_id' => 3555,
			)
		);

		$result = $this->proxy( $fetch )->turn( $request );

		$this->assertNotInstanceOf( WP_Error::class, $result );
		$raw  = $result->get_data();
		$data = is_array( $raw ) ? $raw : array();
		$this->assertSame( 'http://127.0.0.1:8890/assistant/turn', $caught[0] );
		$this->assertSame( '51', $caught[1]['conversation_id'] );
		$this->assertSame( 'de', $caught[1]['locale'] );
		$this->assertSame(
			array(
				'type'       => 'product',
				'product_id' => 3555,
			),
			$caught[1]['page_context']
		);
		$this->assertFalse( $caught[1]['user']['logged_in'] );
		$this->assertSame( "event: meta\ndata: {}\n\n", $data['stream'] );
		$this->assertSame( 51, $data['conversation_id'] );
		$this->assertConditionsMet();
	}

	/**
	 * Only the last finished answer can supply card quantities for a follow-up.
	 *
	 * @dataProvider previous_card_answers
	 *
	 * @param string          $previous_role Role immediately before the new question.
	 * @param string          $previous_text Submitted text at that position.
	 * @param bool            $cards         Whether the stored answer displayed cards.
	 * @param bool            $done          Whether the stored answer finished.
	 * @param array<int, int> $expected      Card quantities sent to Genie.
	 * @param bool            $stale         Whether this tab still shows the earlier identical answer.
	 * @param bool            $capable       Whether the answering service advertised support.
	 */
	public function test_turn_uses_only_the_previous_stored_card_answer( string $previous_role, string $previous_text, bool $cards, bool $done, array $expected, bool $stale = false, bool $capable = true ): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$thread  = new RecordingThread();
		$stream  = $capable ? "event: meta\ndata: {\"accepts_previous_card_quantities\":true}\n\n" : "event: meta\ndata: {}\n\n";
		$stream .= "event: block\ndata: {\"type\":\"text\",\"text\":\"These options fit.\"}\n\n";
		if ( $cards ) {
			$stream .= "event: block\ndata: {\"type\":\"cards\",\"product_ids\":[31,32,33,34],\"quantities\":{\"31\":4,\"32\":0,\"99\":8}}\n\n";
			$stream .= "event: block\ndata: {\"type\":\"action\",\"name\":\"add_to_draft\",\"args\":{\"product_id\":34,\"quantity\":2}}\n\n";
			$stream .= "event: block\ndata: {\"type\":\"cards\",\"product_ids\":[35]}\n\n";
		}
		$thread->stored['stream']   = $stream . ( $done ? "event: done\ndata: {}\n\n" : '' );
		$messages                   = array(
			array(
				'role'    => 'user',
				'content' => 'Which batteries fit?',
			),
			array(
				'role'    => 'assistant',
				'content' => 'These options fit.',
			),
			array(
				'role'    => 'user',
				'content' => 'And for my inverter?',
			),
		);
		$thread->stored['messages'] = $messages;
		if ( $stale ) {
			$messages = array_slice( $messages, 0, 1 );
		}
		$messages[] = array(
			'role'    => $previous_role,
			'content' => $previous_text,
		);
		$messages[] = array(
			'role'    => 'user',
			'content' => 'Two of those.',
		);
		$request    = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param( 'messages', $messages );
		$request->set_param( 'previous_card_quantities', array( 99 => 8 ) );
		$caught = array();
		$fetch  = static function ( string $url, array $body ) use ( &$caught ): string {
			$caught = $body;
			return "event: done\ndata: {}\n\n";
		};
		$this->proxy( $fetch, $thread )->turn( $request );
		$this->assertSame( '51', $caught['conversation_id'] );
		if ( array() === $expected ) {
			$this->assertArrayNotHasKey( 'previous_card_quantities', $caught );
		} else {
			$this->assertSame( $expected, $caught['previous_card_quantities'] );
		}
	}

	/**
	 * Submitted histories and the options available for their follow-up.
	 *
	 * @return array<string, array{string, string, bool, bool, array<int, int>, 5?: bool, 6?: bool}>
	 */
	public static function previous_card_answers(): array {
		return array(
			'completed card answer' => array(
				'assistant',
				"These\noptions fit.",
				true,
				true,
				array(
					31 => 4,
					32 => 0,
					33 => 1,
					34 => 2,
				),
			),
			'legacy card answer'    => array( 'assistant', 'These options fit.', true, true, array(), false, false ),
			'stale identical text'  => array( 'assistant', 'These options fit.', true, true, array(), true ),
			'older text matches'    => array( 'assistant', 'Different answer.', true, true, array() ),
			'intervening user'      => array( 'user', 'These options fit.', true, true, array() ),
			'answer without cards'  => array( 'assistant', 'These options fit.', false, true, array() ),
			'incomplete stream'     => array( 'assistant', 'These options fit.', true, false, array() ),
		);
	}

	/**
	 * A turn's files ride apart from its messages (#236): checked, sent to
	 * the service in `attachments`, never into the thread the proxy keeps;
	 * the conversation's earlier readings go with them.
	 */
	public function test_turn_sends_checked_files_and_the_conversations_readings(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::userFunction( 'wp_basename', array( 'return' => static fn( string $path ): string => basename( $path ) ) );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		$caught                = array();
		$sent                  = array();
		$fetch                 = static function ( string $url, array $body, array $headers ) use ( &$caught, &$sent ) {
			unset( $url );
			$caught = $body;
			$sent   = $headers;
			return "event: meta\ndata: {}\n\nevent: attachment\ndata: {\"id\":\"att2\",\"match\":\"exact\"}\n\n"
				. "event: reading\ndata: {\"id\":\"att2\",\"name\":\"plate.jpg\",\"kind\":\"nameplate\",\"text\":\"Model: H2-10K-T3\"}\n\n"
				. "event: done\ndata: {\"ok\":true}\n\n";
		};
		$thread                = new RecordingThread();
		$thread->kept_readings = array(
			array(
				'id'   => 'att1',
				'name' => 'datasheet.pdf',
				'kind' => 'document',
				'text' => 'page 1',
			),
		);
		$photo                 = base64_encode( "\xFF\xD8\xFFjpeg" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the wire format.
		$request               = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Attached: plate.jpg',
				),
			)
		);
		$request->set_param(
			'attachments',
			array(
				array(
					'name' => 'plate.jpg',
					'type' => 'image/jpeg',
					'data' => $photo,
				),
			)
		);

		$result = $this->proxy( $fetch, $thread, true )->turn( $request );

		$this->assertNotInstanceOf( WP_Error::class, $result );
		$this->assertSame(
			array(
				array(
					'name' => 'plate.jpg',
					'type' => 'image/jpeg',
					'data' => $photo,
				),
			),
			$caught['attachments']
		);
		$this->assertSame( 'att1', $caught['readings'][0]['id'] );
		$this->assertSame( array( Proxy::TOKEN_HEADER => 'token' ), $sent );
		$this->assertNotNull( $thread->recorded );
		$this->assertNotContains( $photo, array_column( $thread->recorded['messages'], 'content' ) );
		// The stream is split once: the store gets the reading, the stored
		// stream and the browser's the card.
		$this->assertSame( 'att2', $thread->recorded['readings'][0]['id'] );
		$this->assertStringNotContainsString( 'event: reading', $thread->recorded['stream'] );
		// The browser gets the card, not the reading's text.
		$raw    = $result->get_data();
		$stream = is_array( $raw ) ? (string) $raw['stream'] : '';
		$this->assertStringContainsString( 'event: attachment', $stream );
		$this->assertStringNotContainsString( 'event: reading', $stream );
		$this->assertStringContainsString( 'event: done', $stream );
	}

	/**
	 * A refused file reaches no service and opens no conversation.
	 */
	public function test_a_refused_file_never_reaches_the_service(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		$fetched = false;
		$fetch   = static function () use ( &$fetched ) {
			$fetched = true;
			return '';
		};
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param( 'messages', array() );
		$request->set_param(
			'attachments',
			array(
				array(
					'name' => 'x.exe',
					'type' => 'image/jpeg',
					'data' => base64_encode( 'MZ program' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the wire format.
				),
			)
		);

		$result = $this->proxy( $fetch, null, true )->turn( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_attachment_type', $result->get_error_code() );
		$this->assertFalse( $fetched );
	}

	/**
	 * Whether the account is approved comes from the site's one price rule
	 * (linker-commerce answers `linker_commerce_visitor_sees_prices`, #242),
	 * never from being signed in: a signed-in pending or restricted account
	 * is not approved, and without linker-commerce nobody is.
	 *
	 * @testWith [true, true, true]
	 *           [true, false, false]
	 *           [false, false, false]
	 *           [true, null, false]
	 *
	 * @param bool      $logged_in Whether the visitor is signed in.
	 * @param bool|null $rule      The rule's answer; null when no plugin answers.
	 * @param bool      $partner   The `partner` the service receives.
	 */
	public function test_turn_sends_whether_the_account_sees_prices( bool $logged_in, ?bool $rule, bool $partner ): void {
		$this->wp_functions( $logged_in );
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		if ( null !== $rule ) {
			$this->price_rule_says( $rule );
		}
		$caught  = array();
		$fetch   = static function ( string $url, array $body ) use ( &$caught ) {
			unset( $url );
			$caught = $body;
			return "event: meta\ndata: {}\n\n";
		};
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param( 'messages', array() );

		$this->proxy( $fetch )->turn( $request );

		$this->assertSame( $logged_in, $caught['user']['logged_in'] );
		$this->assertSame( $partner, $caught['user']['partner'] );
	}

	/**
	 * The page the browser names is checked key by key (#234); a solution
	 * draft's products are read from the visitor's own draft, as English
	 * posts, whatever the browser sent.
	 */
	public function test_turn_sends_the_checked_page_and_the_visitors_draft(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'wc_load_cart', array( 'times' => 1 ) );
		$cart = new class() {
			/**
			 * Lines of the draft: a German product and an English one, with the
			 * cart quantity the handoff already reads.
			 *
			 * @return list<array{product_id: int, quantity: int}>
			 */
			public function get_cart(): array {
				return array(
					array(
						'product_id' => 6741,
						'quantity'   => 2,
					),
					array(
						'product_id' => 2003,
						'quantity'   => 1,
					),
				);
			}
		};
		WP_Mock::userFunction( 'WC', array( 'return' => (object) array( 'cart' => $cart ) ) );
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'return' => static fn( int $id ): int => 6741 === $id ? 4107 : $id,
			)
		);
		$caught  = array();
		$fetch   = static function ( string $url, array $body ) use ( &$caught ) {
			unset( $url );
			$caught = $body;
			return "event: done\ndata: {}\n\n";
		};
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Check my draft',
				),
			)
		);
		$request->set_param(
			'page',
			array(
				'type'        => 'draft',
				'url'         => 'https://de-linker.test/de/warenkorb/',
				'title'       => 'Lösungsentwurf',
				'draft_ids'   => array( 1, 2, 3 ),
				'draft_lines' => array(
					array(
						'product_id' => 1,
						'quantity'   => 99,
					),
				),
				'extra'       => 'dropped',
			)
		);

		$this->proxy( $fetch )->turn( $request );

		$this->assertSame(
			array(
				'type'        => 'draft',
				'url'         => 'https://de-linker.test/de/warenkorb/',
				'title'       => 'Lösungsentwurf',
				'draft_ids'   => array( 4107, 2003 ),
				'draft_lines' => array(
					array(
						'product_id' => 4107,
						'quantity'   => 2,
					),
					array(
						'product_id' => 2003,
						'quantity'   => 1,
					),
				),
			),
			$caught['page_context']
		);
		$this->assertConditionsMet();
	}

	/**
	 * An upstream failure maps to a 502, not to the raw service error.
	 */
	public function test_turn_maps_an_upstream_error(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$fetch = static fn() => new WP_Error( 'http_request_failed', 'timed out' );

		$result = $this->proxy( $fetch )->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_upstream', $result->get_error_code() );
		$this->assertConditionsMet();
	}

	/**
	 * `en` when nothing says German.
	 */
	public function test_locale_defaults_to_english(): void {
		$proxy      = new Proxy(
			new class() extends Conversations {
				/**
				 * Always the same conversation.
				 */
				public function current_id(): int {
					return 1;
				}
			}
		);
			$method = new \ReflectionMethod( $proxy, 'locale' );

		$this->assertSame( 'en', $method->invoke( $proxy, null ) );
		$this->assertSame( 'de', $method->invoke( $proxy, 'de_DE_formal' ) );
	}

	/**
	 * A vote is forwarded to the service's log of the same turn.
	 */
	public function test_vote_forwards_to_the_service(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$caught  = array( '', array() );
		$fetch   = static function ( string $url, array $body ) use ( &$caught ): int {
			$caught = array( $url, $body );
			return 200;
		};
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn/41/vote' );
		$request->set_param( 'id', 41 );
		$request->set_param( 'vote', -1 );

		$result = $this->proxy( $fetch )->vote( $request );

		$this->assertNotInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'http://127.0.0.1:8890/turn/41/vote', $caught[0] );
		$this->assertSame( array( 'vote' => -1 ), $caught[1] );
		$this->assertSame( array( 'ok' => true ), $result->get_data() );
		$this->assertConditionsMet();
	}

	/**
	 * An unknown turn maps to 404, an unreachable service to 502.
	 */
	public function test_vote_maps_the_upstream_statuses(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn/41/vote' );
		$request->set_param( 'id', 41 );
		$request->set_param( 'vote', 1 );

		$missing = $this->proxy( static fn(): int => 404 )->vote( $request );
		$this->assertInstanceOf( WP_Error::class, $missing );
		$this->assertSame( 'linker_genie_turn', $missing->get_error_code() );
		$this->assertSame( 404, $missing->get_error_data( 'linker_genie_turn' )['status'] );

		$dead = $this->proxy( static fn() => new WP_Error( 'http_request_failed', 'timed out' ) )->vote( $request );
		$this->assertInstanceOf( WP_Error::class, $dead );
		$this->assertSame( 'linker_genie_upstream', $dead->get_error_code() );
		$this->assertConditionsMet();
	}

	/**
	 * Without the option there is no service to talk to.
	 */
	public function test_vote_fails_closed_without_a_service_url(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => '' ) );

		$result = $this->proxy()->vote( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn/41/vote' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_unconfigured', $result->get_error_code() );
		$this->assertConditionsMet();
	}

	/**
	 * A valid answer plus current-publication reads can exceed the old HTTP cutoff.
	 * The HTTP adapter must still receive and record it within the native lease.
	 */
	public function test_turn_receives_a_valid_upstream_after_the_previous_http_cutoff(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Wire fixture.
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'fixture-native-turn-budget' ) );
		$stream = "event: meta\ndata: {}\n\nevent: done\ndata: {\"ok\":true}\n\n";
		WP_Mock::userFunction(
			'wp_remote_post',
			array(
				'return' => static function ( string $url, array $args ) use ( $stream ): array|WP_Error {
					unset( $url );
					// The observed public curl deadline was 60.001 s. Model the
					// native adapter's timeout for a legitimate 65-second reply.
					if ( $args['timeout'] <= 65 ) {
						return new WP_Error( 'http_request_failed', 'upstream deadline elapsed' );
					}
					self::assertLessThanOrEqual( 90, $args['timeout'], 'The native resource operation remains bounded.' );
					return array( 'body' => $stream );
				},
			)
		);
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code', array( 'return' => 200 ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_body', array( 'return' => $stream ) );
		$thread                           = new RecordingThread();
		$previous                         = $_COOKIE;
		$_COOKIE['linker_public_browser'] = str_repeat( 'a', 32 );
		try {
			$answer = $this->proxy( null, $thread )->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );
		} finally {
			$_COOKIE = $previous;
		}
		$this->assertInstanceOf( WP_REST_Response::class, $answer );
		$this->assertSame( $stream, $answer->get_data()['stream'] );
		$this->assertNotNull( $thread->recorded );
		$this->assertSame( $stream, $thread->recorded['stream'] );
	}

	/**
	 * A rollback between the card answer and its follow-up rejects only the new field.
	 *
	 * @dataProvider rollback_errors
	 * @param string $errors Legacy FastAPI response body.
	 * @param bool   $recover Whether the response proves this field alone was refused.
	 */
	public function test_card_follow_up_after_service_rollback( string $errors, bool $recover ): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Wire fixture.
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'fixture' ) );
		$thread                     = new RecordingThread();
		$thread->stored['messages'] = array(
			array(
				'role'    => 'user',
				'content' => 'Options?',
			),
		);
		$thread->stored['stream']   = "event: meta\ndata: {\"accepts_previous_card_quantities\":true}\n\nevent: block\ndata: {\"type\":\"text\",\"text\":\"These fit.\"}\n\nevent: block\ndata: {\"type\":\"cards\",\"product_ids\":[31]}\n\nevent: done\ndata: {}\n\n";
		$request                    = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array_merge(
				$thread->stored['messages'],
				array(
					array(
						'role'    => 'assistant',
						'content' => 'These fit.',
					),
					array(
						'role'    => 'user',
						'content' => 'Two of those.',
					),
				)
			)
		);
		$calls  = array();
		$stream = "event: done\ndata: {\"ok\":true}\n\n";
		WP_Mock::userFunction(
			'wp_remote_post',
			array(
				'return' => static function ( string $url, array $args ) use ( &$calls, $errors, $stream ): array {
					$calls[] = $args;
					return 1 === count( $calls ) ? array( 422, $errors ) : array( 200, $stream );
				},
			)
		);
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code', array( 'return' => static fn( $response ) => $response[0] ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_body', array( 'return' => static fn( $response ) => $response[1] ) );
		$answer = $this->proxy( null, $thread )->turn( $request );
		$first  = json_decode( $calls[0]['body'], true );
		$this->assertSame( array( 31 => 1 ), $first['previous_card_quantities'] );
		if ( $recover ) {
			$this->assertInstanceOf( WP_REST_Response::class, $answer );
			$this->assertNotNull( $thread->recorded );
			$this->assertSame( $stream, $thread->recorded['stream'] );
			$this->assertCount( 2, $calls );
			unset( $first['previous_card_quantities'] );
			$this->assertSame( $first, json_decode( $calls[1]['body'], true ) );
			$this->assertSame( $calls[0]['headers'], $calls[1]['headers'] );
			$this->assertLessThanOrEqual( $calls[0]['timeout'], $calls[1]['timeout'] );
		} else {
			$this->assertInstanceOf( WP_Error::class, $answer );
			$this->assertSame( 502, $answer->get_error_data()['status'] );
			$this->assertNull( $thread->recorded );
			$this->assertCount( 1, $calls );
		}
	}

	/**
	 * Validation failures returned before the turn runs.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function rollback_errors(): array {
		return array(
			'only unsupported field' => array( '{"detail":[{"type":"extra_forbidden","loc":["body","previous_card_quantities"]}]}', true ),
			'other invalid field'    => array( '{"detail":[{"type":"extra_forbidden","loc":["body","user","extra"]}]}', false ),
			'multiple errors'        => array( '{"detail":[{"type":"extra_forbidden","loc":["body","previous_card_quantities"]},{"type":"missing","loc":["body","messages"]}]}', false ),
		);
	}

	/**
	 * Native service transport preserves current-source status instead of a 502.
	 *
	 * @dataProvider publication_statuses
	 * @param int    $status Service status.
	 * @param string $detail Safe service reason.
	 * @param string $code Native shell reason.
	 */
	public function test_publication_status_survives_the_actual_http_transport( int $status, string $detail, string $code ): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Wire fixture.
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'fixture-native-source-status' ) );
		WP_Mock::userFunction( 'wp_remote_post', array( 'return' => array() ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code', array( 'return' => $status ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_body', array( 'return' => (string) wp_json_encode( array( 'detail' => $detail ) ) ) );
		$previous                         = $_COOKIE;
		$_COOKIE['linker_public_browser'] = str_repeat( 'a', 32 );
		try {
			$answer = $this->proxy()->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );
		} finally {
			$_COOKIE = $previous;
		}
		$this->assertInstanceOf( WP_Error::class, $answer );
		$this->assertSame( $status, $answer->get_error_data()['status'] );
		$this->assertSame( $code, $answer->get_error_code() );
	}

	/**
	 * Safe service reason/status pairs.
	 *
	 * @return list<array{int,string,string}>
	 */
	public static function publication_statuses(): array {
		return array( array( 409, 'publication_changed', 'linker_genie_publication_changed' ), array( 503, 'publication_unavailable', 'linker_genie_publication_unavailable' ) );
	}

	/**
	 * What linker-commerce's price rule answers the shell
	 * (`linker_commerce_visitor_sees_prices`, applied with false).
	 *
	 * @param bool $sees The rule's answer.
	 * @throws \LogicException When WP_Mock answers with another responder.
	 */
	private function price_rule_says( bool $sees ): void {
		$responder = WP_Mock::onFilter( 'linker_commerce_visitor_sees_prices' )->with( false );
		if ( ! $responder instanceof WP_Mock\Filter_Responder ) {
			throw new \LogicException( 'WP_Mock::onFilter() answers with a Filter_Responder.' );
		}
		$responder->reply( $sees );
	}

	/**
	 * WordPress functions every test path touches.
	 *
	 * @param bool $logged_in Whether a visitor is signed in.
	 */
	private function wp_functions( bool $logged_in = false ): void {
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => $logged_in ) );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 0 ) );
		// No plugin answers the price rule: the filter's own default comes back.
		$this->price_rule_says( false );
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn( $value ) => $value ) );
		WP_Mock::userFunction(
			'is_wp_error',
			array(
				'return' => static fn( $thing ): bool => $thing instanceof \WP_Error,
			)
		);
		WP_Mock::userFunction(
			'absint',
			array(
				'return' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
				WP_Mock::userFunction(
					'register_rest_route',
					array(
						'return' => static function (): void {},
					)
				);
	}

	/**
	 * A proxy whose conversations always answer 51.
	 *
	 * @param callable|null         $fetch  HTTP client.
	 * @param RecordingThread|null  $thread Conversation store; a recording one by default.
	 * @param bool                  $uploads Whether the turn may carry files.
	 * @param string                $token   The shared service token; '' for a site without one.
	 * @param PublicationGuard|null $publication Source permission fixture.
	 */
	private function proxy( ?callable $fetch = null, ?RecordingThread $thread = null, bool $uploads = false, string $token = 'token', ?PublicationGuard $publication = null ): Proxy {
		$conversations = new class() extends Conversations {
			/**
			 * Always the same conversation.
			 */
			public function current_id(): int {
				return 51;
			}

			/**
			 * The same id, and 0 without one — what the thread route reads.
			 */
			public function existing_id(): int {
				return 51;
			}

			/**
			 * The one conversation this double knows.
			 *
			 * @return list<array{id: int, title: string, updated: string}>
			 */
			public function list_for_visitor(): array {
				return array(
					array(
						'id'      => 51,
						'title'   => 'Which inverter fits?',
						'updated' => '2026-10-12 08:00:00',
					),
				);
			}

			/**
			 * Selects 51 and refuses anything else.
			 *
			 * @param int $id Conversation post ID.
			 */
			public function activate( int $id ): bool {
				return 51 === $id;
			}

			/**
			 * Opens 52.
			 */
			public function open(): int {
				return 52;
			}

			/**
			 * The real method reads the post. This double has no post.
			 *
			 * @param int    $id    Conversation post ID.
			 * @param string $title First message.
			 */
			public function title_from_first_message( int $id, string $title ): void {
				unset( $id, $title );
			}
		};
		return new Proxy(
			$conversations,
			$fetch,
			$thread ?? new RecordingThread(),
			null,
			null,
			null,
			// An allowance that never runs out: the limit has its own tests.
			$uploads ? new Attachments( static fn(): bool => true ) : null,
			$token,
			$publication ?? new FixturePublication()
		);
	}

	/**
	 * A signed-in visitor naming another visitor's unowned conversation is
	 * refused on the thread read, the select, and the turn. The turn must
	 * not open a conversation in its place.
	 */
	public function test_a_signed_in_visitor_is_refused_anothers_unowned_conversation(): void {
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 7 ) );
		$this->price_rule_says( false );
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn( $value ) => $value ) );
		WP_Mock::userFunction(
			'is_wp_error',
			array(
				'return' => static fn( $thing ): bool => $thing instanceof \WP_Error,
			)
		);
		WP_Mock::userFunction(
			'absint',
			array(
				'return' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$_COOKIE = array();
		WP_Mock::userFunction(
			'get_post_type',
			array(
				'args'   => array( 99 ),
				'return' => 'linker_conversation',
			)
		);
		WP_Mock::userFunction(
			'get_post_field',
			array(
				'args'   => array( 'post_author', 99 ),
				'return' => '0',
			)
		);
		WP_Mock::userFunction( 'get_posts', array( 'return' => array() ) );
		WP_Mock::userFunction(
			'wp_insert_post',
			array(
				'times'  => 1,
				'return' => static function ( array $post ): int {
					if ( 7 !== (int) $post['post_author'] ) {
						return 0;
					}
					return 53;
				},
			)
		);
		WP_Mock::userFunction( 'is_ssl', array( 'return' => false ) );
			WP_Mock::expectAction(
				'linker_tools_set_conversation_cookie',
				'53.' . hash_hmac( 'sha256', 'linker_conversation|53', 'test-salt' ),
				1000000,
				'/',
				'',
				false
			);
		WP_Mock::userFunction( 'is_wp_error', array( 'return' => false ) );
		WP_Mock::userFunction(
			'get_post',
			array(
				'return' => new \WP_Post(
					(object) array(
						'ID'         => 53,
						'post_title' => 'Genie',
					)
				),
			)
		);
		WP_Mock::userFunction( 'wp_update_post', array( 'return' => 53 ) );
		WP_Mock::userFunction( 'update_post_meta', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'test-salt' ) );

		$posted        = null;
		$conversations = new class() extends Conversations {
			/**
			 * The fixed expiry second.
			 */
			protected function cookie_expire(): int {
				return 1000000;
			}
		};
		$proxy         = new Proxy(
			$conversations,
			static function ( string $url, array $body ) use ( &$posted ): string {
				$posted = array( $url, $body );
				return "event: done\ndata: {}\n\n";
			},
			new RecordingThread(),
			null,
			null,
			null,
			null,
			'token',
			new FixturePublication()
		);

		$thread = $proxy->conversation();
		$this->assertSame( 0, $thread->get_data()['conversation_id'] );
		$this->assertSame( array(), $thread->get_data()['messages'] );

		$select = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations' );
		$select->set_param( 'id', 99 );
		$refused = $proxy->select_conversation( $select );
		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( 404, $refused->get_error_data()['status'] );

		$turn = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$turn->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Read their thread',
				),
			)
		);
		$blocked = $proxy->turn( $turn );
		$this->assertInstanceOf( WP_REST_Response::class, $blocked );
		$this->assertSame( 53, $blocked->get_data()['conversation_id'] );
		$this->assertNotSame( 99, $blocked->get_data()['conversation_id'] );
		$this->assertIsArray( $posted );
		$this->assertSame( '53', $posted[1]['conversation_id'] );
		$this->assertConditionsMet();
	}

	/**
	 * An answered turn is kept: the thread the browser sent, and the answer.
	 */
	public function test_turn_records_the_thread_and_the_answer(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$thread  = new RecordingThread();
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Which inverters fit?',
				),
			)
		);

		$this->proxy( static fn(): string => "event: meta\ndata: {}\n\n", $thread )
		->turn( $request );

		$this->assertNotNull( $thread->recorded );
		$this->assertSame( 51, $thread->recorded['conversation'] );
		$this->assertSame(
			array(
				array(
					'role'    => 'user',
					'content' => 'Which inverters fit?',
				),
			),
			$thread->recorded['messages']
		);
		$this->assertSame( "event: meta\ndata: {}\n\n", $thread->recorded['stream'] );
		$this->assertConditionsMet();
	}

	/**
	 * A commit the store refuses is a conflict, not a stored turn (#373).
	 * The answer is not written and the response says so.
	 */
	public function test_a_refused_commit_is_a_conflict(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$thread         = new RecordingThread();
		$thread->accept = false;
		$request        = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'EV chargers',
				),
			)
		);

		$result = $this->proxy( static fn(): string => "event: meta\ndata: {}\n\n", $thread )->turn( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'linker_genie_turn_conflict', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertNull( $thread->recorded );
		$this->assertConditionsMet();
	}

	/**
	 * An upstream failure is not a turn: nothing is written.
	 */
	public function test_a_failed_turn_records_nothing(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$thread  = new RecordingThread();
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' );
		$request->set_param( 'messages', array() );

		$this->proxy( static fn() => new WP_Error( 'boom', 'nope' ), $thread )->turn( $request );

		$this->assertNull( $thread->recorded );
		$this->assertConditionsMet();
	}

	/** An owner can retain history after losing price access; the HTTP stream strips its old net amount.
	 *
	 * @dataProvider history_price_permissions
	 * @param bool $approved Current Woo authority.
	 */
	public function test_history_price_lines_respect_the_current_approval( bool $approved ): void {
		$this->price_rule_says( $approved );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native wire fixture.
		$stream = "event: block\ndata: " . '{"type":"cards","product_ids":[11,12],"prices":[{"product_id":11,"text":"€497.00","reason":null},{"product_id":12,"text":"Project request","reason":"project"}]}' . "\n\nevent: done\ndata: {}\n\n";
		$result = \Linker\Tools\Genie\PublicationGuard::history_prices( $stream );
		$this->assertSame( $approved, str_contains( $result, '497.00' ) );
		$this->assertStringContainsString( 'Project request', $result );
		$this->assertStringContainsString( '"product_ids":[11,12]', $result );
	}

	/** Current account states.
	 *
	 * @return array<string,array{bool}>
	 */
	public static function history_price_permissions(): array {
		return array(
			'still approved'     => array( true ),
			'approval withdrawn' => array( false ),
		);
	}

	/**
	 * The conversation route hands the stored thread back.
	 */
	public function test_conversation_returns_the_stored_thread(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native wire fixture.
		$thread         = new RecordingThread();
		$thread->stored = array(
			'messages' => array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
			'stream'   => 'event: done\ndata: {}\n\n',
		);
		// One contact request was sent after the first answer (#243).
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 51, ContactRequest::NOTE, false ),
				'return' => array(
					array(
						'messages' => 1,
						'email'    => 'maria@example.test',
						'receipt'  => true,
					),
				),
			)
		);
		WP_Mock::userFunction( 'is_email', array( 'return' => static fn( $value ) => str_contains( (string) $value, '@' ) ) );
		// No inquiry was sent from the confirmation card in this conversation (#250).
		WP_Mock::userFunction(
			'get_post_meta',
			array(
				'args'   => array( 51, InquiryRequest::NOTE, false ),
				'return' => array(),
			)
		);
		$response = $this->proxy( null, $thread )->conversation();
		$data     = $response->get_data();
		$this->assertSame( 51, $data['conversation_id'] );
		$this->assertSame( $thread->stored['messages'], $data['messages'] );
		$this->assertSame( $thread->stored['stream'], $data['stream'] );
		$this->assertSame(
			array(
				array(
					'after'   => 1,
					'email'   => 'maria@example.test',
					'receipt' => null,
				),
			),
			$data['contacts']
		);
		$this->assertSame( array(), $data['inquiries'] );
		// A source card reopens its stored references, never the new page's project.
		$bound   = array(
			'id'              => str_repeat( 'b', 32 ),
			'revision'        => 2,
			'manifest_sha256' => str_repeat( 'c', 64 ),
			'result_sha256'   => str_repeat( 'd', 64 ),
		);
		$groups  = array(
			array(
				'kind'        => 'energy',
				'role'        => 'selected',
				'timezone'    => 'Europe/Paris',
				'periods_utc' => array(
					array(
						'start_utc' => '2023-06-16T09:00:00+00:00',
						'end_utc'   => '2023-06-16T11:00:00+00:00',
					),
				),
			),
		);
		$binding = array(
			'planning_project_id' => str_repeat( 'a', 32 ),
			'planning_revision'   => 3,
			'planning_run_ids'    => array( $bound['id'] ),
			'runs'                => array( $bound ),
		);
		$card    = array(
			'type'           => 'planning_sources',
			'schema_version' => 1,
			'status'         => 'available',
			'binding'        => $binding,
			'results'        => array(
				array(
					'revision' => 2,
					'groups'   => $groups,
				),
			),
			'url'            => 'https://de-linker.test/old',
		);
		$stream  = "event: block\ndata: " . wp_json_encode( $card ) . "\n\nevent: done\ndata: {}\n\n";
		$fresh   = array(
			'status'        => 'available',
			'project'       => array(
				'id'       => $binding['planning_project_id'],
				'revision' => 3,
			),
			'runs'          => array(
				$bound + array(
					'state'               => 'succeeded',
					'calculation_sources' => array(
						'schema_version' => 1,
						'groups'         => $groups,
					),
				),
			),
			'workspace_url' => 'https://de-linker.test/verified',
		);
		$seen    = null;
		$reader  = new \Linker\Tools\Planner\GenieSources(
			static function ( $request, $reference, $locale ) use ( &$seen, &$fresh ): ?array {
				if ( 'de' !== $locale ) {
					return null;
				}
				$seen = $reference;
				return $fresh;
			}
		);
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'project', str_repeat( 'e', 32 ) );
		$restored = $reader->restore( $stream, $request, 'de' );
		$this->assertIsArray( $seen );
		$this->assertSame( $binding['planning_project_id'], $seen['planning_project_id'] );
		$this->assertStringContainsString( '2023-06-16T09:00:00+00:00', $restored );
		$this->assertStringContainsString( '/verified', $restored );
		// The display budget may omit report rows while the frozen periods remain complete.
		$fresh['truncated']            = true;
		$fresh['runs'][0]['truncated'] = true;
		$this->assertSame( $restored, $reader->restore( $stream, $request, 'de' ) );
		$fresh['runs'][0]['calculation_sources']['groups'] = array();
		$this->assertStringNotContainsString( '2023-06-16', $reader->restore( $stream, $request, 'de' ) );
		$fresh['runs'][0]['calculation_sources']['groups'] = $groups;
		$replayed = \Linker\Tools\Planner\GenieSources::replayed( new WP_REST_Response( array( 'stream' => $stream ) ), array() );
		$this->assertInstanceOf( WP_REST_Response::class, $replayed );
		$this->assertStringContainsString( '"status":"unavailable"', $replayed->get_data()['stream'] );
		$this->assertStringNotContainsString( 'planning_project_id', $replayed->get_data()['stream'] );
		$energy_card                         = $card;
		$energy_card['results'][0]['groups'] = array();
		$energy_stream                       = "event: block\ndata: " . wp_json_encode( $energy_card ) . "\n\n";
		$fresh['runs'][0]['kind']            = 'single_ac_energy_replay_v1';
		unset( $fresh['runs'][0]['calculation_sources'] );
		$this->assertStringContainsString( 'planning_run_ids', $reader->restore( $energy_stream, $request, 'de' ) );
		$fresh['runs'][0]['result_sha256'] = str_repeat( 'f', 64 );
		$this->assertStringNotContainsString( '2023-06-16', $reader->restore( $stream, $request, 'de' ) );
		$fresh = null;
		$this->assertStringNotContainsString( 'planning_project_id', $reader->restore( $stream, $request, 'de' ) );
		// The answer depends on the visitor's cookie: it is never cacheable.
		$this->assertStringContainsString(
			'no-store',
			(string) $response->get_headers()['Cache-Control']
		);
			$this->assertConditionsMet();
	}

	/**
	 * The history route lists the visitor's conversations and names the
	 * current one. It does not open a conversation.
	 */
	public function test_conversations_lists_without_opening_one(): void {
		$this->wp_functions();

		$data = $this->proxy()->conversations()->get_data();

		$this->assertSame( 51, $data['current_id'] );
		$this->assertSame( 'Which inverter fits?', $data['conversations'][0]['title'] );
		$this->assertConditionsMet();
	}

	/** Deleting the active guest thread resumes an owned one without spawning a blank post. */
	public function test_guest_deletion_can_resume_the_first_remaining_conversation(): void {
		$conversations = new class() extends Conversations {
			/** Return a fresh empty selection. */
			public function existing_id(): int {
				return 0;
			}

			/** Remove the fixture's active thread.
			 *
			 * @param int $id Owned post.
			 */
			public function delete( int $id ): bool {
				return 51 === $id;
			}

			/** The remaining owned thread.
			 *
			 * @return list<array{id:int,title:string,updated:string}>
			 */
			public function list_for_visitor(): array {
				return array(
					array(
						'id'      => 12,
						'title'   => 'Earlier question',
						'updated' => '2026-12-01',
					),
				);
			}

			/** Only this owned conversation can be selected.
			 *
			 * @param int $id Owned post.
			 */
			public function activate( int $id ): bool {
				return 12 === $id;
			}
		};
		$request       = new WP_REST_Request( 'DELETE' );
		$request->set_param( 'id', 51 );
		$response = ( new Proxy( $conversations ) )->delete_conversation( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 12, $response->get_data()['current_id'] );
	}

	/**
	 * Selecting a conversation the visitor owns returns that id. An id
	 * they may not use is a 404, not a new conversation.
	 */
	public function test_selecting_a_conversation_refuses_one_the_visitor_may_not_use(): void {
		$this->wp_functions();
		$proxy = $this->proxy();

			$owned = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations' );
			$owned->set_param( 'id', 51 );
			$selected = $proxy->select_conversation( $owned );
			$this->assertInstanceOf( WP_REST_Response::class, $selected );
			$this->assertSame( 51, $selected->get_data()['conversation_id'] );

		$foreign = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations' );
		$foreign->set_param( 'id', 99 );
		$error = $proxy->select_conversation( $foreign );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 404, $error->get_error_data()['status'] );
		$this->assertConditionsMet();
	}

	/**
	 * A selection without an id opens a new conversation.
	 */
	public function test_an_account_selecting_without_an_id_opens_a_conversation(): void {
		$this->wp_functions( true );
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations' );

			$opened = $this->proxy()->select_conversation( $request );
			$this->assertInstanceOf( WP_REST_Response::class, $opened );
			$data = $opened->get_data();

		$this->assertSame( 52, $data['conversation_id'] );
		$this->assertConditionsMet();
	}

	/**
	 * After select, this request's thread read is the new conversation.
	 * The cookie header alone would still name the previous one.
	 */
	public function test_select_is_the_conversation_the_same_request_reads(): void {
		WP_Mock::userFunction( 'is_user_logged_in', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 7 ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn( $value ) => $value ) );
		WP_Mock::userFunction(
			'is_wp_error',
			array(
				'return' => static fn( $thing ): bool => $thing instanceof \WP_Error,
			)
		);
		WP_Mock::userFunction(
			'absint',
			array(
				'return' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
			WP_Mock::userFunction( 'wp_salt', array( 'return' => 'test-salt' ) );
			$_COOKIE = array(
				'linker_conversation' => '51.' . hash_hmac( 'sha256', 'linker_conversation|51', 'test-salt' ),
			);
			WP_Mock::userFunction(
				'get_post_type',
				array(
					'return' => static fn( int $id ): string => in_array( $id, array( 51, 52 ), true ) ? 'linker_conversation' : 'post',
				)
			);
		WP_Mock::userFunction(
			'get_post_field',
			array(
				'return' => static fn( string $field, int $id ): string => in_array( $id, array( 51, 52 ), true ) ? '7' : '8',
			)
		);
		WP_Mock::userFunction(
			'get_posts',
			array(
				'return' => array( 51 ),
			)
		);
		WP_Mock::userFunction(
			'get_post',
			array(
				'return' => static fn( int $id ): \WP_Post => new \WP_Post(
					(object) array(
						'ID'                => $id,
						'post_title'        => 'Conversation ' . $id,
						'post_modified_gmt' => '2026-10-12 08:00:00',
					)
				),
			)
		);
		WP_Mock::userFunction( 'is_ssl', array( 'return' => false ) );
			WP_Mock::expectAction(
				'linker_tools_set_conversation_cookie',
				'52.' . hash_hmac( 'sha256', 'linker_conversation|52', 'test-salt' ),
				1000000,
				'/',
				'',
				false
			);

		$conversations = new class() extends Conversations {
			/**
			 * The fixed expiry second.
			 */
			protected function cookie_expire(): int {
				return 1000000;
			}
		};
			$proxy     = new Proxy( $conversations, null, new RecordingThread() );
			$request   = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations' );
			$request->set_param( 'id', 52 );

			$selected = $proxy->select_conversation( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $selected );
			$this->assertSame( 52, $selected->get_data()['conversation_id'] );
			$this->assertContains( 52, array_column( $selected->get_data()['conversations'], 'id' ) );
			$this->assertSame( 52, $conversations->existing_id() );
			WP_Mock::userFunction( 'get_post_meta', array( 'return' => array() ) );
			$this->assertSame( 52, $proxy->conversation()->get_data()['conversation_id'] );
			$this->assertConditionsMet();
	}
	/** A current read which loses permission cannot commit its generated text. */
	public function test_publication_change_before_commit_preserves_prior_thread(): void {
		$this->wp_functions();
		WP_Mock::userFunction( 'get_option', array( 'return' => 'http://127.0.0.1:8890' ) );
		$thread = new RecordingThread();
		$guard  = new class() extends PublicationGuard {
			/**
			 * Read the original current scope.
			 *
			 * @return array<string,mixed>
			 */
			public function dependencies(): array {
				return array(
					'products'  => array(),
					'documents' => array(),
				);
			}
			/**
			 * The source withdrew during the HTTP call.
			 *
			 * @param array<string,mixed> $dependencies Initial proof.
			 */
			public function validate( array $dependencies ): WP_Error {
				unset( $dependencies );
				return new WP_Error( 'publication_changed', 'Changed', array( 'status' => 409 ) );
			}
		};
		$proxy  = $this->proxy( static fn(): string => "event: done\ndata: {}\n\n", $thread, false, 'token', $guard );
		$result = $proxy->turn( new WP_REST_Request( 'POST', '/linker-ai/v1/genie/turn' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertNull( $thread->recorded );
	}

	/** Legacy and malformed receipts cannot restore a current answer without proof. */
	public function test_old_genie_receipt_requires_publication_dependencies(): void {
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
		$reply = new WP_REST_Response( array( 'stream' => 'old' ) );
		$this->assertInstanceOf( WP_Error::class, PublicationGuard::restored( $reply, array( 'data' => array( 'stream' => 'old' ) ) ) );
		$this->assertInstanceOf(
			WP_Error::class,
			PublicationGuard::restored(
				$reply,
				array(
					'data'        => array( 'stream' => 'old' ),
					'publication' => array(),
				)
			)
		);
		$this->assertSame( $reply, PublicationGuard::restored( $reply, array( 'data' => array( 'inquiry_id' => 7 ) ) ) );
	}
}
