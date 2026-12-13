<?php
/**
 * One signed context per Genie ticket, independent of the object cache.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatCapability;
use Linker\Tools\Genie\ChatContext;
use Linker\Tools\Genie\ChatHandoff;
use Linker\Tools\Genie\ChatRoutes;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\PageContext;
use Linker\Tools\Genie\Proxy;
use Linker\Tools\Genie\Thread;
use Linker\Tools\Genie\UserContext;
use WP_Mock;
use WP_Mock\Tools\TestCase;
use WP_REST_Request;

require_once dirname( __DIR__, 4 ) . '/linker-commerce/vendor/autoload.php';

/** Signed access to one generation of context.
 *
 * @covers \Linker\Tools\Genie\ChatContext
 */
final class ChatContextTest extends TestCase {
	/** Non-autoloaded database rows.
	 *
	 * @var array<string,string>
	 */
	private array $rows = array();

	/** Original transient backend.
	 *
	 * @var array<string,mixed>
	 */
	private array $cache = array();

	/** Set up separate stores so transient eviction cannot erase the database. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( static fn( mixed $value ): string|false => json_encode( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native wire fixture.
		WP_Mock::userFunction( 'wp_salt', array( 'return' => 'fixture-only' ) );
		WP_Mock::userFunction( 'get_transient' )->andReturnUsing( fn( string $key ): mixed => $this->cache[ $key ] ?? false );
		WP_Mock::userFunction( 'delete_transient' )->andReturnUsing(
			function ( string $key ): bool {
				unset( $this->cache[ $key ] );
				return true;
			}
		);
		$db = \Mockery::mock( \stdClass::class );
		$this->assertInstanceOf( \stdClass::class, $db );
		$db->options = 'fixture_options';
		$db->shouldReceive( 'insert' )->andReturnUsing(
			function ( string $table, array $row ): int|false {
				$this->assertSame( 'fixture_options', $table );
				$this->assertSame( 'off', $row['autoload'] );
				$name = $row['option_name'];
				if ( isset( $this->rows[ $name ] ) ) {
					return false;
				}
				$this->rows[ $name ] = $row['option_value'];
				return 1;
			}
		);
		$db->shouldReceive( 'prepare' )->andReturnUsing(
			function ( string $sql, string $name, string ...$bounds ): string {
				if ( ! $bounds ) {
					return $name;
				}
				$this->assertSame( 'DELETE FROM fixture_options WHERE option_name LIKE %s AND option_name < %s AND option_name REGEXP %s ORDER BY option_name LIMIT 10000', $sql );
				$this->assertSame( 'linker\_genie\_ctx\_%', $name );
				return implode( '|', $bounds );
			}
		);
		$db->shouldReceive( 'esc_like' )->andReturnUsing( static fn( string $prefix ): string => addcslashes( $prefix, '_%' ) );
		$db->shouldReceive( 'query' )->andReturnUsing(
			function ( string $limits ): void {
				[ $cutoff, $pattern ] = explode( '|', $limits );
				foreach ( array_keys( $this->rows ) as $name ) {
					if ( $name < $cutoff && preg_match( '/' . $pattern . '/', $name ) ) {
						unset( $this->rows[ $name ] );
					}
				}
			}
		);
		$db->shouldReceive( 'get_var' )->andReturnUsing( fn( string $key ): ?string => $this->rows[ $key ] ?? null );
		$db->shouldReceive( 'delete' )->andReturnUsing(
			function ( string $table, array $where ): int {
				unset( $this->rows[ $where['option_name'] ] );
				return 1;
			}
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This test owns the in-memory store.
		$GLOBALS['wpdb'] = $db;
	}

	/** Discard all synthetic data. */
	public function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/** The encrypted record lasts only as long as its own signed ticket. */
	public function test_new_ticket_survives_cache_loss_but_not_revocation_or_tampering(): void {
		$signer = new ChatCapability( str_repeat( 'a', 32 ) );
		$token  = $signer->issue( 42, 0, false, 'de', str_repeat( 'b', 64 ), time() );
		$claims = $signer->verify( $token, time() );
		$this->assertNotNull( $claims );
		$this->assertSame( 1, $claims['ctx'] );
		$context = array(
			'page_context' => array( 'title' => 'private fixture' ),
			'draft'        => array(),
			'digest'       => hash( 'sha256', $token ),
		);
		$this->assertTrue( ChatContext::put( $claims, $token, $context ) );
		$this->assertFalse( ChatContext::put( $claims, $token, $context ) );
		$this->assertCount( 1, $this->rows );
		$key = array_key_first( $this->rows );
		$this->assertNotNull( $key );
		$row = $this->rows[ $key ];
		$this->assertStringNotContainsString( 'private fixture', $row );
		$this->assertStringNotContainsString( $token, $row );
		$this->cache = array();
		$this->assertSame( $context, ChatContext::read( $claims, $token ) );
		$this->assertNull( ChatContext::read( $claims, $token . 'x' ) );
		$this->cache[ 'linker_genie_cap_' . $claims['jti'] ] = $context;
		$this->rows[ $key ]                                  = substr( $row, 0, -8 );
		$this->assertNull( ChatContext::read( $claims, $token ) );
		$this->rows[ $key ] = $row;
		$this->assertTrue( ChatContext::revoke( $claims ) );
		$this->assertSame( array(), $this->rows );
		$this->assertNull( ChatContext::read( $claims, $token ) );
	}

	/** Existing signed tickets cannot acquire a new authority during the upgrade. */
	public function test_legacy_tickets_use_only_the_original_transient(): void {
		$signer = new ChatCapability( str_repeat( 'x', 32 ) );
		$token  = $signer->issue( 42, 0, false, 'en', str_repeat( 'a', 64 ), time() );
		$claims = $signer->verify( $token, time() );
		$this->assertNotNull( $claims );
		$context = array( 'digest' => hash( 'sha256', $token ) );
		$this->assertTrue( ChatContext::put( $claims, $token, $context ) );
		unset( $claims['ctx'] );
		$this->assertNull( ChatContext::read( $claims, $token ) );
		$this->assertFalse( ChatContext::put( $claims, $token, $context ) );
		$this->cache[ 'linker_genie_cap_' . $claims['jti'] ] = $context;
		$this->assertSame( $context, ChatContext::read( $claims, $token ) );
		$this->assertTrue( ChatContext::revoke( $claims ) );
		$this->assertNull( ChatContext::read( $claims, $token ) );
		$this->assertCount( 1, $this->rows );
	}

	/** A delayed cleanup can neither extend a ticket nor lose a live one. */
	public function test_expiry_and_bounded_reclamation(): void {
		$signer = new ChatCapability( str_repeat( 'a', 32 ) );
		$now    = time();
		$token  = $signer->issue( 42, 0, false, 'en', str_repeat( 'a', 64 ), $now );
		$claims = $signer->verify( $token, $now );
		$this->assertNotNull( $claims );
		$context = array( 'digest' => hash( 'sha256', $token ) );
		$this->assertTrue( ChatContext::put( $claims, $token, $context ) );
		$live           = $this->rows;
		$expired        = $claims;
		$expired['exp'] = $now;
		$this->rows[ 'linker_genie_ctx_' . $now . '_' . $claims['jti'] ] = array_values( $live )[0];
		$this->rows['linker_genie_ctx_unrelated']                        = 'keep';
		$this->assertNull( ChatContext::read( $expired, $token ) );
		$this->assertFalse( ChatContext::put( $expired, $token, $context ) );
		ChatContext::expire();
		$this->assertSame( $live + array( 'linker_genie_ctx_unrelated' => 'keep' ), $this->rows );
		$this->assertSame( $context, ChatContext::read( $claims, $token ) );
	}

	/** WordPress keeps modern session arrays and legacy integer expiries. */
	public function test_exact_login_session_must_still_be_live(): void {
		$signer = new ChatCapability( str_repeat( 'a', 32 ) );
		$token  = $signer->issue( 42, 8, true, 'en', str_repeat( 'b', 64 ), time() );
		$claims = $signer->verify( $token, time() );
		$this->assertNotNull( $claims );
		$id      = hash( 'sha256', 'issued-session' );
		$context = array(
			'digest'  => hash( 'sha256', $token ),
			'session' => $id,
		);
		$this->assertTrue( ChatContext::put( $claims, $token, $context ) );
		$end = time() + 300;
		WP_Mock::userFunction( 'get_user_meta' )->with( 8, 'session_tokens', true )->times( 5 )->andReturn(
			array( $id => array( 'expiration' => $end ) ),
			array( $id => $end ),
			array( $id => time() - 1 ),
			array( $id => array( 'expiration' => time() - 1 ) ),
			array( hash( 'sha256', 'different-session' ) => array( 'expiration' => $end ) )
		);
		$this->assertSame( $context, ChatContext::read( $claims, $token ) );
		$this->assertSame( $context, ChatContext::read( $claims, $token ) );
		$this->assertNull( ChatContext::read( $claims, $token ) );
		$this->assertNull( ChatContext::read( $claims, $token ) );
		$this->assertNull( ChatContext::read( $claims, $token ) );
	}

	/** Logged-out sessions must fail before publication or persistence. */
	public function test_session_revocation_closes_context_commit_and_handoff(): void {
		$signer = new ChatCapability( str_repeat( 'x', 32 ) );
		$token  = $signer->issue( 42, 8, true, 'de', hash_hmac( 'sha256', 'public-account|8', 'fixture-only' ), time() );
		$claims = $signer->verify( $token, time() );
		$this->assertNotNull( $claims );
		$this->assertTrue(
			ChatContext::put(
				$claims,
				$token,
				array(
					'digest'  => hash( 'sha256', $token ),
					'session' => hash( 'sha256', 'expired' ),
				)
			)
		);
		WP_Mock::userFunction( 'get_post', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'get_post_type', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'get_user_meta' )->with( 8, 'session_tokens', true )->times( 3 )->andReturn( array() );
		$routes  = new ChatRoutes( new Conversations(), new Thread(), new PageContext(), new UserContext(), 'fixture', $signer );
		$request = new WP_REST_Request( 'POST' );
		$request->set_header( ChatCapability::HEADER, $token );
		$request->set_header( Proxy::TOKEN_HEADER, 'fixture' );
		$user             = new \WP_User();
		$user->user_email = 'fixture@example.test';
		WP_Mock::userFunction( 'is_email' )->andReturn( true );
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( $user );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 8 );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( static fn( string $url ) => parse_url( $url ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://shop.example.test' );
		WP_Mock::userFunction( 'esc_url_raw', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction(
			'set_transient',
			array(
				'times'  => 1,
				'return' => true,
			)
		);
		$request->set_header( 'origin', 'https://shop.example.test' );
		$request->set_param( 'page_url', 'https://shop.example.test/' );
		$request->set_param( 'consent', '1' );
		$request->set_param( 'started_at', time() - 5 );
		$handoff = new ChatHandoff( new Conversations(), new Thread(), new PageContext(), $signer );
		$cookies = $_COOKIE; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Restored below.
		try {
			$_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] = bin2hex( random_bytes( 16 ) );
			$transfer = $handoff->send( $request );
		} finally {
			$_COOKIE = $cookies;
		}
		foreach ( array( $routes->context( $request ), $routes->commit( $request ), $transfer ) as $error ) {
			$this->assertInstanceOf( \WP_Error::class, $error );
			$this->assertSame( 403, $error->get_error_data()['status'] );
		}
	}
}
