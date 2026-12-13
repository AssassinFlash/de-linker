<?php
/**
 * Clearing a conversation and emailing it, through the REST routes.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Integration;

use Linker\Commerce\Products\Publication;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\ConversationMail;
use Linker\Tools\Genie\Retention;
use Linker\Tools\Genie\Thread;
use Linker\Tools\Tests\Fixtures\ConversationCards;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/**
 * The two routes a visitor uses on one conversation of the list (ticket
 * #235): DELETE clears it, POST …/email sends it to the visitor's own
 * address. The email goes through the site's real mail chain as far as
 * native rendering and the actual pending job. Fixed confirmation calls
 * stop before Outbox and content capture remains active, so a run writes no mail (AGENTS.md §5, test mail).
 *
 * @coversNothing
 */
final class ConversationRoutesTest extends TestCase {
	/**
	 * The recipient of this case’s confirmation and transcript.
	 *
	 * @var string
	 */
	private string $recipient;

	/**
	 * A stream as the service writes it: meta, one text block, done.
	 */
	private const STREAM = "event: meta\ndata: {\"turn_id\": 7, \"grounded\": true}\n\n"
		. "event: block\ndata: {\"type\": \"text\", \"text\": \"The SAJ H2-10K-T3 is a three-phase hybrid inverter.\", \"refs\": []}\n\n"
		. "event: block\ndata: {\"type\": \"cards\", \"product_ids\": [4107]}\n\n"
		. "event: done\ndata: {}\n\n";

	/**
	 * The wp_mail() calls of the test.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $mail = array();

	/**
	 * Hooks and cookies held while a test runs.
	 *
	 * @var array<string, mixed>
	 */
	private array $held = array();

	/**
	 * Conversations and users the tests created.
	 *
	 * @var array{posts: list<int>, users: list<int>}
	 */
	private array $created = array(
		'posts' => array(),
		'users' => array(),
	);

	/**
	 * Skips unless the integration configuration ran the bootstrap.
	 */
	public static function setUpBeforeClass(): void {
		if ( '1' !== getenv( 'LINKER_INTEGRATION' ) ) {
			self::markTestSkipped( 'Run phpunit.integration.xml.dist against a local instance (just up); the unit suite does not load WordPress.' );
		}
	}

	/**
	 * Holds the cookie writers, records and stops mail, starts as a guest.
	 */
	protected function setUp(): void {
		$this->recipient = wp_generate_uuid4() . '@example.test';
		parent::setUp();
		$this->mail    = array();
		$this->created = array(
			'posts' => array(),
			'users' => array(),
		);
		global $wp_filter;
		foreach ( array( 'linker_tools_set_conversation_cookie', 'linker_tools_set_genie_browser_cookie' ) as $hook ) {
			$this->held[ $hook ] = isset( $wp_filter[ $hook ] ) ? clone $wp_filter[ $hook ] : null;
			remove_all_actions( $hook );
		}
		add_filter( 'wp_mail', array( $this, 'record' ), PHP_INT_MAX );
		add_filter( 'pre_wp_mail', array( $this, 'stop' ), 1, 2 );
		$_COOKIE = array();
		wp_set_current_user( 0 );
	}

	/**
	 * Gives everything back and removes the fixtures.
	 */
	protected function tearDown(): void {
		global $wp_filter;
		remove_filter( 'wp_mail', array( $this, 'record' ), PHP_INT_MAX );
		remove_filter( 'pre_wp_mail', array( $this, 'stop' ), 1 );
		foreach ( array( 'linker_tools_set_conversation_cookie', 'linker_tools_set_genie_browser_cookie' ) as $hook ) {
			if ( null === $this->held[ $hook ] ) {
				unset( $wp_filter[ $hook ] );
			} else {
				$wp_filter[ $hook ] = $this->held[ $hook ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the hook this test held.
			}
		}
		$this->held = array();
		wp_set_current_user( 0 );
		$_COOKIE = array();
		foreach ( $this->created['posts'] as $id ) {
			wp_delete_post( $id, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->created['users'] as $user ) {
			wp_delete_user( $user );
		}
		$this->created = array(
			'posts' => array(),
			'users' => array(),
		);
		parent::tearDown();
	}

	/**
	 * Records one wp_mail() call; the `wp_mail` filter.
	 *
	 * @param array<string, mixed> $atts The call's arguments.
	 * @return array<string, mixed>
	 */
	public function record( array $atts ): array {
		$this->mail[] = $atts;
		return $atts;
	}

	/**
	 * Stops the call before the Outbox; the `pre_wp_mail` filter.
	 *
	 * @param null|bool           $pre Earlier answer.
	 * @param array<string,mixed> $atts Native email render arguments.
	 */
	public function stop( $pre, array $atts ): ?bool {
		// Let the real native content capture build its pending job, without transport.
		$origin = \Linker\Commerce\Mail\Producer::origin( $atts );
		return 'unclassified' === ( $origin['kind'] ?? '' ) ? $pre : true;
	}

	/**
	 * The actual content producer persists a separate pending job, without granting transport.
	 *
	 * @param int    $id Native conversation.
	 * @param string $to Actual account/confirmed recipient.
	 * @param string $body Full native rendered template.
	 */
	private function assert_pending_copy( int $id, string $to, string $body ): void {
		$jobs = get_posts(
			array(
				'post_type'   => \Linker\Commerce\Mail\JobStore::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => \Linker\Commerce\Inquiry\Assessment\ConversationAuthorization::SOURCE_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Native lookup by this fixture's private source identity.
				'meta_value'  => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The one fixture conversation, never another record.
			)
		);
		$this->assertCount( 1, $jobs );
		$job    = (int) $jobs[0];
		$stored = ( new \Linker\Commerce\Mail\JobStore() )->load( $job );
		$this->assertNotNull( $stored );
		$this->assertSame( array( $to ), $stored['message']->to );
		$this->assertSame( $body, $stored['message']->body );
		$this->assertSame( 'conversation_mail', $stored['message']->origin['purpose'] );
		$state = \Linker\Commerce\Inquiry\Assessment\AuthorizationStore::read( 'conversation-' . $job );
		$this->assertIsArray( $state );
		$this->assertSame( 'pending', $state['status'] );
		$this->assertFalse( \Linker\Commerce\Inquiry\Assessment\SendAuthorization::allows( $stored['message'], $job ), 'Saved content is not sending permission.' );
	}

	/**
	 * DELETE clears the visitor's own conversation and answers the list
	 * without it; another browser gets a 404 and the conversation stays.
	 */
	public function test_delete_clears_only_the_visitors_own_conversation(): void {
		$keep  = $this->answered( 'linker-it-keep' );
		$clear = $this->answered( 'linker-it-clear' );
		$jar   = $_COOKIE;

		$_COOKIE = array();
		$this->assertSame( 404, $this->call( 'DELETE', $clear )->get_status(), 'Another browser cannot clear it.' );
		$this->assertInstanceOf( \WP_Post::class, get_post( $clear ) );

		// Capture the cookie writer separately from PHP's in-request selection.
		$created = array();
		$watch   = static function ( int $id, \WP_Post $post, bool $update ) use ( &$created ): void {
			if ( ! $update && Conversations::POST_TYPE === $post->post_type ) {
				$created[] = $id;
			}
		};
		add_action( 'wp_after_insert_post', $watch, 10, 3 );
		$cookie = static function ( string $value ) use ( &$jar ): void {
			if ( '' === $value ) {
				unset( $jar[ Conversations::COOKIE ] );
			} else {
				$jar[ Conversations::COOKIE ] = $value;
			}
		};
		add_action( Conversations::COOKIE_ACTION, $cookie );
		try {
			$_COOKIE  = $jar;
			$response = $this->call( 'DELETE', $clear );
			$this->assertSame( 200, $response->get_status() );
			$this->assertNull( get_post( $clear ) );
			$data = $response->get_data();
			$this->assertSame( array( $keep ), array_column( $data['conversations'], 'id' ) );
			$this->assertSame( $keep, $data['current_id'] );
			$_COOKIE = $jar;
			$this->assertSame( $keep, ( new Conversations() )->selected_id() );

			$last = $this->call( 'DELETE', $keep );
			$this->assertSame( 200, $last->get_status() );
			$this->assertNull( get_post( $keep ) );
			$this->assertSame( array(), $last->get_data()['conversations'] );
			$this->assertSame( 0, $last->get_data()['current_id'] );
			$this->assertArrayNotHasKey( Conversations::COOKIE, $jar );
			$this->assertSame( array(), $created, 'DELETE does not create a replacement post.' );
		} finally {
			remove_action( 'wp_after_insert_post', $watch );
			remove_action( Conversations::COOKIE_ACTION, $cookie );
		}
	}

	/**
	 * A guest's request sends only the confirmation: fixed words and a
	 * link to the typed address, nothing of the conversation. Opening the
	 * link saves the pending content copy there, with the product its answer
	 * showed; the link works once.
	 */
	public function test_a_guest_confirms_the_address_before_the_conversation_goes(): void {
		$id = $this->answered( 'Which hybrid inverter fits a home?' );

		$response = $this->call(
			'POST',
			$id,
			'/email',
			array(
				'email'  => $this->recipient,
				'locale' => 'en',
			)
		);

		$this->assertSame( 202, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( array( 'status' => 'confirm', 'to' => $this->recipient ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- the whole answer.
		$this->assertCount( 1, $this->mail, 'Only the confirmation.' );
		$this->assertSame( array( $this->recipient ), (array) $this->mail[0]['to'] );
		$this->assertSame( 'Conversation with Genie requested for this email address', $this->mail[0]['subject'] );
		$confirmation = (string) $this->mail[0]['message'];
		$this->assertStringNotContainsString( 'Which hybrid inverter fits a home?', $confirmation, 'No conversation text before the address is confirmed.' );
		$this->assertStringNotContainsString( 'three-phase hybrid inverter', $confirmation );
		$this->assertSame( 1, preg_match( '/token=(\d+\.[0-9a-f]{64})/', $confirmation, $token ), 'The link is in it.' );

		$mail = new ConversationMail( new Conversations(), new Thread() );
		$this->assertSame( 'pending', $mail->confirm( (string) ( $token[1] ?? '' ) )['status'] );
		$this->assertCount( 2, $this->mail );
		$this->assertSame( array( $this->recipient ), (array) $this->mail[1]['to'] );
		$this->assertSame( 'Your conversation with Genie', $this->mail[1]['subject'] );
		$body = (string) $this->mail[1]['message'];
		$this->assertStringContainsString( 'Which hybrid inverter fits a home?', $body );
		$this->assertStringContainsString( 'The SAJ H2-10K-T3 is a three-phase hybrid inverter.', $body, 'The last answer, from its stream.' );
		$this->assertStringContainsString( esc_html( get_the_title( 4107 ) ), $body, 'The product the answer showed.' );
		$this->assertStringNotContainsString( 'Bcc', implode( "\n", (array) $this->mail[1]['headers'] ), 'Nobody else is copied.' );
		$this->assert_pending_copy( $id, $this->recipient, $body );

		$this->assertSame( 'expired', $mail->confirm( (string) ( $token[1] ?? '' ) )['status'], 'The link works once.' );
		$this->assertCount( 2, $this->mail );
	}

	/**
	 * An expired link sends nothing; the German page's request gets the
	 * German confirmation.
	 */
	public function test_an_expired_link_sends_nothing(): void {
		$id = $this->answered( 'Welcher Hybridwechselrichter passt?' );
		$this->assertSame(
			202,
			$this->call(
				'POST',
				$id,
				'/email',
				array(
					'email'  => $this->recipient,
					'locale' => 'de',
				)
			)->get_status()
		);
		$this->assertSame( 'Gespräch mit Genie für diese E-Mail-Adresse angefordert', $this->mail[0]['subject'] );
		preg_match( '/token=(\d+\.[0-9a-f]{64})/', (string) $this->mail[0]['message'], $token );
		$pending            = get_post_meta( $id, ConversationMail::PENDING, true );
		$pending['expires'] = time() - 1;
		update_post_meta( $id, ConversationMail::PENDING, $pending );

		$result = ( new ConversationMail( new Conversations(), new Thread() ) )->confirm( (string) ( $token[1] ?? '' ) );

		$this->assertSame( array( 'status' => 'expired', 'locale' => 'de' ), $result ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- the whole answer.
		$this->assertCount( 1, $this->mail );
	}

	/**
	 * A filled honeypot, a start time a moment old, one this site did not
	 * sign, or one older than a day: answered like a request, nothing sent.
	 */
	public function test_a_filled_honeypot_cannot_claim_a_confirmation_was_sent(): void {
		$id       = $this->answered( 'linker-it-honeypot' );
		$response = $this->call(
			'POST',
			$id,
			'/email',
			array(
				'email'   => $this->recipient,
				'website' => 'https://example.test',
			)
		);
		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( array(), $this->mail );
		$this->assertSame( '', get_post_meta( $id, ConversationMail::PENDING, true ) );
	}

	/**
	 * A signed-in customer's pending conversation is bound to the account's
	 * address, whatever address the request names.
	 */
	public function test_a_customer_gets_it_at_the_account_address(): void {
		$user = wp_insert_user(
			array(
				'user_login' => 'linker-it-' . wp_generate_password( 8, false ),
				'user_email' => 'linker-it-account@example.test',
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'customer',
			)
		);
		$this->assertIsInt( $user );
		$this->created['users'][] = $user;
		wp_set_current_user( $user );
		$id                    = $this->answered( 'Where is my Proforma?' );
		$thread                = new Thread();
		[ $question, $answer ] = ConversationCards::turn();
		$revision              = Publication::catalog()['source_revision'];
		$this->assertTrue( $thread->append( $id, $question, $answer, $revision ) );

		$response = $this->call(
			'POST',
			$id,
			'/email',
			array(
				'email'  => 'someone-else@example.test',
				'locale' => 'en',
			)
		);

		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( 'pending', $response->get_data()['status'] );
		$this->assertSame( 'linker-it-account@example.test', $response->get_data()['to'], 'The panel is told which address the account used.' );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( array( 'linker-it-account@example.test' ), (array) $this->mail[0]['to'] );
		$this->assertSame( 'Your conversation with Genie', $this->mail[0]['subject'] );
		$this->assert_pending_copy( $id, 'linker-it-account@example.test', (string) $this->mail[0]['message'] );
		$body = html_entity_decode( wp_strip_all_tags( (string) $this->mail[0]['message'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$this->assertSame( 1, substr_count( $body, 'Check the rating.' ) );
		$this->assertStringContainsString( 'Power · A 50 kW · B 60 kW', $body );
		$this->assertStringContainsString( 'Manual · https://shop.example.test/manual.pdf#page=9', $body );
		$this->assertStringContainsString( '3 × CHS2', $body );
		$this->assertStringNotContainsString( 'private-', $body );
		$this->assertStringNotContainsString( 'toolCallId', $body );

		$source = $thread->mail_transcript( $id, static fn(): string => $revision );
		wp_set_current_user( 0 );
		$_COOKIE = array();
		$mail    = new ConversationMail( new Conversations(), $thread );
		$this->assertTrue( $mail->source_current( false, $id, $source ) );
		$this->assertFalse( $mail->source_current( true, $id, $thread->transcript( $id ) ) );
		$messages                                       = $thread->read( $id )['messages'];
		$messages[ count( $messages ) - 1 ]['revision'] = 'withdrawn';
		update_post_meta( $id, Thread::MESSAGES, wp_slash( $messages ) );
		$this->assertFalse( $mail->source_current( true, $id, $source ), 'The frozen job loses authorization with its card evidence.' );
	}

	/** A saved automatic check is acknowledged without claiming the email is on its way. */
	public function test_a_pending_copy_uses_the_native_conversation_and_account_address(): void {
		$user = wp_insert_user(
			array(
				'user_login' => 'linker-it-pending-' . wp_generate_password( 8, false ),
				'user_email' => $this->recipient,
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'customer',
			)
		);
		$this->assertIsInt( $user );
		$this->created['users'][] = $user;
		wp_set_current_user( $user );
		$id       = $this->answered( 'Please keep the complete answer for our engineer.' );
		$other    = $this->answered( 'Another conversation must not replace the URL source.' );
		$captured = array();
		global $wp_filter;
		$held               = self::producer_hook();
		$expected_callbacks = $held->callbacks ?? array();
		remove_all_filters( ConversationMail::SEND_FILTER );
		add_filter(
			ConversationMail::SEND_FILTER,
			static function ( mixed $sent, array $email ) use ( &$captured ): array {
				unset( $sent );
				$captured = $email;
				return array( 'status' => 'pending' );
			},
			10,
			2
		);
		try {
			foreach ( array( 'json', 'query' ) as $placement ) {
				$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/conversations/' . $id . '/email' );
				$body    = array(
					'email'           => 'someone-else@example.test',
					'conversation_id' => $id + 1000,
					'id'              => $other,
				);
				if ( 'json' === $placement ) {
					$request->set_header( 'Content-Type', 'application/json' );
					$request->set_body( (string) wp_json_encode( $body ) );
				} else {
					$request->set_query_params( $body );
				}
				$response = rest_ensure_response( rest_do_request( $request ) );
				$this->assertSame( 202, $response->get_status() );
				$this->assertSame( array( 'status' => 'pending', 'to' => $this->recipient ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- the complete native response.
				$this->assertSame( $id, $captured['conversation_id'] );
				$this->assertSame( ( new Thread() )->transcript( $id ), $captured['messages'] );
			}
			$this->assertSame( array(), $this->mail, 'The provider saved the request; this route must not send an extra email.' );
		} finally {
			if ( null === $held ) {
				unset( $wp_filter[ ConversationMail::SEND_FILTER ] );
			} else {
				$wp_filter[ ConversationMail::SEND_FILTER ] = $held; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the exact native producer hook after the isolated fixture.
			}
		}
		$this->assertSame( $expected_callbacks, $wp_filter[ ConversationMail::SEND_FILTER ]->callbacks ?? array(), 'The native producer survives this pending fixture.' );
	}

	/** A confirmed guest link saves a real ACK-owned pending copy from another browser. */
	public function test_a_guest_confirmation_preserves_pending_in_another_browser(): void {
		$id = $this->answered( 'Please email this complete conversation.' );
		$this->assertSame( 202, $this->call( 'POST', $id, '/email', array( 'email' => $this->recipient ) )->get_status() );
		$this->assertCount( 1, $this->mail, 'Only the fixed address confirmation may go first.' );
		$this->assertSame( 1, preg_match( '/token=(\d+\.[0-9a-f]{64})/', (string) $this->mail[0]['message'], $token ) );
		$_COOKIE  = array();
		$captured = array();
		global $wp_filter;
		$held               = self::producer_hook();
		$expected_callbacks = $held->callbacks ?? array();
		$capture            = static function ( mixed $sent, array $email ) use ( &$captured ): mixed {
			$captured = $email;
			return $sent;
		};
		// Observe the real native producer; a fabricated pending return has no ACK.
		add_filter( ConversationMail::SEND_FILTER, $capture, 5, 2 );
		try {
			$mail = new ConversationMail( new Conversations(), new Thread() );
			$this->assertSame( array( 'status' => 'pending', 'locale' => 'en' ), $mail->confirm( (string) ( $token[1] ?? '' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Complete native response.
			$this->assertSame( $id, $captured['conversation_id'] );
			$this->assertSame( $this->recipient, $captured['to'] );
			$this->assertSame( ( new Thread() )->transcript( $id ), $captured['messages'] );
			$this->assertSame( '', get_post_meta( $id, ConversationMail::PENDING, true ) );
			$this->assertCount( 2, $this->mail, 'The content is captured once into its native pending job, without transport.' );
			$this->assert_pending_copy( $id, $this->recipient, (string) $this->mail[1]['message'] );
			$this->assertSame( 'expired', $mail->confirm( (string) ( $token[1] ?? '' ) )['status'] );
			$this->assertCount( 2, $this->mail );
		} finally {
			remove_filter( ConversationMail::SEND_FILTER, $capture, 5 );
		}
		$this->assertSame( $expected_callbacks, $wp_filter[ ConversationMail::SEND_FILTER ]->callbacks ?? array() );
	}

	/** An unacknowledged producer cannot consume the capability; a real retry saves once. */
	public function test_unacknowledged_pending_retains_the_capability_for_one_native_retry(): void {
		$id = $this->answered( 'Please keep this conversation.' );
		$this->assertSame( 202, $this->call( 'POST', $id, '/email', array( 'email' => $this->recipient ) )->get_status() );
		$this->assertSame( 1, preg_match( '/token=(\d+\.[0-9a-f]{64})/', (string) $this->mail[0]['message'], $token ) );
		$secret  = (string) ( $token[1] ?? '' );
		$pending = get_post_meta( $id, ConversationMail::PENDING, true );
		$mail    = new ConversationMail( new Conversations(), new Thread() );
		$calls   = 0;
		global $wp_filter;
		$held               = self::producer_hook();
		$expected_callbacks = $held->callbacks ?? array();
		remove_all_filters( ConversationMail::SEND_FILTER );
		$producer = static function () use ( &$calls ): array {
			++$calls;
			return array( 'status' => 'pending' );
		};
		add_filter( ConversationMail::SEND_FILTER, $producer );
		try {
			$this->assertSame( 'unavailable', $mail->confirm( $secret )['status'] );
			$this->assertSame( 1, $calls );
			$this->assertSame( $pending, get_post_meta( $id, ConversationMail::PENDING, true ) );
			$this->assertFalse( metadata_exists( 'post', $id, ConversationMail::ACCEPTED ) );
			$this->assertCount( 1, $this->mail, 'No content capture or transport follows a fabricated pending result.' );
		} finally {
			if ( null === $held ) {
				unset( $wp_filter[ ConversationMail::SEND_FILTER ] );
			} else {
				$wp_filter[ ConversationMail::SEND_FILTER ] = $held; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exact native producer restoration.
			}
		}
		$this->assertSame( $expected_callbacks, $wp_filter[ ConversationMail::SEND_FILTER ]->callbacks ?? array() );
		$this->assertSame( 'pending', $mail->confirm( $secret )['status'] );
		$this->assertCount( 2, $this->mail );
		$this->assert_pending_copy( $id, $this->recipient, (string) $this->mail[1]['message'] );
		$this->assertSame( 'expired', $mail->confirm( $secret )['status'] );
		$this->assertCount( 2, $this->mail, 'Reusing a consumed capability cannot create another native copy.' );
	}

	/** Background sends can verify an unchanged source, but never a changed, expired or removed one. */
	public function test_the_source_check_needs_the_complete_current_private_transcript(): void {
		$id       = $this->answered( 'Can I keep this conversation?' );
		$messages = ( new Thread() )->transcript( $id );
		$_COOKIE  = array();
		$mail     = new ConversationMail( new Conversations(), new Thread() );
		/**
		 * Native source-continuity hook owned by Commerce; this verifies Tools registered its answer.
		 *
		 * @since 0.2.0
		 */
		$this->assertTrue( apply_filters( 'linker_commerce_conversation_mail_source_current', false, $id, $messages ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Commerce owns the cross-plugin contract.
		$changed               = $messages;
		$changed[0]['content'] = 'A different message was not authorized.';
		$this->assertFalse( $mail->source_current( true, $id, $changed ) );
		$this->assertFalse( $mail->source_current( true, $id, array() ) );
		$old = gmdate( 'Y-m-d H:i:s', time() - ( Retention::RETENTION_DAYS + 1 ) * DAY_IN_SECONDS );
		wp_update_post( array( 'ID' => $id, 'post_date' => $old, 'post_date_gmt' => $old ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one native fixture update.
		$this->assertFalse( $mail->source_current( true, $id, $messages ) );
		wp_delete_post( $id, true );
		$this->assertFalse( $mail->source_current( true, $id, $messages ) );
	}

	/**
	 * What the route refuses: a bad address, someone else's conversation,
	 * one with nothing answered yet, a fourth request within the hour.
	 */
	public function test_the_route_refuses_what_it_must_not_send(): void {
		$id = $this->answered( 'linker-it-refusals' );
		$this->assertSame( 400, $this->call( 'POST', $id, '/email', array( 'email' => 'not an address' ) )->get_status() );

		$empty                    = ( new Conversations() )->open();
		$this->created['posts'][] = $empty;
		$this->assertSame( 409, $this->call( 'POST', $empty, '/email', array( 'email' => $this->recipient ) )->get_status(), 'Nothing answered yet, nothing to send.' );

		$jar     = $_COOKIE;
		$_COOKIE = array();
		$this->assertSame( 404, $this->call( 'POST', $id, '/email', array( 'email' => $this->recipient ) )->get_status() );
		$_COOKIE = $jar;
	}

	/** An already open ownership-verified conversation can request a link after its page ages out. */
	public function test_an_old_guest_page_still_queues_its_confirmation(): void {
		$id       = $this->answered( 'linker-it-open-page' );
		$response = $this->call(
			'POST',
			$id,
			'/email',
			array(
				'email'         => $this->recipient,
				'started'       => (string) ( time() - 2 * DAY_IN_SECONDS ),
				'started_nonce' => 'old-page',
			)
		);
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( ConversationMail::CONFIRM, $response->get_data()['status'] );
		$this->assertCount( 1, $this->mail );
		$this->assertNotEmpty( get_post_meta( $id, ConversationMail::PENDING, true ) );
	}

	/** A failed handoff preserves the previously issued link; the customer can retry. */
	public function test_failed_confirmation_handoff_keeps_the_old_link_and_reports_failure(): void {
		$id     = $this->answered( 'linker-it-mail-retry' );
		$params = array( 'email' => $this->recipient );
		$this->assertSame( 202, $this->call( 'POST', $id, '/email', $params )->get_status() );
		$prior  = get_post_meta( $id, ConversationMail::PENDING, true );
		$refuse = static fn (): bool => false;
		add_filter( 'woocommerce_email_enabled_linker_genie_confirm_address', $refuse );
		try {
			$this->assertSame( 503, $this->call( 'POST', $id, '/email', $params )->get_status() );
			$this->assertSame( $prior, get_post_meta( $id, ConversationMail::PENDING, true ) );
			$this->assertCount( 1, $this->mail );
		} finally {
			remove_filter( 'woocommerce_email_enabled_linker_genie_confirm_address', $refuse );
		}
		$this->assertSame( 202, $this->call( 'POST', $id, '/email', $params )->get_status() );
		$this->assertCount( 2, $this->mail );
	}

	/**
	 * Reopening preserves the exact Markdown/Unicode the first reply showed.
	 */
	public function test_reopening_keeps_the_complete_reply_formatting(): void {
		$id       = $this->answered( 'linker-it-formatting' );
		$text     = <<<'ANSWER'
## Auswahl

Prüfen Sie **"Phase"**.

1. Netzanschluss
2. Batterie

`C:\PV\Datenblatt`
ANSWER;
		$messages = array(
			array( 'role' => 'user', 'content' => 'First question' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
			array( 'role' => 'assistant', 'content' => $text ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
			array( 'role' => 'user', 'content' => 'What next?' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
		);
		$stream   = "event: block\ndata: " . wp_json_encode(
			array(
				'type' => 'text',
				'text' => $text,
				'refs' => array(),
			)
		)
			. "\n\nevent: done\ndata: {}\n\n";
		// The opening turn is a different answer. A snapshot that forks it
		// is refused (#373), so this fixture is the first transcript.
		delete_post_meta( $id, Thread::MESSAGES );
		delete_post_meta( $id, Thread::STREAM );
		delete_post_meta( $id, Thread::PRODUCTS );
		$this->assertTrue( ( new Thread() )->record( $id, $messages, $stream ) );
		// Exercise the same public route a reloaded workspace or dock reads.
		$response = rest_do_request( new WP_REST_Request( 'GET', '/linker-ai/v1/genie/conversation' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $stream, $data['stream'] );
		$this->assertSame( $messages, $data['messages'] );
		$this->assertSame( $text, ( new Thread() )->transcript( $id )[3]['content'] );
	}

	/**
	 * Every answer keeps the products its cards showed, also after later
	 * turns, when the browser sends that answer back as text only.
	 */
	public function test_each_answer_keeps_its_products(): void {
		$id     = $this->answered( 'linker-it-first' );
		$thread = new Thread();
		$first  = 'The SAJ H2-10K-T3 is a three-phase hybrid inverter.';
		$thread->record(
			$id,
			array(
				array( 'role' => 'user', 'content' => 'linker-it-first' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
				array( 'role' => 'assistant', 'content' => $first ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
				array( 'role' => 'user', 'content' => 'linker-it-second' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one message per line.
			),
			"event: block\ndata: {\"type\": \"text\", \"text\": \"No cards this time.\", \"refs\": []}\n\nevent: done\ndata: {}\n\n"
		);

		$transcript = $thread->transcript( $id );

		$this->assertSame( array( 'user', 'assistant', 'user', 'assistant' ), array_column( $transcript, 'role' ) );
		$this->assertSame( $first, $transcript[1]['content'] );
		$this->assertSame( array( 4107 ), $transcript[1]['products'], 'The first answer still names its product.' );
		$this->assertSame( 'No cards this time.', $transcript[3]['content'] );
		$this->assertSame( array(), $transcript[3]['products'] );
	}

	/** Keep a distinct native hook object before a fixture removes its callbacks. */
	private static function producer_hook(): ?\WP_Hook {
		global $wp_filter;
		$hook = $wp_filter[ ConversationMail::SEND_FILTER ] ?? null;
		return $hook instanceof \WP_Hook ? clone $hook : null;
	}

	/**
	 * A conversation of this browser with one answered turn, current.
	 *
	 * @param string $question The customer's first message.
	 */
	private function answered( string $question ): int {
		$conversations = new Conversations();
		$id            = $conversations->open();
		$this->assertGreaterThan( 0, $id );
		$this->created['posts'][] = $id;
		$conversations->title_from_first_message( $id, $question );
		( new Thread() )->record(
			$id,
			array(
				array(
					'role'    => 'user',
					'content' => $question,
				),
			),
			self::STREAM
		);
		return $id;
	}

	/**
	 * One request to the conversation routes.
	 *
	 * @param string               $method HTTP method.
	 * @param int                  $id     Conversation post ID.
	 * @param string               $suffix Path after the id.
	 * @param array<string, mixed> $body   Parameters.
	 */
	private function call( string $method, int $id, string $suffix = '', array $body = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, '/linker-ai/v1/genie/conversations/' . $id . $suffix );
		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_ensure_response( rest_do_request( $request ) );
	}
}
