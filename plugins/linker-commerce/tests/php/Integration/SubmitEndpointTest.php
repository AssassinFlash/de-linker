<?php
/**
 * Direct quote requests use the native contact write and its browser-bound receipt.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Contact\Form;
use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Contact\SubmitEndpoint;
use Linker\Commerce\Inquiry\OrderAttribution;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Protection\Identity;
use Linker\Commerce\Registration\Approval;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Native REST dispatch inside the local WooCommerce test store.
 *
 * @coversNothing
 */
final class SubmitEndpointTest extends IntegrationTestCase {

	/** Start each interaction with its own browser identity. */
	protected function setUp(): void {
		parent::setUp();
		$cookies                     = $_COOKIE;
		$_COOKIE[ Identity::COOKIE ] = bin2hex( random_bytes( 16 ) );
		$this->later(
			static function () use ( $cookies ): void {
				$_COOKIE = $cookies;
			}
		);
	}

	/** A foreign origin cannot submit, even with a local Referer. A guest needs verification. */
	public function test_verifies_origin_and_guest_proof_before_writing(): void {
		$this->as_user( 0 );
		$foreign = new WP_REST_Request( 'POST', '/linker/v1' . SubmitEndpoint::ROUTE );
		$foreign->set_header( 'Origin', 'https://elsewhere.example' );
		$foreign->set_header( 'Referer', home_url() );
		$result = rest_do_request( $foreign );
		self::assertSame( 403, $result->get_status() );
		self::assertSame( 'linker_contact_origin', $result->get_data()['code'] );

		$session = $this->send( SessionEndpoint::ROUTE )->get_data();
		self::assertFalse( $session['loggedIn'] );
		self::assertNull( $session['customer'] );
		$post    = $this->fields( $session );
		$refused = $this->send( SubmitEndpoint::ROUTE, $post, false );
		self::assertSame( 400, $refused->get_status() );
		self::assertSame( 'private, no-store, max-age=0', $refused->get_headers()['Cache-Control'] );
		self::assertSame( 'linker_admission_proof', $refused->get_data()['code'] );
		self::assertSame( 'rotate', $refused->get_data()['retryMode'] );
		self::assertSame( array(), wc_get_orders( array( 'billing_email' => $post['email'] ) ) );
	}

	/** Editing a refused quote in the full form never grants consent or creates an order. */
	public function test_refused_quote_can_be_reviewed_in_its_own_browser_only(): void {
		$this->as_user( 0 );
		$session       = $this->send( SessionEndpoint::ROUTE )->get_data();
		$post          = $this->fields( $session );
		$post['email'] = 'demo@company';
		$refused       = $this->send( SubmitEndpoint::ROUTE, $post );
		$result        = $refused->get_data();
		self::assertSame( 422, $refused->get_status() );
		self::assertSame( 'rotate', $result['retryMode'] );
		self::assertNotEmpty( $result['previewNonce'] );
		self::assertNotSame( $session['nonce'], $result['previewNonce'] );

		$get   = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the test request.
		$input = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the test request.
		$this->later(
			static function () use ( $get, $input ): void {
				$_GET  = $get;
				$_POST = $input;
			}
		);
		$product = $this->product( '125' );
		$source  = get_permalink( $product->get_id() );
		$_GET    = wp_slash(
			array(
				'intent' => 'product',
				'source' => $source,
			)
		);
		$_POST   = wp_slash(
			array(
				'linker_contact_preview_nonce'     => $result['previewNonce'],
				'linker_contact_preview_message'   => "Three units\r\nMünchen & Bremen",
				'linker_contact_preview_selection' => wp_json_encode(
					array(
						'source'    => $source,
						'title'     => 'Untrusted model',
						'selection' => array( 'kw_min' => '25' ),
					)
				),
				'email'                            => 'other@example.test',
				'consent'                          => '1',
			)
		);
		$form    = new Form();
		$html    = $form->render();
		self::assertStringContainsString( "Three units\nMünchen &amp; Bremen</textarea>", $html );
		self::assertStringContainsString( 'value="product" selected', $html );
		self::assertStringContainsString( esc_html( $product->get_name() ), $html );
		self::assertStringContainsString( 'kw_min', $html );
		self::assertStringNotContainsString( 'Untrusted model', $html );
		self::assertStringNotContainsString( 'other@example.test', $html );
		self::assertStringNotContainsString( 'name="consent" value="1" checked', $html );
		self::assertStringNotContainsString( $session['requestId'], $html );

		$_COOKIE[ Identity::COOKIE ] = bin2hex( random_bytes( 16 ) );
		$other                       = $form->render();
		self::assertStringNotContainsString( 'Three units', $other );
		self::assertStringContainsString( 'role="alert"', $other );
		self::assertSame( array(), wc_get_orders( array( 'billing_email' => $post['email'] ) ) );
	}

	/** A pending partner can send and recover one quote with the selected public product. */
	public function test_pending_partner_gets_one_receipt_with_normalized_product_and_attribution(): void {
		$customer = $this->customer();
		$customer->set_first_name( 'Maria' );
		$customer->set_last_name( 'Weber' );
		$customer->set_billing_first_name( 'Elena' );
		$customer->set_billing_last_name( 'Beispiel' );
		$customer->set_billing_email( 'purchasing-' . self::tag() . '@example.test' );
		$customer->save();
		update_user_meta( $customer->get_id(), Approval::STATUS_META, Approval::PENDING );
		$this->as_user( $customer->get_id() );

		$session = $this->send( SessionEndpoint::ROUTE )->get_data();
		self::assertTrue( $session['loggedIn'] );
		self::assertSame(
			array(
				'name'    => 'Elena Beispiel',
				'email'   => $customer->get_billing_email(),
				'company' => $customer->get_billing_company(),
			),
			$session['customer']
		);

		$_COOKIE['cookieyes-consent'] = 'consent:yes,action:yes,analytics:yes';
		$_COOKIE['lk_attr_consent']   = OrderAttribution::CONSENT_VERSION;
		$product                      = $this->product( '125' );
		$post                         = $this->fields( $session ) + array(
			SelectionContext::FIELD           => wp_json_encode(
				array(
					'source'    => get_permalink( $product->get_id() ),
					'title'     => 'Client-supplied title',
					'selection' => array( 'kw_min' => '25' ),
				)
			),
			'intent'                          => 'product',
			'linker_attr_first_source'        => 'google',
			'linker_attr_last_source'         => 'linkedin',
			'wc_order_attribution_utm_source' => 'linkedin',
		);
		$email                        = $post['email'];
		$this->later(
			static function () use ( $email ): void {
				$orders = wc_get_orders( array( 'billing_email' => $email ) );
				self::assertIsArray( $orders );
				foreach ( $orders as $order ) {
					$order->delete( true );
				}
			}
		);
		$response = $this->send( SubmitEndpoint::ROUTE, $post );
		$receipt  = $response->get_data();
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $receipt ) );
		self::assertTrue( $receipt['ok'] );
		self::assertStringStartsWith( ContactChannels::WHATSAPP_BASE . '?text=', $receipt['whatsappUrl'] );
		self::assertSame( $receipt, $this->send( SubmitEndpoint::ROUTE, $post )->get_data() );
		$orders = wc_get_orders( array( 'billing_email' => $email ) );
		self::assertIsArray( $orders );
		self::assertCount( 1, $orders );
		$order = $orders[0];
		self::assertSame( (string) $order->get_order_number(), $receipt['orderNumber'] );
		self::assertSame( $order->get_view_order_url(), $receipt['inquiryUrl'] );
		self::assertSame( $customer->get_id(), $order->get_customer_id() );
		self::assertSame( $email, $order->get_billing_email() );
		$selection = SelectionContext::stored( $order->get_meta( SelectionContext::META ) );
		self::assertSame( $product->get_id(), $selection['id'] );
		self::assertSame( $product->get_name(), $selection['title'] );
		self::assertEquals( array( 'kw_min' => 25 ), $selection['selection'] );
		self::assertSame( 'google', $order->get_meta( '_linker_first_source' ) );
		self::assertSame( 'linkedin', $order->get_meta( '_linker_last_source' ) );
		self::assertSame( 'linkedin', $order->get_meta( '_wc_order_attribution_utm_source' ) );

		$this->as_user( 0 );
		$post[ Form::NONCE_FIELD ] = $this->send( SessionEndpoint::ROUTE )->get_data()['nonce'];
		$unconfirmed               = $this->send( SubmitEndpoint::ROUTE, $post )->get_data();
		self::assertFalse( $unconfirmed['ok'] );
		self::assertSame( 'same_request', $unconfirmed['retryMode'] );
		self::assertArrayNotHasKey( 'orderNumber', $unconfirmed );
		self::assertArrayNotHasKey( 'inquiryUrl', $unconfirmed );
	}

	/**
	 * Native fields entered on the written quote tab.
	 *
	 * @param array<string,mixed> $session Issued form credentials.
	 * @return array<string,string>
	 */
	private function fields( array $session ): array {
		return array(
			Form::NONCE_FIELD   => $session['nonce'],
			'linker_request_id' => $session['requestId'],
			'name'              => 'Maria Weber',
			'email'             => 'direct-' . self::tag() . '@example.test',
			'message'           => 'Please advise on storage sizing for our project.',
			'consent'           => '1',
			'lang'              => 'en',
		);
	}

	/**
	 * Dispatch the request as a JSON or native form body, through the registered route.
	 *
	 * @param string              $route Contact route.
	 * @param array<string,mixed> $fields Unslashed form fields.
	 * @param bool                $json Whether the browser sent JSON.
	 */
	private function send( string $route, array $fields = array(), bool $json = true ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/linker/v1' . $route );
		$request->set_header( 'Origin', home_url() );
		if ( $json ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $fields ) );
		} else {
			$request->set_body_params( $fields );
		}
		return rest_do_request( $request );
	}
}
