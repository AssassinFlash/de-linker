<?php
/**
 * Check the draft badge against local Woo sessions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\ProductView;

/**
 * Dispatch through the native REST server with Woo's signed cookies.
 *
 * @coversNothing
 */
final class DraftCountEndpointTest extends IntegrationTestCase {
	/** Both layouts expose the same authenticated account links and draft data sources. */
	public function test_signed_in_account_has_native_sign_out_in_both_layouts(): void {
		wp_set_current_user( $this->customer()->get_id() );
		require_once dirname( __DIR__, 3 ) . '/includes/Presentation/template-functions.php';
		$shortcodes = new ProductShortcodes( new ProductFilters(), new ProductView() );
		foreach ( array( 'desktop', 'mobile' ) as $part ) {
			$html = $shortcodes->links->header_utilities( array( 'part' => $part ) );
			self::assertStringContainsString( 'data-cart-count-url=', $html );
			self::assertStringContainsString( 'data-draft-count-url=', $html );
			self::assertStringContainsString( esc_url( linker_commerce_logout_url() ), $html );
			self::assertStringContainsString( '_wpnonce=', $html );
			self::assertStringNotContainsString( 'linker-create-account', $html );
		}
	}

	/** A guest near expiry can read only their own row. */
	public function test_private_read_never_creates_renews_or_migrates_sessions(): void {
		$cookies = $_COOKIE;
		$server  = $_SERVER;
		$this->later(
			static function () use ( $cookies, $server ): void {
				$_COOKIE = $cookies;
				$_SERVER = $server;
			}
		);
		$_SERVER['REQUEST_METHOD'] = 'GET';
		wp_set_current_user( 0 );
		$cookie = 'wp_woocommerce_session_' . constant( 'COOKIEHASH' );
		unset( $_COOKIE[ $cookie ], $_COOKIE[ constant( 'LOGGED_IN_COOKIE' ) ] );
		$expires  = time() + 600;
		$owner    = wc_rand_hash( 't_', 30 );
		$empty    = wc_rand_hash( 't_', 30 );
		$expired  = wc_rand_hash( 't_', 30 );
		$customer = $this->customer()->get_id();
		$this->store( $owner, $expires, array( 2, 3 ) );
		$this->store( $empty, $expires, array() );
		$this->store( $expired, time() - 1, array( 8 ) );
		$this->store( (string) $customer, $expires, array( 4 ) );
		$login = wp_generate_auth_cookie( $customer, $expires, 'logged_in' );

		$writes = array();
		$watch  = static function ( string $sql ) use ( &$writes ): string {
			if ( str_contains( $sql, 'woocommerce_sessions' ) && ! preg_match( '/^\s*SELECT\b/i', $sql ) ) {
				$writes[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $watch );
		try {
			$this->check_count( null );
			$_COOKIE[ $cookie ] = self::signed( $owner, $expires );
			$this->check_count( 5 );
			$_COOKIE[ $cookie ] = self::signed( $empty, $expires );
			$this->check_count( 0 );
			$_COOKIE[ $cookie ] = self::signed( $owner, $expires ) . 'x';
			$this->check_count( null );
			$_COOKIE[ $cookie ] = self::signed( $owner, time() - 1 );
			$this->check_count( null );
			$_COOKIE[ $cookie ] = self::signed( $expired, $expires );
			$this->check_count( null );
			$_COOKIE[ $cookie ] = self::signed( (string) $customer, $expires );
			$this->check_count( null );
			$_COOKIE[ constant( 'LOGGED_IN_COOKIE' ) ] = $login;
			$this->check_count( 4 );
			$_COOKIE[ $cookie ] = self::signed( $owner, $expires );
			$this->check_count( null );
			self::assertSame( array(), $writes );
		} finally {
			remove_filter( 'query', $watch );
		}
	}

	/**
	 * Seed the same two serialization layers as WC_Session::set and WC_Session_Handler::save_data.
	 *
	 * @param string     $id         Session key.
	 * @param int        $expires    Row expiry.
	 * @param array<int> $quantities Individual line quantities.
	 */
	private function store( string $id, int $expires, array $quantities ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_sessions';
		$cart  = array_map( static fn( int $q ): array => array( 'quantity' => $q ), $quantities );
		$row   = array(
			'session_key'    => $id,
			'session_value'  => maybe_serialize( array( 'cart' => maybe_serialize( $cart ) ) ),
			'session_expiry' => $expires,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Isolated local fixture.
		self::assertSame( 1, $wpdb->insert( $table, $row ) );
		$this->later(
			static function () use ( $wpdb, $table, $id ): void {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove this test's row.
				$wpdb->delete( $table, array( 'session_key' => $id ) );
			}
		);
	}

	/**
	 * Woo signs the ID and the hard expiry. The renewal threshold is already past.
	 *
	 * @param string $id      Session key.
	 * @param int    $expires Cookie expiry.
	 */
	private static function signed( string $id, int $expires ): string {
		$message = $id . '|' . $expires;
		return $message . '|' . ( time() - 60 ) . '|' . hash_hmac( 'md5', $message, wp_hash( $message ) );
	}

	/**
	 * Verify the entire payload, cache headers and browser state.
	 *
	 * @param int|null $count Expected quantity, null for unknown.
	 */
	private function check_count( ?int $count ): void {
		$cookies = $_COOKIE;
		$session = WC()->session;
		$request = new \WP_REST_Request( 'GET', '/linker/v1/draft-count' );
		$request->set_header( 'Referer', home_url( '/de/' ) );
		$result = rest_do_request( $request );
		self::assertSame( 200, $result->get_status() );
		self::assertSame( array( 'items_count' => $count ), $result->get_data() );
		self::assertSame( 'private, no-store, max-age=0', $result->get_headers()['Cache-Control'] );
		self::assertSame( 'no-cache', $result->get_headers()['X-LiteSpeed-Cache-Control'] );
		self::assertSame( 'Origin, Cookie', $result->get_headers()['Vary'] );
		self::assertSame( $cookies, $_COOKIE );
		self::assertSame( $session, WC()->session );
	}
}
