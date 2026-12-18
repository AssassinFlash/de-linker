<?php
/**
 * Native Genie inquiry fixture with a local mail queue and a controlled conversation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail;
use Linker\Commerce\Inquiry\Emails\NewInquiryEmail;
use Linker\Commerce\Mail\Throttle;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\Fixtures\GenieVerificationFixture;
use Linker\Commerce\Tests\Fixtures\NormalMailAuthorizationFixture;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\InquiryRequest;
use Linker\Tools\Genie\InquirySummary;
use Linker\Tools\Genie\Thread;
use WC_Order;
use WC_Product_Simple;
use WP_REST_Request;
use WP_REST_Response;


/** Settings, cart, REST requests and records shared by the review and delivery scenarios. */
abstract class GenieInquiryTestCase extends IntegrationTestCase {

	/** Typed local service with native consumers.
	 *
	 * @var NormalMailAuthorizationFixture
	 */
	protected NormalMailAuthorizationFixture $authorization;

	/**
	 * The limiters this test takes places of: the card's, and #246's receipts.
	 */
	private const LIMITS = array(
		// Linker\Tools\Genie\RateLimit::PREFIX . 'genie_inquiry': written out,
		// because the unit run (no WordPress, no linker-tools) loads this class.
		'linker_tools_limit_genie_inquiry',
		\Linker\Commerce\Inquiry\RateLimit::PREFIX . 'public_receipts',
	);

	/**
	 * The conversation of the test.
	 *
	 * @var int
	 */
	protected int $conversation = 0;

	/**
	 * The summary the conversation filter answers with in this test.
	 *
	 * @var array<string, mixed>
	 */
	protected array $summary = array();

	/**
	 * Settings as live has them, the minute quota full, this visitor's own cookies.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->use_empty_mail_queue();
		require_once dirname( __DIR__, 2 ) . '/fixtures/GenieVerificationFixture.php';
		GenieVerificationFixture::install( $this->later( ... ) );
		require_once dirname( __DIR__, 2 ) . '/fixtures/NormalMailAuthorizationFixture.php';
		$this->authorization = NormalMailAuthorizationFixture::install(
			function ( callable $remove ): void {
				$this->later( $remove );
			}
		);
		if ( ! class_exists( InquiryRequest::class ) ) {
			$this->markTestSkipped( 'linker-tools is not active on this instance.' );
		}
		WC()->mailer();
		$saved = array();
		foreach ( array( Options::NOTIFY_TO, Options::NOTIFY_FROM, Options::NOTIFY_BCC, 'woocommerce_' . NewInquiryEmail::ID . '_settings', 'woocommerce_' . InquiryReceivedEmail::ID . '_settings', \Linker\Tools\Genie\Proxy::OPTION ) as $name ) {
			$saved[ $name ] = get_option( $name );
		}
		$counters = self::counters();
		$started  = gmdate( 'Y-m-d H:i:s', time() - 1 );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- kept as they are, to be put back as they were.
		$cookie  = $_COOKIE[ Conversations::COOKIE ] ?? null;
		$browser = $_COOKIE[ Conversations::BROWSER_COOKIE ] ?? null;
		// phpcs:enable
		$summary = &$this->summary;
		$this->later(
			function () use ( $saved, $counters, $cookie, $browser, $started ): void {
				// The inquiries this test's requests made.
				$made = wc_get_orders(
					array(
						'limit'        => -1,
						'created_via'  => 'checkout',
						'date_created' => '>=' . strtotime( $started . ' UTC' ),
					)
				);
				foreach ( is_array( $made ) ? $made : array() as $order ) {
					if ( 'inquiry' === $order->get_meta( '_linker_inquiry_source' ) ) {
						$order->delete( true );
					}
				}
				foreach ( $saved as $name => $value ) {
					false === $value ? delete_option( $name ) : update_option( $name, $value );
				}
				global $wpdb;
				self::clear_limits();
				foreach ( $counters as $name => $value ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- puts back the rows counters() read.
					$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $value ) );
				}
				if ( $this->conversation > 0 ) {
					wp_delete_post( $this->conversation, true );
				}
				foreach ( array(
					Conversations::COOKIE         => $cookie,
					Conversations::BROWSER_COOKIE => $browser,
				) as $name => $value ) {
					if ( null === $value ) {
						unset( $_COOKIE[ $name ] );
					} else {
						$_COOKIE[ $name ] = $value;
					}
				}
				if ( function_exists( 'WC' ) && null !== WC()->cart ) {
					WC()->cart->empty_cart();
				}
			}
		);
		delete_option( Options::NOTIFY_TO );
		delete_option( Options::NOTIFY_FROM );
		delete_option( 'woocommerce_' . NewInquiryEmail::ID . '_settings' );
		delete_option( 'woocommerce_' . InquiryReceivedEmail::ID . '_settings' );
		// #244's summary is answered by the test, never by the service: the
		// card and the record carry exactly this array.
		// The summary remains mocked independently; the sending classifier uses its local typed seam.
		update_option( \Linker\Tools\Genie\Proxy::OPTION, 'http://127.0.0.1:9' );
		update_option( Options::NOTIFY_BCC, 'copy-' . self::tag() . '@example.test' );
		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		update_option( Throttle::OPTION, array_fill( 0, Throttle::PER_MINUTE, time() ), false );
		unset( $_COOKIE[ Conversations::COOKIE ], $_COOKIE[ Conversations::BROWSER_COOKIE ] );
		self::clear_limits();
		$this->as_user( 0 );
		$this->summary = array(
			'summary'    => 'Two inverters and a battery for a rooftop project.',
			'quantities' => array(),
			'conditions' => array( 'Three-phase connection' ),
			'note'       => 'We need them this quarter.',
			'source'     => 'model',
			'reason'     => null,
		);
		$filter        = static function () use ( &$summary ): array {
			return $summary;
		};
		add_filter( InquirySummary::FILTER, $filter );
		$this->later(
			static function () use ( $filter ): void {
				remove_filter( InquirySummary::FILTER, $filter );
			}
		);
		// The cookie lives in $_COOKIE (Conversations::set_cookie()); a header
		// cannot be sent from the command line once PHPUnit has printed.
		global $wp_filter;
		$listeners = array();
		foreach ( array( Conversations::COOKIE_ACTION, Conversations::BROWSER_ACTION ) as $hook ) {
			$listeners[ $hook ] = $wp_filter[ $hook ] ?? null;
			remove_all_actions( $hook );
		}
		$this->later(
			static function () use ( $listeners ): void {
				global $wp_filter;
				foreach ( $listeners as $hook => $listener ) {
					if ( null !== $listener ) {
						$wp_filter[ $hook ] = $listener; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- puts back what setUp() took away.
					}
				}
			}
		);
	}

	/**
	 * The card's state, read through the REST server.
	 *
	 * @param string $locale The card's language.
	 * @return array<string, mixed>
	 */
	protected function state( string $locale = 'en' ): array {
		$request = new WP_REST_Request( 'GET', '/linker-ai/v1/genie/inquiry' );
		$request->set_param( 'locale', $locale );
		$response = rest_do_request( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		return $response->get_data();
	}

	/**
	 * POSTs the card's send through the REST server.
	 *
	 * @param array<string, mixed> $params Body.
	 */
	protected function send( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/linker-ai/v1/genie/inquiry' );
		$source  = rest_do_request( new WP_REST_Request( 'GET', '/linker-ai/v1/genie/inquiry' ) );
		$params += array( 'source' => $source->get_data()['source'] ?? '' );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}
		$response = rest_do_request( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		return $response;
	}

	/**
	 * The inquiries this test wrote (the card's own, from checkout).
	 *
	 * @return list<WC_Order>
	 */
	protected function orders(): array {
		$found  = wc_get_orders(
			array(
				'limit'       => -1,
				'created_via' => 'checkout',
			)
		);
		$orders = array();
		foreach ( is_array( $found ) ? $found : array() as $order ) {
			if ( 'inquiry' === $order->get_meta( '_linker_inquiry_source' ) && 'linker-it-' === substr( (string) $order->get_billing_email(), 0, 10 ) ) {
				$orders[] = $order;
			}
		}
		return $orders;
	}

	/**
	 * The one inquiry of an address.
	 *
	 * @param string $email Billing email.
	 */
	protected function record( string $email ): WC_Order {
		$records = wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => -1,
			)
		);
		$this->assertIsArray( $records );
		$this->assertCount( 1, $records );
		$this->assertInstanceOf( WC_Order::class, $records[0] );
		return $records[0];
	}

	/**
	 * A conversation of this visitor with the customer messages given and an
	 * answer between them, as the proxy stores an answered turn.
	 *
	 * @param string ...$customer The customer's messages, oldest first.
	 */
	protected function thread( string ...$customer ): void {
		if ( $this->conversation < 1 ) {
			$this->conversation = ( new Conversations() )->open();
			$this->assertGreaterThan( 0, $this->conversation );
		}
		$messages = array();
		foreach ( $customer as $text ) {
			if ( array() !== $messages ) {
				$messages[] = array(
					'role'    => 'assistant',
					'content' => 'An answer.',
				);
			}
			$messages[] = array(
				'role'    => 'user',
				'content' => $text,
			);
		}
		$stream = "event: block\ndata: " . wp_json_encode(
			array(
				'type' => 'text',
				'text' => 'An answer.',
			)
		) . "\n\nevent: done\ndata: {}\n\n";
		$this->assertTrue( ( new Thread() )->record( $this->conversation, $messages, $stream ) );
	}

	/**
	 * The solution draft of the visitor.
	 *
	 * @param array<int, array{WC_Product_Simple, int}> $lines Products and quantities.
	 */
	protected function cart( array $lines ): void {
		wc_load_cart();
		WC()->cart->empty_cart();
		foreach ( $lines as [ $product, $quantity ] ) {
			$this->assertNotFalse( WC()->cart->add_to_cart( $product->get_id(), $quantity ) );
		}
		WC()->cart->calculate_totals();
	}

	/** Native anonymous form fields with Cloudflare's official integration-test response.
	 *
	 * @return array<string,string>
	 */
	protected static function fields(): array {
		return array(
			'website'               => '',
			'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX',
			'consent'               => '1',
		);
	}

	/**
	 * Deletes the rows of LIMITS.
	 */
	private static function clear_limits(): void {
		global $wpdb;
		foreach ( self::LIMITS as $limit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the limiter's own rows (RateLimit::take()).
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $limit ) . '%' ) );
		}
	}

	/**
	 * The card limits' rows as they are now (RateLimit::PREFIX).
	 *
	 * @return array<string, string> Value by option name.
	 */
	private static function counters(): array {
		global $wpdb;
		$found = array();
		foreach ( self::LIMITS as $limit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the limiter's own rows, never loaded through the options API.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $limit ) . '%' ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$found[ (string) $row['option_name'] ] = (string) $row['option_value'];
			}
		}
		return $found;
	}

	/**
	 * The queue rows written after $marker.
	 *
	 * @param int $marker The newest row id before the test.
	 * @return list<array{subject: string, to: list<string>, headers: list<string>, body: string}>
	 */
	protected function jobs_after( int $marker ): array {
		$rows = array();
		foreach ( self::mail_jobs_after( $marker ) as $id ) {
			$data   = json_decode( (string) get_post_meta( $id, '_linker_mail_message', true ), true );
			$data   = is_array( $data ) ? $data : array();
			$rows[] = array(
				'subject' => (string) ( $data['subject'] ?? '' ),
				'to'      => array_values( array_map( 'strval', (array) ( $data['to'] ?? array() ) ) ),
				'headers' => array_values( array_map( 'strval', (array) ( $data['headers'] ?? array() ) ) ),
				'body'    => (string) ( $data['body'] ?? '' ),
			);
		}
		return $rows;
	}
}
